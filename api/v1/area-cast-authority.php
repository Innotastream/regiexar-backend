<?php
declare(strict_types=1);
require_once __DIR__.'/area-cast-gate.php';
require_once __DIR__.'/spell-visuals.php';
require_once __DIR__.'/deferred-defense-authority.php';

function onlineBeginAreaCastGate(PDO $connection,array &$records,array &$pending,array $identity,array $arguments,array $context,?callable $rollChance=null): array {
    extract($context,EXTR_SKIP);
    applicationChanceCastGate($ability['castGate']??null);
    if(($ability['damageTargeting']['shape']??'')!=='cone'||applicationRequestsSpecialSuccess($arguments))throw new RuntimeException('Ce cône exige son véritable jet de Chance.',400);
    // The generic attack dispatcher can use the caster as a placeholder for an empty area.
    if (($ability['damageTargeting']['affectCaster'] ?? true) === false) {
        $targets = array_values(array_filter($targets, static fn(array $target): bool => $target['id'] !== $source['id']));
    }
    if(count($activity['pendingAttacks']??[])>=XAR_PENDING_ATTACK_MAXIMUM||count($receipts)>=XAR_ATTACK_RECEIPT_MAXIMUM)throw new RuntimeException('La file des attaques est pleine.',409);
    $castingPlan['deferCue']=true;
    $infusion = onlineDeviceInfusion($connection, $records, $pending, $identity, ['infusion'=>applicationSpellInfusion($ability)],
        $arguments, $source, $castingPlan);
    if (($infusion['damage'] ?? 0) > 0) {
        $damageComponents = applicationInfusedDamageComponents($damageComponents, $damageFormula, $damageType, $infusion['damage']);
        $damageFormula = applicationCombinedDamageFormula($damageComponents);
    }
    $threshold=onlineUnitLuckThreshold($connection,$records,$pending,$source);
    $rolled=$rollChance!==null?$rollChance():onlineRollFormulaWithMode('1d100',normalizeOnlineRollMode($arguments['rollMode']??'normal'),$threshold,0,true);
    $raw=onlineSelectedRawD100($rolled);
    if ($raw===null) throw new LogicException('Le jet de Chance n’a pas produit de résultat de 1 à 100.');
    $outcome=classifyOnlineD100Outcome($raw,$threshold,0,0,true,true,!empty($castingPlan['criticalFailureAsFailure']));
    applyOnlineD100ResultToRoll($rolled,$outcome);
    if ($outcome!==null) $outcome['result']??=$raw;
    $allowsEffect=($outcome['code']??'')!=='critical-failure';
    $elementalBreath=($ability['id']??'')==='ability-mania-elemental-breath';
    $criticalFailure=$elementalBreath&&!$allowsEffect;
    if ($criticalFailure) $outcome['requiresGmValidation']=false;
    $showChanceRoll=!$elementalBreath||in_array($outcome['code']??'',['critical-success','critical-failure'],true);
    $requirement=$castingPlan['itemRequirement']??null;
    $refundedItems=[];
    if ($criticalFailure && ($requirement['templateId']??'')===XAR_ELEMENTAL_POTION_TEMPLATE_ID) {
        $records=array_replace(applicationDomainRecords($connection,['items']),$records);
        $store=$pending['items']['payload']??applicationDomainPayload($records,'items');
        $refundedItems=applicationRequiredAbilityItems($store,$source,$requirement);
        // The transaction leaves the validated potion untouched on this branch.
        unset($castingPlan['itemRequirement']);
    }
    $cast=onlineCommitAbilityCasting($connection,$records,$pending,$castingPlan,['success'=>true,'statId'=>'','statLabel'=>'','roll'=>null,'outcome'=>null],$source,$identity,false);
    if ($infusion !== null) $cast['manaSpent'] += $infusion['mana'];
    $roll=onlineRollEntry($identity,$rolled,$ability['name'].' · Chance',(string)$source['name'],$outcome);
    onlineAwardNaturalJoker($connection,$records,$pending,$source,$roll,$outcome,$sceneId);
    $roll=onlineAbilityRollVisibility($roll,$source,$identity,$visible,$sceneId,$source['id']);
    $roll['mapEvent']=['kind'=>'roll','label'=>'Chance','value'=>$outcome['result']??$raw,'sceneId'=>$sceneId,'layerId'=>$layerId,'tokenId'=>$source['id'],'sourceTokenId'=>$source['id'],'anchorTokenId'=>$source['id']];
    onlineRecordCharacterLuckD100($connection,$records,$pending,$identity,$castingPlan['characterId'],$rolled);
    if ($showChanceRoll) onlineAppendAbilityEffectRoll($records,$pending,$roll);
    $cast=[...$cast,'statId'=>'luck','statLabel'=>'Chance','outcome'=>$showChanceRoll?$outcome:null,'roll'=>$showChanceRoll?$roll:null,
        'success'=>$allowsEffect,'gateAllowsEffect'=>$allowsEffect,
        ...($refundedItems!==[]?['consumedItemIds'=>[],'refundedItemIds'=>$refundedItems]:[])];
    $modifier=normalizeOnlineD100Modifier($arguments['damageModifier']??0);
    if($modifier!==0){$damageFormula.=($modifier>0?'+':'').$modifier;if($damageComponents!==[])$damageComponents[0]['formula'].=($modifier>0?'+':'').$modifier;}
    $now=(int)floor(microtime(true)*1000);
    $attack=['id'=>'attack-'.randomToken(12),'requestId'=>$arguments['requestId'],'sceneId'=>$sceneId,'layerId'=>$layerId,'sourceTokenId'=>$source['id'],'sourceName'=>$source['name'],'targetTokenId'=>$source['id'],'targetName'=>'Zone du souffle','accountId'=>$identity['id'],'attackerRole'=>$isGm?'gm':'player','playerName'=>$identity['display_name']??'Joueur','visibility'=>$isGm&&!$visible?'gm':'public','attackId'=>$ability['id'],'attackName'=>$ability['name'],'attackKind'=>'ability',
        ...($criticalFailure?['status'=>'missed','resolvedAt'=>$now,'chanceCastCriticalFailure'=>true]:['status'=>'pending','validationKind'=>'area-gate']),
        'areaAnchorOnly'=>true,'areaRadiusCells'=>$ability['damageTargeting']['lengthCells'],'targetPoint'=>$targetPoint,'damageType'=>$damageType,'damageFormula'=>$damageFormula,...($damageComponents!==[]?['damageComponents'=>$damageComponents]:[]),'damagePercent'=>100,'damageRollMode'=>'normal','damage'=>[],'finalDamage'=>0,'opposed'=>false,
        'hit'=>$showChanceRoll?['raw'=>$raw,'total'=>$rolled['total'],'formula'=>'1d100','statId'=>'luck','statLabel'=>'Chance','outcome'=>$outcome,'rollId'=>$roll['id']]:[],
        ...($showChanceRoll?['hitRoll'=>$roll]:[]),'cast'=>$cast,'createdAt'=>$now,'areaGate'=>['version'=>1,...(!empty($context['sourceSight'])?['sourceSight'=>true]:[]),'ability'=>$ability,'variantId'=>$arguments['variantId']??'','sourcePoint'=>applicationTokenSpatialFootprint($source,$map),'targetPoint'=>$targetPoint,'targetTokenIds'=>array_column($targets,'id'),'chanceOutcome'=>$showChanceRoll?$outcome:null]];
    $attack['areaGate']['sourceUnitId']=unitIdForToken($source);$attack['areaGate']['sourceControllerId']=onlineTokenControllerIdFromRecords($connection,$records,$source);
    $map['tokens']=onlineSceneTokensForLights($connection,$records,$pending,$sceneId);$attack['areaGate']['kind']='chance';$attack['areaGate']['defenseStatId']='character-stat-agility';$attack['areaGate']['defenseEligibleTokenIds']=[];$attack['areaGate']['sourceParty']=onlineDefenseParty($connection,$records,$source,$map);$attack['areaGate']['targetParties']=[];
    foreach($targets as$target){$attack['areaGate']['targetParties'][$target['id']]=onlineDefenseParty($connection,$records,$target,$map);if(($ability['noDefensePossible']??false)!==true&&(float)($target['hp']??0)>0)$attack['areaGate']['defenseEligibleTokenIds'][]=$target['id'];}
    $attack['areaGate']['targetNames']=array_column($targets,'name','id');
    $attack['areaGate']['targetUnitIds']=[];foreach($targets as $target)$attack['areaGate']['targetUnitIds'][$target['id']]=unitIdForToken($target);
    if (onlineWantsTotalOpposition($arguments)) $attack['areaGate']['oppositionMode'] = 'total';
    $activity=$pending['activity']['payload']??$activity;
    if (!$criticalFailure) $activity['pendingAttacks'][]=$attack;
    $receipts[]=['requestId'=>$arguments['requestId'],'accountId'=>$identity['id'],'requestSignature'=>onlineAttackRequestSignature($sceneId,$arguments,true),'expiresAt'=>$now+XAR_ATTACK_RECEIPT_TTL_MILLISECONDS,'attack'=>$attack];$activity['attackReceipts']=$receipts;
    queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    $detail=$criticalFailure
        ? ($refundedItems!==[]?'Échec critique · souffle annulé, Potion élémentaire rendue':'Échec critique · souffle annulé')
        : 'Choix des esquives et validation MJ en attente';
    $action=onlineAppendPlayerAction($connection,$records,$pending,$identity,$sceneId,['kind'=>'attack','attackId'=>$attack['id'],'characterName'=>$source['name'],'targetName'=>'Cône visé','summary'=>$source['name'].' · '.$ability['name'],'detail'=>$detail]);
    $result=['attack'=>$isGm?$attack:publicOnlineAttackResult($attack,true,false),'cast'=>$cast,'castSucceeded'=>$cast['success'],
        'pendingAreaGate'=>!$criticalFailure,...($criticalFailure?['chanceCastCriticalFailure'=>true]:[]),...onlineAbilityRollBundle($cast),'effectRoll'=>null,'damageRoll'=>null,'discordContent'=>''];
    onlineStoreAbilityReceipt($records,$pending,$arguments['requestId'],$identity['id'],applicationAbilityRequestSignature('token.attack',$sceneId,$arguments,true),[...$result,'attackId'=>$attack['id']],$action['id']);
    return $result;
}

function onlineCurrentChanceConeTargets(PDO $connection, array &$records, array $pending, array $attack,
    array $ability, array $source, array $tokens, array $map): array
{
    $gate = $attack['areaGate'];
    $accountId = (string) ($attack['accountId'] ?? '');
    $role = $attack['attackerRole'] ?? '';
    $sourceController = onlineTokenControllerIdFromRecords($connection, $records, $source);
    $sourceParty = onlineDefenseParty($connection, $records, $source, $map);
    if ($accountId === '' || !in_array($role, ['gm', 'player'], true)
        || ($role === 'player' && ($sourceController !== $accountId || !empty($source['hidden'])))
        || !onlineTokenOnActiveLayer($source, $map)
        || canonicalApplicationDomainValue($sourceParty) !== canonicalApplicationDomainValue($gate['sourceParty'] ?? null)) {
        $issue = onlineAreaGateMovementDetail($connection, $records, $pending, $attack, $map, $source['id'],
            $source, 'a changé depuis la préparation du cône');
        throw new OnlineAreaGateMovementConflict('Le lanceur a changé.', [$issue]);
    }
    $aim = applicationAreaTargetPoint($gate['targetPoint'] ?? null, $attack['layerId']);
    $targeting = $ability['damageTargeting'];
    $length = (int) $targeting['lengthCells'];
    if ($aim === null || applicationConeAreaGeometry($source, $aim, $map, $length) === null) {
        throw new RuntimeException('La direction du cône n’est plus disponible. Refusez cette tentative et visez à nouveau.', 409);
    }
    $sceneId = $attack['sceneId'];
    $sourceKey='character:'.($source['characterId']??'');
    $character=$pending[$sourceKey]['payload']??applicationDomainPayload($records,$sourceKey);
    $vision=!empty($gate['sourceSight'])?onlineAbilitySourceVisibility([...$map,'tokens'=>$tokens],$source,$character?:null,$sceneId):null;
    $visible = $vision === null && $role !== 'gm' ? onlineMapMovementVisibility($connection,$records,$map,$accountId,$sceneId,$tokens) : null;
    if ($vision !== null ? !$vision['point']($aim['x'],$aim['y'])
        : $visible !== null && !onlineAttackTargetVisible($connection,$records,$map,$aim,$accountId,$sceneId,$visible)) {
        throw new RuntimeException('Le point visé n’est plus visible par le lanceur. Refusez cette tentative et visez à nouveau.', 409);
    }
    $targeting['affectAllies'] = !empty($source['friendlyFire']) || ($targeting['affectAllies'] ?? true);
    $targets = [];
    $eligible = [];
    foreach (applicationConeAreaTargets($tokens, $source, $aim, $map, $length) as $target) {
        $id = $target['id'];
        if (in_array($id, $gate['removedTargetTokenIds'] ?? [], true)) continue;
        $controller = onlineTokenControllerIdFromRecords($connection, $records, $target);
        if (!applicationDamageAreaAffects($targeting, $source['id'], $sourceController, $id, $controller,
            $sourceParty['unitId'], unitIdForToken($target))
            || ($vision !== null ? !$vision['token']($target)
                : $visible !== null && !onlineAttackTargetVisible($connection,$records,$map,$target,$accountId,$sceneId,$visible))) {
            continue;
        }
        if (unitUsesCharacterSheet($target)) {
            $key = 'character:' . $target['characterId'];
            if (!isset($records[$key]) && !isset($pending[$key])) {
                $records = array_replace($records, applicationDomainRecords($connection, [$key]));
            }
            $target = synchronizeOnlineCharacterToken($target, $pending[$key]['payload'] ?? applicationDomainPayload($records, $key));
        }
        if ((float) ($target['maxHp'] ?? 0) <= 0 || onlineTokenIsDead($target, $controller !== '')) continue;
        $targets[$id] = $target;
        if (($ability['noDefensePossible'] ?? false) !== true && (float) ($target['hp'] ?? 0) > 0) $eligible[] = $id;
    }
    $targetIds = $gate['targetTokenIds'];
    if (!onlineDefenseIdsEqual(array_keys($targets), $targetIds)) {
        $issues = onlineAreaGateTargetChanges($connection, $records, $pending, $attack, $map, array_keys($targets));
        throw new OnlineAreaGateMovementConflict('Les unités visibles et à portée dans le cône ont changé.', $issues);
    }
    $identityKeys = array_fill_keys(['unitId', 'controllerId', 'layerId'], true);
    foreach ($targetIds as $id) {
        $party = onlineDefenseParty($connection, $records, $targets[$id], $map);
        $expected = $gate['targetParties'][$id] ?? [];
        if ($party['unitId'] !== ($gate['targetUnitIds'][$id] ?? null)
            || canonicalApplicationDomainValue(array_intersect_key($party, $identityKeys))
                !== canonicalApplicationDomainValue(array_intersect_key($expected, $identityKeys))) {
            throw new RuntimeException('Une cible du cône a changé d’identité ou de contrôleur. Refusez cette tentative et visez à nouveau.', 409);
        }
    }
    if (!onlineDefenseIdsEqual($eligible, $gate['defenseEligibleTokenIds'] ?? [])) {
        throw new RuntimeException('Les unités pouvant esquiver le cône ont changé. Refusez cette tentative et visez à nouveau.', 409);
    }
    return array_map(static fn(string $id): array => $targets[$id], $targetIds);
}

function onlineResolveAreaCastGate(PDO $connection,array &$records,array &$pending,array $identity,array $arguments,bool $isGm): array {
    if(!$isGm)throw new RuntimeException('Seul le MJ choisit les esquives de la zone.',403);
    if (($arguments['confirmed'] ?? false) !== true
        || !in_array($arguments['decision'] ?? '', ['approve','reject','restore-position'], true)) {
        throw new RuntimeException('Confirmez la décision de la zone.',400);
    }
    if ($arguments['decision'] === 'restore-position') {
        $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
        return onlineRestoreAreaGatePosition($connection, $records, $pending,
            onlineLightPendingDomainPayload($records, $pending, 'activity'), $arguments);
    }
    if (array_key_exists('oppositionMode', $arguments)
        && (!onlineWantsTotalOpposition($arguments) || $arguments['decision'] !== 'approve')) {
        throw new RuntimeException('Le mode d’opposition de la zone est invalide.',400);
    }
    $records=array_replace($records,applicationDomainRecords($connection,['activity']));
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');$attack=null;
    foreach($activity['attackReceipts']??[] as $receipt)if(($receipt['attack']['id']??'')===($arguments['attackId']??'')){$attack=$receipt['attack'];break;}
    if ($attack === null && is_string($arguments['attackId'] ?? null)) {
        foreach (applicationArchivedAttackFamily($connection, $arguments['attackId'], applicationResourceReceiptClock()) as $receipt) {
            if (($receipt['attack']['id'] ?? '') === $arguments['attackId']) {
                $attack = $receipt['attack'];
                break;
            }
        }
    }
    if ($attack === null && $arguments['decision'] === 'reject') {
        foreach ($activity['pendingAttacks'] ?? [] as $entry) {
            if (($entry['id'] ?? null) !== ($arguments['attackId'] ?? null) || !is_array($entry['areaGate'] ?? null)) continue;
            $activity['pendingAttacks'] = array_values(array_filter($activity['pendingAttacks'], static fn(array $pendingAttack): bool => $pendingAttack['id'] !== $entry['id']));
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            return ['attack' => [...$entry, 'status'=>'rejected', 'resolvedAt'=>(int) floor(microtime(true)*1000)],
                'areaAttacks'=>[], 'deduplicated'=>false, 'discordContent'=>''];
        }
    }
    if(!is_array($attack['areaGate']??null))throw new RuntimeException('Cette zone n’attend pas de décision.',404);
    if (!empty($attack['chanceCastCriticalFailure'])) return ['attack'=>$attack,'areaAttacks'=>[],'deduplicated'=>true,'chanceCastCriticalFailure'=>true];
    $legacyCriticalFailure=($attack['attackId']??'')==='ability-mania-elemental-breath'
        && ($attack['areaGate']['chanceOutcome']['code']??'')==='critical-failure' && ($attack['status']??'')==='pending'
        && !isset($attack['areaGate']['resolutionSignature']);
    if (!$legacyCriticalFailure && $arguments['decision']==='approve'
        && (onlineWantsTotalOpposition($arguments) || onlineWantsTotalOpposition($attack['areaGate']))) {
        if (($arguments['defenseTokenIds'] ?? []) !== []) throw new RuntimeException('La Régie choisit les défenseurs de cette zone.',400);
        $arguments['oppositionMode']='total';
        $arguments['defenseTokenIds']=onlineTotalAreaDefenseIds($connection,$records,$pending,$attack);
        $attack['areaGate']['oppositionMode']='total';
    }
    if (!isset($attack['areaGate']['resolutionSignature'])) {
        $activity = onlinePruneExpiredAttackReceipts($records, $pending, $activity, (int) floor(microtime(true)*1000), $attack['id']);
    }
    if(($attack['areaGate']['kind']??'')==='device-damage')return onlineResolveDeviceDefenseGate($connection,$records,$pending,$identity,$arguments,$attack);
    if(!empty($attack['areaGate']['deferred']))return onlineResolveDeferredDefenseGate($connection,$records,$pending,$identity,$arguments,$attack);
    $allowed=$legacyCriticalFailure?[]:applicationApprovedAreaDefenseIds([...$attack['areaGate'],'targetTokenIds'=>$attack['areaGate']['defenseEligibleTokenIds']??$attack['areaGate']['targetTokenIds']],$arguments['defenseTokenIds']??[]);
    $signature=onlineAreaDefenseSignature($arguments,$allowed);
    if(isset($attack['areaGate']['resolutionSignature'])){
        if($attack['areaGate']['resolutionSignature']!==$signature)throw new RuntimeException('Cette zone a déjà été résolue avec un autre choix.',409);
        return ['attack'=>$attack,'areaAttacks'=>applicationAttackFamilyChildren($connection,$activity,$attack['id'],['areaGateParentId']),
            'deduplicated'=>true];
    }
    $sceneId=$attack['sceneId'];$children=[];$damageBatches=[];$canFire=$arguments['decision']==='approve'&&($attack['areaGate']['chanceOutcome']['code']??'')!=='critical-failure';
    $restored=[];
    if ($legacyCriticalFailure) {
        $restored=onlineRestoreConsumedElementalBreathPotion($connection,$records,$pending,$attack);
        $attack['chanceCastCriticalFailure']=true;
        foreach (['cast','hit','hitRoll','areaGate'] as $key) {
            $outcomeKey=$key==='areaGate'?'chanceOutcome':'outcome';
            if (is_array($attack[$key][$outcomeKey]??null)) $attack[$key][$outcomeKey]['requiresGmValidation']=false;
        }
        if (is_array($attack['cast']['roll']['outcome']??null)) $attack['cast']['roll']['outcome']['requiresGmValidation']=false;
        if ($restored!==[]) {
            $attack['cast']['consumedItemIds']=array_values(array_diff($attack['cast']['consumedItemIds'],$restored));
            $attack['cast']['refundedItemIds']=$restored;
        }
    }
    if($canFire){
        $records=array_replace($records,applicationDomainRecords($connection,['map:'.$sceneId,'initiative:'.$sceneId]));$map=$pending['map:'.$sceneId]['payload']??applicationDomainPayload($records,'map:'.$sceneId);
        $tokens = onlineSceneTokensForLights($connection, $records, $pending, $sceneId);
        $tokenOrder = onlineLightPendingDomainPayload($records, $pending, 'token-index:' . $sceneId)['order'] ?? null;
        if (is_array($tokenOrder)) {
            $indexedIds = array_fill_keys($tokenOrder, true);
            $tokens = array_values(array_filter($tokens, static fn(array $token): bool => isset($indexedIds[$token['id'] ?? ''])));
        }
        $map['tokens'] = $tokens;
        $source=null;foreach($tokens as $token)if($token['id']===$attack['sourceTokenId'])$source=$token;
        if (!$source) {
            $issue = onlineAreaGateMovementDetail($connection, $records, $pending, $attack, $map,
                $attack['sourceTokenId'], null, 'n’est plus sur la scène');
            throw new OnlineAreaGateMovementConflict('Le lanceur n’existe plus.', [$issue]);
        }
        if(unitUsesCharacterSheet($source)){$key='character:'.$source['characterId'];$records=array_replace($records,applicationDomainRecords($connection,[$key]));$source=synchronizeOnlineCharacterToken($source,$pending[$key]['payload']??applicationDomainPayload($records,$key));}
        $ability=null;foreach(normalizeOnlineAbilities($source['abilities']??[]) as $row)if($row['id']===$attack['attackId'])$ability=$row;
        $snapshot=applicationConfiguredElementalBreath($attack['areaGate']['ability']);
        if(!$ability||canonicalApplicationDomainValue($ability)!==canonicalApplicationDomainValue($snapshot))throw new RuntimeException('La compétence du lanceur a changé. Refusez cette tentative.',409);
        if (onlineTokenLayerId($source, $map) !== $attack['layerId'] || unitIdForToken($source) !== $attack['areaGate']['sourceUnitId']
            || onlineTokenControllerIdFromRecords($connection,$records,$source) !== $attack['areaGate']['sourceControllerId']
            || (float) ($source['hp'] ?? 0) <= 0) {
            $issue = onlineAreaGateMovementDetail($connection, $records, $pending, $attack, $map, $source['id'],
                $source, 'a changé ou ne peut plus agir');
            throw new OnlineAreaGateMovementConflict('Le porteur du souffle a changé.', [$issue]);
        }
        $targets = onlineCurrentChanceConeTargets($connection, $records, $pending, $attack, $ability, $source, $tokens, $map);
        if(count($activity['pendingAttacks']??[])-1+count($allowed)>XAR_PENDING_ATTACK_MAXIMUM||count($activity['attackReceipts']??[])+count($targets)>XAR_ATTACK_RECEIPT_MAXIMUM)throw new RuntimeException('La file des attaques est pleine.',409);
        $enemyVisualMap = applicationEnemyAttackVisualSource($source) ? [...$map, 'tokens'=>$tokens] : null;
        $sharedDamageBatch = count($targets)>1 ? onlineSharedAttackDamageBatch($attack,$damageBatches) : null;
        foreach($targets as $target){
            $controller=onlineTokenControllerIdFromRecords($connection,$records,$target);
            $child=$attack;foreach(['areaGate','cast','areaAnchorOnly','validationKind','deferredAbilityCast','hitRoll'] as $key)unset($child[$key]);
            $child['areaGateParties']=['sourceUnitId'=>$attack['areaGate']['sourceUnitId'],'targetUnitId'=>$attack['areaGate']['targetUnitIds'][$target['id']]];
            $child=[...$child,'id'=>'attack-'.randomToken(12),'requestId'=>'area-'.randomToken(12),'targetTokenId'=>$target['id'],'targetName'=>$target['name'],'defenderAccountId'=>$controller,'areaGateParentId'=>$attack['id'],'opposed'=>in_array($target['id'],$allowed,true)&&(float)($target['hp']??0)>0,'defenseStatId'=>'character-stat-agility','defenseRollMode'=>'normal','hit'=>['outcome'=>['automatic'=>true,'success'=>true,'code'=>'success','label'=>'SOUFFLE','requiresGmValidation'=>false]],'damage'=>[],'finalDamage'=>0];
            if ($sharedDamageBatch !== null) $child += ['sharedDamageBatchId'=>$sharedDamageBatch['id'],'sharedDamageAnchorId'=>$attack['id']];
            if (onlineWantsTotalOpposition($arguments)) $child['oppositionMode'] = 'total';
            if($child['opposed']){$child['status']='awaiting-opposition';$activity['pendingAttacks'][]=$child;}
            else{
                $result=onlineRollAttackDamage($child,$target,null,onlineAttackEnhancementState($connection,$records,$pending,$sceneId),$source,$sharedDamageBatch['draws']??null);$summary=$result['damage'];$rolled=$result['rolled'];$roll=onlineRollEntry($identity,$rolled,$ability['name'].' · Dégâts',$source['name']);$roll['visibility']='gm';$roll['revealed']=false;
                $child['damageRoll']=$roll;$child['damage']=[...$summary,'formula'=>$roll['formula'],'breakdown'=>$roll['breakdown'],'rollId'=>$roll['id'],'total'=>$roll['total'],'rollMode'=>$roll['rollMode'],'selectedIndex'=>$roll['selectedIndex']];$child['finalDamage']=$summary['finalDamage'];
                if($child['finalDamage']>0){$health=applyOnlineAttackDamage($connection,$records,$pending,onlineTokenDomainKey($sceneId,$target['id']),$target,$child['finalDamage'],true,[...$summary,'damageType'=>$child['damageType']]);$child=onlineRecordAttackGuard($child,$health);$child['status']=$health['appliedDamage']>0?'applied':'blocked';}else $child['status']='blocked';
                $child = onlineFinalizeAttackDamageRoll($child);
                $activity['nextAttackGuards'] = $pending['activity']['payload']['nextAttackGuards'] ?? $activity['nextAttackGuards'] ?? [];
                if (isset($pending['activity']['payload']['damageOverTime']))
                    $activity['damageOverTime'] = $pending['activity']['payload']['damageOverTime'];
                $activity = onlineMergeAttackActivityRolls($activity, $child, applicationDomainPayload($records,'initiative:'.$sceneId));
                if ($enemyVisualMap !== null) {
                    appendApplicationAttackVisualEvent($activity, $child, $enemyVisualMap, [], [], true, false, [], true);
                }
            }
            $activity['attackReceipts'][]=['requestId'=>$child['requestId'],'accountId'=>$attack['accountId'],'requestSignature'=>$signature,'expiresAt'=>(int)floor(microtime(true)*1000)+XAR_ATTACK_RECEIPT_TTL_MILLISECONDS,'attack'=>$child];$children[]=$child;
        }
        $cue=normalizeApplicationAbilityCompletionCue($ability['completionCue']??null);
        if($spell=applicationTrustedSpellVisual($ability,['sceneId'=>$sceneId,'source'=>$attack['areaGate']['sourcePoint'],'targetPoint'=>$attack['areaGate']['targetPoint'],'variantId'=>$attack['areaGate']['variantId'],'map'=>$map]))$cue['spell']=$spell;
        $attack['areaGate']['visualCueEventId']=appendApplicationAbilityCueEvent($activity,$cue,$sceneId,$attack['layerId'],$source['id'],$attack['visibility']);
    }
    $attack['areaGate']['resolutionSignature']=$signature;$attack['areaGate']['defenseTokenIds']=$allowed;$attack['status']=$canFire?'resolved':($arguments['decision']==='reject'&&!$legacyCriticalFailure?'rejected':'missed');$attack['resolvedAt']=(int)floor(microtime(true)*1000);
    $activity['pendingAttacks']=array_values(array_filter($activity['pendingAttacks']??[],static fn($entry)=>($entry['id']??'')!==$attack['id']));
    foreach ($activity['attackReceipts'] as &$receipt) {
        if (($receipt['attack']['id'] ?? '') !== $attack['id']) continue;
        $receipt['attack'] = $attack;
        if ($damageBatches !== []) $receipt['sharedDamageBatches'] = array_column($damageBatches,'draws','id');
        $receipt['expiresAt'] = $attack['resolvedAt'] + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS;
        break;
    }
    unset($receipt);
    queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    $detail=$canFire?'Cône confirmé · esquive individuelle selon le tableau MJ'
        : ($restored!==[]?'Échec critique · souffle annulé, Potion élémentaire rendue':'Souffle annulé · coûts conservés');
    onlineAppendPlayerAction($connection,$records,$pending,$identity,$sceneId,['kind'=>'attack','attackId'=>$attack['id'],'characterName'=>$attack['sourceName'],'summary'=>$attack['sourceName'].' · '.$attack['attackName'],'detail'=>$detail]);
    foreach($children as $child)if($child['status']==='applied')onlineAppendAppliedDamageAction($connection,$records,$pending,$identity,$child);
    return ['attack'=>$attack,'areaAttacks'=>$children,'deduplicated'=>false,...($legacyCriticalFailure?['chanceCastCriticalFailure'=>true]:[])];
}
