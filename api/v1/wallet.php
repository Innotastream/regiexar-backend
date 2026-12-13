<?php

declare(strict_types=1);

const XAR_WALLET_COIN_VALUES = ['copper' => 1, 'silver' => 100, 'gold' => 10000];
const XAR_WALLET_CAPACITY = ['copper' => 0, 'silver' => 0, 'gold' => 100];
const XAR_WALLET_REFILLS = [
    ['copper' => 50], ['silver' => 8], ['silver' => 50],
    ['gold' => 8], ['gold' => 30], ['gold' => 100],
];

final class WalletError extends RuntimeException
{
    public function __construct(public int $status, public string $reason, string $message)
    {
        parent::__construct($message);
    }
}

function migrateWallet(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS character_wallets ('
        . 'character_key VARCHAR(192) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY, '
        . 'payload JSON NOT NULL, pending_requested_at BIGINT UNSIGNED NULL, KEY (pending_requested_at), '
        . 'CONSTRAINT fk_wallet_character FOREIGN KEY (character_key) REFERENCES application_domains (domain_key) ON DELETE CASCADE'
        . ') ENGINE=InnoDB'
    );
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS character_wallet_receipts ('
        . 'character_key VARCHAR(192) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'account_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'request_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'signature CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'PRIMARY KEY (character_key, account_id, request_id), '
        . 'CONSTRAINT fk_wallet_receipt FOREIGN KEY (character_key) REFERENCES character_wallets (character_key) ON DELETE CASCADE'
        . ') ENGINE=InnoDB'
    );
    $connection->prepare('INSERT IGNORE INTO schema_migrations (version,name,checksum) VALUES (32,:name,:checksum)')
        ->execute([':name' => 'private_character_wallets',
            ':checksum' => hash('sha256', 'character_wallets|character_wallet_receipts|1')]);
}

function walletInvalid(): never
{
    throw new WalletError(422, 'invalid_wallet_request', 'Vérifiez les données du porte-monnaie.');
}

function walletMissing(): never
{
    throw new WalletError(404, 'wallet_not_found', 'Ce porte-monnaie est introuvable.');
}

function walletGmOnly(): never
{
    throw new WalletError(403, 'wallet_mj_only', 'Cette action du porte-monnaie est réservée au MJ.');
}

function walletReference(mixed $value, int $maximum): string
{
    if (!validApplicationDomainIdentifier($value, $maximum)) walletInvalid();
    return $value;
}

function walletZeroCoins(): array
{
    return array_fill_keys(array_keys(XAR_WALLET_COIN_VALUES), 0);
}

function walletInitialState(): array
{
    return ['actual' => walletZeroCoins(), 'coins' => walletZeroCoins(), 'counterfeit' => walletZeroCoins(),
        'pendingCount' => null, 'countedAt' => null, 'pendingDeposit' => null, 'lastDeposit' => null];
}

function walletRequestCoins(mixed $value, bool $allowEmpty = false): array
{
    if (!is_array($value) || array_diff_key($value, XAR_WALLET_COIN_VALUES) !== []) walletInvalid();
    foreach ($value as $quantity) {
        if (!is_int($quantity) || $quantity < 0 || $quantity > 1000000) walletInvalid();
    }
    $coins = array_replace(walletZeroCoins(), $value);
    if (!$allowEmpty && array_sum($coins) === 0) walletInvalid();
    return $coins;
}

function walletRefillAllowance(int $fortune): array
{
    return array_replace(walletZeroCoins(), XAR_WALLET_REFILLS[$fortune]);
}

function walletCoinValue(array $coins): int
{
    $value = 0;
    foreach (XAR_WALLET_COIN_VALUES as $metal => $unit) $value += $coins[$metal] * $unit;
    return $value;
}

function walletCoinsForValue(int $value): array
{
    $coins = walletZeroCoins();
    foreach (array_reverse(XAR_WALLET_COIN_VALUES, true) as $metal => $unit) {
        $coins[$metal] = intdiv($value, $unit);
        $value %= $unit;
    }
    return $coins;
}

function walletCanonicalCoins(array $coins): array
{
    return walletCoinsForValue(walletCoinValue($coins));
}

// A secret theft can leave the known balance above the physical balance.
// Cap the estimate independently, without turning a credit into a count.
function walletKnownBalance(int $value): array
{
    return walletCoinsForValue(min($value, walletCoinValue(XAR_WALLET_CAPACITY)));
}

function walletCanonicalState(array $state): array
{
    foreach (['actual', 'counterfeit'] as $balance) $state[$balance] = walletCanonicalCoins($state[$balance]);
    $state['coins'] = walletKnownBalance(walletCoinValue($state['coins']));
    foreach (['pendingDeposit', 'lastDeposit'] as $entry) {
        if (isset($state[$entry]['coins'])) $state[$entry]['coins'] = walletCanonicalCoins($state[$entry]['coins']);
    }
    return $state;
}

function walletLockCharacter(PDO $connection, string $characterKey): array
{
    $statement = $connection->prepare('SELECT payload FROM application_domains WHERE domain_key = ? FOR UPDATE');
    $statement->execute([$characterKey]);
    $character = jsonColumn($statement->fetchColumn());
    if ($character === []) walletMissing();
    return $character;
}

function walletOwnsCharacter(array $identity, array $character): bool
{
    return ($identity['effective_mode'] ?? '') === 'player'
        && !empty($identity['id']) && ($character['ownerPlayerId'] ?? null) === $identity['id'];
}

function walletReadState(PDO $connection, string $characterKey): array
{
    $statement = $connection->prepare('SELECT payload FROM character_wallets WHERE character_key = ?');
    $statement->execute([$characterKey]);
    return walletCanonicalState(jsonColumn($statement->fetchColumn(), walletInitialState()));
}

function walletWriteState(PDO $connection, string $characterKey, array $state): void
{
    $pendingTimes = array_filter([$state['pendingCount']['requestedAt'] ?? null,
        $state['pendingDeposit']['requestedAt'] ?? null], 'is_int');
    $write = $connection->prepare(
        'INSERT INTO character_wallets (character_key, payload, pending_requested_at) VALUES (?, ?, ?) '
        . 'ON DUPLICATE KEY UPDATE payload = VALUES(payload), pending_requested_at = VALUES(pending_requested_at)'
    );
    $write->execute([$characterKey, json_encode(walletCanonicalState($state), JSON_THROW_ON_ERROR),
        $pendingTimes === [] ? null : min($pendingTimes)]);
}

function walletClearCharacterRequests(PDO $connection, string $characterKey): void
{
    $read = $connection->prepare('SELECT payload FROM character_wallets WHERE character_key = ?');
    $read->execute([$characterKey]);
    $state = jsonColumn($read->fetchColumn());
    if ($state === []) return;
    $state['pendingCount'] = $state['pendingDeposit'] = $state['lastDeposit'] = null;
    walletWriteState($connection, $characterKey, $state);
}

function walletOwnedEvent(array $character, array $state, string $key): ?array
{
    $record = $state[$key] ?? null;
    $accountId = $record['accountId'] ?? '';
    if ($accountId === '' || $accountId !== ($character['ownerPlayerId'] ?? null)) return null;
    unset($record['accountId']);
    if (isset($record['coins'])) $record['coins'] = walletCanonicalCoins($record['coins']);
    return $record;
}

function walletProjection(string $characterId, array $character, array $state, bool $canManage): array
{
    $fortune = normalizeApplicationFortune($character['fortune'] ?? null);
    $state = walletCanonicalState($state);
    return ['characterId' => $characterId, 'fortune' => $fortune,
        'capacity' => XAR_WALLET_CAPACITY, 'refill' => walletRefillAllowance($fortune), 'coins' => $state['coins'],
        'pendingCount' => walletOwnedEvent($character, $state, 'pendingCount'),
        'pendingDeposit' => walletOwnedEvent($character, $state, 'pendingDeposit'),
        'lastDeposit' => walletOwnedEvent($character, $state, 'lastDeposit'),
        'countedAt' => $state['countedAt'], ...($canManage ? ['actual' => $state['actual'],
            'counterfeit' => $state['counterfeit']] : [])];
}

function walletView(PDO $connection, array $identity, mixed $rawId): array
{
    $canManage = onlineIdentityIsGm($identity);
    if ($rawId === null) {
        if (!$canManage) walletGmOnly();
        $rows = $connection->query(
            'SELECT w.character_key, w.payload, c.payload AS character_payload FROM character_wallets w '
            . 'JOIN application_domains c ON c.domain_key = w.character_key '
            . 'WHERE w.pending_requested_at IS NOT NULL ORDER BY w.pending_requested_at, w.character_key'
        )->fetchAll(PDO::FETCH_ASSOC);
        $pendingCounts = $pendingDeposits = [];
        foreach ($rows as $row) {
            $character = jsonColumn($row['character_payload']);
            $state = jsonColumn($row['payload']);
            $entry = ['characterId' => substr($row['character_key'], strlen('character:')),
                'characterName' => $character['name'] ?? ''];
            $count = walletOwnedEvent($character, $state, 'pendingCount');
            $deposit = walletOwnedEvent($character, $state, 'pendingDeposit');
            if ($count !== null) $pendingCounts[] = [...$entry, ...$count];
            if ($deposit !== null) $pendingDeposits[] = [...$entry, ...$deposit];
        }
        $sort = static fn(array $left, array $right): int => ($left['requestedAt'] <=> $right['requestedAt'])
            ?: strcmp($left['characterId'], $right['characterId']);
        usort($pendingCounts, $sort);
        usort($pendingDeposits, $sort);
        return ['pendingCounts' => $pendingCounts, 'pendingDeposits' => $pendingDeposits];
    }
    $characterId = walletReference($rawId, 180);
    $statement = $connection->prepare(
        'SELECT c.payload AS character_payload, w.payload AS wallet_payload FROM application_domains c '
        . 'LEFT JOIN character_wallets w ON w.character_key = c.domain_key WHERE c.domain_key = ?'
    );
    $statement->execute(['character:' . $characterId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if ($row === false) walletMissing();
    $character = jsonColumn($row['character_payload']);
    if (!$canManage && !walletOwnsCharacter($identity, $character)) walletMissing();
    return ['wallet' => walletProjection($characterId, $character, jsonColumn($row['wallet_payload'], walletInitialState()),
        $canManage)];
}

function walletEmergencyBalances(PDO $connection, array $identity): object
{
    $query = "SELECT c.domain_key, w.payload AS wallet_payload FROM application_domains c "
        . "LEFT JOIN character_wallets w ON w.character_key = c.domain_key "
        . "WHERE c.domain_key LIKE 'character:%' "
        . "AND NULLIF(JSON_UNQUOTE(JSON_EXTRACT(c.payload, '$.ownerPlayerId')), '') NOT IN ('null', '') "
        . "AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(c.payload, '$.sheetKind')), '') != 'notes'";
    $all = onlineIdentityIsGm($identity);
    $statement = $connection->prepare($query . ($all ? '' : " AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.payload, '$.ownerPlayerId')) = ?"));
    $statement->execute($all ? [] : [$identity['id']]);
    $wallets = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $state = jsonColumn($row['wallet_payload'], walletInitialState());
        $wallets[substr($row['domain_key'], strlen('character:'))] = ['coins' => walletKnownBalance(walletCoinValue($state['coins']))];
    }
    return (object) $wallets;
}

function walletCredit(array &$state, array $coins): void
{
    $credit = walletCoinValue($coins);
    $actual = walletCoinValue($state['actual']) + $credit;
    if ($actual > walletCoinValue(XAR_WALLET_CAPACITY)) {
        throw new WalletError(409, 'wallet_capacity_exceeded', 'Cet ajout dépasse la capacité du porte-monnaie.');
    }
    $state['actual'] = walletCoinsForValue($actual);
    $state['coins'] = walletKnownBalance(walletCoinValue($state['coins']) + $credit);
}

function walletApplyAction(array &$state, string $action, array $coins, ?string $decisionId,
    array $character, int $now): void
{
    foreach (['pendingCount', 'pendingDeposit', 'lastDeposit'] as $key) {
        if (walletOwnedEvent($character, $state, $key) === null) $state[$key] = null;
    }
    switch ($action) {
        case 'refill':
            $capacity = walletCoinValue(XAR_WALLET_CAPACITY);
            $allowance = walletCoinValue(walletRefillAllowance(normalizeApplicationFortune($character['fortune'] ?? null)));
            $actual = walletCoinValue($state['actual']);
            $physicalCredit = min($allowance, max(0, $capacity - $actual));
            if ($physicalCredit > 0) walletCredit($state, walletCoinsForValue($physicalCredit));
            break;
        case 'credit':
            walletCredit($state, $coins);
            break;
        case 'withdraw':
        case 'steal':
            $debit = walletCoinValue($coins);
            $physicalLeft = walletCoinValue($state['actual']) - $debit;
            $visibleLeft = walletCoinValue($state['coins']) - $debit;
            if ($physicalLeft < 0 || ($action === 'withdraw' && $visibleLeft < 0)) {
                throw new WalletError(409, 'wallet_insufficient', 'Ce retrait n’a pas pu être effectué.');
            }
            $state['actual'] = walletCoinsForValue($physicalLeft);
            // Change preserves the face value of counterfeits. Spend the genuine value first.
            $state['counterfeit'] = walletCoinsForValue(min(walletCoinValue($state['counterfeit']), $physicalLeft));
            if ($action === 'withdraw') $state['coins'] = walletCoinsForValue($visibleLeft);
            break;
        case 'set-counterfeit':
            if (walletCoinValue($coins) > walletCoinValue($state['actual'])) walletInvalid();
            $state['counterfeit'] = walletCanonicalCoins($coins);
            break;
        case 'request-count':
            $state['pendingCount'] ??= ['id' => bin2hex(random_bytes(16)), 'requestedAt' => $now,
                'accountId' => $character['ownerPlayerId']];
            break;
        case 'approve-count':
        case 'reject-count':
            if (($state['pendingCount']['id'] ?? null) !== $decisionId) {
                throw new WalletError(409, 'wallet_count_unavailable', 'Ce comptage n’est plus en attente.');
            }
            $state['pendingCount'] = null;
            if ($action === 'approve-count') {
                $state['coins'] = walletKnownBalance(walletCoinValue($state['actual']));
                $state['countedAt'] = $now;
            }
            break;
        case 'request-deposit':
            if ($state['pendingDeposit'] !== null) {
                throw new WalletError(409, 'wallet_deposit_pending', 'Un ajout est déjà en attente de validation.');
            }
            $state['pendingDeposit'] = ['id' => bin2hex(random_bytes(16)), 'requestedAt' => $now,
                'accountId' => $character['ownerPlayerId'], 'coins' => walletCanonicalCoins($coins)];
            break;
        case 'approve-deposit':
        case 'reject-deposit':
            $pending = $state['pendingDeposit'];
            if (($pending['id'] ?? null) !== $decisionId) {
                throw new WalletError(409, 'wallet_deposit_unavailable', 'Cet ajout n’est plus en attente.');
            }
            $approved = $action === 'approve-deposit';
            if ($approved) walletCredit($state, $pending['coins']);
            $state['lastDeposit'] = ['id' => $pending['id'], 'decidedAt' => $now, 'accountId' => $pending['accountId'],
                'status' => $approved ? 'approved' : 'rejected', 'coins' => $pending['coins']];
            $state['pendingDeposit'] = null;
            break;
    }
}

function walletCommand(PDO $connection, array $identity, array $body): array
{
    $characterId = walletReference($body['characterId'] ?? null, 180);
    $requestId = walletReference($body['requestId'] ?? null, 80);
    $action = $body['action'] ?? null;
    $recovering = $action === 'import-balance';
    $playerOnly = in_array($action, ['withdraw', 'request-count', 'request-deposit'], true);
    if (!$recovering && !$playerOnly && !in_array($action, ['credit', 'refill', 'steal', 'set-counterfeit', 'approve-count', 'reject-count',
        'approve-deposit', 'reject-deposit'], true)) {
        walletInvalid();
    }
    $canManage = onlineIdentityIsGm($identity);
    if (!$recovering && !$playerOnly && !$canManage) walletGmOnly();
    $coins = $recovering || in_array($action, ['withdraw', 'credit', 'steal', 'set-counterfeit', 'request-deposit'], true)
        ? walletRequestCoins($body['coins'] ?? null, $recovering || $action === 'set-counterfeit') : [];
    $expected = $recovering ? walletCoinValue(walletRequestCoins($body['expectedCoins'] ?? null, true)) : null;
    if (($recovering || $action === 'request-deposit') && walletCoinValue($coins) > walletCoinValue(XAR_WALLET_CAPACITY)) walletInvalid();
    $decisionId = match ($action) {
        'approve-count', 'reject-count' => walletReference($body['countRequestId'] ?? null, 80),
        'approve-deposit', 'reject-deposit' => walletReference($body['depositRequestId'] ?? null, 80),
        default => null,
    };
    $signature = hash('sha256', json_encode($recovering ? [$action, $coins, $expected] : [$action, $coins, $decisionId], JSON_THROW_ON_ERROR));
    $characterKey = 'character:' . $characterId;
    $connection->beginTransaction();
    try {
        // Lock the authority record so a concurrent reassignment cannot overtake the ownership check.
        $character = walletLockCharacter($connection, $characterKey);
        if (($playerOnly || ($recovering && !$canManage)) && !walletOwnsCharacter($identity, $character)) walletMissing();
        $state = walletReadState($connection, $characterKey);
        $receiptKey = [$characterKey, $identity['id'], $requestId];
        $receipt = $connection->prepare(
            'SELECT signature FROM character_wallet_receipts WHERE character_key = ? AND account_id = ? AND request_id = ?'
        );
        $receipt->execute($receiptKey);
        $previousSignature = $receipt->fetchColumn();
        if (is_string($previousSignature)) {
            if (!hash_equals($previousSignature, $signature)) {
                throw new WalletError(409, 'wallet_request_conflict', 'Cette référence de demande a déjà été utilisée.');
            }
        } else {
            $now = (int) floor(microtime(true) * 1000);
            if ($recovering) {
                $known = walletCoinValue($state['coins']);
                if ($known !== $expected) {
                    throw new WalletError(409, 'wallet_balance_changed', 'La bourse a changé. Vérifiez le solde actuel.');
                }
                $delta = walletCoinValue($coins) - $known;
                if ($delta !== 0) walletApplyAction($state, $delta < 0 ? 'withdraw' : ($canManage ? 'credit' : 'request-deposit'),
                    walletCoinsForValue(abs($delta)), null, $character, $now);
            } else walletApplyAction($state, $action, $coins, $decisionId, $character, $now);
            walletWriteState($connection, $characterKey, $state);
            $saveReceipt = $connection->prepare(
                'INSERT INTO character_wallet_receipts (character_key, account_id, request_id, signature) VALUES (?, ?, ?, ?)'
            );
            $saveReceipt->execute([...$receiptKey, $signature]);
        }
        $result = walletProjection($characterId, $character, $state, $canManage);
        $connection->commit();
        return ['wallet' => $result];
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function serveWallet(PDO $connection, string $method, bool $headOnly): never
{
    requireMethod($method, ['GET', 'HEAD', 'POST']);
    $identity = requireIdentity($connection);
    ensureDomainStoreInitialized($connection);
    try {
        $body = $method === 'POST' ? readJsonBody() : null;
        $result = $body !== null ? walletCommand($connection, $identity, $body)
            : (($_GET['mode'] ?? null) === 'emergency'
                ? ['wallets' => walletEmergencyBalances($connection, $identity)]
                : walletView($connection, $identity, $_GET['characterId'] ?? null));
        sendJson(200, ['ok' => true, ...$result], $headOnly);
    } catch (WalletError $error) {
        sendError($error->status, $error->getMessage(), $error->reason);
    }
}
