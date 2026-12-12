<?php

declare(strict_types=1);

function applicationAbilityCooldownReadiness(
    array $owner, array $ability, string $scene, array $initiative, array $timers
): ?bool {
    $usesRest = in_array($ability['restRecharge'] ?? '', ['short', 'long'], true);
    $active = ($initiative['active'] ?? false) === true;
    $combatId = $active ? ($initiative['combatId'] ?? '') : '';
    $combatLimit = (int) ($ability['usesPerCombat'] ?? 0);
    if (!$usesRest && applicationEffectiveRoundCooldown($ability, $initiative) === 0
        && ($combatId === '' || $combatLimit <= 0)) return null;

    $used = array_sum(applicationAbilityRestUsesByScene($timers, $ability['id'], $owner, $scene));
    $quota = max(1, (int) ($ability['usesPerRest'] ?? 1));
    $cost = max(1, min(100, (int) ($ability['restUseCost'] ?? 1)));
    if ($usesRest && isset($ability['restUseCost']) && $used + $cost > $quota) return false;
    $round = max(1, (int) ($initiative['round'] ?? 1));
    $turn = applicationAbilityTurnKey($initiative);
    $reusable = false;
    foreach ($timers as $timer) {
        if (($timer['abilityId'] ?? '') !== $ability['id'] || ($timer['sceneId'] ?? '') !== $scene
            || !applicationAbilityTimerMatchesOwner($timer, $owner)) continue;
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

function applicationManualAbilityCooldownTimer(
    array $owner, array $ability, string $scene, array $initiative, array $timers, ?int $index
): array {
    $cooldown = applicationEffectiveRoundCooldown($ability, $initiative);
    $round = max(1, (int) ($initiative['round'] ?? 1));
    $combatId = ($initiative['active'] ?? false) === true ? ($initiative['combatId'] ?? '') : '';
    $combatLimit = $combatId === '' ? 0 : max(0, (int) ($ability['usesPerCombat'] ?? 0));
    $rest = in_array($ability['restRecharge'] ?? '', ['short', 'long'], true) ? $ability['restRecharge'] : 'none';
    $restLimit = max(1, (int) ($ability['usesPerRest'] ?? 1));
    $old = $index === null ? [] : $timers[$index];
    $restByScene = applicationAbilityRestUsesByScene($timers, $ability['id'], $owner, $scene);
    $restCount = $restByScene[$scene] ?? 0;
    $combatCount = 0;
    foreach ($timers as $timer) {
        if (($timer['sceneId'] ?? '') === $scene && ($timer['abilityId'] ?? '') === $ability['id']
            && ($timer['combatId'] ?? '') === $combatId && $combatId !== ''
            && applicationAbilityTimerMatchesOwner($timer, $owner)) {
            $combatCount = max($combatCount, (int) ($timer['combatUseCount'] ?? 0));
        }
    }

    if ($cooldown === 0) {
        if ($rest !== 'none') $restCount = max($restCount, $restLimit - (array_sum($restByScene) - $restCount));
        else $combatCount = $combatLimit;
    }
    if ($restCount === 0) $rest = 'none';
    $readyRound = $round + $cooldown;
    if ($cooldown > 0 && ($old['cooldownActive'] ?? true) !== false) {
        $readyRound = max($readyRound, (int) ($old['readyRound'] ?? 0));
    }

    $now = gmdate('c');
    return [
        ...$old, ...$owner,
        'id' => $old['id'] ?? 'timer-' . randomToken(9), 'sceneId' => $scene, 'abilityId' => $ability['id'],
        'label' => $ability['name'] ?? 'Capacité', 'visibility' => 'private',
        'cooldown' => $cooldown, 'cooldownActive' => $cooldown > 0, 'usedRound' => $round, 'readyRound' => $readyRound,
        'restRecharge' => $rest, 'restUseLimit' => $restLimit, 'restUseCount' => $restCount,
        'combatId' => $combatId, 'combatUseLimit' => $combatLimit, 'combatUseCount' => $combatCount,
        'reusableInTurn' => false, 'turnKey' => $old['turnKey'] ?? '', 'useCount' => $old['useCount'] ?? 0,
        'createdByRole' => 'gm', 'createdAt' => $old['createdAt'] ?? $now, 'updatedAt' => $now,
    ];
}

function onlineStartAbilityCooldown(
    PDO $connection, array &$records, array &$pending, array $identity, array $arguments, bool $isGm
): array {
    if (!$isGm) rejectOnlineCommand($connection, 403, 'Seul le MJ peut mettre une capacité en recharge.', 'gm_required');
    $scene = $arguments['sceneId'] ?? null;
    $combat = $arguments['combatId'] ?? null;
    $tokenId = $arguments['tokenId'] ?? '';
    $characterId = $arguments['characterId'] ?? '';
    $abilityId = $arguments['abilityId'] ?? null;
    $requestId = $arguments['requestId'] ?? null;
    if (!validApplicationDomainIdentifier($scene, 80) || !is_string($combat) || strlen($combat) > 180
        || ($tokenId === '') === ($characterId === '')
        || ($tokenId !== '' && !validApplicationDomainIdentifier($tokenId, 80))
        || ($characterId !== '' && !validApplicationDomainIdentifier($characterId, 180))
        || !validApplicationDomainIdentifier($abilityId, 120)
        || !is_string($requestId) || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
        rejectOnlineCommand($connection, 400, 'Référence de recharge invalide.', 'invalid_ability_cooldown');
    }
    $sourceKey = $tokenId !== '' ? onlineTokenDomainKey($scene, $tokenId) : 'character:' . $characterId;
    $signature = onlineCommandRequestSignature('ability.cooldown.start', [$scene, $combat, $sourceKey, $abilityId]);
    $accountId = (string) $identity['id'];
    $context = onlinePersistentCommandReceipt($connection, $records, 'ability-cooldown', $requestId, $accountId, $signature, 'ability_cooldown');
    if ($context['receipt'] !== null) return [...$context['receipt']['result'], 'deduplicated' => true];

    $sceneKey = 'scene:' . $scene;
    $initiativeKey = 'initiative:' . $scene;
    $records = array_replace($records, applicationDomainRecords($connection, [$sceneKey, $initiativeKey, $sourceKey]));
    if (!isset($records[$sceneKey])) rejectOnlineCommand($connection, 409, 'Cette scène n’existe plus.', 'stale_scene');
    $initiative = applicationDomainPayload($records, $initiativeKey);
    $currentCombat = ($initiative['active'] ?? false) === true ? ($initiative['combatId'] ?? '') : '';
    if ($currentCombat !== $combat) {
        rejectOnlineCommand($connection, 409, 'Le combat a changé. Rouvrez la capacité.', 'stale_combat');
    }
    $source = applicationDomainPayload($records, $sourceKey);
    $owner = $tokenId !== '' ? applicationAbilityCastingOwner($source) : ['characterId' => $characterId, 'tokenId' => ''];
    $rules = $source;
    if ($tokenId !== '' && $owner['characterId'] !== '') {
        $characterKey = 'character:' . $owner['characterId'];
        $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
        $rules = applicationDomainPayload($records, $characterKey);
    }
    if ($source === [] || $rules === [] || ($rules['sheetKind'] ?? '') === 'notes') {
        rejectOnlineCommand($connection, 404, 'Cette unité ou sa fiche n’est plus disponible.', 'ability_source_missing');
    }
    $abilities = normalizeOnlineAbilities($rules['abilities'] ?? []);
    $index = findEntryIndex($abilities, $abilityId);
    if ($index < 0) rejectOnlineCommand($connection, 404, 'Cette capacité n’existe plus.', 'ability_missing');
    $ability = $abilities[$index];
    $activity = $context['activity'];
    onlineAssertAbilityOwnerValidationAvailable($connection, $activity, $ability, $owner, $scene);
    $timers = array_values($activity['actionTimers'] ?? []);
    $ready = applicationAbilityCooldownReadiness($owner, $ability, $scene, $initiative, $timers);
    if ($ready === null) {
        rejectOnlineCommand($connection, 422, 'Cette capacité n’a pas de recharge applicable dans cette scène.', 'ability_cooldown_unavailable');
    }
    $result = ['applied' => $ready];
    $actionId = '';
    if ($ready) {
        $timerIndex = null;
        foreach ($timers as $i => $timer) {
            if (($timer['sceneId'] ?? '') === $scene && ($timer['abilityId'] ?? '') === $abilityId
                && applicationAbilityTimerMatchesOwner($timer, $owner)) {
                $timerIndex ??= $i;
                if ($timer['reusableInTurn'] ?? false) $timers[$i]['reusableInTurn'] = false;
            }
        }
        if ($timerIndex === null && count($timers) >= 300) {
            rejectOnlineCommand($connection, 409, 'La table a atteint sa limite de recharges.', 'timer_limit');
        }
        $owner['ownerLabel'] = $rules['name'] ?? 'Unité';
        $ownerPlayerId = $owner['characterId'] !== '' ? ($rules['ownerPlayerId'] ?? '')
            : onlineTokenControllerIdFromRecords($connection, $records, $source);
        $owner['ownerPlayerId'] = $ownerPlayerId !== '' ? $ownerPlayerId : $accountId;
        $timer = applicationManualAbilityCooldownTimer($owner, $ability, $scene, $initiative, $timers, $timerIndex);
        if ($timerIndex === null) array_unshift($timers, $timer);
        else $timers[$timerIndex] = $timer;
        $context['activity']['actionTimers'] = $timers;
        $result['timer'] = $timer;
        $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $scene, [
            'kind' => 'timer', 'characterName' => $timer['ownerLabel'],
            'summary' => 'Met une capacité en recharge', 'detail' => $timer['label'],
        ], $context['activity']);
        $actionId = $action['id'];
    }
    onlineStorePersistentCommandReceipt($records, $pending, $context, 'ability-cooldown', $requestId, $accountId, $actionId, $sourceKey, $signature, $result);
    return $result;
}
