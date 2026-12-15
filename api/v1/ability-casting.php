<?php
declare(strict_types=1);
require_once __DIR__ . '/character-statistics.php';
require_once __DIR__ . '/area-cast-gate.php';
require_once __DIR__.'/ability-costs.php';
require_once __DIR__.'/timed-attack-penalty.php';
require_once __DIR__.'/stationary-launcher.php';

require_once __DIR__ . '/ability-validation.php';
require_once __DIR__ . '/combat-round-lifecycle.php';
require_once __DIR__ . '/blood-assimilation.php';

function validApplicationAbilityCastingFields(array $ability): bool {
    foreach (['manaCost' => 1000000000, 'hpCost' => 1000000000, 'fatigueCost' => 1000000000, 'difficultyIncrement' => 100, 'cooldownRounds' => 999, 'activationHpMaxPercent' => 100] as $key => $limit) {
        if (array_key_exists($key, $ability) && (!is_int($ability[$key]) || $ability[$key] < 0 || $ability[$key] > $limit)) return false;
    }
    if (array_key_exists('usesPerCombat', $ability) && (!is_int($ability['usesPerCombat']) || $ability['usesPerCombat'] < 0 || $ability['usesPerCombat'] > 100)) return false;
    if (array_key_exists('restRecharge', $ability) && !in_array($ability['restRecharge'], ['none', 'short', 'long'], true)) return false;
    if (array_key_exists('usesPerRest', $ability) && (!is_int($ability['usesPerRest']) || $ability['usesPerRest'] < 1 || $ability['usesPerRest'] > 100)) return false;
    foreach (['reusableInTurn', 'reducedFailureCooldown', 'manualAction','fatigueCostIncludesPassive'] as $key) if (array_key_exists($key, $ability) && !is_bool($ability[$key])) return false;
    if (array_key_exists('castingStatId', $ability) && $ability['castingStatId'] !== '' && !validApplicationDomainIdentifier($ability['castingStatId'], 120)) return false;
    return !array_key_exists('image', $ability) || $ability['image'] === null || validApplicationDomainText($ability['image'], 4096);
}

function applicationAbilityCastingFields(array $ability): array {
    $result = [];
    if (array_key_exists('usesPerCombat', $ability)) $result['usesPerCombat'] = max(0, min(100, (int) $ability['usesPerCombat']));
    if (array_key_exists('restRecharge', $ability)) $result['restRecharge'] = in_array($ability['restRecharge'], ['short', 'long'], true) ? $ability['restRecharge'] : 'none';
    if (array_key_exists('usesPerRest', $ability)) $result['usesPerRest'] = max(1, min(100, (int) $ability['usesPerRest']));
    if (array_key_exists('reusableInTurn', $ability)) $result['reusableInTurn'] = $ability['reusableInTurn'] === true;
    if (array_key_exists('manualAction', $ability)) $result['manualAction'] = $ability['manualAction'] === true;
    if (array_key_exists('fatigueCostIncludesPassive', $ability)) $result['fatigueCostIncludesPassive'] = $ability['fatigueCostIncludesPassive'] === true;
    foreach (['manaCost' => 1000000000, 'hpCost' => 1000000000, 'fatigueCost' => 1000000000, 'difficultyIncrement' => 100, 'cooldownRounds' => 999, 'activationHpMaxPercent' => 100] as $key => $limit) {
        if (array_key_exists($key, $ability)) $result[$key] = max(0, min($limit, is_numeric($ability[$key]) ? (int) $ability[$key] : 0));
    }
    if (array_key_exists('castingStatId', $ability) && ($ability['castingStatId'] === '' || validApplicationDomainIdentifier($ability['castingStatId'], 120))) $result['castingStatId'] = $ability['castingStatId'];
    if (array_key_exists('reducedFailureCooldown', $ability)) {
        $result['reducedFailureCooldown'] = $ability['reducedFailureCooldown'] === true
            && is_string($ability['castingStatId'] ?? null)
            && $ability['castingStatId'] !== ''
            && validApplicationDomainIdentifier($ability['castingStatId'], 120);
    }
    if (array_key_exists('image', $ability)) $result['image'] = validApplicationDomainText($ability['image'], 4096) ? $ability['image'] : null;
    return $result;
}

function applicationAbilityActivationHealthReason(array $ability, array $source): string {
    $limit=(int)($ability['activationHpMaxPercent']??0);if($limit<=0)return '';
    $hp=$source['resources']['hp']??$source['hp']??null;$maximum=$source['resources']['maxHp']??$source['maxHp']??null;
    return !is_numeric($hp)||!is_numeric($maximum)||(float)$maximum<=0||(float)$hp*100>(float)$maximum*$limit
        ? 'Activation : '.$limit.' % des PV maximum ou moins' : '';
}

function applicationAbilityCastingOwner(array $source): array {
    $characterId = unitUsesCharacterSheet($source) ? (string) ($source['characterId'] ?? '') : '';
    return ['characterId' => $characterId, 'tokenId' => $characterId === '' ? (string) ($source['id'] ?? '') : ''];
}

function applicationAbilityCastingStat(array $stats, string $statId): ?array { return applicationResolveCharacterStat($stats,$statId); }

function applicationBestAbilityCastingStat(array $stats): ?array {
    $best = null;
    foreach (applicationStatIds() as $id) {
        $stat = applicationAbilityCastingStat($stats, $id);
        if (!is_numeric($stat['value'] ?? null) || !is_finite((float) $stat['value'])) continue;
        if ($best === null || (float) $stat['value'] > (float) $best['value']) $best = $stat;
    }
    return $best;
}

function applicationAbilitySourceDefeated(array $source): bool {
    return !is_numeric($source['hp'] ?? null) || !is_finite((float) $source['hp']) || $source['hp'] <= 0
        || onlineTokenIsDead($source, !empty($source['controllerPlayerId']));
}

function applicationRoundCountLabel(int $count): string {
    $count = max(0, $count);
    return $count . ' round' . ($count === 1 ? '' : 's');
}

function applicationAbilityRechargeActivityDetail(array $cast): string {
    $remaining = max(0, (int) ($cast['remainingRounds'] ?? 0));
    $details = $remaining > 0 ? ' · recharge ' . applicationRoundCountLabel($remaining) : '';
    if (($cast['success'] ?? false) === true && in_array($cast['restRecharge'] ?? '', ['short', 'long'], true)) {
        $left = max(0, (int) ($cast['restUseLimit'] ?? 1) - (int) ($cast['restUseCount'] ?? 1));
        return $details . ($left > 0 ? ' · ' . $left . ' utilisation(s) restantes avant repos'
            : ' · repos ' . (($cast['restRecharge'] ?? '') === 'short' ? 'court ou long' : 'long') . ' requis' . (($cast['reusableInTurn'] ?? false) ? ' après ce tour' : ''));
    }
    return $details !== '' ? $details : ' · aucune recharge';
}

function applicationAbilityRequestSignature(string $route, string $sceneId, array $arguments, bool $hasCastingCheck): string {
    $attack = $route === 'token.attack';
    $simpleRoll = $route === 'token.roll';
    $sourceId = trim((string) ($arguments['sourceTokenId'] ?? ''));
    if ($sourceId === '') $sourceId = trim((string) ($arguments['tokenId'] ?? ''));
    $abilityId = trim((string) ($arguments['abilityId'] ?? ''));
    if ($abilityId === '') $abilityId = trim((string) ($arguments['attackId'] ?? ''));
    $modifierValue = 0;
    $modifierMode = 'threshold';
    if ($hasCastingCheck) {
        $modifierValue = normalizeOnlineD100Modifier($attack
            ? ($arguments['hitModifier'] ?? 0)
            : ($arguments['hitModifier'] ?? $arguments['castingModifier'] ?? $arguments['modifier'] ?? 0));
        $modeValue = $attack
            ? ($arguments['hitModifierMode'] ?? '')
            : ($arguments['hitModifierMode'] ?? $arguments['castingModifierMode'] ?? $arguments['modifierMode'] ?? '');
        $modifierMode = $modeValue === 'result' ? 'result' : 'threshold';
    }
    return json_encode([
        $route,
        $sceneId,
        $sourceId,
        (string) ($arguments['characterId'] ?? ''),
        $abilityId,
        $attack ? (string) ($arguments['statId'] ?? '') : '',
        $attack && ($arguments['statId'] ?? '') === 'weapon-skill' ? ($arguments['weaponSkill'] ?? null) : null,
        (string) ($arguments['targetTokenId'] ?? ''),
        ...(array_key_exists('approachPoint',$arguments)?[['approachPoint'=>$arguments['approachPoint']??null]]:[]),
        ...(array_key_exists('targetPoint',$arguments)||array_key_exists('targetingMode',$arguments)?[['targetPoint'=>$arguments['targetPoint']??null,'targetingMode'=>$arguments['targetingMode']??'area']]:[]),
        ...(array_key_exists('consumableItemId',$arguments)?[['consumableItemId'=>$arguments['consumableItemId']]]:[]),
        ...(array_key_exists('enchantedItemId',$arguments)?[['enchantedItemId'=>$arguments['enchantedItemId']]]:[]),
        ($arguments['returnForm'] ?? false) === true,
        $hasCastingCheck ? normalizeOnlineRollMode($arguments['rollMode'] ?? 'normal') : 'normal',
        $modifierValue,
        $modifierMode,
        $simpleRoll && !$hasCastingCheck ? normalizeOnlineD100Modifier($arguments['modifier'] ?? 0) : 0,
        $attack ? normalizeOnlineD100Modifier($arguments['damageModifier'] ?? 0) : 0,
        $attack && ($arguments['opposed'] ?? false) === true,
        ...($attack && onlineWantsTotalOpposition($arguments) ? ['total'] : []),
        ...(applicationRequestsSpecialSuccess($arguments)?['joker']:[]),
        ...(array_key_exists('variantId',$arguments)?[['variantId'=>$arguments['variantId']]]:[]),
        ...(array_key_exists('areaVariantId',$arguments)?[['areaVariantId'=>$arguments['areaVariantId']]]:[]),
        ...($route === 'ability.use' && array_key_exists('prayerChargeId',$arguments)?[['prayerChargeId'=>$arguments['prayerChargeId']]]:[]),
        ...($route === 'ability.use' && $abilityId === XAR_BLOOD_ASSIMILATION_ABILITY_ID ? [[
            'bloodAssimilationType'=>$arguments['bloodAssimilationType'] ?? null,
            'bloodAssimilationStatId'=>$arguments['bloodAssimilationStatId'] ?? null,
            'bloodAssimilationDeactivate'=>$arguments['bloodAssimilationDeactivate'] ?? false,
            'bloodAssimilationEffectId'=>$arguments['bloodAssimilationEffectId'] ?? null,
        ]] : []),
        ...(($attack || $route === 'ability.use') && (array_key_exists('infusionMana',$arguments) || $attack && array_key_exists('weaponAttackId',$arguments)) ? [[...(array_key_exists('infusionMana',$arguments)?['infusionMana'=>$arguments['infusionMana']]:[]),...($attack && array_key_exists('weaponAttackId',$arguments)?['weaponAttackId'=>$arguments['weaponAttackId']]:[])]] : []),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function applicationAbilityReceiptHasCastingCheck(array $receipt): bool {
    return trim((string) ($receipt['result']['cast']['statId'] ?? '')) !== '';
}

// A round is a complete initiative cycle. Stopping combat freezes the existing
// counter; beginning a new combat explicitly clears its timers in the MJ flow.
function applicationAbilityTurnKey(array $initiative): string {
    return ($initiative['active'] ?? false) === true ? ($initiative['turnSerial'] ?? 0) . ':' . ($initiative['round'] ?? 1) . ':' . ($initiative['order'][$initiative['currentIndex'] ?? 0] ?? '') : '';
}

function applicationAbilityTimerMatchesOwner(array $timer, array $owner): bool {
    $characterId = $timer['characterId'] ?? '';
    return $owner['characterId'] !== '' ? $characterId === $owner['characterId']
        : $characterId === '' && ($timer['tokenId'] ?? '') === $owner['tokenId'];
}

function applicationAbilityRestUsesByScene(array $timers, string $abilityId, array $owner, string $sceneId): array {
    $usesByScene = [];
    foreach ($timers as $timer) {
        if (!is_array($timer) || ($timer['abilityId'] ?? '') !== $abilityId
            || !in_array($timer['restRecharge'] ?? '', ['short', 'long'], true)
            || !applicationAbilityTimerMatchesOwner($timer, $owner)) continue;
        $timerScene = (string) ($timer['sceneId'] ?? '');
        if ($owner['characterId'] === '' && $timerScene !== $sceneId) continue;
        $usesByScene[$timerScene] = max($usesByScene[$timerScene] ?? 0, (int) ($timer['restUseCount'] ?? 1));
    }
    return $usesByScene;
}

function applicationAbilityCastingPlan(array $ability, array $source, string $sceneId, array $initiative, array $timers, ?string $legacyStatId = null, float $manaMultiplier = 1): array {
    if (!validApplicationAbilityCastingFields($ability)) throw new RuntimeException('ability_cast_invalid');
    if (applicationIsStationaryLauncherAbility($ability)) $timers=[];
    $owner = applicationAbilityCastingOwner($source);
    $round = max(1, (int) ($initiative['round'] ?? 1));
    $remaining = 0; $useCount = 0; $reusableThisTurn = false; $turnKey = applicationAbilityTurnKey($initiative);
    $restUseLimit = (int) ($ability['usesPerRest'] ?? 1);
    $restUseCount = ($ability['restRecharge'] ?? null) === 'none' ? 0
        : array_sum(applicationAbilityRestUsesByScene($timers, (string) ($ability['id'] ?? ''), $owner, $sceneId));
    $combatUseLimit = (int) ($ability['usesPerCombat'] ?? 0); $combatUseCount = 0;
    $combatId = ($initiative['active'] ?? false) === true ? (string) ($initiative['combatId'] ?? '') : '';
    foreach ($timers as $timer) {
        if (!is_array($timer) || ($timer['sceneId'] ?? '') !== $sceneId || ($timer['abilityId'] ?? '') !== ($ability['id'] ?? '')) continue;
        if (!applicationAbilityTimerMatchesOwner($timer, $owner)) continue;
        if ($combatId !== '' && ($timer['combatId'] ?? '') === $combatId) $combatUseCount = max($combatUseCount, (int) ($timer['combatUseCount'] ?? 0));
        if ($combatUseLimit > 0 && $combatUseCount >= $combatUseLimit) throw new RuntimeException('ability_combat_exhausted');
        $sameTurn = $turnKey !== '' && ($timer['turnKey'] ?? '') === $turnKey;
        if ($sameTurn) $useCount = (int) ($timer['useCount'] ?? 0);
        if (($timer['reusableInTurn'] ?? false) && $sameTurn) {
            $reusableThisTurn = true;
            continue;
        }
        $roundDelay=($initiative['active']??false)===true&&($timer['cooldownActive']??true)!==false?max(0,(int)($timer['readyRound']??1)-$round):0;
        $remaining = max($remaining, $roundDelay);
    }
    if ($remaining > 0 || ($restUseCount >= $restUseLimit && !$reusableThisTurn)) throw new RuntimeException('ability_on_cooldown');
    $restUseCost=max(1,min(100,(int)($ability['restUseCost']??1)));
    if(isset($ability['restUseCost'])&&in_array($ability['restRecharge']??'',['short','long'],true)&&$restUseCount+$restUseCost>$restUseLimit)throw new RuntimeException('ability_on_cooldown');
    $manaCost = onlineResourceNumber((int) ($ability['manaCost'] ?? 0) * $manaMultiplier);
    if (floor($manaCost) == $manaCost) $manaCost = (int) $manaCost;
    $availableMana = max(0, min((float) ($source['maxMana'] ?? 0), (float) ($source['mana'] ?? 0)));
    if ($availableMana < $manaCost) throw new RuntimeException('ability_mana_insufficient');
    if(applicationAbilityActivationHealthReason($ability,$source)!=='')throw new RuntimeException('ability_activation_health');
    $hpCost = applicationAbilityHpPayment($ability,$source); $fatigueCost = applicationAbilityFatigueCost($ability,$source);
    if (applicationOverdrive($ability['attackEnhancement']??null)===null && (float) ($source['hp'] ?? 0) < $hpCost) throw new RuntimeException('ability_hp_insufficient');
    if (normalizeApplicationFatigue($source['fatigue'] ?? null)['current'] + ($source['_reservedFatigue']??0) + $fatigueCost > 150) throw new RuntimeException('ability_fatigue_insufficient');
    // Absence preserves the old attack-dialogue statistic; an explicit empty
    // string means no casting check. Legacy simple rolls had no check.
    $visualD75 = ($ability['visualD75'] ?? false) === true;
    $statId = applicationSelectedAbilityCastingStatId($ability, $legacyStatId);
    $bestStat = $statId === 'best-stat';
    $stat = null;
    if ($statId !== '') {
        $stats = $source['stats'] ?? [];
        $stat = $bestStat ? applicationBestAbilityCastingStat($stats) : applicationAbilityCastingStat($stats, $statId);
        if (!is_array($stat) || !is_numeric($stat['value'] ?? null)) throw new RuntimeException('ability_cast_stat_missing');
        $statId = (string) $stat['id'];
    }
    $effect = $ability['effect'] ?? 'damage';
    $firstStep = $ability['workflow']['steps'][0] ?? [];
    $castsAttack = $effect === 'damage' || ($effect === 'complex'
        && ($firstStep['type'] ?? '') === 'attack-chain' && !empty($firstStep['firstGateAtCast']));
    return [...$owner, 'sceneId' => $sceneId, 'abilityId' => (string) ($ability['id'] ?? ''), 'label' => (string) ($ability['name'] ?? 'Capacité'),
        ...($castsAttack && $statId !== '' ? ['blindAttackPenalty'=>applicationBlindAttackPenalty($source)] : []),
        'fixedResultModifier'=>($ability['effect']??'')==='check'?(applicationStatCheckDefinition($ability['statCheck']??null)['resultModifier']??0):0,
        'manualD100'=>!empty($ability['manualD100']),'visualD75'=>$visualD75,'outcomeMessages'=>applicationOutcomeMessages($ability['outcomeMessages']??null),
        'attackEnhancement' => applicationAttackEnhancement($ability['attackEnhancement'] ?? null),
        ...(!empty($ability['persistentArea'])?['persistentArea'=>applicationPersistentArea($ability['persistentArea']),'damageTargeting'=>$ability['damageTargeting']]:[]),
        'enhancementInitiative' => ['active' => ($initiative['active'] ?? false) === true, 'combatId' => $combatId, 'turnSerial' => (int) ($initiative['turnSerial'] ?? 0)],
        'trackUses' => ($ability['reusableInTurn'] ?? false) === true || ($ability['difficultyIncrement'] ?? 0) > 0, 'turnKey' => $turnKey, 'useCount' => $useCount + 1, 'difficultyPenalty' => min(100, $useCount * (int) ($ability['difficultyIncrement'] ?? 0)),
        'hpCost' => $hpCost, 'hpBacklash'=>applicationOverdrive($ability['attackEnhancement']??null)!==null, 'fatigueCost' => $fatigueCost,
        'fatigueGained' => min($fatigueCost, 150 - normalizeApplicationFatigue($source['fatigue'] ?? null)['current']),
        'combatId' => $combatId, 'combatUseLimit' => $combatUseLimit, 'combatUseCount' => $combatUseCount,
        'restRecharge' => $ability['restRecharge'] ?? 'none', 'restUseCost'=>$restUseCost,'restUseCount' => $restUseCount, 'restUseLimit' => $restUseLimit, 'reusableInTurn' => ($ability['reusableInTurn'] ?? false) === true,
        'completionCue' => ($ability['effect'] ?? 'damage') !== 'complex' ? applicationAbilityCompletionCueFor($ability) : null,
        'usedRound' => $round, 'cooldownRounds' => applicationEffectiveRoundCooldown($ability,$initiative), 'manaCost' => $manaCost,
        'reducedFailureEnabled' => ($initiative['active']??false)===true && $statId !== '' && ($ability['reducedFailureCooldown'] ?? false) === true,
        'reducedFailureFatigueRefund' => $statId !== '' && ($ability['reducedFailureCooldown'] ?? false) === true,
        'statId' => $statId, 'statLabel' => (string) ($stat['label'] ?? ''),
        ...(!empty($stat['timedBonus']) ? ['timedBonus' => $stat['timedBonus']] : []),
        ...($bestStat ? ['bestStat'=>true] : []), 'threshold' => $stat === null ? null : max(0, min(100, (int) $stat['value']))];
}

function applicationSelectedAbilityCastingStatId(array $ability, ?string $legacyStatId): string {
    if (($ability['visualD75'] ?? false) === true || !empty($ability['manualD100'])) return '';
    return (string) (array_key_exists('castingStatId', $ability) ? $ability['castingStatId'] : $legacyStatId);
}

function applicationAbilityFailedCooldownRounds(array $plan, array $cast): int {
    return ($cast['success'] ?? false) !== true
        && ($plan['reducedFailureEnabled'] ?? false) === true
        && trim((string) ($plan['statId'] ?? '')) !== '' ? 1 : 0;
}

function onlinePrepareAbilityCasting(PDO $connection, array $ability, array $source, string $sceneId, array $initiative, array $activity, ?string $legacyStatId = null, array $mechanicsState = [], float $manaMultiplier = 1, bool $allowStation = true, int $personalInfusionMana = 0): array {
    if(applicationIsNonCombatant($source))rejectOnlineCommand($connection,403,'Cet élément fixe ne peut pas agir.','fixed_structure_cannot_act');
    if ($mechanicsState === []) {
        $deviceRecords = applicationDomainRecords($connection, ['devices', 'map:'.$sceneId]);
        $mechanicsState = ['devices'=>dsStore(applicationDomainPayload($deviceRecords, 'devices', dsEmpty())), 'map'=>applicationDomainPayload($deviceRecords, 'map:'.$sceneId)];
    }
    try{if(!empty($ability['persistentArea']))applicationSpellFieldCapacity($mechanicsState['devices']);dsAssertActions($mechanicsState,$source,$sceneId);}catch(RuntimeException $error){rejectOnlineCommand($connection,$error->getCode()?:409,$error->getMessage(),'timed_action_block');}
    $statRecords=[];
    $personalMana = max(0, min((float) ($source['maxMana'] ?? 0), (float) ($source['mana'] ?? 0)));
    $stationIndex = $allowStation && ($ability['manaCost'] ?? 0) > 0 && isset($source['x'], $source['y'])
        ? dsProvider($mechanicsState['devices'], $source, $mechanicsState['map'], $sceneId, 'onlineDeviceDirect') : null;
    if ($stationIndex !== null && onlineTokenControllerIdFromRecords($connection, $statRecords, $source) === '') $stationIndex = null;
    if ($stationIndex !== null) {
        $station = $mechanicsState['devices']['devices'][$stationIndex];
        $source['mana'] = $station['mana']; $source['maxMana'] = max($source['maxMana'] ?? 0, $station['mana']);
    }
    try {
        $statId = applicationSelectedAbilityCastingStatId($ability, $legacyStatId);
        $stats = $statId === '' ? [] : onlineEnhancedStatRows($connection, $statRecords, [], $source,
            $sceneId, $activity, statId:$statId === 'best-stat' ? null : $statId);
        $statSource=[...$source,'_reservedFatigue'=>applicationReservedOverdriveFatigue($source,$activity,$sceneId),'stats'=>$stats];
        $plan = applicationAbilityCastingPlan($ability, $statSource, $sceneId, $initiative, $activity['actionTimers'] ?? [], $legacyStatId, $manaMultiplier);
        if ($personalInfusionMana > 0) {
            if ($personalMana < $personalInfusionMana + ($stationIndex === null ? $plan['manaCost'] : 0)) throw new RuntimeException('ability_mana_insufficient');
            $plan['personalInfusionMana'] = $personalInfusionMana;
        }
        $plan['overdriveAdvantage']=applicationOverdriveRollMode($source,$activity,$sceneId,(string)$plan['statId'])==='advantage';
        if($requirement=applicationAbilityItemRequirement($ability['itemRequirement']??null))$plan['itemRequirement']=$requirement;
        $plan['criticalFailureAsFailure']=applicationRollCriticalFailureProtected($source,onlineAttackEnhancementState($connection,$statRecords,[],$sceneId,$activity),$sceneId);
        if ($stationIndex !== null) $plan['manaProviderDeviceId'] = $station['id'];
        return $plan;
    }
    catch (RuntimeException $error) {
        $messages = ['ability_combat_required' => 'Cette compétence exige un combat actif.', 'ability_combat_exhausted' => 'Toutes les utilisations de cette compétence ont été consommées pendant ce combat.', 'ability_on_cooldown' => 'Cette compétence est encore en recharge.', 'ability_mana_insufficient' => 'Mana insuffisant pour tenter cette compétence.',
            'ability_activation_health' => 'Cette compétence nécessite un nombre de PV inférieur ou égal à son seuil d’activation.',
            'ability_hp_insufficient' => 'PV insuffisants pour cette compétence.',
            'ability_fatigue_insufficient' => 'Fatigue trop élevée : cette compétence ferait dépasser 150.',
            'ability_cast_stat_missing' => 'La caractéristique de lancement n’existe plus sur cette fiche.', 'ability_cast_invalid' => 'Les règles de lancement sont invalides.'];
        rejectOnlineCommand($connection, 409, $messages[$error->getMessage()] ?? 'Cette compétence ne peut pas être lancée.', $error->getMessage());
    }
}

function onlineAbilityCastingRoll(array $plan, array $source, array $identity, array $arguments = [], ?string $layerId = null, ?array $character = null, bool $sourceVisibleToPlayers = false, string $sourceTokenId = ''): array {
    $joker=applicationRequestsSpecialSuccess($arguments);
    if($joker&&$plan['statId']==='')throw new RuntimeException('Cette capacité ne demande aucun jet à remplacer par un Joker.',409);
    if (($plan['visualD75'] ?? false) === true) {
        $rolled = onlineRollFormulaWithMode('1d100', 'normal');
        // A table lookup, never a stat test. No natural Joker or luck statistic, even on 55.
        unset($rolled['rawD100'], $rolled['_naturalJokerProof']);
        $roll = onlineRollEntry($identity, $rolled, $plan['label'], (string) ($source['name'] ?? 'Personnage'));
        $roll = onlineAbilityRollVisibility($roll, $source, $identity, $sourceVisibleToPlayers, (string) $plan['sceneId'], $sourceTokenId);
        $roll['sourceTokenId'] = $sourceTokenId;
        $roll['sourceSceneId'] = $plan['sceneId'];
        $roll['prayerRank'] = (int) $roll['total'];
        return ['visualD75'=>true,'prayerRank'=>(int)$roll['total'],'prayerReleased'=>false,
            'success'=>null,'statId'=>'','statLabel'=>'','outcome'=>null,'roll'=>$roll];
    }
    if ($plan['statId'] === ''&&empty($plan['manualD100'])) return ['success' => true, 'statId' => '', 'statLabel' => '', 'outcome' => null, 'roll' => null];
    $modifierValue = normalizeOnlineD100Modifier($arguments['hitModifier'] ?? $arguments['castingModifier'] ?? $arguments['modifier'] ?? 0);
    $modifierMode = ($arguments['hitModifierMode'] ?? $arguments['castingModifierMode'] ?? $arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold';
    $blindAttackPenalty = $plan['blindAttackPenalty'] ?? 0;
    $thresholdModifier = ($modifierMode === 'threshold' ? $modifierValue : 0) - ($plan['difficultyPenalty'] ?? 0) - $blindAttackPenalty;
    $resultModifier = normalizeOnlineD100Modifier(($modifierMode === 'result' ? $modifierValue : 0) + ($plan['fixedResultModifier'] ?? 0) + $blindAttackPenalty);
    $formula = '1d100' . ($resultModifier !== 0 ? ($resultModifier > 0 ? '+' : '') . $resultModifier : '');
    if(!empty($plan['manualD100'])){$formula='1d100';$thresholdModifier=0;$resultModifier=0;}
    $rolled = $joker?applicationSpecialSuccessRoll():onlineRollFormulaWithMode($formula, !empty($plan['manualD100'])?'normal':(!empty($plan['overdriveAdvantage'])?'advantage':normalizeOnlineRollMode($arguments['rollMode'] ?? 'normal')), $plan['threshold'], $thresholdModifier, true);
    $outcome = $joker?applicationSpecialSuccessOutcome($plan['threshold']):classifyOnlineD100Outcome($rolled['rawD100'] ?? null, $plan['threshold'], $thresholdModifier, $resultModifier, true, true, !empty($plan['criticalFailureAsFailure']));
    if(!empty($plan['manualD100']))$outcome=applicationManualD100Outcome((int)$rolled['rawD100'],'pending',!empty($plan['criticalFailureAsFailure']));
    applyOnlineD100ResultToRoll($rolled, $outcome);
    if ($outcome !== null) {
        $fatigue = onlineStatFatigueDetails($source, (string) $plan['statId'], $character, $plan['timedBonus'] ?? 0);
        if ($fatigue !== null) $outcome['fatigue'] = $fatigue;
    }
    if ($outcome !== null) {
        if (($plan['bestStat'] ?? false) === true) $outcome['bestStat'] = true;
        $outcome['resultCustomized'] = empty($plan['manualD100'])&&($modifierMode === 'result'||($plan['fixedResultModifier'] ?? 0)!==0);
    }
    $roll = onlineRollEntry($identity, $rolled, $plan['label'] . ' · Lancement · ' . $plan['statLabel'], (string) ($source['name'] ?? 'Personnage'), $outcome);
    $sourceTokenId = $sourceTokenId !== '' ? $sourceTokenId : (string) ($source['id'] ?? '');
    $roll = onlineAbilityRollVisibility($roll, $source, $identity, $sourceVisibleToPlayers, (string) $plan['sceneId'], $sourceTokenId);
    if ($sourceTokenId !== '') $roll['mapEvent'] = [
        'kind' => 'roll', 'sceneId' => $plan['sceneId'],
        'layerId' => onlineTokenLayerId($source, ['activeLayerId' => $layerId]),
        'anchorTokenId' => $sourceTokenId, 'tokenId' => $sourceTokenId,
        'value' => $outcome['result'] ?? $rolled['rawD100'] ?? $rolled['total'],
        'label' => 'Lancement', 'tone' => $outcome['code'] ?? 'normal'
    ];
    return [...(!empty($plan['manualD100'])?['manualOutcome'=>true]:[]),'success' => ($outcome['success'] ?? false) === true, 'statId' => $plan['statId'], 'statLabel' => $plan['statLabel'], 'outcome' => $outcome, 'roll' => $roll];
}

function onlineAbilityRollVisibility(array $roll, array $source, array $identity, bool $sourceVisibleToPlayers = false, string $sceneId = '', string $sourceTokenId = ''): array {
    $isGm = ($identity['effective_mode'] ?? '') === 'gm' && ($identity['permanent_role'] ?? '') === 'gm';
    if ($isGm) {
        $roll['rollerRole'] = 'gm';
        $sourceTokenId = $sourceTokenId !== '' ? $sourceTokenId : (string) ($source['id'] ?? '');
        if ($sourceTokenId !== '') {
            $roll['sourceTokenId'] = $sourceTokenId;
            if ($sceneId !== '') $roll['sourceSceneId'] = $sceneId;
        }
    }
    if ($isGm && (($source['hidden'] ?? false) === true || !$sourceVisibleToPlayers)) {
        $roll['visibility'] = 'gm'; $roll['revealed'] = false;
    }
    return $roll;
}

function onlineAbilityRollBundle(array $cast, ?array $effectRoll = null): array {
    if(is_array($cast['roll']??null))$cast['roll']=applicationForcePublicJoker($cast['roll']);
    $castRoll = is_array($cast['roll'] ?? null) ? $cast['roll'] : null;
    $rolls = applicationUniqueRolls([$castRoll, $effectRoll]);
    return [
        // `roll` remains the historical primary result consumed by clients up
        // to 3.2.16: the effect when one was rolled, otherwise the cast.
        'roll' => $effectRoll ?? $castRoll,
        'castRoll' => $castRoll,
        'effectRoll' => $effectRoll,
        'rolls' => $rolls,
    ];
}

function onlineAppendAbilityEffectRoll(array &$records, array &$pending, array $roll): void {
    $activity = is_array($pending['activity']['payload'] ?? null)
        ? $pending['activity']['payload']
        : applicationDomainPayload($records, 'activity');
    $existing = is_array($activity['rolls'] ?? null) ? $activity['rolls'] : [];
    $activity['rolls'] = array_slice(applicationUniqueRolls([$roll, ...$existing]), 0, 100);
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
}

function onlineAppendAbilityRollActions(PDO $connection, array &$records, array &$pending, array $identity, string $sceneId, array $rolls): void {
    // Player actions are stored newest first. Append in reverse so a single
    // cast is presented before its effect, matching the response bundle.
    foreach (array_reverse(applicationUniqueRolls($rolls)) as $roll) {
        onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
            'kind' => 'roll',
            ...applicationRollActivityFields($roll),
        ]);
    }
}

// Apply attempt costs and/or recharge in the same locked transaction. Read
// pending payloads first so healing oneself never restores resources just spent.
function appendApplicationAbilityCueEvent(array &$activity, mixed $cue, string $sceneId, string $layerId, string $sourceTokenId, string $visibility = 'public', string $eventId = ''): string {
    if (!is_array($cue) || !validApplicationAbilityCompletionCue($cue) || !is_array($cue['sound'] ?? null)&&($cue['visual']['kind']??'')!=='message'&&applicationAbilityIcon($cue['icon']??null)===null&&applicationSpellVisual($cue['spell']??null)===null) return '';
    $now = (int) floor(microtime(true) * 1000);
    $id = $eventId !== '' ? $eventId : 'cue-' . bin2hex(random_bytes(12));
    foreach($activity['abilityCueEvents']??[] as $event)if(($event['id']??'')===$id)return $id;
    $events = array_values(array_filter(is_array($activity['abilityCueEvents'] ?? null) ? $activity['abilityCueEvents'] : [],
        static fn (mixed $event): bool => is_array($event) && (int) ($event['expiresAt'] ?? 0) > $now));
    $reading = applicationPrayerTheme($cue['visual']['theme'] ?? null);
    $events[] = ['id' => $id, 'sceneId' => $sceneId, 'layerId' => $layerId, 'sourceTokenId' => $sourceTokenId,
        'visibility' => $visibility === 'gm' ? 'gm' : 'public',
        ...($reading ? ['prayerReading'=>true] : []),
        'createdAt' => $now, 'expiresAt' => $reading ? XAR_PRAYER_READING_EXPIRY : $now + (applicationSpellVisualDuration($cue['spell']??null)?:((($cue['visual']['kind']??'')==='message'?$cue['visual']['durationMs']:30000))), 'completionCue' => $cue];
    $activity['abilityCueEvents'] = applicationLimitAbilityCueEvents($events);
    return $id;
}

function applicationAttackVisualWaitsForDamage(array $activity,array $attack): bool {
    $abilityId=($attack['attackKind']??'')==='ability'?($attack['attackId']??''):'';
    foreach($activity['abilityExecutions']??[] as $entry)if(($entry['id']??'')===($attack['complexExecutionId']??null)){$abilityId=$entry['abilityId']??'';break;}
    return applicationMeleeVisualWaitsForDamage($attack,applicationMeleeVisualBindings()['abilities'][$abilityId]??null)
        ||!empty(applicationSpellVisualBindings()[$abilityId]['onResolvedDamage']);
}
function applicationAttackSpellVisual(array $attack,array $map,array $items,array $devices=[],string $abilityId='',int $strikeIndex=0,bool $approved=false,bool $deferredOnly=false,bool $enemyOnly=false): ?array {
    $spell=applicationTrustedMeleeVisual($attack,['map'=>$map,'items'=>$items,'abilityId'=>$abilityId,
        'strikeIndex'=>$strikeIndex,'approved'=>$approved,'deferredOnly'=>$deferredOnly])
        ??applicationTrustedDamageSpellVisual($attack,['map'=>$map,'devices'=>$devices,'approved'=>$approved]);
    if ($enemyOnly && $spell !== null) return null;
    return $spell ?? applicationTrustedEnemyAttackVisual($attack,['map'=>$map,'approved'=>$approved,'abilityId'=>$abilityId]);
}
function appendApplicationAttackVisualEvent(array &$activity,array $attack,array $map,array $items,array $alternatives=[],bool $approved=false,bool $deferredOnly=false,array $devices=[],bool $enemyOnly=false): void {
    $execution=null;foreach($activity['abilityExecutions']??[] as $entry)if(($entry['id']??'')===($attack['complexExecutionId']??null)){$execution=$entry;break;}
    $step=$execution['workflow']['steps'][$execution['currentStepIndex']??-1]??null;
    $strikeIndex=count($execution['stepStates'][$step['id']??'']['attacks']??[]);
    if($execution!==null&&array_filter($execution['workflow']['steps']??[],static fn($entry)=>($entry['type']??'')==='allocated-attacks')){
        $preceding=[];foreach($activity['attackReceipts']??[] as $receipt){$entry=$receipt['attack']??[];if(($entry['complexExecutionId']??null)===$execution['id']&&empty($entry['echoParentId']))$preceding[]=$entry;}
        $strikeIndex=count($preceding);foreach($preceding as $index=>$entry)if(($entry['id']??'')===($attack['id']??null)){$strikeIndex=$index;break;}
    }
    $weaponChildren=array_values(array_filter($alternatives,static fn($entry)=>($entry['weaponAttackParentId']??null)===($attack['id']??'')));
    $candidate=$attack;
    if(!empty($attack['areaAnchorOnly'])){
        $candidate=null;foreach($alternatives as $entry)if(($entry['targetTokenId']??'')!==$attack['sourceTokenId']){$candidate=$entry;break;}
    }
    $candidates=$weaponChildren!==[]?[$attack,...$weaponChildren]:[$candidate];$seen=[];
    foreach($candidates as $index=>$candidate){
        if($candidate===null||isset($seen[$candidate['id']??'']))continue;$seen[$candidate['id']??'']=true;
        $abilityId=$execution['abilityId']??(($attack['attackKind']??'')==='ability'?($attack['attackId']??''):'');
        $spell=applicationAttackSpellVisual($candidate,$map,$items,$devices,$abilityId,$strikeIndex+$index,$approved,$deferredOnly,$enemyOnly);
        if($spell===null)continue;
        $sound=$candidate['id']===$attack['id']||!empty($attack['areaAnchorOnly'])?($attack['deferredCompletionSound']??null):null;
        appendApplicationAbilityCueEvent($activity,normalizeApplicationAbilityCompletionCue(['spell'=>$spell,'sound'=>$sound]),
            $attack['sceneId'],$attack['layerId'],$spell['presetId']==='stationary-blue-bolt'?$candidate['attackId']:$attack['sourceTokenId'],$candidate['visibility']??$attack['visibility']??'public',
            $sound!==null||$weaponChildren!==[]||!empty($candidate['weaponAttackParentId'])||isset($candidate['attackApproach'])||$spell['presetId']==='stationary-blue-bolt'
            ||str_starts_with($spell['presetId'],'enemy-')?'attack-visual-'.$candidate['id']:'');
    }
}

function onlineAppendConcludedEnemyAttackVisual(
    PDO $connection, array &$records, array &$pending, array &$activity, array $attack,
    array $source, array $target, bool $approved = false
): void {
    if (!applicationEnemyAttackVisualResolved($attack, $approved)) return;
    $sceneId = (string) ($attack['sceneId'] ?? '');
    $sourceKey = onlineTokenDomainKey($sceneId, $source['id'] ?? '');
    $targetKey = onlineTokenDomainKey($sceneId, $target['id'] ?? '');
    if ($sourceKey === '' || $targetKey === '' || $sourceKey === $targetKey
        || ($pending[$sourceKey]['operation'] ?? '') === 'delete' || ($pending[$targetKey]['operation'] ?? '') === 'delete') return;
    $source = $pending[$sourceKey]['payload'] ?? $source;
    $target = $pending[$targetKey]['payload'] ?? $target;
    if (!applicationEnemyAttackVisualSource($source)) return;

    $mapKey = 'map:' . $sceneId;
    $mountKeys = [];
    foreach ([$source, $target] as $token) {
        $key = onlineTokenDomainKey($sceneId, $token['mountedOnTokenId'] ?? '');
        if ($key !== '' && $key !== $sourceKey && $key !== $targetKey) $mountKeys[$key] = true;
    }
    $hasEquipment = !empty($attack['echoAttackContext']['equipmentItemIds']);
    $required = [$mapKey, ...array_keys($mountKeys), ...($hasEquipment ? ['items'] : [])];
    $missing = array_diff($required, array_keys($records), array_keys($pending));
    if ($missing !== []) $records += applicationDomainRecords($connection, array_values($missing));
    $map = $pending[$mapKey]['payload'] ?? applicationDomainPayload($records, $mapKey);
    if ($map === []) return;
    $map['tokens'] = [$source, $target];
    foreach (array_keys($mountKeys) as $key) {
        if (($pending[$key]['operation'] ?? '') === 'delete') continue;
        $mount = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
        if ($mount !== []) $map['tokens'][] = $mount;
    }
    $items = $hasEquipment ? ($pending['items']['payload'] ?? applicationDomainPayload($records, 'items')) : [];
    $before = $activity['abilityCueEvents'] ?? [];
    appendApplicationAttackVisualEvent($activity, $attack, $map, $items, [], $approved, false, [], true);
    if (($activity['abilityCueEvents'] ?? []) !== $before) queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
}

function onlineRefundAbilityFatigue(PDO $connection, array &$records, array &$pending, string $sceneId, string $sourceTokenId, string $characterId, int|float $amount,string $deferredEffectId=''): int|float {
    if ($amount <= 0) return 0;
    $key = $characterId !== '' ? 'character:' . $characterId : onlineTokenDomainKey($sceneId, $sourceTokenId);
    $owner = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
    if ($owner === [] || ($characterId === '' && unitUsesCharacterSheet($owner))) {
        rejectOnlineCommand($connection, 409, 'Le porteur qui a payé cette tentative n’existe plus ou a changé de fiche.', 'ability_refund_source_changed');
    }
    if($deferredEffectId!==''){
        $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
        $refund=applicationChangeDeferredFatigue($owner,$activity,$sceneId,-$amount,$deferredEffectId);
        if($refund!==null){queueOnlineDomainUpsert($pending,$records,'activity',$activity);return -$refund['amount'];}
    }
    $before = normalizeApplicationFatigue($owner['fatigue'] ?? null)['current'];
    $owner['fatigue'] = normalizeApplicationFatigue(['current' => $before - $amount]);
    $owner['_updatedAt'] = (int) floor(microtime(true) * 1000);
    queueOnlineDomainUpsert($pending, $records, $key, $owner);
    if ($characterId !== '') {
        $related = applicationCharacterTokenDomainRecords($connection, $characterId);
        $records = array_replace($records, $related);
        foreach ($related as $tokenKey => $record) {
            $token = $pending[$tokenKey]['payload'] ?? applicationDomainPayload($records, $tokenKey);
            if (unitUsesCharacterSheet($token) && ($token['characterId'] ?? '') === $characterId)
                queueOnlineDomainUpsert($pending, $records, $tokenKey, synchronizeOnlineCharacterToken($token, $owner));
        }
    }
    return $before - $owner['fatigue']['current'];
}

function onlineCommitAbilityCasting(PDO $connection, array &$records, array &$pending, array $plan, array $cast, array $source, array $identity, bool $recordRoll = true, bool $payCosts = true, bool $applyRecharge = true, ?array &$deferredSound = null): array {
    if(!empty($plan['persistentArea'])&&empty($cast['spellFieldId']))$cast['spellFieldId']='field-'.randomToken(24);
    $clockKey='initiative:'.$plan['sceneId'];
    if(!isset($pending[$clockKey])&&!isset($records[$clockKey]))$records=array_replace(applicationDomainRecords($connection,[$clockKey]),$records);
    $clock=$pending['initiative:'.$plan['sceneId']]['payload']??applicationDomainPayload($records,'initiative:'.$plan['sceneId']);
    if(($clock['active']??false)!==true){$plan['cooldownRounds']=0;$plan['reducedFailureEnabled']=false;}
    $now = (int) floor(microtime(true) * 1000);
    if ($payCosts) {
    if(isset($plan['itemRequirement']))$cast['consumedItemIds']=onlineConsumeAbilityItems($connection,$records,$pending,$source,$plan['itemRequirement']);
    onlineCloseFixedEscapeWindows($connection,$records,$pending,(string)($source['id']??''),(string)$plan['sceneId']);
    if(($cast['outcome']['joker']??false)===true)onlineConsumeSpecialSuccess($connection,$records,$pending,$source,$plan['sceneId']);
    if (!isset($cast['prayerRank'])) onlineRecordCharacterLuckD100(
        $connection,
        $records,
        $pending,
        $identity,
        ($plan['characterId'] ?? '') !== '' ? $plan['characterId'] : ($source['characterId'] ?? ''),
        $cast
    );
    $initialManaCost = onlineResourceNumber($plan['manaCost']);
    $stationCost = empty($plan['manaProviderDeviceId']) ? 0 : $initialManaCost;
    if ($stationCost > 0) {
        $records = array_replace($records, applicationDomainRecords($connection, ['devices']));
        $store = dsStore($pending['devices']['payload'] ?? applicationDomainPayload($records, 'devices', dsEmpty()));
        $index = dsDevice($store, $plan['manaProviderDeviceId']);
        if ($store['devices'][$index]['mana'] < $stationCost) rejectOnlineCommand($connection, 409, 'La batterie à portée ne contient pas assez de mana.', 'battery_mana_insufficient');
        $store['devices'][$index]['mana'] -= $stationCost; $store['devices'][$index]['revision']++;
        queueOnlineDomainUpsert($pending, $records, 'devices', $store);
    }
    $cost = $initialManaCost - $stationCost + ($plan['personalInfusionMana'] ?? 0);
    if ($cost > 0) {
        $characterKey = $plan['characterId'] !== '' ? 'character:' . $plan['characterId'] : '';
        $sourceKey = !empty($source['id']) ? onlineTokenDomainKey($plan['sceneId'], $source['id']) : '';
        $pulse = ['id' => 'resource-' . randomToken(12), 'resource' => 'mana', 'delta' => -$cost, 'at' => $now];
        if ($characterKey !== '') {
            $character = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
            if ($character === []) rejectOnlineCommand($connection, 409, 'La fiche de lancement a changé.', 'ability_source_changed');
            $mana = max(0, min((float) ($character['resources']['maxMana'] ?? 0), (float) ($character['resources']['mana'] ?? 0)));
            if ($mana < $cost) rejectOnlineCommand($connection, 409, 'Mana insuffisant pour cette compétence.', 'ability_mana_insufficient');
            $character['resources']['mana'] = $mana - $cost; $character['_updatedAt'] = $now;
            queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
            $related = applicationCharacterTokenDomainRecords($connection, $plan['characterId']);
            $records = array_replace($records, $related);
            foreach ($related as $key => $record) {
                $token = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
                if (($token['characterId'] ?? '') !== $plan['characterId'] || !unitUsesCharacterSheet($token)) continue;
                $token['mana'] = $mana - $cost; $token['_updatedAt'] = $now;
                if (($pending[$key]['payload']['resourcePulse']['resource'] ?? '') !== 'hp') $token['resourcePulse'] = $pulse;
                queueOnlineDomainUpsert($pending, $records, $key, $token);
            }
        } elseif ($sourceKey !== '') {
            $token = $pending[$sourceKey]['payload'] ?? applicationDomainPayload($records, $sourceKey);
            $mana = max(0, min((float) ($token['maxMana'] ?? 0), (float) ($token['mana'] ?? 0)));
            if ($mana < $cost) rejectOnlineCommand($connection, 409, 'Mana insuffisant pour cette compétence.', 'ability_mana_insufficient');
            $token['mana'] = $mana - $cost; $token['_updatedAt'] = $now;
            if (($pending[$sourceKey]['payload']['resourcePulse']['resource'] ?? '') !== 'hp') $token['resourcePulse'] = $pulse;
            queueOnlineDomainUpsert($pending, $records, $sourceKey, $token);
        }
    }
    foreach (['hpCost' => 'hp', 'fatigueCost' => 'fatigue'] as $costKey => $resource) {
        $amount = (int) ($plan[$costKey] ?? 0);
        if ($amount === 0) continue;
        $characterKey = $plan['characterId'] !== '' ? 'character:' . $plan['characterId'] : '';
        $sourceKey = !empty($source['id']) ? onlineTokenDomainKey($plan['sceneId'], $source['id']) : '';
        $key = $characterKey ?: $sourceKey;
        $value = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
        if ($resource === 'fatigue') {
            $fatigue = normalizeApplicationFatigue($value['fatigue'] ?? null);
            $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
            if ($fatigue['current'] + applicationReservedOverdriveFatigue($source,$activity,$plan['sceneId']) + $amount > 150) rejectOnlineCommand($connection, 409, 'Fatigue trop élevée : cette compétence ferait dépasser 150.', 'ability_fatigue_insufficient');
            $deferred=applicationChangeDeferredFatigue($source,$activity,$plan['sceneId'],$amount);
            if($deferred!==null){
                $cast['deferredFatigueEffectId']=$deferred['effectId'];
                queueOnlineDomainUpsert($pending,$records,'activity',$activity);
                continue;
            }
            $value['fatigue'] = normalizeApplicationFatigue(['current' => $fatigue['current'] + $amount]);
        } else {
            $hp = (float) ($characterKey !== '' ? ($value['resources']['hp'] ?? 0) : ($value['hp'] ?? 0));
            if (empty($plan['hpBacklash']) && $hp < $amount) rejectOnlineCommand($connection, 409, 'PV insuffisants.', 'ability_hp_insufficient');
            if ($characterKey !== '') $value['resources']['hp'] = $hp - $amount; else $value['hp'] = $hp - $amount;
        }
        $value['_updatedAt'] = $now;
        queueOnlineDomainUpsert($pending, $records, $key, $value);
        if ($characterKey !== '') {
            $related = applicationCharacterTokenDomainRecords($connection, $plan['characterId']);
            $records = array_replace($records, $related);
            foreach ($related as $tokenKey => $record) {
                $token = $pending[$tokenKey]['payload'] ?? applicationDomainPayload($records, $tokenKey);
                if (($token['characterId'] ?? '') !== $plan['characterId'] || !unitUsesCharacterSheet($token)) continue;
                queueOnlineDomainUpsert($pending, $records, $tokenKey, synchronizeOnlineCharacterToken($token, $value));
            }
        }
    }
    }
    if($payCosts&&!isset($cast['prayerRank'])&&is_array($cast['roll']??null))onlineAwardNaturalJoker($connection,$records,$pending,$source,$cast['roll'],$cast['outcome']??null,(string)$plan['sceneId']);
    if ($applyRecharge && !($cast['success'] ?? false)
        && ($plan['reducedFailureFatigueRefund'] ?? $plan['reducedFailureEnabled'] ?? false) === true
        && ($plan['statId'] ?? '') !== '') {
        if (!array_key_exists('fatigueRefunded', $cast)) {
            $gained = max(0, onlineResourceNumber($cast['fatigueGained'] ?? $plan['fatigueGained'] ?? 0));
            $cast['fatigueRefunded'] = onlineRefundAbilityFatigue($connection, $records, $pending,
                (string) $plan['sceneId'], (string) ($source['id'] ?? ''), (string) $plan['characterId'], $gained,(string)($cast['deferredFatigueEffectId']??''));
            $cast['fatigueGained'] = max(0, $gained - $cast['fatigueRefunded']);
        }
        $plan['fatigueGained'] = $cast['fatigueGained'];
    }
    $cost = onlineResourceNumber($plan['manaCost'] + ($plan['personalInfusionMana'] ?? 0));
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    if ($recordRoll && is_array($cast['roll'] ?? null)) $activity['rolls'] = array_slice([$cast['roll'], ...($activity['rolls'] ?? [])], 0, 100);
    if (!$applyRecharge) {
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        return [...$cast, 'manaSpent' => $cost, 'hpSpent' => $plan['hpCost'] ?? 0, 'fatigueGained' => $plan['fatigueGained'] ?? 0,
            'difficultyPenalty' => $plan['difficultyPenalty'] ?? 0, 'cooldownRounds' => (int) $plan['cooldownRounds'], 'remainingRounds' => 0, 'pendingValidation' => true];
    }
    unset($cast['pendingValidation']);
    $countsUse=($cast['success']??false)||!empty($plan['manualD100'])&&($cast['outcome']['code']??'pending')!=='pending'
        ||($cast['visualD75']??false)===true&&(isset($cast['visualChoice'])||isset($cast['prayerRank']));
    if (($cast['success'] ?? false) && ($plan['attackEnhancement'] ?? null) !== null) {
        $enchantment = $plan['enchantment'] ?? [];
        $equipmentState = null;
        if (($plan['attackEnhancement']['trigger'] ?? '') === 'enchanted-weapon') {
            $equipmentState = onlineDeviceSelectScene(onlineDeviceState($connection,$records,$pending),$plan['sceneId']);
            requireEnchantmentInstance($equipmentState,$enchantment);
            $enchantment['weaponVisualProfile'] = applicationEnchantedItemVisualProfile($equipmentState['items'] ?? [], $enchantment['enchantedItemId']);
            $enchantment['weaponVisualStartedAt'] = (int) floor(microtime(true) * 1000);
            $enchantment['weaponVisualPublicStart'] = empty($source['hidden']) && ($cast['roll']['visibility'] ?? '') !== 'gm';
        }
        applicationActivateAttackEnhancement($activity, ['id' => $plan['abilityId'], 'name' => $plan['label'], 'attackEnhancement' => $plan['attackEnhancement']],
            $source, $plan['sceneId'], $plan['enhancementInitiative'], 'enhancement-' . randomToken(18), $plan['enhancementRecipient'] ?? null, $enchantment);
        if ($equipmentState !== null) {
            $equipmentState['attackEnhancements']=$activity['attackEnhancements'];
            reconcileEquipmentEnchantments($equipmentState);
            $activity['attackEnhancements']=$equipmentState['attackEnhancements'];
        }
    }
    $failedCooldown = applicationAbilityFailedCooldownRounds($plan, $cast);
    $remaining = $countsUse ? (int) $plan['cooldownRounds'] : $failedCooldown;
    $retainCooldown = false; $old = [];
    if (($countsUse && ($plan['combatUseLimit'] ?? 0) > 0 && ($plan['combatId'] ?? '') !== '') || $remaining > 0 || (($plan['trackUses'] ?? false) && ($plan['turnKey'] ?? '') !== '') || ($countsUse && in_array($plan['restRecharge'] ?? '', ['short', 'long'], true))) {
        $isGm = ($identity['effective_mode'] ?? '') === 'gm' && ($identity['permanent_role'] ?? '') === 'gm';
        $timerOwner = $isGm ? (onlineTokenControllerIdFromRecords($connection, $records, $source) ?: (string) $identity['id']) : (string) $identity['id'];
        $timers = array_values($activity['actionTimers'] ?? []);
        $index = null;
        foreach ($timers as $i => $timer) if (($timer['sceneId'] ?? '') === $plan['sceneId'] && ($timer['abilityId'] ?? '') === $plan['abilityId'] && ($timer['characterId'] ?? '') === $plan['characterId'] && ($timer['tokenId'] ?? '') === $plan['tokenId']) { $index = $i; break; }
        if ($index === null && count($timers) >= 300) rejectOnlineCommand($connection, 409, 'La table a atteint sa limite de recharges.', 'timer_limit');
        $old = $index !== null ? $timers[$index] : [];
        $oldRestRecharge = in_array($old['restRecharge'] ?? '', ['short', 'long'], true) ? $old['restRecharge'] : 'none';
        $restUsesByScene = applicationAbilityRestUsesByScene($timers, (string) $plan['abilityId'], $plan, (string) $plan['sceneId']);
        $localRestUseCount = max((int) ($old['restUseCount'] ?? ($oldRestRecharge !== 'none' ? 1 : 0)),
            $restUsesByScene[$plan['sceneId']] ?? 0);
        $usesRestQuota = $countsUse && in_array($plan['restRecharge'], ['short', 'long'], true);
        $retainCooldown = ($clock['active']??false)===true && !$countsUse && ($old['cooldownActive'] ?? false) && (($old['readyRound'] ?? 0) > $plan['usedRound'] || in_array($plan['restRecharge'] ?? '', ['short','long'],true)&&in_array($old['restRecharge'] ?? '', ['short', 'long'], true));
        if ($retainCooldown) $remaining = max($failedCooldown, ($old['readyRound'] ?? $plan['usedRound']) - $plan['usedRound']);
        $timer = ['id' => $index !== null ? $timers[$index]['id'] : 'timer-' . randomToken(9), 'sceneId' => $plan['sceneId'], 'abilityId' => $plan['abilityId'],
            'characterId' => $plan['characterId'], 'tokenId' => $plan['tokenId'], 'label' => $plan['label'], 'cooldown' => $retainCooldown ? max($old['cooldown'], $failedCooldown) : $remaining,
            'turnKey' => $plan['turnKey'], 'useCount' => $plan['useCount'], 'reusableInTurn' => $failedCooldown > 0 ? false : $plan['reusableInTurn'],
            'restRecharge' => $countsUse ? $plan['restRecharge'] : $oldRestRecharge,
            'restUseCount' => $localRestUseCount + ($usesRestQuota ? ($plan['restUseCost'] ?? 1) : 0),
            'combatId' => $plan['combatId'] ?? '', 'combatUseLimit' => $plan['combatUseLimit'] ?? 0,
            'combatUseCount' => ($plan['combatId'] ?? '') !== '' && ($plan['combatUseLimit'] ?? 0) > 0 ? ($plan['combatUseCount'] ?? 0) + ($countsUse ? 1 : 0) : 0,
            'restUseLimit' => $plan['restUseLimit'], 'cooldownActive' => $countsUse || $retainCooldown || $failedCooldown > 0,
            'usedRound' => $retainCooldown ? $old['usedRound'] : $plan['usedRound'], 'readyRound' => $retainCooldown ? max($old['readyRound'], $plan['usedRound'] + $failedCooldown) : $plan['usedRound'] + $remaining, 'ownerPlayerId' => $timerOwner,
            'ownerLabel' => $source['name'] ?? 'Personnage', 'visibility' => 'private', 'createdAt' => $index !== null ? ($timers[$index]['createdAt'] ?? gmdate('c')) : gmdate('c'), 'updatedAt' => gmdate('c')];
        if ($index !== null) $timers[$index] = $timer; else array_unshift($timers, $timer);
        $activity['actionTimers'] = $timers;
    }
    if(!empty($cast['success'])&&empty($plan['deferCue'])&&!empty($plan['persistentArea'])&&!applicationSpellFieldActive($pending['devices']['payload']??applicationDomainPayload($records,'devices',dsEmpty()),$cast['spellFieldId'])){
        $records=array_replace(applicationDomainRecords($connection,['devices','map:'.$plan['sceneId']]),$records);$store=dsStore($pending['devices']['payload']??applicationDomainPayload($records,'devices',dsEmpty()));$map=$pending['map:'.$plan['sceneId']]['payload']??applicationDomainPayload($records,'map:'.$plan['sceneId']);$fieldId=$cast['spellFieldId'];
        $field=applicationCreateSpellField($store,['ability'=>['id'=>$plan['abilityId'],'name'=>$plan['label'],'persistentArea'=>$plan['persistentArea'],'damageTargeting'=>$plan['damageTargeting']],'source'=>applicationTokenSpatialFootprint($source,$map),'sceneId'=>$plan['sceneId'],'map'=>$map,'targetPoint'=>$plan['persistentTargetPoint']??$plan['spellVisual']['targetPoint']??null,'initiative'=>$clock,'now'=>$now,'castId'=>$fieldId,'fieldId'=>$fieldId]);$cast['spellFieldId']=$field['id'];queueOnlineDomainUpsert($pending,$records,'devices',$store);
    }
    $completionCue=applicationOutcomeCompletionCue($plan,$cast);
    unset($cast['prayerRollCueEventId']);
    if(($cast['success']??false)===true&&empty($plan['deferCue'])
        &&(empty($plan['persistentArea'])||($plan['persistentArea']['kind']??'')==='lunar-light')
        &&applicationSpellVisual($plan['spellVisual']??null)!==null)$completionCue['spell']=applicationSpellVisual($plan['spellVisual']);
    if(($plan['soundOnAttackVisual']??false)===true&&($cast['success']??false)===true
        &&empty($plan['deferCue'])&&empty($completionCue['spell'])&&is_array($completionCue['sound']??null)){
        $deferredSound=$completionCue['sound'];
        $completionCue['sound']=null;
    }
    $cueEventId = empty($plan['deferCue'])&&(is_array($completionCue['sound']??null)||($completionCue['visual']['kind']??'')==='message'||applicationAbilityIcon($completionCue['icon']??null)!==null||applicationSpellVisual($completionCue['spell']??null)!==null)
        ? appendApplicationAbilityCueEvent($activity, $completionCue, (string) $plan['sceneId'],
            (string) ($cast['roll']['mapEvent']['layerId'] ?? $source['layerId'] ?? 'ground'), (string) ($source['id'] ?? ''),
            !empty($cast['prayerPrivate']) || ($source['hidden'] ?? false) || ($cast['roll']['visibility'] ?? '') === 'gm' ? 'gm' : 'public') : '';
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    $restUseCount = ($plan['restRecharge'] ?? 'none') === 'none' ? 0
        : array_sum(applicationAbilityRestUsesByScene($activity['actionTimers'] ?? [], (string) $plan['abilityId'], $plan, (string) $plan['sceneId']));
    return [...$cast, 'manaSpent' => $cost, 'hpSpent' => $plan['hpCost'] ?? 0, 'fatigueGained' => $plan['fatigueGained'] ?? 0, 'difficultyPenalty' => $plan['difficultyPenalty'] ?? 0,
        'restRecharge' => $failedCooldown > 0 && !$retainCooldown ? 'none' : ($retainCooldown ? ($old['restRecharge'] ?? 'none') : ($plan['restRecharge'] ?? 'none')),
        'restUseCount' => $restUseCount, 'restUseLimit' => $plan['restUseLimit'], 'reusableInTurn' => $timer['reusableInTurn'] ?? false,
        'cooldownRounds' => (int) $plan['cooldownRounds'], 'remainingRounds' => $remaining,
        ...($cueEventId !== '' ? ['completionCue' => $completionCue, 'completionCueEventId' => $cueEventId] : []),
        'reducedFailureEnabled' => ($plan['reducedFailureEnabled'] ?? false) === true, 'reducedFailureApplied' => $failedCooldown > 0];
}

function onlineAbilityReceipt(PDO $connection, array $activity, string $requestId, string $accountId, mixed $signature, bool $isGm = false, ?array $legacyHealing = null): ?array {
    if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) rejectOnlineCommand($connection, 400, 'Actualisez le client pour sécuriser le lancement de cette compétence.', 'invalid_ability_request');
    $now = applicationResourceReceiptClock();
    $live = array_values(array_filter($activity['resourceReceipts'] ?? [], static fn($entry): bool =>
        is_array($entry) && ($entry['expiresAt'] ?? 0) > $now));
    $receipt = applicationFindResourceReceipt($connection, $live, $requestId, $now);
    if ($receipt !== null) {
        if (($receipt['accountId'] ?? '') !== $accountId) rejectOnlineCommand($connection, 403, 'Ce reçu appartient à un autre compte.', 'ability_receipt_forbidden');
        $operation = $receipt['operation'] ?? null;
        if ($legacyHealing !== null && ($operation['kind'] ?? '') === 'resource-adjust') {
            if (($operation['sceneId'] ?? '') !== $legacyHealing['sceneId'] || ($operation['tokenId'] ?? '') !== $legacyHealing['targetTokenId']) {
                rejectOnlineCommand($connection, 409, 'Cette référence désigne un autre soin.', 'ability_request_mismatch');
            }
            return ['effect' => 'healing', 'appliedDelta' => $operation['appliedDelta'] ?? 0, 'deduplicated' => true];
        }
        $expectedSignature = is_callable($signature) ? $signature($receipt) : (string) $signature;
        if (($receipt['requestSignature'] ?? '') !== $expectedSignature || ($receipt['kind'] ?? '') !== 'ability-cast' || !is_array($receipt['result'] ?? null)) rejectOnlineCommand($connection, 409, 'Cette référence désigne un autre lancement.', 'ability_request_mismatch');
        onlineAssertAbilityReceiptVisibility($connection, $receipt['result'], $isGm);
        return [...$receipt['result'], 'deduplicated' => true];
    }
    if (count($live) + count($activity['pendingAbilityCasts'] ?? []) >= XAR_RESOURCE_RECEIPT_MAXIMUM) rejectOnlineCommand($connection, 429, 'Le journal de sécurité des compétences est plein.', 'ability_receipt_capacity');
    return null;
}

function onlineStoreAbilityReceipt(array &$records, array &$pending, string $requestId, string $accountId, string $signature, array $result, ?string $committedActionId = null): array {
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $now = (int) floor(microtime(true) * 1000);
    $receipts = array_values(array_filter($activity['resourceReceipts'] ?? [], static fn($entry): bool => is_array($entry) && ($entry['expiresAt'] ?? 0) > $now));
    $parts = json_decode($signature, true);
    $actionId = trim((string) ($committedActionId ?? ''));
    if ($actionId === '') $actionId = (string) ($activity['playerActions'][0]['id'] ?? '');
    if ($actionId === '') throw new RuntimeException('A casting receipt requires its committed action.');
    $receipts[] = ['kind' => 'ability-cast', 'requestId' => $requestId, 'accountId' => $accountId, 'actionId' => $actionId, 'sourceKey' => (string) (($parts[2] ?? '') ?: ($parts[3] ?? '')), 'abilityId' => (string) ($parts[4] ?? ''), 'expiresAt' => $now + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS, 'requestSignature' => $signature, 'result' => $result];
    $activity['resourceReceipts'] = $receipts; queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    return [...$result, 'deduplicated' => false];
}

function onlineSimpleAbilityRoll(PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments, bool $isGm, ?array $continuation = null): array {
    $sceneId = (string) ($arguments['sceneId'] ?? onlineActiveSceneId($table)); $accountId = (string) $identity['id'];
    $records = applicationDomainRecords($connection);
    $activity = applicationDomainPayload($records, 'activity');
    $receiptSignature = static fn(array $receipt): string => applicationAbilityRequestSignature(
        'token.roll', $sceneId, $arguments, applicationAbilityReceiptHasCastingCheck($receipt)
    );
    $requestId = (string) ($arguments['requestId'] ?? '');
    if ($continuation === null && $requestId !== '') { $receipt = onlineAbilityReceipt($connection, $activity, $requestId, $accountId, $receiptSignature, $isGm); if ($receipt !== null) return $receipt; }
    if (($table['tacticalSync']['paused'] ?? false) === true) rejectOnlineCommand($connection, 423, 'La table est verrouillée.', 'table_locked');
    if (!$isGm && $sceneId !== onlineActiveSceneId($table)) rejectOnlineCommand($connection, 409, 'La scène a changé.', 'stale_scene');
    $tokenId = (string) ($arguments['tokenId'] ?? '');
    $sourceLayerId = null;
    if ($tokenId !== '') {
        $source = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $tokenId));
        $map = applicationDomainPayload($records, 'map:' . $sceneId);
        if ($source === [] || !onlineTokenOnActiveLayer($source, $map) || (!empty($arguments['layerId']) && $arguments['layerId'] !== onlineTokenLayerId($source, $map))) rejectOnlineCommand($connection, 409, 'Ce pion a changé de niveau.', 'stale_token_layer');
        $sourceLayerId = onlineTokenLayerId($source, $map);
        if (!$isGm && (($source['hidden'] ?? false) || onlineTokenControllerIdFromRecords($connection, $records, $source) !== $accountId)) rejectOnlineCommand($connection, 403, 'Ce pion ne vous appartient pas.', 'token_forbidden');
        $source['controllerPlayerId'] = onlineTokenControllerIdFromRecords($connection, $records, $source);
        $owner = applicationAbilityCastingOwner($source);
        $character = $owner['characterId'] !== '' ? applicationDomainPayload($records, 'character:' . $owner['characterId']) : [];
        if ($character !== []) $source = synchronizeOnlineCharacterToken($source, $character);
    } else {
        $characterId = (string) ($arguments['characterId'] ?? '');
        $character = applicationDomainPayload($records, 'character:' . $characterId);
        if ($character === [] || (!$isGm && ($character['ownerPlayerId'] ?? '') !== $accountId)) rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
        $source = synchronizeOnlineCharacterToken(['characterId' => $characterId], $character);
    }
    $abilities = normalizeOnlineAbilities($source['abilities'] ?? []);
    $index = findEntryIndex($abilities, (string) ($arguments['abilityId'] ?? ''));
    if ($index < 0) rejectOnlineCommand($connection, 404, 'Cette compétence n’existe plus.', 'token_ability_missing');
    $ability = $abilities[$index];
    if (($ability['effect'] ?? 'damage') !== 'damage') rejectOnlineCommand($connection, 400, 'Utilisez cette capacité comme soin ou métamorphose depuis un pion placé.', 'ability_effect_required');
    if ($continuation === null && (applicationSimpleAbilityPresets()[$ability['id']]['fixedGroundTargeting'] ?? false) === true)
        rejectOnlineCommand($connection, 400, 'Visez un point de la carte pour cette zone.', 'mechanics_attack_required');
    if($continuation===null && (!empty($ability['castGate'])||!empty($ability['damageVariants'])||!empty($ability['attackEnhancement'])||!empty($ability['infusion']['enabled'])||!empty($ability['useWeaponDamage'])||!empty($ability['conditionRider'])||!empty($ability['projectile'])||!empty($ability['castingChoices'])||!empty($ability['manaDamageRatio'])))rejectOnlineCommand($connection,400,'Cette compétence se lance comme une attaque avec cible, arme et réglages de mana.','mechanics_attack_required');
    $extended = ($ability['activationHpMaxPercent'] ?? 0)>0 || ($ability['hpCost'] ?? 0) > 0 || ($ability['fatigueCost'] ?? 0) > 0 || ($ability['difficultyIncrement'] ?? 0) > 0 || in_array($ability['restRecharge'] ?? '', ['short', 'long'], true) || array_key_exists('castingStatId', $ability) || ($ability['manaCost'] ?? 0) > 0 || ($ability['cooldownRounds'] ?? 0) > 0;
    $hasCastingCheck = trim((string) ($ability['castingStatId'] ?? '')) !== '';
    $signature = applicationAbilityRequestSignature('token.roll', $sceneId, $arguments, $hasCastingCheck);
    if ($requestId === '') {
        if ($extended) onlineAbilityReceipt($connection, $activity, '', $accountId, $signature, $isGm);
        $requestId = 'legacy-ability-' . randomToken(12);
        onlineAbilityReceipt($connection, $activity, $requestId, $accountId, $signature, $isGm);
    }
    if ($continuation === null && applicationAbilitySourceDefeated($source)) rejectOnlineCommand($connection, 409, 'Un pion KO ou mort ne peut lancer une compétence.', 'ability_source_defeated');
    if ($continuation === null) onlineAssertAbilityValidationAvailable($connection, $activity, $ability, $source);
    $plan = $continuation['plan'] ?? onlinePrepareAbilityCasting($connection, $ability, $source, $sceneId, applicationDomainPayload($records, 'initiative:' . $sceneId), $activity);
    $sourceVisibleToPlayers = $isGm && onlineGmTokenVisibleToPlayers($connection, $records, $table, $source, $sceneId);
    $cast = $continuation['cast'] ?? onlineAbilityCastingRoll($plan, $source, $identity, $arguments, $sourceLayerId, $character, $sourceVisibleToPlayers);
    if ($isGm && $sceneId !== '' && $sceneId !== onlineActiveSceneId($table) && is_array($cast['roll'] ?? null)) {
        $cast['roll']['visibility'] = 'gm'; $cast['roll']['revealed'] = false;
    }
    if ($continuation === null && ($cast['outcome']['requiresGmValidation'] ?? false) === true) {
        return onlineDeferAbilityCasting($connection, $records, $pending, 'token.roll', $identity, $arguments, $isGm, $ability, $source, $plan, $cast, $signature);
    }
    $effectRoll = null;
    if ($cast['success']) {
        $parts = applicationDamageComponents($ability['damageComponents'] ?? []);
        $formula = ($ability['effect'] ?? '') === 'healing' ? $ability['healingFormula'] : ($parts !== [] ? applicationCombinedDamageFormula($parts) : $ability['formula']);
        $modifier = $plan['statId'] !== '' ? 0 : normalizeOnlineD100Modifier($arguments['modifier'] ?? 0);
        $formula .= $modifier !== 0 ? ($modifier > 0 ? '+' : '') . $modifier : '';
        if (!validOnlineRollFormula($formula) || strlen($formula) > 100) rejectOnlineCommand($connection, 400, 'Formule de compétence invalide.', 'invalid_roll');
        $rolled = onlineRollFormulaWithMode($formula, 'normal');
        $effectRoll = onlineAbilityRollVisibility(onlineRollEntry($identity, $rolled, $ability['name'], $source['name'] ?? 'Personnage'), $source, $identity, $sourceVisibleToPlayers, $sceneId);
        $effectRoll = onlineDamageRollPresentation([...$effectRoll,'rollKind'=>'damage']);
        if (($isGm && $sceneId !== '' && $sceneId !== onlineActiveSceneId($table)) || ($continuation !== null && ($cast['roll']['visibility'] ?? '') === 'gm')) {
            $effectRoll['visibility'] = 'gm'; $effectRoll['revealed'] = false;
        }
        onlineAppendAbilityEffectRoll($records, $pending, $effectRoll);
    }
    $cast = onlineCommitAbilityCasting($connection, $records, $pending, $plan, $cast, $source, $identity, true, $continuation === null);
    onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, ['kind' => 'ability', 'characterName' => $source['name'] ?? 'Personnage', 'summary' => $ability['name'] . ($cast['success'] ? ' · lancement réussi' : ' · lancement échoué'), 'detail' => $cast['manaSpent'] . ' mana consommé' . applicationAbilityRechargeActivityDetail($cast)]);
    $bundle = onlineAbilityRollBundle($cast, $effectRoll);
    $result = [...$bundle, 'cast' => $cast, 'castSucceeded' => $cast['success'], 'initiativeUpdated' => false];
    if ($continuation === null) $result = onlineStoreAbilityReceipt($records, $pending, $requestId, $accountId, $signature, $result);
    onlineAppendAbilityRollActions($connection, $records, $pending, $identity, $sceneId, $bundle['rolls']);
    return $result;
}
