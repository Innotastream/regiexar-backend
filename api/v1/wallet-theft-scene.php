<?php
declare(strict_types=1);

function walletTheftUnavailable(int $code): never
{
    throw new WalletError($code, 'wallet_target_unavailable', 'Cette cible n’est plus disponible sur ce niveau.');
}

// Load the active scene only for this action. Never build a player projection, combat history or a shared event.
function walletTheftScene(PDO $db, string $requestedScene, array $actor, array $target,
    bool $fromCreature, bool $toCreature): array
{
    $read = $db->prepare("SELECT JSON_UNQUOTE(JSON_EXTRACT(t.payload,'$.activeSceneId')) AS scene_id,
            JSON_EXTRACT(t.payload,'$.strategyBreak') AS pause, JSON_EXTRACT(t.payload,'$.tacticalSync.paused') AS locked,
            JSON_EXTRACT(d.payload,'$.timedConditions') AS effects
        FROM (SELECT 1) AS base
        LEFT JOIN application_domains t ON t.domain_key='table'
        LEFT JOIN application_domains d ON d.domain_key='devices'
        WHERE ?=1 OR EXISTS (SELECT 1 FROM accounts WHERE id=? AND revoked_at IS NULL)");
    $read->execute([(int)$toCreature, $toCreature ? '' : $target['ownerPlayerId']]);
    $row = $read->fetch(PDO::FETCH_ASSOC);
    if (!$row) walletMissing();
    if (applicationStrategyBreakActive(jsonColumn($row['pause']))) {
        throw new WalletError(423, 'strategy_break_active', 'Les actions des joueurs sont en pause.');
    }
    if (!$fromCreature && $requestedScene !== '' && in_array($row['locked'], ['true', '1', 1], true)) {
        throw new WalletError(423, 'tactical_sync_paused', 'La table est verrouillée.');
    }
    $scene = validApplicationDomainIdentifier($row['scene_id'], 80) && $row['scene_id'] !== 'null' ? $row['scene_id'] : '';
    if ($requestedScene !== '' && $scene !== $requestedScene) walletTheftUnavailable(409);
    $state = ['activeSceneId' => $scene, 'devices' => ['timedConditions' => jsonColumn($row['effects'])], 'characters' => []];
    if (!$fromCreature) {
        $state['characters'][] = $actor;
        $state['sourceToken'] = ['characterId' => $actor['id']];
    }
    if (!$toCreature) {
        $state['characters'][] = $target;
        $state['targetToken'] = ['characterId' => $target['id']];
    }
    // PJ/PJ remains a sheet action. Resolve token-only timed effects by their exact keys if present.
    if ($requestedScene === '') {
        $keys = [];
        foreach ($state['devices']['timedConditions'] as $effect) {
            if ($scene !== '' && ($effect['sceneId'] ?? '') === $scene && ($effect['remainingTurns'] ?? 0) > 0
                && validApplicationDomainIdentifier($effect['targetTokenId'] ?? null, 80)) {
                $keys[] = 'token:' . $scene . ':' . $effect['targetTokenId'];
            }
        }
        foreach (applicationDomainRecords($db, $keys) as $record) {
            $token = $record['payload'];
            if (!unitUsesCharacterSheet($token) || !empty($token['cloneSourceCharacterId'])) continue;
            if ($token['characterId'] === $actor['id']) $state['sourceToken'] = $token;
            if ($token['characterId'] === $target['id']) $state['targetToken'] = $token;
        }
        return $state;
    }
    $mapField = $fromCreature ? "JSON_OBJECT('activeLayerId', JSON_EXTRACT(m.payload,'$.activeLayerId'))" : 'm.payload';
    $mapRead = $db->prepare("SELECT $mapField AS settings, i.payload AS token_index FROM application_domains m
        JOIN application_domains i ON i.domain_key=? WHERE m.domain_key=?");
    $mapRead->execute(['token-index:' . $scene, 'map:' . $scene]);
    $record = $mapRead->fetch(PDO::FETCH_ASSOC);
    if (!$record) walletTheftUnavailable(409);
    $map = jsonColumn($record['settings']);
    $order = jsonColumn($record['token_index'])['order'] ?? [];
    if ($fromCreature && (!in_array($actor['id'], $order, true) || !onlineTokenOnActiveLayer($actor, $map))) walletTheftUnavailable(409);
    if ($toCreature && (!in_array($target['id'], $order, true) || !onlineTokenOnActiveLayer($target, $map))) {
        walletTheftUnavailable($fromCreature ? 409 : 403);
    }
    if ($fromCreature && $toCreature) return $state;
    if ($fromCreature) {
        // Only a primary token represents the target sheet. A clone or secondary pawn cannot stand in for it.
        $prefix = 'token:' . $scene . ':';
        $candidates = $db->prepare("SELECT domain_key, payload FROM application_domains WHERE domain_key LIKE ? ESCAPE '!'
            AND BINARY JSON_UNQUOTE(JSON_EXTRACT(payload,'$.characterId'))=?");
        $candidates->execute([str_replace('_', '!_', $prefix) . '%', $target['id']]);
        foreach ($candidates as $candidate) {
            $token = jsonColumn($candidate['payload']);
            if (unitUsesCharacterSheet($token) && empty($token['cloneSourceCharacterId']) && onlineTokenOnActiveLayer($token, $map) && in_array($token['id'], $order, true)
                && $candidate['domain_key'] === $prefix . $token['id']) {
                $state['targetToken'] = $token;
                return $state;
            }
        }
        walletTheftUnavailable(409);
    }
    walletCheckTheftSight($db, $scene, $order, $map, $actor, $target, $state, $toCreature);
    return $state;
}

function walletCheckTheftSight(PDO $db, string $scene, array $order, array $map,
    array $actor, array $target, array &$state, bool $toCreature): void
{
    if ($toCreature && (!empty($target['hidden']) || !empty($target['dimSilhouette']))) walletTheftUnavailable(403);
    $records = ['token-index:' . $scene => ['payload' => ['order' => $order]],
        'character:' . $actor['id'] => ['payload' => $actor]];
    $targetKey = $toCreature ? 'token:' . $scene . ':' . $target['id'] : 'character:' . $target['id'];
    $records[$targetKey] = ['payload' => $target];
    $map = array_replace($map, applicationMapScaleSettings($map));
    $tokens = $map['tokens'] = onlineSceneTokensForLights($db, $records, [], $scene);
    $keys = [];
    $source = null;
    $victim = $toCreature ? $target : null;
    foreach ($tokens as $token) {
        if (!empty($token['hidden']) || !onlineTokenOnActiveLayer($token, $map)) continue;
        $character = $token['characterId'] ?? '';
        if ($character === $actor['id'] && unitUsesCharacterSheet($token) && empty($token['cloneSourceCharacterId']) && empty($token['dimSilhouette'])
            && onlineEffectiveTokenControllerId($token, [$character => $actor['ownerPlayerId']]) === $actor['ownerPlayerId']) {
            $source ??= $token;
        } elseif (!$toCreature && $character === $target['id'] && unitUsesCharacterSheet($token) && empty($token['cloneSourceCharacterId'])) {
            $victim ??= $token;
        } elseif (validApplicationDomainIdentifier($character) && !isset($records['character:' . $character])) {
            $keys['character:' . $character] = true;
        }
    }
    if (!$source || !$victim || !onlineAbilitySourceVisibility($map, $source, $actor, $scene)['token']($victim)) walletTheftUnavailable(403);
    // Batch the vision fields, even with shared vision and many other player tokens.
    if ($keys) {
        $ids = implode(',', array_fill(0, count($keys), '?'));
        $read = $db->prepare("SELECT domain_key, JSON_OBJECT('id', JSON_EXTRACT(payload,'$.id'),
            'ownerPlayerId', JSON_EXTRACT(payload,'$.ownerPlayerId'), 'visionDistance', JSON_EXTRACT(payload,'$.visionDistance'),
            'darkVision', JSON_EXTRACT(payload,'$.darkVision')) AS sight FROM application_domains WHERE domain_key IN ($ids)");
        $read->execute(array_keys($keys));
        foreach ($keys as $key => $_) $records[$key] = ['payload' => []];
        foreach ($read as $row) $records[$row['domain_key']]['payload'] = jsonColumn($row['sight']);
    }
    $visible = onlineMapDirectAttackVisibility($db, $records, $map, $actor['ownerPlayerId'], $scene, $tokens);
    if (!$visible($victim)) walletTheftUnavailable(403);
    $state['sourceToken'] = $source;
    $state['targetToken'] = $victim;
}
