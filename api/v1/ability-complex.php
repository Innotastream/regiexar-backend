<?php
declare(strict_types=1);
require_once __DIR__.'/deferred-defense-authority.php';
require_once __DIR__.'/path-strike-online.php';
function onlineAssertAbilityMountPilot(PDO $connection,array &$records,array $pending,array $source,array $step,string $sceneId,string $accountId,bool $isGm):void{
    if($isGm||empty($source['mountedOnTokenId'])||($step['mountedMovement']??false)!==true)return;
    $tokens=onlineSceneTokensForLights($connection,$records,$pending,$sceneId);$mount=null;foreach($tokens as $token)if($token['id']===$source['mountedOnTokenId'])$mount=$token;
    if($mount===null)rejectOnlineCommand($connection,403,'Vous ne pilotez pas cette monture.','ability_mount_pilot_required');
    $controller=onlineTokenControllerIdFromRecords($connection,$records,$mount);$pilot=$controller===''?onlineMountPilot($tokens,$mount):null;if($pilot!==null)$controller=onlineTokenControllerIdFromRecords($connection,$records,$pilot);
    if($controller!==$accountId)rejectOnlineCommand($connection,403,'Vous ne pilotez pas cette monture.','ability_mount_pilot_required');
}

function onlineComplexAbilityRequestSignature(array $arguments): string
{
    $action = ($arguments['action'] ?? '') === 'start' ? 'start' : 'command';
    return onlineCommandRequestSignature('ability-complex', $action === 'start' ? [
        'action' => 'start',
        'sceneId' => (string) ($arguments['sceneId'] ?? ''),
        'layerId' => (string) ($arguments['layerId'] ?? 'ground'),
        'sourceTokenId' => (string) ($arguments['sourceTokenId'] ?? ''),
        'abilityId' => (string) ($arguments['abilityId'] ?? ''),
        'targetTokenId' => (string) ($arguments['targetTokenId'] ?? ''),
        'rollMode' => normalizeOnlineRollMode($arguments['rollMode'] ?? 'normal'),
        'modifier' => normalizeOnlineD100Modifier($arguments['modifier'] ?? 0),
        'modifierMode' => ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold',
        'initialSelection' => $arguments['initialSelection'] ?? null,
        'chargeSelection' => $arguments['chargeSelection'] ?? null,
        'movementSelection' => $arguments['movementSelection'] ?? null,
        ...(array_key_exists('openingOppositionMode', $arguments) ? ['openingOppositionMode' => $arguments['openingOppositionMode']] : []),
    ] : [
        'action' => 'command',
        'executionId' => (string) ($arguments['executionId'] ?? ''),
        'expectedRevision' => is_numeric($arguments['expectedRevision'] ?? null) ? (int) $arguments['expectedRevision'] : null,
        'command' => is_array($arguments['command'] ?? null) ? $arguments['command'] : [],
    ]);
}

// A receipt prevents another cast; it does not preserve the actor's former
// authority. Project its historical result against current unit ownership.
function onlineComplexAbilityReceiptResult(PDO $connection, array &$records, array $table, string $accountId,
    array $arguments, array $result, bool $isGm, string $authorityRole = ''): array
{
    if ($isGm) return $result;
    if ($authorityRole === 'gm' || ($result['attack']['attackerRole'] ?? '') === 'gm') {
        rejectOnlineCommand($connection, 403, 'Ce reçu privé nécessite le mode MJ.', 'ability_receipt_forbidden');
    }
    onlineAssertAbilityReceiptVisibility($connection, $result, false);
    $records = array_replace($records, applicationDomainRecords($connection));
    $execution = is_array($result['execution'] ?? null) ? $result['execution'] : null;
    $sceneId = (string) ($execution['sceneId'] ?? $result['attack']['sceneId'] ?? $arguments['sceneId'] ?? '');
    $sourceId = (string) ($execution['sourceTokenId'] ?? $result['attack']['sourceTokenId'] ?? $arguments['sourceTokenId'] ?? '');
    $map = applicationDomainPayload($records, 'map:' . $sceneId);
    $source = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $sourceId));
    $participant = !empty($execution['participantOnly']);
    if ($sceneId !== onlineActiveSceneId($table)
        || ($execution['layerId'] ?? $result['attack']['layerId'] ?? onlineTokenLayerId($source, $map)) !== onlineTokenLayerId([], $map)
        || (!$participant && ($source === [] || !empty($source['hidden']) || !onlineTokenOnActiveLayer($source, $map)))) {
        rejectOnlineCommand($connection, 403, 'Cette compétence ne vous est plus accessible.', 'complex_ability_forbidden');
    }
    $ownsSource = !$participant && $source !== [] && onlineTokenControllerIdFromRecords($connection, $records, $source) === $accountId;
    if (!$ownsSource && !$participant) {
        rejectOnlineCommand($connection, 403, 'Cette compétence ne vous est plus accessible.', 'complex_ability_forbidden');
    }
    if ($execution !== null) {
        $tokens = onlineComplexAbilitySceneTokens($connection, $records, $sceneId, $map, $accountId, false);
        if (!$participant && !in_array($sourceId, array_column($tokens, 'id'), true)) {
            rejectOnlineCommand($connection, 403, 'Cette compétence ne vous est plus accessible.', 'complex_ability_forbidden');
        }
        // An execution remembers its launch controller; a transferred unit must
        // not turn that historical field into a current read permission.
        $execution['controllerAccountId'] = $ownsSource ? $accountId : '';
        $projected = publicApplicationComplexAbilityExecution($execution, $accountId, false, $tokens);
        if ($projected === null && $participant) {
            foreach ($tokens as $token) {
                if (($token['controllerAccountId'] ?? '') !== $accountId) continue;
                $projected = publicApplicationComplexAbilityExecution($execution, $accountId, false, $tokens, (string) $token['id']);
                if ($projected !== null) break;
            }
        }
        if ($projected === null) {
            rejectOnlineCommand($connection, 403, 'Cette compétence ne vous est plus accessible.', 'complex_ability_forbidden');
        }
        $result['execution'] = $projected;
    }
    return $result;
}

function onlineComplexAbilitySceneTokens(
    PDO $connection,
    array &$records,
    string $sceneId,
    array $map,
    string $accountId,
    bool $isGm,
    array $pending = [],
    bool $recordsLoaded = false
): array {
    if (!$recordsLoaded) $records = array_replace($records, applicationDomainRecords($connection));
    $enhancementState = onlineAttackEnhancementState($connection, $records, $pending, $sceneId);
    $equipmentState = onlineEquipmentState($connection, $records, $recordsLoaded ? $pending : [], $sceneId, $map);
    $tokens = [];
    foreach ($records as $key => $_record) {
        if (!str_starts_with($key, 'token:' . $sceneId . ':')) continue;
        $token = onlineLightPendingDomainPayload($records, $pending, $key);
        if ($token === [] || !onlineTokenOnActiveLayer($token, $map)) continue;
        $characterId = (string) ($token['characterId'] ?? '');
        $character = $characterId !== '' ? onlineLightPendingDomainPayload($records, $pending, 'character:' . $characterId) : [];
        if ($character !== []) $token = synchronizeOnlineCharacterToken($token, $character);
        if (!$isGm && ($token['hidden'] ?? false) === true
            && onlineTokenControllerIdFromRecords($connection, $records, $token) !== $accountId) continue;
        if (!$isGm && onlineTokenControllerIdFromRecords($connection, $records, $token) !== $accountId
            && !onlineAttackTargetVisible($connection, $records, $map, $token, $accountId, $sceneId)) continue;
        $token['controllerAccountId'] = onlineTokenControllerIdFromRecords($connection, $records, $token);
        $sheet = unitUsesCharacterSheet($token) && $character !== [] ? $character : null;
        $token['stats'] = applicationEnhancedStatRows($token, $enhancementState, $sceneId, $sheet);
        $token = applicationElementalResistanceTarget($token, $enhancementState, $sceneId, $sheet);
        $token['weaponAttacks']=abilityEquipmentAttackRows($token['weaponAttacks']??[],$token,$equipmentState);
        $tokens[] = $token;
    }
    return $tokens;
}

function publicApplicationComplexAbilityExecution(
    array $execution,
    string $accountId,
    bool $isGm,
    array $tokens,
    string $participantTokenId = ''
): ?array
{
    if($isGm)return [...$execution,'ownedByYou'=>($execution['controllerAccountId']??'')===$accountId,'participantOnly'=>false];
    if((string)($execution['controllerAccountId']??'')===$accountId){unset($execution['defenseGate']['parties']);$visibleIds=array_column($tokens,'id');if(array_diff($execution['defenseGate']['targetTokenIds']??[],$visibleIds)!==[])unset($execution['defenseGate']);return [...$execution,'ownedByYou'=>true,'participantOnly'=>false];}
    unset($execution['defenseGate'],$execution['chargeView'],$execution['sourceSight']);
    $step = $execution['workflow']['steps'][$execution['currentStepIndex'] ?? -1] ?? null;
    if (($step['type'] ?? '') === 'allocated-attacks' || $participantTokenId !== '') {
        $allocatedStep = ($step['type'] ?? '') === 'allocated-attacks' ? $step : null;
        if (!is_array($allocatedStep) && $participantTokenId !== '') foreach (array_reverse($execution['workflow']['steps'] ?? []) as $candidateStep) {
            if (($candidateStep['type'] ?? '') !== 'allocated-attacks') continue;
            $candidateState = $execution['stepStates'][$candidateStep['id']] ?? null;
            if (in_array($participantTokenId, array_column(is_array($candidateState['targets'] ?? null) ? $candidateState['targets'] : [], 'tokenId'), true)) { $allocatedStep = $candidateStep; break; }
        }
        if (is_array($allocatedStep)) {
            $allocatedState = $execution['stepStates'][$allocatedStep['id']] ?? [];
            $targetId = $participantTokenId !== '' ? $participantTokenId : (($allocatedState['awaitingAwareness'] ?? false) ? ($allocatedState['pendingTargetTokenId'] ?? '') : '');
            foreach (is_array($allocatedState['targets'] ?? null) ? $allocatedState['targets'] : [] as $candidate) {
                if (($candidate['tokenId'] ?? '') !== $targetId || $targetId === '') continue;
                $token = applicationComplexAbilityTokenById($tokens, $targetId);
                if (!is_array($token) || (string) ($token['controllerAccountId'] ?? $token['controllerPlayerId'] ?? '') !== $accountId) return null;
                return [...$execution, 'castGate' => null, 'controllerAccountId' => '', 'controllerName' => '', 'ownedByYou' => false, 'participantOnly' => true,
                    'events' => [], 'stepStates' => [$allocatedStep['id'] => [
                        'status' => $allocatedState['status'] ?? 'pending', 'targets' => [$candidate],
                        'pendingTargetTokenId' => $targetId, 'awaitingAwareness' => ($allocatedState['awaitingAwareness'] ?? false) === true,
                        'awaitingAttack' => ($allocatedState['awaitingAttack'] ?? false) === true,
                    ]]];
            }
        }
    }
    if ((!is_array($step) || ($step['type'] ?? '') !== 'defense-series') && $participantTokenId !== '') {
        foreach (array_reverse($execution['workflow']['steps'] ?? []) as $candidateStep) {
            if (($candidateStep['type'] ?? '') !== 'defense-series') continue;
            $candidateState = $execution['stepStates'][$candidateStep['id']] ?? null;
            foreach (is_array($candidateState['targets'] ?? null) ? $candidateState['targets'] : [] as $candidateTarget) {
                if (($candidateTarget['tokenId'] ?? '') === $participantTokenId) { $step = $candidateStep; break 2; }
            }
        }
    }
    if (!is_array($step) || ($step['type'] ?? '') !== 'defense-series') return null;
    $state = $execution['stepStates'][$step['id']] ?? null;
    if (!is_array($state)) return null;
    $target = null;
    foreach (is_array($state['targets'] ?? null) ? $state['targets'] : [] as $candidate) {
        if (!is_array($candidate)) continue;
        if ($participantTokenId !== '' ? ($candidate['tokenId'] ?? '') === $participantTokenId : ($candidate['status'] ?? '') === 'pending') {
            $target = $candidate; break;
        }
    }
    if (!is_array($target)) return null;
    $token = applicationComplexAbilityTokenById($tokens, $target['tokenId'] ?? '');
    if (!is_array($token) || (($token['ownedByYou'] ?? false) !== true
        && (string) ($token['controllerAccountId'] ?? $token['controllerPlayerId'] ?? '') !== $accountId)) return null;
    $sourceState = $execution['stepStates'][$step['sourceStepId']] ?? null;
    $allocation = null;
    foreach (is_array($sourceState['allocations'] ?? null) ? $sourceState['allocations'] : [] as $candidate) {
        if (is_array($candidate) && ($candidate['tokenId'] ?? '') === ($target['tokenId'] ?? '')) { $allocation = $candidate; break; }
    }
    $projected = $execution;
    $projected['castGate'] = null;
    $projected['controllerAccountId'] = '';
    $projected['controllerName'] = '';
    $projected['ownedByYou'] = false;
    $projected['participantOnly'] = true;
    $projected['events'] = [];
    $projected['stepStates'] = [
        ...($allocation === null ? [] : [$step['sourceStepId'] => ['status' => 'completed', 'allocations' => [$allocation]]]),
        $step['id'] => ['status' => $state['status'] ?? 'pending', 'targets' => [$target]],
    ];
    return $projected;
}

function onlineBloodSphereAttackHit(PDO $connection, array &$records, array &$pending, array $identity,
    array $source, array $target, array $attack): array
{
    $sceneId = $attack['sceneId'];
    $stat = applicationBestAbilityCastingStat(onlineEnhancedStatRows($connection, $records, $pending, $source, $sceneId));
    if ($stat === null) {
        rejectOnlineCommand($connection, 409, 'Aucune caractéristique ne permet le jet d’attaque de cette orbe.', 'attack_stat_missing');
    }
    $state = onlineAttackEnhancementState($connection, $records, $pending, $sceneId);
    $state['devices'] = $pending['devices']['payload'] ?? applicationDomainPayload($records, 'devices');
    $threshold = max(0, min(100, (int) $stat['value']));
    $blindAttackPenalty = applicationBlindAttackPenalty($source);
    $penalty = applicationTimedAttackPenalty($state, $source, $target['id'], $sceneId) + $blindAttackPenalty;
    $resultModifier = normalizeOnlineD100Modifier(-applicationPredatoryResultBonus($source, $target['id'], 'attack')
        - applicationAttackResultBonus($source, $state, $sceneId) + $blindAttackPenalty);
    $formula = '1d100' . ($resultModifier < 0 ? (string) $resultModifier : ($resultModifier > 0 ? '+' . $resultModifier : ''));
    $mode = applicationOverdriveRollMode($source, $state, $sceneId, $stat['id'], 'normal');
    onlineCloseFixedEscapeWindows($connection, $records, $pending, $source['id'], $sceneId);
    $rolled = onlineRollFormulaWithMode($formula, $mode, $threshold, -$penalty, true);
    $outcome = classifyOnlineD100Outcome($rolled['rawD100'] ?? null, $threshold, -$penalty, $resultModifier, true, true,
        applicationRollCriticalFailureProtected($source, $state, $sceneId));
    applyOnlineD100ResultToRoll($rolled, $outcome);
    $outcome['bestStat'] = true;
    $characterId = applicationAbilityCastingOwner($source)['characterId'];
    $sheet = $characterId === '' ? null : ($pending['character:' . $characterId]['payload']
        ?? applicationDomainPayload($records, 'character:' . $characterId));
    $fatigue = onlineStatFatigueDetails($source, $stat['id'], $sheet, $stat['timedBonus'] ?? 0);
    if ($fatigue !== null) $outcome['fatigue'] = $fatigue;
    $roll = onlineRollEntry($identity, $rolled, $attack['attackName'] . ' · ' . $stat['label'], $attack['sourceName'], $outcome);
    $roll = onlineAbilityRollVisibility($roll, $source, $identity, $attack['visibility'] === 'public', $sceneId, $source['id']);
    onlineRecordCharacterLuckD100($connection, $records, $pending, $identity, $characterId, $rolled);
    onlineAwardNaturalJoker($connection, $records, $pending, $source, $roll, $outcome, $sceneId);
    $appearance = onlineDiceAppearance($source, ($source['controllerPlayerId'] ?? '') !== '', $sheet);
    $roll['diceAppearance'] = $appearance;
    $roll['mapEvent'] = ['kind'=>'roll','label'=>'Jet ATK','sceneId'=>$sceneId,'layerId'=>$attack['layerId'],
        'attackId'=>$attack['id'],'tokenId'=>$source['id'],'anchorTokenId'=>$source['id'],'sourceTokenId'=>$source['id'],
        'targetTokenId'=>$target['id'],'value'=>$outcome['result'] ?? $rolled['total'],'tone'=>$outcome['code'],'diceAppearance'=>$appearance];
    return ['hitRoll'=>$roll,'hit'=>['rollId'=>$roll['id'],'diceAppearance'=>$appearance,'label'=>$roll['label'],
        'characterName'=>$roll['characterName'],'statId'=>$stat['id'],'statLabel'=>$stat['label'],'raw'=>$rolled['rawD100'],
        'total'=>$rolled['total'],'formula'=>$rolled['formula'],'breakdown'=>$rolled['breakdown'],
        'rollMode'=>$rolled['rollMode'] ?? 'normal','selectedIndex'=>$rolled['selectedIndex'] ?? 0,
        'attempts'=>$rolled['attempts'] ?? [],'outcome'=>$outcome]];
}

// Charge spending and attack creation share the enclosing command transaction.
// All subsequent defenses use the ordinary authoritative attack resolver.
function onlineCounterDamageAttack(PDO $connection, array &$records, array &$pending, array $identity,
    array $execution, array $use, string $requestId, bool $isGm): array
{
    $now = (int) floor(microtime(true) * 1000);
    $sceneId = $execution['sceneId'];
    $source = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $execution['sourceTokenId']));
    $targetKey = onlineTokenDomainKey($sceneId, $use['targetTokenId']);
    $target = applicationDomainPayload($records, $targetKey);
    $option = null;
    foreach ($execution['workflow']['steps'][$execution['currentStepIndex']]['spendOptions'] as $candidate) if ($candidate['id'] === $use['optionId']) $option = $candidate;
    $table = applicationDomainPayload($records, 'table');
    $attack = [
        'id' => 'attack-' . randomToken(12), 'requestId' => $requestId, 'sceneId' => $sceneId, 'layerId' => $execution['layerId'],
        'sourceTokenId' => $execution['sourceTokenId'], 'sourceName' => $source['name'] ?? $execution['sourceName'],
        'targetTokenId' => $use['targetTokenId'], 'targetName' => $target['name'] ?? 'Cible', 'accountId' => (string) $identity['id'],
        'attackerRole' => $isGm ? 'gm' : 'player', 'playerName' => $identity['display_name'] ?? 'Joueur',
        'visibility' => $isGm && !onlineGmTokenVisibleToPlayers($connection, $records, $table, $source, $sceneId) ? 'gm' : 'public',
        'attackName' => substr($execution['abilityName'] . ' · ' . ($option['label'] ?? 'Charge'), 0, 120),
        'attackKind' => 'ability', 'attackId' => $execution['abilityId'], 'counterExecutionId' => $execution['id'],
        ...(!empty($execution['echoParentId']) ? ['echoParentId' => $execution['echoParentId']] : []),
        ...(!empty($execution['echoParentId']) && !empty($execution['echoAreaRadiusCells']) ? ['areaRadiusCells' => $execution['echoAreaRadiusCells']] : []),
        'opposed' => ($use['opposed'] ?? false) === true,
        ...(onlineWantsTotalOpposition($use) ? ['oppositionMode'=>'total'] : []),
        'defenderAccountId' => $target !== [] ? onlineTokenControllerIdFromRecords($connection, $records, $target) : '',
        'damageFormula' => $use['effect']['formula'], 'damageType' => $use['effect']['damageType'], ...applicationOptionalDamageElement($use['effect']), 'damageRollMode' => 'normal', 'damagePercent' => 100,
        'hit' => ['raw' => null, 'total' => null, 'formula' => '', 'statId' => '', 'statLabel' => 'Sans jet', 'breakdown' => 'Lancement sans jet',
            'diceAppearance' => onlineDiceAppearance($source, ($source['controllerPlayerId'] ?? '') !== ''),
            'outcome' => ['automatic' => true, 'success' => true, 'code' => 'success', 'label' => 'SANS JET', 'raw' => null, 'threshold' => null]],
        'damage' => [], 'finalDamage' => 0, 'onHitConditions' => [], 'createdAt' => $now,
    ];
    if(empty($execution['echoParentId'])){$enhanced=applicationEnhancedAttackDamage(['formula'=>$attack['damageFormula'],'damageType'=>$attack['damageType']],$source,onlineAttackEnhancementState($connection,$records,$pending,$sceneId),$sceneId);$attack['damageFormula']=$enhanced['formula'];$attack['damageType']=$enhanced['damageType'];if(isset($enhanced['damageComponents']))$attack['damageComponents']=$enhanced['damageComponents'];}
    $parties = onlinePendingAttackParties($connection, $records, $attack);
    $target = $parties['target'];
    if (!is_numeric($target['maxHp'] ?? null) || (float) $target['maxHp'] <= 0 || onlineTokenIsDead($target, $parties['targetController'] !== '')) {
        rejectOnlineCommand($connection, 409, 'Cette cible est morte ou ne possède pas de points de vie.', 'complex_ability_effect_target_dead');
    }
    if (applicationIsBloodSphereExecution($execution)) {
        $attack = [...$attack, ...onlineBloodSphereAttackHit($connection, $records, $pending, $identity, $parties['source'], $target, $attack)];
    }
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $receipts = onlineRetainedAttackReceipts($activity, $now);
    if (count($receipts) >= XAR_ATTACK_RECEIPT_MAXIMUM) rejectOnlineCommand($connection, 429, 'Le journal de sécurité des attaques est plein.', 'attack_receipt_capacity');
    $attack['opposed'] = $attack['opposed'] && (float) ($target['hp'] ?? 0) > 0;
    $hitOutcome = $attack['hit']['outcome'];
    $remarkable = ($hitOutcome['requiresGmValidation'] ?? false) === true;
    $breaksOpposition = ($hitOutcome['breaksOpposition'] ?? false) === true;
    if ($attack['opposed'] && $breaksOpposition) {
        $attack['opposition'] = ['skipped'=>true, 'reason'=>'immediate-outcome', 'requiresGmValidation'=>true];
    }
    if (!$hitOutcome['success']) $attack['status'] = 'missed';
    elseif ($attack['opposed'] && !$breaksOpposition) $attack['status'] = 'awaiting-opposition';
    else {
        ['rolled' => $rolled, 'damage' => $damage] = onlineRollAttackDamage($attack, $target,null,onlineAttackEnhancementState($connection,$records,$pending,$sceneId),$parties['source']);
        $attack['damage'] = [...$damage, 'formula' => $rolled['formula'], 'breakdown' => $rolled['breakdown']];
        $attack['finalDamage'] = $damage['finalDamage'];
        $attack['damageRoll'] = onlineRollEntry($identity, $rolled, $attack['attackName'] . ' · Dégâts', $attack['sourceName']);
        $initiative = applicationDomainPayload($records, 'initiative:' . $sceneId);
        if ($damage['finalDamage'] <= 0) $attack['status'] = 'blocked';
        elseif ($remarkable) $attack['status'] = 'applied';
        elseif (($initiative['active'] ?? false) === true || !empty($execution['echoParentId']) && !empty($execution['echoApproved'])) {
            $health = applyOnlineAttackDamage($connection, $records, $pending, $targetKey, $target, $damage['finalDamage'], true, [...$damage, 'damageType' => $attack['damageType']]);
            $attack = onlineRecordAttackGuard($attack, $health);
            $attack['status'] = $health['appliedDamage'] > 0 ? 'applied' : 'blocked';
        } else $attack['status'] = 'pending';
    }
    if ($remarkable) {
        $attack['provisionalStatus'] = $attack['status'];
        $attack['status'] = 'pending';
        $attack['validationKind'] = 'outcome';
    }
    $activity = $pending['activity']['payload'] ?? $activity;
    if (in_array($attack['status'], ['pending', 'awaiting-opposition'], true)) {
        if (count($activity['pendingAttacks'] ?? []) >= XAR_PENDING_ATTACK_MAXIMUM) rejectOnlineCommand($connection, 409, 'La file des attaques en attente est pleine.', 'pending_attack_capacity_reached');
        $activity['pendingAttacks'][] = $attack;
    }
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    $attack = applyOnlineAttackConditions($connection, $records, $pending, $attack);
    $attack = onlineFinalizeAttackDamageRoll($attack);
    $activity = $pending['activity']['payload'] ?? $activity;
    $activity = onlineMergeAttackActivityRolls($activity, $attack, applicationDomainPayload($records, 'initiative:' . (string) ($attack['sceneId'] ?? '')));
    foreach ($activity['pendingAttacks'] ?? [] as $index => $entry) if (($entry['id'] ?? '') === $attack['id']) $activity['pendingAttacks'][$index] = $attack;
    $receipts[] = ['requestId' => $requestId, 'accountId' => (string) $identity['id'],
        'requestSignature' => onlineCommandRequestSignature('counter-spend', [$execution['id'], $execution['revision']]),
        'expiresAt' => $now + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS, 'attack' => $attack];
    $activity['attackReceipts'] = $receipts;
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, ['kind' => 'attack', 'attackId'=>$attack['id'],
        'characterName' => $attack['sourceName'], 'targetName' => $attack['targetName'],
        'summary' => $attack['sourceName'] . ' attaque ' . $attack['targetName'] . ' avec ' . $attack['attackName'],
        'detail' => $attack['status'] === 'awaiting-opposition' ? 'Orbe consommé · jet de défense demandé' : onlineAttackHistoryDetail($attack)]);
    if ($attack['status'] === 'applied') onlineAppendAppliedDamageAction($connection, $records, $pending, $identity, $attack);
    $attack=onlineApplyAttackEchoes($connection, $records, $pending, $attack);
    if(applicationAttackVisualWaitsForDamage($activity,$attack)&&in_array($attack['status'],['applied','blocked'],true)){
        $visualState=onlineEquipmentState($connection,$records,$pending,$sceneId);$visualMap=[...$visualState['map'],'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)];
        $activity=$pending['activity']['payload']??$activity;appendApplicationAttackVisualEvent($activity,$attack,$visualMap,$visualState['items']);queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    } else {
        $activity = $pending['activity']['payload'] ?? $activity;
        onlineAppendConcludedEnemyAttackVisual($connection, $records, $pending, $activity, $attack, $source, $target);
    }
    return $attack;
}

function onlineUseComplexAbility(
    PDO $connection,
    array &$records,
    array &$pending,
    array $table,
    array $identity,
    array $arguments,
    bool $isGm,
    ?array $continuation = null,
    array $authority = []
): array {
    $accountId = (string) ($identity['id'] ?? '');
    $requestId = trim((string) ($arguments['requestId'] ?? ''));
    if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
        rejectOnlineCommand($connection, 400, 'Actualisez le client pour sécuriser cette compétence complexe.', 'invalid_complex_ability_request');
    }
    $plannedChild = ($authority['plannedStrikeChild'] ?? false) === true;
    $signature = onlineComplexAbilityRequestSignature($arguments);
    $defenseApproval=$authority['defenseApproval']??$continuation['plan']['defenseApproval']??null;
    if (!$plannedChild) $records=array_replace($records,applicationDomainRecords($connection,['activity']));
    $deferredActivity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    $receipt=$plannedChild ? null : applicationAttackReceiptByRequest($connection,$deferredActivity,$requestId,applicationResourceReceiptClock());
    if(($receipt['attack']['areaGate']['kind']??'')==='complex-start'){
        if(($receipt['accountId']??'')!==$accountId)rejectOnlineCommand($connection,403,'Cette demande appartient à un autre intervenant.','defense_receipt_forbidden');
        if($receipt['requestSignature']!==$signature)rejectOnlineCommand($connection,409,'Cette référence désigne une autre préparation.','defense_receipt_mismatch');
        $attack=$receipt['attack'];$execution=null;foreach($deferredActivity['abilityExecutions']??[]as$entry)if($entry['id']===($attack['areaGate']['executionId']??''))$execution=$entry;
        $result=['attack'=>$isGm?$attack:publicOnlineAttackResult($attack,true,false),'pendingAreaGate'=>$attack['status']==='pending','execution'=>$execution,'deduplicated'=>true,'rolls'=>[]];
        return onlineComplexAbilityReceiptResult($connection,$records,$table,$accountId,$arguments,$result,$isGm,(string)($attack['attackerRole']??''));
    }
    $receiptContext = $continuation === null && !$plannedChild ? onlinePersistentCommandReceipt(
        $connection, $records, 'ability-workflow', $requestId, $accountId, $signature, 'complex_ability'
    ) : [];
    if (is_array($receiptContext['receipt'] ?? null)) {
        $result = onlineComplexAbilityReceiptResult($connection, $records, $table, $accountId, $arguments,
            $receiptContext['receipt']['result'], $isGm, (string) ($receiptContext['receipt']['authoritySignature'] ?? ''));
        return [...$result, 'deduplicated' => true];
    }
    if (!$plannedChild) $records = array_replace($records, applicationDomainRecords($connection));
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $activity['abilityExecutions'] = trimApplicationComplexAbilityExecutions($activity['abilityExecutions'] ?? []);
    $action = ($arguments['action'] ?? '') === 'start' ? 'start' : 'command';
    $now = (int) floor(microtime(true) * 1000);

    if ($action === 'start') {
        $sceneId = trim((string) ($arguments['sceneId'] ?? ''));
        $published = $sceneId === onlineActiveSceneId($table);
        $privateScene = $isGm && !$published;
        if ($sceneId === '' || (!$isGm && !$published)
            || ($privateScene && applicationDomainPayload($records, 'scene:' . $sceneId) === [])) {
            rejectOnlineCommand($connection, 409, 'La scène a changé. Rouvrez la compétence.', 'stale_scene');
        }
        if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true) {
            rejectOnlineCommand($connection, 423, 'La table est verrouillée.', 'table_locked');
        }
        $map = applicationDomainPayload($records, 'map:' . $sceneId);
        if ($privateScene && $map === []) {
            rejectOnlineCommand($connection, 409, 'La carte de cette scène n’est plus disponible.', 'stale_scene');
        }
        $sourceKey = onlineTokenDomainKey($sceneId, $arguments['sourceTokenId'] ?? '');
        $source = applicationDomainPayload($records, $sourceKey);
        $controllerId = $source === [] ? '' : onlineTokenControllerIdFromRecords($connection, $records, $source);
        if ($source === [] || !onlineTokenOnActiveLayer($source, $map)
            || (!empty($arguments['layerId']) && $arguments['layerId'] !== onlineTokenLayerId($source, $map))
            || (!$isGm && (($source['hidden'] ?? false) === true || $controllerId !== $accountId))) {
            rejectOnlineCommand($connection, 403, 'Ce pion ne vous appartient pas ou a changé de niveau.', 'ability_source_forbidden');
        }
        $owner = applicationAbilityCastingOwner($source);
        $character = $owner['characterId'] !== '' ? applicationDomainPayload($records, 'character:' . $owner['characterId']) : [];
        $rules = $character !== [] ? synchronizeOnlineCharacterToken($source, $character) : $source;
        $rules['controllerPlayerId'] = $controllerId;
        $abilities = normalizeOnlineAbilities($rules['abilities'] ?? []);
        $abilityIndex = findEntryIndex($abilities, (string) ($arguments['abilityId'] ?? ''));
        $ability = $abilityIndex >= 0 ? $abilities[$abilityIndex] : null;
        if (!is_array($ability) || ($ability['effect'] ?? '') !== 'complex') {
            rejectOnlineCommand($connection, 404, 'Cette compétence complexe n’existe plus.', 'complex_ability_missing');
        }
        $first = $ability['workflow']['steps'][0] ?? [];
        $choosesOpeningOpposition = ($ability['rulePreset']['id'] ?? '') === 'inho-final-chain';
        $openingOppositionMode = null;
        if (array_key_exists('openingOppositionMode', $arguments)) {
            $openingOppositionMode = $arguments['openingOppositionMode'];
            if (!$choosesOpeningOpposition || !in_array($openingOppositionMode, ['none', 'manual', 'total'], true)
                || (($ability['noDefensePossible'] ?? false) === true && $openingOppositionMode !== 'none')) {
                rejectOnlineCommand($connection, 400, 'Le choix d’opposition de cette compétence est invalide.', 'complex_opening_opposition_invalid');
            }
        }
        if ($choosesOpeningOpposition) $openingOppositionMode ??= 'none';
        if ($continuation === null && !empty($first['firstGateAtCast']) && !empty($arguments['targetTokenId'])) {
            $target = applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$arguments['targetTokenId']));
            $viewMap=[...$map,'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)];
            $vision=onlineAbilitySourceVisibility($viewMap,$source,$character?:null,$sceneId);
            if ($target===[]||!$vision['token']($target)) {
                rejectOnlineCommand($connection,403,'Cette cible n’est pas visible par le lanceur.','attack_target_hidden');
            }
        }
        $initialMovement = ($first['type'] ?? '') === 'movement' ? $first : null;
        if($initialMovement===null)foreach($ability['workflow']['steps'] as $step)if(($step['charge']['targetStepId']??null)===($first['id']??'')){$initialMovement=$step;break;}
        if($initialMovement!==null)onlineAssertAbilityMountPilot($connection,$records,$pending,$source,[...$initialMovement,'mountedMovement'=>$initialMovement['mountedMovement']??$ability['mountedMovement']??false],$sceneId,$accountId,$isGm);
        $initiative = applicationDomainPayload($records, 'initiative:' . $sceneId);
        $steps = $ability['workflow']['steps'];
        $combatActive = ($initiative['active'] ?? false) === true;
        $combatId = $combatActive ? trim((string) ($initiative['combatId'] ?? '')) : '';
        $persistentCounters = array_filter($steps, static fn(array $step): bool => $step['type'] === 'counter' && $step['combatPersistent']);
        $requiresCombat = array_filter($steps, static fn(array $step): bool => $step['type'] === 'guard')
            || array_filter($persistentCounters, static fn(array $step): bool => $combatActive || empty($step['activateOutsideCombat']));
        if ($requiresCombat && $combatId === '') {
            rejectOnlineCommand($connection, 409, 'Cette compétence exige un combat actif.', 'complex_ability_combat_required');
        }
        if ($persistentCounters !== [] && $combatId !== '') foreach ($activity['abilityExecutions'] as $execution) {
            if (($execution['sceneId'] ?? '') === $sceneId && ($execution['sourceTokenId'] ?? '') === ($source['id'] ?? '')
                && ($execution['abilityId'] ?? '') === ($ability['id'] ?? '') && ($execution['combatId'] ?? '') === $combatId) {
                rejectOnlineCommand($connection, 409, 'Ce sort a déjà été activé pendant ce combat.', 'complex_ability_combat_once');
            }
        }
        if ($continuation === null && applicationAbilitySourceDefeated($rules)) {
            rejectOnlineCommand($connection, 409, 'Un pion KO ou mort ne peut lancer une compétence.', 'ability_source_defeated');
        }
        foreach ($activity['abilityExecutions'] as $execution) {
            if (($execution['status'] ?? '') === 'active' && ($execution['sceneId'] ?? '') === $sceneId
                && ($execution['sourceTokenId'] ?? '') === ($source['id'] ?? '')
                && ($execution['abilityId'] ?? '') === ($ability['id'] ?? '')) {
                rejectOnlineCommand($connection, 409, 'Cette compétence est déjà en cours. Reprenez son exécution existante.', 'complex_ability_already_active');
            }
        }
        if (count(array_filter($activity['abilityExecutions'], static fn(array $entry): bool => ($entry['status'] ?? '') === 'active')) >= 30) {
            rejectOnlineCommand($connection, 429, 'La table contient déjà trop de compétences complexes actives.', 'complex_ability_active_capacity');
        }
        if ($continuation === null) onlineAssertAbilityValidationAvailable($connection, $activity, $ability, $rules);
        if(array_filter($ability['workflow']['steps']??[],static fn($s)=>($s['type']??'')==='movement')){$lock=applicationAbilityMovementLock($activity['abilityExecutions'],$sceneId,$source['id'],onlineSceneTokensForLights($connection,$records,$pending,$sceneId),null,$activity['abilityMovementLeases']??[]);if($lock!==null)rejectOnlineCommand($connection,409,$lock['label'],'ability_movement_locked');}
        $plan = $continuation['plan'] ?? onlinePrepareAbilityCasting(
            $connection, $ability, $rules, $sceneId,
            applicationDomainPayload($records, 'initiative:' . $sceneId), $activity
        );
        if($defenseApproval!==null)onlineAssertDeferredDefenseParties($connection,$records,$pending,['areaGate'=>$defenseApproval['gate'],'sceneId'=>$sceneId,'sourceTokenId'=>$source['id']],$defenseApproval['defenseTokenIds']);
        $emptyPathSelection=false;
        $bodyCharge=applicationIsBodyCharge($ability);
        $sourceSightPath=!empty($ability['workflow']['steps'][0]['pathStrike']['staged'])
            && ($defenseApproval===null||($defenseApproval['gate']['sourceSight']??false)===true);
        if($bodyCharge&&$defenseApproval!==null){
            $selection=$arguments['initialSelection']??$arguments['chargeSelection']??[];
            $finalId=$selection['allocations'][0]['tokenId']??'';
            $selection['pathTargetTokenIds']=array_values(array_diff($defenseApproval['gate']['targetTokenIds'],[$finalId]));
            $arguments['initialSelection']=$selection;
        }
        if($continuation===null&&($ability['noDefensePossible']??false)!==true){
            try{$preview=onlineComplexDefensePreview($connection,$records,$pending,$identity,$arguments,$ability,$source,$sceneId,$map,$isGm,$sourceSightPath,$defenseApproval['gate']??[]);}catch(ApplicationComplexAbilityException $error){rejectOnlineCommand($connection,$error->httpStatus,$error->getMessage(),$error->errorCode);}catch(RuntimeException $error){rejectOnlineCommand($connection,$error->getCode()?:400,$error->getMessage(),'complex_defense_preparation_invalid');}
            if($preview!==null){
                if($defenseApproval!==null){
                    $currentIds=array_column($preview['targets'],'id');
                    if((!$bodyCharge&&!onlineDefenseIdsEqual($currentIds,$defenseApproval['gate']['targetTokenIds']))||canonicalApplicationDomainValue($ability)!==canonicalApplicationDomainValue($defenseApproval['gate']['definition']))rejectOnlineCommand($connection,409,'Les cibles ou la compétence ont changé depuis l’aperçu.','complex_defense_selection_changed');
                    if($bodyCharge){
                        $defenseApproval['gate']['targetTokenIds']=$currentIds;
                        $defenseApproval['defenseTokenIds']=array_values(array_intersect($defenseApproval['defenseTokenIds'],$currentIds));
                    }
                }
                elseif($preview['targets']!==[])return onlineQueueDeferredDefenseGate($connection,$records,$pending,$identity,$arguments,['kind'=>'complex-start','source'=>$source,'definition'=>$ability,'sceneId'=>$sceneId,'map'=>$map,'targets'=>$preview['targets'],'isGm'=>$isGm,'visible'=>!$privateScene,'requestSignature'=>$signature,'sourceSight'=>$sourceSightPath,...(isset($preview['pathStrikeFingerprint'])?['pathStrikeFingerprint'=>$preview['pathStrikeFingerprint']]:[])]);
                // Removing an allocated strike stop changes the computed route. The preview above
                // still validates the saved destination, waypoints, remaining targets and distance.
                if ($defenseApproval !== null && empty($defenseApproval['gate']['removedTargetTokenIds'])
                    && isset($preview['pathStrikeFingerprint'])
                    && ($defenseApproval['gate']['pathStrikeFingerprint'] ?? '') !== $preview['pathStrikeFingerprint']) {
                    rejectOnlineCommand($connection, 409, 'Le trajet réel a changé depuis sa préparation.', 'complex_path_strike_changed');
                }
                $emptyPathSelection=!empty($preview['pathStrike'])&&$preview['targets']===[];
            }
        }
        if($defenseApproval!==null)$plan['defenseApproval']=$defenseApproval;
        $sourceVisibleToPlayers = $isGm && onlineGmTokenVisibleToPlayers($connection, $records, $table, $source, $sceneId);
        $cast = $continuation['cast'] ?? onlineAbilityCastingRoll($plan, $rules, $identity, $arguments, onlineTokenLayerId($source, $map), $character, $sourceVisibleToPlayers, (string) ($source['id'] ?? ''));
        if ($privateScene && is_array($cast['roll'] ?? null)) {
            $cast['roll'] = onlinePrivateSceneRoll($cast['roll'], $sceneId);
        }
        if ($continuation === null && ($cast['outcome']['requiresGmValidation'] ?? false) === true) {
            return onlineDeferAbilityCasting($connection, $records, $pending, 'ability.complex', $identity, $arguments, $isGm, $ability, $rules, $plan, $cast, $signature, [], $receiptContext);
        }
        $chainTimersBefore = $activity['actionTimers'] ?? [];
        $cast = onlineCommitAbilityCasting($connection, $records, $pending, $plan, $cast, $rules, $identity, true, $continuation === null);
        if ($continuation !== null && is_array($cast['outcome'] ?? null)) $cast['outcome']['requiresGmValidation'] = false;
        $execution = null;
        if (($cast['success'] ?? false) === true) {
            try {
                $execution = createApplicationComplexAbilityExecution([
                    'id' => 'execution-' . ($defenseApproval !== null ? $requestId : randomToken(12)), 'requestId' => $requestId,
                    'sceneId' => $sceneId, 'layerId' => onlineTokenLayerId($source, $map),
                    'sourcePosition' => applicationAbilityMovementSource($source,[...$map,'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)],($ability['workflow']['steps'][0]['mountedMovement']??$ability['mountedMovement']??false)===true), 'sourceTokenId' => $source['id'] ?? '', 'sourceName' => $source['name'] ?? 'Personnage',
                    'characterId' => $owner['characterId'] ?? '',
                    'controllerAccountId' => $controllerId !== '' ? $controllerId : $accountId,
                    'controllerName' => $identity['display_name'] ?? '', 'ability' => applicationConfiguredStackableAbility($ability), 'cast' => $cast, 'now' => $now,
                    'targetTokenId' => $arguments['targetTokenId'] ?? '',
                    'openingOppositionMode' => $openingOppositionMode,
                    'combatId' => ($persistentCounters !== [] || array_filter($ability['workflow']['steps'], static fn($step) => !empty($step['charge']['staged']))) ? $combatId : '',
                ]);
            } catch (ApplicationComplexAbilityException $error) {
                rejectOnlineCommand($connection, $error->httpStatus, $error->getMessage(), $error->errorCode);
            }
            $execution = onlineRebasePrunedComplexWorkflow($execution, $arguments, $defenseApproval['gate'] ?? []);
            if($sourceSightPath)$execution['sourceSight']=true;
            $currentActivity = is_array($pending['activity']['payload'] ?? null) ? $pending['activity']['payload'] : $activity;
            applicationCaptureChainFailureTimer($execution,$ability,$chainTimersBefore,$currentActivity['actionTimers']??[],applicationDomainPayload($records,'initiative:'.$sceneId));
            onlineEnsurePathStrikeZone($connection,$records,$pending,$execution);
            $currentActivity['abilityExecutions'] = trimApplicationComplexAbilityExecutions([
                ...($currentActivity['abilityExecutions'] ?? []), $execution,
            ]);
            $visualMap=[...$map,'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)];
            $activationVisual=applicationTrustedActivationSpellVisual($ability,['sceneId'=>$sceneId,'source'=>$source,'map'=>$visualMap]);
            if($activationVisual!==null)appendApplicationAbilityCueEvent($currentActivity,normalizeApplicationAbilityCompletionCue(['version'=>1,'spell'=>$activationVisual]),$sceneId,$activationVisual['layerId'],(string)$source['id'],$privateScene||!empty($source['hidden'])||($cast['roll']['visibility']??'')==='gm'?'gm':'public','activation-'.$execution['id']);
            queueOnlineDomainUpsert($pending, $records, 'activity', $currentActivity);
            if($defenseApproval!==null||$emptyPathSelection)$execution=onlineApplyApprovedComplexSelection($connection,$records,$pending,$table,$execution,$arguments,$defenseApproval??['defenseTokenIds'=>[],'gate'=>['targetTokenIds'=>[]],'gm'=>$identity]);
        }
        $actionEntry = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
            'kind' => 'ability-workflow', 'characterName' => $source['name'] ?? 'Personnage',
            'summary' => ($cast['success'] ?? false) ? 'Commence ' . $ability['name'] : 'Échoue à lancer ' . $ability['name'],
            'detail' => ($cast['manaSpent'] ?? 0) . ' mana · ' . ($cast['hpSpent'] ?? 0) . ' PV · +' . ($cast['fatigueGained'] ?? 0) . ' fatigue',
        ]);
        $bundle = onlineAbilityRollBundle($cast);
        $firstStep = $ability['workflow']['steps'][0];
        if (empty($cast['success']) && $firstStep['type'] === 'attack-chain' && !empty($firstStep['firstGateAtCast']) && !empty($arguments['targetTokenId'])) {
            $context = ['id'=>'cast-'.$requestId,'revision'=>0,'sceneId'=>$sceneId,'layerId'=>onlineTokenLayerId($source,$map),
                'sourceTokenId'=>$source['id'],'abilityId'=>$ability['id'],'abilityName'=>$ability['name'],'workflow'=>$ability['workflow'],'currentStepIndex'=>0,'stepStates'=>[]];
            $failed = [...$context,'revision'=>1,'stepStates'=>[$firstStep['id']=>['plan'=>['targetTokenId'=>$arguments['targetTokenId']],
                'rolls'=>[[...($cast['roll']??[]),'rawD100'=>$cast['outcome']['raw'],'success'=>false,'outcomeDetails'=>[...$cast['outcome'],'requiresGmValidation'=>false]]]]]];
            $bundle['rolls'] = [...$bundle['rolls'], ...onlineFailedChainEchoes($connection,$records,$pending,$context,$failed,'prepare-chain',$identity,$isGm)];
        }
        onlineAppendAbilityRollActions($connection, $records, $pending, $identity, $sceneId, $bundle['rolls']);
        $result = ['effect' => 'complex', 'castSucceeded' => ($cast['success'] ?? false) === true, 'cast' => $cast,
            ...$bundle, 'execution' => $execution,...($defenseApproval!==null||$emptyPathSelection?['initialSelectionApplied'=>true]:[])];
        if ($continuation === null) onlineStorePersistentCommandReceipt($records, $pending, $receiptContext, 'ability-workflow', $requestId,
            $accountId, $actionEntry['id'], $sourceKey, $signature, $result, $isGm ? 'gm' : 'player');
        return [...$result, 'deduplicated' => false];
    }

    $executionId = trim((string) ($arguments['executionId'] ?? ''));
    $executionIndex = -1;
    foreach ($activity['abilityExecutions'] as $index => $candidate) {
        if (($candidate['id'] ?? '') === $executionId) { $executionIndex = $index; break; }
    }
    if ($executionIndex < 0) rejectOnlineCommand($connection, 404, 'Cette exécution n’existe plus.', 'complex_ability_execution_missing');
    $current = $activity['abilityExecutions'][$executionIndex];
    $workflowAction = (string) ($arguments['command']['action'] ?? '');
    $currentStep = $current['workflow']['steps'][$current['currentStepIndex'] ?? -1] ?? null;
    $currentStepState = is_array($currentStep) ? ($current['stepStates'][$currentStep['id']] ?? null) : null;
    $participantTokenId = '';
    if (($currentStep['type'] ?? '') === 'defense-series') {
        foreach (is_array($currentStepState['targets'] ?? null) ? $currentStepState['targets'] : [] as $candidateTarget) {
            if (($candidateTarget['status'] ?? '') === 'pending') { $participantTokenId = (string) ($candidateTarget['tokenId'] ?? ''); break; }
        }
    }
    if (($currentStep['type'] ?? '') === 'allocated-attacks' && ($currentStepState['awaitingAwareness'] ?? false) === true) {
        $participantTokenId = (string) ($currentStepState['pendingTargetTokenId'] ?? '');
    }
    $sceneId = (string) ($current['sceneId'] ?? '');
    $published = $sceneId === onlineActiveSceneId($table);
    $privateScene = $isGm && !$published;
    $workflowCommand = is_array($arguments['command'] ?? null) ? $arguments['command'] : [];
    $useJoker = applicationRequestsSpecialSuccess($workflowCommand);
    if ($useJoker && !applicationComplexStepAllowsSpecialSuccess($currentStep ?? [], $workflowAction)) rejectOnlineCommand($connection, 409, 'Le Joker remplace uniquement un jet de réussite de cette étape.', 'joker_step_invalid');
    $jokerRollCount = $workflowCommand['jokerRollCount'] ?? null;
    if (array_key_exists('jokerRollCount', $workflowCommand) && (!$useJoker || ($currentStep['resolutionMode'] ?? '') !== 'batch' || $workflowAction !== 'prepare-chain' || !is_int($jokerRollCount) || $jokerRollCount < 1 || $jokerRollCount > $currentStep['count'])) rejectOnlineCommand($connection, 400, 'Le nombre de Jokers de cette série est invalide.', 'joker_count_invalid');
    $map = applicationDomainPayload($records, 'map:' . $sceneId);
    if (!$isGm && !$published) {
        rejectOnlineCommand($connection, 409, 'La scène ou le niveau a changé. Revenez au contexte du sort ou arrêtez-le.', 'complex_ability_context_changed');
    }
    if ($workflowAction !== 'cancel') {
        if ($sceneId === '' || ($privateScene && ($map === [] || applicationDomainPayload($records, 'scene:' . $sceneId) === []))
            || ($current['layerId'] ?? 'ground') !== onlineTokenLayerId([], $map)) {
            rejectOnlineCommand($connection, 409, 'La scène ou le niveau a changé. Revenez au contexte du sort ou arrêtez-le.', 'complex_ability_context_changed');
        }
        if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true) {
            rejectOnlineCommand($connection, 423, 'La table est verrouillée.', 'table_locked');
        }
    }
    $bodyCharge=applicationIsBodyCharge($current);
    $staged=count(array_filter($current['workflow']['steps'],static fn($s)=>!empty($s['charge']['staged'])||!empty($s['pathStrike']['staged'])))>0;
    $sourceSight=$staged&&($bodyCharge||($current['sourceSight']??false)===true);
    $tokens = onlineComplexAbilitySceneTokens($connection,$records,$sceneId,$map,$accountId,$sourceSight||$isGm,$pending,$plannedChild);
    if($sourceSight){
        $source=applicationComplexAbilityTokenById($tokens,$current['sourceTokenId']);
        if($source!==null)[$tokens,$map]=onlineAbilitySourceMovementView($connection,$records,$pending,$sceneId,$map,$tokens,$source);
    }elseif($staged){
        $visibleIds=array_column($tokens,'id');foreach(onlineSceneTokensForLights($connection,$records,$pending,$sceneId)as$t)if(!in_array($t['id'],$visibleIds,true))$tokens[]=[...$t,'hidden'=>true];
        $source=applicationComplexAbilityTokenById($tokens,$current['sourceTokenId']);$occlusion=applicationActiveMapOcclusionState($map,$tokens);
        if($isGm){$character=applicationDomainPayload($records,'character:'.($source['characterId']??''));$origins=[['x'=>$source['x'],'y'=>$source['y'],'visionDistance'=>onlineTokenVisionDistance($source,$character?:null),'darkVision'=>onlineTokenDarkVision($source,$character?:null),'source'=>'token']];$map['_chargeVisible']=onlineVisiblePathPointTester(applicationActiveMapFogState($map),applicationComputeVisionMask($occlusion,$origins,$map['gridSize']??50));}
        else $map['_chargeVisible']=onlineMapMovementVisibility($connection,$records,$map,$accountId,$sceneId);
    }
    $map['_abilityTimedConditions']=$isGm?[]:onlineDeviceState($connection,$records,$pending)['devices']['timedConditions'];
    if ($workflowAction === 'counter-spend' && ($currentStep['type'] ?? '') === 'counter' && applicationIsBloodSphereExecution($current)) {
        $option = applicationComplexAbilityTokenById($currentStep['spendOptions'], applicationComplexAbilityIdentifier($workflowCommand['optionId'] ?? ''));
        if (in_array($option['effect']['kind'] ?? '', ['damage','guard'], true)) {
            $orbSource=applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$current['sourceTokenId']));
            $target=applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$workflowCommand['targetTokenId'] ?? ''));
            if ($orbSource!==[] && $target!==[]) {
                $key='character:'.($orbSource['characterId']??'');
                $character=$pending[$key]['payload']??applicationDomainPayload($records,$key);
                $viewMap=[...$map,'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)];
                $vision=onlineAbilitySourceVisibility($viewMap,$orbSource,$character?:null,$sceneId);
                if (!$vision['token']($target)) {
                    rejectOnlineCommand($connection,403,'Cette cible n’est pas visible par le lanceur.','attack_target_hidden');
                }
            }
        }
    }

    if($workflowAction==='prepare-target')foreach($current['workflow']['steps'] as $movement)if($movement['id']===($currentStep['sourceStepId']??'')&&!empty($movement['charge']['staged']))onlineAssertAbilityMountPilot($connection,$records,$pending,applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$current['sourceTokenId'])),$movement,$sceneId,$accountId,$isGm);
    if($workflowAction==='resolve-defenses'&&(!$bodyCharge||($workflowCommand['decision']??'')==='approve')){
        if(isset($current['defenseGate']['parties'])){
            $gate=$current['defenseGate'];$allowed=$workflowCommand['defenseTokenIds']??[];
            $chargeFinalId=$bodyCharge&&($gate['kind']??'')==='charge'?($current['stepStates'][$currentStep['charge']['targetStepId']]['allocations'][0]['tokenId']??null):null;
            if($chargeFinalId!==null)$allowed=applicationComplexDefenseSelection($gate,$allowed);
            $parties=onlineAssertDeferredDefenseParties($connection,$records,$pending,['sceneId'=>$sceneId,'sourceTokenId'=>$current['sourceTokenId'],
                'areaGate'=>[...$gate,'definition'=>['noDefensePossible'=>$current['noDefensePossible']??false],'sourceParty'=>$gate['parties']['source'],'targetParties'=>$gate['parties']['targets'],
                    ...($chargeFinalId!==null?['bodyChargeFinalTokenId'=>$chargeFinalId]:[])]],$allowed);
            if($chargeFinalId!==null){
                $ids=array_column($parties['targets'],'id');
                $current['stepStates'][$currentStep['id']]['pathTargetTokenIds']=array_values(array_diff($ids,[$chargeFinalId]));
                $workflowCommand['defenseTokenIds']=array_values(array_intersect($allowed,$parties['eligible']));
            }
        }elseif(isset($current['defenseGate']))rejectOnlineCommand($connection,409,'Cette ancienne décision doit être préparée à nouveau.','complex_defense_snapshot_missing');
    }
    $chargeTravel = null;
    $chargeInterruption = '';
    try {
        $chargeTravel=applicationStagedChargeTravel($current,$workflowCommand,$tokens,[...$map,'tokens'=>$tokens,'_abilityExecutions'=>$activity['abilityExecutions']??[],'_abilityMovementLeases'=>$activity['abilityMovementLeases']??[]]);
    } catch (ApplicationComplexAbilityException $error) {
        $expected = $arguments['expectedRevision'] ?? null;
        if ($error->errorCode !== 'complex_ability_charge_interrupted' || ($current['status'] ?? '') !== 'active'
            || ($current['defenseGate']['status'] ?? '') === 'pending' || !is_numeric($expected)
            || (float) $expected !== (float) $current['revision']
            || (!$isGm && ($current['controllerAccountId'] ?? '') !== $accountId)) {
            rejectOnlineCommand($connection, $error->httpStatus, $error->getMessage(), $error->errorCode);
        }
        $chargeInterruption = $error->getMessage();
    }
    $tokens=applicationChargeTravelTokens($tokens,$chargeTravel);
    $pathTravel=applicationPathStrikeTravel($current,$workflowCommand,$tokens,[...$map,'tokens'=>$tokens,'_abilityExecutions'=>$activity['abilityExecutions']??[],'_abilityMovementLeases'=>$activity['abilityMovementLeases']??[]]);$tokens=applicationChargeTravelTokens($tokens,$pathTravel);
    $map['tokens']=$tokens;$map['_abilityExecutions']=$activity['abilityExecutions']??[];$map['_abilityMovementLeases']=$activity['abilityMovementLeases']??[];
    $generatedRolls = [];
    $confirmedAttack = null;
    if ($workflowAction === 'confirm-attack') {
        $attackRequestId = trim((string) ($arguments['command']['attackRequestId'] ?? ''));
        foreach (is_array($activity['attackReceipts'] ?? null) ? $activity['attackReceipts'] : [] as $receipt) {
            if (($receipt['requestId'] ?? '') === $attackRequestId && ($receipt['accountId'] ?? '') === $accountId) {
                $confirmedAttack = $receipt['attack'] ?? null;
                break;
            }
        }
    }
    $initiative = applicationDomainPayload($records, 'initiative:' . $sceneId);
    try {
        $next = applyApplicationComplexAbilityCommand(
            $current,
            [...$workflowCommand, ...($chargeInterruption !== '' ? ['action' => 'cancel'] : []),
                'expectedRevision' => $arguments['expectedRevision'] ?? null],
            [
                'actor' => ['id' => $accountId, 'name' => $identity['display_name'] ?? '', 'role' => $isGm ? 'gm' : 'player'],
                'tokens' => $tokens, 'map' => $map, 'now' => $now, 'attack' => $confirmedAttack,
                'combatActive' => ($initiative['active'] ?? false) === true
                    && (($current['combatId'] ?? '') === '' || ($current['combatId'] ?? '') === ($initiative['combatId'] ?? '')),
                'currentTokenId' => (string) ($initiative['order'][$initiative['currentIndex'] ?? 0] ?? ''),
                'turnKey' => $sceneId . ':' . (string) ($initiative['combatId'] ?? '') . ':' . (string) ($initiative['turnSerial'] ?? 0),
                'roll' => static function (string $formula, string $mode = 'normal', bool $d100RollUnder = false,array $rollContext=[]) use (&$generatedRolls, $useJoker, $jokerRollCount, $participantTokenId, $current, $sceneId, $connection, &$records, &$pending): array {
                    $sourceKey = onlineTokenDomainKey($sceneId, $rollContext['tokenId']??($participantTokenId ?: $current['sourceTokenId']));
                    $jokerSource = $pending[$sourceKey]['payload'] ?? applicationDomainPayload($records, $sourceKey);
                    $joker = $useJoker && ($jokerRollCount === null || count(array_filter($generatedRolls, static fn($roll) => ($roll['joker'] ?? false) === true)) < $jokerRollCount);
                    $mode=applicationOverdriveRollMode($jokerSource,$pending['activity']['payload']??applicationDomainPayload($records,'activity'),$sceneId,(string)($rollContext['statId']??''),$mode);
                    $rolled = $joker ? onlineConsumeSpecialSuccess($connection, $records, $pending, $jokerSource, $sceneId) : onlineRollFormulaWithMode($formula, $mode, null, 0, $d100RollUnder);
                    $rolled['criticalFailureAsFailure']=applicationRollCriticalFailureProtected($jokerSource,$pending['activity']['payload']??applicationDomainPayload($records,'activity'),$sceneId);
                    $generatedRolls[] = $rolled;
                    return $rolled;
                },
            ]
        );
    } catch (ApplicationComplexAbilityException $error) {
        rejectOnlineCommand($connection, $error->httpStatus, $error->getMessage(), $error->errorCode);
    }
    if ($chargeInterruption !== '') {
        $key = array_key_last($next['events']);
        $next['events'][$key] = [...$next['events'][$key], 'type' => 'charge-interrupted',
            'label' => 'Charge interrompue', 'detail' => $chargeInterruption];
    }
    $finalPathTravel=applicationPathStrikeFinalTravel($next,$tokens,$map);if($pathTravel!==null)onlineCommitPathStrikeTravel($connection,$records,$pending,$identity,$next,$activity,$pathTravel);if($finalPathTravel!==null){onlineCommitPathStrikeTravel($connection,$records,$pending,$identity,$next,$activity,$finalPathTravel);$movement=applicationPathStrikeMovementFor($next);$next['stepStates'][$movement['step']['id']]['finalMoveApplied']=true;}
    if(isset($next['defenseGate'])&&!isset($next['defenseGate']['parties'])){$partyMap=[...$map,'tokens'=>$tokens];$sourceToken=applicationComplexAbilityTokenById($tokens,$next['sourceTokenId']);$targetParties=[];foreach($next['defenseGate']['targetTokenIds']as$id)$targetParties[$id]=onlineDefenseParty($connection,$records,applicationComplexAbilityTokenById($tokens,$id),$partyMap);$next['defenseGate']['parties']=['source'=>onlineDefenseParty($connection,$records,$sourceToken,$partyMap),'targets'=>$targetParties];}
    if($chargeTravel!==null){
        foreach($next['workflow']['steps']as$movement)if(!empty($movement['charge']['staged']))$next['stepStates'][$movement['id']]['movementLockUntil']=$now+applicationCombatAnimationDuration(1800);
        $source=applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$current['sourceTokenId']));
        $opportunities=applicationMovementAvoidsOpportunity($activity['abilityExecutions']??[],$sceneId,$source['id'])?[]:onlineOpportunityRequests($connection,$records,$pending,[...$map,'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)],$source,$chargeTravel['from'],$chargeTravel['to'],[$chargeTravel['from'],$chargeTravel['to']],$sceneId);
        if($opportunities!==[]){$store=$pending['devices']['payload']??applicationDomainPayload($records,'devices',dsEmpty());if(count($store['pendingRolls'])+count($opportunities)>1000)rejectOnlineCommand($connection,429,'Traitez les réactions en attente.','opportunity_queue_full');$store['pendingRolls']=[...$store['pendingRolls'],...$opportunities];queueOnlineDomainUpsert($pending,$records,'devices',$store);}
        $trap=onlineDeviceSelectScene(onlineDeviceState($connection,$records,$pending),$sceneId);if(queueItemTrapPassages($trap,$source,$chargeTravel['from'],$chargeTravel['to'],[$chargeTravel['from'],$chargeTravel['to']],static fn($p)=>$p.'-'.randomToken(16)))queueOnlineDomainUpsert($pending,$records,'items',$trap['items']);
        foreach($chargeTravel['moves']as$move){$key=onlineTokenDomainKey($sceneId,$move['tokenId']);$token=applicationDomainPayload($records,$key);if($token!==[]){if(in_array($token['id'],$chargeTravel['dismountTokenIds']??[],true))unset($token['mountedOnTokenId'],$token['mountedAt']);queueOnlineDomainUpsert($pending,$records,$key,[...$token,...$move['to'],'_movedAt'=>$now]);}}
        appendApplicationChargeTravelCue($activity,$current,$chargeTravel);
    }
    $effectResult = null;
    $counterUse = null;
    if ($workflowAction === 'apply-guard' && ($currentStep['type'] ?? '') === 'guard') {
        if (($initiative['active'] ?? false) !== true || ($initiative['combatId'] ?? '') === '') {
            rejectOnlineCommand($connection, 409, 'La protection de prochaine attaque exige un combat actif.', 'complex_ability_guard_outside_combat');
        }
        $targetIds = $next['stepStates'][$currentStep['id']]['protectedTokenIds'] ?? [];
        $source = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $next['sourceTokenId'] ?? ''));
        $targetStep = null;
        foreach ($next['workflow']['steps'] as $candidate) if (($candidate['id'] ?? '') === ($currentStep['sourceStepId'] ?? '') && ($candidate['type'] ?? '') === 'targets') $targetStep = $candidate;
        $guards = array_values(array_filter(is_array($activity['nextAttackGuards'] ?? null) ? $activity['nextAttackGuards'] : [],
            static fn(mixed $guard): bool => is_array($guard) && (($guard['sceneId'] ?? '') !== $sceneId
                || ($guard['combatId'] ?? '') === ($initiative['combatId'] ?? ''))));
        if (count($guards) + count($targetIds) > 60) rejectOnlineCommand($connection, 409, 'Trop de protections attendent une attaque.', 'complex_ability_guard_capacity');
        foreach ($targetIds as $tokenId) {
            $target = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $tokenId));
            if ($target === [] || !onlineTokenOnActiveLayer($target, $map)
                || (($currentStep['scope'] ?? '') === 'targets' && (!is_array($targetStep)
                    || !applicationComplexAbilityTargetInRange($source, $target, $map, (int) $targetStep['rangeCells'])))) {
                rejectOnlineCommand($connection, 409, 'Une cible protégée a quitté sa portée ou son niveau.', 'complex_ability_guard_target_changed');
            }
            $guards[] = ['id' => 'guard-' . randomToken(12), 'sceneId' => $sceneId,
                'targetTokenId' => (string) $target['id'], 'combatId' => (string) $initiative['combatId'],
                'percent' => $currentStep['percent'], 'sourceExecutionId' => $next['id'], 'lifecycle' => 'next-attack'];
        }
        $activity['nextAttackGuards'] = $guards;
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        $effectResult = ['kind' => 'guard', 'targetCount' => count($targetIds), 'percent' => $currentStep['percent']];
    }
    if ($workflowAction === 'counter-spend' && ($currentStep['type'] ?? '') === 'counter') {
        $use = $next['stepStates'][$currentStep['id']]['lastUse'] ?? [];
        $effect = is_array($use['effect'] ?? null) ? $use['effect'] : [];
        if (in_array($effect['kind'] ?? '', ['damage', 'guard'], true)) {
            $targetKey = onlineTokenDomainKey($sceneId, $use['targetTokenId'] ?? '');
            $target = applicationDomainPayload($records, $targetKey);
            if ($target === [] || !onlineTokenOnActiveLayer($target, $map)) {
                rejectOnlineCommand($connection, 409, 'La cible de cet effet a changé de niveau ou n’existe plus.', 'complex_ability_effect_target_changed');
            }
            if ($effect['kind'] === 'guard') {
                $stackable = applicationConfiguredStackableEffect((string)$next['abilityId'], 'guard');
                $counter = $next['workflow']['steps'][$current['currentStepIndex']];
                $combatId = ($initiative['active'] ?? false) === true ? (string) ($initiative['combatId'] ?? '') : '';
                $mayProtectOutsideCombat = !empty($counter['spendOutsideCombat']) && empty($next['combatId']) && $stackable !== null;
                if ($combatId === '' && !$mayProtectOutsideCombat) {
                    rejectOnlineCommand($connection, 409, 'La protection de la prochaine attaque exige un combat actif.', 'complex_ability_guard_outside_combat');
                }
                $guards = array_values(array_filter(is_array($activity['nextAttackGuards'] ?? null) ? $activity['nextAttackGuards'] : [],
                    static fn(mixed $guard): bool => is_array($guard) && (($guard['sceneId'] ?? '') !== $sceneId
                        || ($guard['combatId'] ?? '') === $combatId || ($guard['lifecycle'] ?? '') === 'status')));
                if (count($guards) >= 60) rejectOnlineCommand($connection, 409, 'Trop de protections attendent déjà une attaque.', 'complex_ability_guard_capacity');
                $guards[] = $stackable!==null?applicationMakeStackableEffect($stackable,$sceneId,(string)$target['id'],'guard-'.randomToken(12)):['id' => 'guard-' . randomToken(12), 'sceneId' => $sceneId,
                    'targetTokenId' => (string) $target['id'], 'combatId' => $combatId,
                    'percent' => $effect['percent'], 'sourceExecutionId' => $next['id'], 'lifecycle' => ($effect['persistAfterEnd'] ?? false) ? 'next-attack' : 'execution',
                    'stackGroup' => ($effect['stackable'] ?? false) ? (string) $next['abilityId'] : '', 'trigger' => $effect['trigger'] ?? 'attack', 'damageTypes' => $effect['damageTypes'], 'armorStacking' => $effect['armorStacking']];
                $activity['nextAttackGuards'] = $guards;
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
                $effectResult = ['kind' => 'guard', 'targetTokenId' => $target['id'], 'targetName' => $target['name'] ?? 'Cible',
                    'percent' => $stackable!==null?applicationStackableEffects()[$stackable]['perStack']:$effect['percent']];
                if(isset(applicationSpellVisualBindings()[$next['abilityId']]['variants']['guard'])){
                    $visualSource=applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$next['sourceTokenId']));
                    $visualMap=[...$map,'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)];
                    $spell=applicationTrustedSpellVisual(['id'=>$next['abilityId']],['sceneId'=>$sceneId,'map'=>$visualMap,'source'=>$visualSource,'targetPoint'=>$target,'variantId'=>'guard']);
                    if($spell!==null){appendApplicationAbilityCueEvent($activity,normalizeApplicationAbilityCompletionCue(['version'=>1,'spell'=>$spell]),$sceneId,$next['layerId'],$next['sourceTokenId'],$privateScene||!empty($visualSource['hidden'])?'gm':'public');queueOnlineDomainUpsert($pending,$records,'activity',$activity);}
                }
            } else {
                $counterUse = $use;
            }
        }
    }
    $activity = $pending['activity']['payload'] ?? $activity;
    if (($current['status'] ?? '') === 'active' && ($next['status'] ?? '') === 'completed' && ($next['endedByFailure'] ?? false) !== true) {
        $hasNativeAttacks = ($current['workflow']['version'] ?? 1) >= 7
            && array_filter($current['workflow']['steps'], static fn(array $step): bool => in_array($step['type'], ['attack-chain', 'allocated-attacks'], true)) !== [];
        if (!$hasNativeAttacks) {
            applyOnlineAttackConditions($connection, $records, $pending, [
                'status' => 'applied', 'sceneId' => $sceneId, 'targetTokenId' => $next['sourceTokenId'], 'onHitConditions' => $next['onHitConditions'] ?? [],
            ]);
            $activity = $pending['activity']['payload'] ?? $activity;
        }
        appendApplicationAbilityCueEvent($activity, $next['completionCue'] ?? null, $sceneId,
            (string) ($next['layerId'] ?? 'ground'), (string) ($next['sourceTokenId'] ?? ''),
            $privateScene || (applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $next['sourceTokenId'] ?? ''))['hidden'] ?? false) ? 'gm' : 'public');
    }
    if($workflowAction==='confirm-movement'&&($currentStep['type']??'')==='movement'){
        $movementSource=applicationDomainPayload($records,onlineTokenDomainKey($sceneId,$next['sourceTokenId']??''));
        $movementMap=[...$map,'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,$sceneId)];
        $movementSpell=applicationTrustedMovementSpellVisual($next,['stepId'=>$currentStep['id'],'source'=>$movementSource,'map'=>$movementMap]);
        if($movementSpell!==null)appendApplicationAbilityCueEvent($activity,normalizeApplicationAbilityCompletionCue(['version'=>1,'spell'=>$movementSpell]),$sceneId,$next['layerId'],$next['sourceTokenId'],$privateScene||!empty($movementSource['hidden'])?'gm':'public');
    }
    if (($current['status'] ?? '') === 'active' && ($next['status'] ?? '') !== 'active') {
        $activity['nextAttackGuards'] = array_values(array_filter(
            is_array($activity['nextAttackGuards'] ?? null) ? $activity['nextAttackGuards'] : [],
            static fn(mixed $guard): bool => is_array($guard) && (($guard['sourceExecutionId'] ?? '') !== $next['id']
                || ($guard['lifecycle'] ?? '') === 'next-attack')
        ));
    }
    $activity['abilityExecutions'][$executionIndex] = $next;
    applicationSettleChainFailureTimers($activity,$sceneId,$initiative,$now);
    $next=$activity['abilityExecutions'][$executionIndex];
    $activity['abilityExecutions'] = trimApplicationComplexAbilityExecutions($activity['abilityExecutions']);
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    $counterRolls = [];
    if (is_array($counterUse)) {
        $counterAttack = onlineCounterDamageAttack($connection, $records, $pending, $identity, $next, $counterUse, $requestId, $isGm);
        if (isset($counterAttack['hitRoll'])) $counterRolls = onlineAttackResponseRollFields($counterAttack, $isGm, true)['rolls'];
        if (onlineWantsTotalOpposition($counterAttack)) {
            $opposition = onlineResolveTotalOppositionResults($connection, $records, $pending, ['attack'=>$counterAttack,'rolls'=>$counterRolls], $isGm);
            $counterAttack = $opposition['attack'];
            $counterRolls = $opposition['rolls'] ?? [];
        }
        $effectResult = ['kind' => 'damage', 'targetTokenId' => $counterAttack['targetTokenId'], 'targetName' => $counterAttack['targetName'],
            'attackId' => $counterAttack['id'], 'status' => $counterAttack['status'], 'appliedDamage' => (int) ($counterAttack['appliedDamage'] ?? 0)];
        foreach ($pending['activity']['payload']['abilityExecutions'] ?? [] as $revised) if (($revised['id'] ?? '') === $next['id']) { $next = $revised; break; }
    }
    $source = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $next['sourceTokenId'] ?? ''));
    $responseRolls = [];
    $stepTitle = (string) ($current['workflow']['steps'][$current['currentStepIndex'] ?? -1]['title'] ?? 'Étape');
    $rollSubject = in_array($workflowAction, ['awareness-roll', 'defense-roll'], true) && $participantTokenId !== ''
        ? applicationComplexAbilityTokenById($tokens, $participantTokenId) : $source;
    $rollSubjectName = in_array($workflowAction, ['awareness-roll', 'defense-roll'], true) && is_array($rollSubject)
        ? (string) ($rollSubject['name'] ?? 'Cible') : $next['sourceName'];
    $newStep = $next['workflow']['steps'][$next['currentStepIndex'] ?? -1] ?? null;
    $startAwareness = $workflowAction === 'select-targets' && ($newStep['type'] ?? '') === 'allocated-attacks'
        && ($newStep['awarenessMode'] ?? '') === 'once';
    $batch = ($currentStep['resolutionMode'] ?? '') === 'batch' && $workflowAction === 'prepare-chain';
    $gateOffset = count($currentStepState['rolls'] ?? []);
    foreach ($generatedRolls as $rollIndex => $rolled) {
        $subject = $startAwareness
            ? applicationComplexAbilityTokenById($tokens, $next['stepStates'][$newStep['id']]['targets'][$rollIndex]['tokenId'] ?? '')
            : $rollSubject;
        $subjectName = $startAwareness ? (string) ($subject['name'] ?? 'Cible') : $rollSubjectName;
        $gate = $batch || $workflowAction === 'gate-roll' ? $next['stepStates'][$currentStep['id']]['rolls'][$gateOffset + $rollIndex] : null;
        $roll = onlineRollEntry($identity, $rolled, $next['abilityName'] . ' · ' . ($startAwareness ? 'Vigilance' : $stepTitle), $subjectName, $gate['outcomeDetails'] ?? (($rolled['joker'] ?? false) ? applicationSpecialSuccessOutcome() : null));
        $stepState=$next['stepStates'][$currentStep['id']??'']??[];$last=$stepState['rolls'][array_key_last($stepState['rolls']??[])]??[];$awareness=null;
        if($startAwareness){$a=$next['stepStates'][$newStep['id']]['targets'][$rollIndex]['awarenessRolls']??[];$awareness=$a[array_key_last($a)]??null;}else foreach($stepState['targets']??[]as$t)if(($t['tokenId']??'')===$participantTokenId){$a=$t['awarenessRolls']??[];$awareness=$a[array_key_last($a)]??null;}
        $generatedOutcome=$gate['outcomeDetails']??$awareness['outcomeDetails']??(($awareness['outcome']??'')==='special-success'?['code'=>'special-success','raw'=>$rolled['rawD100'],'result'=>$rolled['rawD100']]:null)??$last['outcomeDetails']??null;
        onlineAwardNaturalJoker($connection,$records,$pending,$subject??$source,$roll,$generatedOutcome,$sceneId);
        if (($rolled['joker'] ?? false) === true && !$batch) $roll['mapEvent'] = ['kind' => 'roll', 'label' => 'Réussite spéciale · Joker', 'value' => 1,
            'sceneId' => $sceneId, 'layerId' => $next['layerId'], 'tokenId' => $participantTokenId ?: $next['sourceTokenId'],
            'anchorTokenId' => $participantTokenId ?: $next['sourceTokenId'], 'diceAppearance' => onlineDiceAppearance($subject ?? $source, !$isGm), 'tone' => 'success'];
        if ($batch) {
            $next['stepStates'][$currentStep['id']]['rolls'][$gateOffset + $rollIndex]['rollId'] = $roll['id'];
            $roll['diceAppearance'] = onlineDiceAppearance($source, trim((string) ($source['controllerPlayerId'] ?? '')) !== '');
            $roll['mapEvent'] = ['kind' => 'roll', 'label' => 'Jet ATK', 'value' => $gate['total'],
                'sceneId' => $sceneId, 'layerId' => $next['layerId'], 'tokenId' => $next['sourceTokenId'],
                'sourceTokenId' => $next['sourceTokenId'], 'anchorTokenId' => $next['sourceTokenId'],
                'targetTokenId' => $next['stepStates'][$currentStep['id']]['plan']['targetTokenId'],
                'diceAppearance' => $roll['diceAppearance'], 'tone' => $gate['outcome']];
            onlineRecordCharacterLuckD100($connection, $records, $pending, $identity, $next['characterId'], $rolled);
        }
        $roll = !is_array($subject) || $subject === [] ? $roll : onlineAbilityRollVisibility($roll, $subject, $identity,
            $isGm && onlineGmTokenVisibleToPlayers($connection, $records, $table, $subject, $sceneId), $sceneId);
        if ($privateScene) $roll = onlinePrivateSceneRoll($roll, $sceneId);
        $responseRolls[] = $roll;
        onlineAppendAbilityEffectRoll($records, $pending, $roll);
    }
    if ($batch) {
        $latestActivity = $pending['activity']['payload'] ?? $activity;
        foreach ($latestActivity['abilityExecutions'] as &$storedExecution) {
            if (($storedExecution['id'] ?? '') === $next['id']) $storedExecution = $next;
        }
        unset($storedExecution);
        queueOnlineDomainUpsert($pending, $records, 'activity', $latestActivity);
    }
    $responseRolls = [...$responseRolls, ...onlineFailedChainEchoes($connection, $records, $pending, $current, $next, $workflowAction, $identity, $isGm)];
    onlineAppendAbilityRollActions($connection, $records, $pending, $identity, $sceneId, $responseRolls);
    $actionEntry = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
        'kind' => 'ability-workflow', 'characterName' => $next['sourceName'],
        'summary' => $next['status'] === 'cancelled' ? 'Arrête ' . $next['abilityName']
            : ($next['status'] === 'completed' ? 'Termine ' . $next['abilityName'] : 'Fait progresser ' . $next['abilityName']),
        'detail' => $next['status'] === 'active'
            ? 'Étape ' . ($next['currentStepIndex'] + 1) . '/' . count($next['workflow']['steps']) : $next['status'],
    ]);
    $projected = publicApplicationComplexAbilityExecution($next, $accountId, $isGm, $tokens, $participantTokenId);
    if (!is_array($projected)) rejectOnlineCommand($connection, 403, 'Cette compétence ne vous est plus accessible.', 'complex_ability_forbidden');
    $result = ['effect' => 'complex', 'execution' => $projected,
        'rolls' => $counterRolls === [] ? $responseRolls : applicationUniqueRolls([...$responseRolls, ...$counterRolls]),
        'chargeEffect' => $effectResult === null ? null : array_diff_key($effectResult, ['health' => true])];
    if (!$plannedChild) onlineStorePersistentCommandReceipt($records, $pending, $receiptContext, 'ability-workflow', $requestId,
        $accountId, $actionEntry['id'], $executionId, $signature, $result, $isGm ? 'gm' : 'player');
    foreach(array_filter([$chargeTravel,$pathTravel,$finalPathTravel])as$travel)foreach($travel['moves']as$move){$moved=$pending[onlineTokenDomainKey($sceneId,$move['tokenId'])]['payload']??null;if($moved!==null)onlineContactZoneMovement($connection,$records,$pending,$identity,$sceneId,$moved,$travel['from'],$travel['to'],$travel['path']??[$travel['from'],$travel['to']]);}
    return [...$result, 'deduplicated' => false];
}
