<?php
declare(strict_types=1);

const XAR_BLOOD_TRACKING_CHARACTER_ID = 'character-_YwcFjUB3yk_59Y7';

function applicationBloodTrackingSource(array $token): bool
{
    return ($token['characterId'] ?? null) === XAR_BLOOD_TRACKING_CHARACTER_ID && unitUsesCharacterSheet($token);
}

function applicationBloodTrackingTarget(array $token): bool
{
    return $token !== [] && !applicationIsBleedingImmuneObject($token) && empty($token['artworkOnly']);
}

function applicationPublicBloodTrackingMarks(array $map, array $charactersById, string $accountId): array
{
    $character = $charactersById[XAR_BLOOD_TRACKING_CHARACTER_ID] ?? [];
    if ($accountId === '' || ($character['ownerPlayerId'] ?? null) !== $accountId
        || !applicationHasPassive($character, 'blood-tracking')) return [];

    $tokens = array_column($map['tokens'] ?? [], null, 'id');
    $marks = [];
    foreach ($tokens as $targetTokenId => $token) {
        $sourceTokenId = $token['bloodTrackingSourceTokenId'] ?? '';
        if ($sourceTokenId === '' || !isset($tokens[$sourceTokenId]) || !applicationBloodTrackingSource($tokens[$sourceTokenId])) continue;
        $position = applicationTokenSpatialFootprint($token, $map);
        $marks[] = [
            'targetTokenId' => (string) $targetTokenId,
            'sourceTokenId' => $sourceTokenId,
            'layerId' => onlineTokenLayerId($position, $map),
            'x' => (float) ($position['x'] ?? 50),
            'y' => (float) ($position['y'] ?? 50),
        ];
    }
    return $marks;
}

function onlineBloodTrackingCommand(
    PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments, bool $isGm
): array {
    $sceneId = $arguments['sceneId'] ?? null;
    $sourceTokenId = $arguments['sourceTokenId'] ?? null;
    $targetTokenId = $arguments['targetTokenId'] ?? null;
    $marked = $arguments['marked'] ?? null;
    if (!validApplicationDomainIdentifier($sceneId, 120) || !validApplicationDomainIdentifier($targetTokenId, 80)
        || !is_bool($marked) || ($marked && !validApplicationDomainIdentifier($sourceTokenId, 80))) {
        rejectOnlineCommand($connection, 400, 'Indiquez la scène et le pion à marquer.', 'blood_tracking_invalid');
    }
    if (!$isGm && !$marked) {
        rejectOnlineCommand($connection, 403, 'Seul le MJ peut retirer une marque de pistage sanguin.', 'gm_required');
    }
    if (!$isGm && $sceneId !== onlineActiveSceneId($table)) {
        rejectOnlineCommand($connection, 409, 'La scène a changé. Rouvrez le menu du pion.', 'stale_scene');
    }
    if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true) {
        rejectOnlineCommand($connection, 423, 'La table est temporairement verrouillée.', 'table_locked');
    }

    $mapKey = 'map:' . $sceneId;
    $indexKey = 'token-index:' . $sceneId;
    $characterKey = 'character:' . XAR_BLOOD_TRACKING_CHARACTER_ID;
    $targetKey = onlineTokenDomainKey($sceneId, $targetTokenId);
    $sourceKey = $marked ? onlineTokenDomainKey($sceneId, $sourceTokenId) : '';
    $keys = [$mapKey, $indexKey, $targetKey];
    if ($marked) array_push($keys, $sourceKey, $characterKey);
    $records = array_replace($records, applicationDomainRecords($connection, $keys));

    $map = applicationDomainPayload($records, $mapKey);
    $tokenOrder = applicationDomainPayload($records, $indexKey)['order'] ?? [];
    $source = applicationDomainPayload($records, $sourceKey);
    $target = applicationDomainPayload($records, $targetKey);
    $character = applicationDomainPayload($records, $characterKey);
    $accountId = (string) ($identity['id'] ?? '');
    if ($marked && (!applicationBloodTrackingSource($source) || !in_array($sourceTokenId, $tokenOrder, true)
        || !applicationHasPassive($character, 'blood-tracking')
        || (!$isGm && (empty($accountId) || ($character['ownerPlayerId'] ?? null) !== $accountId
            || onlineEffectiveTokenControllerId($source, [XAR_BLOOD_TRACKING_CHARACTER_ID => $accountId]) !== $accountId
            || !empty($source['hidden']) || !onlineTokenOnActiveLayer($source, $map))))) {
        rejectOnlineCommand($connection, 403, 'Pistage sanguin est réservé au pion d’Arvin.', 'blood_tracking_source_forbidden');
    }

    if ($map === [] || $target === [] || !in_array($targetTokenId, $tokenOrder, true)
        || ($marked && ($targetTokenId === $sourceTokenId || !applicationBloodTrackingTarget($target)))) {
        rejectOnlineCommand($connection, 404, 'Ce pion ne peut pas recevoir la marque sur cette scène.', 'blood_tracking_target_unavailable');
    }
    if (!$isGm) {
        $tokens = onlineSceneTokensForLights($connection, $records, $pending, $sceneId);
        if (!onlineMapDirectAttackVisibility($connection, $records, $map, $accountId, $sceneId, $tokens)($target)) {
            rejectOnlineCommand($connection, 404, 'Ce pion ne peut pas recevoir la marque sur cette scène.', 'blood_tracking_target_unavailable');
        }
    }

    $previousSource = $target['bloodTrackingSourceTokenId'] ?? null;
    if ($marked && $previousSource !== null && $previousSource !== $sourceTokenId) {
        rejectOnlineCommand($connection, 409, 'Ce pion porte déjà une marque de pistage sanguin.', 'blood_tracking_already_marked');
    }
    $deduplicated = $marked ? $previousSource === $sourceTokenId : $previousSource === null;
    if (!$deduplicated) {
        if ($marked) $target['bloodTrackingSourceTokenId'] = $sourceTokenId;
        else unset($target['bloodTrackingSourceTokenId']);
        queueOnlineDomainUpsert($pending, $records, $targetKey, $target);
    }
    return ['marked' => $marked, 'deduplicated' => $deduplicated];
}

function applicationWithoutBloodTrackingSource(array $value): array
{
    unset($value['bloodTrackingSourceTokenId']);
    foreach ($value as &$child) if (is_array($child)) $child = applicationWithoutBloodTrackingSource($child);
    unset($child);
    return $value;
}
