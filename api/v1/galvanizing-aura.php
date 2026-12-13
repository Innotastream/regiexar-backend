<?php
declare(strict_types=1);

const XAR_GALVANIZING_AURA_CHARACTER_ID = 'character-gohachu';
const XAR_GALVANIZING_AURA_RANGE = 3.0;

function applicationGalvanizingAuraUsesStat(?string $statId): bool
{
    return $statId === null || in_array(applicationStatKey(['id'=>$statId]), ['spirit','spiritSocial'], true);
}

function applicationGalvanizingAuraRecipientId(array $source): string
{
    return unitUsesCharacterSheet($source) ? $source['characterId']
        : (isset($source['resources']) && ($source['unitKind'] ?? '') !== 'token' && empty($source['characterId'])
            ? (string) ($source['id'] ?? '') : '');
}

function applicationGalvanizingAuraStatBonus(array $source, array $state, string $sceneId, ?array $character): int
{
    $recipientId = applicationGalvanizingAuraRecipientId($source);
    if ($sceneId === '' || $recipientId === '' || $recipientId === XAR_GALVANIZING_AURA_CHARACTER_ID
        || ($character !== null && empty($character['ownerPlayerId']))) return 0;
    $map = ($state['activeSceneId'] ?? $state['activeScene']['id'] ?? '') === $sceneId ? ($state['map'] ?? []) : [];
    if ($map === []) foreach ($state['scenes'] ?? [] as $scene) {
        if (($scene['id'] ?? '') === $sceneId) $map = $scene['combat']['map'] ?? [];
    }
    $tokens = $map['tokens'] ?? [];
    $providers = array_filter($tokens, static fn(array $token): bool =>
        ($token['characterId'] ?? '') === XAR_GALVANIZING_AURA_CHARACTER_ID && unitUsesCharacterSheet($token));
    if ($providers === []) return 0;
    $characters = array_column([...($state['characters'] ?? []), ...($state['myCharacters'] ?? []), ...($state['party'] ?? [])], null, 'id');
    $recipient = ($character['id'] ?? null) === $recipientId ? $character : ($characters[$recipientId] ?? []);
    if (empty($recipient['ownerPlayerId'])) return 0;
    $gohachu = $characters[XAR_GALVANIZING_AURA_CHARACTER_ID] ?? [];
    if ($gohachu === [] || !applicationHasPassive($gohachu, 'galvanizing-aura')) return 0;

    $pawnId = unitUsesCharacterSheet($source) ? ($source['id'] ?? '') : '';
    foreach ($tokens as $token) {
        if (($token['characterId'] ?? '') !== $recipientId || !unitUsesCharacterSheet($token)
            || ($pawnId !== '' && $pawnId !== ($token['id'] ?? ''))) continue;
        foreach ($providers as $provider) {
            if (applicationMapDistanceInCells($provider, $token, $map, false, true) <= XAR_GALVANIZING_AURA_RANGE + 1e-9) return 10;
        }
    }
    return 0;
}

// Fetch only the relevant pawn domains when no other spatial effect has populated the scene map.
function onlineGalvanizingAuraState(PDO $connection, array &$records, array $pending, array $state, array $source,
    string $sceneId, ?array $character): array
{
    $recipientId = applicationGalvanizingAuraRecipientId($source);
    if ($sceneId === '' || $recipientId === '' || $recipientId === XAR_GALVANIZING_AURA_CHARACTER_ID
        || empty($character['ownerPlayerId'])) return $state;
    $giverKey = 'character:' . XAR_GALVANIZING_AURA_CHARACTER_ID;
    if (!isset($records[$giverKey]) && !isset($pending[$giverKey])) {
        $records = array_replace($records, applicationDomainRecords($connection, [$giverKey]));
    }
    $giver = onlineLightPendingDomainPayload($records, $pending, $giverKey);
    if ($giver === [] || !applicationHasPassive($giver, 'galvanizing-aura')) return $state;
    $context = [...$state, 'characters'=>[$giver, $character]];
    if (($state['activeSceneId'] ?? '') === $sceneId && isset($state['map']['tokens'])) return $context;

    $providers = applicationCharacterTokenDomainRecords($connection, XAR_GALVANIZING_AURA_CHARACTER_ID, $sceneId);
    if ($providers === []) return $state;
    $records = array_replace($records, $providers);
    $mapKey = 'map:' . $sceneId;
    $indexKey = 'token-index:' . $sceneId;
    $keys = array_values(array_filter([$mapKey, $indexKey], static fn(string $key): bool => !isset($records[$key]) && !isset($pending[$key])));
    if ($keys !== []) $records = array_replace($records, applicationDomainRecords($connection, $keys));
    $map = onlineLightPendingDomainPayload($records, $pending, $mapKey);
    $index = onlineLightPendingDomainPayload($records, $pending, $indexKey)['order'] ?? [];
    $providerKeys = array_keys($providers);
    if (unitUsesCharacterSheet($source) && !empty($source['id'])) {
        $recipientKey = onlineTokenDomainKey($sceneId, $source['id']);
        if ($recipientKey === '') return $state;
        if (!isset($records[$recipientKey]) && !isset($pending[$recipientKey])) {
            $records = array_replace($records, applicationDomainRecords($connection, [$recipientKey]));
        }
        $recipientKeys = [$recipientKey];
    } else {
        $recipients = applicationCharacterTokenDomainRecords($connection, $recipientId, $sceneId);
        $records = array_replace($records, $recipients);
        $recipientKeys = array_keys($recipients);
    }
    $map['tokens'] = [];
    $mountKeys = [];
    $index = array_fill_keys($index, true);
    foreach ([...$providerKeys, ...$recipientKeys] as $tokenKey) {
        $token = onlineLightPendingDomainPayload($records, $pending, $tokenKey);
        if (!isset($index[$token['id'] ?? ''])) continue;
        $map['tokens'][] = $token;
        if (isset($index[$token['mountedOnTokenId'] ?? ''])) $mountKeys[] = onlineTokenDomainKey($sceneId, $token['mountedOnTokenId']);
    }
    $missingMountKeys = array_values(array_diff($mountKeys, array_keys($records), array_keys($pending)));
    if ($missingMountKeys !== []) $records = array_replace($records, applicationDomainRecords($connection, $missingMountKeys));
    foreach (array_unique($mountKeys) as $mountKey) {
        $mount = onlineLightPendingDomainPayload($records, $pending, $mountKey);
        if ($mount !== []) $map['tokens'][] = $mount;
    }
    return [...$context, 'activeSceneId'=>$sceneId, 'map'=>$map];
}
