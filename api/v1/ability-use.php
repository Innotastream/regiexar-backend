<?php
declare(strict_types=1);
require_once __DIR__ . '/ability-stat-check-online.php';
require_once __DIR__ . '/token-map-scale.php';

function planApplicationMetamorphosis(array $source, array $characters, array $tokens, ?array $ability, array $request, string $accountId, bool $isGm, array $pendingAttacks = [], array $initiative = []): array {
    if (!unitUsesCharacterSheet($source)) throw new RuntimeException('La métamorphose nécessite un pion lié à une fiche.');
    $previous = is_array($source['transformation'] ?? null) ? $source['transformation'] : [];
    $returning = ($request['returnForm'] ?? false) === true;
    $byId = array_column($characters, null, 'id');
    $baseId = ($previous['active'] ?? false) ? ($previous['baseCharacterId'] ?? '') : $source['characterId'];
    $base = $byId[$baseId] ?? []; $current = $byId[$source['characterId']] ?? [];
    $formId = $returning || ($previous['requestId'] ?? '') === $request['requestId'] ? ($previous['formCharacterId'] ?? '') : ($ability['formCharacterId'] ?? '');
    $form = $byId[$formId] ?? [];
    if ($base === [] || $form === [] || $current === [] || $baseId === $formId || ($base['ownerPlayerId'] ?? null) !== ($form['ownerPlayerId'] ?? null) || (!$isGm && ($base['ownerPlayerId'] ?? '') !== $accountId)) throw new RuntimeException('Les deux fiches doivent exister et appartenir au même joueur.');
    if (($previous['requestId'] ?? '') === $request['requestId'] && ($previous['accountId'] ?? '') === $accountId) return ['deduplicated' => true, 'activeCharacterId' => $source['characterId'], 'changes' => []];
    if ((string) ($request['expectedFormRequestId'] ?? '') !== (string) ($previous['requestId'] ?? '')) throw new RuntimeException('La forme du pion a changé. Actualisez la table avant de relancer.');
    if ($returning ? !($previous['active'] ?? false) : (($previous['active'] ?? false) || ($ability['effect'] ?? '') !== 'metamorphosis')) throw new RuntimeException('Cette forme n’est pas disponible pour cette action.');
    $affected = array_filter($tokens, static fn(array $t): bool => unitUsesCharacterSheet($t) && ($returning
        ? ($t['transformation']['active'] ?? false) && ($t['transformation']['baseCharacterId'] ?? '') === $baseId && ($t['characterId'] ?? '') === $formId
        : ($t['characterId'] ?? '') === $baseId));
    $ids = array_fill_keys(array_column($affected, 'id'), true);
    foreach ($pendingAttacks as $attack) if (isset($ids[$attack['sourceTokenId'] ?? '']) || isset($ids[$attack['targetTokenId'] ?? ''])) throw new RuntimeException('Terminez les attaques en attente avant de changer de forme.');
    $activeCharacterId = $returning ? $baseId : $formId;
    $transformation = ['baseCharacterId' => $baseId, 'formCharacterId' => $formId, 'active' => !$returning, 'requestId' => $request['requestId'], 'accountId' => $accountId];
    $returnCondition=$returning?applicationMetamorphosisReturnCondition($previous,$characters):(applicationMetamorphosisReturnConditions()[$ability['id']??'']??'');
    if($returnCondition!=='')$transformation['returnCondition']=$returnCondition;
    if (!$returning && ($ability['formDurationTurns'] ?? 0) > 0) $transformation = [...$transformation,
        'durationTurns' => $ability['formDurationTurns'], 'remainingTurns' => $ability['formDurationTurns'],
        'clockTokenId' => $source['id'], 'clockCombatId' => $initiative['combatId'] ?? '', 'lastTurnSerial' => $initiative['turnSerial'] ?? 0];
    if (!$returning && ($ability['formBonusHp'] ?? 0) > 0) $transformation['bonusHp'] = $ability['formBonusHp'];
    return ['activeCharacterId' => $activeCharacterId, 'deduplicated' => false, 'changes' => array_map(static fn(array $token): array => ['token' => $token, 'characterId' => $activeCharacterId, 'transformation' => $transformation], $affected)];
}

function onlineUseAbility(PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments, bool $isGm, ?array $continuation = null): array {
    if ($continuation === null && array_key_exists('prayerDismissId', $arguments)) {
        return onlineDismissPrayer($connection, $records, $pending, $arguments, $isGm);
    }
    $accountId = (string) $identity['id']; $sceneId = (string) ($arguments['sceneId'] ?? '');
    $requestId = (string) ($arguments['requestId'] ?? '');
    $records = applicationDomainRecords($connection);
    $activity = applicationDomainPayload($records, 'activity');
    $receiptSignature = static fn(array $receipt): string => applicationAbilityRequestSignature(
        'ability.use', $sceneId, $arguments, applicationAbilityReceiptHasCastingCheck($receipt)
    );
    // Preserve a healing receipt created by the preceding 3.2.3 candidate.
    $receipt = $continuation === null ? onlineAbilityReceipt($connection, $activity, $requestId, $accountId,
        $receiptSignature, $isGm, ['sceneId' => $sceneId, 'targetTokenId' => $arguments['targetTokenId'] ?? '']) : null;
    if ($receipt !== null) {
        if (isset($receipt['prayerRank'])) {
            onlineAssertPrayerClient($connection);
            if (!in_array($receipt['cast']['completionCueEventId'] ?? '', array_column($activity['abilityCueEvents'] ?? [], 'id'), true)) {
                unset($receipt['cast']['completionCue'], $receipt['cast']['completionCueEventId']);
            }
        }
        return $receipt;
    }
    if ($sceneId === '' || (!$isGm && $sceneId !== onlineActiveSceneId($table))) rejectOnlineCommand($connection, 409, 'La scène a changé. Rouvrez la capacité.', 'stale_scene');
    if (($table['tacticalSync']['paused'] ?? false)) rejectOnlineCommand($connection, 423, 'La table est verrouillée.', 'table_locked');
    $map = [...applicationDomainPayload($records, 'map:' . $sceneId), 'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)];
    $source = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $arguments['sourceTokenId'] ?? ''));
    if ($source === [] || (!empty($arguments['layerId']) && $arguments['layerId'] !== onlineTokenLayerId($source, $map)) || !onlineTokenOnActiveLayer($source, $map) || (!$isGm && (($source['hidden'] ?? false) || onlineTokenControllerIdFromRecords($connection, $records, $source) !== $accountId))) rejectOnlineCommand($connection, 403, 'Ce pion ne vous appartient pas ou a changé de niveau.', 'ability_source_forbidden');
    $owner = applicationAbilityCastingOwner($source);
    $character = $owner['characterId'] !== '' ? applicationDomainPayload($records, 'character:' . $owner['characterId']) : [];
    $rules = $character !== [] ? synchronizeOnlineCharacterToken($source, $character) : $source;
    $rules['controllerPlayerId'] = onlineTokenControllerIdFromRecords($connection, $records, $source);
    $sourceSight = $continuation === null || ($continuation['plan']['sourceSight'] ?? false) === true;
    $vision = null;
    $sourceVision = static function () use (&$vision,$map,$source,$character,$sceneId): array {
        return $vision ??= onlineAbilitySourceVisibility($map,$source,$character ?: null,$sceneId);
    };
    $targetVisible = static function (array $target) use ($sourceSight,$sourceVision,$source,$isGm,$connection,&$records,$map,$accountId,$sceneId): bool {
        if ($sourceSight) return $target['id'] === $source['id'] || $sourceVision()['token']($target);
        return $isGm || (empty($target['hidden']) && onlineAttackTargetVisible($connection,$records,$map,$target,$accountId,$sceneId));
    };
    $abilities = normalizeOnlineAbilities($rules['abilities'] ?? []);
    $abilityIndex = findEntryIndex($abilities, (string) ($arguments['abilityId'] ?? '')); $ability = $abilityIndex >= 0 ? $abilities[$abilityIndex] : null;
    $isPersonalRecovery = ($ability['healingMode'] ?? '') === 'self-max-hp-percent';
    $assimilationStat = null;
    $initiative = applicationDomainPayload($records, 'initiative:' . $sceneId);
    if ($continuation === null && (!empty($ability['visualD75']) || array_key_exists('prayerChargeId', $arguments))) {
        return onlineUsePrayer($connection, $records, $pending, $identity, $arguments, $rules, $character, $ability,
            $initiative, $map, $table, $isGm);
    }
    if (($ability['id'] ?? null) === XAR_BLOOD_ASSIMILATION_ABILITY_ID && $isPersonalRecovery) {
        if (!unitUsesCharacterSheet($source) || ($character['id'] ?? null) !== XAR_BLOOD_ASSIMILATION_CHARACTER_ID
            || (!$isGm && ($character['ownerPlayerId'] ?? null) !== $accountId)) {
            rejectOnlineCommand($connection, 403, 'L’Assimilation sanguine est réservée au pion d’Arvin.', 'blood_assimilation_source_forbidden');
        }
        if (($arguments['targetTokenId'] ?? null) !== $source['id'] || ($arguments['returnForm'] ?? false) === true
            || !is_bool($arguments['bloodAssimilationDeactivate'] ?? false)) {
            rejectOnlineCommand($connection, 400, 'L’Assimilation sanguine s’applique sur son lanceur.', 'ability_self_only');
        }
        if (($arguments['bloodAssimilationDeactivate'] ?? false) === true) {
            return onlineDeactivateBloodAssimilation($connection, $records, $pending, $identity, $arguments, $source,
                $activity, $initiative, $sceneId, applicationAbilityRequestSignature('ability.use', $sceneId, $arguments, false));
        }
        $assimilationStat = applicationBloodAssimilationStat($arguments['bloodAssimilationType'] ?? null,
            $arguments['bloodAssimilationStatId'] ?? null);
        if ($assimilationStat === null) {
            rejectOnlineCommand($connection, 400, 'Choisissez le type de sang et une caractéristique correspondante.', 'blood_assimilation_stat_invalid');
        }
    }
    if(($isPersonalRecovery||isset($ability['attackEnhancement']['aura'])||($ability['attackEnhancement']['target']??'')==='self')&&($arguments['targetTokenId']??'')!==$source['id'])rejectOnlineCommand($connection,400,'Cette compétence s’applique sur son lanceur.','ability_self_only');
    $returning = ($arguments['returnForm'] ?? false) === true;
    $metamorphosis = $returning || ($ability['effect'] ?? '') === 'metamorphosis' || ($source['transformation']['requestId'] ?? '') === $requestId;
    $formPlan = null; $target = [];
    if ($metamorphosis) {
        $characters = []; $tokens = [];
        foreach ($records as $key => $record) {
            if (str_starts_with($key, 'character:')) $characters[] = applicationDomainPayload($records, $key);
            if (str_starts_with($key, 'token:')) $tokens[$key] = applicationDomainPayload($records, $key);
        }
        try { $formPlan = planApplicationMetamorphosis($source, $characters, $tokens, $ability, $arguments, $accountId, $isGm, $activity['pendingAttacks'] ?? [], applicationDomainPayload($records, 'initiative:' . $sceneId)); }
        catch (RuntimeException $error) { rejectOnlineCommand($connection, 409, $error->getMessage(), 'form_conflict'); }
        if ($formPlan['deduplicated']) return ['effect' => 'metamorphosis', 'activeCharacterId' => $formPlan['activeCharacterId'], 'deduplicated' => true];
    } elseif(!empty($ability['tacticalEffect'])||!empty($ability['conditionRider'])&&($ability['effect']??'')==='movement'){
        $target=applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$arguments['targetTokenId']??''));
        if($target===[]||applicationIsNonCombatant($target)||!onlineTokenOnActiveLayer($target,$map)||!$targetVisible($target))rejectOnlineCommand($connection,403,'La cible de cette compétence doit être une unité visible.','tactical_target_hidden');
        if(($ability['tacticalEffect']['kind']??'')==='control'&&$source['id']===$target['id'])rejectOnlineCommand($connection,400,'Choisissez une autre unité à contrôler.','tactical_self_control');
        if (in_array($ability['tacticalEffect']['kind'] ?? '', ['control','mark'], true)
            && applicationHasAllHarmImmunity($target, $activity, $sceneId)) {
            rejectOnlineCommand($connection, 409, 'Cette cible est protégée par la Potion d’invincibilité.', 'target_invulnerable');
        }
    } elseif (($ability['effect']??'')==='check') {
        $target=applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$arguments['targetTokenId']??''));
        $targetOwner=applicationAbilityCastingOwner($target);
        $targetSheet=$targetOwner['characterId']!==''?applicationDomainPayload($records,'character:'.$targetOwner['characterId']):[];
        $targetRules=$targetSheet!==[]?synchronizeOnlineCharacterToken($target,$targetSheet):$target;
        $targetRules['controllerPlayerId']=onlineTokenControllerIdFromRecords($connection,$records,$target);
        if($target===[]||$source['id']===$target['id']||applicationIsNonCombatant($target)||applicationAbilitySourceDefeated($targetRules)
            ||!onlineTokenOnActiveLayer($target,$map)||!$targetVisible($target))
            rejectOnlineCommand($connection,403,'Choisissez une autre unité vivante et visible.','stat_check_target_forbidden');
        if(count(array_filter(applicationTrimStatChecks($activity['statChecks']??[],(int)floor(microtime(true)*1000)),'applicationStatCheckPending'))>=XAR_STAT_CHECK_MAXIMUM)
            rejectOnlineCommand($connection,429,'Le MJ doit terminer les duels en attente.','stat_check_capacity');
    } elseif (!in_array($ability['effect'] ?? '', ['movement', 'summoning'], true)) {
        if (!in_array($ability['effect'] ?? '', ['healing', 'enhancement'], true)) rejectOnlineCommand($connection, 404, 'Cette capacité n’existe plus.', 'healing_ability_missing');
        $target = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $arguments['targetTokenId'] ?? ''));
        if ($target === [] || !onlineTokenOnActiveLayer($target, $map) || !$targetVisible($target)) rejectOnlineCommand($connection, 403,
            $ability['effect'] === 'enhancement' ? 'Le bénéficiaire du buff n’est plus visible. Rouvrez la capacité.' : 'La cible du soin n’est pas visible.', 'healing_target_hidden');
        if ($ability['effect'] === 'healing' && !$isPersonalRecovery) {
            $targetOwner = applicationAbilityCastingOwner($target);
            $targetSheet = $targetOwner['characterId'] !== '' ? applicationDomainPayload($records, 'character:'.$targetOwner['characterId']) : [];
            if (applicationTraditionalHealingOnly($targetSheet ?: $target)) {
                rejectOnlineCommand($connection, 409, 'Cette cible ne peut recevoir que des soins traditionnels.', 'traditional_healing_only');
            }
        }
    }
    if($target!==[]&&!$returning&&!applicationAbilityTargetInRange($ability,$source,$target,$map,$rules['weaponAttacks']??[]))rejectOnlineCommand($connection,409,'Cette cible est hors de portée de la compétence.','ability_target_out_of_range');
    $zonePoint=null;
    if(isset($ability['visionZone'])){
        $zonePoint=applicationAreaTargetPoint($arguments['targetPoint']??null,onlineTokenLayerId($source,$map));
        if($zonePoint===null||!applicationAbilityTargetInRange($ability,$source,$zonePoint,$map,$rules['weaponAttacks']??[]))rejectOnlineCommand($connection,409,'Choisissez un point à portée pour la nappe de brume.','vision_zone_point_invalid');
        if(count($map['visionZones']??[])>=64)rejectOnlineCommand($connection,429,'La carte contient déjà trop de nappes de vision.','vision_zone_capacity');
        if (!$isGm || $sourceSight) {
            $visible = $sourceSight ? $sourceVision()['point'] : onlineMapMovementVisibility($connection,$records,$map,$accountId,$sceneId);
            if (!$visible($zonePoint['x'],$zonePoint['y'])) {
                rejectOnlineCommand($connection,403,'Le point choisi n’est pas visible par le lanceur.','vision_zone_point_hidden');
            }
        }
    }
    if(($ability['tacticalEffect']['kind']??'')==='coating'){
        if((onlineTokenControllerIdFromRecords($connection,$records,$source)!=='')!==(onlineTokenControllerIdFromRecords($connection,$records,$target)!==''))rejectOnlineCommand($connection,403,'Ce poison s’applique sur votre arme ou celle d’un allié.','coating_target_forbidden');
        $items=$pending['items']['payload']??applicationDomainPayload($records,'items');
        if(!in_array($arguments['consumableItemId']??'',array_column(applicationCoatingVials($items,$source,$ability),'id'),true))rejectOnlineCommand($connection,409,'Choisissez une fiole disponible dans votre inventaire.','coating_vial_missing');
    }
    if ($continuation === null && !$returning && applicationAbilitySourceDefeated($rules)) rejectOnlineCommand($connection, 409, 'Un pion KO ou mort ne peut lancer une compétence.', 'ability_source_defeated');
    if ($continuation === null && !$returning) onlineAssertAbilityValidationAvailable($connection, $activity, $ability, $rules);
    $infusion = $continuation['plan']['healingInfusion'] ?? null;
    if ($continuation === null) {
        $infusionSource = $character !== [] ? $character : $rules;
        $definition = !$returning && !$isPersonalRecovery && ($ability['effect'] ?? '') === 'healing'
            ? applicationCombatInfusion(applicationSpellInfusion($ability), $infusionSource) : null;
        try { $infusedMana = applicationInfusionAmount($definition, $arguments['infusionMana'] ?? 0, $infusionSource['resources']['maxMana'] ?? $infusionSource['maxMana'] ?? 0); }
        catch (RuntimeException $error) { rejectOnlineCommand($connection, 400, $error->getMessage(), 'infusion_rejected'); }
        if ($infusedMana) $infusion = ['mana'=>$infusedMana, 'bonus'=>$infusedMana * $definition['ratio'], 'refundOnMiss'=>$definition['refundOnMiss']];
    }
    $plan = $continuation['plan'] ?? ($returning ? null : onlinePrepareAbilityCasting($connection, $ability, $rules, $sceneId, $initiative, $activity,
        personalInfusionMana: $infusion['mana'] ?? 0));
    if ($assimilationStat !== null) {
        $plan['attackEnhancement'] = ['mode'=>'stats', 'turns'=>3, 'bonuses'=>[$assimilationStat=>10], 'target'=>'self'];
    }
    if ($plan !== null && $sourceSight) $plan['sourceSight'] = true;
    if ($infusion !== null) $plan['healingInfusion'] = $infusion;
    if($continuation===null&&$plan!==null&&empty(applicationSpellVisualBindings()[$ability['id']??'']['onResolvedDamage'])){
        $visualContext=[];
        if(!empty(applicationSpellVisualBindings()[$ability['id']??'']['weaponFromTarget'])){
            $targetOwner=applicationAbilityCastingOwner($target);$targetSheet=$targetOwner['characterId']!==''?($pending['character:'.$targetOwner['characterId']]['payload']??applicationDomainPayload($records,'character:'.$targetOwner['characterId'])):[];
            $visualContext=['items'=>$pending['items']['payload']??applicationDomainPayload($records,'items'),'weaponAttacks'=>($targetSheet!==[]?synchronizeOnlineCharacterToken($target,$targetSheet):$target)['weaponAttacks']??[]];
        }
        $plan['spellVisual']=applicationTrustedSpellVisual($ability,[...$visualContext,'sceneId'=>$sceneId,'source'=>$source,'map'=>$map,'targetPoint'=>$zonePoint??($target!==[]?$target:null),'variantId'=>$arguments['variantId']??'']);
    }
    if (($ability['effect'] ?? '') === 'enhancement') $plan['enhancementRecipient'] = $target;
    if(($plan['attackEnhancement']['trigger']??'')==='enchanted-weapon'&&($continuation===null||($continuation['cast']['success']??false))){
        $equipmentState=onlineEquipmentState($connection,$records,$pending,$sceneId,$map);
        try{$plan['enchantment']=$continuation===null
            ?requireEnchantedWeapon($equipmentState,$target)
            :requireEnchantmentInstance($equipmentState,$plan['enchantment']??[]);}
        catch(RuntimeException $error){rejectOnlineCommand($connection,409,$error->getMessage(),'ability_enchantment_changed');}
    }
    $sourceVisibleToPlayers = $isGm && onlineGmTokenVisibleToPlayers($connection, $records, $table, $source, $sceneId);
    $cast = $continuation['cast'] ?? ($returning ? ['success' => true, 'manaSpent' => 0, 'cooldownRounds' => 0, 'remainingRounds' => 0, 'statId' => '', 'statLabel' => '', 'outcome' => null, 'roll' => null] : onlineAbilityCastingRoll($plan, $rules, $identity, $arguments, onlineTokenLayerId($source, $map), $character, $sourceVisibleToPlayers, (string) ($source['id'] ?? '')));
    if ($isGm && $sceneId !== onlineActiveSceneId($table) && is_array($cast['roll'] ?? null)) {
        $cast['roll']['visibility'] = 'gm'; $cast['roll']['revealed'] = false;
    }
    $signature = applicationAbilityRequestSignature('ability.use', $sceneId, $arguments, trim((string) ($cast['statId'] ?? '')) !== '');
    $visualD75 = ($cast['visualD75'] ?? false) === true;
    if ($continuation === null && ($cast['outcome']['requiresGmValidation'] ?? false) === true) {
        return onlineDeferAbilityCasting($connection, $records, $pending, 'ability.use', $identity, $arguments, $isGm, $ability, $rules, $plan, $cast, $signature, $target);
    }
    if ($infusion !== null && $infusion['refundOnMiss'] && !$cast['success']) {
        $splitInfusion = isset($plan['personalInfusionMana']);
        $refundPlan = $plan;
        if ($splitInfusion) unset($refundPlan['manaProviderDeviceId']);
        if ($continuation !== null) onlineRefundAbilityValidation($connection, $records, $pending, [
            'sceneId'=>$sceneId, 'sourceTokenId'=>$source['id'], 'characterId'=>$plan['characterId'],
            'cast'=>['manaSpent'=>$infusion['mana']], '_private'=>['plan'=>$refundPlan],
        ], $identity);
        if ($splitInfusion) $plan['personalInfusionMana'] = 0;
        else $plan['manaCost'] -= $infusion['mana'];
    }
    // Pay at the attempted cast before effects: a self-heal must be capped
    // against HP after payment, and a transformation must debit its base form.
    if ($plan !== null) $cast = onlineCommitAbilityCasting($connection, $records, $pending, $plan, $cast, $rules, $identity, false, $continuation === null);
    $signature = applicationAbilityRequestSignature('ability.use', $sceneId, $arguments, trim((string) ($cast['statId'] ?? '')) !== '');
    if($cast['success']&&($ability['tacticalEffect']['kind']??'')==='coating'){
        $itemState=['items'=>$pending['items']['payload']??applicationDomainPayload($records,'items')];
        applicationConsumeCoatingVial($itemState,$source,$ability,(string)($arguments['consumableItemId']??''));queueOnlineDomainUpsert($pending,$records,'items',$itemState['items']);
    }
    $effectRoll = null;
    $result = ['effect' => $metamorphosis ? 'metamorphosis' : ($ability['effect'] ?? 'healing'), 'appliedDelta' => 0];
    if ($cast['success'] && $assimilationStat !== null) {
        $holder = applicationEnhancementHolder($rules);
        foreach ($pending['activity']['payload']['attackEnhancements'] ?? [] as $enhancement) {
            if (!applicationIsBloodAssimilationEnhancement($enhancement) || $enhancement['holder'] !== $holder) continue;
            $result['bloodAssimilation'] = ['effectId'=>$enhancement['id'], 'type'=>$arguments['bloodAssimilationType'],
                'statId'=>$arguments['bloodAssimilationStatId'], 'bonus'=>$enhancement['bonuses'][$assimilationStat],
                'remainingTurns'=>$enhancement['remainingTurns']];
            break;
        }
    }
    if ($cast['success'] && $metamorphosis) {
        $formState = onlineDeviceState($connection, $records, $pending);
        applicationApplyMetamorphosisPlan($formState, $formPlan);
        onlineDeviceFlush($formState, $records, $pending);
        $form = $pending['character:' . $formPlan['activeCharacterId']]['payload'] ?? applicationDomainPayload($records, 'character:' . $formPlan['activeCharacterId']);
        foreach ($formPlan['changes'] as $key => $change) {
            $token = $pending[$key]['payload'] ?? $change['token'];
            queueOnlineDomainUpsert($pending, $records, $key, synchronizeOnlineCharacterToken($token, $form));
        }
        if (!$returning) applyOnlineAttackConditions($connection, $records, $pending, [
            'status' => 'applied', 'sceneId' => $sceneId, 'targetTokenId' => $source['id'], 'onHitConditions' => $ability['onHitConditions'] ?? [],
        ]);
        $result['activeCharacterId'] = $formPlan['activeCharacterId'];
        onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, ['kind' => 'character', 'characterName' => $source['name'] ?? 'Personnage', 'summary' => $returning ? 'Reprend sa forme initiale' : 'Change de forme']);
    } elseif (($ability['effect']??'')==='check') {
        if($cast['success']){
            $check=applicationCreateStatCheck('check-'.$requestId,$sceneId,onlineTokenLayerId($source,$map),$source,$target,
                onlineStatCheckUnitKey($source),onlineStatCheckUnitKey($target),$ability,$cast,(int)floor(microtime(true)*1000));
            onlineAppendStatCheck($records,$pending,$check);
            $result['check']=publicApplicationStatCheck($check,$isGm,true,
                onlineTokenControllerIdFromRecords($connection,$records,$target)===$accountId,false);
        }
    } elseif ($cast['success'] && in_array($ability['effect'] ?? '', ['movement', 'summoning'], true)) {
        if(isset($ability['visionZone'])){
            $mapKey='map:'.$sceneId;$zoneMap=$pending[$mapKey]['payload']??applicationDomainPayload($records,$mapKey);
            $devices=$pending['devices']['payload']??applicationDomainPayload($records,'devices');
            $zone=applicationCreateVisionZone([...$ability['visionZone'],'id'=>'vision-'.$requestId,'sceneId'=>$sceneId,'layerId'=>onlineTokenLayerId($source,$map),'sourceTokenId'=>$source['id'],'targetPoint'=>$zonePoint,'initiative'=>$pending['initiative:'.$sceneId]['payload']??applicationDomainPayload($records,'initiative:'.$sceneId),'manualTurn'=>(int)($devices['manualTurns'][$sceneId]??0)]);
            $zoneMap['visionZones']=[...($zoneMap['visionZones']??[]),$zone];queueOnlineDomainUpsert($pending,$records,$mapKey,$zoneMap);
        }
        if(!empty($ability['tacticalEffect'])){
            $sk=onlineTokenDomainKey($sceneId,$source['id']);$tk=onlineTokenDomainKey($sceneId,$target['id']);
            $ss=$pending[$sk]['payload']??$source;$tt=$pending[$tk]['payload']??$target;
            $tc=applicationAbilityCastingOwner($tt);if($tc['characterId']!==''){$sheet=$pending['character:'.$tc['characterId']]['payload']??applicationDomainPayload($records,'character:'.$tc['characterId']);if($sheet!==[])$tt=synchronizeOnlineCharacterToken($tt,$sheet);}
            [$ss,$tt,$tacticalResult]=array_pad(applicationApplyTacticalEffect($ss,$tt,$ability,onlineTokenControllerIdFromRecords($connection,$records,$ss)?:$accountId,$pending['initiative:'.$sceneId]['payload']??applicationDomainPayload($records,'initiative:'.$sceneId),'effect-'.$requestId),3,null);
            $ss['image']=applicationTacticalImage($ss,$ss['image']??null);
            queueOnlineDomainUpsert($pending,$records,$sk,$ss);if($sk!==$tk)queueOnlineDomainUpsert($pending,$records,$tk,$tt);
        }
        if ($ability['effect'] === 'summoning') {
            $templates = normalizeOnlineLinkedTokens($character['linkedTokens'] ?? []);
            $templateIndex = findEntryIndex($templates, (string) ($ability['summonLinkedTokenId'] ?? ''));
            $indexKey = 'token-index:' . $sceneId;
            $index = $pending[$indexKey]['payload'] ?? applicationDomainPayload($records, $indexKey, ['order' => []]);
            if ($templateIndex < 0 || count($index['order'] ?? []) >= 2000) rejectOnlineCommand($connection, 409, 'Invocation absente ou limite de pions atteinte.', 'summoning_unavailable');
            $template = $templates[$templateIndex];
            $token = ['id' => 'token-' . randomToken(12), 'characterId' => $character['id'], 'linkedTokenId' => $template['id'],
                'controllerPlayerId' => $character['ownerPlayerId'] ?? $rules['controllerPlayerId'], 'followCharacter' => false,
                'name' => $template['name'] ?? 'Invocation', 'image' => $template['image'] ?? null, 'color' => $template['color'] ?? $character['color'] ?? '#8d72cb',
                'frameVariant' => 'player', 'x' => $source['x'], 'y' => $source['y'], 'layerId' => onlineTokenLayerId($source, $map),
                'size' => $template['size'] ?? 40, 'visionDistance' => $template['visionDistance'] ?? 8, 'darkVision' => $template['darkVision'] ?? 'none',
                ...(applicationUnitSizeCategoryValid($template['sizeCategory'] ?? null) ? ['sizeCategory' => $template['sizeCategory']] : []),
                'hp' => (float) ($template['hp'] ?? 1), 'maxHp' => (float) ($template['maxHp'] ?? 1), 'mana' => (float) ($template['mana'] ?? 0), 'maxMana' => (float) ($template['maxMana'] ?? 0),
                'damageDice' => (string) ($template['damageDice'] ?? ''), 'hitThreshold' => $template['hitThreshold'] ?? null, 'initiativeBonus' => $template['initiativeBonus'] ?? 0,
                'stats' => [], 'abilities' => [], 'conditions' => [], 'hidden' => false, '_updatedAt' => (int) floor(microtime(true) * 1000)];
            $token = applicationScaleUnitForMap($token, $map, $token['layerId']);
            if (!validApplicationTokenDomain($token)) rejectOnlineCommand($connection, 400, 'Le modèle d’invocation contient des valeurs invalides.', 'invalid_summoning_template');
            queueOnlineDomainUpsert($pending, $records, onlineTokenDomainKey($sceneId, $token['id']), $token);
            $index['order'][] = $token['id']; queueOnlineDomainUpsert($pending, $records, $indexKey, $index);
            $result['summonedTokenId'] = $token['id'];
        }
        applyOnlineAttackConditions($connection, $records, $pending, [
            'status' => 'applied', 'sceneId' => $sceneId, 'targetTokenId' => $result['summonedTokenId'] ?? $target['id'] ?? $source['id'], 'sourceTokenId'=>$source['id'],'conditionRider'=>!empty($tacticalResult['influenceTurns'])?['version'=>1,'label'=>'Influencé','turns'=>$tacticalResult['influenceTurns'],'resistance'=>false]:($ability['conditionRider']??null),'id'=>'effect-'.$requestId,'onHitConditions' => $ability['onHitConditions'] ?? [],
        ]);
    } elseif ($cast['success'] && ($ability['effect'] ?? '') === 'enhancement') {
        $result['targetTokenId'] = $target['id'];
        applyOnlineAttackConditions($connection, $records, $pending, [
            'status' => 'applied', 'sceneId' => $sceneId, 'targetTokenId' => $target['id'], 'onHitConditions' => $ability['onHitConditions'] ?? []]);
    } elseif ($cast['success']) {
        $healingFormula = $infusion !== null ? '(' . $ability['healingFormula'] . ')+' . $infusion['bonus'] : $ability['healingFormula'];
        $rolled = onlineRollFormulaWithMode($healingFormula, 'normal');
        onlineRecordCharacterLuckD100($connection, $records, $pending, $identity, $owner['characterId'] !== '' ? $owner['characterId'] : ($source['characterId'] ?? ''), $rolled);
        if ($rolled['total'] <= 0) rejectOnlineCommand($connection, 400, 'Le soin doit rendre au moins un PV.', 'invalid_healing_total');
        $rollLabel = $ability['name'] . ($isPersonalRecovery ? ' · % des PV max' : ' · Soin');
        $effectRoll = onlineAbilityRollVisibility(
            onlineRollEntry($identity, $rolled, $rollLabel, (string) ($rules['name'] ?? 'Personnage')),
            $rules,
            $identity,
            $sourceVisibleToPlayers,
            $sceneId,
            (string) ($source['id'] ?? '')
        );
        if (($isGm && $sceneId !== onlineActiveSceneId($table)) || ($continuation !== null && ($cast['roll']['visibility'] ?? '') === 'gm')) {
            $effectRoll['visibility'] = 'gm'; $effectRoll['revealed'] = false;
        }
        $healing = $isPersonalRecovery ? max(1, round(($rules['maxHp'] ?? 0) * $rolled['total'] / 100)) : $rolled['total'];
        $amount = (int) max(0, min(1000000000, $healing));
        if ($amount > 0) {
            $adjustment = $isPersonalRecovery
                ? applyOnlineTokenResourceAdjustment($connection, $records, $pending, $sceneId, $target['id'], 'hp', $amount, $accountId, true, null, true)
                : onlineApplyMagicalHealing($connection, $records, $pending, $sceneId, $target, $amount, $accountId);
            $operation = ['kind' => 'resource-adjust', 'requestId' => $requestId, 'sceneId' => $sceneId, 'tokenId' => $target['id'], 'characterId' => $adjustment['characterId'] ?? '', 'resource' => 'hp', 'appliedDelta' => $adjustment['appliedDelta'], 'previous' => $adjustment['previous'], 'current' => $adjustment['current'], 'maximum' => $adjustment['maximum'], 'formula' => $rolled['formula'], 'rollTotal' => $rolled['total'], 'rollBreakdown' => $rolled['breakdown']];
            $result['appliedDelta'] = $adjustment['appliedDelta'];
            $inverted = !empty($adjustment['healingInverted']);
            if ($inverted) {
                $result['healingInverted'] = true;
                $targetPublic = onlineGmTokenVisibleToPlayers($connection, $records, $table, $target, $sceneId);
                $effectRoll = onlineInvertedHealingRoll($effectRoll, $adjustment, $target, $sceneId, $source, $targetPublic);
            }
            applyOnlineAttackConditions($connection, $records, $pending, [
                'status' => 'applied', 'sceneId' => $sceneId, 'targetTokenId' => $target['id'], 'onHitConditions' => $ability['onHitConditions'] ?? [],
            ]);
            $change = $inverted ? (-$adjustment['appliedDelta']) . ' PV perdus · soin inversé' : $adjustment['appliedDelta'] . ' PV rendus';
            onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, ['kind' => 'resource', 'characterName' => $source['name'] ?? 'Personnage', 'targetName' => $target['name'] ?? 'Cible', 'summary' => $ability['name'] . ' : ' . $change, 'operation' => $operation]);
        }
        onlineAppendAbilityEffectRoll($records, $pending, $effectRoll);
    }
    if ($plan !== null && !$visualD75) {
        // Keep cast then effect in history even though costs preceded effects.
        if (is_array($cast['roll'] ?? null)) onlineAppendAbilityEffectRoll($records, $pending, $cast['roll']);
        onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, ['kind' => 'ability', 'characterName' => $source['name'] ?? 'Personnage', 'summary' => $ability['name'] . ($cast['success'] ? ' · lancement réussi' : ' · lancement échoué'), 'detail' => $cast['manaSpent'] . ' mana consommé' . applicationAbilityRechargeActivityDetail($cast)]);
    }
    $bundle = onlineAbilityRollBundle($cast, $effectRoll);
    $stored = [...$result, ...$bundle, 'cast' => $cast, 'castSucceeded' => $cast['success']];
    if ($continuation === null) $stored = onlineStoreAbilityReceipt($records, $pending, $requestId, $accountId, $signature, $stored);
    if (!$visualD75) onlineAppendAbilityRollActions($connection, $records, $pending, $identity, $sceneId, $bundle['rolls']);
    return $stored;
}
