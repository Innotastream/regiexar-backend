<?php

declare(strict_types=1);
require_once __DIR__ . '/private-table.php';
require_once __DIR__ . '/wallet-theft.php';
require_once __DIR__ . '/wallet-payment.php';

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
    return ['actual' => walletZeroCoins(), 'coins' => walletZeroCoins(), 'counterfeit' => walletZeroCoins(), 'observedMintValue' => 0,
        'pouch' => walletZeroCoins(), 'pouchMint' => walletZeroCoins(), 'knownPouch' => walletZeroCoins(),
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

function walletRequestBalance(mixed $value): array
{
    // Resetting to zero must be explicit, not the result of an empty form.
    if ($value === []) walletInvalid();
    $coins = walletRequestCoins($value, true);
    if (walletCoinValue($coins) > walletCoinValue(XAR_WALLET_CAPACITY)) walletInvalid();
    return $coins;
}

function walletCoinSnapshot(mixed $value): array
{
    if (!is_array($value) || count($value) !== count(XAR_WALLET_COIN_VALUES)) walletInvalid();
    return walletRequestBalance($value);
}

function walletSelection(array $body): array
{
    $metal = $body['metal'] ?? null;
    $ordinal = $body['ordinal'] ?? null;
    $faces = $body['expectedFaces'] ?? null;
    // Two independent sets of change can hold 198 copper, 198 silver and 98 gold (494 bits).
    if (!is_string($metal) || !isset(XAR_WALLET_COIN_VALUES[$metal]) || !is_int($ordinal) || $ordinal < 0
        || $ordinal >= ($metal === 'gold' ? 100 : 198) || !is_string($faces) || strlen($faces) > 84) walletInvalid();
    return [$metal, $ordinal, walletCoinSnapshot($body['expectedCoins'] ?? null), $faces];
}

function walletRefillAllowance(int $fortune): array
{
    return array_replace(walletZeroCoins(), XAR_WALLET_REFILLS[$fortune]);
}

function walletRefillValue(array $character): int
{
    return walletCoinValue(walletRefillAllowance(normalizeApplicationFortune($character['fortune'] ?? null)));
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

function walletMainCapacity(array $state): int
{
    return walletCoinValue(XAR_WALLET_CAPACITY) - walletCoinValue($state['pouch'] ?? walletZeroCoins());
}

function walletVisibleCapacity(array $state): int
{
    $knownPouch = $state['knownPouch'] ?? $state['pouch'] ?? walletZeroCoins();
    return walletCoinValue(XAR_WALLET_CAPACITY) - walletCoinValue($knownPouch);
}

function walletCheckCapacity(array $state, int $value, bool $visible = false): void
{
    if ($value > ($visible ? walletVisibleCapacity($state) : walletMainCapacity($state))) {
        throw new WalletError(409, 'wallet_capacity_exceeded', 'Cet ajout dépasse la capacité du porte-monnaie.');
    }
}

// A secret theft can leave the known balance above the physical balance.
// Cap the estimate independently, without turning a credit into a count.
function walletKnownBalance(int $value, array $state): array
{
    return walletCoinsForValue(min($value, walletVisibleCapacity($state)));
}

function walletObservedMintValue(array $state): int
{
    $value = $state['observedMintValue'] ?? null;
    return min(walletCoinValue($state['coins']), is_int($value) ? max(0, $value) : walletCoinValue($state['counterfeit']));
}

// Persist the two values as before. Make change separately so a genuine coin never contains forged copper.
function walletPhysicalCoins(int $total, int $forged): array
{
    if ($forged < 0 || $forged > $total) throw new WalletError(500, 'wallet_unavailable', 'Le porte-monnaie est indisponible.');
    $result = walletCoinsForValue($total - $forged);
    if ($forged) foreach (walletCoinsForValue($forged) as $metal => $quantity) $result[$metal] += $quantity;
    return $result;
}

function walletActualCoins(array $state): array
{
    return walletPhysicalCoins(walletCoinValue($state['actual']), walletCoinValue($state['counterfeit']));
}

function walletObservedCoins(array $state): array
{
    return walletPhysicalCoins(walletCoinValue($state['coins']), $state['observedMintValue']);
}

function walletCoinFaces(array $coins, int $observed): string
{
    if (!$observed) return '';
    $bytes = array_fill(0, intdiv(array_sum($coins) + 7, 8), 0);
    $offset = 0;
    foreach (array_reverse(walletCoinsForValue($observed), true) as $metal => $count) {
        for ($i = $offset; $i < $offset + $count; ++$i) $bytes[intdiv($i, 8)] |= 1 << ($i % 8);
        $offset += $coins[$metal];
    }
    return base64_encode(pack('C*', ...$bytes));
}

function walletCanonicalState(array $state): array
{
    // Keep physical denominations separate from the owner's last observed contents.
    $pouch = $state['pouch'] ?? walletZeroCoins();
    $knownPouch = $state['knownPouch'] ?? $pouch;
    $mintByMetal = $state['pouchMint'] ?? walletZeroCoins();
    $state['pouch'] = $state['pouchMint'] = $state['knownPouch'] = [];
    foreach (XAR_WALLET_COIN_VALUES as $metal => $unit) {
        $count = $pouch[$metal] ?? null;
        $knownCount = $knownPouch[$metal] ?? null;
        $mint = $mintByMetal[$metal] ?? null;
        if (!is_int($count) || $count < 0 || !is_int($knownCount) || $knownCount < $count
            || !is_int($mint) || $mint < 0 || $mint > $count * $unit) {
            throw new WalletError(500, 'wallet_unavailable', 'Le porte-monnaie est indisponible.');
        }
        $state['pouch'][$metal] = $count;
        $state['knownPouch'][$metal] = $knownCount;
        $state['pouchMint'][$metal] = $mint;
    }
    foreach (['actual', 'counterfeit'] as $balance) $state[$balance] = walletCanonicalCoins($state[$balance]);
    if (walletCoinValue($state['counterfeit']) > walletCoinValue($state['actual'])
        || walletCoinValue($state['actual']) > walletMainCapacity($state)
        || walletCoinValue($state['knownPouch']) > walletCoinValue(XAR_WALLET_CAPACITY)) {
        throw new WalletError(500, 'wallet_unavailable', 'Le porte-monnaie est indisponible.');
    }
    $state['coins'] = walletKnownBalance(walletCoinValue($state['coins']), $state);
    $state['observedMintValue'] = walletObservedMintValue($state);
    foreach (['pendingDeposit', 'lastDeposit', 'pendingPayment', 'lastPayment'] as $entry) {
        if (isset($state[$entry]['coins'])) $state[$entry]['coins'] = walletCanonicalCoins($state[$entry]['coins']);
    }
    return $state;
}

// A real sheet can be managed before assignment. Notes and independent clones have no wallet.
function walletCharacterEligible(array $sheet): bool
{
    if ($sheet === [] || ($sheet['sheetKind'] ?? 'character') !== 'character') return false;
    foreach (['independentClone', 'cloneSourceCharacterId', 'cloneSourceTokenId'] as $key) {
        if (!in_array($sheet[$key] ?? false, [false, 0, ''], true)) return false;
    }
    return true;
}

function walletLockCharacter(PDO $connection, string $characterKey): array
{
    $statement = $connection->prepare('SELECT payload FROM application_domains WHERE domain_key = ? FOR UPDATE');
    $statement->execute([$characterKey]);
    $character = jsonColumn($statement->fetchColumn());
    if (!walletCharacterEligible($character)) walletMissing();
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
        $state['pendingDeposit']['requestedAt'] ?? null, $state['pendingPayment']['requestedAt'] ?? null], 'is_int');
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
    unset($state['pendingPayment'], $state['lastPayment']);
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
    $observedCoins = walletObservedCoins($state);
    $pouch = $state[$canManage ? 'pouch' : 'knownPouch'];
    $hasPouch = array_sum($pouch) > 0;
    $payment = walletOwnedEvent($character, $state, 'pendingPayment');
    $lastPayment = walletOwnedEvent($character, $state, 'lastPayment');
    return ['characterId' => $characterId, 'fortune' => $fortune,
        'capacity' => XAR_WALLET_CAPACITY, 'refill' => walletRefillAllowance($fortune), 'coins' => $observedCoins,
        ...($state['observedMintValue'] > 0 ? ['coinFaces' => walletCoinFaces($observedCoins, $state['observedMintValue'])] : []),
        ...($hasPouch ? ['pouch' => $pouch] : []),
        ...($canManage && $state['knownPouch'] !== $pouch ? ['knownPouch' => $state['knownPouch']] : []),
        ...($canManage && $hasPouch ? ['pouchCounterfeit' => walletCoinsForValue(array_sum($state['pouchMint']))] : []),
        'pendingCount' => walletOwnedEvent($character, $state, 'pendingCount'),
        'pendingDeposit' => walletOwnedEvent($character, $state, 'pendingDeposit'),
        'lastDeposit' => walletOwnedEvent($character, $state, 'lastDeposit'),
        ...($payment === null ? [] : ['pendingPayment' => $payment]),
        ...($lastPayment === null ? [] : ['lastPayment' => $lastPayment]),
        'countedAt' => $state['countedAt'], ...($canManage ? ['actual' => walletActualCoins($state),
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
        $pendingCounts = $pendingDeposits = $pendingPayments = [];
        foreach ($rows as $row) {
            $character = jsonColumn($row['character_payload']);
            if (!walletCharacterEligible($character)) continue;
            $state = jsonColumn($row['payload']);
            $entry = ['characterId' => substr($row['character_key'], strlen('character:')),
                'characterName' => $character['name'] ?? ''];
            $count = walletOwnedEvent($character, $state, 'pendingCount');
            $deposit = walletOwnedEvent($character, $state, 'pendingDeposit');
            $payment = walletOwnedEvent($character, $state, 'pendingPayment');
            if ($count !== null) $pendingCounts[] = [...$entry, ...$count];
            if ($deposit !== null) $pendingDeposits[] = [...$entry, ...$deposit];
            if ($payment !== null) $pendingPayments[] = [...$entry, ...$payment];
        }
        $sort = static fn(array $left, array $right): int => ($left['requestedAt'] <=> $right['requestedAt'])
            ?: strcmp($left['characterId'], $right['characterId']);
        usort($pendingCounts, $sort);
        usort($pendingDeposits, $sort);
        usort($pendingPayments, $sort);
        return ['pendingCounts' => $pendingCounts, 'pendingDeposits' => $pendingDeposits,
            ...($pendingPayments ? ['pendingPayments' => $pendingPayments] : [])];
    }
    $characterId = walletReference($rawId, 180);
    [$character, $state] = walletSnapshot($connection, $identity, $characterId, $canManage);
    return ['wallet' => walletProjection($characterId, $character, $state, $canManage)];
}

// Check ownership and contents in the same consistent read, without locking the character.
function walletSnapshot(PDO $connection, array $identity, string $characterId, bool $canManage): array
{
    $statement = $connection->prepare(
        'SELECT c.payload AS character_payload, w.payload AS wallet_payload FROM application_domains c '
        . 'LEFT JOIN character_wallets w ON w.character_key = c.domain_key WHERE c.domain_key = ?'
    );
    $statement->execute(['character:' . $characterId]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    if ($row === false) walletMissing();
    $character = jsonColumn($row['character_payload']);
    if (!walletCharacterEligible($character) || (!$canManage && !walletOwnsCharacter($identity, $character))) walletMissing();
    return [$character, jsonColumn($row['wallet_payload'], walletInitialState())];
}

function walletEmergencyBalances(PDO $connection, array $identity): object
{
    $query = "SELECT c.domain_key, w.payload AS wallet_payload FROM application_domains c "
        . "LEFT JOIN character_wallets w ON w.character_key = c.domain_key "
        . "WHERE c.domain_key LIKE 'character:%' "
        . "AND NULLIF(JSON_UNQUOTE(JSON_EXTRACT(c.payload, '$.ownerPlayerId')), '') NOT IN ('null', '') "
        . 'AND ' . XAR_PRIVATE_CHARACTER_FILTER;
    $all = onlineIdentityIsGm($identity);
    $statement = $connection->prepare($query . ($all ? '' : " AND BINARY JSON_UNQUOTE(JSON_EXTRACT(c.payload, '$.ownerPlayerId')) = ?"));
    $statement->execute($all ? [] : [$identity['id']]);
    $wallets = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $state = jsonColumn($row['wallet_payload'], walletInitialState());
        $wallets[substr($row['domain_key'], strlen('character:'))] = ['coins' => walletObservedCoins(walletCanonicalState($state))];
    }
    return (object) $wallets;
}

function walletCredit(array &$state, array $coins): void
{
    $credit = walletCoinValue($coins);
    $actual = walletCoinValue($state['actual']) + $credit;
    walletCheckCapacity($state, $actual);
    $state['actual'] = walletCoinsForValue($actual);
    $state['coins'] = walletKnownBalance(walletCoinValue($state['coins']) + $credit, $state);
}

// Zero means a genuine coin. Null means the selection is stale or no physical match remains.
function walletSelectedCoinShare(array $state, array $selection): ?int
{
    [$metal, $ordinal, $expected, $faces] = $selection;
    $observed = $state['observedMintValue'];
    if (walletObservedCoins($state) !== $expected || $ordinal >= $expected[$metal]
        || $faces !== walletCoinFaces($expected, $observed)) return null;

    // A hidden debit can leave different counts. Only remove an equivalent physical coin.
    $forged = $ordinal < walletCoinsForValue($observed)[$metal];
    $actualForged = $state['counterfeit'][$metal];
    if ($forged) return $actualForged > 0 ? XAR_WALLET_COIN_VALUES[$metal] : null;
    return walletActualCoins($state)[$metal] > $actualForged ? 0 : null;
}

function walletTakeCoin(array &$state, string $action, array $selection): void
{
    $part = walletSelectedCoinShare($state, $selection);
    if ($part === null) {
        throw new WalletError(409, 'wallet_balance_changed', 'Cette pièce est indisponible. Vérifiez la bourse.');
    }
    if ($action === 'isolate-coin' && $part === 0) {
        throw new WalletError(409, 'wallet_coin_genuine', 'Seules les pièces contrefaites peuvent être mises de côté.');
    }
    [$metal] = $selection;
    if ($action === 'isolate-coin') {
        walletIsolateCounterfeit($state, $metal);
        return;
    }
    walletRemoveSelectedValue($state, XAR_WALLET_COIN_VALUES[$metal], $part);
}

function walletRemoveSelectedValue(array &$state, int $value, int $forged): void
{
    // Never reveal a hidden theft or increase the remembered total to fund a transfer.
    if ($value > walletCoinValue($state['coins'])) {
        throw new WalletError(409, 'wallet_balance_changed', 'Le solde connu est insuffisant. Faites compter les pièces avant de réessayer.');
    }
    foreach (['actual', 'coins'] as $balance) {
        $state[$balance] = walletCoinsForValue(walletCoinValue($state[$balance]) - $value);
    }
    $state['observedMintValue'] = max(0, $state['observedMintValue'] - $forged);
    $state['counterfeit'] = walletCoinsForValue(walletCoinValue($state['counterfeit']) - $forged);
}

function walletIsolateCounterfeit(array &$state, string $metal): void
{
    // The inspected coin must actually exist in this metal. Never make change.
    if (!$state['counterfeit'][$metal]) {
        throw new WalletError(409, 'wallet_coin_genuine', 'Seules les pièces contrefaites peuvent être mises de côté.');
    }
    $value = XAR_WALLET_COIN_VALUES[$metal];
    walletRemoveSelectedValue($state, $value, $value);
    ++$state['pouch'][$metal];
    ++$state['knownPouch'][$metal];
    $state['pouchMint'][$metal] += $value;
}

function walletDebitPouch(array &$state, array $coins): void
{
    foreach ($coins as $metal => $count) {
        if ($count > $state['pouch'][$metal]) {
            throw new WalletError(409, 'wallet_insufficient', 'La pochette ne contient pas ces pièces.');
        }
    }
    foreach (XAR_WALLET_COIN_VALUES as $metal => $unit) {
        $state['pouch'][$metal] -= $coins[$metal];
        $state['knownPouch'][$metal] -= $coins[$metal];
        $state['pouchMint'][$metal] = min($state['pouchMint'][$metal], $state['pouch'][$metal] * $unit);
    }
}

function walletDebit(array &$state, array $coins, bool $visible): void
{
    $debit = walletCoinValue($coins);
    $physicalLeft = walletCoinValue($state['actual']) - $debit;
    $visibleLeft = walletCoinValue($state['coins']) - $debit;
    if ($physicalLeft < 0 || ($visible && $visibleLeft < 0)) {
        throw new WalletError(409, 'wallet_insufficient', 'Ce retrait n’a pas pu être effectué.');
    }
    // Both physical and remembered balances spend genuine money first.
    $state['actual'] = walletCoinsForValue($physicalLeft);
    $state['counterfeit'] = walletCoinsForValue(min(walletCoinValue($state['counterfeit']), $physicalLeft));
    if ($visible) $state['coins'] = walletCoinsForValue($visibleLeft);
}

function walletApplyAction(array &$state, string $action, array $coins, ?string $decisionId,
    array $character, int $now): void
{
    // Capture the previous appearance before a hidden theft can reduce actual counterfeits.
    $observed = walletObservedMintValue($state);
    foreach (['pendingCount', 'pendingDeposit', 'lastDeposit'] as $key) {
        if (walletOwnedEvent($character, $state, $key) === null) $state[$key] = null;
    }
    foreach (['pendingPayment', 'lastPayment'] as $key) {
        if (walletOwnedEvent($character, $state, $key) === null) unset($state[$key]);
    }
    switch ($action) {
        case 'refill':
            $capacity = walletMainCapacity($state);
            $allowance = walletRefillValue($character);
            $actual = walletCoinValue($state['actual']);
            $physicalCredit = min($allowance, max(0, $capacity - $actual));
            if ($physicalCredit > 0) walletCredit($state, walletCoinsForValue($physicalCredit));
            break;
        case 'credit':
            walletCredit($state, $coins);
            break;
        case 'set-balance':
            // Only a count reveals the true total. Apply the visible change to the player's estimate.
            $target = walletCoinValue($coins);
            walletCheckCapacity($state, $target);
            $delta = $target - walletCoinValue($state['actual']);
            $state['actual'] = walletCoinsForValue($target);
            $state['coins'] = walletKnownBalance(max(0, walletCoinValue($state['coins']) + $delta), $state);
            $state['counterfeit'] = walletCoinsForValue(min(walletCoinValue($state['counterfeit']), $target));
            break;
        case 'withdraw':
        case 'steal':
            walletDebit($state, $coins, $action === 'withdraw');
            break;
        case 'set-counterfeit':
            if (walletCoinValue($coins) > walletCoinValue($state['actual'])) walletInvalid();
            $state['counterfeit'] = walletCanonicalCoins($coins);
            $observed = walletCoinValue($state['counterfeit']);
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
                $state['knownPouch'] = $state['pouch'];
                $state['coins'] = walletKnownBalance(walletCoinValue($state['actual']), $state);
                $state['countedAt'] = $now;
                $observed = walletCoinValue($state['counterfeit']);
            }
            break;
        case 'request-payment':
            if (isset($state['pendingPayment'])) {
                throw new WalletError(409, 'wallet_payment_pending', 'Un paiement est déjà en attente de validation.');
            }
            if (walletCoinValue($coins) > walletCoinValue($state['coins'])) {
                throw new WalletError(409, 'wallet_insufficient', 'Ce paiement dépasse le solde de la bourse.');
            }
            $state['pendingPayment'] = ['id' => bin2hex(random_bytes(16)), 'requestedAt' => $now,
                'accountId' => $character['ownerPlayerId'], 'coins' => walletCanonicalCoins($coins)];
            break;
        case 'request-deposit':
            walletCheckCapacity($state, walletCoinValue($coins), visible: true);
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
    $state['observedMintValue'] = min($observed, walletCoinValue($state['coins']));
}

function walletCommand(PDO $connection, array $identity, array $body, ?callable $draw = null): array
{
    $requestId = walletReference($body['requestId'] ?? null, 80);
    $action = $body['action'] ?? null;
    if (in_array($action, ['creature-read', 'creature-set'], true)) return walletConfigureCreature($connection, $identity, $requestId, $body);
    $characterId = $action === 'pickpocket' && !array_key_exists('characterId', $body)
        ? '' : walletReference($body['characterId'] ?? null, 180);
    if ($action === 'pickpocket') return walletPickpocket($connection, $identity, $characterId, $requestId, $body);
    if ($action === 'inspect-coin') {
        $selection = walletSelection($body);
        [, $state] = walletSnapshot($connection, $identity, $characterId, canManage: false);
        return ['available' => walletSelectedCoinShare(walletCanonicalState($state), $selection) !== null];
    }
    $recovering = $action === 'import-balance';
    $setting = $action === 'set-balance';
    $discardPouch = $action === 'discard-pouch';
    $isolate = $action === 'isolate-counterfeit';
    if (($discardPouch || $isolate) && strlen($requestId) < 16) walletInvalid();
    $boundPouch = $discardPouch || $isolate || $action === 'debit-pouch' || ($action === 'refill' && array_key_exists('expectedPouch', $body));
    $guardedRefill = $action === 'refill' && ($boundPouch || array_key_exists('expectedActual', $body) || array_key_exists('expectedRefill', $body));
    $taking = in_array($action, ['isolate-coin', 'discard-coin'], true);
    $playerOnly = $taking || $discardPouch || in_array($action, ['withdraw', 'request-count', 'request-deposit', 'request-payment'], true);
    if (!$recovering && !$playerOnly && !in_array($action, ['credit', 'set-balance', 'refill', 'steal', 'set-counterfeit', 'isolate-counterfeit', 'debit-pouch',
        'approve-count', 'reject-count', 'approve-deposit', 'reject-deposit', 'approve-payment', 'reject-payment'], true)) {
        walletInvalid();
    }
    $canManage = onlineIdentityIsGm($identity);
    if (!$recovering && !$playerOnly && !$canManage) walletGmOnly();
    $coins = match ($action) {
        'set-balance' => walletRequestBalance($body['coins'] ?? null),
        'withdraw', 'credit', 'steal', 'set-counterfeit', 'request-deposit', 'request-payment', 'import-balance', 'debit-pouch', 'isolate-counterfeit' =>
            walletRequestCoins($body['coins'] ?? null, $recovering || $action === 'set-counterfeit'),
        default => [],
    };
    $selection = $taking ? walletSelection($body) : null;
    if ($isolate && (count($body['coins']) !== count(XAR_WALLET_COIN_VALUES) || array_sum($coins) !== 1)) walletInvalid();
    $expectedPhysical = $isolate ? walletCoinSnapshot($body['expectedActual'] ?? null) : null;
    $expectedCounterfeit = $isolate ? walletCoinSnapshot($body['expectedCounterfeit'] ?? null) : null;
    $expectedPouch = $boundPouch ? walletCoinSnapshot($body['expectedPouch'] ?? null) : null;
    $expectedActual = $setting || $guardedRefill ? walletCoinValue(walletRequestBalance($body['expectedActual'] ?? null)) : null;
    $expectedRefill = $guardedRefill ? walletCoinValue(walletRequestBalance($body['expectedRefill'] ?? null)) : null;
    $expected = $recovering ? walletCoinValue(walletRequestCoins($body['expectedCoins'] ?? null, true)) : null;
    if (($recovering || $action === 'request-deposit' || $action === 'request-payment')
        && walletCoinValue($coins) > walletCoinValue(XAR_WALLET_CAPACITY)) walletInvalid();
    $decisionId = match ($action) {
        'approve-count', 'reject-count' => walletReference($body['countRequestId'] ?? null, 80),
        'approve-deposit', 'reject-deposit' => walletReference($body['depositRequestId'] ?? null, 80),
        'approve-payment', 'reject-payment' => walletReference($body['paymentRequestId'] ?? null, 80),
        default => null,
    };
    $signatureData = match (true) {
        $taking => [$action, ...$selection],
        $isolate => [$action, $coins, $expectedPhysical, $expectedCounterfeit, $expectedPouch],
        $discardPouch => [$action, $expectedPouch],
        $action === 'debit-pouch' => [$action, $coins, $expectedPouch],
        $boundPouch => [$action, $coins, $expectedActual, $expectedRefill, $expectedPouch],
        $setting, $guardedRefill => [$action, $coins, $expectedActual, $expectedRefill],
        $recovering => [$action, $coins, $expected],
        default => [$action, $coins, $decisionId],
    };
    $signature = hash('sha256', json_encode($signatureData, JSON_THROW_ON_ERROR));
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
            if (($boundPouch && $expectedPouch !== $state[$discardPouch ? 'knownPouch' : 'pouch'])
                || ($action === 'refill' && !$boundPouch && array_sum($state['pouch']) > 0)) {
                throw new WalletError(409, 'wallet_balance_changed', 'La pochette a changé. Vérifiez le nouveau montant.');
            }
            if (($expectedActual !== null && walletCoinValue($state['actual']) !== $expectedActual)
                || ($isolate && (walletActualCoins($state) !== $expectedPhysical || $state['counterfeit'] !== $expectedCounterfeit))
                || ($guardedRefill && walletRefillValue($character) !== $expectedRefill)) {
                throw new WalletError(409, 'wallet_balance_changed', 'La bourse ou la recharge a changé. Vérifiez le nouveau montant.');
            }
            if ($taking) {
                walletTakeCoin($state, $action, $selection);
            } elseif ($isolate) {
                walletIsolateCounterfeit($state, array_search(1, $coins, true));
            } elseif ($action === 'approve-payment' || $action === 'reject-payment') {
                walletDecidePayment($connection, $state, $character, $identity['id'], $decisionId,
                    $action === 'approve-payment', $now, $draw ?? 'random_int');
            } elseif ($discardPouch) {
                $state['knownPouch'] = $state['pouch'] = $state['pouchMint'] = walletZeroCoins();
            } elseif ($action === 'debit-pouch') {
                walletDebitPouch($state, $coins);
            } elseif ($recovering) {
                walletCheckCapacity($state, walletCoinValue($coins), visible: true);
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
