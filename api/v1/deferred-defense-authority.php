<?php
declare(strict_types=1);
require_once __DIR__.'/weapon-turn-limits.php';
require_once __DIR__.'/attack-receipt-retention.php';
require_once __DIR__.'/area-gate-movement.php';

function onlineDefenseIdsEqual(array $left,array $right):bool{sort($left,SORT_STRING);sort($right,SORT_STRING);return $left===$right;}
function onlineDefenseParty(PDO $connection,array $records,array $token,array $map):array{
    $point=applicationTokenSpatialFootprint($token,$map);
    return ['unitId'=>unitIdForToken($token),'controllerId'=>onlineTokenControllerIdFromRecords($connection,$records,$token),'layerId'=>onlineTokenLayerId($token,$map),'x'=>$point['x'],'y'=>$point['y'],'size'=>$point['size']??$token['size']??40];
}
function onlineWeaponTurnState(array $records,array $pending,string $sceneId,array $map=[]):array{
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records,'activity');
    return ['activeSceneId'=>$sceneId,'map'=>$map,'initiative'=>$pending['initiative:'.$sceneId]['payload']??applicationDomainPayload($records,'initiative:'.$sceneId),
        'actionTimers'=>$activity['actionTimers']??[], 'attackEnhancements'=>$activity['attackEnhancements']??[]];
}
function onlineAbilitySourceVisibility(array $map, array $source, ?array $character, string $sceneId): array
{
    $physical = applicationTokenSpatialFootprint($source, $map);
    $observer = ['x'=>$physical['x'], 'y'=>$physical['y'], 'visionDistance'=>onlineTokenVisionDistance($source, $character),
        'darkVision'=>onlineTokenDarkVision($source, $character), 'source'=>'token'];
    $occlusion = applicationActiveMapOcclusionState($map, $map['tokens'] ?? []);
    $mask = applicationComputeVisionMask($occlusion, [$observer], $map['gridSize'] ?? 50);
    $clear = onlineVisiblePathPointTester(applicationActiveMapFogState($map), $mask);
    $mist = applicationCreateMistVision($map['visionZones'] ?? [], [...$map, ...$occlusion],
        [[...$observer, 'size'=>$physical['size'] ?? 40, 'mask'=>$mask]], ['sceneId'=>$sceneId, 'layerId'=>onlineTokenLayerId($source,$map)]);
    return [
        'point'=>static fn($x,$y) => $clear($x,$y) && !applicationMistShadowAtPoint($mist,$x,$y),
        'token'=>static fn(array $token) => $token['id'] === $source['id']
            || (empty($token['hidden']) && empty($token['dimSilhouette']) && onlineTokenOnActiveLayer($token,$map)
                && applicationTerrainBarrierPointVisible(applicationTokenSpatialFootprint($token,$map),$map,$clear)
                && applicationMistTokenVisibility($mist,$token) === 'clear'),
    ];
}
function onlineAbilitySourceMovementView(PDO $connection, array &$records, array $pending, string $sceneId, array $map,
    array $tokens, array $source): array
{
    $physicalTokens = onlineSceneTokensForLights($connection, $records, $pending, $sceneId);
    $map['tokens'] = $physicalTokens;
    $key = 'character:' . ($source['characterId'] ?? '');
    $character = unitUsesCharacterSheet($source) ? ($pending[$key]['payload'] ?? applicationDomainPayload($records,$key)) : [];
    $vision = onlineAbilitySourceVisibility($map,$source,$character ?: null,$sceneId);
    $seen = [];
    foreach ($tokens as &$token) {
        $seen[$token['id']] = true;
        if (!$vision['token']($token)) $token['hidden'] = true;
    }
    unset($token);
    foreach ($physicalTokens as $token) {
        if (!isset($seen[$token['id']])) $tokens[] = [...$token, 'hidden'=>true];
    }
    $map['_chargeVisible'] = $vision['point'];
    return [$tokens, $map];
}
function onlineBodyChargeGateFinalId(array $gate): ?string
{
    if (is_string($gate['bodyChargeFinalTokenId'] ?? null)) return $gate['bodyChargeFinalTokenId'];
    if (($gate['kind'] ?? '') !== 'complex-start' || !applicationIsBodyCharge($gate['definition'] ?? [])) return null;
    $request = $gate['requestBody'] ?? [];
    $selection = $request['initialSelection'] ?? $request['chargeSelection'] ?? [];
    return is_string($selection['allocations'][0]['tokenId'] ?? null) ? $selection['allocations'][0]['tokenId'] : null;
}
function onlineRebasePrunedComplexWorkflow(array $execution, array $arguments, array $gate): array
{
    if (empty($gate['removedTargetTokenIds'])) return $execution;
    $selection = $arguments['initialSelection'] ?? $arguments['chargeSelection'] ?? [];
    $allocations = $selection['allocations'] ?? [];
    if ($allocations === []) return $execution;
    foreach ($execution['workflow']['steps'] as &$step) {
        if ($step['type'] !== 'targets') continue;
        $step['minTargets'] = min($step['minTargets'], count($allocations));
        if ($step['allocationTotal'] > 0) $step['allocationTotal'] = array_sum(array_column($allocations, 'count'));
        break;
    }
    unset($step);
    return $execution;
}

function onlineComplexDefensePreview(PDO $connection,array &$records,array $pending,array $identity,array $arguments,array $ability,array $source,string $sceneId,array $map,bool $isGm,bool $sourceSightPath,array $approvedGate=[]):?array{
    $first=$ability['workflow']['steps'][0]??[];$pathStrike=!empty($first['pathStrike']['staged']);$charge=null;$allocated=false;foreach($ability['workflow']['steps']as$step){if(!empty($step['charge']['staged']))$charge=$step;if($step['type']==='allocated-attacks')$allocated=true;}
    if((($first['type']??'')!=='targets'&&!$pathStrike)||!$allocated)return null;
    $selection=$arguments['initialSelection']??$arguments['chargeSelection']??null;
    if(!is_array($selection)||!is_array($selection['allocations']??null))throw new RuntimeException('Choisissez et confirmez les cibles avant de demander les défenses au MJ.',400);
    $bodyCharge=$charge!==null&&applicationIsBodyCharge($ability);
    $sourceSight=$bodyCharge||($pathStrike&&$sourceSightPath);
    $tokens=onlineComplexAbilitySceneTokens($connection,$records,$sceneId,$map,(string)$identity['id'],$sourceSight||$isGm,$pending);$map['tokens']=$tokens;$attackSource=$source;foreach($tokens as$token)if($token['id']===$source['id'])$attackSource=$token;
    if($sourceSight)[$tokens,$map]=onlineAbilitySourceMovementView($connection,$records,$pending,$sceneId,$map,$tokens,$attackSource);
    if($pathStrike&&!$sourceSight){$visibleIds=array_column($tokens,'id');foreach(onlineSceneTokensForLights($connection,$records,$pending,$sceneId)as$t)if(!in_array($t['id'],$visibleIds,true))$tokens[]=[...$t,'hidden'=>true];$map['tokens']=$tokens;if($isGm){$occlusion=applicationActiveMapOcclusionState($map,$tokens);$physical=applicationTokenSpatialFootprint($source,$map);$character=applicationDomainPayload($records,'character:'.($source['characterId']??''));$origin=[['x'=>$physical['x'],'y'=>$physical['y'],'visionDistance'=>onlineTokenVisionDistance($source,$character?:null),'darkVision'=>onlineTokenDarkVision($source,$character?:null),'source'=>'token']];$map['_chargeVisible']=onlineVisiblePathPointTester(applicationActiveMapFogState($map),applicationComputeVisionMask($occlusion,$origin,$map['gridSize']??50));}else $map['_chargeVisible']=onlineMapMovementVisibility($connection,$records,$map,(string)$identity['id'],$sceneId);$activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');$map['_abilityExecutions']=$activity['abilityExecutions']??[];$map['_abilityMovementLeases']=$activity['abilityMovementLeases']??[];$map['_abilityTimedConditions']=onlineDeviceState($connection,$records,$pending)['devices']['timedConditions'];}
    if ($pathStrike && $sourceSight) {
        $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
        $map['_abilityExecutions']=$activity['abilityExecutions']??[];
        $map['_abilityMovementLeases']=$activity['abilityMovementLeases']??[];
        $map['_abilityTimedConditions']=onlineDeviceState($connection,$records,$pending)['devices']['timedConditions'];
    }
    $command=[...$selection,'action'=>'select-targets','opposed'=>false];if(isset($selection['attackPlan']))$command['attackPlan']=array_map(static fn($strike)=>[...$strike,'opposed'=>false],$selection['attackPlan']);
    $reason=weaponAttackPlanReason(onlineWeaponTurnState($records,$pending,$sceneId,$map),$attackSource,$command['attackPlan']??[],['sceneId'=>$sceneId]);if($reason!=='')throw new RuntimeException($reason,409);
    $now=(int)floor(microtime(true)*1000);$preview=createApplicationComplexAbilityExecution(['id'=>'execution-preview-'.randomToken(12),'requestId'=>$arguments['requestId'],'sceneId'=>$sceneId,'layerId'=>onlineTokenLayerId($source,$map),'sourceTokenId'=>$source['id'],'sourceName'=>$source['name'],'characterId'=>unitUsesCharacterSheet($source)?($source['characterId']??''):'','controllerAccountId'=>$identity['id'],'ability'=>$ability,'sourcePosition'=>applicationAbilityMovementSource($attackSource,$map,($ability['mountedMovement']??false)===true),'preview'=>true,'now'=>$now]);
    $preview = onlineRebasePrunedComplexWorkflow($preview, $arguments, $approvedGate);
    $initiative=$pending['initiative:'.$sceneId]['payload']??applicationDomainPayload($records,'initiative:'.$sceneId);$context=['actor'=>['id'=>$identity['id'],'role'=>$isGm?'gm':'player'],'tokens'=>$tokens,'map'=>$map,'preview'=>true,'combatActive'=>($initiative['active']??false)===true,'currentTokenId'=>$initiative['order'][$initiative['currentIndex']??0]??'','now'=>$now,'roll'=>static function(){throw new RuntimeException('Une préparation ne peut lancer aucun dé.',500);}];
    if($pathStrike){$movementSelection=$arguments['movementSelection']??null;if(!is_array($movementSelection))throw new RuntimeException('Préparez le point final et le trajet avant les défenses.',400);$preview=applyApplicationComplexAbilityCommand($preview,['action'=>'plan-path-strike','selection'=>[...$movementSelection,'targetTokenIds'=>array_column($selection['allocations'],'tokenId')],'expectedRevision'=>$preview['revision']],$context);$preview=applyApplicationComplexAbilityCommand($preview,['action'=>'confirm-movement','expectedRevision'=>$preview['revision']],$context);}
    $preview=applyApplicationComplexAbilityCommand($preview,[...$command,'expectedRevision'=>$preview['revision']],$context);
    if($charge!==null)$preview=applyApplicationComplexAbilityCommand($preview,['action'=>'plan-charge','expectedRevision'=>$preview['revision'],
        ...($bodyCharge&&array_key_exists('pathTargetTokenIds',$selection)?['pathTargetTokenIds'=>$selection['pathTargetTokenIds']]:[])],$context);
    $ids=$charge!==null?array_column($preview['stepStates'][$charge['id']]['allocations']??[],'tokenId'):array_column($selection['allocations'],'tokenId');$targets=[];
    foreach($ids as$id){$target=null;foreach($tokens as$token)if($token['id']===$id)$target=$token;if($target===null)throw new RuntimeException('Une cible préparée n’est plus visible.',409);$targets[]=$target;}
    return ['targets'=>$targets,'selection'=>$command,'charge'=>$charge!==null,...($pathStrike?['pathStrike'=>true,'pathStrikeFingerprint'=>hash('sha256',json_encode(canonicalApplicationDomainValue(array_intersect_key($preview['stepStates'][$first['id']],array_flip(['origin','destination','points','distanceMeters','sourceSize','targets','targetPositions','finalPath']))),JSON_THROW_ON_ERROR))]:[])];
}
function onlineApplyApprovedComplexSelection(PDO $connection,array &$records,array &$pending,array $table,array $execution,array $arguments,array $approval,array $authority=[]):array{
    $selection=$arguments['initialSelection']??$arguments['chargeSelection']??null;if(!is_array($selection))return $execution;$allowed=$approval['defenseTokenIds'];
    $command=[...$selection,'action'=>'select-targets','opposed'=>true,'defenseTokenIds'=>$allowed];if(isset($selection['attackPlan']))$command['attackPlan']=array_map(static fn($strike)=>[...$strike,'opposed'=>in_array($strike['tokenId'],$allowed,true)],$selection['attackPlan']);$commands=[$command];
    if(!empty($execution['workflow']['steps'][0]['pathStrike']['staged']))$commands=[['action'=>'plan-path-strike','selection'=>[...($arguments['movementSelection']??[]),'targetTokenIds'=>array_column($selection['allocations'],'tokenId')]],['action'=>'confirm-movement'],$command];
    if(array_filter($execution['workflow']['steps'],static fn($step)=>!empty($step['charge']['staged']))){
        $ids=$approval['gate']['targetTokenIds'];
        $commands[]=['action'=>'plan-charge',...(applicationIsBodyCharge($execution)?['pathTargetTokenIds'=>array_values(array_diff($ids,[$selection['allocations'][0]['tokenId']]))]:[])];
        $commands[]=['action'=>'confirm-movement','defenses'=>array_map(static fn($id)=>['tokenId'=>$id,'opposed'=>in_array($id,$allowed,true)],$ids)];
    }
    foreach($commands as$index=>$command){$result=onlineUseComplexAbility($connection,$records,$pending,$table,$approval['gm'],['action'=>'command','requestId'=>'prepare-'.$execution['id'].'-'.$index,'executionId'=>$execution['id'],'expectedRevision'=>$execution['revision'],'command'=>$command],true,null,$authority);$execution=$result['execution'];}
    return $execution;
}
function onlineQueueDeferredDefenseGate(PDO $connection,array &$records,array &$pending,array $identity,array $arguments,array $context):array{
    $kind=$context['kind']??'defense-selection';$source=$context['source'];$definition=$context['definition'];$sceneId=$context['sceneId'];$map=$context['map'];$targets=$context['targets'];$isGm=$context['isGm'];$preparedHit=$context['preparedHit']??null;
    $map['tokens']=onlineSceneTokensForLights($connection,$records,$pending,$sceneId);
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');$ids=array_column($targets,'id');$eligible=[];
    foreach($targets as $target)if(($definition['noDefensePossible']??false)!==true&&(float)($target['hp']??0)>0&&($preparedHit===null||(!empty($preparedHit['outcomes'][$target['id']]['success'])&&empty($preparedHit['outcomes'][$target['id']]['breaksOpposition']))))$eligible[]=$target['id'];
    if($ids===[]&&empty($context['targetPoint'])&&($definition['terrainBarrier']['shape']??'')!=='thorn-wall')throw new RuntimeException('Cette action ne touche plus aucune unité admissible.',409);
    $now=(int)floor(microtime(true)*1000);
    $activity['attackReceipts']=onlineRetainedAttackReceipts($activity,$now);
    if(count($ids)>100||count($activity['pendingAttacks']??[])>=XAR_PENDING_ATTACK_MAXIMUM||count($activity['attackReceipts']??[])>=XAR_ATTACK_RECEIPT_MAXIMUM)throw new RuntimeException('La file des décisions de combat est pleine.',429);
    foreach($activity['pendingAttacks']??[]as$existing)if(!empty($existing['areaGate']['deferred'])&&$existing['sourceTokenId']===$source['id']&&$existing['attackId']===($arguments['attackId']??$arguments['abilityId']))throw new RuntimeException('Cette action attend déjà la décision du MJ.',409);
    $parties=[];foreach($targets as$target)$parties[$target['id']]=onlineDefenseParty($connection,$records,$target,$map);
    $attack=['id'=>'attack-'.randomToken(12),'requestId'=>$arguments['requestId'],'sceneId'=>$sceneId,'layerId'=>onlineTokenLayerId($source,$map),'sourceTokenId'=>$source['id'],'sourceName'=>$source['name'],'targetTokenId'=>$source['id'],'targetName'=>'Cibles sélectionnées','accountId'=>$identity['id'],'attackerRole'=>$isGm?'gm':'player','playerName'=>$identity['display_name']??'Joueur','visibility'=>$isGm&&!($context['visible']??true)?'gm':'public','attackId'=>$arguments['attackId']??$arguments['abilityId'],'attackName'=>$definition['name']??'Action de groupe','attackKind'=>$arguments['attackKind']??'ability','status'=>'pending','validationKind'=>'area-gate','areaAnchorOnly'=>true,'damage'=>[],'finalDamage'=>0,'opposed'=>false,'createdAt'=>$now,
        ...($preparedHit!==null?['hit'=>$preparedHit['hit']]:[]),'areaGate'=>['version'=>1,'kind'=>$kind,'deferred'=>true,...(!empty($context['sourceSight'])?['sourceSight'=>true]:[]),...($preparedHit!==null?['preparedHit'=>$preparedHit]:[]),...(isset($context['pathStrikeFingerprint'])?['pathStrikeFingerprint'=>$context['pathStrikeFingerprint']]:[]),'defenseStatId'=>'','targetTokenIds'=>$ids,'defenseEligibleTokenIds'=>$eligible,'requestBody'=>$arguments,'definition'=>$definition,'sourcePoint'=>applicationTokenSpatialFootprint($source,$map),'targetPoint'=>$context['targetPoint']??null,'sourceParty'=>onlineDefenseParty($connection,$records,$source,$map),'targetParties'=>$parties,'targetNames'=>array_column($targets,'name','id')]];
    if (onlineWantsTotalOpposition($arguments)) $attack['areaGate']['oppositionMode'] = 'total';
    $activity['pendingAttacks'][]=$attack;$activity['attackReceipts'][]=['requestId'=>$arguments['requestId'],'accountId'=>$identity['id'],'requestSignature'=>$context['requestSignature'],'expiresAt'=>$now+XAR_ATTACK_RECEIPT_TTL_MILLISECONDS,'attack'=>$attack];
    queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    onlineAppendPlayerAction($connection,$records,$pending,$identity,$sceneId,['kind'=>'attack','attackId'=>$attack['id'],'characterName'=>$source['name'],'summary'=>$source['name'].' prépare '.$attack['attackName'],'detail'=>'Défenses individuelles en attente du MJ · aucun coût ni dégât appliqué']);
    return ['attack'=>$isGm?$attack:publicOnlineAttackResult($attack,true,false),'pendingAreaGate'=>true,'execution'=>null,'rolls'=>[],'deduplicated'=>false,'discordContent'=>''];
}
function onlineAssertDeferredDefenseParties(PDO $connection,array &$records,array $pending,array $attack,array $allowed):array{
    $gate = $attack['areaGate'];
    $map = onlineAreaGateSceneMap($connection, $records, $pending, $attack['sceneId']);
    $tokensById = array_column($map['tokens'] ?? [], null, 'id');
    $sourceId = $attack['sourceTokenId'];
    $source = $tokensById[$sourceId] ?? null;
    $issues = [];
    $sourceChanged = !$source || canonicalApplicationDomainValue(onlineDefenseParty($connection, $records, $source, $map))
        !== canonicalApplicationDomainValue($gate['sourceParty']) || (float) ($source['hp'] ?? 0) <= 0
        || (!empty($source['hidden']) && !onlineAreaGateCanAffectHidden($attack, $sourceId));
    if ($sourceChanged) {
        $issues[] = onlineAreaGateMovementDetail($connection, $records, $pending, $attack, $map, $sourceId, $source,
            $source === null ? 'n’est plus sur la scène' : 'a changé depuis la préparation');
    }
    $chargeFinalId=onlineBodyChargeGateFinalId($gate);
    $areaTargeting = $gate['definition']['damageTargeting'] ?? [];
    $usesLiveArea = ($gate['kind'] ?? '') === 'defense-selection' && ($areaTargeting['mode'] ?? '') === 'area'
        && ($gate['requestBody']['targetingMode'] ?? '') !== 'single';
    $areaAnchorId = ($areaTargeting['origin'] ?? 'target') === 'target' ? ($gate['requestBody']['targetTokenId'] ?? '') : '';
    $targets=[];$eligible=[];
    foreach($gate['targetTokenIds']as$id){$target=$tokensById[$id]??null;
        if ($sourceChanged && $id === $sourceId) continue;
        $party=$target!==null?onlineDefenseParty($connection,$records,$target,$map):[];
        $expected=$gate['targetParties'][$id]??[];
        // The normal area resolver recalculates the complete group on the current
        // map. A recipient can move inside it, but a targeted center cannot move.
        if(($chargeFinalId!==null&&$id!==$chargeFinalId)||($usesLiveArea&&$id!==$areaAnchorId)){
            $keys=array_flip(['unitId','controllerId','layerId']);
            $party=array_intersect_key($party,$keys);$expected=array_intersect_key($expected,$keys);
        }
        if(!$target||!empty($target['hidden'])||($chargeFinalId!==null&&!empty($target['dimSilhouette']))||canonicalApplicationDomainValue($party)!==canonicalApplicationDomainValue($expected)||onlineTokenIsDead($target,onlineTokenControllerIdFromRecords($connection,$records,$target)!=='')){
            if($chargeFinalId!==null&&$id!==$chargeFinalId)continue;
            $issues[] = onlineAreaGateMovementDetail($connection, $records, $pending, $attack, $map, $id, $target,
                $target === null ? 'n’est plus sur la scène' : 'a changé depuis la préparation');
            continue;
        }
        $targets[]=$target;if(($gate['definition']['noDefensePossible']??$gate['ability']['noDefensePossible']??false)!==true&&(float)($target['hp']??0)>0&&(!isset($gate['preparedHit'])||(!empty($gate['preparedHit']['outcomes'][$id]['success'])&&empty($gate['preparedHit']['outcomes'][$id]['breaksOpposition']))))$eligible[]=$id;
    }
    if ($issues !== []) {
        $message = $sourceChanged ? 'Le lanceur a changé depuis la préparation.'
            : ($chargeFinalId !== null ? 'La cible finale a changé.' : 'Une cible a changé.');
        throw new OnlineAreaGateMovementConflict($message, $issues);
    }
    if($chargeFinalId===null&&(!onlineDefenseIdsEqual($eligible,$gate['defenseEligibleTokenIds'])||array_diff($allowed,$eligible)!==[]))throw new RuntimeException('Les cibles pouvant se défendre ont changé.',409);
    if($chargeFinalId!==null&&!in_array($chargeFinalId,array_column($targets,'id'),true))throw new RuntimeException('La cible finale n’est plus disponible.',409);
    return compact('map','source','targets','eligible');
}
function onlineResolveDeferredDefenseGate(PDO $connection,array &$records,array &$pending,array $identity,array $arguments,array $attack):array{
    $gate=$attack['areaGate'];$allowed=applicationApprovedAreaDefenseIds([...$gate,'targetTokenIds'=>$gate['defenseEligibleTokenIds']??$gate['targetTokenIds']],$arguments['defenseTokenIds']??[]);$signature=onlineAreaDefenseSignature($arguments,$allowed);
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    if(isset($gate['resolutionSignature'])){
        if($gate['resolutionSignature']!==$signature)throw new RuntimeException('Cette action a déjà reçu une autre décision.',409);
        $result=['attack'=>$attack,'areaAttacks'=>applicationAttackFamilyChildren($connection,$activity,$attack['id'],['areaGateParentId']),
            'deduplicated'=>true];
        if(!empty($gate['executionId']))foreach($activity['abilityExecutions']??[]as$execution)if($execution['id']===$gate['executionId'])$result['execution']=$execution;
        return $result;
    }
    $released=null;
    if($arguments['decision']==='approve'){
        $partyCheck=onlineAssertDeferredDefenseParties($connection,$records,$pending,$attack,$allowed);
        $gate['resolving']=true;$attack['areaGate']=$gate;foreach($activity['pendingAttacks']as&$entry)if($entry['id']===$attack['id'])$entry=$attack;unset($entry);foreach($activity['attackReceipts']as&$entry)if(($entry['attack']['id']??'')===$attack['id'])$entry['attack']=$attack;unset($entry);queueOnlineDomainUpsert($pending,$records,'activity',$activity);
        $actor=['id'=>$attack['accountId'],'display_name'=>$attack['playerName'],'effective_mode'=>$attack['attackerRole'],'permanent_role'=>$attack['attackerRole']];$request=[...$gate['requestBody'],'requestId'=>'release-'.$attack['id']];$table=$pending['table']['payload']??applicationDomainPayload($records,'table');
        if ($gate['kind']!=='complex-start' && onlineWantsTotalOpposition($gate)) {
            $request['oppositionMode']='total';$request['opposed']=true;
        }
        $approval=['gate'=>$gate,'defenseTokenIds'=>$allowed,'gm'=>$identity,'attack'=>$attack,
            ...($gate['kind']==='complex-start' && onlineWantsTotalOpposition($gate) ? ['parentAttackId'=>$attack['id']] : [])];
        if(onlineBodyChargeGateFinalId($gate)!==null){
            $approval['gate']['targetTokenIds']=array_column($partyCheck['targets'],'id');
            $approval['gate']['defenseEligibleTokenIds']=$partyCheck['eligible'];
            $approval['defenseTokenIds']=array_values(array_intersect($allowed,$partyCheck['eligible']));
        }
        if ($gate['kind'] === 'complex-start') {
            $released = onlineUseComplexAbility($connection,$records,$pending,$table,$actor,$request,$attack['attackerRole']==='gm',null,['defenseApproval'=>$approval]);
        } else {
            // Each target and its effects read the same working journal. The
            // transaction validates and serializes it once after all strikes.
            $previousActivity = $pending['activity'] ?? null;
            $pending['activity']['payload'] = $previousActivity['payload'] ?? $activity;
            $pending['activity']['deferActivityUpsert'] = true;
            try {
                $released = onlinePerformTargetAttack($connection,$records,$pending,$table,$actor,$request,$attack['attackerRole']==='gm',['sceneId'=>$attack['sceneId'],'defenseApproval'=>$approval]);
                $stagedActivity = $pending['activity'];
            } finally {
                if ($previousActivity === null) unset($pending['activity']);
                else $pending['activity'] = $previousActivity;
            }
            if (isset($stagedActivity['settledOverdriveDebtIds'])) {
                $pending['activity']['settledOverdriveDebtIds'] = $stagedActivity['settledOverdriveDebtIds'];
            }
            queueOnlineDomainUpsert($pending, $records, 'activity', $stagedActivity['payload']);
        }
        if(!empty($released['pendingAreaGate']))throw new RuntimeException('La décision doit porter sur cette préparation exacte.',409);
    }
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');$childIds=[];if(!empty($released['attack']['id']))$childIds[]=$released['attack']['id'];foreach($released['areaAttacks']??[]as$child)$childIds[]=$child['id'];$children=[];
    foreach($activity['attackReceipts']as&$receipt)if(in_array($receipt['attack']['id']??'',$childIds,true)){$child=&$receipt['attack'];$child['areaGateParentId']=$attack['id'];$child['areaGateParties']=['sourceUnitId'=>$gate['sourceParty']['unitId'],'targetUnitId'=>$gate['targetParties'][$child['targetTokenId']]['unitId']??''];$children[]=$child;unset($child);}unset($receipt);
    foreach($activity['pendingAttacks']??[]as$index=>$child)if(in_array($child['id'],$childIds,true)){
        $activity['pendingAttacks'][$index]['areaGateParentId']=$attack['id'];
        $activity['pendingAttacks'][$index]['areaGateParties']=['sourceUnitId'=>$gate['sourceParty']['unitId'],'targetUnitId'=>$gate['targetParties'][$child['targetTokenId']]['unitId']??''];
    }
    $gate['resolutionSignature']=$signature;$gate['defenseTokenIds']=$allowed;if(!empty($released['execution']['id']))$gate['executionId']=$released['execution']['id'];unset($gate['resolving']);$attack['areaGate']=$gate;$attack['status']=$arguments['decision']==='approve'?'resolved':'rejected';$attack['resolvedAt']=(int)floor(microtime(true)*1000);
    $activity['pendingAttacks']=array_values(array_filter($activity['pendingAttacks']??[],static fn($entry)=>$entry['id']!==$attack['id']));
    foreach ($activity['attackReceipts'] as &$receipt) {
        if (($receipt['attack']['id'] ?? '') !== $attack['id']) continue;
        $receipt['attack'] = $attack;
        $receipt['areaAttackIds'] = $childIds;
        $receipt['expiresAt'] = $attack['resolvedAt'] + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS;
        break;
    }
    unset($receipt);
    queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    return ['attack'=>$attack,'areaAttacks'=>$children,...(!empty($released['execution'])?['execution'=>$released['execution'],'initialSelectionApplied'=>true]:[]),...(!empty($released['pendingValidation'])?['pendingValidation'=>true]:[]),'deduplicated'=>false,'discordContent'=>$released['discordContent']??''];
}
