<?php
declare(strict_types=1);

const XAR_BLOOD_ASSIMILATION_ABILITY_ID = 'ability-arvin-blood-assimilation';
const XAR_BLOOD_ASSIMILATION_CHARACTER_ID = 'character-_YwcFjUB3yk_59Y7';

function applicationIsBloodAssimilationEnhancement(array $effect): bool
{
    return ($effect['abilityId'] ?? null) === XAR_BLOOD_ASSIMILATION_ABILITY_ID && ($effect['mode'] ?? null) === 'stats';
}

function applicationPauseBloodAssimilation(array $effect): ?array
{
    return applicationIsBloodAssimilationEnhancement($effect) && ($effect['remainingTurns'] ?? 0) > 0
        ? [...$effect, 'combatId'=>'', 'lastTurnSerial'=>0, 'lastTargetRound'=>0] : null;
}

function applicationBloodAssimilationStat(mixed $type, mixed $statId): ?string
{
    $allowed = match ($type) {
        'humanoid' => ['intelligence', 'dexterity', 'spirit'],
        'animal' => ['force', 'agility', 'instinct'],
        default => [],
    };
    foreach ($allowed as $stat) if ($statId === 'character-stat-' . $stat) return $stat;
    return null;
}

function onlineDeactivateBloodAssimilation(
    PDO $connection, array &$records, array &$pending, array $identity, array $arguments, array $source,
    array $activity, array $initiative, string $sceneId, string $signature
): array {
    $effectId = $arguments['bloodAssimilationEffectId'] ?? null;
    if (!validApplicationDomainIdentifier($effectId, 120)) {
        rejectOnlineCommand($connection, 400, 'Indiquez le bonus d’Assimilation sanguine à désactiver.', 'blood_assimilation_effect_invalid');
    }
    if (($initiative['active'] ?? false) === true) {
        rejectOnlineCommand($connection, 409, 'L’Assimilation sanguine se désactive manuellement hors combat.', 'blood_assimilation_in_combat');
    }
    $effects = $activity['attackEnhancements'] ?? [];
    $index = findEntryIndex($effects, $effectId);
    $effect = $index >= 0 ? $effects[$index] : [];
    if (!applicationIsBloodAssimilationEnhancement($effect) || ($effect['sceneId'] ?? null) !== $sceneId
        || ($effect['holder'] ?? null) !== applicationEnhancementHolder($source)) {
        rejectOnlineCommand($connection, 409, 'Ce bonus d’Assimilation sanguine n’est plus actif sur cette unité.', 'blood_assimilation_effect_missing');
    }

    array_splice($effects, $index, 1);
    $activity['attackEnhancements'] = $effects;
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
        'kind'=>'effect-remove', 'characterName'=>$source['name'] ?? 'Arvin', 'summary'=>'Désactive Assimilation sanguine',
    ]);
    return onlineStoreAbilityReceipt($records, $pending, $arguments['requestId'], $identity['id'], $signature,
        ['effect'=>'healing', 'appliedDelta'=>0, 'bloodAssimilationDeactivated'=>true, 'effectId'=>$effectId], $action['id']);
}
