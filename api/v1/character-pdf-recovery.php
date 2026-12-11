<?php

declare(strict_types=1);

function rejectCharacterPdfRecovery(int $status, string $code): never
{
    $message = match ($code) {
        'character_resources_changed' => 'La fiche ou le combat a changé. Actualisez l’aperçu.',
        'character_recovery_gm_required' => 'Seul le MJ peut recharger une capacité ou augmenter un stock.',
        'character_resource_import_out_of_bounds' => 'Une valeur dépasse les limites de la fiche.',
        'character_recovery_ability_unavailable' => 'Cette capacité n’a plus de recharge à modifier dans cette scène.',
        'character_recovery_fixed_armor' => 'La valeur d’armure est fixée par sa catégorie actuelle.',
        'timer_limit' => 'La table a atteint sa limite de recharges.',
        default => 'La reprise contient des valeurs ou des champs invalides.',
    };
    throw new CharacterResourceImportError($status, $code, $message);
}

function characterPdfRecoveryUsesScene(mixed $recovery): bool
{
    foreach (is_array($recovery['values'] ?? null) ? array_keys($recovery['values']) : [] as $field) {
        if (is_string($field) && str_starts_with($field, 'ability.') && str_ends_with($field, '.ready')) return true;
    }
    return false;
}

function characterPdfRecoveryNumber(mixed $value): int|float|null
{
    return is_numeric($value) && is_finite((float) $value) ? 0 + $value : null;
}

function characterPdfRecoveryMatchTimer(array $timer, array $character, array $ability): bool
{
    return ($timer['characterId'] ?? '') === $character['id'] && ($timer['abilityId'] ?? '') === $ability['id'];
}

/** @return bool|null null for spells with no applicable recharge in this scene. */
function characterPdfRecoveryAbilityState(array $character, array $ability, string $scene, array $initiative, array $timers): ?bool
{
    $usesRest = in_array($ability['restRecharge'] ?? '', ['short', 'long'], true);
    $active = ($initiative['active'] ?? false) === true;
    $combatId = $active ? ($initiative['combatId'] ?? '') : '';
    $usesCombat = $active && ((int) ($ability['cooldownRounds'] ?? 0) > 0
        || $combatId !== '' && (int) ($ability['usesPerCombat'] ?? 0) > 0);
    if (!$usesRest && !$usesCombat) return null;

    $used = array_sum(applicationAbilityRestUsesByScene($timers, $ability['id'], ['characterId' => $character['id'], 'tokenId' => ''], $scene));
    $quota = max(1, (int) ($ability['usesPerRest'] ?? 1));
    $cost = max(1, min(100, (int) ($ability['restUseCost'] ?? 1)));
    if ($usesRest && isset($ability['restUseCost']) && $used + $cost > $quota) return false;
    $round = max(1, (int) ($initiative['round'] ?? 1));
    $turn = applicationAbilityTurnKey($initiative);
    $reusable = false;
    foreach ($timers as $timer) {
        if (!characterPdfRecoveryMatchTimer($timer, $character, $ability) || ($timer['sceneId'] ?? '') !== $scene) continue;
        $combatLimit = (int) ($ability['usesPerCombat'] ?? 0);
        if ($combatId !== '' && ($timer['combatId'] ?? '') === $combatId && $combatLimit > 0
            && (int) ($timer['combatUseCount'] ?? 0) >= $combatLimit) return false;
        if ($turn !== '' && ($timer['turnKey'] ?? '') === $turn && ($timer['reusableInTurn'] ?? false) === true) {
            $reusable = true;
            continue;
        }
        if ($active && ($timer['cooldownActive'] ?? true) !== false && (int) ($timer['readyRound'] ?? 1) > $round) return false;
    }
    return $reusable || !$usesRest || $used < $quota;
}

function characterPdfRecoveryTimerState(array $character, array $ability, string $scene, array $initiative, array $timers, bool $ready): array
{
    $rest = in_array($ability['restRecharge'] ?? '', ['short', 'long'], true) ? $ability['restRecharge'] : 'none';
    $active = ($initiative['active'] ?? false) === true;
    $round = max(1, (int) ($initiative['round'] ?? 1));
    $combatId = $active ? ($initiative['combatId'] ?? '') : '';
    $now = gmdate('c');
    if ($ready) {
        foreach ($timers as &$timer) {
            if (!characterPdfRecoveryMatchTimer($timer, $character, $ability)) continue;
            $local = ($timer['sceneId'] ?? '') === $scene;
            if ($rest !== 'none' && in_array($timer['restRecharge'] ?? '', ['short', 'long'], true)) $timer['restUseCount'] = 0;
            if ($local && $active) {
                $timer['cooldown'] = 0;
                $timer['cooldownActive'] = false;
                $timer['readyRound'] = $round;
                if ($combatId !== '' && ($timer['combatId'] ?? '') === $combatId) $timer['combatUseCount'] = 0;
            }
            $timer['updatedAt'] = $now;
        }
        unset($timer);
        return $timers;
    }
    $match = null;
    foreach ($timers as $index => $timer) {
        if (($timer['sceneId'] ?? '') === $scene && characterPdfRecoveryMatchTimer($timer, $character, $ability)) {
            $match = $index;
            break;
        }
    }
    if ($match === null && count($timers) >= 300) rejectCharacterPdfRecovery(409, 'timer_limit');
    $old = $match === null ? [] : $timers[$match];
    $quota = max(1, (int) ($ability['usesPerRest'] ?? 1));
    $usesByScene = applicationAbilityRestUsesByScene($timers, $ability['id'], ['characterId' => $character['id'], 'tokenId' => ''], $scene);
    $elsewhere = array_sum($usesByScene) - ($usesByScene[$scene] ?? 0);
    $combatLimit = $combatId !== '' ? max(0, (int) ($ability['usesPerCombat'] ?? 0)) : 0;
    $cooldown = applicationEffectiveRoundCooldown($ability, $initiative);
    $timer = [
        ...$old, 'id' => $old['id'] ?? 'timer-' . randomToken(9), 'sceneId' => $scene, 'abilityId' => $ability['id'],
        'characterId' => $character['id'], 'tokenId' => '', 'label' => $ability['name'] ?? 'Capacité',
        'cooldown' => $cooldown, 'cooldownActive' => $cooldown > 0, 'usedRound' => $round, 'readyRound' => $round + $cooldown,
        'combatId' => $combatId, 'combatUseLimit' => $combatLimit, 'combatUseCount' => $combatLimit,
        'restRecharge' => $rest, 'restUseLimit' => $quota, 'restUseCount' => $rest === 'none' ? 0 : max(0, $quota - $elsewhere),
        'reusableInTurn' => false, 'ownerLabel' => $character['name'], 'ownerPlayerId' => $character['ownerPlayerId'] ?? '',
        'visibility' => 'private', 'createdAt' => $old['createdAt'] ?? $now, 'updatedAt' => $now,
    ];
    if ($match === null) array_unshift($timers, $timer);
    else $timers[$match] = $timer;
    return $timers;
}

function recoverApplicationCharacterFromPdf(array $character, array $arguments, ?array $scene, array $timers, bool $gm): array
{
    $recovery = $arguments['recovery'] ?? null;
    $patch = $arguments['patch'] ?? null;
    $base = array_key_exists('expectedResources', $arguments);
    if (!is_array($recovery) || array_diff(array_keys($recovery), ['values', 'expected', 'context'])
        || !is_array($recovery['values'] ?? null) || !is_array($recovery['expected'] ?? null)
        || array_key_exists('patch', $arguments) !== $base) rejectCharacterPdfRecovery(400, 'invalid_character_recovery');
    $values = $recovery['values'];
    $expected = $recovery['expected'];
    if (count($values) > 200 || count($values) !== count($expected) || array_diff_key($values, $expected)
        || $values === [] && !$base) rejectCharacterPdfRecovery(400, 'invalid_character_recovery');

    $fields = [
        'resource.maxHp' => ['resources', 'maxHp'], 'resource.maxMana' => ['resources', 'maxMana'],
        'resource.mentalResistance' => ['resources', 'mentalResistance'], 'resource.mentalResistanceMax' => ['resources', 'mentalResistanceMax'],
        'armor' => ['armor'], 'magicArmor' => ['magicArmor'], 'initiativeBonus' => ['initiativeBonus'],
        'hitThreshold' => ['hitThreshold'], 'visionDistance' => ['visionDistance'],
        'stock.specialSuccess' => ['specialSuccessStock'], 'stock.advantage' => ['personalAdvantageStock'],
    ];
    foreach (array_keys(applicationStatLabels()) as $key) $fields['stat.' . $key] = ['stats', $key];
    $next = $character;
    $changed = [];
    foreach ($values as $field => $value) {
        if (!is_string($field)) rejectCharacterPdfRecovery(400, 'invalid_character_recovery');
        if (!isset($fields[$field])) {
            if (!str_starts_with($field, 'ability.') || !str_ends_with($field, '.ready') || !is_bool($value) || !is_bool($expected[$field])) {
                rejectCharacterPdfRecovery(400, 'invalid_character_recovery');
            }
            $id = substr($field, 8, -6);
            $ability = null;
            foreach ($character['abilities'] ?? [] as $row) {
                if (($row['id'] ?? '') === $id) { $ability = $row; break; }
            }
            $current = $ability !== null && $scene !== null ? characterPdfRecoveryAbilityState($character, $ability, $scene['id'], $scene['initiative'], $timers) : null;
            if ($current === null) rejectCharacterPdfRecovery(422, 'character_recovery_ability_unavailable');
            if ($expected[$field] !== $current) rejectCharacterPdfRecovery(409, 'character_resources_changed');
            if ($value === $current) continue;
            if ($value && !$gm) rejectCharacterPdfRecovery(403, 'character_recovery_gm_required');
            $timers = characterPdfRecoveryTimerState($character, $ability, $scene['id'], $scene['initiative'], $timers, $value);
            if (characterPdfRecoveryAbilityState($character, $ability, $scene['id'], $scene['initiative'], $timers) !== $value) {
                rejectCharacterPdfRecovery(422, 'character_recovery_ability_unavailable');
            }
            continue;
        }
        $nullable = $field === 'hitThreshold';
        $decimalField = str_starts_with($field, 'resource.') || str_starts_with($field, 'stat.');
        if ($field === 'armor' && ($character['armorCategory'] ?? '') !== 'special') rejectCharacterPdfRecovery(422, 'character_recovery_fixed_armor');
        if ((!$nullable || $value !== null) && (!applicationCharacterResourceImportNumber($value)
            || !$decimalField && floor((float) $value) !== (float) $value)) rejectCharacterPdfRecovery(400, 'invalid_character_recovery');
        if ((!$nullable || $expected[$field] !== null) && !applicationCharacterResourceImportNumber($expected[$field])) rejectCharacterPdfRecovery(400, 'invalid_character_recovery');
        $limit = 1000000000;
        $lo = $field === 'initiativeBonus' ? -9007199254740991 : ($field === 'visionDistance' ? 1 : 0);
        $hi = match ($field) {
            'stock.advantage', 'initiativeBonus' => 9007199254740991, 'stock.specialSuccess' => 9999,
            'resource.maxHp', 'resource.maxMana', 'resource.mentalResistance', 'resource.mentalResistanceMax' => $limit,
            'visionDistance' => XAR_VISION_MAXIMUM_DISTANCE,
            default => 100,
        };
        if ($value !== null && ($value < $lo || $value > $hi)) rejectCharacterPdfRecovery(422, 'character_resource_import_out_of_bounds');
        $parent = $fields[$field][0];
        $key = $fields[$field][1] ?? null;
        $current = match ($field) {
            'armor' => normalizeOnlineArmorProfile($character['armorCategory'] ?? null, $character['armor'] ?? 0)['percent'],
            'magicArmor' => normalizeOnlineMagicResistance($character['magicArmor'] ?? 0)['percent'],
            'hitThreshold' => normalizeOnlineD100Difficulty($character['hitThreshold'] ?? null),
            'visionDistance' => normalizeApplicationVisionDistance($character['visionDistance'] ?? null),
            'resource.mentalResistance', 'resource.mentalResistanceMax' => characterPdfRecoveryNumber(
                $character['resources'][$key] ?? $character['secret'][$key] ?? ($key === 'mentalResistanceMax' ? 100 : 0)),
            'stock.specialSuccess' => normalizeSpecialSuccessStock($character['specialSuccessStock'] ?? 0),
            default => characterPdfRecoveryNumber(($parent === 'stats' ? applicationCharacterStats($character['stats'] ?? [])[$key]
                ?? 0 : ($key !== null ? $character[$parent][$key] ?? 0 : $character[$parent] ?? 0))),
        };
        if (($current === null) !== ($expected[$field] === null)
            || $current !== null && (float) $current !== (float) $expected[$field]) rejectCharacterPdfRecovery(409, 'character_resources_changed');
        if ($current === null && $value === null || $value !== null && $current !== null && (float) $value === (float) $current) continue;
        if (str_starts_with($field, 'stock.') && $value > $current && !$gm) rejectCharacterPdfRecovery(403, 'character_recovery_gm_required');
        if ($value !== null && !$decimalField) $value = (int) $value;
        if ($key !== null) $next[$parent][$key] = $value;
        else $next[$parent] = $value;
        if ($field === 'magicArmor') $next['magicArmorCategory'] = normalizeOnlineMagicResistance($value)['category'];
        $changed[$parent] = true;
    }
    if ($base) {
        $imported = applicationCharacterResourceImport($next, $patch, $arguments['expectedResources']);
        foreach (['resources', 'fatigue'] as $field) if (($imported[$field] ?? null) !== ($next[$field] ?? null)) $changed[$field] = true;
        $next = $imported;
    }
    foreach (['hp' => 'maxHp', 'mana' => 'maxMana'] as $current => $maximum) {
        if (($next['resources'][$maximum] ?? null) !== ($character['resources'][$maximum] ?? null)
            && characterPdfRecoveryNumber($next['resources'][$current] ?? null) > $next['resources'][$maximum]) {
            rejectCharacterPdfRecovery(422, 'character_resource_import_out_of_bounds');
        }
    }
    if (($next['resources']['mentalResistance'] ?? null) !== ($character['resources']['mentalResistance'] ?? null)
        || ($next['resources']['mentalResistanceMax'] ?? null) !== ($character['resources']['mentalResistanceMax'] ?? null)) {
        $mental = characterPdfRecoveryNumber($next['resources']['mentalResistance'] ?? $next['secret']['mentalResistance'] ?? 0);
        $maxMental = characterPdfRecoveryNumber($next['resources']['mentalResistanceMax'] ?? $next['secret']['mentalResistanceMax'] ?? 100);
        if ($mental !== null && $maxMental !== null && $mental > $maxMental) rejectCharacterPdfRecovery(422, 'character_resource_import_out_of_bounds');
    }
    return ['character' => $next, 'changed' => $changed, 'timers' => $timers];
}
