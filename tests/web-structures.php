<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);require __DIR__.'/tactical-special-effects.php';
$specialChecks=0;
 $clock=applicationFilterNonCombatantInitiative(['order'=>['wall','rooted','unit'],'currentIndex'=>2,'active'=>true],[['id'=>'wall','terrainBarrier'=>['version'=>1]],['id'=>'rooted','immovable'=>true],['id'=>'unit']]);specialCheck($clock['order']===['rooted','unit']&&$clock['currentIndex']===1,'Native initiative preserves active identity and conscious immovable units');
function webFixture():MemoryConnection {
 $db=specialFixture();$c=$db->payload('character:character-player');$c['abilities']=[['id'=>'web','name'=>'Toile fictive','effect'=>'device','formula'=>'0','castingStatId'=>'','fatigueCost'=>5,'manaCost'=>0,'cooldownRounds'=>0,'restRecharge'=>'short','usesPerRest'=>3,'device'=>['kind'=>'structure','artworkPreset'=>'silk-web']]];$db->put('character:character-player',$c);
 $m=$db->payload('token:scene-one:token-monster');$m['x']=80;$m['stats'][]=['id'=>'character-stat-agility','value'=>'100','label'=>'Agilité'];$db->put('token:scene-one:token-monster',$m);return $db;
}
$pipeline=webFixture();$wall=$pipeline->payload('token:scene-one:token-monster');$wall['terrainBarrier']=['version'=>1];$pipeline->put('token:scene-one:token-monster',$wall);$pending=[['key'=>'initiative:scene-one','operation'=>'upsert','payload'=>['order'=>['token-monster','token-player'],'currentIndex'=>1,'active'=>true]]];applicationFilterPendingFixedInitiative($pipeline,$pending);specialCheck($pending[0]['payload']['order']===['token-player']&&$pending[0]['payload']['currentIndex']===0,'Actual pending-domain keys are filtered before persistence');
$db=webFixture();$args=['characterId'=>'character-player','sourceTokenId'=>'token-player','abilityId'=>'web','variantId'=>'large','x'=>20,'y'=>20];$r=specialMechanics($db,'device.deploy',$args);specialCheck($r->status===200,'Deploy native: '.json_encode($r->body));
specialCheck($db->payload('devices')['devices'][0]['status']==='preparing','Preparation waits one turn');specialCheck($db->payload('activity')['actionTimers'][0]['restUseCount']===2,'Large uses two charges');specialCheck($db->payload('character:character-player')['fatigue']['current']===5,'Single fatigue cost');
$state=domainsToApplicationState($db->domains,0);$previous=$state['initiative'];$state['initiative']['turnSerial']++;$state['initiative']['currentIndex']=1;$advanced=applicationAdvanceDevices($state,$previous,['now'=>gmdate('c'),'id'=>static fn($p)=>$p.'-'.randomToken(16)]);specialCheck(count($advanced['effects'])===0,'Not born during another unit turn');
$previous=$advanced['state']['initiative'];$state=$advanced['state'];$state['initiative']['turnSerial']++;$state['initiative']['currentIndex']=0;$advanced=applicationAdvanceDevices($state,$previous,['now'=>gmdate('c'),'id'=>static fn($p)=>$p.'-'.randomToken(16)]);$web=array_values(array_filter($advanced['state']['map']['tokens'],static fn($t)=>!empty($t['fixedStructure'])))[0];specialCheck($web['hp']===60&&$web['size']===70&&$web['armor']===0,'Native web stats');specialCheck($web['nonCombatant']&&$web['immovable']&&$web['controllerPlayerId']===null,'Fixed nonconscious token');
$records=$db->domains;$pending=[];onlineDeviceFlush($advanced['state'],$records,$pending);specialCheck(in_array($web['id'],$pending['token-index:scene-one']['payload']['order']??[],true),'New token indexed for native reload');specialCheck(!empty($pending['token:scene-one:'.$web['id']]['payload']['fixedStructure']['definition']),'Trusted server descriptor preserved');
$records=onlineDeviceOverlayRecords($records,$pending);specialCheck(!in_array($web['id'],sortedOnlineInitiativeOrder(['token-player',$web['id'],'token-monster'],$records,'scene-one'),true),'Fixed element excluded from initiative');
$mutated=$web;$mutated['size']=50;$mutated['image']='/media/abcdefghijklmnopqrstuvwx';$next=applicationProtectFixedStructure($web,$mutated);specialCheck($next['size']===50,'GM size adjustable');$mutated['x']++;try{applicationProtectFixedStructure($web,$mutated);specialCheck(false,'Move should fail');}catch(RuntimeException){specialCheck(true,'Fixed location protected');}

$db=webFixture();$clock=$db->payload('initiative:scene-one');$clock['active']=false;$db->put('initiative:scene-one',$clock);
$r=specialMechanics($db,'device.deploy',[...$args,'variantId'=>'huge','restUseCost'=>0,'hp'=>1,'size'=>1]);specialCheck($r->status===200,'Huge web request');
$state=domainsToApplicationState($db->domains,0);$web=array_values(array_filter($state['map']['tokens'],static fn($t)=>!empty($t['fixedStructure'])))[0]??null;
specialCheck($web!==null&&$web['hp']===90&&$web['size']===90,'Native immediate out-of-combat appearance and trusted variant');
specialCheck(($web['fixedStructure']['createdAt']??0)>0&&applicationIsSilkWeb($web),'Physical silk artwork has a stable creation clock without changing the object');
specialCheck($db->payload('activity')['actionTimers'][0]['restUseCount']===3,'Huge costs three');
specialCheck($db->payload('initiative:scene-one')===$clock&&empty($db->payload('devices')['manualTurns']),'Creation does not advance initiative or other timed effects');
specialCheck(in_array($web['id'],$db->payload('token-index:scene-one')['order'],true)&&$db->payload('devices')['devices'][0]['status']==='spent','Immediate structure is persisted and indexed without a waiting record');
specialCheck(specialMechanics($db,'device.deploy',$args)->status===409,'Exhausted quota refused');

function requireGmIdentity(PDO $connection):array {
 $identity=$GLOBALS['testIdentity'];if(($identity['effective_mode']??'')!=='gm')sendError(403,'MJ requis');return $identity;
}
function webClockPatch(MemoryConnection $db,array $fields):TestResponse {
 $key='initiative:scene-one';$GLOBALS['testIdentity']=['id'=>'account-gm','display_name'=>'MJ fixture','effective_mode'=>'gm','permanent_role'=>'gm'];
 $GLOBALS['testBody']=['stateSchemaVersion'=>XAR_SESSION_SCHEMA_VERSION,'domainSchemaVersion'=>XAR_DOMAIN_SCHEMA_VERSION,'changes'=>[['key'=>$key,'operation'=>'upsert','expectedRevision'=>$db->domains[$key]['revision'],'payload'=>[...$db->payload($key),...$fields]]]];
 try{patchApplicationDomains($db);}catch(TestResponse $r){return $r;}throw new RuntimeException('No domain response');
}
$endDb=webFixture();$c=$endDb->payload('character:character-player');$c['abilities'][0]['device']['preparationTurns']=3;$endDb->put('character:character-player',$c);
specialCheck(specialMechanics($endDb,'device.deploy',$args)->status===200,'Combat preparation starts');
$beforeEnd=$endDb->payload('character:character-player');$beforeQuota=$endDb->payload('activity')['actionTimers'];
specialCheck($endDb->payload('devices')['devices'][0]['status']==='preparing','Combat still delays the structure');
$end=webClockPatch($endDb,['active'=>false]);specialCheck($end->status===200,'Real initiative domain ends combat');
$endState=domainsToApplicationState($endDb->domains,0);$endWebs=array_values(array_filter($endState['map']['tokens'],static fn($t)=>!empty($t['fixedStructure'])));
specialCheck(count($endWebs)===1&&$endDb->payload('devices')['devices'][0]['status']==='spent','End of combat completes the remaining preparation immediately');
specialCheck($endDb->payload('character:character-player')===$beforeEnd&&$endDb->payload('activity')['actionTimers'][0]['restUseCount']===$beforeQuota[0]['restUseCount']&&empty($endDb->payload('devices')['manualTurns']),'Completion preserves the paid resources and does not advance a manual turn');
$unchanged=$endDb->payload('token:scene-one:'.$endWebs[0]['id']);webClockPatch($endDb,['active'=>false]);specialCheck($endDb->payload('token:scene-one:'.$endWebs[0]['id'])===$unchanged,'Repeated out-of-combat update does not recreate the web');

$state['initiative']=['active'=>true,'combatId'=>'web-turns','turnSerial'=>20,'currentIndex'=>0,'order'=>['token-player','token-monster']];onlineDeviceTimedCondition($state,['sceneId'=>'scene-one','targetTokenId'=>'token-player','sourceTokenId'=>$web['id'],'resisted'=>false,'rider'=>dsDefinition(['kind'=>'structure'])['conditionRider']]);$condition=$state['devices']['timedConditions'][0];specialCheck(($condition['visualPreset']??'')==='silk-web'&&$condition['structureTokenId']===$web['id']&&$condition['visualCreatedAt']>0,'Silk follows the actual immobilization from the existing object');specialCheck($condition['expiry']==='end-next-turn'&&!$condition['hasStarted'],'Full next turn tracked');
$prev=$state['initiative'];$state['initiative']['turnSerial']++;$state['initiative']['currentIndex']=1;$a=applicationAdvanceDevices($state,$prev,['now'=>gmdate('c'),'id'=>static fn($p)=>$p.'-'.randomToken(16)]);specialCheck(count($a['state']['devices']['timedConditions'])===1,'Current turn end does not expire web');$state=$a['state'];$prev=$state['initiative'];$state['initiative']['turnSerial']++;$state['initiative']['currentIndex']=0;$a=applicationAdvanceDevices($state,$prev,['now'=>gmdate('c'),'id'=>static fn($p)=>$p.'-'.randomToken(16)]);$state=$a['state'];specialCheck($state['devices']['timedConditions'][0]['hasStarted'],'Escape window opens next target turn');applicationCloseFixedEscapeWindows($state,'token-player','scene-one');specialCheck($state['devices']['timedConditions'][0]['escapeWindowClosed'],'An action closes beginning-of-turn escape');$prev=$state['initiative'];$state['initiative']['turnSerial']++;$state['initiative']['currentIndex']=1;$a=applicationAdvanceDevices($state,$prev,['now'=>gmdate('c'),'id'=>static fn($p)=>$p.'-'.randomToken(16)]);specialCheck($a['state']['devices']['timedConditions']===[],'Expires end of complete next turn');
$db=webFixture();$m=$db->payload('token:scene-one:token-monster');$m['x']=50;$m['stats']=[['id'=>'character-stat-force','label'=>'Force','value'=>'60']];$db->put('token:scene-one:token-monster',$m);$clock=$db->payload('initiative:scene-one');$clock['active']=false;$db->put('initiative:scene-one',$clock);$r=specialMechanics($db,'device.deploy',[...$args,'variantId'=>'medium','x'=>50,'y'=>50]);$r=specialMechanics($db,'scene.advance',[]);specialCheck($r->status===200,'Missing agility does not prevent native birth');$pending=$db->payload('devices')['pendingRolls'][0]??[];specialCheck(!empty($pending['cast']['manualResistance']),'Missing statistic asks GM without inventing a threshold');$r=specialMechanics($db,'roll.resolve',['validationId'=>$pending['id'],'approve'=>true,'resisted'=>false]);specialCheck($r->status===200,'GM settles missing-stat resistance: '.json_encode(['status'=>$r->status,'body'=>$r->body]));specialCheck(count($db->payload('devices')['timedConditions'])===1,'Chosen immobilization applied');
$state=domainsToApplicationState($db->domains,0);$shown=array_column($state['map']['tokens'],'id');$context=['sceneId'=>'scene-one','layerId'=>'ground','map'=>$state['map'],'tokens'=>$state['map']['tokens'],'visibleTokenIds'=>$shown,'clearlyVisibleTokenIds'=>$shown];$public=publicDeviceStore($state['devices'],null,[],$context,static fn()=>true);
specialCheck(count($public['silkWebVisuals']['webs'])===1&&count($public['silkWebVisuals']['bindings'])===1,'Actual PHP public projection carries the object and the bound target');
specialCheck(!isset($public['timedConditions'][0]['structureTokenId']),'Raw public conditions do not leak the cosmetic source identifier');
$public=publicDeviceStore($state['devices'],null,[],[...$context,'paused'=>true],static fn()=>true);specialCheck(!isset($public['silkWebVisuals']),'Pause removes all public silk effects');

$sizeDb=webFixture();$c=$sizeDb->payload('character:character-player');$c['abilities'][0]['device']=['kind'=>'structure','artworkPreset'=>'silk-web','sizeAdjustment'=>['version'=>1,'minSize'=>50,'maxSize'=>120],'variants'=>[['id'=>'medium','name'=>'Normale','size'=>70,'hp'=>30,'uses'=>1],['id'=>'large','name'=>'Grosse','size'=>90,'hp'=>60,'uses'=>2],['id'=>'huge','name'=>'Très grosse','size'=>110,'hp'=>90,'uses'=>3]]];$sizeDb->put('character:character-player',$c);$clock=$sizeDb->payload('initiative:scene-one');$clock['active']=false;$sizeDb->put('initiative:scene-one',$clock);
$sizeArgs=[...$args,'requestId'=>'sizing-stable-receipt','variantId'=>'large','structureSize'=>85];$r=specialMechanics($sizeDb,'device.deploy',$sizeArgs);specialCheck($r->status===200,'Adjusted native deployment is accepted: '.json_encode($r->body));$sizeState=domainsToApplicationState($sizeDb->domains,0);$sizeWeb=array_values(array_filter($sizeState['map']['tokens'],static fn($t)=>!empty($t['fixedStructure'])))[0];
specialCheck($sizeWeb['size']===85&&$sizeWeb['hp']===60,'Player size and HP are bound to the actual bracket');specialCheck($sizeDb->payload('activity')['actionTimers'][0]['restUseCount']===2,'Actual native payment consumes the correct two uses');
specialCheck(specialMechanics($sizeDb,'device.deploy',$sizeArgs)->status===200,'Identical native receipt can be read again');specialCheck(count(array_filter(domainsToApplicationState($sizeDb->domains,0)['map']['tokens'],static fn($t)=>!empty($t['fixedStructure'])))===1&&$sizeDb->payload('activity')['actionTimers'][0]['restUseCount']===2,'Receipt does not create or pay twice');
specialCheck(specialMechanics($sizeDb,'device.deploy',[...$sizeArgs,'structureSize'=>86])->status===409,'Changing size under the same receipt is refused');
$beforeSizeFatigue=$sizeDb->payload('character:character-player')['fatigue'];specialCheck(specialMechanics($sizeDb,'device.deploy',[...$args,'structureSize'=>121,'variantId'=>'huge'])->status===400,'Player hard cap is enforced before payment');specialCheck(specialMechanics($sizeDb,'device.deploy',[...$args,'structureSize'=>120,'variantId'=>'medium'])->status===400,'A cheap bracket cannot buy a larger web');specialCheck($sizeDb->payload('character:character-player')['fatigue']===$beforeSizeFatigue&&$sizeDb->payload('activity')['actionTimers'][0]['restUseCount']===2,'Rejected requests preserve resources');

$manualDb=webFixture();$manualClock=$manualDb->payload('initiative:scene-one');
$manualMap=$manualDb->payload('map:scene-one');$manualMap['background']='/media/abcdefghijklmnopqrstuvwx';$manualDb->put('map:scene-one',$manualMap);
$manualArgs=['requestId'=>'native-manual-web-place-0001','layerId'=>'ground','x'=>99,'y'=>99,'structureSize'=>109,'hp'=>1];
specialCheck(specialMechanics($manualDb,'structure.web.place',$manualArgs,false)->status===403,'The player cannot place a map obstacle');
$result=specialMechanics($manualDb,'structure.web.place',$manualArgs);
specialCheck($result->status===200,'Manual web can be placed by the MJ: '.json_encode($result->body));
$manualId=$result->body['tokenId'];$manualWeb=$manualDb->payload('token:scene-one:'.$manualId);
specialCheck($manualWeb['size']===109&&$manualWeb['hp']===90&&applicationIsSilkWeb($manualWeb),'Manual artwork and hit points match the skill');
specialCheck(empty($manualDb->payload('devices')['devices'])&&$manualDb->payload('initiative:scene-one')===$manualClock,'No device or turn advance on placement');
specialCheck(!empty(specialMechanics($manualDb,'structure.web.place',$manualArgs)->body['deduplicated']),'Replay preserves the original obstacle');
specialCheck(specialMechanics($manualDb,'structure.web.place',[...$manualArgs,'structureSize'=>110])->status===409,'Different size under the same receipt is rejected');
foreach ([[$sizeDb, $sizeWeb['id']], [$manualDb, $manualId]] as [$moveDb, $webId]) {
    $key = 'token:scene-one:' . $webId;
    $before = $moveDb->payload($key);
    $devices = $moveDb->payload('devices');
    $activity = $moveDb->payload('activity');
    $args = ['sceneId'=>'scene-one','layerId'=>'ground','tokenId'=>$webId,'x'=>37,'y'=>49];
    $playerMove = runCommand($moveDb, 'token.move', [...$args, 'allowSilkWebPlacement'=>true]);
    specialCheck($playerMove->status === 403 && $moveDb->payload($key) === $before,
        'A player cannot reposition a web even with an explicit placement hint.');
    $wrongFloor = runCommand($moveDb, 'token.move', [...$args, 'layerId'=>'upper'], true, 'account-gm');
    specialCheck($wrongFloor->status === 409 && $moveDb->payload($key) === $before,
        'A stale floor still prevents a GM from moving the web.');
    $move = runCommand($moveDb, 'token.move', $args, true, 'account-gm');
    specialCheck($move->status === 200 && ($move->body['positionChanged'] ?? false),
        'The GM can reposition a silk web: ' . json_encode($move->body));
    $after = $moveDb->payload($key);
    specialCheck($after['x'] == 37 && $after['y'] == 49 && $after['layerId'] === $before['layerId']
        && $after['fixedStructure'] === $before['fixedStructure'] && $after['hp'] === $before['hp']
        && $after['size'] === $before['size'] && $after['immovable'] && applicationIsNonCombatant($after),
        'The web keeps its original size, health, geometry and identity at the new position.');
    specialCheck($moveDb->payload('devices') === $devices && $moveDb->payload('activity') === $activity,
        'Editor placement does not trigger contacts, consume the ability or reroll a defense.');
    try {
        prepareApplicationDomainUpsert($key, [...$after,'x'=>60], $moveDb->domains[$key], true);
        $genericPatchBlocked = false;
    } catch (RuntimeException $error) {
        $genericPatchBlocked = $error->getCode() === 409;
    }
    specialCheck($genericPatchBlocked, 'The generic domain write still cannot relocate the web.');
}

$otherStructure = [...$manualWeb, 'id'=>'structure-test-fixed'];
unset($otherStructure['fixedStructure']['definition']['artworkPreset']);
$manualDb->put('token:scene-one:' . $otherStructure['id'], $otherStructure);
$index = $manualDb->payload('token-index:scene-one');
$index['order'][] = $otherStructure['id'];
$manualDb->put('token-index:scene-one', $index);
$otherMove = runCommand($manualDb, 'token.move', [
    'sceneId'=>'scene-one','layerId'=>'ground','tokenId'=>$otherStructure['id'],'x'=>40,'y'=>50
], true, 'account-gm');
specialCheck($otherMove->status === 409 && $otherMove->body['code'] === 'token_immovable', 'The GM still cannot drag unrelated placed fixed structures.');
fwrite(STDOUT,json_encode(['ok'=>true,'checks'=>$specialChecks],JSON_UNESCAPED_UNICODE)."\n");
