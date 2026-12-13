<?php
declare(strict_types=1);
require_once __DIR__.'/device-state.php';
require_once __DIR__.'/telluric-station.php';
require_once __DIR__.'/silk-web.php';
require_once __DIR__.'/device-defense-gates.php';
require_once __DIR__.'/trass-beam.php';
require_once __DIR__.'/explosion-presentation.php';
require_once __DIR__.'/experimental-mixture.php';

function onlineDeviceDirect(array $a,array $b,array $map): bool {
    $occlusion=applicationActiveMapOcclusionState($map);$walls=$occlusion['walls'];$bytes=applicationWallMaskBytes($walls);
    if($bytes===null || ($walls['mask']??'')==='') return true;
    $steps=max(1,(int)ceil(hypot(($a['x']-$b['x'])*$occlusion['naturalWidth']/100,($a['y']-$b['y'])*$occlusion['naturalHeight']/100)));
    for($i=0;$i<=$steps;$i++) { $x=(int)round(($a['x']+($b['x']-$a['x'])*$i/$steps)/100*($walls['width']-1));$y=(int)round(($a['y']+($b['y']-$a['y'])*$i/$steps)/100*($walls['height']-1));if(applicationMaskBit($bytes,$y*$walls['width']+$x)) return false; }
    return true;
}
function onlineDeviceOverlayRecords(array $records,array $pending): array {
    foreach($pending as $key=>$entry) { if(($entry['operation']??'upsert')==='delete')unset($records[$key]);else $records[$key]=[...($records[$key]??[]),'payload'=>$entry['payload']]; }return $records;
}
function onlineOpportunityRequests(PDO $db,array &$records,array $pending,array $map,array $mover,array $start,array $destination,mixed $path,string $sceneId):array {
    $state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),$sceneId,$mover['layerId']??'ground');
    return applicationOpportunityRequests($map,$mover,$start,$destination,$path,$sceneId,null,null,$state,$state['initiative']??[]);
}
function onlineDeviceState(PDO $db,array &$records,array $pending): array {
    $records=array_replace(applicationDomainRecords($db),$records);return domainsToApplicationState(onlineDeviceOverlayRecords($records,$pending),0);
}
function onlineDeviceFlush(array $state,array &$records,array &$pending): void {
    foreach(legacyStateToDomains($state) as $key=>$payload) {
        if(!in_array($key,['devices','items','activity','luck'],true)&&!str_starts_with($key,'character:')&&!str_starts_with($key,'token:')&&!str_starts_with($key,'token-index:'))continue;
        $before=$pending[$key]['payload']??applicationDomainPayload($records,$key);
        if(dsCanonical($before)!==dsCanonical($payload)) queueOnlineDomainUpsert($pending,$records,$key,$payload);
    }
}
function onlineDeviceReadJokerStock(array &$state,array $pending): void {
    $sync=static function(array &$entity,string $key)use($pending):void {
        $current=$pending[$key]['payload']??null;
        if(!is_array($current)||!array_key_exists('specialSuccessStock',$current))return;
        $entity['specialSuccessStock']=$current['specialSuccessStock'];
    };
    foreach($state['characters'] as &$sheet)$sync($sheet,'character:'.$sheet['id']);unset($sheet);
    foreach($state['map']['tokens'] as &$token)$sync($token,onlineTokenDomainKey($state['activeSceneId'],$token['id']));unset($token);
    foreach($state['scenes']??[] as $index=>$scene)if(isset($scene['combat']['map']['tokens'])) {
        foreach($state['scenes'][$index]['combat']['map']['tokens'] as &$token)$sync($token,onlineTokenDomainKey($scene['id'],$token['id']));unset($token);
    }
}
function onlineDeviceReadChanges(array &$state,array &$owner,array $records,array $pending): void {
    onlineDeviceReadJokerStock($state,$pending);
    $new=domainsToApplicationState(onlineDeviceOverlayRecords($records,$pending),0);
    foreach($state['devices']['timedConditions'] as &$condition){$i=dsIndex($new['devices']['timedConditions'],$condition['id']);if($i>=0&&!empty($new['devices']['timedConditions'][$i]['escapeWindowClosed']))$condition['escapeWindowClosed']=true;}unset($condition);
    foreach(['actionTimers','resourceReceipts','rolls','abilityCueEvents','luckStatistics'] as $key) if(isset($new[$key]))$state[$key]=$new[$key];
    if (isset($new['devices']['pendingStationMana'])) $state['devices']['pendingStationMana'] = $new['devices']['pendingStationMana'];
    foreach($state['devices']['devices'] as &$device) {
        $index=dsIndex($new['devices']['devices'],$device['id']);
        if($index>=0&&isset($new['devices']['devices'][$index]['mana'])){$device['mana']=$new['devices']['devices'][$index]['mana'];$device['revision']=max($device['revision'],$new['devices']['devices'][$index]['revision']);}
    }unset($device);
    $current=unitById($new,$owner['id'],false);
    if($current){$owner['resources']=$current['resources'];$owner['fatigue']=$current['fatigue']??['current'=>0,'max'=>150];$owner['specialSuccessStock']=$current['specialSuccessStock']??0;persistUnitResources($state,$owner);}
    foreach($state['map']['tokens'] as &$token) if(unitUsesCharacterSheet($token)&&$token['characterId']===$owner['id'])$token=synchronizeOnlineCharacterToken($token,$owner);
    unset($token);
}
function onlineDeviceContext(PDO $db,array &$records,array &$pending,array $identity): array {
    return ['now'=>gmdate('c'),'nowMs'=>(int)floor(microtime(true)*1000),'id'=>static fn($prefix)=>$prefix.'-'.randomToken(16),'direct'=>'onlineDeviceDirect',
        'cast'=>static function(array &$state,array &$store,array &$owner,array $token,array $ability,array $args,bool $allowStation=true)use($db,&$records,&$pending,$identity):array {
            onlineDeviceFlush($state,$records,$pending);$sheet=($owner['unitKind']??'')==='token'?null:$owner;$source=$sheet?synchronizeOnlineCharacterToken($token,$sheet):$token;$sceneId=$state['activeSceneId'];
            $plan=onlinePrepareAbilityCasting($db,$ability,$source,$sceneId,$state['initiative'],$pending['activity']['payload']??applicationDomainPayload($records,'activity'),null,$state,allowStation:$allowStation);
            $cast=onlineAbilityCastingRoll($plan,$source,$identity,$args,$token['layerId']??'ground',$sheet,true);
            $remarkable=($cast['outcome']['requiresGmValidation']??false)===true;
            $cast=onlineCommitAbilityCasting($db,$records,$pending,$plan,$cast,$source,$identity,true,true,!$remarkable);
            onlineDeviceReadChanges($state,$owner,$records,$pending);$cast['pendingGmApproval']=$remarkable;
            if($remarkable){$cast['_devicePlan']=$plan;$cast['_deviceIdentity']=['id'=>$identity['id'],'display_name'=>$identity['display_name']??$owner['name'],'effective_mode'=>$identity['effective_mode'],'permanent_role'=>$identity['permanent_role']];}
            return $cast;
        },
        'finishCast'=>static function(array &$state,array &$owner,array $token,array $ability,array $cast,string $sceneId)use($db,&$records,&$pending):array {
            onlineDeviceFlush($state,$records,$pending);$plan=$cast['_devicePlan'];$identity=$cast['_deviceIdentity'];
            if (applicationIsStationaryLauncherAbility($ability)) $plan=[...$plan,'restRecharge'=>'none','restUseCount'=>0,
                'combatUseLimit'=>0,'cooldownRounds'=>0,'trackUses'=>false,'reusableInTurn'=>false,'reducedFailureEnabled'=>false,
                'remainingRounds'=>0];
            unset($cast['_devicePlan'],$cast['_deviceIdentity']);
            $cast['pendingGmApproval']=false;
            $cast=onlineCommitAbilityCasting($db,$records,$pending,$plan,$cast,($owner['unitKind']??'')==='token'?$token:synchronizeOnlineCharacterToken($token,$owner),$identity,false,false,true);
            onlineDeviceReadChanges($state,$owner,$records,$pending);
            return $cast;
        },
        'roll'=>static function(array &$state,?array $owner,array $token,string $statId,int $penalty,string $label)use($db,&$records,&$pending,$identity):array {
            if(($identity['mechanicsAutomatic']??false)&&!empty($owner['ownerPlayerId']))$identity=['id'=>$owner['ownerPlayerId'],'display_name'=>$owner['name'],'effective_mode'=>'player','permanent_role'=>'player'];
            onlineDeviceFlush($state,$records,$pending);$source=$owner&&($owner['unitKind']??'')!=='token'?synchronizeOnlineCharacterToken($token,$owner):$token;
            $stat=applicationAbilityCastingStat(onlineEnhancedStatRows($db,$records,$pending,$source,(string)($state['activeSceneId']??''),statId:$statId),$statId);
            $threshold=$statId==='luck'?onlineUnitLuckThreshold($db,$records,$pending,$source):($stat['value']??null);
            if($statId!=='luck'&&$threshold===null)dsError('La caractéristique de ce test est absente.');
            $rolled=onlineRollFormulaWithMode('1d100','normal',$threshold===null?null:(int)$threshold,$penalty,true);
            $outcome=classifyOnlineD100Outcome($rolled['rawD100']??null,$threshold===null?null:(int)$threshold,$penalty,0,true,$statId!=='luck',applicationRollCriticalFailureProtected($source,$state,(string)($state['activeSceneId']??'')));applyOnlineD100ResultToRoll($rolled,$outcome);
            $roll=onlineRollEntry($identity,$rolled,$label,$owner['name']??$token['name'],$outcome);
            onlineAwardNaturalJoker($db,$records,$pending,$source,$roll,$outcome,(string)$state['activeSceneId']);
            onlineDeviceReadJokerStock($state,$pending);
            $roll['sourceTokenId']=$token['id'];$roll['sourceSceneId']=$state['activeSceneId'];
            if(onlineIdentityIsGm($identity)||!$owner){$roll['visibility']='gm';$roll['revealed']=false;}
            $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');$activity['rolls']=array_slice([$roll,...($activity['rolls']??[])],0,100);queueOnlineDomainUpsert($pending,$records,'activity',$activity);
            onlineRecordCharacterLuckD100($db,$records,$pending,$identity,$owner['id']??'',$rolled);$state['rolls']=$activity['rolls'];
            $state['luckStatistics']=($pending['luck']['payload']??applicationDomainPayload($records,'luck'))['characters']??[];
            return ['success'=>($outcome['success']??false)===true,'outcome'=>$outcome,'roll'=>$roll,'pendingGmApproval'=>($outcome['requiresGmValidation']??false)===true];
        }];
}
function onlineLauncherAbility(array $device,int $mana,string $statId,array $source=[],array $state=[]): array {
    return ['id'=>$device['id'],'name'=>$device['name'],'effect'=>'damage','formula'=>$device['definition']['damageFormula'],'damageType'=>$device['definition']['damageType'],
        'damageComponents'=>applicationInfusedDamageComponents([], $device['definition']['damageFormula'], $device['definition']['damageType'], (int)($mana*applicationPassiveInfusion($device['definition']['infusion'],$source,$state)['ratio']), applicationDamageElement($device['definition']['damageElement']??null)),
        'castingStatId'=>$statId,'manaCost'=>0,'hpCost'=>0,'fatigueCost'=>0,'cooldownRounds'=>0,'restRecharge'=>'none','projectile'=>$device['definition']['projectile']];
}

function onlineDeviceSelectScene(array $state,string $sceneId,?string $layerId=null):array {
    if($layerId!==null&&!in_array($layerId,['basement','ground','upper'],true))dsError('Ce niveau n’existe plus.',400);
    if($sceneId!==$state['activeSceneId']){
        $scene=null;foreach($state['scenes']??[] as $entry)if(($entry['id']??'')===$sceneId){$scene=$entry;break;}
        if(!isset($scene['combat']['map']))dsError('Cette scène n’existe plus.',404);
        $state['activeSceneId']=$sceneId;$state['map']=$scene['combat']['map'];$state['initiative']=$scene['combat']['initiative'];
    }
    if($layerId!==null)$state['map']['activeLayerId']=$layerId;
    return $state;
}

function onlineDeviceCommands(PDO $db,array &$records,array &$pending,array $identity,array $arguments): array {
    $state=onlineDeviceState($db,$records,$pending);$actor=['id'=>$identity['id'],'role'=>onlineIdentityIsGm($identity)?'gm':'player'];
    if($actor['role']==='gm')$state=onlineDeviceSelectScene($state,(string)($arguments['arguments']['sceneId']??$state['activeSceneId']),$arguments['arguments']['layerId']??null);
    $context=onlineDeviceContext($db,$records,$pending,[...$identity,'mechanicsAutomatic'=>($arguments['command']??'')==='scene.advance']);
    if($actor['role']!=='gm'&&in_array($arguments['command']??'',['device.deploy','device.pack','device.place','dome.mode','battery.charge','launcher.fire','varska.drow-coat'],true)) {
        $map=publicPlayerState($state,$identity,[])['map'];
        $context['visible']=static fn(array $point):bool=>!applicationFogCoversPoint($map['fog']??null,$point['x'],$point['y'])&&!applicationVisionCoversPoint($map['visionMask']??null,$point['x'],$point['y']);
    }
    $applied=applicationApplyDeviceCommand($state,$actor,(string)($arguments['command']??''),$arguments['arguments']??[],$context);
    $manual = ($arguments['command'] ?? '') === 'scene.advance' && empty($applied['result']['deduplicated']);
    $irradiation = [];
    if ($manual) {
        $clock = $applied['state']['initiative'];
        $turn = (int) $applied['state']['devices']['manualTurns'][$state['activeSceneId']];
        applicationAdvanceMixtureIrradiation($applied['state'], $clock, $clock, ['manual'=>true,'manualTurn'=>$turn], $irradiation);
    }
    onlineDeviceFlush($applied['state'],$records,$pending);
    if (isset($applied['result']['launcherHandling']) && empty($applied['result']['deduplicated']))
        onlineLogStationaryLauncherHandling($db,$records,$pending,$identity,$state['activeSceneId'],$applied['result']['launcherHandling']);
    if ($manual) {
        if ($irradiation !== []) onlineDeviceEffects($db, $records, $pending, $identity, $irradiation);
        applyApplicationDamageOverTimeOnTurn($db, $records, $pending, $identity, ['sceneId'=>$state['activeSceneId'],'turn'=>$turn]);
    }
    return $applied;
}
function onlineDeviceRememberResult(array &$records,array &$pending,string $requestId,array $result): void {
    $store=$pending['devices']['payload']??applicationDomainPayload($records,'devices',dsEmpty());
    foreach($store['receipts'] as &$receipt)if($receipt['requestId']===$requestId){$receipt['result']=$result;break;}unset($receipt);
    queueOnlineDomainUpsert($pending,$records,'devices',$store);
}
function onlineRecordTimedDeviceEffect(PDO $db,array &$records,array &$pending,array $identity,array $before,array $attacks,array $device,string $requestId):void {
    $parents=array_values(array_filter($attacks,static fn($attack)=>($attack['areaGate']['kind']??'')==='device-damage'));if($parents===[])return;
    if(applicationAttackReceiptByRequest($db,$before['activity']??[],$parents[0]['requestId'],applicationResourceReceiptClock())!==null)return;
    onlineAppendPlayerAction($db,$records,$pending,$identity,$device['sceneId'],['kind'=>'attack','attackId'=>$parents[0]['id'],'characterName'=>$device['name'],'summary'=>$device['name'].' · Déclenchement','detail'=>'Défenses du dispositif à confirmer par le MJ']);
    $after=onlineContactZoneDomains($records,$pending);
    if(combatUndoRecord($before,$after,'mechanics.command',['sceneId'=>$device['sceneId'],'sourceTokenId'=>$device['id'],'requestId'=>$requestId],['attack'=>$parents[0],'attacks'=>$attacks])!==null)queueOnlineDomainUpsert($pending,$records,'activity',$after['activity']);
}
function onlineAdvanceIrradiationOnChanges(PDO $db, array &$records, array &$pending, array $identity): bool
{
    $changes = array_filter($pending, static fn(array $change): bool =>
        str_starts_with($change['key'], 'initiative:') && ($change['operation'] ?? 'upsert') !== 'delete');
    if ($changes === []) return false;
    if (!isset($records['activity']) && !isset($pending['activity'])) {
        $records = array_replace(applicationDomainRecords($db, ['activity']), $records);
    }
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $scenes = [];
    foreach ($activity['attackEnhancements'] ?? [] as $effect) {
        if (($effect['mode'] ?? '') === 'mixture-irradiation' && ($effect['remainingTurns'] ?? 0) > 0) $scenes[$effect['sceneId']] = true;
    }
    $emitted = false;
    foreach ($changes as $change) {
        $sceneId = substr($change['key'], 11);
        if (!isset($scenes[$sceneId])) continue;
        $previous = $change['current']['payload'] ?? applicationDomainPayload($records, $change['key']);
        $current = $change['payload'];
        $state = onlineDeviceSelectScene(onlineDeviceState($db, $records, $pending), $sceneId);
        [$from,$to] = applicationInitiativeEffectClocks($previous, $current);
        $events = [];
        $before = $state['attackEnhancements'] ?? [];
        applicationAdvanceMixtureIrradiation($state, $from, $to, [], $events);
        if (($state['attackEnhancements'] ?? []) !== $before) {
            $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
            $activity['attackEnhancements'] = $state['attackEnhancements'];
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        }
        if ($events !== []) {
            onlineDeviceEffects($db, $records, $pending, $identity, $events);
            $emitted = $emitted || array_filter($events, static fn(array $event): bool => $event['targetTokenIds'] !== []) !== [];
        }
    }
    return $emitted;
}

function onlineLogStationaryLauncherHandling(PDO $db,array &$records,array &$pending,array $identity,string $sceneId,array $handling):void
{
    onlineAppendPlayerAction($db,$records,$pending,$identity,$sceneId,[
        'kind'=>'ability','characterName'=>$handling['unitName'],
        'summary'=>$handling['placed']?'Pose le Lanceur stationnaire · +5 fatigue':'Ramasse le Lanceur stationnaire',
    ]);
}

function onlineAdvanceDevicesOnChanges(PDO $db,array $records,array $changes,array $identity): array {
    $clockChanges = array_filter($changes, static fn($change)=>str_starts_with($change['key'],'initiative:')&&($change['operation']??'upsert')!=='delete');
    if ($clockChanges === []) return $changes;
    $pending=[];foreach($changes as $change)$pending[$change['key']]=$change;
    $records=array_replace(applicationDomainRecords($db),$records);
    // A legacy activity import can precede a clock change. Free historical
    // slots before any new automatic attack, inside the clock transaction.
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    if (count($activity['attackReceipts'] ?? []) >= XAR_ATTACK_RECEIPT_MAXIMUM - XAR_PENDING_ATTACK_MAXIMUM) {
        $compacted = applicationArchiveClosedAttackGroups($db, $activity, applicationResourceReceiptClock());
        if ($compacted !== $activity) queueOnlineDomainUpsert($pending, $records, 'activity', $compacted);
    }
    foreach($clockChanges as $change){
        $sceneId=substr($change['key'],11);$previous=applicationDomainPayload($records,$change['key']);
        $state=onlineDeviceSelectScene(domainsToApplicationState(onlineDeviceOverlayRecords($records,$pending),0),$sceneId);
        $advanced=applicationAdvanceDevices($state,$previous,onlineDeviceContext($db,$records,$pending,[...$identity,'mechanicsAutomatic'=>true]));onlineDeviceFlush($advanced['state'],$records,$pending);
        for($effectIndex=0;$effectIndex<count($advanced['effects']);$effectIndex++){
            $effect=$advanced['effects'][$effectIndex];if(!in_array($effect['type'],['beam','explosion'],true)){onlineDeviceEffects($db,$records,$pending,$identity,[$effect]);continue;}
            $device=$effect['device'];$group=[$effect];$next=$advanced['effects'][$effectIndex+1]??null;if($effect['type']==='beam'&&($next['type']??'')==='beam.finish'&&($next['deviceId']??'')===$device['id']){$group[]=$next;$effectIndex++;}
            // The clock and every other device have already advanced. Only the
            // firing device and its physical item get their pre-trigger baseline.
            $before=onlineContactZoneDomains($records,$pending);foreach($state['devices']['devices']as$old)if($old['id']===$device['id'])foreach($before['devices']['devices']as$i=>$entry)if($entry['id']===$device['id'])$before['devices']['devices'][$i]=$old;
            foreach($state['items']['instances']??[]as$old)if($old['id']===($device['itemId']??''))foreach($before['items']['instances']??[]as$i=>$entry)if($entry['id']===$old['id'])$before['items']['instances'][$i]=$old;
            $requestId='device-clock-'.hash('sha256',json_encode([$sceneId,$change['payload']['combatId']??'',$change['payload']['turnSerial']??0,$device['id'],$effect['type']],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
            $attacks=onlineDeviceEffects($db,$records,$pending,$identity,$group,$requestId);onlineRecordTimedDeviceEffect($db,$records,$pending,$identity,$before,$attacks,$device,$requestId);
        }
        [$from,$to]=applicationInitiativeEffectClocks($previous,$change['payload']);
        onlineAdvanceContactZoneClock($db,$records,$pending,$identity,$sceneId,$from,$to);
    }
    return array_values($pending);
}
function onlineDeviceTargets(array $device,array $map,bool $beam): array {
    $targets=[];$definition=$beam?applicationEffectiveBeamDefinition($device):$device['definition'];$grid=(float)($map['gridSize']??0);if($grid<=0)return [];
    $level=$map['layers'][$device['layerId']]??$map;$sx=($level['naturalWidth']??$map['naturalWidth'])/(100*$grid);$sy=($level['naturalHeight']??$map['naturalHeight'])/(100*$grid);
    $dx=$beam?($device['mark']['x']-$device['x'])*$sx:0;$dy=$beam?($device['mark']['y']-$device['y'])*$sy:0;$length=hypot($dx,$dy);
    foreach($map['tokens'] as $token) {
        if((!empty($token['hidden'])&&(!($definition['affectUnseen']??false)||!$beam))||($token['layerId']??'ground')!==$device['layerId'])continue;
        if(!$beam){if(dsDistance(['x'=>$device['x'],'y'=>$device['y'],'layerId'=>$device['layerId']],$token,$map,false,true)<=$definition['radiusCells'])$targets[]=['tokenId'=>$token['id'],'damagePercent'=>100];continue;}
        if($length<=0||($token['maxHp']??0)<=0)continue;
        $x=($token['x']-$device['x'])*$sx;$y=($token['y']-$device['y'])*$sy;$forward=($x*$dx+$y*$dy)/$length;$lateral=abs($x*$dy-$y*$dx)/$length;
        if($forward>0&&(($definition['unlimitedRange']??false)||$forward<=$definition['lengthCells'])&&$lateral<=$definition['widthCells']/2)$targets[]=['tokenId'=>$token['id'],'forward'=>$forward];
    }
    if($beam){usort($targets,static fn($a,$b)=>($a['forward']<=>$b['forward'])?:strcmp($a['tokenId'],$b['tokenId']));foreach($targets as $i=>&$entry){unset($entry['forward']);$entry['damagePercent']=max(0,100-$i*$definition['falloffPercent']);}unset($entry);}
    return $targets;
}
function onlineDeviceAutomaticAttack(PDO $db,array &$records,array &$pending,array $identity,array $device,string $targetId,int $damage,bool $opposed=false,?string $requestId=null,array $damagePresentation=[]): array {
    $sceneId=$device['sceneId'];$key=onlineTokenDomainKey($sceneId,$targetId);$target=$pending[$key]['payload']??applicationDomainPayload($records,$key);
    if(($target['maxHp']??0)<=0||onlineTokenIsDead($target,true))return [];
    $visibilityRecords=onlineDeviceOverlayRecords($records,$pending);$visibilityTable=applicationDomainPayload($visibilityRecords,'table');$publicTarget=onlineGmTokenVisibleToPlayers($db,$visibilityRecords,$visibilityTable,$target,$sceneId);
    $attack=['id'=>'attack-'.randomToken(16),'requestId'=>$requestId??'device-damage-'.randomToken(16),'sceneId'=>$sceneId,'layerId'=>$device['layerId'],
        'sourceTokenId'=>$device['id'],'deviceOrigin'=>$device['id'],'sourceName'=>$device['name'],'targetTokenId'=>$targetId,'targetName'=>$target['name'],
        'accountId'=>$identity['id'],'attackerRole'=>'gm','playerName'=>$device['name'],'visibility'=>$publicTarget?'public':'gm','attackName'=>$device['name'],'attackKind'=>'ability','attackId'=>$device['abilityId'],
        'areaRadiusCells'=>$device['definition']['radiusCells']??1,'opposed'=>$opposed&&(float)($target['hp']??0)>0,'defenderAccountId'=>onlineTokenControllerIdFromRecords($db,$records,$target),
        'damageFormula'=>(string)$damage,'damageType'=>$device['definition']['damageType'],...applicationOptionalDamageElement($device['definition']),'damagePercent'=>100,'damageRollMode'=>'normal','onHitConditions'=>[],
        'hit'=>['raw'=>null,'total'=>null,'formula'=>'','statId'=>'','statLabel'=>'Sans jet','breakdown'=>'Lancement sans jet','outcome'=>['automatic'=>true,'success'=>true,'code'=>'success','label'=>'SANS JET']],
        ...($damagePresentation!==[]?['deviceDamagePresentation'=>$damagePresentation]:[]),
        'createdAt'=>(int)floor(microtime(true)*1000)];
    if($attack['opposed']){$attack['damage']=[];$attack['finalDamage']=0;$attack['status']='awaiting-opposition';}
    else {
    $rolled=onlineRollAttackDamage($attack,$target,null,onlineAttackEnhancementState($db,$records,$pending,$sceneId));$attack['damage']=$rolled['damage'];$attack['finalDamage']=$rolled['damage']['finalDamage'];
    $initiative=$pending['initiative:'.$sceneId]['payload']??applicationDomainPayload($records,'initiative:'.$sceneId);
    if($attack['finalDamage']<=0)$attack['status']='blocked';
    elseif($initiative['active']??false){$health=applyOnlineAttackDamage($db,$records,$pending,$key,$target,$attack['finalDamage'],true,[...$attack['damage'],'damageType'=>$attack['damageType']]);$attack=onlineRecordAttackGuard($attack,$health);$attack['status']='applied';}
    else $attack['status']='pending';
    if ($damagePresentation !== []) {
        $attack['damageRoll'] = onlineRollEntry(['display_name'=>$device['name']],$rolled['rolled'],$device['name'].' · Explosion',$device['name']);
        $attack = onlineFinalizeAttackDamageRoll($attack);
    }
    }
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    if (isset($attack['damageRoll'])) $activity = onlineMergeAttackActivityRolls($activity,$attack);
    $activity['attackReceipts']=onlineRetainedAttackReceipts($activity,$attack['createdAt']);
    if(count($activity['attackReceipts']??[])>=XAR_ATTACK_RECEIPT_MAXIMUM)dsError('Le journal de sécurité des attaques est plein.',429);
    if(in_array($attack['status'],['pending','awaiting-opposition'],true)){if(count($activity['pendingAttacks']??[])>=100)dsError('La file des attaques en attente est pleine.',429);$activity['pendingAttacks'][]=$attack;}
    $activity['attackReceipts'][]=['requestId'=>$attack['requestId'],'accountId'=>$identity['id'],'requestSignature'=>'device-damage','expiresAt'=>$attack['createdAt']+XAR_ATTACK_RECEIPT_TTL_MILLISECONDS,'attack'=>$attack];
    queueOnlineDomainUpsert($pending,$records,'activity',$activity);return $attack;
}
function onlineDeviceEffects(PDO $db,array &$records,array &$pending,array $identity,array $effects,?string $requestId=null): array {
    $attacks=[];
    $mixtureResistanceStates = [];
    $mixtureVisibility = [];
    $mixtureVisibilityRecords = null;
    $mixtureOutcomes = null;
    foreach($effects as $effect) {
        if ($effect['type'] === 'mixture-irradiation.damage') {
            $sceneId = $effect['sceneId'];
            $mixtureOutcomes ??= applicationExperimentalMixtureOutcomes();
            $outcome = $mixtureOutcomes['mixture-irradiation'];
            $sourceId = $effect['sourceTokenId'];
            $layer = $effect['layerId'];
            $source = $effect['source'];
            $sourceKey = onlineTokenDomainKey($sceneId, $sourceId);
            $caster = $pending[$sourceKey]['payload'] ?? applicationDomainPayload($records, $sourceKey);
            $table = $pending['table']['payload'] ?? applicationDomainPayload($records, 'table');
            $mixtureVisibilityRecords ??= onlineDeviceOverlayRecords($records, $pending);
            $visible = $mixtureVisibility[$sceneId] ??= onlineGmTokenVisibility($db, $mixtureVisibilityRecords, $table, $sceneId);
            $casterFootprint = [...$caster,...$source,'layerId'=>$layer];
            $public = $caster !== [] && $visible($casterFootprint);
            if ($caster !== [] && $effect['targetTokenIds'] !== []) {
                $targets = [];
                foreach ($effect['targetTokenIds'] as $id) {
                    $key = onlineTokenDomainKey($sceneId, $id);
                    $target = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
                    if ($target !== []) $targets[] = $target;
                }
                $state = $mixtureResistanceStates[$sceneId] ??= onlineAttackEnhancementState($db, $records, $pending, $sceneId);
                $pulse = [...$outcome,'formula'=>$outcome['pulseFormula'],'exposureMinimumPercent'=>0];
                onlineExperimentalMixtureDamage($db, $records, $pending, $table, $identity, $casterFootprint, $targets, $pulse,
                    $sceneId, true, $state, $visible);
            }
            $cue = normalizeApplicationAbilityCompletionCue(['spell'=>[
                'version'=>1,'presetId'=>'mania-irradiation-pulse','placement'=>'area','sceneId'=>$sceneId,'layerId'=>$layer,
                'source'=>$source,'targetPoint'=>['x'=>$source['x'],'y'=>$source['y']],'radiusCells'=>$outcome['radius'],
            ]]);
            $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
            if (appendApplicationAbilityCueEvent($activity, $cue, $sceneId, $layer, $sourceId, $public ? 'public' : 'gm', $effect['eventId']) !== '') {
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            }
        } elseif (in_array($effect['type'], ['restoration.heal','alchemical-fire.damage'], true)) {
            $sceneId = $effect['sceneId'];
            $key = onlineTokenDomainKey($sceneId, $effect['targetTokenId']);
            $target = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
            if ($target !== []) {
                $mixtureOutcomes ??= applicationExperimentalMixtureOutcomes();
                if ($effect['type'] === 'restoration.heal') {
                    onlineExperimentalMixtureHeal($db, $records, $pending, $sceneId, $target, $identity,
                        onlineRollFormulaWithMode('1d20', 'normal'), $mixtureOutcomes['restoration-field']['label']);
                } else {
                    $table = $pending['table']['payload'] ?? applicationDomainPayload($records, 'table');
                    $mixtureVisibilityRecords ??= onlineDeviceOverlayRecords($records, $pending);
                    $visible = $mixtureVisibility[$sceneId] ??= onlineGmTokenVisibility($db, $mixtureVisibilityRecords, $table, $sceneId);
                    $state = $mixtureResistanceStates[$sceneId] ??= onlineAttackEnhancementState($db, $records, $pending, $sceneId);
                    onlineExperimentalMixtureDamage($db, $records, $pending, $table, $identity, null, [$target],
                        $mixtureOutcomes['alchemical-blast'], $sceneId, true, $state, $visible);
                }
            }
        } elseif($effect['type']==='consumable.crafted'){
            $sceneId=$effect['sceneId'];$state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),$sceneId);
            $spell=applicationTrustedCraftSpellVisual($effect,['sceneId'=>$sceneId,'map'=>$state['map']]);
            if($spell!==null){
                $source=null;foreach($state['map']['tokens']??[]as$token)if($token['id']===$effect['sourceTokenId'])$source=$token;
                $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
                appendApplicationAbilityCueEvent($activity,normalizeApplicationAbilityCompletionCue(['spell'=>$spell]),$sceneId,$spell['layerId'],$source['id'],!empty($source['hidden'])||($effect['visibility']??'')==='gm'?'gm':'public','craft-visual-'.$effect['craftRequestId']);
                queueOnlineDomainUpsert($pending,$records,'activity',$activity);
            }
        } elseif ($effect['type'] === 'metamorphosis.return') {
            $character = $pending['character:' . $effect['characterId']]['payload'] ?? applicationDomainPayload($records, 'character:' . $effect['characterId']);
            foreach (onlineDeviceOverlayRecords($records, $pending) as $key => $record) if (str_starts_with($key, 'token:')) {
                $token = $record['payload'] ?? [];
                if (($token['characterId'] ?? '') === $effect['characterId'] && applicationMorphLinked($token)) queueOnlineDomainUpsert($pending, $records, $key, synchronizeOnlineCharacterToken($token, $character));
            }
        } elseif($effect['type']==='structure.created'){
            $state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),$effect['sceneId'],$effect['layerId']??null);$i=dsIndex($state['map']['tokens'],$effect['tokenId']);if($i<0)continue;$web=$state['map']['tokens'][$i];$d=$web['fixedStructure']['definition'];
            foreach($state['map']['tokens'] as $target)if(!applicationIsNonCombatant($target)&&($target['hp']??0)>0&&($target['layerId']??'ground')===($web['layerId']??'ground')&&(($d['affectCreator']??false)||$target['id']!==$web['fixedStructure']['creatorTokenId'])&&dsDistance($web,$target,$state['map'],false,true)<=$d['contactRadiusCells'])onlineStructureContactTarget($db,$records,$pending,$state,$web,$target);
            onlineDeviceFlush($state,$records,$pending);
        }elseif(in_array($effect['type'],['explosion','beam'],true)) {
            $device=$effect['device'];$state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),$device['sceneId'],$device['layerId']);$beam=$effect['type']==='beam';
            $deferred=onlineQueueDeviceDefenseGate($db,$records,$pending,$identity,$device,$effect['type'],$state['map'],onlineDeviceTargets($device,$state['map'],$beam),$requestId??'device-effect-'.($device['revision']??0));
            if($deferred!==null){if($deferred)$attacks[]=$deferred;elseif($beam)onlineTrassBeamPresentation($db,$records,$pending,$device,$requestId??'device-effect-'.($device['revision']??0));else onlineExplosionPresentation($db,$records,$pending,$device,$requestId??'device-effect-'.($device['revision']??0));continue;}
            $rolled=$beam?['total'=>$device['mana']]:onlineRollFormula($device['definition']['damageFormula']);
            $damagePresentation=[];
            if(!$beam){$damageRoll=onlineExplosionDamageRoll($device,$rolled);$damagePresentation=onlineExplosionDamagePresentation($damageRoll);onlineAppendAbilityEffectRoll($records,$pending,$damageRoll);}
            foreach(onlineDeviceTargets($device,$state['map'],$beam) as $target) if($target['damagePercent']>0)$attacks[]=onlineDeviceAutomaticAttack($db,$records,$pending,$identity,$device,$target['tokenId'],(int)round($rolled['total']*$target['damagePercent']/100),damagePresentation:$damagePresentation);
            if($beam)onlineTrassBeamPresentation($db,$records,$pending,$device,$requestId??'device-effect-'.($device['revision']??0));
            else onlineExplosionPresentation($db,$records,$pending,$device,$requestId??'device-effect-'.($device['revision']??0));
        } elseif($effect['type']==='beam.finish') {
            $state=onlineDeviceState($db,$records,$pending);$i=dsDevice($state['devices'],$effect['deviceId'],false);$device=$state['devices']['devices'][$i];$state=onlineDeviceSelectScene($state,$device['sceneId'],$device['layerId']);$creator=$device['creatorCharacterId'];$owner=unitById($state,$creator,false);
            $roller=['id'=>$owner['ownerPlayerId']??'mechanics-authority','display_name'=>$owner['name']??'Dispositif','effective_mode'=>!empty($owner['ownerPlayerId'])?'player':'gm','permanent_role'=>!empty($owner['ownerPlayerId'])?'player':'gm'];
            applicationFinishBeam($state,$effect['deviceId'],onlineDeviceContext($db,$records,$pending,$roller));onlineDeviceFlush($state,$records,$pending);
        } elseif($effect['type']==='condition') {
            $state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),$effect['sceneId']);onlineDeviceTimedCondition($state,$effect);onlineDeviceFlush($state,$records,$pending);
        } elseif($effect['type']==='condition.expire') {
            $condition=$effect['condition'];$state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),$condition['sceneId']);
            $other=null;foreach($state['devices']['timedConditions'] as $index=>$entry)if($entry['label']===$condition['label']&&($entry['targetTokenId']===$condition['targetTokenId']||!empty($condition['targetCharacterId'])&&($entry['targetCharacterId']??'')===$condition['targetCharacterId'])){$other=$index;break;}
            if($condition['introduced']??false){if($other!==null)$state['devices']['timedConditions'][$other]['introduced']=true;else onlineDeviceCondition($state,$condition['targetTokenId'],$condition['label'],false);}onlineDeviceFlush($state,$records,$pending);
        }
    }
    return $attacks;
}
function onlineStructureContactTarget(PDO $db,array &$records,array &$pending,array &$state,array $web,array $target):void {
    $definition=$web['fixedStructure']['definition']??null;$rider=$definition['conditionRider']??null;if(!$rider||applicationIsNonCombatant($target)||($target['hp']??0)<=0)return;
    $ci=dsIndex($state['characters'],applicationAbilityCastingOwner($target)['characterId']);$owner=$ci>=0?$state['characters'][$ci]:null;
    if (applicationElementalConditionSuppressed(applicationElementalResistanceTarget($target,$state,$state['activeSceneId'],$owner), $rider['label'])) return;
    if(in_array(normalizeOnlineCondition($rider['label']),normalizeOnlineConditions($owner['conditionImmunities']??$target['conditionImmunities']??[]),true))return;
    $effect=['sceneId'=>$state['activeSceneId'],'targetTokenId'=>$target['id'],'sourceTokenId'=>$web['id'],'rider'=>$rider];
    if (applicationElementalSavingConditionLabel($rider['label'])!==null) {
        onlineDeviceTimedCondition($state,[...$effect,'resisted'=>false]);
        return;
    }
    $identity=['id'=>($owner['ownerPlayerId']??'')?:'mechanics-authority','display_name'=>$target['name'],'effective_mode'=>!empty($owner['ownerPlayerId'])?'player':'gm','permanent_role'=>!empty($owner['ownerPlayerId'])?'player':'gm'];
    $context=onlineDeviceContext($db,$records,$pending,$identity);try{$cast=($context['roll'])($state,$owner,$target,$definition['resistanceStatId'],0,$web['name'].' · Éviter l’immobilisation');}catch(RuntimeException $e){if($e->getCode()!==409||$e->getMessage()!=='La caractéristique de ce test est absente.')throw $e;$cast=['manualResistance'=>true,'success'=>false,'pendingGmApproval'=>true,'outcome'=>['label'=>'Caractéristique absente · résistance à arbitrer par le MJ']];}
    if($cast['pendingGmApproval'])$state['devices']['pendingRolls'][]=['id'=>'validation-'.randomToken(16),'type'=>'condition','ownerId'=>$owner['id']??'','tokenId'=>$target['id'],'sceneId'=>$state['activeSceneId'],'cast'=>$cast,'effect'=>$effect];
    elseif(!$cast['success'])onlineDeviceTimedCondition($state,[...$effect,'resisted'=>false]);
}
function onlineStructureContact(PDO $db,array &$records,array &$pending,array $attack):array {
    if(!empty($attack['structureContactProcessed'])||!empty($attack['echoParentId'])||!in_array($attack['status']??'',['applied','blocked','missed','defended'],true)||empty($attack['echoAttackContext']['weaponBased'])||!empty($attack['echoAttackContext']['projectile'])||applicationWeaponReach($attack['echoAttackContext'])!=='melee')return $attack;
    $key=onlineTokenDomainKey($attack['sceneId'],$attack['targetTokenId']);
    if(!isset($records[$key])&&!isset($pending[$key]))$records=array_replace(applicationDomainRecords($db,[$key]),$records);
    $target=$pending[$key]['payload']??applicationDomainPayload($records,$key);
    if(empty($target['fixedStructure'])){$attack['structureContactProcessed']=true;return $attack;}
    $state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),$attack['sceneId']);$wi=dsIndex($state['map']['tokens'],$attack['targetTokenId']);$ti=dsIndex($state['map']['tokens'],$attack['sourceTokenId']);
    if($wi>=0&&$ti>=0&&!empty($state['map']['tokens'][$wi]['fixedStructure'])){onlineStructureContactTarget($db,$records,$pending,$state,$state['map']['tokens'][$wi],$state['map']['tokens'][$ti]);onlineDeviceFlush($state,$records,$pending);}
    $attack['structureContactProcessed']=true;return $attack;
}
function onlineDeviceCondition(array &$state,string $tokenId,string $label,bool $add): bool {
    $i=dsIndex($state['map']['tokens'],$tokenId);if($i<0)return false;$token=&$state['map']['tokens'][$i];$owner=applicationAbilityCastingOwner($token);$ci=dsIndex($state['characters'],$owner['characterId']);
    $value=$ci>=0?$state['characters'][$ci]:$token;$before=normalizeOnlineConditions($value['conditions']??[],$value['condition']??'');$exists=in_array($label,$before,true);
    $value['conditions']=normalizeOnlineConditions($add?[...$before,$label]:array_values(array_filter($before,static fn($entry)=>$entry!==$label)));
    if($ci>=0){$state['characters'][$ci]=$value;foreach($state['map']['tokens'] as &$related)if(($related['characterId']??'')===$value['id']&&unitUsesCharacterSheet($related))$related=synchronizeOnlineCharacterToken($related,$value);unset($related);}
    else{$token['conditions']=$value['conditions'];$token['condition']=implode(', ',$value['conditions']);}return !$exists;
}
function applicationProvocationSpiritThreshold(array $unit, array $token): ?int {
    $spirit = $unit !== $token ? applicationCharacterStats($unit['stats'] ?? [])['spirit']
        : (applicationResolveCharacterStat(applicationUnitStatRows($token['stats'] ?? []), 'character-stat-spirit')['value'] ?? null);
    return $spirit === null ? null : (normalizeOnlineD100Difficulty($spirit) ?? 30);
}
function onlineDeviceAgitationResisted(array &$activity, array $unit, array $token, string $sceneId, string $label, string $sourceTokenId, ?array &$saves): bool {
    $condition = applicationAgitationCondition($label);
    if ($condition === '' || $sourceTokenId === '' || $sourceTokenId === ($token['id'] ?? '')) return false;
    if ($condition === 'provocation') {
        $spirit = applicationProvocationSpiritThreshold($unit, $token);
        if ($spirit !== null) {
            if (!isset($saves['spirit'])) {
                $saves['spirit'] = applicationAgitationSave($spirit, alwaysRoll: true);
                applicationRecordElementalConditionSave($activity, $unit, $sceneId, 'Esprit · '.$label, $saves['spirit'], $token);
            }
            if ($saves['spirit']['success']) return true;
        }
    }
    $threshold = applicationPassiveAgitationResistance($unit, $label);
    if ($threshold <= 0) return false;
    if (!isset($saves['calm'])) {
        $saves['calm'] = applicationAgitationSave($threshold);
        applicationRecordElementalConditionSave($activity, $unit, $sceneId, 'Calme imperturbable · '.$label, $saves['calm'], $token);
    }
    return $saves['calm']['success'];
}
function onlineDeviceTimedCondition(array &$state,array $effect,?array &$agitationSave=null): void {
    $rider=$effect['rider'];$resisted=$effect['resisted'];
    if(!empty($effect['fieldId'])&&!applicationSpellFieldActive($state['devices'],$effect['fieldId']))return;$label=normalizeOnlineCondition($resisted?$rider['fallbackLabel']:$rider['label']);if($label==='')return;
    $target=$state['map']['tokens'][dsIndex($state['map']['tokens'],$effect['targetTokenId'])]??[];
    if ($target === []) return;
    $resistanceTarget=applicationElementalResistanceTarget($target,$state,$effect['sceneId']);
    $poisonMeta=[];
    if (applicationEffectFamily($label)==='poison') {
        $poisonMeta=['family'=>'poison',...(!empty($effect['sourceAbilityId'])?['sourceAbilityId'=>$effect['sourceAbilityId']]:[]),
            ...(!empty($effect['sourceItemTemplateId'])?['sourceItemTemplateId'=>$effect['sourceItemTemplateId']]:[])];
    }
    if (applicationElementalConditionSuppressed($resistanceTarget, $label)) return;
    if(applicationEffectFamily($label)==='poison'&&applicationHasEffectImmunity($target,$state,$effect['sceneId'],'poison'))return;
    $remainingTurns=applicationPassiveEffectTurns($target,$resisted?$rider['fallbackTurns']:$rider['turns'],['family'=>applicationEffectFamily($label),'sourceItemKind'=>$effect['sourceItemKind']??'','harmful'=>true],$state);if($remainingTurns<=0)return;
    if ($poisonMeta!==[] && applicationElementalSavingConditionLabel($label)===null
        && !applicationPoisonMayLand($state,$target,$effect['sceneId'],['kind'=>'condition','label'=>$label,...$poisonMeta])) return;
    if (empty($effect['sourceItemKind']) && applicationAgitationCondition($label) !== '') {
        $unit = applicationPassiveSource($target, $state);
        if (onlineDeviceAgitationResisted($state, $unit, $target, $effect['sceneId'], $label, (string) ($effect['sourceTokenId'] ?? ''), $agitationSave)) {
            if (!$resisted && !empty($rider['fallbackLabel'])) onlineDeviceTimedCondition($state, [...$effect, 'resisted'=>true], $agitationSave);
            return;
        }
    }
    if (empty($state['initiative']['active']) && ($save=applicationElementalConditionSave($resistanceTarget,$label))!==null) {
        $ci=dsIndex($state['characters'],applicationAbilityCastingOwner($target)['characterId']);
        applicationRecordElementalConditionSave($state,$state['characters'][$ci]??$target,$effect['sceneId'],$label,$save,$target);
        if ($save['success']) return;
    }
    $introduced=onlineDeviceCondition($state,$effect['targetTokenId'],$label,true);
    if(count($state['devices']['timedConditions'])>=1000)dsError('Trop d’états temporisés actifs.',429);
    $prefix = match ($effect['sourceAbilityId'] ?? '') {
        'ability-mania-experimental-mixture-petrification' => 'mixture-petrification-',
        'ability-mania-experimental-mixture-lightning' => 'mixture-blindness-',
        default => 'condition-',
    };
    if ($prefix !== 'condition-') $poisonMeta['sourceAbilityId'] = $effect['sourceAbilityId'];
    $state['devices']['timedConditions'][]=['id'=>$prefix.randomToken(16),'sceneId'=>$effect['sceneId'],'targetTokenId'=>$effect['targetTokenId'],'label'=>$label,...$poisonMeta,...(!$resisted&&!empty($rider['blocksMovement'])?applicationSilkWebConditionVisual($state['map'],$effect['sourceTokenId']??''):[]),...(!empty($effect['fieldId'])?['fieldId'=>$effect['fieldId']]:[]),
        'targetCharacterId'=>applicationAbilityCastingOwner($state['map']['tokens'][dsIndex($state['map']['tokens'],$effect['targetTokenId'])])['characterId'],
        ...(($resisted?($rider['fallbackExpiry']??''):($rider['expiry']??''))==='end-next-turn'?[
            'expiry'=>'end-next-turn','createdTurnSerial'=>(int)($state['initiative']['turnSerial']??0),
            'createdTargetRound'=>applicationDotPlacementRound($state['initiative']??[], $target['id'])['lastTargetRound']??0,
            'hasStarted'=>false,'escapeWindowClosed'=>false]:[]),
        'remainingTurns'=>$remainingTurns,...(!$resisted&&!empty($rider['attackPenalty'])?['attackPenalty'=>$rider['attackPenalty'],'sourceTokenId'=>$effect['sourceTokenId']??'']:[]),...(!empty($rider['escape'])&&!$resisted?['escape'=>$rider['escape'],'initialTurns'=>$rider['turns']]:[]),'blocksMovement'=>$resisted?$rider['fallbackBlocksMovement']:$rider['blocksMovement'],'blocksActions'=>$resisted?($rider['fallbackBlocksActions']??false):($rider['blocksActions']??false),'clockCombatId'=>$state['initiative']['combatId']??'','lastTurnSerial'=>(int)($state['initiative']['turnSerial']??0),'introduced'=>$introduced];
}
function onlineDeviceInfusion(PDO $db,array &$records,array &$pending,array $identity,array $definition,array $args,array $source,?array $castingPlan): ?array {
    $base = dsInfusion($definition['infusion']??null);
    if (($args['infusionMana'] ?? 0) === 0 && ($base['minimumMana'] ?? 0) === 0) return null;
    $state = onlineDeviceState($db, $records, $pending);
    $infusionSource = applicationPassiveSource($source, $state);
    $infusion = applicationCombatInfusion($base, $infusionSource);
    $value = applicationInfusionAmount($infusion, $args['infusionMana'] ?? 0, $infusionSource['resources']['maxMana'] ?? $infusionSource['maxMana'] ?? 0);
    if ($value === 0) return null;
    $state=onlineDeviceSelectScene($state,$args['sceneId']??$state['activeSceneId'],$source['layerId']??'ground');$actor=['id'=>$identity['id'],'role'=>onlineIdentityIsGm($identity)?'gm':'player'];
    $ownerId=applicationAbilityCastingOwner($source)['characterId'];
    $oi=$ownerId!==''?dsOwner($state,$actor,$ownerId):dsIndex($state['map']['tokens'],$source['id']);if($oi<0)dsError('Le porteur de cette réserve de mana n’existe plus.');
    if($ownerId!=='')$owner=&$state['characters'][$oi];else $owner=&$state['map']['tokens'][$oi];
    $fixedPersonalCost=empty($castingPlan['manaProviderDeviceId'])?($castingPlan['manaCost']??0):0;
    $resources=$owner['resources']??$owner;
    if(min($resources['mana']??0,$resources['maxMana']??0)<$value+$fixedPersonalCost)dsError('Mana insuffisant pour cette action.');
    $payment=dsPayPersonalMana($state,$owner,$value);
    onlineDeviceFlush($state,$records,$pending);return [...$infusion,'mana'=>$value,'damage'=>$value*$infusion['ratio'],'payment'=>$payment];
}
function onlineDeviceRefund(PDO $db,array &$records,array &$pending,array $payment): void {
    $state=onlineDeviceState($db,$records,$pending);
    if($payment['kind']==='battery'){$index=dsDevice($state['devices'],$payment['deviceId'],false);$state['devices']['devices'][$index]['mana']+=$payment['value'];$state['devices']['devices'][$index]['revision']++;}
    elseif($payment['kind']==='token'){
        $state=onlineDeviceSelectScene($state,$payment['sceneId']??$state['activeSceneId']);
        $i=dsIndex($state['map']['tokens'],$payment['tokenId']);
        if($i<0||unitUsesCharacterSheet($state['map']['tokens'][$i]))dsError('Le porteur de cette réserve de mana n’existe plus.');
        $owner=&$state['map']['tokens'][$i];dsResource($state,$owner,'mana',$payment['value']);
    }
    else{$i=dsOwner($state,['role'=>'gm','id'=>'authority'],$payment['characterId']);$owner=&$state['characters'][$i];dsResource($state,$owner,'mana',$payment['value']);}
    onlineDeviceFlush($state,$records,$pending);
}
function onlineDeviceProjectile(PDO $db,array &$records,array &$pending,array $identity,array $source,array $target,bool $projectile,int $pendingFatigueCost=0,?string $sceneId=null): array {
    $checks=[];$percent=100;if(!$projectile)return ['percent'=>100,'checks'=>[],'pending'=>false];
    $state=onlineDeviceState($db,$records,$pending);$state=onlineDeviceSelectScene($state,$sceneId??$state['activeSceneId'],$source['layerId']??'ground');$map=$state['map'];$owner=unitById($state,unitIdForToken($source),false);
    if($owner&&$pendingFatigueCost>0)$owner['fatigue']=normalizeApplicationFatigue(['current'=>($owner['fatigue']['current']??0)+$pendingFatigueCost]);
    $context=onlineDeviceContext($db,$records,$pending,$identity);
    foreach($state['devices']['devices'] as $device) {
        if($device['status']!=='active'||$device['definition']['kind']!=='dome'||$device['sceneId']!==$state['activeSceneId']||dsDistance($source,$target,$map)<=$device['definition']['pointBlankCells'])continue;
        if(($device['mode']??'carried')==='placed')$center=$device;
        else{$center=dsDeviceSource($state,$device);if(!$center)continue;}
        $layer=$center['layerId']??'ground';
        if(($center['hidden']??false)||$layer!==($source['layerId']??'ground')||$layer!==($target['layerId']??'ground'))continue;
        if(dsDistance($source,$center,$map)<=$device['definition']['radiusCells']&&dsDistance($target,$center,$map)<=$device['definition']['radiusCells'])continue;
        $level=$map['layers'][$layer]??$map;$sx=($level['naturalWidth']??$map['naturalWidth'])/(100*$map['gridSize']);$sy=($level['naturalHeight']??$map['naturalHeight'])/(100*$map['gridSize']);$dx=($target['x']-$source['x'])*$sx;$dy=($target['y']-$source['y'])*$sy;
        $cx=($center['x']-$source['x'])*$sx;$cy=($center['y']-$source['y'])*$sy;$p=max(0,min(1,($cx*$dx+$cy*$dy)/($dx*$dx+$dy*$dy?:1)));
        if(hypot($p*$dx-$cx,$p*$dy-$cy)>$device['definition']['radiusCells'])continue;
        $cast=($context['roll'])($state,$owner,$source,$device['definition']['projectileStatId'],0,$device['name'].' · Passage du projectile');$checks[]=['deviceId'=>$device['id'],'cast'=>$cast];
        $percent=!$cast['success']?0:min($percent,$device['definition']['damagePercent']);
    }
    onlineDeviceFlush($state,$records,$pending);return ['percent'=>$percent,'checks'=>$checks,'pending'=>count(array_filter($checks,static fn($entry)=>$entry['cast']['pendingGmApproval']))>0];
}
function onlineDeviceRider(PDO $db,array &$records,array &$pending,array $attack,?array &$agitationSave=null): array {
    if(empty($attack['conditionRider'])||!empty($attack['areaAnchorOnly'])||($attack['riderApplied']??false)||!in_array($attack['status']??'', ($attack['conditionRider']['trigger']??'')==='attempt'?['applied','blocked','missed','defended']:['applied','blocked'],true))return $attack;
    $state=onlineDeviceSelectScene(onlineDeviceState($db,$records,$pending),(string)$attack['sceneId']);
    $i=dsIndex($state['map']['tokens'],$attack['targetTokenId']);if($i<0)return $attack;
    $target=$state['map']['tokens'][$i];$ownerId=applicationAbilityCastingOwner($target)['characterId'];$ci=dsIndex($state['characters'],$ownerId);$owner=$ci>=0?$state['characters'][$ci]:null;$rider=dsRider($attack['conditionRider']);
    if (applicationEffectFamily($rider)==='poison' && applicationHasEffectImmunity($target,$state,$attack['sceneId'],'poison'))
        return [...$attack,'riderApplied'=>true];
    $effect=['sceneId'=>$attack['sceneId'],'targetTokenId'=>$target['id'],'sourceTokenId'=>$attack['sourceTokenId']??'','fieldId'=>$attack['spellFieldId']??$attack['cast']['spellFieldId']??'','rider'=>$rider];$immune=in_array(normalizeOnlineCondition($rider['immunityLabel']?:$rider['label']),normalizeOnlineConditions($owner['conditionImmunities']??$target['conditionImmunities']??[]),true);
    $elementalImmune = applicationElementalConditionSuppressed(applicationElementalResistanceTarget($target,$state,$attack['sceneId'],$owner), $rider['label']);
    if ($elementalImmune) {
        // No resistance roll, fallback or derived effect for an immune condition.
    }
    elseif($immune)onlineDeviceTimedCondition($state,[...$effect,'resisted'=>true],$agitationSave);
    elseif (applicationElementalSavingConditionLabel($rider['label'])!==null || !empty($rider['escape']) || ($rider['resistance']??true)===false
        || ($effect['sourceTokenId'] !== '' && $effect['sourceTokenId'] !== $target['id'] && applicationAgitationCondition($rider['label']) === 'provocation'))
        onlineDeviceTimedCondition($state,[...$effect,'resisted'=>false],$agitationSave);
    else{
        $identity=['id'=>($owner['ownerPlayerId']??'')?:'mechanics-authority','display_name'=>$target['name'],'effective_mode'=>!empty($owner['ownerPlayerId'])?'player':'gm','permanent_role'=>!empty($owner['ownerPlayerId'])?'player':'gm'];
        $context=onlineDeviceContext($db,$records,$pending,$identity);$cast=($context['roll'])($state,$owner,$target,$rider['resistanceStatId'],0,$attack['attackName'].' · Résistance');
        if($cast['pendingGmApproval'])$state['devices']['pendingRolls'][]=['id'=>'validation-'.randomToken(16),'type'=>'condition','ownerId'=>$owner['id']??'','tokenId'=>$target['id'],'sceneId'=>$attack['sceneId'],'cast'=>$cast,'effect'=>$effect];
        else onlineDeviceTimedCondition($state,[...$effect,'resisted'=>$cast['success']],$agitationSave);
    }
    $criticalLabel=$rider['criticalLabel']??'';
    $criticalElemental=applicationElementalSavingConditionLabel($criticalLabel);
    if(!$immune&&!$elementalImmune&&$criticalLabel!==''&&($attack['hit']['outcome']['code']??'')==='critical-success'
        && ($criticalElemental===null||$criticalElemental!==applicationElementalSavingConditionLabel($rider['label'])))
        onlineDeviceTimedCondition($state,[...$effect,'resisted'=>false,'rider'=>[...$rider,'label'=>$criticalLabel,'attackPenalty'=>0]],$agitationSave);
    onlineDeviceFlush($state,$records,$pending);$attack['riderApplied']=true;return $attack;
}
function publicDeviceStore(array $store,?array $identity,array $characters,array $context,callable $visible): array {
    $own=[];foreach($characters as $character)if(($character['ownerPlayerId']??'')===($identity['id']??null))$own[$character['id']]=true;
    foreach($context['tokens']??[] as $token)if(!empty($identity['id'])&&(($token['controllerPlayerId']??'')===$identity['id']||($token['ownedByYou']??false)))$own[unitIdForToken($token)]=true;
    $items=[];$inventoryItems=[];foreach($context['items']['instances']??[] as $item)if($item['location']['kind']==='inventory'){$inventoryItems[$item['id']]=true;if(isset($own[$item['location']['characterId']]))$items[$item['id']]=true;}
    $devices=[];foreach($store['devices']??[] as $device) {
        if($device['definition']['kind']==='dome'&&($device['mode']??'carried')!=='placed'){$center=dsDeviceSource(['map'=>['tokens'=>$context['tokens']??[]]],$device);if(!$center||!in_array($center['id'],$context['visibleTokenIds']??[],true))continue;$device=array_replace($device,['x'=>$center['x'],'y'=>$center['y'],'layerId'=>$center['layerId']??'ground','sourceTokenId'=>$center['id']]);}
        if($device['status']==='broken'&&in_array($device['definition']['kind'],['battery','launcher','beam'],true)&&isset($inventoryItems[$device['itemId']??''])){if(empty($identity['id'])||!isset($items[$device['itemId']]))continue;}
        elseif(in_array($device['status'],['packed','detached'],true)){if(!isset($own[$device['creatorCharacterId']]))continue;}
        elseif(in_array($device['status'],['inventory','awaiting-launch'],true)){if(!isset($items[$device['itemId']]))continue;}
        elseif(($context['paused']??false)||$device['sceneId']!==$context['sceneId']||$device['layerId']!==$context['layerId']||!$visible($device))continue;
        $device['image']=dsImage(array_key_exists('image',$device)?$device['image']:($device['ability']['image']??''));
        unset($device['artworkPreset']);$preset=['launcher'=>'stationary-launcher','explosive'=>'timed-explosive','battery'=>'telluric-station'][$device['definition']['kind']]??'';
        if($preset!==''&&($device['image']===''||empty($device['imageCustomized'])&&$device['image']===dsImage($device['ability']['image']??'')))$device['artworkPreset']=$preset;
        unset($device['ability'],$device['controllerAccountId'],$device['cycleClock'],$device['packCycle']);
        if(isset($device['sourceTokenId'])&&!in_array($device['sourceTokenId'],$context['visibleTokenIds']??[],true))unset($device['sourceTokenId']);
        if(isset($device['participants'])){$device['participants']=array_map(static fn($entry)=>['characterId'=>$entry['characterId'],'status'=>$entry['status']],$device['participants']);if(!isset($own[$device['creatorCharacterId']]))unset($device['mana']);}
        $devices[]=$device;
    }
    if(!($context['paused']??false)&&!empty($identity['id']))foreach($store['devices']??[] as $device){
        if($device['definition']['kind']!=='beam'||$device['status']!=='active'||in_array($device['id'],array_column($devices,'id'),true))continue;
        $creator=isset($own[$device['creatorCharacterId']]);$participants=array_values(array_filter($device['participants']??[],static fn($entry)=>isset($own[$entry['characterId']])));
        if(!$creator&&!array_filter($participants,static fn($entry)=>$entry['status']==='pending'))continue;
        $safe=array_intersect_key($device,array_fill_keys(['id','name','revision','status','sceneId','creatorCharacterId','definition','waitingForConsent'],true));
        $safe['controlOnly']=true;$safe['elapsedTurns']=$device['elapsedTurns']??0;
        $safe['participants']=array_map(static fn($entry)=>['characterId'=>$entry['characterId'],'status'=>$entry['status']],$creator?($device['participants']??[]):$participants);
        if($creator)$safe['mana']=$device['mana'];$devices[]=$safe;
    }
    $requests=[];foreach($store['craftRequests']??[] as $request)if(isset($own[$request['characterId']])){$request['abilityName']=$request['ability']['name'];unset($request['ability'],$request['controllerAccountId']);$requests[]=$request;}
    $rolls=[];foreach($store['pendingRolls']??[] as $roll)if(isset($roll['ownerId'])&&isset($own[$roll['ownerId']])){unset($roll['ability'],$roll['args'],$roll['cast']['_devicePlan'],$roll['cast']['_deviceIdentity']);$rolls[]=$roll;}
    $statusTargets = array_column($context['telluricMap']['tokens'] ?? $context['tokens'] ?? [], null, 'id');
    $charactersById = array_column($characters, null, 'id');
    $resistanceTargetForToken = $context['resistanceTargetForToken'] ?? null;
    $conditions=($context['paused']??false)?[]:array_values(array_filter($store['timedConditions']??[],static fn($entry)=>$entry['sceneId']===$context['sceneId']&&in_array($entry['targetTokenId'],$context['visibleTokenIds']??[],true)
        && ($resistanceTargetForToken === null
            ? !applicationElementalConditionSuppressed($statusTargets[$entry['targetTokenId']] ?? [], $entry['label'] ?? null, $charactersById)
            : !applicationElementalConditionSuppressed($resistanceTargetForToken($statusTargets[$entry['targetTokenId']] ?? []), $entry['label'] ?? null))));
    foreach($conditions as &$condition)unset($condition['structureTokenId'],$condition['visualPreset'],$condition['visualCreatedAt']);unset($condition);
    $sceneId=$context['sceneId']??'';$manualTurn=$store['manualTurns'][$sceneId]??0;
    $coatings=array_values(array_filter($store['drowCoatings']??[],static fn($entry)=>isset($own[$entry['unitId']])));
    $silkWebVisuals=applicationSilkWebVisuals($store,$context['telluricMap']??$context['map']??[], $context);
    $telluricVisuals=applicationTelluricStationVisuals($store,$devices,$characters,$context,$visible);
    return ['version'=>1,'devices'=>$devices,...($coatings!==[]?['drowCoatings'=>$coatings]:[]),...($silkWebVisuals['webs']||$silkWebVisuals['bindings']?['silkWebVisuals'=>$silkWebVisuals]:[]),...($telluricVisuals?['telluricVisuals'=>$telluricVisuals]:[]),'opportunityAlerts'=>applicationPublicOpportunityAlerts($store,$identity,$characters,$context,$visible),'manualTurns'=>$sceneId!==''&&!($context['paused']??false)?[$sceneId=>is_int($manualTurn)&&$manualTurn>=0?$manualTurn:0]:(object)[],'craftRequests'=>$requests,'pendingRolls'=>$rolls,'timedConditions'=>$conditions,'receipts'=>[],...(array_key_exists('spellFields',$store)?['spellFields'=>applicationPublicSpellFields($store['spellFields'],[...$context,'visible'=>static fn($x,$y)=>$visible(['x'=>$x,'y'=>$y])])]:[]),...(array_key_exists('contactZones',$store)?['contactZones'=>applicationPublicContactZones($store['contactZones'],[...$context,'visible'=>static fn($x,$y)=>$visible(['x'=>$x,'y'=>$y])])]:[])];
}

function onlineTrassBeamPresentation(PDO $db,array &$records,array &$pending,array $device,string $requestId):?array{
 $state=onlineDeviceState($db,$records,$pending);$result=applicationApplyTrassBeamPresentation($state,$device,$requestId);if($result===null||!empty($result['deduplicated']))return $result;$domains=legacyStateToDomains($state);foreach(['devices','activity','map:'.$device['sceneId']]as$key){if(!isset($domains[$key]))continue;$before=$pending[$key]['payload']??applicationDomainPayload($records,$key);if(dsCanonical($before)!==dsCanonical($domains[$key]))queueOnlineDomainUpsert($pending,$records,$key,$domains[$key]);}return $result;
}
function onlineExplosionPresentation(PDO $db,array &$records,array &$pending,array $device,string $requestId):?array {
    $state=onlineDeviceState($db,$records,$pending);$result=applicationApplyExplosionPresentation($state,$device,$requestId);if($result===null||!empty($result['deduplicated']))return $result;
    $domains=legacyStateToDomains($state);foreach(['devices','activity','map:'.$device['sceneId']] as $key){if(!isset($domains[$key]))continue;$before=$pending[$key]['payload']??applicationDomainPayload($records,$key);if(dsCanonical($before)!==dsCanonical($domains[$key]))queueOnlineDomainUpsert($pending,$records,$key,$domains[$key]);}return $result;
}
