<?php

declare(strict_types=1);

const XAR_THEFT_SIZES = [
    'small' => [0, 2, 5],
    'medium' => [10, 6, 11],
    'large' => [20, 12, 25],
];

function walletTheftCharacter(array $sheet): bool
{
    return ($sheet['sheetKind'] ?? 'character') === 'character'
        && validApplicationDomainIdentifier($sheet['ownerPlayerId'] ?? null, 128)
        && empty($sheet['independentClone']) && empty($sheet['cloneSourceCharacterId']) && empty($sheet['cloneSourceTokenId']);
}

function walletTheftThreshold(array $sheet, string $key): int
{
    $stat = applicationResolveCharacterStat(applicationEffectiveCharacterStats($sheet), 'character-stat-' . $key);
    if ($stat === null) throw new WalletError(409, 'wallet_stat_missing', 'La caractéristique requise est indisponible.');
    return (int) $stat['value'];
}

// Use the standard rankings without creating a shared duel, history entry or map event.
function walletWinsTheft(array $actor, array $target, int $penalty, callable $draw): bool
{
    $dexterity = walletTheftThreshold($actor, 'dexterity');
    $instinct = walletTheftThreshold($target, 'instinct');
    $attempt = classifyOnlineD100Outcome($draw(1, 100), $dexterity, -$penalty, $penalty);
    $defense = classifyOnlineD100Outcome($draw(1, 100), $instinct);
    return $attempt['success'] && (!empty($attempt['breaksOpposition']) || !onlineDefenderWinsOpposition($attempt, $defense));
}

// Each coin that fits is equally likely within its compartment, regardless of face value.
function walletDrawCoin(array &$stock, array &$mint, int $room, callable $draw): ?array
{
    $eligible = 0;
    foreach (XAR_WALLET_COIN_VALUES as $metal => $unit) {
        if ($unit <= $room) $eligible += $stock[$metal];
    }
    if (!$eligible) return null;
    $ordinal = $draw(0, $eligible - 1);
    foreach (XAR_WALLET_COIN_VALUES as $metal => $unit) {
        if ($unit > $room) continue;
        if ($ordinal < $stock[$metal]) {
            $part = max(0, min($unit, $mint[$metal] - $ordinal * $unit));
            --$stock[$metal];
            $mint[$metal] -= $part;
            return [$metal, $unit, $part];
        }
        $ordinal -= $stock[$metal];
    }
    throw new LogicException('Invalid coin draw.');
}

function walletTransferTheft(array &$actor, array &$target, int $count, callable $draw): array
{
    $taken = walletZeroCoins();
    $room = walletMainCapacity($actor) - walletCoinValue($actor['actual']);
    $mint = walletMintByMetal($target['actual'], walletCoinValue($target['counterfeit']));
    $forged = 0;
    for ($i = 0; $i < $count && $room > 0; ++$i) {
        $pouchFirst = $draw(1, 100) <= 75;
        $coin = $pouchFirst
            ? walletDrawCoin($target['pouch'], $target['pouchMint'], $room, $draw)
                ?? walletDrawCoin($target['actual'], $mint, $room, $draw)
            : walletDrawCoin($target['actual'], $mint, $room, $draw)
                ?? walletDrawCoin($target['pouch'], $target['pouchMint'], $room, $draw);
        if ($coin === null) break;
        [$metal, $unit, $part] = $coin;
        ++$taken[$metal];
        $room -= $unit;
        $forged += $part;
    }
    // Never update the target's observed balances or impressions before an approved count.
    $target['counterfeit'] = walletCoinsForValue(array_sum($mint));
    walletCredit($actor, $taken);
    $actor['counterfeit'] = walletCoinsForValue(walletCoinValue($actor['counterfeit']) + $forged);
    $actor['observedMintValue'] = min(walletCoinValue($actor['coins']), $actor['observedMintValue'] + $forged);
    return $taken;
}

function walletTheftReceiptConflict(): never
{
    throw new WalletError(409, 'wallet_request_conflict', 'Cette référence de demande a déjà été utilisée.');
}

function walletPreviousTheft(PDO $connection, array $receiptKey, string $signature): ?array
{
    [$characterKey, $accountId, $requestId] = $receiptKey;
    $read = $connection->prepare(
        'SELECT w.signature, p.signature AS result_signature, p.result FROM character_wallet_receipts w '
        . "LEFT JOIN private_table_receipts p ON p.account_id=w.account_id AND p.role_key='p' AND p.request_id=w.request_id "
        . 'WHERE w.character_key=? AND w.account_id=? AND w.request_id=?'
    );
    $read->execute([$characterKey, $accountId, $requestId]);
    $row = $read->fetch(PDO::FETCH_ASSOC);
    if ($row === false) return null;
    if ($row['signature'] !== $signature || $row['result_signature'] !== $signature) walletTheftReceiptConflict();
    $result = jsonColumn($row['result']);
    if (!is_bool($result['success'] ?? null)) walletTheftReceiptConflict();
    return ['success' => $result['success'], 'coins' => walletRequestCoins($result['coins'] ?? null, true)];
}

function walletRecordTheft(PDO $connection, array $receiptKey, string $signature, array $result): void
{
    [, $accountId, $requestId] = $receiptKey;
    // Reserve the ordinary wallet key too. A retry as a withdrawal must not spend any coins.
    $connection->prepare('INSERT INTO character_wallet_receipts (character_key, account_id, request_id, signature) VALUES (?, ?, ?, ?)')
        ->execute([...$receiptKey, $signature]);
    try {
        $connection->prepare("INSERT INTO private_table_receipts (account_id, role_key, request_id, signature, result) VALUES (?, 'p', ?, ?, ?)")
            ->execute([$accountId, $requestId, $signature, json_encode($result, JSON_THROW_ON_ERROR)]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) walletTheftReceiptConflict();
        throw $error;
    }
}

function walletPickpocket(PDO $connection, array $identity, string $characterId, string $requestId, array $body,
    ?callable $draw = null): array
{
    $draw ??= 'random_int';
    $targetId = walletReference($body['targetId'] ?? null, 180);
    $size = $body['size'] ?? null;
    if (strlen($requestId) < 16 || $targetId === $characterId || !is_string($size) || !isset(XAR_THEFT_SIZES[$size])) walletInvalid();
    if (($identity['effective_mode'] ?? '') !== 'player') walletMissing();
    $actorKey = 'character:' . $characterId;
    $targetKey = 'character:' . $targetId;
    $signature = hash('sha256', json_encode(['pickpocket', $characterId, $targetId, $size], JSON_THROW_ON_ERROR));
    $receiptKey = [$actorKey, $identity['id'], $requestId];
    $connection->beginTransaction();
    try {
        // All wallet writes lock their character first. Reverse attempts must use the same order.
        $keys = [$actorKey, $targetKey];
        sort($keys, SORT_STRING);
        $sheets = [];
        foreach ($keys as $key) $sheets[$key] = walletLockCharacter($connection, $key);
        $actor = $sheets[$actorKey];
        $target = $sheets[$targetKey];
        if (!walletOwnsCharacter($identity, $actor) || !walletTheftCharacter($actor) || !walletTheftCharacter($target)
            || $actor['ownerPlayerId'] === $target['ownerPlayerId']) walletMissing();
        $active = $connection->prepare("SELECT a.id, JSON_EXTRACT(t.payload,'$.strategyBreak') AS pause
            FROM accounts a LEFT JOIN application_domains t ON t.domain_key='table'
            WHERE a.id=? AND a.revoked_at IS NULL");
        $active->execute([$target['ownerPlayerId']]);
        $status = $active->fetch(PDO::FETCH_ASSOC);
        if ($status === false) walletMissing();
        if (applicationStrategyBreakActive(jsonColumn($status['pause']))) {
            throw new WalletError(423, 'strategy_break_active', 'Les actions des joueurs sont en pause.');
        }
        $source = walletReadState($connection, $actorKey);
        $result = walletPreviousTheft($connection, $receiptKey, $signature);
        if ($result === null) {
            walletCheckCapacity($source, walletCoinValue($source['actual']) + 1);
            [$penalty, $minimum, $maximum] = XAR_THEFT_SIZES[$size];
            $success = walletWinsTheft($actor, $target, $penalty, $draw);
            $coins = walletZeroCoins();
            if ($success) {
                $victim = walletReadState($connection, $targetKey);
                $coins = walletTransferTheft($source, $victim, $draw($minimum, $maximum), $draw);
                if (array_sum($coins)) walletWriteState($connection, $targetKey, $victim);
            }
            $result = ['success' => $success, 'coins' => $coins];
            walletWriteState($connection, $actorKey, $source);
            walletRecordTheft($connection, $receiptKey, $signature, $result);
            if (!$success) privateTheftAlert($connection, $target['ownerPlayerId'], $actor['name'], $target['name'], $requestId);
        }
        $wallet = walletProjection($characterId, $actor, $source, false);
        $connection->commit();
        return ['wallet' => $wallet, 'theft' => $result];
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}
