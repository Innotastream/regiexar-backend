<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);
require __DIR__.'/tactical-special-effects.php';

const TEST_STATIONARY_LAUNCHER='ability-4a33c46a-af3f-4c90-b504-23f1a493c597';

function launcherFixture(): MemoryConnection
{
    $db=specialFixture();
    $character=$db->payload('character:character-player');
    $character['abilities']=[['id'=>TEST_STATIONARY_LAUNCHER,'name'=>'Lanceur stationnaire','effect'=>'device','formula'=>'0',
        'castingStatId'=>'','manaCost'=>0,'restRecharge'=>'short','usesPerRest'=>1,'cooldownRounds'=>2,'fatigueCost'=>5,
        'device'=>dsDefinition(['kind'=>'launcher','ammoTemplateId'=>'fixture-carreau'])]];
    $character['fatigue']=['current'=>0,'max'=>150];
    $db->put('character:character-player',$character);
    $db->put('token:scene-one:token-player',synchronizeOnlineCharacterToken($db->payload('token:scene-one:token-player'),$character));
    $db->put('initiative:scene-one',['active'=>true,'combatId'=>'test-launcher-clock','round'=>1,'turnSerial'=>4,
        'order'=>['token-player','token-monster'],'currentIndex'=>0]);
    $activity=$db->payload('activity');
    $activity['actionTimers'][]=['id'=>'timer-old-launcher','sceneId'=>'scene-one','abilityId'=>TEST_STATIONARY_LAUNCHER,
        'characterId'=>'character-player','restRecharge'=>'short','restUseCount'=>1,'cooldownActive'=>true,'readyRound'=>10];
    $db->put('activity',$activity);
    return $db;
}

$db=launcherFixture();
$base=['characterId'=>'character-player','sourceTokenId'=>'token-player','abilityId'=>TEST_STATIONARY_LAUNCHER];
$startRequest=[...$base,'requestId'=>'test-stationary-first-pose-01'];
$deployed=specialMechanics($db,'device.deploy',$startRequest,false);
$fatigue=static fn(MemoryConnection $db):int=>$db->payload('character:character-player')['fatigue']['current'];
specialCheck($deployed->status===200&&isset($deployed->body['deviceId'])&&$fatigue($db)===5,
    'Successful native installation ignores obsolete rest and round timers: '.json_encode($deployed->body));
$deviceId=$deployed->body['deviceId'];
$launcher=static function(MemoryConnection $db)use($deviceId):array{
    $store=$db->payload('devices');return $store['devices'][dsDevice($store,$deviceId,false)];
};
$repeat=specialMechanics($db,'device.deploy',$startRequest,false);
specialCheck($repeat->status===200&&!empty($repeat->body['deduplicated'])&&$fatigue($db)===5,
    'The first installation receipt cannot repeat payment.');
$deviceArgs=static fn(MemoryConnection $db):array=>[...$base,'deviceId'=>$deviceId,'expectedRevision'=>$launcher($db)['revision']];
$picked=specialMechanics($db,'device.pack',$deviceArgs($db),false);
specialCheck($picked->status===200&&$fatigue($db)===5&&$launcher($db)['status']==='inventory',
    'The native pickup consumes only its allowance on the same turn.');
$blocked=specialMechanics($db,'device.place',$deviceArgs($db),false);
specialCheck($blocked->status===409&&str_contains($blocked->body['error']??'','déjà posé')&&$fatigue($db)===5,
    'Initial installation and redeployment share the placement allowance.');
$clock=$db->payload('initiative:scene-one');
$db->put('initiative:scene-one',[...$clock,'turnSerial'=>6,'round'=>2]);
$itemArgs=static function(MemoryConnection $db)use($launcher):array{
    $itemId=$launcher($db)['itemId'];$items=$db->payload('items');
    return ['sceneId'=>'scene-one','characterId'=>'character-player','tokenId'=>'token-player','itemId'=>$itemId,
        'expectedItemRevision'=>$items['instances'][dsIndex($items['instances'],$itemId)]['revision']];
};
$drop=[...$itemArgs($db),'requestId'=>'test-stationary-item-drop-01'];
$placed=runCommand($db,'item.drop',$drop);
specialCheck($placed->status===200&&$fatigue($db)===10&&$launcher($db)['status']==='active'
    &&$placed->body['launcherHandling']['fatigueGained']===5,'The direct item path applies the same placement and cost: '.json_encode($placed->body));
$repeat=runCommand($db,'item.drop',$drop);
specialCheck($repeat->status===200&&!empty($repeat->body['deduplicated'])&&$fatigue($db)===10,
    'The generic item receipt also prevents double fatigue.');
$action=current(array_filter($db->payload('activity')['playerActions'],
    static fn(array $action):bool=>str_contains($action['summary']??'','Pose le Lanceur stationnaire')));
specialCheck($action!==false&&!empty($action['combatActionId']),'Direct item placement records a combat undo action.');
$undo=runCommand($db,'action.undo',['actionId'=>$action['id'],'requestId'=>'test-launcher-undo-place-01'],true,'account-gm');
specialCheck($undo->status===200&&$fatigue($db)===5&&$launcher($db)['status']==='inventory',
    'Undo restores fatigue and the same inventory item: '.json_encode($undo->body));
specialCheck(specialMechanics($db,'device.place',$deviceArgs($db),false)->status===200
    &&$fatigue($db)===10,'Undo restores the placement allowance for that turn.');
specialCheck(runCommand($db,'item.pickup',[...$itemArgs($db),'requestId'=>'test-stationary-item-pick-01'])->status===200
    &&$fatigue($db)===10,'The direct pickup remains free.');
$blocked=runCommand($db,'item.drop',[...$itemArgs($db),'requestId'=>'test-stationary-item-drop-02']);
specialCheck($blocked->status===409&&$launcher($db)['status']==='inventory'&&$fatigue($db)===10,
    'Alternating physical and generic item actions cannot bypass the allowance.');

$db->put('initiative:scene-one',[...$clock,'active'=>false]);
for($index=0;$index<2;$index++){
    specialCheck(specialMechanics($db,'device.place',$deviceArgs($db),false)->status===200
        &&$fatigue($db)===15+$index*5,'Repeated out-of-combat placement costs exactly five.');
    specialCheck(specialMechanics($db,'device.pack',$deviceArgs($db),false)->status===200
        &&$fatigue($db)===15+$index*5,'Out-of-combat pickup remains free.');
}
$character=$db->payload('character:character-player');$character['fatigue']['current']=146;
$db->put('character:character-player',$character);
$blocked=specialMechanics($db,'device.place',$deviceArgs($db),false);
specialCheck($blocked->status===409&&$launcher($db)['status']==='inventory'&&$fatigue($db)===146,
    'An unaffordable placement changes neither state nor fatigue.');

$db=launcherFixture();
$records=applicationDomainRecords($db);$pending=[];
$state=onlineDeviceState($db,$records,$pending);
$player=['id'=>'account-player','role'=>'player'];$gm=['id'=>'account-gm','role'=>'gm'];
$context=['id'=>static fn(string $kind):string=>$kind.'-'.randomToken(16),'now'=>'2026-12-13T00:00:00Z',
    'cast'=>static function(array &$state,array &$store,array &$owner,array $token,array $ability):array{
        specialCheck($ability['fatigueCost']===0&&$ability['restRecharge']==='none','Initial check is independent of payment and rest.');
        return ['success'=>false,'fatigueGained'=>0];
    }];
$failed=applicationApplyDeviceCommand($state,$player,'device.deploy',[...$base,'requestId'=>'test-launcher-failed-roll-01'],$context);
specialCheck($failed['state']['characters'][0]['fatigue']['current']===0
    &&$failed['state']['devices']['devices']===[],'A failed first attempt costs nothing and creates no apparatus.');
$deferred=[...$context,'cast'=>static fn()=>['success'=>true,'pendingGmApproval'=>true,'fatigueGained'=>0],
    'finishCast'=>static fn()=>['success'=>true]];
$queued=applicationApplyDeviceCommand($state,$player,'device.deploy',[...$base,'requestId'=>'test-launcher-pending-roll-01'],$deferred);
$validationId=$queued['state']['devices']['pendingRolls'][0]['id'];
specialCheck($queued['state']['characters'][0]['fatigue']['current']===0,'Attempt awaiting a decision is free.');
$rejected=applicationApplyDeviceCommand($queued['state'],$gm,'roll.resolve',[
    'requestId'=>'test-launcher-reject-roll-01','validationId'=>$validationId,'approve'=>false,
],$deferred);
specialCheck($rejected['state']['characters'][0]['fatigue']['current']===0&&$rejected['state']['devices']['devices']===[],
    'A refused attempt is also free.');
$approved=applicationApplyDeviceCommand($queued['state'],$gm,'roll.resolve',[
    'requestId'=>'test-launcher-approve-roll-1','validationId'=>$validationId,'approve'=>true,
],$deferred);
specialCheck($approved['state']['characters'][0]['fatigue']['current']===5
    &&$approved['result']['cast']['fatigueGained']===5,'Deferred approval pays five at successful placement.');
$legacy=$queued['state'];$legacy['devices']['pendingRolls'][0]['cast']['fatigueGained']=5;
$legacy['characters'][0]['fatigue']['current']=5;
$legacyApproved=applicationApplyDeviceCommand($legacy,$gm,'roll.resolve',[
    'requestId'=>'test-launcher-legacy-paid-1','validationId'=>$validationId,'approve'=>true,
],$deferred);
specialCheck($legacyApproved['state']['characters'][0]['fatigue']['current']===5,
    'An already-paid legacy validation never pays twice.');

echo (int)($GLOBALS['specialChecks']??0)." contrôles PHP de pose du Lanceur réussis.\n";
