<?php

declare(strict_types=1);
require_once __DIR__ . '/perception-conditions.php';
require_once __DIR__ . '/wallet-creatures.php';
require_once __DIR__ . '/wallet-theft-scene.php';

const XAR_THEFT_SIZES = [
    'small' => [0, 2, 5],
    'medium' => [10, 6, 11],
    'large' => [20, 12, 25],
];

function walletTheftThreshold(array $sheet, string $key, bool $creature = false): int
{
    $rows = $creature ? applicationUnitStatRows($sheet['stats'] ?? []) : applicationEffectiveCharacterStats($sheet);
    $stat = applicationResolveCharacterStat($rows, 'character-stat-' . $key);
    if (!is_numeric($stat['value'] ?? null)) throw new WalletError(409, 'wallet_stat_missing', 'La caractéristique requise est indisponible.');
    $fatigue = $creature ? max(0, (int)normalizeApplicationFatigue($sheet['fatigue'] ?? null)['current'] - 50) : 0;
    return max(1, min(100, (int)$stat['value'] - $fatigue));
}

function walletCheckThief(array $actor, array $state): void
{
    $condition = perceptionConditionModifiers($state['sourceToken'] ?? $actor, $state);
    if ($condition['automaticFailure'] || $condition['modifier'] < 0) {
        throw new WalletError(409, 'wallet_actor_unavailable', 'Ce personnage ne peut pas tenter de vol dans son état.');
    }
}

// Use the standard rankings without creating a shared duel, history entry or map event.
function walletWinsTheft(array $actor, array $target, int $penalty, callable $draw,
    array $state = [], bool $fromCreature = false, bool $toCreature = false): bool
{
    walletCheckThief($actor, $state);
    $perception = perceptionConditionModifiers($state['targetToken'] ?? $target, $state);
    $dexterity = walletTheftThreshold($actor, 'dexterity', $fromCreature);
    $attempt = classifyOnlineD100Outcome($draw(1, 100), $dexterity, -$penalty, $penalty);
    if ($perception['automaticFailure']) return $attempt['success'];
    $instinct = walletTheftThreshold($target, 'instinct', $toCreature);
    $defense = classifyOnlineD100Outcome($draw(1, 100), $instinct, $perception['modifier'], $perception['resultModifier']);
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
    $physical = walletActualCoins($target);
    $mint = [];
    foreach (XAR_WALLET_COIN_VALUES as $metal => $unit) $mint[$metal] = $target['counterfeit'][$metal] * $unit;
    $forged = 0;
    for ($i = 0; $i < $count && $room > 0; ++$i) {
        $pouchFirst = $draw(1, 100) <= 75;
        $coin = $pouchFirst
            ? walletDrawCoin($target['pouch'], $target['pouchMint'], $room, $draw)
                ?? walletDrawCoin($physical, $mint, $room, $draw)
            : walletDrawCoin($physical, $mint, $room, $draw)
                ?? walletDrawCoin($target['pouch'], $target['pouchMint'], $room, $draw);
        if ($coin === null) break;
        [$metal, $unit, $part] = $coin;
        ++$taken[$metal];
        $room -= $unit;
        $forged += $part;
    }
    // Never update the target's observed balances or impressions before an approved count.
    $target['actual'] = walletCanonicalCoins($physical);
    $target['counterfeit'] = walletCoinsForValue(array_sum($mint));
    walletCredit($actor, $taken);
    $actor['counterfeit'] = walletCoinsForValue(walletCoinValue($actor['counterfeit']) + $forged);
    $actor['observedMintValue'] = min(walletCoinValue($actor['coins']), $actor['observedMintValue'] + $forged);
    return $taken;
}

// Loot works by exact value. If only a fraction of a pouch coin fits, return its change to the victim's purse.
function walletTransferLoot(array &$actor, array &$target): array
{
    $room = walletMainCapacity($actor) - walletCoinValue($actor['actual']);
    $balance = walletCoinValue($target['actual']);
    $mint = walletCoinValue($target['counterfeit']);
    $taken = min($balance, $room);
    $forged = min($taken, $mint);
    $balance -= $taken;
    $mint -= $forged;
    foreach (array_reverse(XAR_WALLET_COIN_VALUES, true) as $metal => $unit) {
        if ($room === $taken) break;
        $amount = min($room - $taken, $unit * $target['pouch'][$metal]);
        if (!$amount) continue;
        $count = intdiv($amount + $unit - 1, $unit);
        $part = min($amount, $target['pouchMint'][$metal]);
        $target['pouch'][$metal] -= $count;
        $target['pouchMint'][$metal] -= $part;
        $taken += $amount;
        $forged += $part;
        $balance += $count * $unit - $amount;
        $changeMint = min($count * $unit - $amount, $target['pouchMint'][$metal]);
        $target['pouchMint'][$metal] -= $changeMint;
        $mint += $changeMint;
    }
    $target['actual'] = walletCoinsForValue($balance);
    $target['counterfeit'] = walletCoinsForValue($mint);
    $coins = walletPhysicalCoins($taken, $forged);
    walletCredit($actor, $coins);
    $actor['counterfeit'] = walletCoinsForValue(walletCoinValue($actor['counterfeit']) + $forged);
    $actor['observedMintValue'] = min(walletCoinValue($actor['coins']), $actor['observedMintValue'] + $forged);
    return $coins;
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
        . 'LEFT JOIN private_table_receipts p ON p.account_id=w.account_id AND p.role_key=? AND p.request_id=w.request_id '
        . 'WHERE w.character_key=? AND w.account_id=? AND w.request_id=?'
    );
    $read->execute([str_starts_with($characterKey, 'token:') ? 'g' : 'p', $characterKey, $accountId, $requestId]);
    $row = $read->fetch(PDO::FETCH_ASSOC);
    if ($row === false) return null;
    if ($row['signature'] !== $signature || $row['result_signature'] !== $signature) walletTheftReceiptConflict();
    $result = jsonColumn($row['result']);
    if (!is_bool($result['success'] ?? null)) walletTheftReceiptConflict();
    return ['success' => $result['success'], 'coins' => walletRequestCoins($result['coins'] ?? null, true)];
}

function walletRecordTheft(PDO $connection, array $receiptKey, string $signature, array $result): void
{
    [$actorKey, $accountId, $requestId] = $receiptKey;
    // Reserve the ordinary wallet key too. A retry as a withdrawal must not spend any coins.
    $connection->prepare('INSERT INTO character_wallet_receipts (character_key, account_id, request_id, signature) VALUES (?, ?, ?, ?)')
        ->execute([...$receiptKey, $signature]);
    try {
        $connection->prepare('INSERT INTO private_table_receipts (account_id, role_key, request_id, signature, result) VALUES (?, ?, ?, ?, ?)')
            ->execute([$accountId, str_starts_with($actorKey, 'token:') ? 'g' : 'p', $requestId, $signature, json_encode($result, JSON_THROW_ON_ERROR)]);
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) walletTheftReceiptConflict();
        throw $error;
    }
}

function walletPickpocket(PDO $connection, array $identity, string $characterId, string $requestId, array $body,
    ?callable $draw = null): array
{
    $draw ??= 'random_int';
    $fromCreature = array_key_exists('sourceTokenId', $body);
    $toCreature = array_key_exists('targetTokenId', $body);
    if ($fromCreature === ($characterId !== '') || $toCreature === array_key_exists('targetId', $body)) walletInvalid();
    if ($fromCreature && !onlineIdentityIsGm($identity)) walletMissing();
    if (!$fromCreature && ($identity['effective_mode'] ?? '') !== 'player') walletMissing();
    $size = $body['size'] ?? null;
    $loot = $size === 'all';
    if ($loot && $fromCreature) walletInvalid();
    $scene = $fromCreature || $toCreature || $loot ? walletReference($body['sceneId'] ?? null, 80) : '';
    $actorKey = $fromCreature ? 'token:' . $scene . ':' . walletReference($body['sourceTokenId'], 80) : 'character:' . $characterId;
    $targetKey = $toCreature ? 'token:' . $scene . ':' . walletReference($body['targetTokenId'], 80)
        : 'character:' . walletReference($body['targetId'], 180);
    if (strlen($requestId) < 16 || $targetKey === $actorKey || !is_string($size) || (!$loot && !isset(XAR_THEFT_SIZES[$size]))) walletInvalid();
    $signatureData = $scene !== '' ? ['pickpocket', $scene, $actorKey, $targetKey, $size] : ['pickpocket', $characterId, $body['targetId'], $size];
    $signature = hash('sha256', json_encode($signatureData, JSON_THROW_ON_ERROR));
    $receiptKey = [$actorKey, $identity['id'], $requestId];
    $connection->beginTransaction();
    try {
        // All wallet writes lock their character first. Reverse attempts must use the same order.
        $keys = [$actorKey, $targetKey];
        sort($keys, SORT_STRING);
        $sheets = [];
        foreach ($keys as $key) $sheets[$key] = str_starts_with($key, 'token:')
            ? walletLockCreature($connection, $key) : walletLockCharacter($connection, $key);
        $actor = $sheets[$actorKey];
        $target = $sheets[$targetKey];
        if (!$fromCreature && (!walletOwnsCharacter($identity, $actor)
            || !validApplicationDomainIdentifier($actor['ownerPlayerId'] ?? null, 128))) walletMissing();
        if (!$toCreature && (!validApplicationDomainIdentifier($target['ownerPlayerId'] ?? null, 128)
            || (!$fromCreature && $actor['ownerPlayerId'] === $target['ownerPlayerId']))) walletMissing();
        $source = walletReadState($connection, $actorKey);
        $result = walletPreviousTheft($connection, $receiptKey, $signature);
        if ($result === null) {
            $state = walletTheftScene($connection, $scene, $actor, $target, $fromCreature, $toCreature);
            walletCheckCapacity($source, walletCoinValue($source['actual']) + 1);
            if ($loot) {
                walletCheckThief($actor, $state);
                $unit = $toCreature ? $target : $state['targetToken'];
                if (!$toCreature) {
                    $unit['hp'] = $target['resources']['hp'] ?? $unit['hp'] ?? null;
                    $unit['maxHp'] = $target['resources']['maxHp'] ?? $unit['maxHp'] ?? null;
                    $unit['healthOverride'] = onlineManualDeath($target) ? 'dead' : null;
                }
                if (!onlineTokenIsDead($unit, !$toCreature)) {
                    throw new WalletError(409, 'wallet_target_alive', 'Seule une cible morte peut être dépouillée.');
                }
                $success = true;
            } else {
                [$penalty, $minimum, $maximum] = XAR_THEFT_SIZES[$size];
                $success = walletWinsTheft($actor, $target, $penalty, $draw, $state, $fromCreature, $toCreature);
            }
            $coins = walletZeroCoins();
            if ($success) {
                $victim = walletReadState($connection, $targetKey);
                $coins = $loot ? walletTransferLoot($source, $victim)
                    : walletTransferTheft($source, $victim, $draw($minimum, $maximum), $draw);
                if (array_sum($coins)) walletWriteState($connection, $targetKey, $victim);
            }
            $result = ['success' => $success, 'coins' => $coins];
            walletWriteState($connection, $actorKey, $source);
            walletRecordTheft($connection, $receiptKey, $signature, $result);
            if (!$success) {
                $actorName = $fromCreature && !empty($actor['hidden']) ? 'Une créature' : ($actor['name'] ?? 'Une créature');
                privateTheftAlert($connection, $toCreature ? null : $target['ownerPlayerId'], $actorName, $target['name'] ?? 'la créature', $requestId);
            }
        }
        $wallet = $fromCreature ? walletCreatureProjection($source) : walletProjection($characterId, $actor, $source, false);
        $connection->commit();
        return ['wallet' => $wallet, 'theft' => $result];
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}
