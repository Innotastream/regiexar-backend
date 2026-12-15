<?php

declare(strict_types=1);
require_once __DIR__ . '/private-table.php';
require_once __DIR__ . '/resource-receipt-ledger.php';
require_once __DIR__ . '/direct-attack-receipt-ledger.php';
require_once __DIR__.'/effect-formula.php';
require_once __DIR__.'/map-time-weather.php';
require_once __DIR__.'/experimental-mixture.php';
require_once __DIR__.'/map-animation.php';
require_once __DIR__.'/terrain-effects.php';
require_once __DIR__ . '/character-statistics.php';

require_once __DIR__ . '/token-groups.php';
require_once __DIR__ . '/strategy-break.php';
require_once __DIR__ . '/chrono.php';
require_once __DIR__ . '/table-tokens.php';
require_once __DIR__ . '/token-pathfinding.php';
require_once __DIR__ . '/complex-abilities.php';
require_once __DIR__ . '/ability-effects.php';
require_once __DIR__ . '/ability-use.php';
require_once __DIR__ . '/ability-casting.php';
require_once __DIR__ . '/ability-complex.php';
require_once __DIR__ . '/tactical-rolls.php';
require_once __DIR__ . '/ongoing-effects.php';
require_once __DIR__ . '/dynamic-items.php';
require_once __DIR__ . '/device-state.php';
require_once __DIR__ . '/map-passages.php';
require_once __DIR__ . '/token-spacing.php';
require_once __DIR__ . '/vision-cache.php';
require_once __DIR__ . '/ability-movement-leases.php';
require_once __DIR__ . '/vision-zones.php';
require_once __DIR__ . '/mist-vision.php';
require_once __DIR__ . '/token-map-scale.php';
require_once __DIR__ . '/pending-attack-removal.php';

const XAR_DOMAIN_SCHEMA_VERSION = 1;
const XAR_PENDING_ABILITY_CAST_MAXIMUM = 30;
const XAR_SESSION_SCHEMA_VERSION = 22;
const XAR_DOMAIN_MAXIMUM_BYTES = 8 * 1024 * 1024;
const XAR_DOMAIN_MAXIMUM_NODES = 50_000;
const XAR_DOMAIN_MAXIMUM_CHANGES = 4096;
const XAR_DOMAIN_MAINTENANCE_BATCH_SIZE = 500;
const XAR_FOG_MASK_VERSION = 1;
const XAR_FOG_RASTER_MINIMUM = 32;
const XAR_FOG_RASTER_MAXIMUM = 512;
const XAR_FOG_MASK_MAXIMUM_LENGTH = 44000;
const XAR_WALL_MASK_VERSION = 1;
const XAR_VISION_SETTINGS_VERSION = 1;
const XAR_VISION_DEFAULT_DISTANCE = 8;
const XAR_VISION_MAXIMUM_DISTANCE = 40;
const XAR_MAP_LIGHT_MAXIMUM = 40;
const XAR_MAP_LIGHT_DEFAULT_COLOR = '#ffd36a';
const XAR_PENDING_ATTACK_MAXIMUM = 100;
const XAR_ATTACK_RECEIPT_MAXIMUM = 1024;
const XAR_RESOURCE_RECEIPT_MAXIMUM = 1024;
const XAR_PLAYER_ACTION_MAXIMUM = 300;
const XAR_PLAYER_ACTION_DETAIL_MAXIMUM_BYTES = 2000;
const XAR_LUCK_CHARACTER_MAXIMUM = 1000;
const XAR_LUCK_ROLL_MAXIMUM = 1000000000;

function validApplicationDomainKey(string $key): bool
{
    if (in_array($key, ['table', 'scene-index', 'roster', 'luck', 'items', 'devices', 'activity', 'library', 'audio', 'forge', 'detached-combat'], true)) {
        return true;
    }
    return preg_match('/^(?:scene|map|initiative|presentation|token-index):[A-Za-z0-9_-]{1,80}$/D', $key) === 1
        || preg_match('/^character:[A-Za-z0-9_-]{1,180}$/D', $key) === 1
        || preg_match('/^token:[A-Za-z0-9_-]{1,80}:[A-Za-z0-9_-]{1,80}$/D', $key) === 1;
}

function validApplicationDomainPrefix(string $prefix): bool
{
    return in_array($prefix, [
        'scene:',
        'map:',
        'initiative:',
        'presentation:',
        'token-index:',
        'character:',
        'token:',
    ], true);
}

function validApplicationDomainOperation(mixed $operation): bool
{
    return is_string($operation) && in_array($operation, ['upsert', 'delete'], true);
}

function applicationDomainReadRequiresReset(int $since, int $globalRevision, int $minimumRetainedRevision = 0): bool
{
    return $since === 0
        || $since > $globalRevision
        || ($minimumRetainedRevision > 0 && $since < $minimumRetainedRevision - 1);
}

function applicationDomainArrayIsList(array $value): bool
{
    $expected = 0;
    foreach ($value as $key => $_entry) {
        if ($key !== $expected) {
            return false;
        }
        $expected++;
    }
    return true;
}

function validApplicationDomainIdentifierList(mixed $value, int $maximumCount, int $maximumLength = 80): bool
{
    if (!is_array($value) || !applicationDomainArrayIsList($value) || count($value) > $maximumCount) {
        return false;
    }
    $seen = [];
    foreach ($value as $identifier) {
        if (!is_string($identifier)
            || strlen($identifier) < 1
            || strlen($identifier) > $maximumLength
            || preg_match('/^[A-Za-z0-9_-]+$/D', $identifier) !== 1
            || isset($seen[$identifier])) {
            return false;
        }
        $seen[$identifier] = true;
    }
    return true;
}

function validApplicationDomainList(mixed $value, ?int $maximumCount = null): bool
{
    return is_array($value) && applicationDomainArrayIsList($value) && ($maximumCount === null || count($value) <= $maximumCount);
}

function validApplicationDomainObjectList(mixed $value, ?int $maximumCount = null): bool
{
    if (!validApplicationDomainList($value, $maximumCount)) {
        return false;
    }
    foreach ($value as $entry) {
        if (!is_array($entry)) {
            return false;
        }
    }
    return true;
}

function validApplicationDomainMap(mixed $value, int $maximumCount, int $maximumKeyLength = 180): bool
{
    if (!is_array($value) || count($value) > $maximumCount) {
        return false;
    }
    foreach (array_keys($value) as $key) {
        if (!is_string($key) || strlen($key) < 1 || strlen($key) > $maximumKeyLength
            || preg_match('/^[A-Za-z0-9_-]+$/D', $key) !== 1) {
            return false;
        }
    }
    return true;
}

function validApplicationMovementOverrides(mixed $value): bool
{
    if (!validApplicationDomainMap($value, 2000, 80)) {
        return false;
    }
    foreach ($value as $allowed) {
        if ($allowed !== true) {
            return false;
        }
    }
    return true;
}

function validApplicationDomainStringList(mixed $value, int $maximumCount, int $maximumLength): bool
{
    if (!validApplicationDomainList($value, $maximumCount)) {
        return false;
    }
    foreach ($value as $entry) {
        if (!is_string($entry) || strlen($entry) > $maximumLength || preg_match('/[\x00]/', $entry) === 1) {
            return false;
        }
    }
    return true;
}

function validApplicationDomainText(mixed $value, int $maximumLength, bool $allowEmpty = true): bool
{
    return is_string($value)
        && ($allowEmpty || $value !== '')
        && strlen($value) <= $maximumLength
        && preg_match('/[\x00]/', $value) !== 1;
}

function validApplicationDomainIdentifier(mixed $value, int $maximumLength = 180, bool $nullable = false): bool
{
    if ($nullable && $value === null) {
        return true;
    }
    return is_string($value)
        && strlen($value) >= 1
        && strlen($value) <= $maximumLength
        && preg_match('/^[A-Za-z0-9_-]+$/D', $value) === 1;
}

function validApplicationDomainNumber(mixed $value, float $minimum = -1000000000, float $maximum = 1000000000): bool
{
    return (is_int($value) || is_float($value))
        && is_finite((float) $value)
        && (float) $value >= $minimum
        && (float) $value <= $maximum;
}

function normalizeApplicationLuckStatistics(mixed $value): array
{
    if (!is_array($value)) return [];
    $normalized = [];
    foreach ($value as $characterId => $record) {
        if (count($normalized) >= XAR_LUCK_CHARACTER_MAXIMUM) break;
        if (!is_string($characterId) || !validApplicationDomainIdentifier($characterId, 180) || !is_array($record)) continue;
        $rollCount = is_int($record['rollCount'] ?? null) ? $record['rollCount'] : 0;
        $rawTotal = is_int($record['rawTotal'] ?? null) ? $record['rawTotal'] : 0;
        if ($rollCount < 0 || $rollCount > XAR_LUCK_ROLL_MAXIMUM || $rawTotal < $rollCount || $rawTotal > $rollCount * 100
            || ($rollCount === 0 && ($record['resetValue'] ?? null) !== 50)
            || ($rollCount > 0 && array_key_exists('resetValue', $record))) continue;
        $updatedAt = is_string($record['updatedAt'] ?? null) && strlen($record['updatedAt']) <= 80 && strtotime($record['updatedAt']) !== false
            ? $record['updatedAt'] : null;
        $startedAt = is_string($record['startedAt'] ?? null) && strlen($record['startedAt']) <= 80 && strtotime($record['startedAt']) !== false
            ? $record['startedAt'] : $updatedAt;
        if ($startedAt === null || $updatedAt === null) continue;
        $normalized[$characterId] = [
            'rollCount' => $rollCount,
            'rawTotal' => $rawTotal,
            'startedAt' => $startedAt,
            'updatedAt' => $updatedAt,
            ...($rollCount === 0 ? ['resetValue' => 50] : []),
        ];
    }
    return $normalized;
}

function validApplicationLuckDomain(array $payload): bool
{
    if (array_keys($payload) !== ['characters'] || !validApplicationDomainMap($payload['characters'], XAR_LUCK_CHARACTER_MAXIMUM, 180)) return false;
    foreach ($payload['characters'] as $characterId => $record) {
        if (!is_array($record)
            || array_diff(array_keys($record), ['rollCount', 'rawTotal', 'startedAt', 'updatedAt', 'resetValue']) !== []
            || !is_int($record['rollCount'] ?? null)
            || $record['rollCount'] < 0
            || ($record['rollCount'] === 0 && ($record['resetValue'] ?? null) !== 50)
            || ($record['rollCount'] > 0 && array_key_exists('resetValue', $record))
            || $record['rollCount'] > XAR_LUCK_ROLL_MAXIMUM
            || !is_int($record['rawTotal'] ?? null)
            || $record['rawTotal'] < $record['rollCount']
            || $record['rawTotal'] > $record['rollCount'] * 100
            || !validApplicationDomainText($record['startedAt'] ?? null, 80, false)
            || strtotime($record['startedAt']) === false
            || !validApplicationDomainText($record['updatedAt'] ?? null, 80, false)
            || strtotime($record['updatedAt']) === false) return false;
    }
    return true;
}

function applicationFogMaskBytes(mixed $value): ?string
{
    if (!is_array($value)
        || ($value['version'] ?? null) !== XAR_FOG_MASK_VERSION
        || !is_bool($value['enabled'] ?? null)
        || !is_int($value['width'] ?? null)
        || !is_int($value['height'] ?? null)
        || $value['width'] < XAR_FOG_RASTER_MINIMUM
        || $value['width'] > XAR_FOG_RASTER_MAXIMUM
        || $value['height'] < XAR_FOG_RASTER_MINIMUM
        || $value['height'] > XAR_FOG_RASTER_MAXIMUM
        || !is_string($value['mask'] ?? null)
        || strlen($value['mask']) > XAR_FOG_MASK_MAXIMUM_LENGTH
        || preg_match('/^[A-Za-z0-9_-]*$/D', $value['mask']) !== 1) {
        return null;
    }
    $expectedLength = (int) ceil(($value['width'] * $value['height']) / 8);
    if ($value['mask'] === '') {
        return str_repeat("\0", $expectedLength);
    }
    $base64 = strtr($value['mask'], '-_', '+/');
    $base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);
    $decoded = base64_decode($base64, true);
    return is_string($decoded) && strlen($decoded) === $expectedLength ? $decoded : null;
}

function validApplicationFogState(mixed $value): bool
{
    return applicationFogMaskBytes($value) !== null && (!is_array($value) || !array_key_exists('brightness', $value)
        || (is_int($value['brightness']) && $value['brightness'] >= 0 && $value['brightness'] <= 100));
}

function validApplicationMapFogState(array $map): bool
{
    if (!applicationValidMapScaleSettings($map)) return false;
    if(array_key_exists('terrainEffects',$map))try{normalizeApplicationTerrainEffects($map['terrainEffects']);}catch(RuntimeException){return false;}
    if(array_key_exists('visionZones',$map))try{normalizeApplicationVisionZones($map['visionZones']);}catch(RuntimeException){return false;}
    try{normalizePassages($map['passages']??null);}catch(RuntimeException $error){return false;}
    if (array_key_exists('lights', $map) && !validApplicationMapLights($map['lights'])) {
        return false;
    }
    if (array_key_exists('fog', $map) && !validApplicationFogState($map['fog'])) {
        return false;
    }
    if (array_key_exists('walls', $map) && !validApplicationWallState($map['walls'])) {
        return false;
    }
    if (array_key_exists('vision', $map) && !validApplicationVisionSettings($map['vision'])) {
        return false;
    }
    if (array_key_exists('lightingMode', $map) && !validApplicationMapLightingMode($map['lightingMode'])) {
        return false;
    }
    if (array_key_exists('customLighting', $map) && !validApplicationCustomLighting($map['customLighting'])) return false;
    if (!array_key_exists('layers', $map)) {
        return true;
    }
    if (!is_array($map['layers']) || count($map['layers']) > 3) {
        return false;
    }
    foreach ($map['layers'] as $layerId => $layer) {
        if (!in_array($layerId, ['basement', 'ground', 'upper'], true)
            || !is_array($layer)
            || !applicationValidMapScaleSettings($layer)
            || (array_key_exists('fog', $layer) && !validApplicationFogState($layer['fog']))
            || (array_key_exists('walls', $layer) && !validApplicationWallState($layer['walls']))
            || (array_key_exists('lights', $layer) && !validApplicationMapLights($layer['lights']))
            || (array_key_exists('vision', $layer) && !validApplicationVisionSettings($layer['vision']))
            || (array_key_exists('customLighting', $layer) && !validApplicationCustomLighting($layer['customLighting']))
            || (array_key_exists('lightingMode', $layer) && !validApplicationMapLightingMode($layer['lightingMode']))) {
            return false;
        }
    }
    return true;
}

function validApplicationCustomLighting(mixed $value): bool
{
    return is_array($value) && is_int($value['distance'] ?? null) && $value['distance'] >= 1 && $value['distance'] <= 40 && is_bool($value['night'] ?? null);
}

function normalizeApplicationMapLightingMode(mixed $value): string
{
    return in_array($value, ['dark', 'normal', 'bright', 'custom'], true) ? $value : 'normal';
}

function validApplicationMapLightingMode(mixed $value): bool
{
    return is_string($value) && in_array($value, ['dark', 'normal', 'bright', 'custom'], true);
}

function normalizeApplicationDarkVision(mixed $value): string
{
    return in_array($value, ['none', 'dim', 'full'], true) ? $value : 'none';
}

function validApplicationDarkVision(mixed $value): bool
{
    return is_string($value) && in_array($value, ['none', 'dim', 'full'], true);
}

function applicationActiveMapFogState(array $map): mixed
{
    $activeLayerId = in_array($map['activeLayerId'] ?? null, ['basement', 'ground', 'upper'], true)
        ? $map['activeLayerId']
        : 'ground';
    $activeLayer = is_array($map['layers'][$activeLayerId] ?? null) ? $map['layers'][$activeLayerId] : [];
    $fog = array_key_exists('fog', $activeLayer) ? $activeLayer['fog'] : ($map['fog'] ?? null);
    $enabled = false;
    foreach (['basement', 'ground', 'upper'] as $id) {
        $candidate = $map['layers'][$id]['fog'] ?? ($id === $activeLayerId ? ($map['fog'] ?? null) : null);
        if (is_array($candidate) && ($candidate['enabled'] ?? false) === true) $enabled = true;
    }
    if (!$enabled) return $fog;
    if (!validApplicationFogState($fog)) {
        $dimensions = applicationRasterDimensions($activeLayer['naturalWidth'] ?? ($map['naturalWidth'] ?? 1600), $activeLayer['naturalHeight'] ?? ($map['naturalHeight'] ?? 900));
        $fog = ['version' => XAR_FOG_MASK_VERSION, 'enabled' => false, ...$dimensions, 'mask' => ''];
    }
    // Keep intentional painted fog only. The vision mask hides unseen areas independently.
    $fog['enabled'] = true;
    return $fog;
}

function applicationMapVisionSettings(array $map): array
{
    $active = in_array($map['activeLayerId'] ?? null, ['basement', 'ground', 'upper'], true) ? $map['activeLayerId'] : 'ground';
    $current = $map['layers'][$active]['vision'] ?? ($map['vision'] ?? null);
    foreach (array_unique([$active, 'basement', 'ground', 'upper']) as $id) {
        $candidate = $map['layers'][$id]['vision'] ?? ($id === $active ? ($map['vision'] ?? null) : null);
        if (is_array($candidate) && ($candidate['enabled'] ?? false) === true) return normalizeApplicationVisionSettings($candidate);
    }
    return normalizeApplicationVisionSettings($current);
}

function validApplicationCollectionGroups(mixed $value): bool
{
    if(!validApplicationDomainObjectList($value,100))return false;
    $seen=[];$members=[];
    foreach($value as $group){
        $id=$group['id']??null;$name=$group['name']??null;
        if(!validApplicationDomainIdentifier($id,80)||isset($seen[$id])||!is_string($name)||trim($name)===''||preg_match('/\A[^\x00]{1,80}\z/u',$name)!==1||!validApplicationDomainIdentifierList($group['entryIds']??null,1000))return false;
        $seen[$id]=true;
        foreach($group['entryIds'] as $member){if(isset($members[$member]))return false;$members[$member]=true;}
    }
    return true;
}

function validApplicationMapLights(mixed $value): bool
{
    if (!validApplicationDomainObjectList($value, XAR_MAP_LIGHT_MAXIMUM)) return false;
    $seen = [];
    foreach ($value as $light) {
        $id = $light['id'] ?? null;
        if (!validApplicationDomainIdentifier($id, 80)
            || isset($seen[$id])
            || !is_string($light['name'] ?? null)
            || preg_match('/\A[^\x00]{1,80}\z/u', $light['name']) !== 1
            || trim($light['name']) === ''
            || !validApplicationDomainNumber($light['x'] ?? null, 0, 100)
            || !validApplicationDomainNumber($light['y'] ?? null, 0, 100)
            || (array_key_exists('visionDistance', $light)
                && (!is_int($light['visionDistance']) || $light['visionDistance'] < 1 || $light['visionDistance'] > XAR_VISION_MAXIMUM_DISTANCE))
            || (array_key_exists('enabled', $light) && !is_bool($light['enabled']))
            || (array_key_exists('visibleFromAfar', $light) && !is_bool($light['visibleFromAfar']))
            || (array_key_exists('iconHidden', $light) && !is_bool($light['iconHidden']))
            || (array_key_exists('portable', $light) && !is_bool($light['portable']))
            || (array_key_exists('carrierTokenId', $light)
                && !validApplicationDomainIdentifier($light['carrierTokenId'], 80, true))
            || (($light['carrierTokenId'] ?? null) !== null && ($light['portable'] ?? false) !== true)
            || (array_key_exists('color', $light)
                && (!is_string($light['color']) || preg_match('/^#[0-9a-f]{6}$/iD', $light['color']) !== 1))
            || (array_key_exists('icon', $light)
                && !in_array($light['icon'], ['torch', 'flame', 'orb', 'wisp'], true))) return false;
        $seen[$id] = true;
    }
    return true;
}

function normalizeApplicationMapLights(mixed $value): array
{
    // Malformed persisted lists fail closed; writes reject the entire map first.
    if (!validApplicationMapLights($value)) return [];
    $lights = array_map(static fn (array $light): array => [
        'id' => $light['id'],
        'name' => trim($light['name']),
        'x' => (float) $light['x'],
        'y' => (float) $light['y'],
        'visionDistance' => $light['visionDistance'] ?? XAR_VISION_DEFAULT_DISTANCE,
        'enabled' => $light['enabled'] ?? true,
        'visibleFromAfar' => $light['visibleFromAfar'] ?? false,
        'iconHidden' => $light['iconHidden'] ?? false,
        'portable' => $light['portable'] ?? false,
        'carrierTokenId' => ($light['portable'] ?? false) === true ? ($light['carrierTokenId'] ?? null) : null,
        'color' => strtolower((string) ($light['color'] ?? XAR_MAP_LIGHT_DEFAULT_COLOR)),
        'icon' => in_array($light['icon'] ?? null, ['torch', 'flame', 'orb', 'wisp'], true) ? $light['icon'] : 'torch',
    ], $value);
    usort($lights, static fn (array $left, array $right): int => strcmp($left['id'], $right['id']));
    return $lights;
}

function applicationFogCoversPoint(mixed $value, mixed $xPercent, mixed $yPercent): bool
{
    if (!is_array($value) || ($value['enabled'] ?? false) !== true || ($value['mask'] ?? '') === '') {
        return false;
    }
    $bytes = applicationFogMaskBytes($value);
    if ($bytes === null) {
        return false;
    }
    $x = max(0.0, min(100.0, is_numeric($xPercent) ? (float) $xPercent : 0.0));
    $y = max(0.0, min(100.0, is_numeric($yPercent) ? (float) $yPercent : 0.0));
    $column = (int) round(($x / 100) * ($value['width'] - 1));
    $row = (int) round(($y / 100) * ($value['height'] - 1));
    $index = $row * $value['width'] + $column;
    return (ord($bytes[intdiv($index, 8)]) & (1 << ($index % 8))) !== 0;
}

// Projection reads several points from the same enabled raster. Decode it
// once and keep the same point coverage and invalid-mask behavior.
function applicationMaskPointTester(mixed $value): Closure
{
    if (!is_array($value) || ($value['enabled'] ?? false) !== true) return static fn (): bool => false;
    $bytes = applicationFogMaskBytes($value);
    if ($bytes === null || $value['mask'] === '') return static fn (): bool => false;
    $width = $value['width'];
    $height = $value['height'];
    return static function (mixed $xPercent, mixed $yPercent) use ($bytes, $width, $height): bool {
        $x = max(0.0, min(100.0, is_numeric($xPercent) ? (float) $xPercent : 0.0));
        $y = max(0.0, min(100.0, is_numeric($yPercent) ? (float) $yPercent : 0.0));
        $column = (int) round(($x / 100) * ($width - 1));
        $row = (int) round(($y / 100) * ($height - 1));
        return applicationMaskBit($bytes, $row * $width + $column);
    };
}

function applicationWallMaskBytes(mixed $value): ?string
{
    if (!is_array($value)
        || ($value['version'] ?? null) !== XAR_WALL_MASK_VERSION
        || !is_int($value['width'] ?? null)
        || !is_int($value['height'] ?? null)
        || $value['width'] < XAR_FOG_RASTER_MINIMUM
        || $value['width'] > XAR_FOG_RASTER_MAXIMUM
        || $value['height'] < XAR_FOG_RASTER_MINIMUM
        || $value['height'] > XAR_FOG_RASTER_MAXIMUM
        || !is_string($value['mask'] ?? null)
        || strlen($value['mask']) > XAR_FOG_MASK_MAXIMUM_LENGTH
        || preg_match('/^[A-Za-z0-9_-]*$/D', $value['mask']) !== 1) {
        return null;
    }
    $expectedLength = (int) ceil(($value['width'] * $value['height']) / 8);
    if ($value['mask'] === '') {
        return str_repeat("\0", $expectedLength);
    }
    $base64 = strtr($value['mask'], '-_', '+/');
    $base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);
    $decoded = base64_decode($base64, true);
    return is_string($decoded) && strlen($decoded) === $expectedLength ? $decoded : null;
}

function validApplicationWallState(mixed $value): bool
{
    return applicationWallMaskBytes($value) !== null
        && (!array_key_exists('blockerMask', $value)
            || applicationWallMaskBytes([...$value, 'mask' => $value['blockerMask']]) !== null);
}

// Movement only: never feed this combined mask into vision or lighting.
function applicationMovementWalls(mixed $walls): mixed
{
    if (!is_array($walls) || empty($walls['blockerMask'])) return $walls;
    $opaque = applicationWallMaskBytes($walls);
    $blockers = applicationWallMaskBytes([...$walls, 'mask' => $walls['blockerMask']]);
    if ($opaque === null || $blockers === null) return $walls;
    $walls['mask'] = rtrim(strtr(base64_encode($opaque | $blockers), '+/', '-_'), '=');
    unset($walls['blockerMask']);
    return $walls;
}

function normalizeApplicationVisionSettings(mixed $value): array
{
    $distance = is_numeric(is_array($value) ? ($value['distance'] ?? null) : null)
        ? (int) round((float) $value['distance'])
        : XAR_VISION_DEFAULT_DISTANCE;
    $isolatedPlayerIds = [];
    foreach (is_array($value) && is_array($value['isolatedPlayerIds'] ?? null) ? $value['isolatedPlayerIds'] : [] as $playerId) {
        $playerId = is_string($playerId) ? trim($playerId) : '';
        if ($playerId !== '' && strlen($playerId) <= 128
            && preg_match('/^[A-Za-z0-9_-]+$/D', $playerId) === 1
            && !in_array($playerId, $isolatedPlayerIds, true)) {
            $isolatedPlayerIds[] = $playerId;
            if (count($isolatedPlayerIds) >= 200) {
                break;
            }
        }
    }
    return [
        'version' => XAR_VISION_SETTINGS_VERSION,
        'enabled' => is_array($value) && ($value['enabled'] ?? false) === true,
        'distance' => max(1, min(XAR_VISION_MAXIMUM_DISTANCE, $distance)),
        'shared' => is_array($value) && ($value['shared'] ?? false) === true,
        'isolatedPlayerIds' => $isolatedPlayerIds,
    ];
}

function validApplicationVisionSettings(mixed $value): bool
{
    return is_array($value)
        && ($value['version'] ?? null) === XAR_VISION_SETTINGS_VERSION
        && is_bool($value['enabled'] ?? null)
        && is_int($value['distance'] ?? null)
        && $value['distance'] >= 1
        && $value['distance'] <= XAR_VISION_MAXIMUM_DISTANCE
        && (!array_key_exists('shared', $value) || is_bool($value['shared']))
        && (!array_key_exists('isolatedPlayerIds', $value)
            || validApplicationDomainIdentifierList($value['isolatedPlayerIds'], 200, 128));
}

function validApplicationMapEffectPresets(mixed $value): bool
{
    if (!validApplicationDomainObjectList($value, 40)) {
        return false;
    }
    $seen = [];
    foreach ($value as $preset) {
        $id = $preset['id'] ?? null;
        if (($preset['version'] ?? null) !== 1
            || !validApplicationDomainIdentifier($id, 120)
            || isset($seen[$id])
            || !validApplicationDomainText($preset['name'] ?? null, 120, false)
            || !is_int($preset['naturalWidth'] ?? null)
            || !is_int($preset['naturalHeight'] ?? null)
            || $preset['naturalWidth'] < 1 || $preset['naturalWidth'] > 8192
            || $preset['naturalHeight'] < 1 || $preset['naturalHeight'] > 8192
            || !validApplicationFogState($preset['fog'] ?? null)
            || !validApplicationWallState($preset['walls'] ?? null)
            || !validApplicationVisionSettings($preset['vision'] ?? null)
            || (array_key_exists('lightingMode', $preset) && !validApplicationMapLightingMode($preset['lightingMode']))
            || !is_bool($preset['automatic'] ?? null)
            || !validApplicationDomainText($preset['createdAt'] ?? null, 80, false)
            || !validApplicationDomainText($preset['updatedAt'] ?? null, 80, false)
            || (array_key_exists('sourceSceneId', $preset)
                && !validApplicationDomainIdentifier($preset['sourceSceneId'], 80, true))
            || (array_key_exists('sourceLayerId', $preset)
                && !validApplicationDomainIdentifier($preset['sourceLayerId'], 80, true))) {
            return false;
        }
        $seen[$id] = true;
    }
    return true;
}

function applicationRasterDimensions(mixed $naturalWidth, mixed $naturalHeight): array
{
    $width = is_numeric($naturalWidth) && (float) $naturalWidth > 0 ? (float) $naturalWidth : 1600.0;
    $height = is_numeric($naturalHeight) && (float) $naturalHeight > 0 ? (float) $naturalHeight : 900.0;
    if ($width >= $height) {
        return [
            'width' => XAR_FOG_RASTER_MAXIMUM,
            'height' => max(XAR_FOG_RASTER_MINIMUM, min(XAR_FOG_RASTER_MAXIMUM, (int) round(XAR_FOG_RASTER_MAXIMUM * $height / $width))),
        ];
    }
    return [
        'width' => max(XAR_FOG_RASTER_MINIMUM, min(XAR_FOG_RASTER_MAXIMUM, (int) round(XAR_FOG_RASTER_MAXIMUM * $width / $height))),
        'height' => XAR_FOG_RASTER_MAXIMUM,
    ];
}

function emptyApplicationWallState(mixed $naturalWidth = 1600, mixed $naturalHeight = 900): array
{
    $dimensions = applicationRasterDimensions($naturalWidth, $naturalHeight);
    return ['version' => XAR_WALL_MASK_VERSION, 'width' => $dimensions['width'], 'height' => $dimensions['height'], 'mask' => ''];
}

function applicationTokenCanCarryLight(array $token): bool
{
    if (($token['healthOverride'] ?? null) === 'dead') return false;
    $maximum = is_numeric($token['maxHp'] ?? null) ? (float) $token['maxHp'] : 0.0;
    return !($maximum > 0 && is_numeric($token['hp'] ?? null) && (float) $token['hp'] <= 0);
}

function applicationMapLightsForLayer(array $map, string $requestedLayerId, ?array $tokens = null): array
{
    $layerId = in_array($requestedLayerId, ['basement', 'ground', 'upper'], true) ? $requestedLayerId : 'ground';
    $tokenList = is_array($tokens) ? $tokens : (is_array($map['tokens'] ?? null) ? $map['tokens'] : []);
    $tokenById = [];
    foreach ($tokenList as $token) {
        if (is_array($token) && validApplicationDomainIdentifier($token['id'] ?? null, 80)) {
            $tokenById[(string) $token['id']] = $token;
        }
    }
    $entries = [];
    $definedLayers = [];
    foreach (['basement', 'ground', 'upper'] as $sourceLayerId) {
        if (!is_array($map['layers'][$sourceLayerId] ?? null)) continue;
        $definedLayers[] = $sourceLayerId;
        foreach (normalizeApplicationMapLights($map['layers'][$sourceLayerId]['lights'] ?? []) as $light) {
            $entries[] = ['sourceLayerId' => $sourceLayerId, 'light' => $light];
        }
    }
    // A legacy active level can still live in the top-level alias while a
    // different level has already been materialized. An explicit level,
    // including an empty one, always remains authoritative.
    if (!in_array($layerId, $definedLayers, true)) {
        foreach (normalizeApplicationMapLights($map['lights'] ?? []) as $light) {
            $entries[] = ['sourceLayerId' => $layerId, 'light' => $light];
        }
    }
    usort($entries, static function (array $left, array $right): int {
        $byId = strcmp((string) $left['light']['id'], (string) $right['light']['id']);
        return $byId !== 0 ? $byId : strcmp((string) $left['sourceLayerId'], (string) $right['sourceLayerId']);
    });
    $seenLights = [];
    $seenCarriers = [];
    $result = [];
    foreach ($entries as $entry) {
        $light = $entry['light'];
        $lightId = (string) $light['id'];
        if (isset($seenLights[$lightId])) continue;
        $seenLights[$lightId] = true;
        $carrierId = is_string($light['carrierTokenId'] ?? null) ? $light['carrierTokenId'] : '';
        $carrier = $carrierId !== '' ? ($tokenById[$carrierId] ?? null) : null;
        $carrierValid = is_array($carrier) && applicationTokenCanCarryLight($carrier) && !isset($seenCarriers[$carrierId]);
        if ($carrierValid) {
            $seenCarriers[$carrierId] = true;
            $carrierLayerId = in_array($carrier['layerId'] ?? null, ['basement', 'ground', 'upper'], true)
                ? $carrier['layerId'] : 'ground';
            if ($carrierLayerId !== $layerId) continue;
            $light['x'] = max(0.0, min(100.0, is_numeric($carrier['x'] ?? null) ? (float) $carrier['x'] : 0.0));
            $light['y'] = max(0.0, min(100.0, is_numeric($carrier['y'] ?? null) ? (float) $carrier['y'] : 0.0));
            $result[] = $light;
            continue;
        }
        if ((string) $entry['sourceLayerId'] !== $layerId) continue;
        $light['carrierTokenId'] = null;
        $result[] = $light;
    }
    return array_slice($result, 0, XAR_MAP_LIGHT_MAXIMUM);
}

function applicationActiveMapOcclusionState(array $map, ?array $tokens = null): array
{
    $activeLayerId = in_array($map['activeLayerId'] ?? null, ['basement', 'ground', 'upper'], true)
        ? $map['activeLayerId']
        : 'ground';
    $activeLayer = is_array($map['layers'][$activeLayerId] ?? null) ? $map['layers'][$activeLayerId] : [];
    $naturalWidth = $activeLayer['naturalWidth'] ?? ($map['naturalWidth'] ?? 1600);
    $naturalHeight = $activeLayer['naturalHeight'] ?? ($map['naturalHeight'] ?? 900);
    $walls = $activeLayer['walls'] ?? ($map['walls'] ?? null);
    if (!validApplicationWallState($walls)) {
        $walls = emptyApplicationWallState($naturalWidth, $naturalHeight);
    }
    return [
        'walls' => applicationTerrainBarrierWalls($walls,[...$map,'tokens'=>$tokens??$map['tokens']??[]]),
        'fog' => applicationActiveMapFogState($map),
        'lights' => applicationMapLightsForLayer($map, $activeLayerId, $tokens),
        'vision' => applicationMapVisionSettings($map),
        'lightingMode' => normalizeApplicationMapLightingMode($activeLayer['lightingMode'] ?? ($map['lightingMode'] ?? null)),
        'customLighting' => $activeLayer['customLighting'] ?? $map['customLighting'] ?? [],
        'naturalWidth' => is_numeric($naturalWidth) && (float) $naturalWidth > 0 ? (float) $naturalWidth : 1600.0,
        'naturalHeight' => is_numeric($naturalHeight) && (float) $naturalHeight > 0 ? (float) $naturalHeight : 900.0,
    ];
}

function applicationMaskBit(string $bytes, int $index): bool
{
    $byteIndex = intdiv($index, 8);
    return isset($bytes[$byteIndex]) && (ord($bytes[$byteIndex]) & (1 << ($index % 8))) !== 0;
}

function applicationExpandMaskCells(string $bytes): string
{
    static $bits = [];
    if ($bits === []) {
        for ($byte = 0; $byte < 256; ++$byte) {
            $cells = '';
            for ($bit = 0; $bit < 8; ++$bit) $cells .= ($byte & (1 << $bit)) !== 0 ? "\xff" : "\0";
            $bits[chr($byte)] = $cells;
        }
    }
    return strtr($bytes, $bits);
}

function applicationSetMaskBit(string &$bytes, int $index, bool $value): void
{
    $byteIndex = intdiv($index, 8);
    if (!isset($bytes[$byteIndex])) {
        return;
    }
    $bit = 1 << ($index % 8);
    $current = ord($bytes[$byteIndex]);
    $bytes[$byteIndex] = chr($value ? ($current | $bit) : ($current & ~$bit));
}

function applicationWallCollisionAt(
    string $bytes,
    array $walls,
    float $centerX,
    float $centerY,
    float $radiusX,
    float $radiusY
): bool {
    $effectiveRadiusX = max(0.75, $radiusX);
    $effectiveRadiusY = max(0.75, $radiusY);
    $minimumX = max(0, (int) floor($centerX - $effectiveRadiusX - 1));
    $maximumX = min((int) $walls['width'] - 1, (int) ceil($centerX + $effectiveRadiusX + 1));
    $minimumY = max(0, (int) floor($centerY - $effectiveRadiusY - 1));
    $maximumY = min((int) $walls['height'] - 1, (int) ceil($centerY + $effectiveRadiusY + 1));
    for ($y = $minimumY; $y <= $maximumY; $y += 1) {
        for ($x = $minimumX; $x <= $maximumX; $x += 1) {
            if (!applicationMaskBit($bytes, $y * (int) $walls['width'] + $x)) {
                continue;
            }
            $normalizedX = ($x - $centerX) / ($effectiveRadiusX + 0.5);
            $normalizedY = ($y - $centerY) / ($effectiveRadiusY + 0.5);
            if ($normalizedX * $normalizedX + $normalizedY * $normalizedY <= 1.0) {
                return true;
            }
        }
    }
    return false;
}

function applicationResolveGmTokenPlacement(
    mixed $rawWalls,
    array $start,
    array $desired,
    mixed $tokenSize,
    mixed $naturalWidth,
    mixed $naturalHeight
): array {
    // MJ placement can cross walls; the final footprint still has to be clear.
    $checked = applicationResolveWallCollision($rawWalls, $desired, $desired, $tokenSize, $naturalWidth, $naturalHeight, false);
    return $checked['blocked']
        ? ['x' => max(0.0, min(100.0, (float) ($start['x'] ?? 0))), 'y' => max(0.0, min(100.0, (float) ($start['y'] ?? 0))), 'blocked' => true]
        : $checked;
}

function applicationResolveWallCollision(
    mixed $rawWalls,
    array $start,
    array $desired,
    mixed $tokenSize,
    mixed $naturalWidth,
    mixed $naturalHeight,
    bool $allowEscape = true
): array {
    $rawWalls = applicationMovementWalls($rawWalls);
    if (!validApplicationWallState($rawWalls) || (string) ($rawWalls['mask'] ?? '') === '') {
        return ['x' => (float) $desired['x'], 'y' => (float) $desired['y'], 'blocked' => false];
    }
    $bytes = applicationWallMaskBytes($rawWalls);
    if ($bytes === null) {
        return ['x' => (float) $desired['x'], 'y' => (float) $desired['y'], 'blocked' => false];
    }
    $width = (int) $rawWalls['width'];
    $height = (int) $rawWalls['height'];
    $safeNaturalWidth = is_numeric($naturalWidth) && (float) $naturalWidth > 0 ? (float) $naturalWidth : 1600.0;
    $safeNaturalHeight = is_numeric($naturalHeight) && (float) $naturalHeight > 0 ? (float) $naturalHeight : 900.0;
    $diameter = max(10.0, min(1000.0, is_numeric($tokenSize) ? (float) $tokenSize : 40.0));
    $startX = max(0.0, min(100.0, (float) ($start['x'] ?? 0)));
    $startY = max(0.0, min(100.0, (float) ($start['y'] ?? 0)));
    $desiredX = max(0.0, min(100.0, (float) ($desired['x'] ?? 0)));
    $desiredY = max(0.0, min(100.0, (float) ($desired['y'] ?? 0)));
    $startRasterX = $startX / 100 * max(1, $width - 1);
    $startRasterY = $startY / 100 * max(1, $height - 1);
    $desiredRasterX = $desiredX / 100 * max(1, $width - 1);
    $desiredRasterY = $desiredY / 100 * max(1, $height - 1);
    $radiusX = $diameter / 2 / $safeNaturalWidth * max(1, $width - 1);
    $radiusY = $diameter / 2 / $safeNaturalHeight * max(1, $height - 1);
    $collides = static function (float $progress) use (
        $bytes, $rawWalls, $startRasterX, $startRasterY, $desiredRasterX, $desiredRasterY, $radiusX, $radiusY
    ): bool {
        return applicationWallCollisionAt(
            $bytes,
            $rawWalls,
            $startRasterX + ($desiredRasterX - $startRasterX) * $progress,
            $startRasterY + ($desiredRasterY - $startRasterY) * $progress,
            $radiusX,
            $radiusY
        );
    };
    $pointAt = static function (float $progress, ?int $precision = null) use (
        $startX, $startY, $desiredX, $desiredY
    ): array {
        $point = [
            'x' => $startX + ($desiredX - $startX) * $progress,
            'y' => $startY + ($desiredY - $startY) * $progress,
        ];
        if ($precision === null) {
            return $point;
        }
        return ['x' => round($point['x'], $precision), 'y' => round($point['y'], $precision)];
    };
    $collidesPoint = static function (array $point) use (
        $bytes, $rawWalls, $width, $height, $radiusX, $radiusY
    ): bool {
        return applicationWallCollisionAt(
            $bytes,
            $rawWalls,
            (float) $point['x'] / 100 * max(1, $width - 1),
            (float) $point['y'] / 100 * max(1, $height - 1),
            $radiusX,
            $radiusY
        );
    };
    $steps = max(1, min(2048, (int) ceil(max(abs($desiredRasterX - $startRasterX), abs($desiredRasterY - $startRasterY)) * 2)));
    $startsInsideWall = $collides(0.0);
    $rasterDistance = hypot($desiredRasterX - $startRasterX, $desiredRasterY - $startRasterY);
    $shallowRecoveryProgress = $startsInsideWall && !$allowEscape && $rasterDistance > 0
        ? min(1.0, 0.02 / $rasterDistance)
        : 0.0;
    // Compatibilité 0.14.3 : seules les pénétrations numériques superficielles
    // créées par l'ancien arrondi peuvent ressortir dans le sens immédiatement
    // libre. Un token réellement couvert reste sous contrôle exclusif du MJ.
    $recoversShallowContact = $shallowRecoveryProgress > 0.0 && !$collides($shallowRecoveryProgress);
    if ($startsInsideWall && !$allowEscape && !$recoversShallowContact) {
        return ['x' => $startX, 'y' => $startY, 'blocked' => true];
    }
    $escapedInitialWall = !$startsInsideWall || $recoversShallowContact;
    $safeProgress = $recoversShallowContact ? $shallowRecoveryProgress : 0.0;
    for ($index = 1; $index <= $steps; $index += 1) {
        $progress = $index / $steps;
        $blocked = $collides($progress);
        if (!$escapedInitialWall) {
            if (!$blocked) {
                $escapedInitialWall = true;
                $safeProgress = $progress;
            }
            continue;
        }
        if (!$blocked) {
            $safeProgress = $progress;
            continue;
        }
        $low = $safeProgress;
        $high = $progress;
        for ($iteration = 0; $iteration < 10; $iteration += 1) {
            $middle = ($low + $high) / 2;
            if ($collides($middle)) {
                $high = $middle;
            } else {
                $low = $middle;
            }
        }
        // La valeur enregistrée doit rester hors du mur après son passage en
        // JSON. Un arrondi à trois décimales pouvait transformer le dernier
        // point sûr en position piégée et interdire ensuite tout recul Joueur.
        $safePoint = $pointAt($low, 6);
        if ($collidesPoint($safePoint)) {
            $safePoint = $pointAt($safeProgress, 6);
        }
        if ($collidesPoint($safePoint)) {
            $safePoint = $pointAt($safeProgress);
        }
        if ($collidesPoint($safePoint) && !$startsInsideWall) {
            $safePoint = ['x' => $startX, 'y' => $startY];
        }
        return [
            'x' => $safePoint['x'],
            'y' => $safePoint['y'],
            'blocked' => true,
        ];
    }
    if ($startsInsideWall && !$escapedInitialWall) {
        return ['x' => $startX, 'y' => $startY, 'blocked' => true];
    }
    return ['x' => $desiredX, 'y' => $desiredY, 'blocked' => false];
}

function applicationComputeBaseVisionMask(array $occlusion, array $origins, mixed $gridSize, int $distanceExtension = 0): array
{
    $vision = normalizeApplicationVisionSettings($occlusion['vision'] ?? null);
    if (!$vision['enabled'] || $origins === []) {
        return applicationCalculateBaseVisionMask($occlusion, $origins, $gridSize, $distanceExtension);
    }
    $grid = max(12.0, min(240.0, is_numeric($gridSize) ? (float) $gridSize : 50.0));
    $combined = null;
    $metadata = null;
    foreach (array_slice($origins, 0, 40) as $origin) {
        if (!is_array($origin) || !is_numeric($origin['x'] ?? null) || !is_numeric($origin['y'] ?? null)) continue;
        $geometry = [
            'walls' => $occlusion['walls'],
            'naturalWidth' => $occlusion['naturalWidth'] ?? 1600,
            'naturalHeight' => $occlusion['naturalHeight'] ?? 900,
            'x' => max(0.0, min(100.0, (float) $origin['x'])),
            'y' => max(0.0, min(100.0, (float) $origin['y'])),
            'range' => applicationOriginVisionDistance($origin, $vision) + $distanceExtension,
            'grid' => $grid,
        ];
        $part = applicationMemoizedVisionMask('base', $geometry,
            static fn (): array => applicationCalculateBaseVisionMask($occlusion, [$origin], $grid, $distanceExtension));
        $bytes = applicationWallMaskBytes($part);
        if ($bytes === null) return applicationCalculateBaseVisionMask($occlusion, $origins, $gridSize, $distanceExtension);
        $metadata ??= $part;
        $combined = $combined === null ? $bytes : $combined & $bytes;
    }
    if ($metadata === null) return applicationCalculateBaseVisionMask($occlusion, [], $gridSize, $distanceExtension);
    $metadata['mask'] = rtrim(strtr(base64_encode($combined), '+/', '-_'), '=');
    return $metadata;
}

function applicationFirstVisionDoorIntersection(array $doors, float $dx, float $dy, float $farthest): ?array
{
    $crossing = null;
    foreach ($doors as $door) {
        $cross = $dx * $door['dy'] - $dy * $door['dx'];
        if (abs($cross) < 1.0e-10) continue;
        $progress = $door['originSide'] / $cross;
        if ($progress < 0.0 || $progress >= $farthest) continue;
        $along = ($door['offsetX'] * $dy - $door['offsetY'] * $dx) / $cross;
        if ($along < -1.0e-10 || $along > 1.0 + 1.0e-10) continue;
        $farthest = $progress;
        $crossing = ['door'=>$door, 'progress'=>$progress];
    }
    return $crossing;
}

function applicationCalculateBaseVisionMask(array $occlusion, array $origins, mixed $gridSize, int $distanceExtension = 0): array
{
    $walls = $occlusion['walls'];
    $vision = normalizeApplicationVisionSettings($occlusion['vision'] ?? null);
    $width = (int) $walls['width'];
    $height = (int) $walls['height'];
    if (!$vision['enabled']) {
        return ['version' => XAR_WALL_MASK_VERSION, 'enabled' => false, 'width' => $width, 'height' => $height, 'mask' => ''];
    }
    $wallBytes = applicationWallMaskBytes($walls) ?? str_repeat("\0", (int) ceil(($width * $height) / 8));
    // Work on byte-addressable cells during the ray sweep. Packing and
    // unpacking happen in native string operations, preserving every bit and
    // the original ray samples without millions of PHP bit manipulations.
    static $packBits = [], $wallIndexCache = [];
    if ($packBits === []) {
        $alphabet = array_map('chr', range(0, 255));
        $packBits = array_combine(str_split(applicationExpandMaskCells(implode('', $alphabet)), 8), $alphabet);
    }
    $wallKey = $width . ':' . $height . ':' . hash('sha256', $wallBytes);
    if (isset($wallIndexCache[$wallKey])) {
        [$wallCellIndexes, $wallCells] = $wallIndexCache[$wallKey];
    } else {
        $wallCellIndexes = [];
        $wallCells = applicationExpandMaskCells($wallBytes);
        if (($walls['mask'] ?? '') !== '') {
            $offset = 0;
            while (($index = strpos($wallCells, "\xff", $offset)) !== false && $index < $width * $height) {
                $wallCellIndexes[] = $index;
                $offset = $index + 1;
            }
        }
        if (count($wallIndexCache) >= 2) array_shift($wallIndexCache);
        $wallIndexCache[$wallKey] = [$wallCellIndexes, $wallCells];
    }
    // Keep padding bits hidden exactly as in the compact mask.
    $hiddenCells = str_repeat("\xff", (int) ceil(($width * $height) / 8) * 8);
    $naturalWidth = max(1.0, (float) ($occlusion['naturalWidth'] ?? 1600));
    $naturalHeight = max(1.0, (float) ($occlusion['naturalHeight'] ?? 900));
    $safeGridSize = max(12.0, min(240.0, is_numeric($gridSize) ? (float) $gridSize : 50.0));
    $closedDoors = [];
    foreach ($walls['closedDoorSegments'] ?? [] as [$x1, $y1, $x2, $y2]) {
        $ax = $x1 / 100 * ($width - 1);
        $ay = $y1 / 100 * ($height - 1);
        $bx = $x2 / 100 * ($width - 1);
        $by = $y2 / 100 * ($height - 1);
        $closedDoors[] = ['ax'=>$ax, 'ay'=>$ay, 'dx'=>$bx-$ax, 'dy'=>$by-$ay,
            'minX'=>min($ax, $bx), 'maxX'=>max($ax, $bx), 'minY'=>min($ay, $by), 'maxY'=>max($ay, $by)];
    }
    $firstWallBodyReachesCell = static function (
        float $centerX,
        float $centerY,
        int $targetColumn,
        int $targetRow
    ) use ($wallCells, $width, $height): bool {
        $deltaX = $targetColumn - $centerX;
        $deltaY = $targetRow - $centerY;
        $steps = max(1, (int) ceil(max(abs($deltaX), abs($deltaY)) * 2));
        $previousIndex = -1;
        $wallEncountered = false;
        for ($step = 1; $step <= $steps; $step += 1) {
            $progress = $step / $steps;
            $column = (int) round($centerX + $deltaX * $progress);
            $row = (int) round($centerY + $deltaY * $progress);
            if ($column < 0 || $column >= $width || $row < 0 || $row >= $height) {
                return false;
            }
            $cellIndex = $row * $width + $column;
            if ($cellIndex === $previousIndex) {
                continue;
            }
            $previousIndex = $cellIndex;
            $cellIsWall = $wallCells[$cellIndex] !== "\0";
            if ($wallEncountered && !$cellIsWall) {
                return false;
            }
            if ($cellIsWall) {
                $wallEncountered = true;
            }
            if ($column === $targetColumn && $row === $targetRow) {
                return $cellIsWall;
            }
        }
        return false;
    };
    $clearCell = static function (string &$bytes, float $x, float $y) use ($width, $height): void {
        $column = (int) round($x);
        $row = (int) round($y);
        if ($column < 0 || $column >= $width || $row < 0 || $row >= $height) {
            return;
        }
        $bytes[$row * $width + $column] = "\0";
    };
    foreach (array_slice($origins, 0, 40) as $origin) {
        if (!is_array($origin) || !is_numeric($origin['x'] ?? null) || !is_numeric($origin['y'] ?? null)) {
            continue;
        }
        $radiusNatural = (applicationOriginVisionDistance($origin, $vision) + $distanceExtension) * $safeGridSize;
        $radiusX = max(1.0, $radiusNatural / $naturalWidth * max(1, $width - 1));
        $radiusY = max(1.0, $radiusNatural / $naturalHeight * max(1, $height - 1));
        $centerX = max(0.0, min(100.0, (float) $origin['x'])) / 100 * max(1, $width - 1);
        $centerY = max(0.0, min(100.0, (float) $origin['y'])) / 100 * max(1, $height - 1);
        $clearCell($hiddenCells, $centerX, $centerY);
        $originColumn = (int) round($centerX);
        $originRow = (int) round($centerY);
        if ($wallCells[$originRow * $width + $originColumn] !== "\0") {
            continue;
        }
        $nearbyDoors = [];
        foreach ($closedDoors as $door) {
            if ($door['minX'] > $centerX + $radiusX || $door['maxX'] < $centerX - $radiusX
                || $door['minY'] > $centerY + $radiusY || $door['maxY'] < $centerY - $radiusY) continue;
            $offsetX = $door['ax'] - $centerX;
            $offsetY = $door['ay'] - $centerY;
            $nearbyDoors[] = [...$door, 'offsetX'=>$offsetX, 'offsetY'=>$offsetY,
                'originSide'=>$offsetX * $door['dy'] - $offsetY * $door['dx']];
        }
        $ellipseXSquares = $ellipseYSquares = [];
        for ($column = 0; $column < $width; ++$column) {
            $delta = ($column - $centerX) / $radiusX;
            $ellipseXSquares[$column] = $delta * $delta;
        }
        for ($row = 0; $row < $height; ++$row) {
            $delta = ($row - $centerY) / $radiusY;
            $ellipseYSquares[$row] = $delta * $delta;
        }
        if (($walls['mask'] ?? '') === '' && $nearbyDoors === []) {
            $minimumX = max(0, (int) floor($centerX - $radiusX));
            $maximumX = min($width - 1, (int) ceil($centerX + $radiusX));
            $minimumY = max(0, (int) floor($centerY - $radiusY));
            $maximumY = min($height - 1, (int) ceil($centerY + $radiusY));
            for ($y = $minimumY; $y <= $maximumY; $y += 1) {
                for ($x = $minimumX; $x <= $maximumX; $x += 1) {
                    if ($ellipseXSquares[$x] + $ellipseYSquares[$y] <= 1.0) {
                        $hiddenCells[$y * $width + $x] = "\0";
                    }
                }
            }
            continue;
        }
        $maximumRadius = min(max($radiusX, $radiusY), sqrt($width * $width + $height * $height));
        $rayCount = max(96, min(2048, (int) ceil(M_PI * 2 * $maximumRadius * 1.8)));
        // Before this normalized radius, rounding the coordinates to a cell
        // cannot push the sample outside the ellipse. Keep checking the edge
        // with the original expression, including tangencies.
        $safeProgress = max(0.0, 1.0 - hypot(0.500000001 / $radiusX, 0.500000001 / $radiusY) - 1.0e-12);
        for ($ray = 0; $ray < $rayCount; $ray += 1) {
            $angle = $ray / $rayCount * M_PI * 2;
            $cosine = cos($angle);
            $sine = sin($angle);
            $fullDeltaX = $cosine * $radiusX;
            $fullDeltaY = $sine * $radiusY;
            $visibleProgress = 1.0;
            if ($fullDeltaX > 0) {
                $visibleProgress = min($visibleProgress, ($width - 1 - $centerX) / $fullDeltaX);
            } elseif ($fullDeltaX < 0) {
                $visibleProgress = min($visibleProgress, $centerX / -$fullDeltaX);
            }
            if ($fullDeltaY > 0) {
                $visibleProgress = min($visibleProgress, ($height - 1 - $centerY) / $fullDeltaY);
            } elseif ($fullDeltaY < 0) {
                $visibleProgress = min($visibleProgress, $centerY / -$fullDeltaY);
            }
            $visibleProgress = max(0.0, min(1.0, $visibleProgress));
            $crossing = $nearbyDoors === [] ? null
                : applicationFirstVisionDoorIntersection($nearbyDoors, $fullDeltaX, $fullDeltaY, $visibleProgress);
            if ($crossing !== null) $visibleProgress = $crossing['progress'];
            $deltaX = $fullDeltaX * $visibleProgress;
            $deltaY = $fullDeltaY * $visibleProgress;
            $raySteps = max(1, (int) ceil(max(abs($deltaX), abs($deltaY)) * 2));
            $safeSteps = $visibleProgress <= $safeProgress ? $raySteps : (int) floor($raySteps * $safeProgress / $visibleProgress);
            $previousIndex = -1;
            $wallEncountered = false;
            for ($step = 0; $step <= $raySteps; $step += 1) {
                $progress = $step / $raySteps;
                $column = (int) round($centerX + $deltaX * $progress);
                $row = (int) round($centerY + $deltaY * $progress);
                if ($column < 0 || $column >= $width || $row < 0 || $row >= $height) {
                    break;
                }
                if ($crossing !== null) {
                    $door = $crossing['door'];
                    $cellSide = ($column - $door['ax']) * $door['dy'] - ($row - $door['ay']) * $door['dx'];
                    if ($door['originSide'] * $cellSide > 0.0) break;
                }
                $cellIndex = $row * $width + $column;
                if ($cellIndex === $previousIndex) {
                    continue;
                }
                $previousIndex = $cellIndex;
                if ($step > $safeSteps && $ellipseXSquares[$column] + $ellipseYSquares[$row] > 1.0 + 1.0e-12) {
                    break;
                }
                $cellIsWall = $wallCells[$cellIndex] !== "\0";
                if ($wallEncountered && !$cellIsWall) {
                    break;
                }
                $hiddenCells[$cellIndex] = "\0";
                if ($step > 0 && $cellIsWall) {
                    $wallEncountered = true;
                }
            }
        }
        // Le balayage angulaire garde le coût faible pour l'espace libre. Les
        // cellules du mur encore noires sont ensuite testées sur leur segment
        // exact : seul le premier corps solide rencontré est révélé, jamais un
        // second mur séparé par une cellule libre ni l'espace situé derrière.
        foreach ($wallCellIndexes as $cellIndex) {
            if ($hiddenCells[$cellIndex] === "\0") {
                continue;
            }
            $column = $cellIndex % $width;
            $row = intdiv($cellIndex, $width);
            if ($ellipseXSquares[$column] + $ellipseYSquares[$row] > 1.0 + 1.0e-12) {
                continue;
            }
            if ($nearbyDoors !== []
                && applicationFirstVisionDoorIntersection($nearbyDoors, $column - $centerX, $row - $centerY, 1.0) !== null) continue;
            if ($firstWallBodyReachesCell($centerX, $centerY, $column, $row)) {
                $hiddenCells[$cellIndex] = "\0";
            }
        }
    }
    return [
        'version' => XAR_WALL_MASK_VERSION,
        'enabled' => true,
        'width' => $width,
        'height' => $height,
        'mask' => rtrim(strtr(base64_encode(strtr($hiddenCells, $packBits)), '+/', '-_'), '='),
    ];
}

function normalizeApplicationVisionDistance(mixed $value = null): int
{
    return is_numeric($value) && is_finite((float) $value)
        ? max(1, min(XAR_VISION_MAXIMUM_DISTANCE, (int) round((float) $value)))
        : XAR_VISION_DEFAULT_DISTANCE;
}

function applicationOriginVisionDistance(array $origin, array $vision): int
{
    if (($origin['environmentAdjusted'] ?? false) === true) {
        return is_numeric($origin['visionDistance'] ?? null) && is_finite((float) $origin['visionDistance'])
            ? max(1, min(120, (int) round((float) $origin['visionDistance'])))
            : XAR_VISION_DEFAULT_DISTANCE;
    }
    return array_key_exists('visionDistance', $origin)
        ? normalizeApplicationVisionDistance($origin['visionDistance'])
        : (int) $vision['distance'];
}

function applicationEffectiveVisionDistance(mixed $baseDistance, mixed $lightingMode, mixed $darkVision, array $custom = []): int
{
    $mode = normalizeApplicationMapLightingMode($lightingMode);
    $sight = normalizeApplicationDarkVision($darkVision);
    $base = normalizeApplicationVisionDistance($baseDistance);
    if ($mode === 'custom') return max(1, min(40, (int) ($custom['distance'] ?? 8))) * (($custom['night'] ?? false) === true && $sight === 'full' ? 2 : 1);
    if ($mode === 'bright') return 16;
    if ($mode === 'dark') return $sight === 'full' ? 8 : 4;
    return $base;
}

function applicationVisionFadeDistance(mixed $distance): int
{
    return max(1, min(30, (int) round((is_numeric($distance) ? (float) $distance : 1.0) * 3 / 4)));
}

function applicationRemoteLightDetectionDistance(mixed $distance, mixed $lightingMode): int
{
    $base = is_numeric($distance) && is_finite((float) $distance)
        ? max(1, min(40, (int) round((float) $distance))) : XAR_VISION_DEFAULT_DISTANCE;
    return in_array(normalizeApplicationMapLightingMode($lightingMode), ['dark', 'normal'], true)
        ? min(120, $base * 3) : $base;
}

function applicationPreparedVisionOrigins(array $occlusion, array $origins): array
{
    $applyEnvironment = array_key_exists('lightingMode', $occlusion);
    $mode = normalizeApplicationMapLightingMode($occlusion['lightingMode'] ?? null);
    $vision = normalizeApplicationVisionSettings($occlusion['vision'] ?? null);
    $prepared = [];
    foreach (array_slice($origins, 0, 40) as $origin) {
        if (!is_array($origin) || !is_numeric($origin['x'] ?? null) || !is_numeric($origin['y'] ?? null)) continue;
        $source = ($origin['source'] ?? null) === 'light' ? 'light' : 'token';
        $darkVision = $mode === 'custom' && ($occlusion['customLighting']['night'] ?? false) !== true ? 'none' : normalizeApplicationDarkVision($origin['darkVision'] ?? null);
        $distance = ($origin['environmentAdjusted'] ?? false) === true || $source === 'light' || !$applyEnvironment
            ? applicationOriginVisionDistance($origin, $vision)
            : applicationEffectiveVisionDistance(applicationOriginVisionDistance($origin, $vision), $mode, $darkVision, $occlusion['customLighting'] ?? []);
        $prepared[] = [
            ...$origin,
            'x' => max(0.0, min(100.0, (float) $origin['x'])),
            'y' => max(0.0, min(100.0, (float) $origin['y'])),
            'visionDistance' => $distance,
            'darkVision' => $darkVision,
            'source' => $source,
            'environmentAdjusted' => true,
        ];
    }
    return $prepared;
}

function applicationLightCenterBlocked(array $occlusion, array $light): bool
{
    if (applicationFogCoversPoint($occlusion['fog'] ?? null, $light['x'], $light['y'])) return true;
    $walls = $occlusion['walls'];
    $bytes = applicationWallMaskBytes($walls);
    if ($bytes === null) return true;
    $column = (int) round((float) $light['x'] / 100 * ($walls['width'] - 1));
    $row = (int) round((float) $light['y'] / 100 * ($walls['height'] - 1));
    return applicationMaskBit($bytes, $row * $walls['width'] + $column);
}

function applicationVisionWallsWithFog(array $occlusion): array
{
    $walls = $occlusion['walls']; $fog = $occlusion['fog'] ?? null;
    if (!is_array($fog) || ($fog['enabled'] ?? false) !== true || ($fog['mask'] ?? '') === '') return $walls;
    $painted = applicationFogMaskBytes($fog);
    if ($painted === null) return $walls;
    $width = $walls['width']; $height = $walls['height'];
    $bytes = applicationWallMaskBytes($walls) ?? str_repeat("\0", (int) ceil($width * $height / 8));
    if ($width === $fog['width'] && $height === $fog['height']) $bytes = $bytes | $painted;
    else {
        $columns = [];
        for ($x = 0; $x < $width; $x++) $columns[] = (int) round($x / ($width - 1) * ($fog['width'] - 1));
        for ($y = 0; $y < $height; $y++) {
            $row = (int) round($y / ($height - 1) * ($fog['height'] - 1)) * $fog['width'];
            for ($x = 0; $x < $width; $x++) if (applicationMaskBit($painted, $row + $columns[$x])) applicationSetMaskBit($bytes, $y * $width + $x, true);
        }
    }
    $walls['mask'] = rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    return $walls;
}

function applicationResolveVisionRelays(array $occlusion, array $origins, mixed $gridSize): array
{
    $occlusion['walls'] = applicationVisionWallsWithFog($occlusion);
    $origins = applicationPreparedVisionOrigins($occlusion, $origins);
    $mask = applicationComputeBaseVisionMask($occlusion, $origins, $gridSize);
    // The halo detects an anonymous presence for every observer; only the
    // strict mask permits the full token and its sheet to be projected.
    $viewerSeesFade = $origins !== [];
    $result = ['mask' => $mask, 'origins' => $origins, 'activatedLightIds' => [], 'viewerSeesFade' => $viewerSeesFade, 'sightWalls' => $occlusion['walls']];
    if (!$mask['enabled'] || $origins === []) return $result;
    $bytes = applicationWallMaskBytes($mask);
    if ($bytes === null) return $result;
    $remaining = array_values(array_filter(normalizeApplicationMapLights($occlusion['lights'] ?? []),
        static fn (array $light): bool => $light['enabled'] && !applicationLightCenterBlocked($occlusion, $light)));
    $remoteMasks = [];
    $lightingMode = normalizeApplicationMapLightingMode($occlusion['lightingMode'] ?? null);
    $allowsRemoteDetection = array_key_exists('lightingMode', $occlusion) && in_array($lightingMode, ['dark', 'normal'], true);
    // Hidden bits combine with AND: each new relay contributes exactly once.
    $distantBytes = null;
    $distantComputed = false;
    // Initial token origins keep their own forty slots; lights never displace them.
    do {
        $changed = false;
        foreach ($remaining as $index => $light) {
            $column = (int) round($light['x'] / 100 * ($mask['width'] - 1));
            $row = (int) round($light['y'] / 100 * ($mask['height'] - 1));
            $visible = !applicationMaskBit($bytes, $row * $mask['width'] + $column);
            // Most lights are already in ordinary sight. Computing every
            // observer's triple-range mask before testing that fact made a
            // shared view expensive even when the scene had no lights at all.
            if (!$visible && ($light['visibleFromAfar'] ?? false) === true) {
                if (!$distantComputed) {
                    $distance = (int) ceil(hypot((float)($occlusion['naturalWidth']??1600),(float)($occlusion['naturalHeight']??900))/max(12,(float)($gridSize?:50)))+1;
                    $distantBytes = applicationWallMaskBytes(applicationComputeBaseVisionMask($occlusion,$origins,$gridSize,$distance));
                    $distantComputed = true;
                }
                $visible = $distantBytes !== null && !applicationMaskBit($distantBytes, $row * $mask['width'] + $column);
            }
            if (!$visible && $allowsRemoteDetection) {
                foreach ($origins as $originIndex => $observer) {
                    if (!array_key_exists($originIndex, $remoteMasks)) {
                        $remoteMasks[$originIndex] = applicationWallMaskBytes(applicationComputeBaseVisionMask($occlusion, [[
                            ...$observer,
                            'visionDistance' => applicationRemoteLightDetectionDistance($observer['visionDistance'] ?? null, $lightingMode),
                            'environmentAdjusted' => true,
                        ]], $gridSize));
                    }
                    $remoteBytes = $remoteMasks[$originIndex];
                    if ($remoteBytes !== null && !applicationMaskBit($remoteBytes, $row * $mask['width'] + $column)) {
                        $visible = true;
                        break;
                    }
                }
            }
            if (!$visible) continue;
            $origin = [
                'x' => $light['x'], 'y' => $light['y'], 'visionDistance' => $light['visionDistance'],
                'darkVision' => 'none', 'source' => 'light', 'environmentAdjusted' => true,
            ];
            $addition = applicationComputeBaseVisionMask($occlusion, [$origin], $gridSize);
            $additionBytes = applicationWallMaskBytes($addition);
            if ($additionBytes === null) continue;
            $bytes = $bytes & $additionBytes;
            $result['origins'][] = $origin;
            $result['activatedLightIds'][] = $light['id'];
            unset($remaining[$index]);
            $changed = true;
        }
    } while ($changed && $remaining !== []);
    $mask['mask'] = rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    $result['mask'] = $mask;
    return $result;
}

function applicationComputeVisionMask(array $occlusion, array $origins, mixed $gridSize): array
{
    return applicationResolveVisionRelays($occlusion, $origins, $gridSize)['mask'];
}

function applicationComputeVisionRenderMask(array $occlusion, array $origins, mixed $gridSize): array
{
    $geometry = array_intersect_key($occlusion, array_flip([
        'walls', 'fog', 'lights', 'vision', 'lightingMode', 'customLighting', 'naturalWidth', 'naturalHeight',
    ]));
    $viewerOrigins = array_map(static fn ($origin) => is_array($origin)
        ? array_intersect_key($origin, array_flip(['x', 'y', 'visionDistance', 'darkVision', 'source', 'environmentAdjusted'])) : $origin,
        array_slice($origins, 0, 40));
    return applicationMemoizedVisionMask('render', [$geometry, $viewerOrigins, $gridSize],
        static fn (): array => applicationCalculateVisionRenderMask($occlusion, $origins, $gridSize));
}

function applicationCalculateVisionRenderMask(array $occlusion, array $origins, mixed $gridSize): array
{
    $resolved = applicationResolveVisionRelays($occlusion, $origins, $gridSize);
    $sightOcclusion = [...$occlusion, 'walls' => $resolved['sightWalls']];
    $strict = $resolved['mask'];
    if (!$strict['enabled']) return $strict;
    $width = $strict['width']; $height = $strict['height'];
    $strictBytes = applicationWallMaskBytes($strict);
    if ($strictBytes === null) return $strict;
    $tokenBytes = $strictBytes;
    $cellCount = $width * $height;
    $opacity = substr(applicationExpandMaskCells($strictBytes), 0, $cellCount);
    $naturalWidth = max(1.0, (float) ($occlusion['naturalWidth'] ?? 1600));
    $naturalHeight = max(1.0, (float) ($occlusion['naturalHeight'] ?? 900));
    $grid = max(12.0, min(240.0, is_numeric($gridSize) ? (float) $gridSize : 50.0));
    $vision = normalizeApplicationVisionSettings($occlusion['vision'] ?? null);
    $environmentLighting = array_key_exists('lightingMode', $occlusion);
    $lastColumn = max(1, $width - 1);
    $lastRow = max(1, $height - 1);
    foreach ($resolved['origins'] as $origin) {
        if (!is_array($origin) || !is_numeric($origin['x'] ?? null) || !is_numeric($origin['y'] ?? null)) continue;
        $originDistance = applicationOriginVisionDistance($origin, $vision);
        $fadeDistance = $environmentLighting ? applicationVisionFadeDistance($originDistance) : 6;
        $extended = applicationComputeBaseVisionMask($sightOcclusion, [$origin], $grid, $fadeDistance);
        $extendedBytes = applicationWallMaskBytes($extended);
        if ($extendedBytes === null) continue;
        if (($resolved['viewerSeesFade'] ?? false) === true) $tokenBytes = $tokenBytes & $extendedBytes;
        $radius = $originDistance * $grid;
        $centerX = max(0.0, min(100.0, (float) $origin['x'])) / 100 * $lastColumn;
        $centerY = max(0.0, min(100.0, (float) $origin['y'])) / 100 * $lastRow;
        $columnDistances = $rowDistances = [];
        for ($column = 0; $column < $width; ++$column) $columnDistances[$column] = ($column - $centerX) / $lastColumn * $naturalWidth;
        for ($row = 0; $row < $height; ++$row) $rowDistances[$row] = ($row - $centerY) / $lastRow * $naturalHeight;
        // Only the ring hidden by strict vision and reached by this extension
        // can gain opacity. Skip whole hidden/strictly visible regions in C.
        $fadeCells = applicationExpandMaskCells($strictBytes & ~$extendedBytes);
        $fadeRadius = $fadeDistance * $grid;
        $offset = 0;
        while (($index = strpos($fadeCells, "\xff", $offset)) !== false && $index < $cellCount) {
            $offset = $index + 1;
            if ($opacity[$index] === "\0") continue;
            $distance = hypot($columnDistances[$index % $width], $rowDistances[intdiv($index, $width)]);
            $t = max(0.0, min(1.0, ($distance - $radius) / $fadeRadius));
            $alpha = (int) round(255 * $t * $t * (3 - 2 * $t));
            if ($alpha < ord($opacity[$index])) $opacity[$index] = chr($alpha);
        }
    }
    $strict['opacity'] = rtrim(strtr(base64_encode($opacity), '+/', '-_'), '=');
    // Visual fog cannot override wall occlusion. This second mask reaches the
    // map edge so distant open ground remains translucent while the space
    // behind a wall stays completely black, irrespective of vision distance.
    $walls = $occlusion['walls'] ?? [];
    $strict['occludedMask'] = ($walls['mask'] ?? '') === '' ? ''
        : ($resolved['origins'] === [] ? $strict['mask']
            : applicationComputeBaseVisionMask($occlusion, $resolved['origins'], $grid,
                (int) ceil(hypot($naturalWidth, $naturalHeight) / $grid) + 1)['mask']);
    if (($resolved['viewerSeesFade'] ?? false) === true) {
        $strict['tokenMask'] = rtrim(strtr(base64_encode($tokenBytes), '+/', '-_'), '=');
    }
    return $strict;
}

function applicationVisionCoversPoint(mixed $value, mixed $xPercent, mixed $yPercent): bool
{
    if (!is_array($value) || ($value['enabled'] ?? false) !== true) {
        return false;
    }
    $bytes = applicationFogMaskBytes([
        'version' => XAR_FOG_MASK_VERSION,
        'enabled' => true,
        'width' => $value['width'] ?? null,
        'height' => $value['height'] ?? null,
        'mask' => $value['mask'] ?? null,
    ]);
    if ($bytes === null) {
        return false;
    }
    $x = max(0.0, min(100.0, is_numeric($xPercent) ? (float) $xPercent : 0.0));
    $y = max(0.0, min(100.0, is_numeric($yPercent) ? (float) $yPercent : 0.0));
    $column = (int) round(($x / 100) * ($value['width'] - 1));
    $row = (int) round(($y / 100) * ($value['height'] - 1));
    return applicationMaskBit($bytes, $row * (int) $value['width'] + $column);
}

function applicationVisionTokenCoversPoint(mixed $value, mixed $xPercent, mixed $yPercent): bool
{
    if (!is_array($value) || !is_string($value['tokenMask'] ?? null)) {
        return applicationVisionCoversPoint($value, $xPercent, $yPercent);
    }
    $tokenMask = $value;
    $tokenMask['mask'] = $value['tokenMask'];
    return applicationVisionCoversPoint($tokenMask, $xPercent, $yPercent);
}

function validApplicationTokenStats(mixed $value): bool
{
    if (!validApplicationDomainObjectList($value, 20)) {
        return false;
    }
    foreach ($value as $entry) {
        if ((array_key_exists('id', $entry) && !validApplicationDomainIdentifier($entry['id'], 120))
            || (array_key_exists('label', $entry) && !validApplicationDomainText($entry['label'], 40))
            || (array_key_exists('value', $entry) && !validApplicationDomainText($entry['value'], 80))) {
            return false;
        }
    }
    return true;
}

function validApplicationAbilityFormula(mixed $value): bool { return validEffectFormula($value); }

function validApplicationAbilities(mixed $value): bool
{
    if (!validApplicationDomainObjectList($value, 200)) {
        return false;
    }
    foreach ($value as $entry) {
        if (applicationPrayerTheme($entry['completionCue']['visual']['theme'] ?? null)
            || !validApplicationAbilityEffects($entry)
            || !validApplicationDomainIdentifier($entry['id'] ?? null, 120)
            || !validApplicationDomainText($entry['name'] ?? null, 120, false)
            || (array_key_exists('name', $entry) && !validApplicationDomainText($entry['name'], 120, false))
            || !validApplicationDomainText($entry['formula'] ?? null, 100, false)
            || !validApplicationAbilityFormula($entry['formula'] ?? null)
            || (array_key_exists('damageType', $entry) && applicationDamageType($entry['damageType']) === null)
            || !validApplicationOptionalDamageElement($entry)
            || (array_key_exists('description', $entry) && !validApplicationDomainText($entry['description'], 2000))) {
            return false;
        }
    }
    return true;
}

function validApplicationWeaponAttacks(mixed $value): bool
{
    if (!validApplicationDomainObjectList($value, 30)) {
        return false;
    }
    foreach ($value as $entry) {
        if (!validApplicationDomainIdentifier($entry['id'] ?? null, 120)
            || !validApplicationDomainText($entry['formula'] ?? null, 100, false)
            || !validApplicationAbilityFormula($entry['formula'] ?? null)
            || applicationDamageType($entry['damageType'] ?? null) === null
            || !validApplicationOptionalDamageElement($entry)
            || (array_key_exists('reach',$entry) && !in_array($entry['reach'],['melee','reach','ranged'],true))
            || (array_key_exists('naturalWeapon',$entry)&&!is_bool($entry['naturalWeapon']))
            || (array_key_exists('finesse',$entry)&&!is_bool($entry['finesse']))
            || (isset($entry['equipmentBinding'])&&(!is_array($entry['equipmentBinding'])||!in_array($entry['equipmentBinding']['kind']??'',['item','set'],true)||!equipmentId($entry['equipmentBinding']['id']??null)))
            || (array_key_exists('damageTargeting',$entry)&&!validApplicationDamageTargeting($entry['damageTargeting']))
            || (array_key_exists('projectile',$entry)&&!is_bool($entry['projectile']))
            || (array_key_exists('targetCount',$entry) && (!is_int($entry['targetCount']) || $entry['targetCount']<1 || $entry['targetCount']>20))
            || (array_key_exists('onHitConditions', $entry) && !validApplicationConditions($entry['onHitConditions']))) {
            return false;
        }
    }
    return true;
}

function validApplicationTokenDomain(array $payload): bool
{
    if (array_key_exists('prayerCharges', $payload) && !validApplicationPrayerCharges($payload['prayerCharges'])) return false;
    if (array_key_exists('bloodTrackingSourceTokenId', $payload)
        && !validApplicationDomainIdentifier($payload['bloodTrackingSourceTokenId'], 80)) return false;
    if (array_key_exists('experimentalMixture', $payload) && !validApplicationExperimentalMixture($payload['experimentalMixture'])) return false;
    if (array_key_exists('experimentalMixtureCharges', $payload) && !validApplicationExperimentalMixtureCharges($payload['experimentalMixtureCharges'])) return false;
    if (array_key_exists('concealment', $payload) && (!is_array($payload['concealment'])
        || array_keys($payload['concealment']) !== ['result'] || !is_int($payload['concealment']['result'])
        || $payload['concealment']['result'] < -99 || $payload['concealment']['result'] > 200)) return false;
    foreach ([
        'bestiaryRole' => ['peaceful', 'neutral', 'enemy'],
        'bestiaryRank' => ['weak', 'medium', 'strong', 'major'],
        'bestiaryProfile' => ['ordinary', 'elite'],
    ] as $field => $choices) {
        if (array_key_exists($field, $payload) && !in_array($payload[$field], $choices, true)) return false;
    }
    if (array_key_exists('elementalResistances', $payload) && !validApplicationElementalResistances($payload['elementalResistances'])) return false;
    if (array_key_exists('sizeCategory', $payload) && !applicationUnitSizeCategoryValid($payload['sizeCategory'])) return false;
    if(isset($payload['terrainBarrier'])&&(!is_array($payload['terrainBarrier'])||($payload['terrainBarrier']['version']??0)!==1))return false;
    if(applicationIsRectangularObstacle($payload)){
        $barrier=$payload['terrainBarrier'];$rotation=$barrier['rotation']??null;
        $door=applicationIsObstacleDoor($payload);
        if(!is_int($rotation)||$rotation<0||$rotation>=($door?360:180))return false;
        if($door&&isset($barrier['allowPeek'])&&!is_bool($barrier['allowPeek']))return false;
        if($door&&isset($barrier['pickDifficulty'])&&(!is_int($barrier['pickDifficulty'])||$barrier['pickDifficulty']<0||$barrier['pickDifficulty']>100))return false;
        if($door&&isset($barrier['pickReceipts'])&&(!is_array($barrier['pickReceipts'])||!array_is_list($barrier['pickReceipts'])||count($barrier['pickReceipts'])>32))return false;
        if($door&&isset($barrier['widthCells'])&&(!is_int($barrier['widthCells'])&&!is_float($barrier['widthCells'])||applicationObstacleDoorWidth($payload)!==(float)$barrier['widthCells']))return false;
        if($door&&isset($barrier['referenceGridSize'])&&!applicationValidDoorReferenceGridSize($barrier['referenceGridSize']))return false;
        if($door&&isset($barrier['layout'])&&!in_array($barrier['layout'],XAR_OBSTACLE_DOOR_LAYOUTS,true))return false;
        if($door&&isset($barrier['configuredAt'])&&(!is_int($barrier['configuredAt'])||$barrier['configuredAt']<1))return false;
        if($door?(!is_bool($barrier['open']??null)||isset($barrier['locked'])&&!is_bool($barrier['locked'])||isset($barrier['keyItemId'])&&!equipmentId($barrier['keyItemId'])):!is_bool($barrier['playerSide']??null))return false;
    }
    if(isset($payload['fixedStructure'])&&(!is_array($payload['fixedStructure'])||($payload['fixedStructure']['version']??0)!==1))return false;
    if(isset($payload['nonCombatant'])&&!is_bool($payload['nonCombatant']))return false;
    if(array_key_exists('passiveAbilities',$payload)){try{applicationPassiveAbilities($payload['passiveAbilities']);}catch(RuntimeException){return false;}}
    if (array_key_exists('visionDistance', $payload) && (!is_int($payload['visionDistance']) || $payload['visionDistance'] < 1 || $payload['visionDistance'] > XAR_VISION_MAXIMUM_DISTANCE)) return false;
    if (array_key_exists('darkVision', $payload) && !validApplicationDarkVision($payload['darkVision'])) return false;
    if (!validApplicationDomainIdentifier($payload['id'] ?? null, 80)) {
        return false;
    }
    foreach (['libraryTemplateId' => 120, 'characterId' => 180, 'controllerPlayerId' => 128, 'linkedTokenId' => 180, 'cloneSourceCharacterId' => 180, 'cloneSourceTokenId' => 80, 'targetTokenId' => 80] as $key => $maximum) {
        if (array_key_exists($key, $payload) && !validApplicationDomainIdentifier($payload[$key], $maximum, true)) {
            return false;
        }
    }
    foreach (['name' => 120, 'damageDice' => 80, 'condition' => 96200, 'bonuses' => 1000, 'penalties' => 1000, 'notes' => 4000, 'gmNotes' => 4000] as $key => $maximum) {
        if (array_key_exists($key, $payload) && !validApplicationDomainText($payload[$key], $maximum)) {
            return false;
        }
    }
    if (array_key_exists('conditions', $payload) && !validApplicationConditions($payload['conditions'])) return false;
    if (array_key_exists('conditionImmunities', $payload) && !validApplicationConditions($payload['conditionImmunities'])) return false;
    if(array_key_exists('friendlyFire',$payload)&&!is_bool($payload['friendlyFire']))return false;
    if (array_key_exists('healthOverride', $payload) && !in_array($payload['healthOverride'], [null, 'dead'], true)) return false;
    if (array_key_exists('image', $payload)
        && $payload['image'] !== null
        && !validApplicationDomainText($payload['image'], 4096)) {
        return false;
    }
    if (array_key_exists('color', $payload) && (!is_string($payload['color']) || preg_match('/^#[0-9A-Fa-f]{6}$/D', $payload['color']) !== 1)) {
        return false;
    }
    if (array_key_exists('frameVariant', $payload)
        && (!is_string($payload['frameVariant'])
            || !in_array($payload['frameVariant'], ['player', 'creature', 'elite', 'boss', 'apostle'], true))) {
        return false;
    }
    if(array_key_exists('personalAdvantageStock',$payload)&&(!is_int($payload['personalAdvantageStock'])||$payload['personalAdvantageStock']<0||$payload['personalAdvantageStock']>9007199254740991))return false;
    if(array_key_exists('specialSuccessStock',$payload)&&(!is_int($payload['specialSuccessStock'])||$payload['specialSuccessStock']<0||$payload['specialSuccessStock']>9999))return false;
    foreach (['hp', 'maxHp', 'mana', 'maxMana', 'initiativeBonus'] as $key) {
        if (array_key_exists($key, $payload) && !validApplicationDomainNumber($payload[$key])) {
            return false;
        }
    }
    foreach (['armor', 'magicArmor'] as $key) {
        if (array_key_exists($key, $payload) && !validApplicationDomainNumber($payload[$key], 0, 100)) {
            return false;
        }
    }
    foreach (['armorCategory', 'magicArmorCategory'] as $key) {
        if (array_key_exists($key, $payload) && !in_array($payload[$key], ['none', 'light', 'medium', 'heavy', 'special'], true)) {
            return false;
        }
    }
    if (array_key_exists('damageType', $payload) && applicationDamageType($payload['damageType']) === null) {
        return false;
    }
    if (!validApplicationOptionalDamageElement($payload)) return false;
    if (array_key_exists('temporalPerception', $payload) && !in_array($payload['temporalPerception'], ['normal', 'fast'], true)) {
        return false;
    }
    if (array_key_exists('hitThreshold', $payload)
        && $payload['hitThreshold'] !== null
        && !validApplicationDomainNumber($payload['hitThreshold'], 0, 100)) {
        return false;
    }
    foreach (['x' => [0, 100], 'y' => [0, 100], 'size' => [10, applicationUnitScalesWithMap($payload) ? 1000 : 220], '_updatedAt' => [0, 9007199254740991], '_movedAt' => [0, 9007199254740991]] as $key => [$minimum, $maximum]) {
        if (array_key_exists($key, $payload) && !validApplicationDomainNumber($payload[$key], $minimum, $maximum)) {
            return false;
        }
    }
    if (array_key_exists('initiative', $payload)
        && $payload['initiative'] !== null
        && !validApplicationDomainNumber($payload['initiative'])) {
        return false;
    }
    if (array_key_exists('layerId', $payload) && !in_array($payload['layerId'], ['basement', 'ground', 'upper'], true)) return false;
    foreach (['followCharacter', 'hidden', 'revealDetailsToPlayers', 'allied', 'immovable', 'mountable', 'mountControllable', 'artworkOnly'] as $key) {
        if (array_key_exists($key, $payload) && !is_bool($payload[$key])) {
            return false;
        }
    }
    if (array_key_exists('maxRiders', $payload) && (!is_int($payload['maxRiders']) || $payload['maxRiders'] < 1 || $payload['maxRiders'] > 20)) return false;
    if (array_key_exists('mountedOnTokenId', $payload) && $payload['mountedOnTokenId'] !== null
        && !validApplicationDomainIdentifier($payload['mountedOnTokenId'], 80)) return false;
    if (array_key_exists('mountedAt', $payload) && !validApplicationDomainNumber($payload['mountedAt'], 0, 9007199254740991)) return false;
    if (array_key_exists('resourcePulse', $payload) && $payload['resourcePulse'] !== null) {
        $pulse = $payload['resourcePulse'];
        if (!is_array($pulse)
            || !validApplicationDomainIdentifier($pulse['id'] ?? null, 120)
            || !in_array($pulse['resource'] ?? null, ['hp', 'mana'], true)
            || !validApplicationDomainNumber($pulse['delta'] ?? null, -2000000000, 2000000000)
            || (float) ($pulse['delta'] ?? 0) === 0.0
            || !validApplicationDomainNumber($pulse['at'] ?? null, 1, 9007199254740991)
            || (array_key_exists('impactBleed', $pulse) && !is_bool($pulse['impactBleed']))
            || (($pulse['impactBleed'] ?? false) && ($pulse['resource'] !== 'hp' || $pulse['delta'] >= 0))) {
            return false;
        }
    }
    return (!array_key_exists('stats', $payload) || validApplicationTokenStats($payload['stats']))
        && (!array_key_exists('abilities', $payload) || validApplicationAbilities($payload['abilities']))
        && (!array_key_exists('weaponAttacks', $payload) || validApplicationWeaponAttacks($payload['weaponAttacks']));
}

function validApplicationTokenList(mixed $value, int $maximumCount): bool
{
    if (!validApplicationDomainObjectList($value, $maximumCount)) {
        return false;
    }
    foreach ($value as $token) {
        if (!validApplicationTokenDomain($token)) {
            return false;
        }
    }
    return true;
}

function validApplicationMediaFolders(mixed $value): bool
{
    if (!validApplicationDomainObjectList($value, 200)) {
        return false;
    }
    $ids = [];
    foreach ($value as $folder) {
        $id = (string) ($folder['id'] ?? '');
        if (!validApplicationDomainIdentifier($id, 180)
            || isset($ids[$id])
            || !validApplicationDomainText($folder['name'] ?? null, 120, false)
            || !in_array($folder['channel'] ?? null, ['music', 'ambience'], true)
            || (array_key_exists('createdAt', $folder) && !validApplicationDomainText($folder['createdAt'], 80))) {
            return false;
        }
        $ids[$id] = (string) $folder['channel'];
    }
    return true;
}

function validApplicationAudioTracks(mixed $tracks, mixed $folders): bool
{
    if (!validApplicationDomainObjectList($tracks, 2000) || !validApplicationMediaFolders($folders)) {
        return false;
    }
    $folderChannels = [];
    foreach ($folders as $folder) {
        $folderChannels[(string) $folder['id']] = (string) $folder['channel'];
    }
    foreach ($tracks as $track) {
        $folderId = $track['folderId'] ?? null;
        if ($folderId === null || $folderId === '') {
            continue;
        }
        $channel = $track['channel'] ?? null;
        if (!validApplicationDomainIdentifier($folderId, 180)
            || !in_array($channel, ['music', 'ambience'], true)
            || ($folderChannels[(string) $folderId] ?? null) !== $channel) {
            return false;
        }
    }
    return true;
}

function validApplicationRollDomain(array $payload): bool
{
    if (!validApplicationDomainIdentifier($payload['id'] ?? null, 180)
        || !array_key_exists('total', $payload)
        || !validApplicationDomainNumber($payload['total'])) {
        return false;
    }
    foreach (['label' => 160, 'characterName' => 120, 'formula' => 120, 'breakdown' => 2000, 'rollerName' => 120, 'createdAt' => 80] as $key => $maximum) {
        if (array_key_exists($key, $payload) && !validApplicationDomainText($payload[$key], $maximum)) {
            return false;
        }
    }
    if (array_key_exists('visibility', $payload) && !in_array($payload['visibility'], ['public', 'gm', 'queued'], true)) {
        return false;
    }
    if (array_key_exists('rollerRole', $payload) && !in_array($payload['rollerRole'], ['gm', 'player'], true)) {
        return false;
    }
    if (array_key_exists('sourceTokenId', $payload) && !validApplicationDomainIdentifier($payload['sourceTokenId'], 180)) return false;
    if (array_key_exists('sourceSceneId', $payload) && !validApplicationDomainIdentifier($payload['sourceSceneId'], 80)) return false;
    if (array_key_exists('revealed', $payload) && !is_bool($payload['revealed'])) {
        return false;
    }
    if (array_key_exists('diceAppearance', $payload) && !validApplicationDiceAppearance($payload['diceAppearance'])) return false;
    if (is_array($payload['mapEvent'] ?? null)) {
        $event = $payload['mapEvent'];
        foreach (['sceneId' => 80, 'attackId' => 180, 'anchorTokenId' => 180] as $key => $maximum) {
            if (array_key_exists($key, $event) && !validApplicationDomainIdentifier($event[$key], $maximum)) return false;
        }
        if (array_key_exists('layerId', $event) && !in_array($event['layerId'], ['basement', 'ground', 'upper'], true)) return false;
        if (array_key_exists('diceAppearance', $event) && !validApplicationDiceAppearance($event['diceAppearance'])) return false;
    }
    $rollMode = (string) ($payload['rollMode'] ?? 'normal');
    if (!in_array($rollMode, ['normal', 'advantage', 'disadvantage'], true)) {
        return false;
    }
    if (array_key_exists('selectedIndex', $payload)
        && !validApplicationDomainNumber($payload['selectedIndex'], 0, 1)) {
        return false;
    }
    if (array_key_exists('attempts', $payload)) {
        if (!is_array($payload['attempts']) || count($payload['attempts']) < 1 || count($payload['attempts']) > 2) {
            return false;
        }
        if ($rollMode !== 'normal' && count($payload['attempts']) !== 2) {
            return false;
        }
        foreach ($payload['attempts'] as $attempt) {
            if (!is_array($attempt)
                || !validApplicationDomainNumber($attempt['total'] ?? null)
                || !validApplicationDomainText($attempt['breakdown'] ?? null, 2000)
                || (array_key_exists('rawD100', $attempt)
                    && $attempt['rawD100'] !== null
                    && !validApplicationDomainNumber($attempt['rawD100'], 1, 100))) {
                return false;
            }
        }
    } elseif ($rollMode !== 'normal') {
        return false;
    }
    if (!array_key_exists('outcome', $payload)) {
        return true;
    }
    $outcome = $payload['outcome'];
    if(is_array($outcome)&&($outcome['manual']??false)===true)return ($payload['formula']??'')==='1d100'&&$rollMode==='normal'&&validApplicationDomainNumber($outcome['raw']??null,1,100)&&($payload['total']??null)===($outcome['raw']??null)&&($outcome['result']??null)===($outcome['raw']??null)&&($outcome['modifier']??null)===0&&($outcome['resultModifier']??null)===0&&($outcome['effect']??null)===false&&in_array($outcome['code']??'',['pending',...array_keys(applicationMessageOutcomes())],true)&&($outcome['success']??null)===in_array($outcome['code'],['success','critical-success'],true);
    if (is_array($outcome) && ($outcome['automatic'] ?? false) === true && ($outcome['success'] ?? null) === false) {
        return ($payload['formula'] ?? '') === 'Sans jet' && $payload['total'] === 0 && $rollMode === 'normal'
            && !isset($payload['attempts']) && !isset($payload['mapEvent']) && ($outcome['raw'] ?? null) === null
            && ($outcome['code'] ?? '') === 'failure' && ($outcome['label'] ?? '') === 'ÉCHEC AUTOMATIQUE'
            && ($outcome['effect'] ?? null) === false && ($outcome['breaksOpposition'] ?? false) === true
            && empty($outcome['requiresGmValidation']) && empty($outcome['joker']) && !isset($outcome['result']);
    }
    if(is_array($outcome)&&($outcome['joker']??false)===true)return ($outcome['raw']??null)===null&&($outcome['result']??null)===1
        &&($outcome['code']??'')==='success'&&($outcome['success']??false)===true&&($outcome['effect']??false)===true
        &&empty($outcome['automatic'])&&empty($outcome['breaksOpposition'])&&empty($outcome['requiresGmValidation'])
        &&($payload['formula']??'')==='1'&&($payload['total']??null)===1&&$rollMode==='normal';
    return is_array($outcome)
        && validApplicationDomainNumber($outcome['raw'] ?? null, 1, 100)
        && (!array_key_exists('baseThreshold', $outcome) || $outcome['baseThreshold'] === null || validApplicationDomainNumber($outcome['baseThreshold'], 0, 100))
        && validApplicationDomainNumber($outcome['modifier'] ?? null, -100, 100)
        && (!array_key_exists('resultModifier', $outcome) || validApplicationDomainNumber($outcome['resultModifier'], -100, 100))
        && (!array_key_exists('resultModifierApplied', $outcome) || is_bool($outcome['resultModifierApplied']))
        && (!array_key_exists('result', $outcome) || validApplicationDomainNumber($outcome['result'], -99, 200))
        && (!array_key_exists('threshold', $outcome) || $outcome['threshold'] === null || validApplicationDomainNumber($outcome['threshold'], 0, 100))
        && in_array(($outcome['code'] ?? ''), ['critical-success', 'special-success', 'critical-failure', 'success', 'failure'], true)
        && validApplicationDomainText($outcome['label'] ?? null, 40, false)
        && is_bool($outcome['success'] ?? null)
        && is_bool($outcome['effect'] ?? null);
}

function validApplicationRollList(mixed $value, int $maximumCount): bool
{
    if (!validApplicationDomainObjectList($value, $maximumCount)) {
        return false;
    }
    foreach ($value as $roll) {
        if (!validApplicationRollDomain($roll)) {
            return false;
        }
    }
    return true;
}

function applicationDomainNodeShapeIsValid(mixed $value, int $depth, int &$nodes, ?int $maximumNodes): bool
{
    if ($depth > 24 || ($maximumNodes !== null && ++$nodes > $maximumNodes)) {
        return false;
    }
    if (is_string($value)) {
        return strlen($value) <= 250000 && preg_match('/[\x00]/', $value) !== 1;
    }
    if (!is_array($value)) {
        return is_null($value) || is_bool($value) || is_int($value) || is_float($value);
    }
    if (count($value) > 10000) {
        return false;
    }
    foreach ($value as $child) {
        if (!applicationDomainNodeShapeIsValid($child, $depth + 1, $nodes, $maximumNodes)) {
            return false;
        }
    }
    return true;
}

function validApplicationDomainShape(mixed $value, ?int $maximumNodes = XAR_DOMAIN_MAXIMUM_NODES): bool
{
    $nodes = 0;
    return applicationDomainNodeShapeIsValid($value, 0, $nodes, $maximumNodes);
}

function validApplicationConditions(mixed $value): bool
{
    if (!is_array($value) || !array_is_list($value) || count($value) > 100) return false;
    foreach ($value as $condition) {
        if (!is_string($condition) || preg_match('/^[^\x00]{0,240}$/uD', $condition) !== 1) return false;
    }
    return true;
}

function validApplicationDiceAppearance(mixed $value): bool
{
    if (!is_array($value) || count($value) !== 2) return false;
    foreach (['color', 'foreground'] as $key) {
        if (!is_string($value[$key] ?? null) || preg_match('/^#[0-9a-f]{6}$/iD', $value[$key]) !== 1) return false;
    }
    return true;
}

function validApplicationCharacterDomain(array $payload): bool
{
    if (array_key_exists('prayerCharges', $payload) && !validApplicationPrayerCharges($payload['prayerCharges'])) return false;
    if (array_key_exists('elementalResistances', $payload) && !validApplicationElementalResistances($payload['elementalResistances'])) return false;
    if(array_key_exists('sizeCategory',$payload)&&!applicationUnitSizeCategoryValid($payload['sizeCategory']))return false;
    if(array_key_exists('honorificTitles',$payload)&&!validApplicationHonorificTitles($payload['honorificTitles']))return false;
    if(array_key_exists('fortune',$payload)&&(!applicationHonorificInteger($payload['fortune'])||$payload['fortune']<0||$payload['fortune']>5))return false;
    if(isset($payload['sheetKind'])&&!in_array($payload['sheetKind'],['notes','character'],true))return false;
    if(array_key_exists('personalAdvantageStock',$payload)&&(!is_int($payload['personalAdvantageStock'])||$payload['personalAdvantageStock']<0||$payload['personalAdvantageStock']>9007199254740991))return false;
    if(array_key_exists('specialSuccessStock',$payload)&&(!is_int($payload['specialSuccessStock'])||$payload['specialSuccessStock']<0||$payload['specialSuccessStock']>9999))return false;
    if (array_key_exists('lore', $payload) && !validApplicationDomainText($payload['lore'], 200000)) return false;
    if(array_key_exists('passiveAbilities',$payload)){try{applicationPassiveAbilities($payload['passiveAbilities']);}catch(RuntimeException){return false;}}
    if (array_key_exists('morale', $payload) && !validApplicationDomainText($payload['morale'], 1000)) return false;
    if (array_key_exists('moraleExtremes', $payload)) {
        $extremes = $payload['moraleExtremes'];
        if (!is_array($extremes) || array_keys($extremes) !== ['low', 'high']
            || !validApplicationDomainText($extremes['low'], 120, false)
            || !validApplicationDomainText($extremes['high'], 120, false)) return false;
    }
    if (array_key_exists('visionDistance', $payload) && (!is_int($payload['visionDistance']) || $payload['visionDistance'] < 1 || $payload['visionDistance'] > XAR_VISION_MAXIMUM_DISTANCE)) return false;
    if (array_key_exists('darkVision', $payload) && !validApplicationDarkVision($payload['darkVision'])) return false;
    if (isset($payload['characterSchema']) && (string) $payload['characterSchema'] !== 'xar-tsaroth.character-sheet') {
        return false;
    }
    if (isset($payload['characterSchemaVersion'])
        && (!is_int($payload['characterSchemaVersion']) || $payload['characterSchemaVersion'] < 0 || $payload['characterSchemaVersion'] > 10)) {
        return false;
    }
    if (isset($payload['conditions']) && !validApplicationConditions($payload['conditions'])) {
        return false;
    }
    if (array_key_exists('conditionImmunities', $payload) && !validApplicationConditions($payload['conditionImmunities'])) return false;
    if(array_key_exists('friendlyFire',$payload)&&!is_bool($payload['friendlyFire']))return false;
    if (array_key_exists('healthOverride', $payload) && !in_array($payload['healthOverride'], [null, 'dead'], true)) return false;
    if (array_key_exists('hitThreshold', $payload)
        && $payload['hitThreshold'] !== null
        && !validApplicationDomainNumber($payload['hitThreshold'], 0, 100)) {
        return false;
    }
    foreach (['shortcuts' => 200, 'linkedTokens' => 200, 'abilities' => 200] as $key => $maximum) {
        if (isset($payload[$key]) && !validApplicationDomainObjectList($payload[$key], $maximum)) {
            return false;
        }
    }
    foreach (is_array($payload['linkedTokens'] ?? null) ? $payload['linkedTokens'] : [] as $linkedToken) {
        if (is_array($linkedToken) && array_key_exists('elementalResistances', $linkedToken) && !validApplicationElementalResistances($linkedToken['elementalResistances'])) return false;
        if(is_array($linkedToken)&&array_key_exists('sizeCategory',$linkedToken)&&!applicationUnitSizeCategoryValid($linkedToken['sizeCategory']))return false;
        if (is_array($linkedToken) && array_key_exists('darkVision', $linkedToken)
            && !validApplicationDarkVision($linkedToken['darkVision'])) return false;
    }
    if (isset($payload['abilities']) && !validApplicationAbilities($payload['abilities'])) {
        return false;
    }
    if (isset($payload['weaponAttacks']) && !validApplicationWeaponAttacks($payload['weaponAttacks'])) {
        return false;
    }
    foreach (['armor', 'magicArmor'] as $key) {
        if (array_key_exists($key, $payload) && !validApplicationDomainNumber($payload[$key], 0, 100)) {
            return false;
        }
    }
    foreach (['armorCategory', 'magicArmorCategory'] as $key) {
        if (array_key_exists($key, $payload) && !in_array($payload[$key], ['none', 'light', 'medium', 'heavy', 'special'], true)) {
            return false;
        }
    }
    if (array_key_exists('temporalPerception', $payload) && !in_array($payload['temporalPerception'], ['normal', 'fast'], true)) {
        return false;
    }
    foreach (['resources', 'stats', 'temporaryStats', 'fatigue', 'secret'] as $key) {
        if (isset($payload[$key]) && (!is_array($payload[$key]) || count($payload[$key]) > 64)) {
            return false;
        }
    }
    return true;
}

function normalizeApplicationFatigue(mixed $value): array
{
    $fatigue = is_array($value) ? $value : [];
    $raw = $fatigue['current'] ?? 0;
    $current = is_numeric($raw) && is_finite((float) $raw) ? (float) $raw : 0.0;
    return [...$fatigue, 'current' => max(0, min(150, $current)), 'max' => 150];
}

function applicationDomainFatiguePayload(string $key, array $payload): array
{
    if (str_starts_with($key, 'character:')) {
        $payload=applicationActiveAbilityDefaults($payload);
        $payload['fatigue'] = normalizeApplicationFatigue($payload['fatigue'] ?? null);
        $payload['stats'] = applicationCharacterStats($payload['stats']??[]);
    } elseif (str_starts_with($key, 'token:') && array_key_exists('fatigue', $payload)) {
        $payload['fatigue'] = normalizeApplicationFatigue($payload['fatigue']);
    }
    if ($key === 'items') return applicationElementalPotionStoreLabels(applicationResolveElementalPotionAlias($payload));
    if ((str_starts_with($key, 'character:') || str_starts_with($key, 'token:')) && is_array($payload['abilities'] ?? null)) {
        $payload['abilities'] = array_map(static fn($ability) => is_array($ability)
            ? applicationElementalPotionAbilityReference($ability) : $ability, $payload['abilities']);
    }
    if(str_starts_with($key,'token:')&&array_key_exists('stats',$payload))$payload['stats']=applicationUnitStatRows($payload['stats']);
    return $payload;
}

function domainPayloadContainsInlineImage(mixed $value, int $depth = 0): bool
{
    if ($depth > 64) {
        return true;
    }
    if (is_string($value)) {
        return str_starts_with(strtolower($value), 'data:image/');
    }
    if (!is_array($value)) {
        return false;
    }
    foreach ($value as $key => $child) {
        if (is_string($key) && strcasecmp($key, 'imageDataUrl') === 0) {
            return true;
        }
        if (domainPayloadContainsInlineImage($child, $depth + 1)) {
            return true;
        }
    }
    return false;
}

function removeLegacyInlineImages(mixed $value, int $depth = 0): mixed
{
    if ($depth > 64) {
        return null;
    }
    if (is_string($value) && str_starts_with(strtolower($value), 'data:image/')) {
        return null;
    }
    if (!is_array($value)) {
        return $value;
    }
    $clean = [];
    foreach ($value as $key => $child) {
        if (is_string($key) && strcasecmp($key, 'imageDataUrl') === 0) {
            continue;
        }
        $clean[$key] = removeLegacyInlineImages($child, $depth + 1);
    }
    return $clean;
}

function domainReferencedMediaIds(mixed $value, int $depth = 0): array
{
    if ($depth > 64) {
        return [];
    }
    if (is_string($value) && preg_match('#^/media/([A-Za-z0-9_-]{24})$#D', $value, $match) === 1) {
        return [$match[1]];
    }
    if (!is_array($value)) {
        return [];
    }
    $ids = [];
    foreach ($value as $child) {
        foreach (domainReferencedMediaIds($child, $depth + 1) as $id) {
            $ids[] = $id;
        }
    }
    return array_values(array_unique($ids));
}

function reactivateDomainMedia(PDO $connection, array $payload): void
{
    $statement = null; $select = null;
    $ids = domainReferencedMediaIds($payload);
    sort($ids, SORT_STRING);
    foreach ($ids as $id) {
        // A domain write can have waited behind permanent retention cleanup.
        // Never commit its stale URL once the media row has disappeared.
        $select ??= $connection->prepare('SELECT id FROM media_objects WHERE id = :id FOR UPDATE');
        $select->execute([':id' => $id]);
        if ($select->fetchColumn() === false) sendError(409, 'Un média du document n’est plus disponible.', 'media_missing');
        $statement ??= $connection->prepare(
            "UPDATE media_objects SET pending_delete_at = NULL WHERE id = :id AND pending_delete_at IS NOT NULL AND LOCATE('.quest.', stored_name) = 0"
        );
        $statement->execute([':id' => $id]);
    }
}

function applicationAbilitySoundReferences(string $key, array $payload): array
{
    $rows = [];
    if (str_starts_with($key, 'character:') || str_starts_with($key, 'token:')) {
        $rows = is_array($payload['abilities'] ?? null) ? $payload['abilities'] : [];
    } elseif ($key === 'activity') {
        $rows = [...(is_array($payload['abilityExecutions'] ?? null) ? $payload['abilityExecutions'] : []),
            ...(is_array($payload['abilityCueEvents'] ?? null) ? $payload['abilityCueEvents'] : [])];
    }
    $references = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $cue = $row['completionCue'] ?? null;
        if (!is_array($cue) || !validApplicationAbilityCompletionCue($cue)) continue;
        $sound = $cue['sound'] ?? null;
        if (!is_array($sound) || preg_match('#^/media/([A-Za-z0-9_-]{24})$#D', (string) ($sound['url'] ?? ''), $match) !== 1) continue;
        $references[] = [
            'id' => $match[1],
            'contentType' => (string) $sound['contentType'],
            'byteSize' => (int) $sound['byteSize'],
            'durationMs' => (int) $sound['durationMs'],
        ];
    }
    return $references;
}

function assertApplicationAbilitySoundAssets(PDO $connection, array $pending, ?callable $reject = null): void
{
    $reject ??= 'sendError';
    $references = [];
    foreach ($pending as $change) {
        if (($change['operation'] ?? '') !== 'upsert' || !is_array($change['payload'] ?? null)) continue;
        foreach (applicationAbilitySoundReferences((string) ($change['key'] ?? ''), $change['payload']) as $reference) {
            $references[] = $reference;
        }
    }
    if ($references === []) return;
    $ids = array_values(array_unique(array_column($references, 'id')));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $statement = $connection->prepare(
        'SELECT mo.id, mo.content_type, mo.byte_size, mo.pending_delete_at, sound.duration_ms '
        . 'FROM media_objects mo JOIN ability_sound_assets sound ON sound.media_id = mo.id '
        . 'WHERE mo.id IN (' . $placeholders . ')'
    );
    $statement->execute($ids);
    $assets = [];
    foreach ($statement->fetchAll() as $asset) $assets[(string) $asset['id']] = $asset;
    foreach ($references as $reference) {
        $asset = $assets[$reference['id']] ?? null;
        if (!is_array($asset) || $asset['pending_delete_at'] !== null) {
            $reject(409, 'Le son de fin n’existe plus ou n’a pas été validé par la Régie.', 'ability_sound_missing');
        }
        if ((string) $asset['content_type'] !== $reference['contentType']
            || (int) $asset['byte_size'] !== $reference['byteSize']
            || (int) $asset['duration_ms'] !== $reference['durationMs']) {
            $reject(409, 'Les caractéristiques du son de fin ne correspondent pas au fichier validé.', 'ability_sound_metadata_mismatch');
        }
    }
}

function validApplicationAudioPlayback(mixed $playback): bool
{
    if (!is_array($playback) || ($playback !== [] && array_is_list($playback))) return false;
    foreach (['music', 'ambience'] as $channel) {
        if (!array_key_exists($channel, $playback)) continue;
        if (!is_array($playback[$channel]) || ($playback[$channel] !== [] && array_is_list($playback[$channel]))) return false;
        if (array_key_exists('loop', $playback[$channel]) && !is_bool($playback[$channel]['loop'])) return false;
        if (array_key_exists('queueFolderId', $playback[$channel])
            && !validApplicationDomainIdentifier($playback[$channel]['queueFolderId'], 180, true)) return false;
    }
    return true;
}

function preserveApplicationAudioLoops(array $payload, array $previous = []): array
{
    $playback = is_array($payload['playback'] ?? null) ? $payload['playback'] : [];
    foreach (['music' => false, 'ambience' => true] as $channel => $fallback) {
        $state = is_array($playback[$channel] ?? null) ? $playback[$channel] : [];
        if (!array_key_exists('loop', $state)) $state['loop'] = is_bool($previous['playback'][$channel]['loop'] ?? null) ? $previous['playback'][$channel]['loop'] : $fallback;
        if (!array_key_exists('queueFolderId', $state) && array_key_exists('queueFolderId', $previous['playback'][$channel] ?? [])) {
            $state['queueFolderId'] = $previous['playback'][$channel]['queueFolderId'];
        }
        $playback[$channel] = $state;
    }
    $payload['playback'] = $playback;
    return $payload;
}

function validApplicationPendingAbilityCasts(mixed $entries): bool
{
    if (!validApplicationDomainObjectList($entries, XAR_PENDING_ABILITY_CAST_MAXIMUM)) return false;
    $seen = [];
    foreach ($entries as $entry) {
        $id = $entry['id'] ?? null;
        if (!validApplicationDomainIdentifier($id, 80) || isset($seen[$id])
            || ($entry['status'] ?? '') !== 'pending'
            || !in_array($entry['route'] ?? '', ['ability.use', 'token.roll', 'ability.complex'], true)
            || !is_array($entry['cast'] ?? null) || !is_array($entry['_private'] ?? null)) return false;
        $private = $entry['_private'];
        foreach (['identity', 'body', 'ability', 'plan'] as $field) if (!is_array($private[$field] ?? null)) return false;
        if (!is_bool($private['isGm'] ?? null)) return false;
        $seen[$id] = true;
    }
    return true;
}

function applicationAttackIsFinalized(mixed $attack): bool
{
    return is_array($attack)
        && in_array($attack['status'] ?? '', ['applied', 'blocked', 'missed', 'defended', 'rejected', 'cancelled'], true);
}

function applicationWithoutFinalizedPendingAttacks(array $activity): array
{
    if (!is_array($activity['pendingAttacks'] ?? null) || $activity['pendingAttacks'] === []) return $activity;
    $finalized = [];
    foreach (is_array($activity['attackReceipts'] ?? null) ? $activity['attackReceipts'] : [] as $receipt) {
        $attack = $receipt['attack'] ?? null;
        if (applicationAttackIsFinalized($attack) && is_string($attack['id'] ?? null)) {
            $finalized[$attack['id']] = true;
        }
    }
    $activity['pendingAttacks'] = array_values(array_filter($activity['pendingAttacks'], static function (mixed $attack) use ($finalized): bool {
        if (applicationAttackIsFinalized($attack)) return false;
        return !is_string($attack['id'] ?? null) || !isset($finalized[$attack['id']]);
    }));
    return $activity;
}

function preserveApplicationPendingAbilityValidation(array $payload, array $previous): array
{
    // A normal client snapshot has no authority to create, resolve or discard
    // a validation, even when it happens to contain the new fields.
    if (array_key_exists('pendingAbilityCasts', $previous)) $payload['pendingAbilityCasts'] = $previous['pendingAbilityCasts'];
    else unset($payload['pendingAbilityCasts']);
    $payload['statChecks'] = is_array($previous['statChecks'] ?? null) ? $previous['statChecks'] : [];
    // Seules les commandes autoritaires émettent ces sons. Une sauvegarde MJ
    // ancienne ne doit ni effacer ni fabriquer un événement de diffusion.
    $payload['abilityCueEvents'] = is_array($previous['abilityCueEvents'] ?? null)
        ? array_values(array_filter($previous['abilityCueEvents'],
            static fn (mixed $event): bool => is_array($event) && (int) ($event['expiresAt'] ?? 0) > (int) floor(microtime(true) * 1000))) : [];
    $payload['restEvents'] = is_array($previous['restEvents'] ?? null)
        ? array_values(array_filter($previous['restEvents'],
            static fn (mixed $event): bool => is_array($event) && (int) ($event['expiresAt'] ?? 0) > (int) floor(microtime(true) * 1000))) : [];
    $previous = applicationWithoutFinalizedPendingAttacks($previous);
    $attacks = [];
    foreach ($previous['attackReceipts'] ?? [] as $receipt) {
        if (is_array($receipt['attack'] ?? null)) $attacks[$receipt['attack']['id'] ?? ''] = $receipt['attack'];
    }
    foreach ($previous['pendingAttacks'] ?? [] as $attack) if (is_array($attack)) $attacks[$attack['id'] ?? ''] = $attack;
    $protected = static fn($attack):bool=>is_array($attack)&&(!empty($attack['targetRangeCells'])||!empty($attack['areaGate'])||!empty($attack['areaGateParentId'])||!empty($attack['deferredAbilityCast'])||!empty($attack['deviceOrigin'])||!empty($attack['projectileGate'])||!empty($attack['conditionRider'])||!empty($attack['infusion'])||!empty($attack['manaDamageRatio'])||!empty($attack['sharedDamageBatchId'])||!empty($attack['deviceDamagePresentation'])||!empty($attack['echoDefinitions'])||!empty($attack['echoParentId']));
    $preserve = static function (mixed $attack) use ($attacks,$protected): mixed {
        if (!is_array($attack)) return $attack;
        if (isset($attack['id']) && !is_string($attack['id'])) sendError(400, 'Identifiant d’attaque invalide.', 'invalid_activity_domain');
        $old = $attacks[$attack['id'] ?? ''] ?? [];
        if ($protected($old) || applicationAttackIsFinalized($old)) return $old;
        if (array_key_exists('deferredAbilityCast', $old)) $attack['deferredAbilityCast'] = $old['deferredAbilityCast'];
        else unset($attack['deferredAbilityCast']);
        foreach(['areaGate','areaGateParentId','targetRangeCells','strikeTargetPosition','strikeSourcePosition','weaponAttackParentId','deviceOrigin','projectileGate','conditionRider','riderApplied','infusion','manaDamageRatio','appliedManaDamage','sharedDamageBatchId','sharedDamageAnchorId','deviceDamagePresentation','echoDefinitions','echoAttackContext','echoAttacks','echoProcessed','echoParentId','oppositionMode'] as $field)unset($attack[$field]);
        if (!empty($old['echoAttackContext'])) $attack['echoAttackContext'] = $old['echoAttackContext'];
        return $attack;
    };
    if (is_array($payload['pendingAttacks'] ?? null)) $payload['pendingAttacks'] = array_map($preserve, $payload['pendingAttacks']);
    foreach ($payload['attackReceipts'] ?? [] as $index => $receipt) {
        if (is_array($receipt) && array_key_exists('attack', $receipt)) $payload['attackReceipts'][$index]['attack'] = $preserve($receipt['attack']);
    }
    $receipts = [];
    foreach ($payload['attackReceipts'] ?? [] as $receipt) {
        if (is_array($receipt)) {
            if (isset($receipt['requestId']) && !is_string($receipt['requestId'])) sendError(400, 'Identifiant de reçu invalide.', 'invalid_activity_domain');
            unset($receipt['sharedDamageBatches']);
            $receipts[$receipt['requestId'] ?? ''] = $receipt;
        }
    }
    foreach ($previous['attackReceipts'] ?? [] as $receipt) {
        if ($protected($receipt['attack'] ?? null) || !empty($receipt['sharedDamageBatches']) || applicationAttackIsFinalized($receipt['attack'] ?? null)) {
            $receipts[$receipt['requestId'] ?? ''] = $receipt;
        }
    }
    if (array_key_exists('attackReceipts', $payload) || $receipts !== []) $payload['attackReceipts'] = array_values($receipts);
    // Erasing an entire pending attack must not bypass the protection above.
    $presentIds = array_fill_keys(array_column(is_array($payload['pendingAttacks'] ?? null) ? $payload['pendingAttacks'] : [], 'id'), true);
    foreach ($previous['pendingAttacks'] ?? [] as $attack) {
        if ($protected($attack) && !isset($presentIds[$attack['id'] ?? ''])) {
            if (!is_array($payload['pendingAttacks'] ?? null)) $payload['pendingAttacks'] = [];
            $payload['pendingAttacks'][] = $attack;
        }
    }
    return applicationWithoutFinalizedPendingAttacks($payload);
}

function validApplicationAbilityCueEvents(mixed $events): bool
{
    if (!validApplicationDomainObjectList($events, 40)) return false;
    $seen = [];
    $readings = 0;
    foreach ($events as $event) {
        $id = $event['id'] ?? null;
        $reading = applicationPrayerTheme($event['completionCue']['visual']['theme'] ?? null);
        if (($event['prayerReading'] ?? false) !== $reading
            || ($reading && (++$readings > 39 || ($event['expiresAt'] ?? null) !== XAR_PRAYER_READING_EXPIRY))) return false;
        if (!validApplicationDomainIdentifier($id, 80) || isset($seen[$id])
            || !validApplicationDomainIdentifier($event['sceneId'] ?? null, 80)
            || !in_array($event['layerId'] ?? null, ['basement', 'ground', 'upper'], true)
            || (($event['sourceTokenId'] ?? null) !== '' && !validApplicationDomainIdentifier($event['sourceTokenId'] ?? null, 180))
            || !in_array($event['visibility'] ?? null, ['public', 'gm'], true)
            || !is_int($event['createdAt'] ?? null) || !is_int($event['expiresAt'] ?? null)
            || $event['expiresAt'] <= $event['createdAt'] || (!$reading && $event['expiresAt'] - $event['createdAt'] > 30000)
            || !validApplicationAbilityCompletionCue($event['completionCue'] ?? null)
            || !is_array($event['completionCue']['sound'] ?? null)&&($event['completionCue']['visual']['kind']??'')!=='message'&&applicationAbilityIcon($event['completionCue']['icon']??null)===null&&applicationSpellVisual($event['completionCue']['spell']??null)===null) return false;
        $seen[$id] = true;
    }
    return true;
}

function compactOptionalApplicationUndoHistory(array $payload): ?array
{
    $history = $payload['combatActions'] ?? [];
    if ($history === [] || !validApplicationDomainObjectList($history, 120) || !function_exists('combatUndoCompactHistory')) {
        return null;
    }
    $compact = combatUndoCompactHistory($history);
    if ($compact === $history) return null;
    return [...$payload, 'combatActions' => $compact];
}

function validatedDomainPayload(string $key, mixed $payload, ?callable $reject = null): array
{
    $reject ??= 'sendError';
    if (!validApplicationDomainKey($key) || !is_array($payload)) {
        $reject(400, 'Document de domaine invalide.', 'invalid_domain');
    }
    if (stateContainsForbiddenSecret($payload)) {
        $reject(400, 'Le domaine contient une donnée secrète interdite.', 'secret_in_domain');
    }
    if (domainPayloadContainsInlineImage($payload)) {
        $reject(400, 'Les images intégrées ne sont plus acceptées. Téléversez le média séparément.', 'inline_media_forbidden');
    }
    // Activity combines rule-checked collections across all scenes. Check
    // each entry's structure and its collection's contract independently.
    $shapeIsValid = $key === 'activity' ? validApplicationDomainShape($payload, null) : validApplicationDomainShape($payload);
    if (!$shapeIsValid && $key === 'activity') {
        $compact = compactOptionalApplicationUndoHistory($payload);
        if ($compact !== null && validApplicationDomainShape($compact, null)) {
            $payload = $compact;
            $shapeIsValid = true;
        }
    }
    if (!$shapeIsValid) {
        $reject(400, 'Le domaine contient une structure hors limites.', 'invalid_domain_shape');
    }
    $payload = applicationDomainFatiguePayload($key, sanitizeStateImageReferences($payload));
    if ($key === 'items') {
        try { $payload = normalizeItemStore($payload); }
        catch (RuntimeException $error) { $reject(400, $error->getMessage(), 'invalid_items_domain'); }
    }
    if($key==='devices'){
        try{$payload=dsStore($payload);}catch(RuntimeException $error){$reject(400,$error->getMessage(),'invalid_devices_domain');}
    }
    if ($key === 'table') {
        $activeSceneId = $payload['activeSceneId'] ?? null;
        if ($activeSceneId !== null
            && (!is_string($activeSceneId) || preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $activeSceneId) !== 1)) {
            $reject(400, 'Document de table incohérent.', 'invalid_table_domain');
        }
    }
    if ($key === 'scene-index'
        && !validApplicationDomainIdentifierList($payload['order'] ?? null, 256)) {
        $reject(400, 'Index de scènes incohérent.', 'invalid_scene_index_domain');
    }
    if ($key === 'roster'
        && (!validApplicationDomainObjectList($payload['players'] ?? null, 1000)
            || !validApplicationDomainIdentifierList($payload['characterOrder'] ?? null, 1000, 180)
            || !validApplicationDomainMap($payload['playerPreferences'] ?? [], 1000)
            || !validApplicationDomainObjectList($payload['playerTombstones'] ?? [], 2000)
            || !validApplicationDomainObjectList($payload['characterTombstones'] ?? [], 2000))) {
        $reject(400, 'Registre des participants incohérent.', 'invalid_roster_domain');
    }
    if ($key === 'luck' && !validApplicationLuckDomain($payload)) {
        $reject(400, 'Calculateur de chance incohérent.', 'invalid_luck_domain');
    }
    if ($key === 'activity'
        && (!validApplicationDomainObjectList($payload['actionTimers'] ?? null, 300)
            || !validApplicationDomainObjectList($payload['actionTimerTombstones'] ?? null, 1000)
            || !validApplicationDomainObjectList($payload['mapPings'] ?? null, 20)
            || !validApplicationDomainObjectList($payload['pingReceipts'] ?? [], 256)
            || !validApplicationDomainObjectList($payload['pendingAttacks'] ?? [], XAR_PENDING_ATTACK_MAXIMUM)
            || !validApplicationPendingAbilityCasts($payload['pendingAbilityCasts'] ?? [])
            || !validApplicationStatChecks($payload['statChecks'] ?? [])
            || !validApplicationDomainObjectList($payload['attackReceipts'] ?? [], XAR_ATTACK_RECEIPT_MAXIMUM)
            || !validApplicationDomainObjectList($payload['resourceReceipts'] ?? [], XAR_RESOURCE_RECEIPT_MAXIMUM)
            || count($payload['resourceReceipts'] ?? []) + count($payload['pendingAbilityCasts'] ?? []) > XAR_RESOURCE_RECEIPT_MAXIMUM
            || !validApplicationComplexAbilityExecutions($payload['abilityExecutions'] ?? [])
            || !validApplicationAbilityMovementLeases($payload['abilityMovementLeases'] ?? [])
            || !validApplicationDomainObjectList($payload['pendingDotResolutions'] ?? [], XAR_PENDING_DOT_RESOLUTION_MAXIMUM)
            || !validApplicationDomainObjectList($payload['rollRevelations'] ?? [], 500)
            || !validApplicationDomainObjectList($payload['damageOverTime'] ?? [])
            || !validApplicationDomainObjectList($payload['attackEnhancements'] ?? [], 100)
            || !validApplicationDomainObjectList($payload['nextAttackGuards'] ?? [], 60)
            || !validApplicationAbilityCueEvents($payload['abilityCueEvents'] ?? [])
            || !validApplicationDomainObjectList($payload['restEvents'] ?? [], 10)
            || !validApplicationDomainObjectList($payload['playerActions'] ?? [], XAR_PLAYER_ACTION_MAXIMUM)
            || !validApplicationDomainObjectList($payload['combatActions'] ?? [], 120)
            || !validApplicationDomainObjectList($payload['shortcuts'] ?? null, 500)
            || !validApplicationRollList($payload['rolls'] ?? null, 100))) {
        $reject(400, 'Journal d’activité incohérent.', 'invalid_activity_domain');
    }
    if ($key === 'library'
        && (!validApplicationTokenList($payload['tokenLibrary'] ?? null, 200)
            || !validApplicationCollectionGroups($payload['characterGroups'] ?? [])
            || !validApplicationDomainIdentifierList($payload['characterDirectoryOrder']??[],500,180)
            || !validApplicationCollectionGroups($payload['sceneGroups'] ?? [])
            || !validApplicationCollectionGroups($payload['tokenLibraryGroups'] ?? [])
            || !validApplicationMapEffectPresets($payload['mapEffectPresets'] ?? []))) {
        $reject(400, 'Bestiaire incohérent.', 'invalid_library_domain');
    }
    if ($key === 'audio'
        && (!validApplicationAudioTracks($payload['tracks'] ?? null, $payload['folders'] ?? [])
            || !validApplicationAudioPlayback(array_key_exists('playback', $payload) ? $payload['playback'] : []))) {
        $reject(400, 'Playlist incohérente.', 'invalid_audio_domain');
    }
    if (str_starts_with($key, 'scene:')) {
        $expected = substr($key, strlen('scene:'));
        if ((string) ($payload['metadata']['id'] ?? '') !== $expected) {
            $reject(400, 'Document de scène incohérent.', 'invalid_scene_domain');
        }
    }
    if (str_starts_with($key, 'character:')) {
        $expected = substr($key, strlen('character:'));
        if ((string) ($payload['id'] ?? '') !== $expected || !validApplicationCharacterDomain($payload)) {
            $reject(400, 'Document de personnage incohérent.', 'invalid_character_domain');
        }
        $payload['visionDistance'] = normalizeApplicationVisionDistance($payload['visionDistance'] ?? null);
        $payload['darkVision'] = normalizeApplicationDarkVision($payload['darkVision'] ?? null);
    }
    if (str_starts_with($key, 'token:')) {
        $segments = explode(':', $key, 3);
        if (count($segments) !== 3
            || (string) ($payload['id'] ?? '') !== $segments[2]
            || !validApplicationTokenDomain($payload)) {
            $reject(400, 'Document de token incohérent.', 'invalid_token_domain');
        }
    }
    if (str_starts_with($key, 'token-index:')) {
        $order = $payload['order'] ?? null;
        if (!validApplicationDomainIdentifierList($order, 2000)) {
            $reject(400, 'Index de tokens incohérent.', 'invalid_token_index_domain');
        }
    }
    if(str_starts_with($key,'map:'))$payload=applicationNormalizeMapTimeWeatherFields($payload);
    if (str_starts_with($key, 'map:')) $payload = applicationNormalizeMapAnimationFields($payload);
    if (str_starts_with($key, 'presentation:') && is_array($payload['map'] ?? null)) {
        $payload['map'] = applicationNormalizeMapAnimationFields($payload['map']);
    }
    if (str_starts_with($key, 'map:') && !validApplicationMapFogState($payload)) {
        $reject(400, 'Brouillard de carte incohérent.', 'invalid_map_fog');
    }
    if (str_starts_with($key, 'initiative:')
        && (!validApplicationDomainIdentifierList($payload['order'] ?? [], 2000)
            || !validApplicationInitiativeRoundOrders($payload)
            || (array_key_exists('movementOverrides', $payload)
                && !validApplicationMovementOverrides($payload['movementOverrides'])))) {
        $reject(400, 'Initiative incohérente.', 'invalid_initiative_domain');
    }
    if (str_starts_with($key, 'presentation:')
        && (!is_array($payload['map'] ?? null)
            || !validApplicationMapFogState($payload['map'])
            || !validApplicationTokenList($payload['map']['tokens'] ?? [], 2000)
            || !is_array($payload['initiative'] ?? null)
            || !validApplicationDomainIdentifierList($payload['initiative']['order'] ?? [], 2000)
            || !validApplicationInitiativeRoundOrders($payload['initiative'])
            || (array_key_exists('movementOverrides', $payload['initiative'])
                && !validApplicationMovementOverrides($payload['initiative']['movementOverrides'])))) {
        $reject(400, 'Instantané de présentation incohérent.', 'invalid_presentation_domain');
    }
    $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if ($key === 'activity' && strlen($encoded) > XAR_DOMAIN_MAXIMUM_BYTES) {
        $compact = compactOptionalApplicationUndoHistory($payload);
        if ($compact !== null) {
            $payload = $compact;
            $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
    }
    if (strlen($encoded) > XAR_DOMAIN_MAXIMUM_BYTES) {
        $reject(413, 'Ce domaine dépasse 8 Mo.', 'domain_too_large');
    }
    return $payload;
}

function domainClockRecord(PDO $connection, bool $forUpdate = false): array
{
    $statement = $connection->query(
        'SELECT global_revision, state_schema_version, domain_schema_version, legacy_revision, initialized_at '
        . 'FROM application_domain_clock WHERE singleton_id = 1' . ($forUpdate ? ' FOR UPDATE' : '')
    );
    $record = $statement === false ? false : $statement->fetch();
    if (!is_array($record)) {
        throw new RuntimeException('domain_clock_missing');
    }
    if ((int) $record['state_schema_version'] > XAR_SESSION_SCHEMA_VERSION
        || (int) $record['domain_schema_version'] > XAR_DOMAIN_SCHEMA_VERSION) {
        throw new RuntimeException('future_domain_schema');
    }
    return [
        'globalRevision' => (int) $record['global_revision'],
        'stateSchemaVersion' => (int) $record['state_schema_version'],
        'domainSchemaVersion' => (int) $record['domain_schema_version'],
        'legacyRevision' => $record['legacy_revision'] === null ? null : (int) $record['legacy_revision'],
        'initializedAt' => $record['initialized_at'],
    ];
}

function applicationDomainRecords(PDO $connection, ?array $keys = null): array
{
    if (is_array($keys)) {
        $keys = array_values(array_unique(array_filter($keys, 'validApplicationDomainKey')));
        if ($keys === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($keys), '?'));
        $statement = $connection->prepare(
            'SELECT domain_key, schema_version, revision, payload, updated_at FROM application_domains '
            . 'WHERE domain_key IN (' . $placeholders . ') ORDER BY domain_key'
        );
        $statement->execute($keys);
    } else {
        $statement = $connection->query(
            'SELECT domain_key, schema_version, revision, payload, updated_at FROM application_domains ORDER BY domain_key'
        );
    }
    $records = [];
    foreach ($statement === false ? [] : $statement->fetchAll() as $record) {
        $key = (string) ($record['domain_key'] ?? '');
        if (!validApplicationDomainKey($key)) {
            continue;
        }
        $records[$key] = [
            'key' => $key,
            'schemaVersion' => (int) $record['schema_version'],
            'revision' => (int) $record['revision'],
            'payload' => jsonColumn($record['payload'] ?? null),
            'updatedAt' => (string) ($record['updated_at'] ?? ''),
        ];
    }
    return $records;
}

function applicationDomainRecordsByPrefix(PDO $connection, string $prefix): array
{
    if (!validApplicationDomainPrefix($prefix) && preg_match('/^token:[A-Za-z0-9_-]{1,80}:$/D',$prefix) !== 1) {
        return [];
    }
    $statement = $connection->prepare(
        'SELECT domain_key, schema_version, revision, payload, updated_at FROM application_domains '
        . 'WHERE domain_key LIKE :prefix ORDER BY domain_key'
    );
    $statement->execute([':prefix' => $prefix . '%']);
    $records = [];
    foreach ($statement->fetchAll() as $record) {
        $key = (string) ($record['domain_key'] ?? '');
        if (!validApplicationDomainKey($key) || !str_starts_with($key, $prefix)) {
            continue;
        }
        $records[$key] = [
            'key' => $key,
            'schemaVersion' => (int) $record['schema_version'],
            'revision' => (int) $record['revision'],
            'payload' => jsonColumn($record['payload'] ?? null),
            'updatedAt' => (string) ($record['updated_at'] ?? ''),
        ];
    }
    return $records;
}

function applicationCharacterTokenDomainRecords(PDO $connection, string $characterId, ?string $sceneId = null): array
{
    if ($sceneId !== null && !validApplicationDomainIdentifier($sceneId, 120)) return [];
    $prefix = $sceneId === null ? 'token:' : 'token:' . $sceneId . ':';
    $pattern = $sceneId === null ? "'token:%'" : ':prefix';
    $statement = $connection->prepare(
        "SELECT domain_key, schema_version, revision, payload, updated_at FROM application_domains "
        . "WHERE domain_key LIKE $pattern AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.characterId')) = :character_id "
        . 'ORDER BY domain_key'
    );
    $statement->execute([':character_id' => $characterId, ...($sceneId === null ? [] : [':prefix' => $prefix . '%'])]);
    $records = [];
    foreach ($statement->fetchAll() as $record) {
        $key = (string) ($record['domain_key'] ?? '');
        if (!validApplicationDomainKey($key) || !str_starts_with($key, $prefix)) {
            continue;
        }
        $records[$key] = [
            'key' => $key,
            'schemaVersion' => (int) $record['schema_version'],
            'revision' => (int) $record['revision'],
            'payload' => jsonColumn($record['payload'] ?? null),
            'updatedAt' => (string) ($record['updated_at'] ?? ''),
        ];
    }
    return $records;
}

function applicationDomainPayload(array $records, string $key, array $fallback = []): array
{
    $payload = $records[$key]['payload'] ?? null;
    if ($key === 'activity' && is_array($payload)) $payload = applicationWithoutFinalizedPendingAttacks($payload);
    return is_array($payload) ? applicationDomainFatiguePayload($key, $payload) : $fallback;
}

function applicationDiscordDiceFailureId(array $payload, string $accountId): ?string
{
    $failure = $payload['discordDiceFailures'][$accountId] ?? null;
    return is_array($failure) && (int) ($failure['at'] ?? 0) >= (int) floor(microtime(true) * 1000) - 120000
        && is_string($failure['id'] ?? null) ? $failure['id'] : null;
}

function canonicalApplicationDomainValue(mixed $value): mixed
{
    if (!is_array($value)) {
        return $value;
    }
    if (array_is_list($value)) {
        return array_map('canonicalApplicationDomainValue', $value);
    }
    ksort($value, SORT_STRING);
    foreach ($value as $key => $entry) {
        $value[$key] = canonicalApplicationDomainValue($entry);
    }
    return $value;
}

function applicationDomainPayloadForComparison(string $key, array $payload): array
{
    if (str_starts_with($key, 'token:') && ($payload['resourcePulse'] ?? null) === null) {
        unset($payload['resourcePulse']);
    }
    if ($key === 'audio') {
        $payload = preserveApplicationAudioLoops($payload);
        if (($payload['folders'] ?? null) === []) {
            unset($payload['folders']);
        }
        if (is_array($payload['tracks'] ?? null)) {
            foreach ($payload['tracks'] as $index => $track) {
                if (!is_array($track) || !array_key_exists('folderId', $track)) {
                    continue;
                }
                if ($track['folderId'] === null || $track['folderId'] === '') {
                    unset($payload['tracks'][$index]['folderId']);
                }
            }
        }
    }
    return canonicalApplicationDomainValue($payload);
}

function applicationDomainEntityTimestamp(array $payload, string $field): int
{
    $value = $payload[$field] ?? 0;
    if (!is_numeric($value) || !is_finite((float) $value)) {
        return 0;
    }
    return max(0, (int) $value);
}

function preserveApplicationTokenPrivateState(array $payload, array $current): array
{
    $payload = preserveApplicationPrayerCharges($payload, unitIdForToken($payload) === unitIdForToken($current) ? $current : []);
    unset($payload['concealed'], $payload['_allHarmImmunity'], $payload['_mixtureDamageImmunity'], $payload['mixturePetrified'], $payload['mixtureLightning'], $payload['mixtureAcid']);
    unset($payload['concealment'], $payload['experimentalMixture'], $payload['experimentalMixtureCharges'], $payload['bloodTrackingSourceTokenId']);
    if (isset($current['concealment'])) $payload['concealment'] = $current['concealment'];
    if (isset($current['bloodTrackingSourceTokenId'])) $payload['bloodTrackingSourceTokenId'] = $current['bloodTrackingSourceTokenId'];
    $charges = applicationExperimentalMixtureCharges($current);
    if ($charges !== []) $payload['experimentalMixtureCharges'] = $charges;
    return $payload;
}

function protectApplicationDomainAgainstStaleEntityWrite(string $key, array $payload, ?array $current): array
{
    if (str_starts_with($key, 'character:')) $payload = preserveApplicationPrayerCharges($payload, $current['payload'] ?? []);
    if (str_starts_with($key, 'token:')) $payload = preserveApplicationTokenPrivateState($payload, $current['payload'] ?? []);
    if (!is_array($current) || !is_array($current['payload'] ?? null)) {
        return $payload;
    }
    $currentPayload = $current['payload'];
    if(str_starts_with($key,'map:'))$payload=preserveApplicationMapTimeWeather($payload,$currentPayload);
    if (str_starts_with($key, 'map:')) $payload = preserveApplicationMapAnimation($payload, $currentPayload);
    if (str_starts_with($key, 'map:') && trim((string) ($_SERVER['HTTP_X_XAR_CLIENT_VERSION'] ?? '')) === '4.4.5') {
        $payload = preserveApplicationLegacyMapScaleSettings($payload, $currentPayload);
    }
    $payload = preserveApplicationAbilityExtensions($key, $payload, $currentPayload);
    $incomingUpdatedAt = applicationDomainEntityTimestamp($payload, '_updatedAt');
    $currentUpdatedAt = applicationDomainEntityTimestamp($currentPayload, '_updatedAt');
    if (str_starts_with($key, 'character:')) {
        return $currentUpdatedAt > $incomingUpdatedAt ? $currentPayload : $payload;
    }
    if (!str_starts_with($key, 'token:')) {
        return $payload;
    }

    $incomingMovedAt = applicationDomainEntityTimestamp($payload, '_movedAt');
    $currentMovedAt = applicationDomainEntityTimestamp($currentPayload, '_movedAt');
    if ($currentUpdatedAt > $incomingUpdatedAt) {
        $protected = $currentPayload;
        if ($incomingMovedAt > $currentMovedAt) {
            foreach (['x', 'y', 'layerId', '_movedAt'] as $field) {
                if (array_key_exists($field, $payload)) {
                    $protected[$field] = $payload[$field];
                }
            }
        }
        return $protected;
    }
    if ($currentMovedAt > $incomingMovedAt) {
        foreach (['x', 'y', 'layerId', '_movedAt'] as $field) {
            if (array_key_exists($field, $currentPayload)) {
                $payload[$field] = $currentPayload[$field];
            } else {
                unset($payload[$field]);
            }
        }
    }
    return $payload;
}

function prepareApplicationDomainUpsert(
    string $key,
    mixed $payload,
    ?array $current,
    bool $protectAgainstStaleEntityWrite = false,
    ?callable $reject = null,
    bool $allowSilkWebPlacement = false
): ?array
{
    if ($protectAgainstStaleEntityWrite && is_array($payload) && applicationLegacyMagicHealingClient()) {
        $previous = $current['payload'] ?? [];
        if (str_starts_with($key, 'token:') || str_starts_with($key, 'character:')) {
            $payload = applicationPreserveLegacyMagicHealingPassives($payload, $previous);
            $payload = applicationPreserveLegacyMagicHealingTokens($payload, $previous, 'linkedTokens');
        } elseif ($key === 'library') {
            $payload = applicationPreserveLegacyMagicHealingTokens($payload, $previous, 'tokenLibrary');
        } elseif ($key === 'detached-combat' && is_array($payload['map'] ?? null)) {
            $payload['map'] = applicationPreserveLegacyMagicHealingTokens($payload['map'], $previous['map'] ?? [], 'tokens');
        }
    }
    if($key==='devices'&&$protectAgainstStaleEntityWrite&&is_array($payload)){
        if(array_key_exists('contactZones',$current['payload']??[]))$payload['contactZones']=$current['payload']['contactZones'];else unset($payload['contactZones']);
        if(array_key_exists('pendingStationMana',$current['payload']??[]))$payload['pendingStationMana']=$current['payload']['pendingStationMana'];else unset($payload['pendingStationMana']);
    }
    if($protectAgainstStaleEntityWrite&&str_starts_with($key,'token:')&&is_array($payload)&&empty($current['payload']['fixedStructure']))unset($payload['fixedStructure']);
    if(str_starts_with($key,'token:')&&is_array($payload)){
        $previous = $current['payload'] ?? [];
        $payload = applicationProtectFixedStructure(
            $previous,
            applicationProtectTerrainBarrier($previous, $payload, !$protectAgainstStaleEntityWrite),
            $allowSilkWebPlacement && !$protectAgainstStaleEntityWrite
        );
        if($protectAgainstStaleEntityWrite){
            $requestedAppearance = $payload['appearanceState'] ?? null;
            foreach(['appearanceState','controlEffect','predatoryMarks'] as $field){
                if(array_key_exists($field,$current['payload']??[]))$payload[$field]=$current['payload'][$field];else unset($payload[$field]);
            }
            $payload = applicationPreserveCosmeticResize($payload, $previous, $requestedAppearance);
            $moved=false;
            foreach(['x','y','layerId','mountedOnTokenId','_movedAt'] as $field)if(($payload[$field]??null)!=($previous[$field]??null)){$moved=true;break;}
            if(!$moved&&!empty($previous['doorPeek']))$payload['doorPeek']=$previous['doorPeek'];else unset($payload['doorPeek']);
        }
    }
    if ($key === 'table' && $protectAgainstStaleEntityWrite && is_array($payload)) {
        $payload['strategyBreak'] = normalizeApplicationStrategyBreak($current['payload']['strategyBreak'] ?? null);
        $payload['tableTokens'] = normalizeApplicationTableTokens($current['payload']['tableTokens'] ?? null);
        $payload['chrono'] = normalizeApplicationChrono($current['payload']['chrono'] ?? null);
    }
    if (str_starts_with($key, 'character:') && $protectAgainstStaleEntityWrite && is_array($payload) && is_array($current['payload'] ?? null)) {
        $oldLore = $current['payload']['lore'] ?? '';
        if (array_key_exists('lore', $payload) && $payload['lore'] !== $oldLore) sendError(403, 'Le lore est en lecture seule.', 'readonly_character_lore');
        if ($oldLore !== '') $payload['lore'] = $oldLore;
    }
    if ($key === 'activity' && $protectAgainstStaleEntityWrite && is_array($payload)) {
        $payload = preserveApplicationPendingAbilityValidation($payload, is_array($current['payload'] ?? null) ? $current['payload'] : []);
        if(!empty($current['payload']['combatActions']))$payload['combatActions']=$current['payload']['combatActions'];else unset($payload['combatActions']);
        $authoritativeActions=array_column($current['payload']['playerActions']??[],null,'id');
        foreach ($payload['playerActions'] ?? [] as $index => $entry) {
            if (!is_array($entry)) continue;
            $previous = $authoritativeActions[$entry['id'] ?? ''] ?? [];
            foreach (['combatActionId','combatUndone'] as $field) {
                unset($payload['playerActions'][$index][$field]);
                if (array_key_exists($field,$previous)) $payload['playerActions'][$index][$field] = $previous[$field];
            }
            if (str_starts_with((string) ($previous['groupId'] ?? ''), 'archived-attack-')) {
                $payload['playerActions'][$index]['groupId'] = $previous['groupId'];
            }
            if (is_array($previous['operation']['impactBleeding'] ?? null)) {
                $payload['playerActions'][$index]['operation'] = $previous['operation'];
                if (isset($previous['undo'])) $payload['playerActions'][$index]['undo'] = $previous['undo'];
                else unset($payload['playerActions'][$index]['undo']);
            } elseif (is_array($entry['operation'] ?? null)) {
                unset($payload['playerActions'][$index]['operation']['impactBleeding']);
            }
        }
    }
    $inlineMapPaths=[];if(str_starts_with($key,'map:')&&is_array($payload))$payload=applicationMapUnchangedInlineForValidation($payload,$current['payload']??[],$inlineMapPaths);
    $payload = validatedDomainPayload($key, $payload, $reject);
    if($inlineMapPaths!==[])$payload=applicationRestoreMapUnchangedInline($payload,$inlineMapPaths);
    if (str_starts_with($key, 'character:') || str_starts_with($key, 'token:')) {
        unset($payload['elementalResistanceOverrides']);
        $previousResistances = $current['payload']['elementalResistances'] ?? null;
        if (isset($payload['elementalResistances']) || ($protectAgainstStaleEntityWrite && $previousResistances !== null)) {
            $base = $protectAgainstStaleEntityWrite ? normalizeApplicationElementalResistances($previousResistances) : [];
            $payload['elementalResistances'] = normalizeApplicationElementalResistances(array_replace($base, $payload['elementalResistances'] ?? []));
        }
    }
    if ($key === 'audio') $payload = preserveApplicationAudioLoops($payload, is_array($current['payload'] ?? null) ? $current['payload'] : []);
    if ($protectAgainstStaleEntityWrite) {
        $payload = protectApplicationDomainAgainstStaleEntityWrite($key, $payload, $current);
    }
    $payload = applicationDomainFatiguePayload($key, $payload);
    $encoded = json_encode(
        applicationDomainPayloadForComparison($key, $payload),
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
    $currentEncoded = is_array($current)
        ? json_encode(
            applicationDomainPayloadForComparison($key, is_array($current['payload'] ?? null) ? $current['payload'] : []),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        )
        : null;
    if ($encoded === $currentEncoded) {
        return null;
    }
    return ['key' => $key, 'operation' => 'upsert', 'payload' => $payload, 'current' => $current];
}

function prepareApplicationDomainDelete(string $key, ?array $current): ?array
{
    if (!validApplicationDomainKey($key) || !is_array($current)) {
        return null;
    }
    if ($key === 'activity') {
        sendError(403, 'Le journal de validation ne peut pas être supprimé.', 'readonly_activity_domain');
    }
    if ($key === 'table' && applicationChronoActive(
        normalizeApplicationChrono($current['payload']['chrono'] ?? null), applicationResourceReceiptClock()
    )) {
        sendError(409, 'Arrêtez le Chrono avant de supprimer la table.', 'chrono_active');
    }
    return ['key' => $key, 'operation' => 'delete', 'current' => $current];
}

function metadataFromLegacyScene(array $scene): array
{
    unset($scene['combat']);
    return $scene;
}

function mapSettingsForDomain(array $map): array
{
    unset($map['tokens']);
    return $map;
}

function tacticalSyncForDomain(array $sync): array
{
    $paused = ($sync['paused'] ?? false) === true;
    return [
        'paused' => $paused,
        'pausedAt' => $paused && is_string($sync['pausedAt'] ?? null) ? $sync['pausedAt'] : null,
        'playerMovementMode' => ($sync['playerMovementMode'] ?? '') === 'combat' ? 'combat' : 'free',
    ];
}

function splitCombatIntoDomains(array &$domains, string $sceneId, array $combat): void
{
    $map = is_array($combat['map'] ?? null) ? $combat['map'] : [];
    $tokens = is_array($map['tokens'] ?? null) ? $map['tokens'] : [];
    $domains['map:' . $sceneId] = mapSettingsForDomain($map);
    $domains['token-index:' . $sceneId] = ['order' => []];
    foreach ($tokens as $token) {
        if (!is_array($token)) {
            continue;
        }
        $tokenId = (string) ($token['id'] ?? '');
        $key = 'token:' . $sceneId . ':' . $tokenId;
        if ($tokenId === '' || !validApplicationDomainKey($key)) {
            continue;
        }
        $domains['token-index:' . $sceneId]['order'][] = $tokenId;
        $domains[$key] = $token;
    }
    $domains['initiative:' . $sceneId] = is_array($combat['initiative'] ?? null) ? $combat['initiative'] : [];
}

function legacyStateToDomains(array $state): array
{
    $scenes = is_array($state['scenes'] ?? null) ? $state['scenes'] : [];
    $characters = is_array($state['characters'] ?? null) ? $state['characters'] : [];
    $activeSceneId = (string) ($state['activeSceneId'] ?? '');
    $rawTacticalSync = is_array($state['tacticalSync'] ?? null) ? $state['tacticalSync'] : [];
    $domains = [
        'table' => [
            'session' => is_array($state['session'] ?? null) ? $state['session'] : [],
            'activeSceneId' => $activeSceneId !== '' ? $activeSceneId : null,
            'discordCapture' => is_array($state['discordCapture'] ?? null) ? $state['discordCapture'] : [],
            'tacticalSync' => tacticalSyncForDomain($rawTacticalSync),
            'strategyBreak' => normalizeApplicationStrategyBreak($state['strategyBreak'] ?? null),
            'chrono' => normalizeApplicationChrono($state['chrono'] ?? null),
            'tableTokens' => normalizeApplicationTableTokens($state['tableTokens'] ?? null),
        ],
        'scene-index' => ['order' => []],
        'roster' => [
            'players' => is_array($state['players'] ?? null) ? $state['players'] : [],
            'characterOrder' => [],
            'playerPreferences' => is_array($state['playerPreferences'] ?? null) ? $state['playerPreferences'] : [],
            'playerTombstones' => is_array($state['playerTombstones'] ?? null) ? $state['playerTombstones'] : [],
            'characterTombstones' => is_array($state['characterTombstones'] ?? null) ? $state['characterTombstones'] : [],
        ],
        'luck' => [
            'characters' => normalizeApplicationLuckStatistics($state['luckStatistics'] ?? []),
        ],
        'items' => is_array($state['items'] ?? null) ? $state['items'] : ['version' => 1, 'templates' => [], 'instances' => []],
        'devices' => dsStore($state['devices'] ?? null),
        'activity' => [
            'actionTimers' => is_array($state['actionTimers'] ?? null) ? $state['actionTimers'] : [],
            'actionTimerTombstones' => is_array($state['actionTimerTombstones'] ?? null) ? $state['actionTimerTombstones'] : [],
            'mapPings' => is_array($state['mapPings'] ?? null) ? $state['mapPings'] : [],
            'pingReceipts' => is_array($state['pingReceipts'] ?? null) ? $state['pingReceipts'] : [],
            'pendingAttacks' => is_array($state['pendingAttacks'] ?? null) ? $state['pendingAttacks'] : [],
            'pendingAbilityCasts' => is_array($state['pendingAbilityCasts'] ?? null) ? $state['pendingAbilityCasts'] : [],
            'statChecks' => is_array($state['statChecks'] ?? null) ? $state['statChecks'] : [],
            'attackReceipts' => is_array($state['attackReceipts'] ?? null) ? $state['attackReceipts'] : [],
            'resourceReceipts' => is_array($state['resourceReceipts'] ?? null) ? $state['resourceReceipts'] : [],
            'abilityExecutions' => normalizeApplicationComplexAbilityExecutions($state['abilityExecutions'] ?? []),
            'abilityMovementLeases' => normalizeAbilityMovementLeases($state['abilityMovementLeases'] ?? []),
            'damageOverTime' => is_array($state['damageOverTime'] ?? null) ? $state['damageOverTime'] : [],
            'attackEnhancements' => is_array($state['attackEnhancements'] ?? null) ? $state['attackEnhancements'] : [],
            'pendingDotResolutions' => is_array($state['pendingDotResolutions'] ?? null) ? $state['pendingDotResolutions'] : [],
            'rollRevelations' => is_array($state['rollRevelations'] ?? null) ? $state['rollRevelations'] : [],
            ...(!empty($state['discordDiceFailures']) ? ['discordDiceFailures' => $state['discordDiceFailures']] : []),
            'nextAttackGuards' => is_array($state['nextAttackGuards'] ?? null) ? $state['nextAttackGuards'] : [],
            'abilityCueEvents' => is_array($state['abilityCueEvents'] ?? null) ? $state['abilityCueEvents'] : [],
            'restEvents' => is_array($state['restEvents'] ?? null) ? $state['restEvents'] : [],
            'playerActions' => is_array($state['playerActions'] ?? null) ? $state['playerActions'] : [],
            ...(!empty($state['combatActions'])?['combatActions'=>$state['combatActions']]:[]),
            'shortcuts' => is_array($state['shortcuts'] ?? null) ? $state['shortcuts'] : [],
            'rolls' => is_array($state['rolls'] ?? null) ? $state['rolls'] : [],
        ],
        'library' => [
            'tokenLibrary' => is_array($state['tokenLibrary'] ?? null) ? $state['tokenLibrary'] : [],
            ...(!empty($state['characterGroups'])?['characterGroups'=>$state['characterGroups']]:[]),
            ...(!empty($state['characterDirectoryOrder'])?['characterDirectoryOrder'=>$state['characterDirectoryOrder']]:[]),
            ...(!empty($state['sceneGroups'])?['sceneGroups'=>$state['sceneGroups']]:[]),
            ...(!empty($state['tokenLibraryGroups'])?['tokenLibraryGroups'=>$state['tokenLibraryGroups']]:[]),
            'mapEffectPresets' => is_array($state['mapEffectPresets'] ?? null) ? $state['mapEffectPresets'] : [],
        ],
        'audio' => [
            'folders' => is_array($state['mediaFolders'] ?? null) ? $state['mediaFolders'] : [],
            'tracks' => is_array($state['tracks'] ?? null) ? $state['tracks'] : [],
            'playback' => is_array($state['audio'] ?? null) ? $state['audio'] : [],
        ],
        'forge' => [],
    ];

    $forge = is_array($state['forge'] ?? null) ? $state['forge'] : [];
    unset($forge['imageDataUrl']);
    $domains['forge'] = $forge;

    foreach ($scenes as $scene) {
        if (!is_array($scene)) {
            continue;
        }
        $id = (string) ($scene['id'] ?? '');
        $key = 'scene:' . $id;
        if ($id === '' || !validApplicationDomainKey($key)) {
            continue;
        }
        $combat = is_array($scene['combat'] ?? null) ? $scene['combat'] : [];
        if ($id === $activeSceneId && is_array($state['map'] ?? null) && is_array($state['initiative'] ?? null)) {
            $combat = ['map' => $state['map'], 'initiative' => $state['initiative']];
        }
        $domains['scene-index']['order'][] = $id;
        $domains[$key] = ['metadata' => metadataFromLegacyScene($scene)];
        splitCombatIntoDomains($domains, $id, $combat);
    }

    foreach ($characters as $character) {
        if (!is_array($character)) {
            continue;
        }
        $id = (string) ($character['id'] ?? '');
        $key = 'character:' . $id;
        if ($id === '' || !validApplicationDomainKey($key)) {
            continue;
        }
        $domains['roster']['characterOrder'][] = $id;
        $domains[$key] = $character;
    }

    $hasActiveScene = $activeSceneId !== '' && in_array($activeSceneId, $domains['scene-index']['order'], true);
    if (!$hasActiveScene && (is_array($state['map'] ?? null) || is_array($state['initiative'] ?? null))) {
        $domains['detached-combat'] = [
            'map' => is_array($state['map'] ?? null) ? $state['map'] : [],
            'initiative' => is_array($state['initiative'] ?? null) ? $state['initiative'] : [],
        ];
    }
    if (($rawTacticalSync['paused'] ?? false) === true && $hasActiveScene) {
        $activeMetadata = [];
        foreach ($scenes as $scene) {
            if (is_array($scene) && (string) ($scene['id'] ?? '') === $activeSceneId) {
                $activeMetadata = metadataFromLegacyScene($scene);
                break;
            }
        }
        $domains['presentation:' . $activeSceneId] = [
            'map' => is_array($rawTacticalSync['publishedMap'] ?? null)
                ? $rawTacticalSync['publishedMap']
                : (is_array($state['map'] ?? null) ? $state['map'] : []),
            'initiative' => is_array($rawTacticalSync['publishedInitiative'] ?? null)
                ? $rawTacticalSync['publishedInitiative']
                : (is_array($state['initiative'] ?? null) ? $state['initiative'] : []),
            'activeScene' => is_array($rawTacticalSync['publishedActiveScene'] ?? null)
                ? $rawTacticalSync['publishedActiveScene']
                : $activeMetadata,
        ];
    }
    return $domains;
}

function domainsToApplicationState(array $records, int $revision, ?string $updatedAt = null): array
{
    $payload = static fn (string $key, array $fallback = []): array => applicationDomainPayload($records, $key, $fallback);
    $table = $payload('table');
    $sceneIndex = $payload('scene-index');
    $roster = $payload('roster');
    $luck = $payload('luck');
    $activity = $payload('activity');
    $library = $payload('library');
    $audio = $payload('audio');
    $scenes = [];
    foreach (is_array($sceneIndex['order'] ?? null) ? $sceneIndex['order'] : [] as $id) {
        $sceneId = (string) $id;
        $entry = $payload('scene:' . $sceneId);
        if (!is_array($entry['metadata'] ?? null)) {
            continue;
        }
        if (is_array($entry['combat'] ?? null)) {
            $combat = $entry['combat'];
        } else {
            $map = $payload('map:' . $sceneId);
            $tokenIndex = $payload('token-index:' . $sceneId);
            $tokens = [];
            foreach (is_array($tokenIndex['order'] ?? null) ? $tokenIndex['order'] : [] as $tokenId) {
                $token = $payload('token:' . $sceneId . ':' . (string) $tokenId);
                if ($token !== []) {
                    $tokens[] = $token;
                }
            }
            $map['tokens'] = $tokens;
            $combat = [
                'map' => $map,
                'initiative' => $payload('initiative:' . $sceneId),
            ];
        }
        $scenes[] = [...$entry['metadata'], 'combat' => $combat];
    }
    $characters = [];
    foreach (is_array($roster['characterOrder'] ?? null) ? $roster['characterOrder'] : [] as $id) {
        $character = $payload('character:' . (string) $id);
        if ($character !== []) {
            $characters[] = $character;
        }
    }
    $activeSceneId = (string) ($table['activeSceneId'] ?? '');
    $activeScene = null;
    $combat = $payload('detached-combat');
    foreach ($scenes as $scene) {
        if ((string) ($scene['id'] ?? '') !== $activeSceneId) {
            continue;
        }
        $activeScene = metadataFromLegacyScene($scene);
        $combat = is_array($scene['combat'] ?? null) ? $scene['combat'] : [];
        break;
    }
    if ($activeScene === null) {
        $activeSceneId = '';
    }
    $rawTacticalSync = is_array($table['tacticalSync'] ?? null) ? $table['tacticalSync'] : [];
    $tacticalSync = tacticalSyncForDomain($rawTacticalSync);
    if ($tacticalSync['paused'] && $activeSceneId !== '') {
        $presentation = $payload('presentation:' . $activeSceneId);
        $tacticalSync['publishedMap'] = is_array($presentation['map'] ?? null)
            ? $presentation['map']
            : (is_array($combat['map'] ?? null) ? $combat['map'] : []);
        $tacticalSync['publishedInitiative'] = is_array($presentation['initiative'] ?? null)
            ? $presentation['initiative']
            : (is_array($combat['initiative'] ?? null) ? $combat['initiative'] : []);
        $tacticalSync['publishedActiveScene'] = is_array($presentation['activeScene'] ?? null)
            ? $presentation['activeScene']
            : $activeScene;
    } else {
        $tacticalSync['publishedMap'] = null;
        $tacticalSync['publishedInitiative'] = null;
        $tacticalSync['publishedActiveScene'] = null;
    }
    return [
        'schemaVersion' => XAR_SESSION_SCHEMA_VERSION,
        'revision' => $revision,
        'updatedAt' => $updatedAt ?? gmdate('c'),
        'session' => is_array($table['session'] ?? null) ? $table['session'] : [],
        'scenes' => $scenes,
        'activeSceneId' => $activeSceneId !== '' ? $activeSceneId : null,
        'activeScene' => $activeScene,
        'players' => is_array($roster['players'] ?? null) ? $roster['players'] : [],
        'characters' => $characters,
        'playerPreferences' => is_array($roster['playerPreferences'] ?? null) ? $roster['playerPreferences'] : [],
        'playerTombstones' => is_array($roster['playerTombstones'] ?? null) ? $roster['playerTombstones'] : [],
        'characterTombstones' => is_array($roster['characterTombstones'] ?? null) ? $roster['characterTombstones'] : [],
        'luckStatistics' => normalizeApplicationLuckStatistics($luck['characters'] ?? []),
        'items' => $payload('items', ['version' => 1, 'templates' => [], 'instances' => []]),
        'devices' => dsStore($payload('devices', dsEmpty())),
        'map' => is_array($combat['map'] ?? null) ? $combat['map'] : [],
        'initiative' => is_array($combat['initiative'] ?? null) ? $combat['initiative'] : [],
        'discordCapture' => is_array($table['discordCapture'] ?? null) ? $table['discordCapture'] : [],
        'tacticalSync' => $tacticalSync,
        'strategyBreak' => normalizeApplicationStrategyBreak($table['strategyBreak'] ?? null),
        'chrono' => normalizeApplicationChrono($table['chrono'] ?? null),
        'tableTokens' => normalizeApplicationTableTokens($table['tableTokens'] ?? null),
        'actionTimers' => is_array($activity['actionTimers'] ?? null) ? $activity['actionTimers'] : [],
        'actionTimerTombstones' => is_array($activity['actionTimerTombstones'] ?? null) ? $activity['actionTimerTombstones'] : [],
        'mapPings' => is_array($activity['mapPings'] ?? null) ? $activity['mapPings'] : [],
        'pingReceipts' => is_array($activity['pingReceipts'] ?? null) ? $activity['pingReceipts'] : [],
        'pendingAttacks' => is_array($activity['pendingAttacks'] ?? null) ? $activity['pendingAttacks'] : [],
        'pendingAbilityCasts' => is_array($activity['pendingAbilityCasts'] ?? null) ? $activity['pendingAbilityCasts'] : [],
        'statChecks' => is_array($activity['statChecks'] ?? null) ? $activity['statChecks'] : [],
        'attackReceipts' => is_array($activity['attackReceipts'] ?? null) ? $activity['attackReceipts'] : [],
        'resourceReceipts' => is_array($activity['resourceReceipts'] ?? null) ? $activity['resourceReceipts'] : [],
        'abilityExecutions' => applicationComplexAbilityResultsFromReceipts(normalizeApplicationComplexAbilityExecutions($activity['abilityExecutions'] ?? []), $activity['attackReceipts'] ?? []),
        'abilityMovementLeases' => normalizeAbilityMovementLeases($activity['abilityMovementLeases'] ?? []),
        'damageOverTime' => is_array($activity['damageOverTime'] ?? null) ? $activity['damageOverTime'] : [],
        'attackEnhancements' => is_array($activity['attackEnhancements'] ?? null) ? $activity['attackEnhancements'] : [],
        'pendingDotResolutions' => is_array($activity['pendingDotResolutions'] ?? null) ? $activity['pendingDotResolutions'] : [],
        'rollRevelations' => is_array($activity['rollRevelations'] ?? null) ? $activity['rollRevelations'] : [],
        ...(!empty($activity['discordDiceFailures']) ? ['discordDiceFailures' => $activity['discordDiceFailures']] : []),
        'nextAttackGuards' => is_array($activity['nextAttackGuards'] ?? null) ? $activity['nextAttackGuards'] : [],
        'abilityCueEvents' => is_array($activity['abilityCueEvents'] ?? null) ? $activity['abilityCueEvents'] : [],
        'restEvents' => is_array($activity['restEvents'] ?? null) ? $activity['restEvents'] : [],
        'playerActions' => is_array($activity['playerActions'] ?? null) ? $activity['playerActions'] : [],
        ...(!empty($activity['combatActions'])?['combatActions'=>$activity['combatActions']]:[]),
        'tokenLibrary' => is_array($library['tokenLibrary'] ?? null) ? $library['tokenLibrary'] : [],
        'characterGroups'=>is_array($library['characterGroups']??null)?$library['characterGroups']:[],
        'characterDirectoryOrder'=>is_array($library['characterDirectoryOrder']??null)?$library['characterDirectoryOrder']:[],
        'sceneGroups' => is_array($library['sceneGroups'] ?? null) ? $library['sceneGroups'] : [],
        'tokenLibraryGroups' => is_array($library['tokenLibraryGroups'] ?? null) ? $library['tokenLibraryGroups'] : [],
        'mapEffectPresets' => is_array($library['mapEffectPresets'] ?? null) ? $library['mapEffectPresets'] : [],
        'shortcuts' => is_array($activity['shortcuts'] ?? null) ? $activity['shortcuts'] : [],
        'rolls' => is_array($activity['rolls'] ?? null) ? $activity['rolls'] : [],
        'mediaFolders' => is_array($audio['folders'] ?? null) ? $audio['folders'] : [],
        'tracks' => is_array($audio['tracks'] ?? null) ? $audio['tracks'] : [],
        'audio' => is_array($audio['playback'] ?? null) ? $audio['playback'] : [],
        'forge' => $payload('forge'),
    ];
}

function insertDomainChange(
    PDO $connection,
    int $globalRevision,
    string $key,
    int $domainRevision,
    string $operation
): void {
    $statement = $connection->prepare(
        'INSERT INTO application_domain_changes (global_revision, domain_key, domain_revision, operation) '
        . 'VALUES (:global_revision, :domain_key, :domain_revision, :operation)'
    );
    $statement->execute([
        ':global_revision' => $globalRevision,
        ':domain_key' => $key,
        ':domain_revision' => $domainRevision,
        ':operation' => $operation,
    ]);
}

function canonicalizeApplicationCloneMap(PDO $connection, array $map): array
{
    if (is_array($map['tokens'] ?? null)) {
        foreach ($map['tokens'] as $index => $token) {
            if (is_array($token)) $map['tokens'][$index] = canonicalizeApplicationCloneBinding($connection, $token);
        }
    }
    return $map;
}

function canonicalizeApplicationCloneDomains(PDO $connection, string $key, array $payload): array
{
    if (str_starts_with($key, 'token:')) return canonicalizeApplicationCloneBinding($connection, $payload);
    if (($key === 'detached-combat' || str_starts_with($key, 'presentation:')) && is_array($payload['map'] ?? null)) {
        $payload['map'] = canonicalizeApplicationCloneMap($connection, $payload['map']);
    } elseif (str_starts_with($key, 'scene:') && is_array($payload['combat']['map'] ?? null)) {
        $payload['combat']['map'] = canonicalizeApplicationCloneMap($connection, $payload['combat']['map']);
    }
    return $payload;
}

function upsertApplicationDomain(
    PDO $connection,
    string $key,
    array $payload,
    int $revision,
    ?string $accountId,
    bool $reactivateMedia = true
): void {
    $payload = canonicalizeApplicationCloneDomains($connection, $key, $payload);
    if ($reactivateMedia) reactivateDomainMedia($connection, $payload);
    $statement = $connection->prepare(
        'INSERT INTO application_domains '
        . '(domain_key, schema_version, revision, payload, updated_by_account_id) '
        . 'VALUES (:domain_key, :schema_version, :revision, :payload, :updated_by) '
        . 'ON DUPLICATE KEY UPDATE schema_version = VALUES(schema_version), revision = VALUES(revision), '
        . 'payload = VALUES(payload), updated_by_account_id = VALUES(updated_by_account_id)'
    );
    $statement->execute([
        ':domain_key' => $key,
        ':schema_version' => XAR_DOMAIN_SCHEMA_VERSION,
        ':revision' => $revision,
        ':payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ':updated_by' => $accountId,
    ]);
}

function migrateApplicationCloneTokenBindings(PDO $connection): void
{
    $connection->beginTransaction();
    try {
        $clock = domainClockRecord($connection, true);
        $keys = $connection->query(
            "SELECT domain_key FROM application_domains WHERE domain_key = 'detached-combat' OR domain_key LIKE 'presentation:%' "
            . "OR (domain_key LIKE 'scene:%' AND JSON_TYPE(JSON_EXTRACT(payload, '$.combat.map.tokens')) = 'ARRAY') "
            . "OR (domain_key LIKE 'token:%' AND JSON_TYPE(JSON_EXTRACT(payload, '$.characterId')) = 'STRING' "
            . "AND JSON_TYPE(JSON_EXTRACT(payload, '$.cloneSourceTokenId')) = 'STRING') ORDER BY domain_key"
        )->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_chunk($keys, XAR_DOMAIN_MAINTENANCE_BATCH_SIZE) as $batch) {
            $pending = [];
            foreach (applicationDomainRecords($connection, $batch) as $key => $record) {
                $before = $record['payload'];
                $after = canonicalizeApplicationCloneDomains($connection, $key, $before);
                if ($after !== $before) $pending[] = ['key' => $key, 'operation' => 'upsert', 'payload' => $after, 'current' => $record];
            }
            // This repair keeps existing media references, including old unavailable images.
            if ($pending !== []) $clock['globalRevision'] = persistDomainChangesInTransaction(
                $connection, [], $clock, $pending, reactivateMedia: false
            );
        }
        $connection->prepare('INSERT INTO schema_migrations (version,name,checksum) VALUES (34,:name,:checksum)')
            ->execute([':name' => 'independent_clone_token_bindings',
                ':checksum' => hash('sha256', 'independent-clones|token-binding|preserve-source-and-controller')]);
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function ensureDomainStoreInitialized(PDO $connection): int
{
    $clock = domainClockRecord($connection);
    if ($clock['initializedAt'] !== null) {
        return $clock['globalRevision'];
    }
    $connection->beginTransaction();
    try {
        $clock = domainClockRecord($connection, true);
        if ($clock['initializedAt'] !== null) {
            $connection->commit();
            return $clock['globalRevision'];
        }
        $legacy = legacyApplicationStateRecord($connection, true);
        $legacyState = is_array($legacy['state'] ?? null) ? $legacy['state'] : [];
        if ((int) ($legacy['schemaVersion'] ?? 0) > XAR_SESSION_SCHEMA_VERSION) {
            throw new RuntimeException('future_legacy_state');
        }
        $domains = legacyStateToDomains($legacyState);
        $globalRevision = max(1, (int) ($legacy['revision'] ?? 0));
        foreach ($domains as $key => $payload) {
            if (!validApplicationDomainKey($key)) {
                continue;
            }
            $payload = validatedDomainPayload($key, removeLegacyInlineImages($payload));
            if ($key === 'activity') {
                $payload = applicationArchiveClosedAttackGroups($connection, $payload, applicationResourceReceiptClock());
            }
            upsertApplicationDomain($connection, $key, $payload, 1, null);
            insertDomainChange($connection, $globalRevision, $key, 1, 'upsert');
        }
        $update = $connection->prepare(
            'UPDATE application_domain_clock SET global_revision = :global_revision, '
            . 'state_schema_version = :state_schema_version, domain_schema_version = :domain_schema_version, '
            . 'legacy_revision = :legacy_revision, initialized_at = UTC_TIMESTAMP(3) WHERE singleton_id = 1'
        );
        $update->execute([
            ':global_revision' => $globalRevision,
            ':state_schema_version' => XAR_SESSION_SCHEMA_VERSION,
            ':domain_schema_version' => XAR_DOMAIN_SCHEMA_VERSION,
            ':legacy_revision' => (int) ($legacy['revision'] ?? 0),
        ]);
        $connection->commit();
        return $globalRevision;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function applicationConsistentDomainRead(PDO $connection, callable $read): mixed
{
    if ($connection->inTransaction()) return $read();
    // Bind the clock, indexes and documents to one committed MVCC snapshot.
    // This setting applies only to the next transaction and takes no write lock.
    $connection->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $connection->beginTransaction();
    try {
        $result = $read();
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function projectApplicationGmPendingAreaGates(array $payload): array
{
    $payload = applicationWithoutFinalizedPendingAttacks($payload);
    foreach ($payload['pendingAttacks'] ?? [] as $index => $attack) {
        if (($attack['status'] ?? null) !== 'pending' || ($attack['validationKind'] ?? null) !== 'area-gate'
            || !is_array($attack['areaGate'] ?? null)) {
            continue;
        }
        // Client 4.3.0 uses this flag to exclude the zone from automatic damage approval.
        $payload['pendingAttacks'][$index]['areaGate']['pending'] = true;
    }
    return $payload;
}

function domainApplicationStateRecord(PDO $connection): array
{
    ensureDomainStoreInitialized($connection);
    [$clock, $records] = applicationConsistentDomainRead($connection, static fn(): array => [
        domainClockRecord($connection), applicationDomainRecords($connection),
    ]);
    $state = domainsToApplicationState($records, $clock['globalRevision']);
    return [
        'schemaVersion' => XAR_SESSION_SCHEMA_VERSION,
        'revision' => $clock['globalRevision'],
        'state' => projectApplicationGmPendingAreaGates($state),
    ];
}

function playerApplicationStateRecord(PDO $connection): array
{
    ensureDomainStoreInitialized($connection);
    [$clock, $records] = applicationConsistentDomainRead($connection, static fn(): array => playerApplicationDomainRecords($connection));
    return [
        'schemaVersion' => XAR_SESSION_SCHEMA_VERSION,
        'revision' => $clock['globalRevision'],
        'state' => domainsToApplicationState($records, $clock['globalRevision']),
    ];
}

function playerApplicationDomainRecords(PDO $connection): array
{
    $clock = domainClockRecord($connection);
    $records = applicationDomainRecords($connection, ['table', 'roster', 'luck', 'items', 'devices', 'activity', 'audio']);
    $table = applicationDomainPayload($records, 'table');
    $roster = applicationDomainPayload($records, 'roster');
    $sceneId = (string) ($table['activeSceneId'] ?? '');
    $sceneKey = 'scene:' . $sceneId;
    $hasSceneKey = validApplicationDomainKey($sceneKey);
    $paused = ($table['tacticalSync']['paused'] ?? false) === true;

    $detailKeys = [];
    foreach (is_array($roster['characterOrder'] ?? null) ? $roster['characterOrder'] : [] as $characterId) {
        $key = 'character:' . (string) $characterId;
        if (validApplicationDomainKey($key)) {
            $detailKeys[] = $key;
        }
    }
    if ($hasSceneKey) {
        $combatKeys = ['map:' . $sceneId, 'token-index:' . $sceneId, 'initiative:' . $sceneId];
        $detailKeys = [...$detailKeys, $sceneKey, ...($paused ? ['presentation:' . $sceneId] : $combatKeys)];
    } else {
        $detailKeys[] = 'detached-combat';
    }
    $records = array_replace($records, applicationDomainRecords($connection, $detailKeys));

    if ($hasSceneKey) {
        $presentationAvailable = isset($records['presentation:' . $sceneId]);
        if ($paused && !$presentationAvailable) {
            $records = array_replace($records, applicationDomainRecords($connection, $combatKeys));
        }
        if (!$paused || !$presentationAvailable) {
            $tokenIndex = applicationDomainPayload($records, 'token-index:' . $sceneId, ['order' => []]);
            $tokenKeys = [];
            foreach (is_array($tokenIndex['order'] ?? null) ? $tokenIndex['order'] : [] as $tokenId) {
                $key = 'token:' . $sceneId . ':' . (string) $tokenId;
                if (validApplicationDomainKey($key)) {
                    $tokenKeys[] = $key;
                }
            }
            if ($tokenKeys !== []) {
                $records = array_replace($records, applicationDomainRecords($connection, $tokenKeys));
            }
        }
    }

    $scene = applicationDomainPayload($records, $sceneKey);
    $hasActiveScene = $hasSceneKey && is_array($scene['metadata'] ?? null) && ($scene['metadata']['id'] ?? null) === $sceneId;
    if ($hasSceneKey && !$hasActiveScene) $records += applicationDomainRecords($connection, ['detached-combat']);
    $published = $hasActiveScene ? applicationDomainPayload($records, 'presentation:' . $sceneId) : [];
    $map = $paused ? ($published['map'] ?? null) : null;
    if (!is_array($map)) {
        $map = $hasActiveScene
            ? (is_array($scene['combat'] ?? null) ? ($scene['combat']['map'] ?? []) : applicationDomainPayload($records, 'map:' . $sceneId))
            : (applicationDomainPayload($records, 'detached-combat')['map'] ?? []);
    }
    $linked = applicationPassageDestinationRecords($connection, is_array($map) ? $map : [], $hasActiveScene ? $sceneId : '');
    $records += $linked;
    $sceneOrder = $hasActiveScene ? [$sceneId] : [];
    foreach (array_keys($linked) as $key) {
        if (str_starts_with($key, 'scene:')) $sceneOrder[] = substr($key, 6);
    }
    $records['scene-index'] = [
        'key' => 'scene-index',
        'schemaVersion' => XAR_DOMAIN_SCHEMA_VERSION,
        'revision' => 0,
        'payload' => ['order' => $sceneOrder],
        'updatedAt' => '',
    ];
    return [$clock, $records];
}

function persistDomainChangesInTransaction(PDO $connection, array $identity, array $clock, array $pending, ?callable $reject = null, bool $reactivateMedia = true): int
{
    // Les migrations historiques appellent cette fonction sans identité avant
    // la création des actifs 3.3.5. Les écritures produit, elles, doivent
    // toujours rattacher la référence à un son réellement contrôlé.
    applicationDeferNewFatigue($connection,$pending);
    applicationSettleOverdriveDebts($connection,$pending);
    if ($identity !== []) assertApplicationAbilitySoundAssets($connection, $pending, $reject);
    $globalRevision = (int) $clock['globalRevision'] + 1;
    $accountId = (string) ($identity['id'] ?? '');
    foreach ($pending as $change) {
        $key = (string) $change['key'];
        $current = is_array($change['current'] ?? null) ? $change['current'] : null;
        $nextRevision = (int) ($current['revision'] ?? 0) + 1;
        if ($current !== null) {
            $historyPayload = $current['payload'];
            if ($key === 'activity') unset($historyPayload['discordDiceFailures']);
            $history = $connection->prepare(
                'INSERT INTO application_domain_history '
                . '(domain_key, domain_revision, global_revision, operation, payload, changed_by_account_id) '
                . 'VALUES (:domain_key, :domain_revision, :global_revision, :operation, :payload, :changed_by)'
            );
            $history->execute([
                ':domain_key' => $key,
                ':domain_revision' => (int) $current['revision'],
                ':global_revision' => $globalRevision,
                ':operation' => (string) $change['operation'],
                ':payload' => json_encode($historyPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ':changed_by' => $accountId !== '' ? $accountId : null,
            ]);
        }
        if ($change['operation'] === 'delete') {
            $delete = $connection->prepare('DELETE FROM application_domains WHERE domain_key = :domain_key');
            $delete->execute([':domain_key' => $key]);
        } else {
            $payload = $change['payload'];
            if ($key === 'activity') {
                $now = applicationResourceReceiptClock();
                $payload = applicationArchiveFinalResourceReceipts($connection, $payload, $now);
                $payload = applicationGroupedAttackLedgerEnabled($connection)
                    ? applicationArchiveClosedAttackGroups($connection, $payload, $now)
                    : applicationArchiveIndependentAttacks($connection, $payload, $now);
            }
            upsertApplicationDomain($connection, $key, $payload, $nextRevision, $accountId !== '' ? $accountId : null, $reactivateMedia);
            if ($identity !== [] && $current !== null && str_starts_with($key, 'character:')
                && ($current['payload']['ownerPlayerId'] ?? '') !== ($payload['ownerPlayerId'] ?? '')
                && function_exists('walletClearCharacterRequests')) {
                walletClearCharacterRequests($connection, $key);
            }
        }
        insertDomainChange($connection, $globalRevision, $key, $nextRevision, (string) $change['operation']);
    }
    $update = $connection->prepare(
        'UPDATE application_domain_clock SET global_revision = :global_revision, '
        . 'state_schema_version = :state_schema_version, domain_schema_version = :domain_schema_version '
        . 'WHERE singleton_id = 1'
    );
    $update->execute([
        ':global_revision' => $globalRevision,
        ':state_schema_version' => XAR_SESSION_SCHEMA_VERSION,
        ':domain_schema_version' => XAR_DOMAIN_SCHEMA_VERSION,
    ]);
    return $globalRevision;
}

function readApplicationDomains(PDO $connection, bool $headOnly = false): never
{
    $identity = requireGmIdentity($connection, !$headOnly);
    ensureDomainStoreInitialized($connection);
    $since = max(0, (int) ($_GET['since'] ?? 0));
    $prefix = trim((string) ($_GET['prefix'] ?? ''));
    $includePresence = (string) ($_GET['presence'] ?? '1') !== '0';
    if ($prefix !== '' && (!validApplicationDomainPrefix($prefix) || $since !== 0)) {
        sendError(400, 'Sélection de domaines invalide.', 'invalid_domain_selection');
    }
    if (!$headOnly && $since === 0 && $prefix === '') {
        require_once __DIR__ . '/legacy-scene-identities.php';
        try {
            $repaired = repairLegacySceneIdentities($connection, $identity);
            if ($repaired > 0) error_log('[xar-regie-api] scene identities repaired: ' . $repaired);
        } catch (Throwable $error) {
            error_log('[xar-regie-api] scene identity repair rolled back: ' . get_class($error));
        }
    }
    $response = applicationConsistentDomainRead($connection,
        static fn(): array => applicationDomainReadResponse($connection, $since, $prefix, (string) $identity['id']));
    if ($includePresence) $response['presence'] = liveOnlinePresence($connection);
    $response += privateTableProjection($identity);
    sendJson(200, $response, $headOnly);
}

function applicationDomainReadResponse(PDO $connection, int $since, string $prefix, string $accountId = ''): array
{
    $clock = domainClockRecord($connection);
    $reset = applicationDomainReadRequiresReset($since, $clock['globalRevision']);
    $wanted = [];
    $deleted = [];
    if (!$reset && $since < $clock['globalRevision']) {
        $minimum = (int) ($connection->query('SELECT COALESCE(MIN(global_revision), 0) FROM application_domain_changes')->fetchColumn() ?: 0);
        if (applicationDomainReadRequiresReset($since, $clock['globalRevision'], $minimum)) {
            $reset = true;
        } else {
            $changes = $connection->prepare(
                'SELECT global_revision, domain_key, domain_revision, operation FROM application_domain_changes '
                . 'WHERE global_revision > :since ORDER BY global_revision, domain_key'
            );
            $changes->execute([':since' => $since]);
            $latest = [];
            foreach ($changes->fetchAll() as $change) {
                $latest[(string) $change['domain_key']] = $change;
            }
            $wanted = array_keys(array_filter($latest, static fn (array $entry): bool => $entry['operation'] === 'upsert'));
            $deleted = array_keys(array_filter($latest, static fn (array $entry): bool => $entry['operation'] === 'delete'));
        }
    }
    $records = $prefix !== ''
        ? applicationDomainRecordsByPrefix($connection, $prefix)
        : applicationDomainRecords($connection, $reset ? null : $wanted);
    if ($reset) {
        $wanted = array_keys($records);
    }
    $entries = [];
    $diceFailureId = null;
    foreach ($wanted as $key) {
        if (!isset($records[$key])) {
            continue;
        }
        $payload = applicationDomainFatiguePayload($key, $records[$key]['payload']);
        if ($key === 'activity') {
            $diceFailureId = applicationDiscordDiceFailureId($payload, $accountId);
            $payload = applicationCompatiblePrayerActivity($payload);
            unset($payload['discordDiceFailures']);
        }
        $entries[] = [
            'key' => $key,
            'schemaVersion' => $records[$key]['schemaVersion'],
            'revision' => $records[$key]['revision'],
            'payload' => $key === 'activity' ? projectApplicationGmPendingAreaGates($payload) : $payload,
        ];
    }
    return [
        'ok' => true,
        'architecture' => 'revisioned-domains',
        'serverNow' => (int) floor(microtime(true) * 1000),
        // The response uses this server's supported session contract. The clock
        // records the last persisted write and may still name an older session.
        // domainClockRecord already rejects future schemas before this read.
        'stateSchemaVersion' => XAR_SESSION_SCHEMA_VERSION,
        'domainSchemaVersion' => $clock['domainSchemaVersion'],
        'revision' => $clock['globalRevision'],
        'reset' => $reset,
        'domains' => $entries,
        ...($diceFailureId !== null ? ['discordDiceFailureId' => $diceFailureId] : []),
        'deleted' => array_values($deleted),
        ...($prefix !== '' ? ['selection' => ['prefix' => $prefix]] : []),
    ];
}

function validApplicationInitiativeRoundOrders(array $clock):bool {
    if (array_key_exists('rewoundTurnSerial',$clock) && (!is_int($clock['rewoundTurnSerial']) || $clock['rewoundTurnSerial'] < 1
        || $clock['rewoundTurnSerial'] > (int) ($clock['turnSerial'] ?? 0))) return false;
    foreach (['roundBaseOrder','delayedTurnIds'] as $field) {
        if (array_key_exists($field,$clock)&&!validApplicationDomainIdentifierList($clock[$field],2000)) return false;
    }
    if (!array_key_exists('previousRoundOrder',$clock)) return true;
    $last=$clock['previousRoundOrder'];
    return is_array($last)&&validApplicationDomainIdentifierList($last['order']??null,2000)
        &&validApplicationDomainIdentifierList($last['delayedTurnIds']??null,2000);
}

function applyApplicationDamageOverTimeOnTurn(PDO $connection, array &$records, array &$pending, array $identity, ?array $manual = null): void
{
    $zoneClocks=[];
    foreach($pending as $key=>$change)if(str_starts_with((string)$key,'initiative:')&&($change['operation']??'')==='upsert')$zoneClocks[]=[substr((string)$key,11),$change['current']['payload']??[],$change['payload']??[],false,0];
    if($manual!==null)$zoneClocks=[[(string)$manual['sceneId'],[],applicationDomainPayload($records,'initiative:'.$manual['sceneId']),true,(int)$manual['turn']]];
    foreach($zoneClocks as [$zoneScene,$zonePrevious,$zoneNext,$zoneManual,$zoneTurn]){
        [$zonePrevious,$zoneNext]=applicationInitiativeEffectClocks($zonePrevious,$zoneNext);
        $mapKey='map:'.$zoneScene;if(!isset($records[$mapKey]))$records=array_replace($records,applicationDomainRecords($connection,[$mapKey]));
        $zoneMap=$pending[$mapKey]['payload']??applicationDomainPayload($records,$mapKey);if(!array_key_exists('visionZones',$zoneMap))continue;
        $zoneTokens=onlineSceneTokensForLights($connection,$records,$pending,$zoneScene);
        $advanced=applicationAdvanceVisionZones($zoneMap['visionZones'],$zoneScene,$zonePrevious,$zoneNext,['manual'=>$zoneManual,'manualTurn'=>$zoneTurn,'tokens'=>$zoneTokens]);
        if($advanced!==$zoneMap['visionZones']){$zoneMap['visionZones']=$advanced;queueOnlineDomainUpsert($pending,$records,$mapKey,$zoneMap);}
    }
    $turns = [];
    $startedScenes = [];
    $endedScenes = [];
    $advancedInitiative = false;
    foreach ($pending as $key => $change) {
        if (!str_starts_with((string) $key, 'initiative:') || ($change['operation'] ?? '') !== 'upsert') continue;
        $sceneId = substr((string) $key, strlen('initiative:'));
        $next = $change['payload'] ?? [];
        $previous = $change['current']['payload'] ?? [];
        if (($previous['active'] ?? false) === true && ($next['active'] ?? false) !== true) {
            $endedScenes[$sceneId] = true;
            continue;
        }
        if (($previous['active'] ?? false) !== true && ($next['active'] ?? false) === true && !empty($next['combatId']))
            $startedScenes[$sceneId] = (string) $next['combatId'];
        if (($next['active'] ?? false) !== true || (int) ($next['turnSerial'] ?? 0) <= (int) ($previous['turnSerial'] ?? 0)) continue;
        $advancedInitiative = true;
        [, $next]=applicationInitiativeEffectClocks($previous,$next);
        $tokenId = $next['order'][$next['currentIndex'] ?? 0] ?? '';
        if (validApplicationDomainIdentifier($tokenId, 80)) $turns[] = [$sceneId, (string) $tokenId, $next, 0];
    }
    if($manual!==null)$turns=[[(string)$manual['sceneId'],'',applicationDomainPayload($records,'initiative:'.$manual['sceneId']),(int)$manual['turn']]];
    if ($turns === [] && $endedScenes === [] && $startedScenes === [] && !$advancedInitiative) return;
    $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    onlinePoisonTurnSaves($connection,$records,$pending,$turns);
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    if ($startedScenes !== [] && !empty($activity['abilityExecutions'])) {
        $now = (int) floor(microtime(true) * 1000);
        foreach ($startedScenes as $sceneId => $combatId)
            $activity['abilityExecutions'] = applicationBindPrecombatComplexAbilities($activity['abilityExecutions'], $sceneId, $combatId, $now);
    }
    $dots = is_array($activity['damageOverTime'] ?? null) ? $activity['damageOverTime'] : [];
    foreach ($pending as $key => $change) {
        if (!str_starts_with((string) $key, 'initiative:') || ($change['operation'] ?? '') !== 'upsert') continue;
        $effectSceneId=substr((string)$key,strlen('initiative:'));$endingTokens=[];
        if(($change['current']['payload']['active']??false)&&!($change['payload']['active']??false)&&array_filter($activity['attackEnhancements']??[],static fn($effect)=>($effect['expiry']??'')==='combat-or-rest'))$endingTokens=onlineSceneTokensForLights($connection,$records,$pending,$effectSceneId);
        [$from,$to]=applicationInitiativeEffectClocks($change['current']['payload']??[],$change['payload']??[]);
        $activity['attackEnhancements'] = applicationAdvanceAttackEnhancements($activity['attackEnhancements'] ?? [],
            $effectSceneId,$from,$to,false,$endingTokens);
    }
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    if ($endedScenes !== []) {
        $activity['pendingDotResolutions']=array_values(array_filter($activity['pendingDotResolutions']??[],static fn($dot)=>!isset($endedScenes[(string)($dot['sceneId']??'')])));
        $guards = is_array($activity['nextAttackGuards'] ?? null) ? $activity['nextAttackGuards'] : [];
        $liveGuards = array_values(array_filter($guards, static fn(mixed $guard): bool =>
            is_array($guard) && !isset($endedScenes[(string) ($guard['sceneId'] ?? '')])));
        if ($liveGuards !== $guards) {
            $activity['nextAttackGuards'] = $liveGuards;
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        }
    }
    $remaining = [];$effectVisualMaps=[];
    foreach ($dots as $dot) {
        if (!is_array($dot)) continue;
        $manualHp = ($dot['manualHp'] ?? false) === true;
        $trackedBleeding = applicationIsImpactBleeding($dot) || applicationIsWeaponBleeding($dot);
        if (isset($endedScenes[(string) ($dot['sceneId'] ?? '')])) {
            $dot = applicationDamageOverTimeAfterCombat($dot);
            if ($dot === null) continue;
        }
        $keep = true;
        foreach ($turns as [$sceneId, $tokenId, $initiative, $manualTurn]) {
            if($manualTurn>0)$tokenId=(string)($dot['targetTokenId']??'');
            $sameCombat = ($dot['combatId'] ?? '') === ($initiative['combatId'] ?? '');
            $alreadyTicked = $manualTurn > 0 ? (int) ($dot['lastManualTurn'] ?? 0) >= $manualTurn
                : ($initiative['rewoundTurnSerial'] ?? null) === $initiative['turnSerial']
                    || (!$manualHp && !$trackedBleeding && ($dot['combatId'] ?? '') !== '' && !$sameCombat)
                    || ($sameCombat && ((int) ($dot['lastTurnSerial'] ?? 0) >= (int) $initiative['turnSerial']
                        || (int) ($dot['lastTargetRound'] ?? 0) >= (int) ($initiative['round'] ?? 1)));
            if (($dot['sceneId'] ?? '') !== $sceneId || ($dot['targetTokenId'] ?? '') !== $tokenId || $alreadyTicked) continue;
            $key = onlineTokenDomainKey($sceneId, $tokenId);
            $records = array_replace($records, applicationDomainRecords($connection, [$key]));
            $target = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
            $controllerId = onlineTokenControllerIdFromRecords($connection, $records, $target);
            $characterKey = 'character:' . (string) ($target['characterId'] ?? '');
            if ($trackedBleeding && unitUsesCharacterSheet($target) && !isset($records[$characterKey]) && !isset($pending[$characterKey])) {
                $records += applicationDomainRecords($connection, [$characterKey]);
            }
            $character = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
            if ($character !== []) $target = synchronizeOnlineCharacterToken($target, $character);
            if ($target === [] || onlineTokenIsDead($target, $controllerId !== '')
                || (!$manualHp && applicationIsBleedingImmuneObject($target) && applicationPeriodicDamageElement($dot) === 'bleeding')
                || ($trackedBleeding && applicationImpactBleedingTargetIdentity($target) !== ($dot['targetIdentity'] ?? ''))
                || (applicationEffectFamily($dot) === 'poison' && applicationHasEffectImmunity($target, $activity, $sceneId, 'poison'))) {
                $keep = false;
                break;
            }
            if (!validApplicationAbilityFormula($dot['formula'] ?? null)) { $keep = false; break; }
            if ($manualTurn > 0) $dot['lastManualTurn'] = $manualTurn;
            else {
                $dot['combatId'] = $initiative['combatId'] ?? '';
                $dot['lastTurnSerial'] = (int) $initiative['turnSerial'];
                $dot['lastTargetRound'] = (int) ($initiative['round'] ?? 1);
            }
            if ($manualHp) {
                $tick = onlineTickManualHpEffect($connection, $records, $pending, $identity, $dot, $target);
                if ($tick === null) { $keep = false; break; }
                $activity = $pending['activity']['payload'] ?? $activity;
                $activity['rolls'] = array_slice([$tick['roll'], ...($activity['rolls'] ?? [])], 0, 100);
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
                $dot['remainingTurns']--;
                $keep = $dot['remainingTurns'] > 0;
                break;
            }
            $resistanceTarget = applicationEnhancedResistanceTarget($target, onlineAttackEnhancementState($connection, $records, $pending, $sceneId), $sceneId);
            if (applicationElementalPeriodicDamageSuppressed($resistanceTarget, $dot)
                || ($trackedBleeding && applicationHasEffectImmunity($target, $activity, $sceneId, 'bleeding'))) {
                $dot['remainingTurns'] = max(0, (int) ($dot['remainingTurns'] ?? 0) - 1);
                $keep = $dot['remainingTurns'] > 0;
                break;
            }
            $rolled = onlineRollFormulaWithMode($dot['formula'], 'normal');
            $summary = onlineTypedDamageSummary(max(0, (int) $rolled['total']),
                $resistanceTarget,
                (string) ($dot['damageType'] ?? 'physical'), applicationPeriodicDamageElement($dot));
            $applied = 0; $healed = 0; $absorbed = 0; $health = [];
            if ($summary['finalDamage'] > 0) {
                $health = applyOnlineAttackDamage($connection, $records, $pending, $key, $target, $summary['finalDamage'], false, [...$summary,'damageType'=>$dot['damageType'] ?? 'physical','family'=>applicationEffectFamily($dot),'sourceItemKind'=>$dot['sourceItemKind']??''], false);
                $applied = (int) ($health['appliedDamage'] ?? 0);
                $healed = (int) ($health['appliedHealing'] ?? 0);
                $absorbed = (int) ($health['poisonConvertedDamage'] ?? 0);
                $updatedTarget = $pending[$key]['payload'] ?? $target;
                if ($applied > 0) onlineGainBleedingCharges($connection, $records, $pending, $sceneId, $updatedTarget, $applied);
            }
            $roll = onlineDamageRollPresentation(onlineRollEntry($identity, $rolled, 'DOT · ' . (string) ($dot['label'] ?? 'Effet'), (string) ($target['name'] ?? 'Cible')));
            if (isset($health['manaceptionCredit'])) $roll['manaceptionCredit'] = $health['manaceptionCredit'];
            $roll['damageMitigation'] = $absorbed > 0 ? [...$summary, 'finalDamage'=>$applied, 'appliedHealing'=>$healed] : $summary;
            if (($target['hidden'] ?? false) === true) { $roll['visibility'] = 'gm'; $roll['revealed'] = false; }
            $roll['mapEvent'] = ['kind' => $absorbed > 0 ? 'roll' : 'damage', 'applied' => $applied > 0, 'value' => $absorbed > 0 ? $healed : $applied,
                'label' => $absorbed > 0 ? 'Corps toxique' : (string) ($dot['label'] ?? 'DOT'), 'targetTokenId' => $tokenId, 'tokenId' => $tokenId,
                'targetName' => (string) ($target['name'] ?? 'Cible'), 'attackId' => (string) $dot['id'],
                'sourceTokenId' => $tokenId, 'anchorTokenId' => $tokenId,
                'sceneId' => $sceneId, 'layerId' => onlineTokenLayerId($target)];
            $activity = $pending['activity']['payload'] ?? $activity;
            if($applied>0&&!empty(applicationSpellVisualBindings()[$dot['sourceAbilityId']??'']['enhancementEvents']['periodic'])){
                if(!isset($effectVisualMaps[$sceneId])){$visualState=onlineDeviceSelectScene(onlineDeviceState($connection,$records,$pending),$sceneId);$effectVisualMaps[$sceneId]=$visualState['map'];}
                $spell=applicationTrustedEnhancementSpellVisual($dot,['phase'=>'periodic','map'=>$effectVisualMaps[$sceneId],'sceneId'=>$sceneId,'targetPoint'=>$target]);
                if($spell!==null){$clockKey=$manualTurn>0?'manual:'.$manualTurn:($initiative['combatId']??'').':turn:'.$initiative['turnSerial'];
                    appendApplicationAbilityCueEvent($activity,normalizeApplicationAbilityCompletionCue(['spell'=>$spell]),$sceneId,$spell['layerId'],$tokenId,$roll['visibility']??'public',
                        'cue-effect-'.substr(hash('sha256','periodic:'.$sceneId.':'.$tokenId.':'.$spell['presetId'].':'.$clockKey),0,32));}
            }
            $activity['rolls'] = array_slice([$roll, ...($activity['rolls'] ?? [])], 0, 100);
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            $dot['remainingTurns'] = max(0, (int) ($dot['remainingTurns'] ?? 0) - 1);
            if ($dot['remainingTurns'] === 0) $keep = false;
            break;
        }
        if ($keep) $remaining[] = $dot;
    }
    if ($remaining !== $dots) $activity['damageOverTime'] = $remaining;
    if ($endedScenes !== [] || $remaining !== $dots || isset($roll) || isset($liveGuards) && $liveGuards !== $guards)
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
}

function unlinkApplicationDeletedScenePassages(PDO $connection, array &$records, array &$pending, array $deleted): void
{
    $backlinks = [];
    foreach ($deleted as $sceneId=>$_deleted) {
        $scene = applicationDomainPayload($records,'scene:'.$sceneId);
        $map = $scene['combat']['map'] ?? applicationDomainPayload($records,'map:'.$sceneId);
        foreach ($map['passages'] ?? [] as $passage) {
            $target = $passage['destination'] ?? null;
            if (!is_array($target) || !passageId($target['sceneId'] ?? null) || !passageId($target['passageId'] ?? null)
                || !passageId($passage['id'] ?? null) || isset($deleted[$target['sceneId']])) continue;
            $backlinks[$target['sceneId']][$target['passageId']][$sceneId] = $passage['id'];
        }
    }
    if ($backlinks === []) return;
    $keys = [];
    foreach (array_keys($backlinks) as $sceneId) array_push($keys,'scene:'.$sceneId,'map:'.$sceneId);
    $records += applicationDomainRecords($connection,array_values(array_diff($keys,array_keys($records))));
    foreach ($backlinks as $sceneId=>$expected) {
        $sceneKey = 'scene:'.$sceneId;
        $mapKey = 'map:'.$sceneId;
        $scene = $pending[$sceneKey]['payload'] ?? applicationDomainPayload($records,$sceneKey);
        if ($scene === []) continue;
        $embedded = isset($scene['combat']['map']);
        $map = $embedded ? $scene['combat']['map'] : ($pending[$mapKey]['payload'] ?? applicationDomainPayload($records,$mapKey));
        $changed = false;
        foreach ($map['passages'] ?? [] as $index=>$passage) {
            $source = $passage['destination'] ?? [];
            $former = $expected[$passage['id'] ?? ''][$source['sceneId'] ?? ''] ?? null;
            if ($former === null || ($source['passageId'] ?? '') !== $former) continue;
            $map['passages'][$index] = [...$passage,'destination'=>null,'revision'=>$passage['revision']+1];
            $changed = true;
        }
        if (!$changed) continue;
        if ($embedded) {
            $scene['combat']['map'] = $map;
            queueOnlineDomainUpsert($pending,$records,$sceneKey,$scene);
        } else queueOnlineDomainUpsert($pending,$records,$mapKey,$map);
    }
}

function reconcileApplicationSceneDomains(PDO $connection, array &$records, array $pending): array
{
    $byKey = array_column($pending, null, 'key');
    $deleted = $written = [];
    foreach ($byKey as $key => $change) {
        $parts = explode(':', $key, 3);
        if ($parts[0] === 'scene' && $change['operation'] === 'delete') $deleted[$parts[1]] = true;
        if ($change['operation'] === 'upsert' && in_array($parts[0], ['map','initiative','token-index','token','presentation'], true)) {
            $written[$parts[1]] = true;
        }
    }
    $sceneKeys = array_map(static fn($id): string => 'scene:' . $id, array_keys($written));
    $records += applicationDomainRecords($connection, array_values(array_diff($sceneKeys, array_keys($records))));
    foreach ($sceneKeys as $key) {
        if (($byKey[$key]['operation'] ?? '') === 'delete' || (!isset($records[$key]) && !isset($byKey[$key]))) {
            rejectOnlineCommand($connection,409,'Cette scène a changé ou a été supprimée.','scene_domain_missing');
        }
    }
    if ($deleted === []) return $pending;

    $refs = ['table','scene-index','devices','items'];
    foreach (array_keys($deleted) as $id) array_push($refs, 'map:'.$id, 'initiative:'.$id, 'presentation:'.$id, 'token-index:'.$id);
    $records += applicationDomainRecords($connection, array_values(array_diff($refs, array_keys($records))));
    $table = $byKey['table']['payload'] ?? applicationDomainPayload($records,'table');
    $sceneIndex = $byKey['scene-index']['payload'] ?? applicationDomainPayload($records,'scene-index');
    foreach (array_keys($deleted) as $id) {
        $id = (string) $id;
        $indexKey = 'token-index:' . $id;
        $tokenIndex = applicationDomainPayload($records,$indexKey);
        if (($table['activeSceneId'] ?? null) === $id || in_array($id,$sceneIndex['order'] ?? [],true)
            || (!empty($tokenIndex['order']) && ($byKey[$indexKey]['operation'] ?? '') !== 'delete')) {
            rejectOnlineCommand($connection,409,'La scène ou ses pions ont changé. Rouvrez sa suppression.','scene_removal_conflict');
        }
        $tokens = applicationDomainRecordsByPrefix($connection, 'token:' . $id . ':');
        $records += $tokens;
        foreach ([...array_keys($tokens), 'map:'.$id, 'initiative:'.$id, 'presentation:'.$id, $indexKey] as $key) {
            queueOnlineDomainDelete($byKey,$records,$key);
        }
    }
    unlinkApplicationDeletedScenePassages($connection,$records,$byKey,$deleted);
    $items = applicationDomainPayload($records,'items');
    if (!empty($items['pendingUses'])) {
        $remaining = array_values(array_filter($items['pendingUses'],static fn(array $use): bool => !isset($deleted[$use['sceneId'] ?? ''])));
        if ($remaining !== $items['pendingUses']) {
            $items['pendingUses'] = $remaining;
            queueOnlineDomainUpsert($byKey,$records,'items',$items);
        }
    }
    $devices=$byKey['devices']['payload']??applicationDomainPayload($records,'devices');
    $deviceClockChanged=false;
    foreach (['manualTurns','elementalSaveTurns','poisonSaveTurns'] as $clockKey) {
        if (empty($devices[$clockKey])) continue;
        $remaining=array_diff_key($devices[$clockKey],$deleted);
        if ($remaining===$devices[$clockKey]) continue;
        if ($remaining===[]) unset($devices[$clockKey]);
        else $devices[$clockKey]=$remaining;
        $deviceClockChanged=true;
    }
    if($deviceClockChanged) queueOnlineDomainUpsert($byKey,$records,'devices',$devices);
    return array_values($byKey);
}

function patchApplicationDomains(PDO $connection): never
{
    $identity = requireGmIdentity($connection);
    ensureDomainStoreInitialized($connection);
    $body = readJsonBody(16 * 1024 * 1024);
    if ((int) ($body['stateSchemaVersion'] ?? 0) !== XAR_SESSION_SCHEMA_VERSION
        || (int) ($body['domainSchemaVersion'] ?? 0) !== XAR_DOMAIN_SCHEMA_VERSION) {
        sendError(409, 'Le contrat de données de cette application est incompatible.', 'domain_schema_mismatch');
    }
    $changes = $body['changes'] ?? null;
    if (!is_array($changes) || $changes === [] || count($changes) > XAR_DOMAIN_MAXIMUM_CHANGES) {
        sendError(400, 'Liste de changements de domaines invalide.', 'invalid_domain_changes');
    }
    $keys = [];
    $seen = [];
    $deletedCharacterIds = [];
    foreach ($changes as $change) {
        if (!is_array($change)) {
            sendError(400, 'Changement de domaine invalide.', 'invalid_domain_change');
        }
        $key = trim((string) ($change['key'] ?? ''));
        if (!validApplicationDomainKey($key) || isset($seen[$key])) {
            sendError(400, 'Clé de domaine invalide ou dupliquée.', 'invalid_domain_key');
        }
        if ($key === 'items') sendError(403, 'Les objets se modifient uniquement par leurs actions.', 'readonly_items_domain');
        if ($key === 'devices') sendError(403, 'Les dispositifs se modifient uniquement par leurs actions.', 'readonly_devices_domain');
        if ($key === 'luck') {
            sendError(403, 'Le calculateur de chance est alimenté uniquement par les jets autoritatifs.', 'readonly_luck_domain');
        }
        $operation = $change['operation'] ?? 'upsert';
        if (!validApplicationDomainOperation($operation)) {
            sendError(400, 'Opération de domaine invalide.', 'invalid_domain_operation');
        }
        $seen[$key] = true;
        $keys[] = $key;
        if ($operation === 'delete' && str_starts_with($key, 'character:')) {
            $deletedCharacterIds[] = substr($key, strlen('character:'));
        }
    }
    $connection->beginTransaction();
    try {
        $clock = domainClockRecord($connection, true);
        $records = applicationDomainRecords($connection, $keys);
        $pending = [];
        $conflicts = [];
        foreach ($changes as $change) {
            $key = trim((string) ($change['key'] ?? ''));
            $operation = (string) ($change['operation'] ?? 'upsert');
            $current = $records[$key] ?? null;
            $payload = $change['payload'] ?? null;
            if ($key === 'activity' && $operation === 'upsert') {
                $payload = applicationProtectPrivateResourceReceipts($connection, $payload, $current['payload'] ?? []);
                $payload = applicationProtectPrivateDirectAttackReceipts($connection, $payload, $current['payload'] ?? []);
            }
            $expected = max(0, (int) ($change['expectedRevision'] ?? 0));
            $currentRevision = (int) ($current['revision'] ?? 0);
            try {
                $prepared = $operation === 'upsert'
                    ? prepareApplicationDomainUpsert($key, $payload, $current, true)
                    : prepareApplicationDomainDelete($key, $current);
            } catch (ApplicationFixedStructurePlacementException $error) {
                if ($expected === $currentRevision) {
                    rejectOnlineCommand($connection,409,$error->getMessage(),'fixed_structure_position_locked');
                }
                $conflicts[] = ['key' => $key, 'expectedRevision' => $expected, 'currentRevision' => $currentRevision];
                continue;
            }
            if ($prepared === null) {
                continue;
            }
            if ($expected !== $currentRevision) {
                $conflicts[] = ['key' => $key, 'expectedRevision' => $expected, 'currentRevision' => $currentRevision];
                continue;
            }
            $pending[] = $prepared;
        }
        applicationFilterPendingFixedInitiative($connection,$pending);
        if ($conflicts !== []) {
            $connection->rollBack();
            sendJson(409, [
                'ok' => false,
                'error' => 'Un autre MJ a modifié un des domaines concernés.',
                'code' => 'domain_revision_conflict',
                'revision' => $clock['globalRevision'],
                'conflicts' => $conflicts,
            ]);
        }
        $pending = reconcileApplicationSceneDomains($connection, $records, $pending);
        $pending = prepareOnlineSceneTokenChanges($connection, $records, $pending);
        if ($deletedCharacterIds !== []) {
            $records = array_replace($records, applicationDomainRecords($connection, ['luck']));
            $currentLuck = $records['luck'] ?? null;
            $luck = applicationDomainPayload($records, 'luck', ['characters' => []]);
            $statistics = normalizeApplicationLuckStatistics($luck['characters'] ?? []);
            $luckChanged = false;
            foreach ($deletedCharacterIds as $characterId) {
                if (!array_key_exists($characterId, $statistics)) continue;
                unset($statistics[$characterId]);
                $luckChanged = true;
            }
            if ($luckChanged) {
                $luck['characters'] = $statistics;
                $preparedLuck = prepareApplicationDomainUpsert('luck', $luck, $currentLuck);
                if ($preparedLuck !== null) $pending[] = $preparedLuck;
            }
        }
        $pendingByKey = [];
        $mountedScenes = [];
        foreach ($pending as $entry) {
            $pendingByKey[$entry['key']] = $entry;
            if (str_starts_with((string) $entry['key'], 'token:')) {
                $segments = explode(':', (string) $entry['key'], 3);
                if (count($segments) === 3) $mountedScenes[$segments[1]] = true;
            }
        }
        reconcileApplicationMountedTokenDomains($connection, $records, $pendingByKey, array_keys($mountedScenes));
        onlinePruneDeadInitiative($connection, $records, $pendingByKey);
        if (onlineAdvanceIrradiationOnChanges($connection, $records, $pendingByKey, $identity)) {
            onlinePruneDeadInitiative($connection, $records, $pendingByKey, false);
        }
        applyApplicationDamageOverTimeOnTurn($connection, $records, $pendingByKey, $identity);
        $pending = array_values($pendingByKey);
        $pending = onlineAdvanceDevicesOnChanges($connection, $records, $pending, $identity);
        $pendingByKey = array_column($pending, null, 'key');
        $endedByDeath = onlinePruneDeadInitiative($connection, $records, $pendingByKey, false);
        onlineFinishPrunedCombat($connection, $records, $pendingByKey, $identity, $endedByDeath);
        $pending = array_values($pendingByKey);
        $pending = applicationCancelAttacksForDeletedTokens($connection, $pending);
        if ($pending === []) {
            $connection->commit();
            sendJson(200, ['ok' => true, 'revision' => $clock['globalRevision'], 'domains' => []]);
        }
        $revision = persistDomainChangesInTransaction($connection, $identity, $clock, $pending);
        $responseDomains = array_map(static fn (array $entry): array => [
            'key' => $entry['key'],
            'revision' => (int) ($entry['current']['revision'] ?? 0) + 1,
            'operation' => $entry['operation'],
        ], $pending);
        $connection->commit();
        cleanupApplicationDomainHistory($connection);
        sendJson(200, ['ok' => true, 'revision' => $revision, 'domains' => $responseDomains]);
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function reconcileApplicationMountedTokenDomains(PDO $connection, array &$records, array &$pending, array $sceneIds): void
{
    foreach ($sceneIds as $sceneId) {
        $prefix = 'token:' . (string) $sceneId . ':';
        if (!validApplicationDomainKey('scene:' . (string) $sceneId)) continue;
        if (($pending['scene:' . $sceneId]['operation'] ?? '') === 'delete') continue;
        $records = onlineSceneTokenRecords($connection,$sceneId,$records);
        $tokens = [];
        foreach ($records as $key => $record) {
            if (str_starts_with((string) $key, $prefix)) $tokens[$key] = applicationDomainPayload($records, $key);
        }
        foreach ($pending as $key => $entry) {
            if (!str_starts_with((string) $key, $prefix)) continue;
            if (($entry['operation'] ?? '') === 'delete') unset($tokens[$key]);
            elseif (is_array($entry['payload'] ?? null)) $tokens[$key] = $entry['payload'];
        }
        foreach ($tokens as $key => $rider) {
            if (!is_array($rider) || empty($rider['mountedOnTokenId'])) continue;
            $mountKey = $prefix . (string) $rider['mountedOnTokenId'];
            $mount = $tokens[$mountKey] ?? null;
            $next = $rider;
            if (!is_array($mount) || $mountKey === $key) {
                $next['mountedOnTokenId'] = null;
                $next['mountedAt'] = 0;
            } elseif ((float) ($rider['x'] ?? 50) !== (float) ($mount['x'] ?? 50)
                || (float) ($rider['y'] ?? 50) !== (float) ($mount['y'] ?? 50)
                || (string) ($rider['layerId'] ?? 'ground') !== (string) ($mount['layerId'] ?? 'ground')) {
                $next['x'] = $mount['x'] ?? 50;
                $next['y'] = $mount['y'] ?? 50;
                if (($rider['layerId']??'ground')!==($mount['layerId']??'ground')) {
                    $mapKey='map:'.$sceneId;
                    if (!isset($records[$mapKey])) $records=array_replace($records,applicationDomainRecords($connection,[$mapKey]));
                    $map=$pending[$mapKey]['payload']??applicationDomainPayload($records,$mapKey);
                    $next=applicationScaleUnitForMap($next,$map,$mount['layerId']??'ground');
                }
                $next['layerId'] = $mount['layerId'] ?? 'ground';
                $next['_movedAt'] = (int) floor(microtime(true) * 1000);
            }
            if ($next === $rider) continue;
            $next = preserveApplicationAbilityExtensions($key, $next, applicationDomainPayload($records, $key));
            $prepared = prepareApplicationDomainUpsert($key, $next, $records[$key] ?? null);
            if ($prepared !== null) $pending[$key] = $prepared;
        }
    }
}

function cleanupApplicationDomainHistory(PDO $connection): void
{
    $lockName = 'xar-regie-domain-cleanup';
    try {
        // Every committed write advances the bounded cleanup. A random gate
        // left expired JSON snapshots accumulating faster than they were removed.
        if ($connection->inTransaction() || !acquireMaintenanceLock($connection, $lockName)) {
            return;
        }
        try {
            $connection->exec(
                'DELETE FROM application_domain_changes WHERE global_revision < '
                . '(SELECT cutoff FROM (SELECT GREATEST(0, global_revision - 2000) AS cutoff '
                . 'FROM application_domain_clock WHERE singleton_id = 1) AS retained) '
                . 'ORDER BY global_revision, domain_key LIMIT ' . XAR_DOMAIN_MAINTENANCE_BATCH_SIZE
            );
            $connection->exec(
                'DELETE FROM application_domain_history '
                . 'WHERE created_at < DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 30 DAY) '
                . 'ORDER BY created_at, history_id LIMIT ' . XAR_DOMAIN_MAINTENANCE_BATCH_SIZE
            );
            applicationPruneResourceReceiptLedger($connection, applicationResourceReceiptClock());
            applicationPruneDirectAttackLedger($connection, applicationResourceReceiptClock());
            // Keep the existing cadence of the separate physical-media sweep.
            if (random_int(1, 25) === 1) cleanupExpiredMediaRetention($connection);
        } finally {
            releaseMaintenanceLock($connection, $lockName);
        }
    } catch (Throwable $error) {
        error_log('[xar-regie-api] domain history cleanup failed: ' . get_class($error));
    }
}

function listApplicationDomainHistory(PDO $connection, bool $headOnly = false): never
{
    requireAdministratorIdentity($connection);
    ensureDomainStoreInitialized($connection);
    $key = trim((string) ($_GET['key'] ?? ''));
    if (!validApplicationDomainKey($key)) {
        sendError(400, 'Clé de domaine invalide.', 'invalid_domain_key');
    }
    $statement = $connection->prepare(
        'SELECT history_id, domain_revision, global_revision, operation, payload, created_at '
        . 'FROM application_domain_history WHERE domain_key = :domain_key ORDER BY history_id DESC LIMIT 25'
    );
    $statement->execute([':domain_key' => $key]);
    $entries = array_map(static fn (array $entry): array => [
        'historyId' => (int) $entry['history_id'],
        'domainRevision' => (int) $entry['domain_revision'],
        'globalRevision' => (int) $entry['global_revision'],
        'operation' => (string) $entry['operation'],
        'payload' => $key === 'activity' && is_array($history = jsonColumn($entry['payload'] ?? null))
            ? applicationCompatiblePrayerActivity($history) : jsonColumn($entry['payload'] ?? null),
        'createdAt' => (string) $entry['created_at'],
    ], $statement->fetchAll());
    sendJson(200, ['ok' => true, 'key' => $key, 'history' => $entries], $headOnly);
}

function restoreApplicationDomainHistory(PDO $connection): never
{
    $identity = requireAdministratorIdentity($connection);
    ensureDomainStoreInitialized($connection);
    $body = readJsonBody(16 * 1024);
    $key = trim((string) ($body['key'] ?? ''));
    $historyId = max(0, (int) ($body['historyId'] ?? 0));
    $expectedRevision = max(0, (int) ($body['expectedRevision'] ?? 0));
    if (!validApplicationDomainKey($key) || $historyId <= 0) {
        sendError(400, 'Révision historique invalide.', 'invalid_domain_history');
    }
    if ($key === 'luck') {
        sendError(403, 'Le calculateur de chance ne peut pas être restauré manuellement.', 'readonly_luck_domain');
    }
    $connection->beginTransaction();
    try {
        $clock = domainClockRecord($connection, true);
        $records = applicationDomainRecords($connection, [$key]);
        $current = $records[$key] ?? null;
        $currentRevision = (int) ($current['revision'] ?? 0);
        if ($expectedRevision !== $currentRevision) {
            $connection->rollBack();
            sendJson(409, [
                'ok' => false,
                'error' => 'Le domaine a changé depuis l’ouverture de son historique.',
                'code' => 'domain_revision_conflict',
                'revision' => $clock['globalRevision'],
                'conflicts' => [[
                    'key' => $key,
                    'expectedRevision' => $expectedRevision,
                    'currentRevision' => $currentRevision,
                ]],
            ]);
        }
        $select = $connection->prepare(
            'SELECT payload FROM application_domain_history '
            . 'WHERE history_id = :history_id AND domain_key = :domain_key LIMIT 1 FOR UPDATE'
        );
        $select->execute([':history_id' => $historyId, ':domain_key' => $key]);
        $record = $select->fetch();
        if (!is_array($record)) {
            $connection->rollBack();
            sendError(404, 'Cette révision historique n’existe plus.', 'domain_history_missing');
        }
        $payload = jsonColumn($record['payload'] ?? null);
        if ($key === 'table') {
            $payload['strategyBreak'] = normalizeApplicationStrategyBreak($current['payload']['strategyBreak'] ?? null);
            $payload['tableTokens'] = normalizeApplicationTableTokens($current['payload']['tableTokens'] ?? null);
            $payload['chrono'] = normalizeApplicationChrono($current['payload']['chrono'] ?? null);
        }
        if ($key === 'activity') {
            $payload = applicationProtectPrivateResourceReceipts($connection, $payload, $current['payload'] ?? []);
            $payload = applicationProtectPrivateDirectAttackReceipts($connection, $payload, $current['payload'] ?? []);
            $payload = preserveApplicationPendingAbilityValidation($payload, $current['payload'] ?? []);
            $payload = preserveApplicationAbilityExtensions($key, $payload, $current['payload'] ?? []);
        }
        if(str_starts_with($key,'map:'))$payload=preserveApplicationMapTimeWeather($payload,$current['payload']??[]);
        if (str_starts_with($key, 'map:')) $payload = preserveApplicationMapAnimation($payload, $current['payload'] ?? []);
        if (str_starts_with($key, 'token:')) $payload = preserveApplicationTokenPrivateState($payload, $current['payload'] ?? []);
        if (str_starts_with($key, 'character:')) $payload = preserveApplicationPrayerCharges($payload, $current['payload'] ?? []);
        if (str_starts_with($key, 'token:') && applicationIsObstacleDoor($payload) && applicationIsObstacleDoor($current['payload'] ?? [])) {
            $reference = $current['payload']['terrainBarrier']['referenceGridSize'] ?? null;
            if (applicationValidDoorReferenceGridSize($reference)) $payload['terrainBarrier']['referenceGridSize'] = $reference;
        }
        $payload = validatedDomainPayload($key, $payload);
        $pending = [['key' => $key, 'operation' => 'upsert', 'payload' => $payload, 'current' => $current]];
        if (str_starts_with($key, 'map:')) $pending = prepareOnlineSceneTokenChanges($connection, $records, $pending);
        $revision = persistDomainChangesInTransaction($connection, $identity, $clock, $pending);
        $domainRevision = $currentRevision + 1;
        $connection->commit();
        cleanupApplicationDomainHistory($connection);
        sendJson(200, [
            'ok' => true,
            'revision' => $revision,
            'domains' => [[
                'key' => $key,
                'revision' => $domainRevision,
                'operation' => 'upsert',
            ]],
        ]);
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function handleDomainRoute(PDO $connection, string $route, string $method, bool $headOnly): bool
{
    if ($route === '/api/v1/state/domains') {
        if ($method === 'GET' || $method === 'HEAD') {
            readApplicationDomains($connection, $headOnly);
        }
        if ($method === 'PATCH') {
            patchApplicationDomains($connection);
        }
        requireMethod($method, ['GET', 'HEAD', 'PATCH']);
    }
    if ($route === '/api/v1/state/domains/history') {
        requireMethod($method, ['GET', 'HEAD']);
        listApplicationDomainHistory($connection, $headOnly);
    }
    if ($route === '/api/v1/state/domains/history/restore') {
        requireMethod($method, ['POST']);
        restoreApplicationDomainHistory($connection);
    }
    return false;
}
