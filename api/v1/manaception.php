<?php
declare(strict_types=1);
require_once __DIR__.'/damage-guard.php';
require_once __DIR__.'/unit-authority.php';

const XAR_STATION_MANA_MAX = 1000000000;

function applicationDamageHasManaception(?array $basis): bool
{
    return isset($basis['armorWithoutManaception'])
        || is_array($basis['components'] ?? null) && array_column($basis['components'], 'armorWithoutManaception') !== [];
}

function applicationManaceptionDamageCounterfactual(int $damage, ?array $basis): ?array
{
    if (!applicationDamageHasManaception($basis)) return null;
    $parts = applicationGuardDamageParts($damage, $basis);
    foreach ($parts as &$part) {
        if (!isset($part['armorWithoutManaception'])) continue;
        $part['armorPercent'] = $part['armorWithoutManaception'];
        $amount = onlineAttackDamageSummary($part['rawDamage'], $part['armorPercent'])['finalDamage'];
        if (isset($part['elementalResistancePercent']))
            $amount = applicationReduceElementalDamage($amount, $part['elementalResistancePercent']);
        if (!empty($part['mixtureVulnerable'])) $part['baseDamageBeforeMixture'] = $amount;
        $part['finalDamage'] = applicationApplyMixtureVulnerability($amount, $part);
    }
    unset($part);
    return [...$basis, 'components'=>$parts,'finalDamage'=>array_sum(array_column($parts,'finalDamage'))];
}

function applicationManaceptionStationIndex(array $store, string $unitId): ?int
{
    foreach ($store['devices'] ?? [] as $index => $device) {
        if (($device['definition']['kind'] ?? '') !== 'battery' || ($device['creatorCharacterId'] ?? '') !== $unitId
            || ($device['ownerUnitId'] ?? $unitId) !== $unitId) continue;
        if (in_array($device['status'] ?? '', ['active','packed','inventory'], true)
            || ($device['status'] ?? '') === 'detached' && ($device['detachedStatus'] ?? '') === 'active') return $index;
    }
    return null;
}

function applicationManaceptionCredit(array &$store, array $token, int $absorbed): ?array
{
    $unitId = unitIdForToken($token);
    if ($absorbed <= 0 || $unitId === '') return null;
    $index = applicationManaceptionStationIndex($store, $unitId);
    if ($index !== null) {
        $device = &$store['devices'][$index];
        $previous = $device['mana'] ?? 0;
        $current = min(XAR_STATION_MANA_MAX, $previous + $absorbed);
        if ($current <= $previous) return null;
        $device['mana'] = $current;
        $device['revision']++;
        return ['unitId'=>$unitId, 'deviceId'=>$device['id'], 'amount'=>$current - $previous];
    }
    $previous = $store['pendingStationMana'][$unitId] ?? 0;
    $current = min(XAR_STATION_MANA_MAX, $previous + $absorbed);
    if ($current <= $previous) return null;
    $store['pendingStationMana'][$unitId] = $current;
    return ['unitId'=>$unitId, 'amount'=>$current - $previous];
}
