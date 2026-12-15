<?php
declare(strict_types=1);

// Test the original domain, never the redacted player token or a bestiary model.
function walletCreatureEligible(array $token): bool
{
    if (!validApplicationDomainIdentifier($token['id'] ?? null, 80)
        || !is_numeric($token['maxHp'] ?? null) || $token['maxHp'] <= 0
        || !empty($token['controlEffect']['controllerId']) || ($token['kind'] ?? '') === 'item'
        || (!empty($token['nonCombatant']) && ($token['bestiaryRole'] ?? '') !== 'peaceful')) return false;
    foreach (['characterId', 'linkedTokenId', 'independentClone', 'cloneSourceTokenId', 'cloneSourceCharacterId',
        'controllerPlayerId', 'playerControlled', 'terrainBarrier', 'fixedStructure', 'artworkOnly', 'deviceId',
        'walletExcluded', 'dimSilhouette'] as $field) {
        if (!in_array($token[$field] ?? false, [false, 0, ''], true)) return false;
    }
    return true;
}

// Do not transmit a balance, a wallet identifier or even whether a wallet has been initialized.
function walletCreatureMarker(array $token, bool $allied): array
{
    if ($allied || ($token['characterId'] ?? '') !== '' || !empty($token['terrainBarrier'])
        || !empty($token['fixedStructure']) || !empty($token['artworkOnly']) || ($token['maxHp'] ?? 0) <= 0) return [];
    if (!empty($token['nonCombatant']) && ($token['bestiaryRole'] ?? '') !== 'peaceful') return [];
    if (!walletCreatureEligible($token)) return ['walletExcluded' => true];
    return !empty($token['nonCombatant']) ? ['bestiaryRole' => 'peaceful'] : [];
}

function walletCreatureProjection(array $state): array
{
    return ['actual' => walletActualCoins($state), 'counterfeit' => $state['counterfeit']];
}

function walletLockCreature(PDO $db, string $key): array
{
    $read = $db->prepare('SELECT payload FROM application_domains WHERE domain_key = ? FOR UPDATE');
    $read->execute([$key]);
    $token = jsonColumn($read->fetchColumn());
    if (!walletCreatureEligible($token) || explode(':', $key)[2] !== $token['id']) walletMissing();
    return $token;
}

function walletConfigureCreature(PDO $db, array $identity, string $requestId, array $body): array
{
    if (strlen($requestId) < 16) walletInvalid();
    if (!onlineIdentityIsGm($identity)) walletGmOnly();
    $scene = walletReference($body['sceneId'] ?? null, 80);
    $id = walletReference($body['creatureTokenId'] ?? null, 80);
    $key = 'token:' . $scene . ':' . $id;
    $setting = $body['action'] === 'creature-set';
    if ($setting) {
        $coins = walletCoinSnapshot($body['coins'] ?? null);
        $counterfeit = walletCoinSnapshot($body['counterfeit'] ?? null);
        $expected = walletCoinSnapshot($body['expectedActual'] ?? null);
        $expectedMint = walletCoinSnapshot($body['expectedCounterfeit'] ?? null);
        if (walletCoinValue($counterfeit) > walletCoinValue($coins)) walletInvalid();
        $signature = hash('sha256', json_encode(['creature-set', $coins, $counterfeit, $expected, $expectedMint], JSON_THROW_ON_ERROR));
        $db->beginTransaction();
    }
    try {
        // Same lock as theft. FK on the scene/token domain survives moves, and removes the purse on deletion.
        if ($setting) walletLockCreature($db, $key);
        $read = $db->prepare("SELECT c.payload AS token, w.payload AS wallet, r.signature,
                JSON_UNQUOTE(JSON_EXTRACT(m.payload, '$.activeLayerId')) AS layer_id
            FROM application_domains c
            JOIN application_domains t ON t.domain_key='table' AND BINARY JSON_UNQUOTE(JSON_EXTRACT(t.payload,'$.activeSceneId'))=?
            JOIN application_domains m ON m.domain_key=?
            JOIN application_domains i ON i.domain_key=? AND JSON_CONTAINS(i.payload,JSON_QUOTE(?),'$.order')
            LEFT JOIN character_wallets w ON w.character_key=c.domain_key
            LEFT JOIN character_wallet_receipts r ON r.character_key=c.domain_key AND r.account_id=? AND r.request_id=?
            WHERE c.domain_key=?");
        $read->execute([$scene, 'map:' . $scene, 'token-index:' . $scene, $id, $identity['id'], $requestId, $key]);
        $row = $read->fetch(PDO::FETCH_ASSOC);
        $token = jsonColumn($row['token'] ?? null);
        if (!walletCreatureEligible($token) || $token['id'] !== $id
            || !onlineTokenOnActiveLayer($token, ['activeLayerId' => $row['layer_id']])) walletMissing();
        $state = walletCanonicalState(jsonColumn($row['wallet'], walletInitialState()));
        if ($setting) {
            if ($row['signature'] !== null) {
                if (!hash_equals($row['signature'], $signature)) walletTheftReceiptConflict();
            } else {
                if (walletActualCoins($state) !== $expected || $state['counterfeit'] !== $expectedMint) {
                    throw new WalletError(409, 'wallet_balance_changed', 'La bourse a changé. Vérifiez le nouveau montant.');
                }
                foreach ($counterfeit as $metal => $amount) if ($amount > $coins[$metal]) walletInvalid();
                $state['coins'] = $state['actual'] = walletCanonicalCoins($coins);
                $state['counterfeit'] = walletCanonicalCoins($counterfeit);
                $state['observedMintValue'] = walletCoinValue($counterfeit);
                walletWriteState($db, $key, $state);
                $db->prepare('INSERT INTO character_wallet_receipts (character_key, account_id, request_id, signature) VALUES (?, ?, ?, ?)')
                    ->execute([$key, $identity['id'], $requestId, $signature]);
            }
            $db->commit();
        }
        return ['wallet' => walletCreatureProjection($state)];
    } catch (Throwable $error) {
        if ($setting && $db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
