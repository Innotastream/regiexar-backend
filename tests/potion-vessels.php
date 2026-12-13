<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);require __DIR__.'/tactical-special-effects.php';$specialChecks=0;
const VESSEL_TEST_ID='v370-template-e8b39e7fd0dccc6b6add1b5f';
function vesselCommand(MemoryConnection $db,string $command,array $args=[],bool $gm=true):TestResponse{return runCommand($db,$command,['requestId'=>'vessel-'.randomToken(16),'sceneId'=>'scene-one',...$args],$gm);}
function vesselInstance(MemoryConnection $db):array{return $db->payload('items')['instances'][0];}
function vesselArgs(MemoryConnection $db,array $extra=[]):array{$item=vesselInstance($db);return ['itemId'=>$item['id'],'expectedItemRevision'=>$item['revision'],'characterId'=>'character-player',...$extra];}
$db=specialFixture();$c=$db->payload('character:character-player');$c['resources']['hp']=40;$db->put('character:character-player',$c);
$templates=[['id'=>VESSEL_TEST_ID,'name'=>'Fiole indestructible','kind'=>'object','description'=>'Souvenir conservé'],['id'=>'flat-potion','name'=>'Potion fictive','kind'=>'potion','potion'=>['hp'=>7,'mana'=>0,'fatigue'=>0],'potionColor'=>'#17cbbb'],['id'=>'targeted-potion','name'=>'Potion ciblée fictive','kind'=>'potion','potion'=>['hp'=>0,'mana'=>0,'fatigue'=>0],'active'=>['version'=>1,'useLabel'=>'Lancer','authority'=>'owner','targeting'=>['mode'=>'single','rangeCells'=>15],'effects'=>[['kind'=>'damage','components'=>[['type'=>'ignore','formula'=>'5']]]]]]];
foreach($templates as $template)specialCheck(vesselCommand($db,'item.template.create',['template'=>$template])->status===200,'Native create template');
specialCheck(vesselCommand($db,'item.spawn',['templateId'=>VESSEL_TEST_ID,'itemId'=>'native-vial','location'=>['kind'=>'inventory','characterId'=>'character-player']])->status===200,'Native existing vial stock');
$before=$db->payload('character:character-player');$requestId='native-vial-request-'.randomToken(16);$request=vesselArgs($db,['potionTemplateId'=>'flat-potion','requestId'=>$requestId]);$r=vesselCommand($db,'item.vessel.request',$request,false);specialCheck($r->status===200&&!empty($r->body['vesselRequested']),'Owner request');
specialCheck(vesselInstance($db)['revision']===2&&is_int(vesselInstance($db)['vesselRequest']['requestedAt']),'One revision and valid timestamp');specialCheck(vesselCommand($db,'item.vessel.request',$request,false)->body['deduplicated']===true,'Request replay');
specialCheck(vesselCommand($db,'item.consume',vesselArgs($db,['tokenId'=>'token-player']),false)->status===409,'Cannot use while pending');
$resolve=vesselArgs($db,['vesselRequestId'=>vesselInstance($db)['vesselRequest']['id'],'approve'=>false]);specialCheck(vesselCommand($db,'item.vessel.resolve',$resolve,false)->status===403,'Player cannot approve');specialCheck(vesselCommand($db,'item.vessel.resolve',$resolve)->status===200,'GM refusal');specialCheck(!isset(vesselInstance($db)['vesselRequest']),'Refusal leaves empty vial');specialCheck($db->payload('character:character-player')===$before,'Request and refusal change no resources');
specialCheck(vesselCommand($db,'item.vessel.request',vesselArgs($db,['potionTemplateId'=>'flat-potion']),false)->status===200,'Second request');
$resolve=vesselArgs($db,['vesselRequestId'=>vesselInstance($db)['vesselRequest']['id'],'approve'=>true,'requestId'=>'native-vial-approval-'.randomToken(16)]);specialCheck(vesselCommand($db,'item.vessel.resolve',$resolve)->status===200,'GM approval');specialCheck(vesselCommand($db,'item.vessel.resolve',$resolve)->body['deduplicated']===true,'Approval replay');
$full=vesselInstance($db);specialCheck($full['templateId']===VESSEL_TEST_ID&&$full['vesselContentTemplateId']==='flat-potion','Container identity is unchanged');
$view=publicItemStore($db->payload('items'),[['id'=>'character-player','ownerPlayerId'=>'account-player']],['id'=>'account-player','role'=>'player'],[],fn()=>true);specialCheck(count($view['instances'])===1&&count($view['templates'])===2&&count($view['vesselPotionOptions'])===2,'Public content definition and option names without potion copies');specialCheck(normalizeItemStore($view)['instances'][0]['vesselContentTemplateId']==='flat-potion','Public view stays normalizable');
$use=vesselArgs($db,['tokenId'=>'token-player','requestId'=>'native-vial-consume-'.randomToken(16)]);specialCheck(vesselCommand($db,'item.consume',$use,false)->status===200,'Native potion use');specialCheck(vesselCommand($db,'item.consume',$use,false)->body['deduplicated']===true,'Use replay');specialCheck($db->payload('character:character-player')['resources']['hp']===47,'Potion applies once');$empty=vesselInstance($db);specialCheck($empty['id']===$full['id']&&$empty['templateId']===VESSEL_TEST_ID&&$empty['location']===$full['location']&&!isset($empty['vesselContentTemplateId']),'Empty original vial returned');specialCheck(count($db->payload('items')['instances'])===1,'No generic stock created');
specialCheck(vesselCommand($db,'item.vessel.request',vesselArgs($db,['potionTemplateId'=>'targeted-potion']),false)->status===200,'Targeted potion request');specialCheck(vesselCommand($db,'item.vessel.resolve',vesselArgs($db,['vesselRequestId'=>vesselInstance($db)['vesselRequest']['id'],'approve'=>true]))->status===200,'Targeted approval');
$targetBefore=$db->payload('token:scene-one:token-monster')['hp'];$activate=vesselArgs($db,['tokenId'=>'token-player','targetTokenId'=>'token-monster','opposed'=>true]);$pending=vesselCommand($db,'item.activate',$activate,false);specialCheck($pending->status===200&&!empty($pending->body['pendingOpposition']),'Targeted use waits for defenses');specialCheck(vesselCommand($db,'item.use.cancel',['useId'=>$pending->body['pendingUse']])->status===200,'Cancel targeted use');specialCheck(vesselInstance($db)['vesselContentTemplateId']==='targeted-potion'&&$db->payload('token:scene-one:token-monster')['hp']===$targetBefore,'Cancellation preserves content and victim');
$hit=vesselArgs($db,['tokenId'=>'token-player','targetTokenId'=>'token-monster','opposed'=>false,'requestId'=>'native-vial-hit-'.randomToken(16)]);$r=vesselCommand($db,'item.activate',$hit,false);specialCheck($r->status===200,'Native targeted resolution: '.json_encode($r->body));specialCheck(vesselCommand($db,'item.activate',$hit,false)->body['deduplicated']===true,'Targeted replay');specialCheck($db->payload('token:scene-one:token-monster')['hp']===$targetBefore-5,'Targeted effect applies once');specialCheck(!isset(vesselInstance($db)['vesselContentTemplateId'])&&vesselInstance($db)['location']['kind']==='inventory','Targeted use also returns empty container');
$db=specialFixture();specialCheck(vesselCommand($db,'item.quick.create',['templateId'=>VESSEL_TEST_ID,'itemIds'=>['forged'],'name'=>'Fiole indestructible','characterId'=>'character-player','quantity'=>1],false)->status===403,'Reserved identity cannot be forged with quick object');
$db=specialFixture();
$sheet=$db->payload('character:character-player');$sheet['resources']['hp']=10;$db->put('character:character-player',$sheet);
$potion=['id'=>'leihr-healing-fixture','name'=>'Potion de soin de recette','kind'=>'potion','active'=>['version'=>1,'authority'=>'owner','useLabel'=>'Boire','effects'=>[['kind'=>'heal-max-die','percent'=>30,'bonusFormula'=>'1']]]];
specialCheck(vesselCommand($db,'item.template.create',['template'=>$potion])->status===200,'Prepare actual healing dice and flat bonus');
specialCheck(vesselCommand($db,'item.spawn',['templateId'=>$potion['id'],'itemId'=>'healing-one','location'=>['kind'=>'inventory','characterId'=>'character-player']])->status===200,'Prepare one potion');
$activity=$db->payload('activity');$activity['rolls']=array_map(static fn($i)=>[...onlineRollEntry(['display_name'=>'Recette'],['formula'=>'1','total'=>1,'breakdown'=>'1'],'Jet précédent','MJ'),'id'=>'old-roll-'.$i],range(1,100));$db->put('activity',$activity);
$args=vesselArgs($db,['tokenId'=>'token-player','requestId'=>'native-full-journal-'.randomToken(16)]);
$used=vesselCommand($db,'item.consume',$args,false);
specialCheck($used->status===200,'Healing at full journal: '.json_encode($used->body,JSON_UNESCAPED_UNICODE));
$recorded=$db->payload('activity')['rolls'];
specialCheck(count($recorded)===100 && !in_array('old-roll-100',array_column($recorded,'id'),true),'Newest rolls displace old ones at the limit');
specialCheck(count(array_filter($recorded,static fn($roll)=>str_starts_with($roll['label'],'Potion de soin de recette')))===2,'Both potion dice are in the journal');
$after=$db->payload('character:character-player');
specialCheck($after['resources']['hp']>10 && vesselInstance($db)['location']['kind']==='consumed','Potion applies healing and consumes one instance');
specialCheck(vesselCommand($db,'item.consume',$args,false)->body['deduplicated']===true&&$db->payload('character:character-player')===$after,'A retry consumes and heals once');

$db=specialFixture();
$targetKey='token:scene-one:token-monster';
$carrier=$db->payload('token:scene-one:token-player');
$target=$db->payload($targetKey);
$target['x']=94;$target['y']=94;$target['hp']=10;$db->put($targetKey,$target);
specialCheck(vesselCommand($db,'item.template.create',['template'=>$potion])->status===200,'Register healing potion for administration');
specialCheck(vesselCommand($db,'item.spawn',['templateId'=>$potion['id'],'itemId'=>'healing-one','location'=>['kind'=>'inventory','characterId'=>'character-player']])->status===200,'Create one potion for another recipient');
$args=vesselArgs($db,['tokenId'=>'token-player','targetTokenId'=>'token-monster']);
$holderBefore=$db->payload('character:character-player')['resources'];
specialCheck(vesselCommand($db,'item.consume',$args,false)->status===409 && vesselInstance($db)['location']['kind']==='inventory','Distant administration refuses and keeps the potion');
$target['x']=$carrier['x']+0.5;$target['y']=$carrier['y'];$db->put($targetKey,$target);
$given=vesselCommand($db,'item.consume',$args,false);
specialCheck($given->status===200,'Administer potion to a nearby recipient: '.json_encode($given->body,JSON_UNESCAPED_UNICODE));
specialCheck($db->payload('character:character-player')['resources']===$holderBefore && (int)$db->payload($targetKey)['hp']>10,'The recipient gets the healing and the holder keeps their HP');
// A clone copies the actual vessel and its approved contents, never a pending decision.
foreach (['empty', 'pending', 'filled'] as $phase) {
    $db = specialFixture();
    $db->put('items', normalizeItemStore(['version'=>1, 'templates'=>array_slice($templates, 0, 2), 'instances'=>[
        ['id'=>'vial', 'templateId'=>VESSEL_TEST_ID, 'revision'=>1, 'location'=>['kind'=>'inventory', 'characterId'=>'character-player']]
    ]]));
    if ($phase !== 'empty') {
        specialCheck(vesselCommand($db, 'item.vessel.request', vesselArgs($db, ['potionTemplateId'=>'flat-potion']), false)->status === 200, 'Request before cloning');
        $decision = vesselArgs($db, ['vesselRequestId'=>vesselInstance($db)['vesselRequest']['id'], 'approve'=>true]);
        if ($phase === 'filled') specialCheck(vesselCommand($db, 'item.vessel.resolve', $decision)->status === 200, 'Approve before cloning');
    }
    $original = vesselInstance($db);
    $cloneArgs = ['tokenId'=>'token-player', 'requestId'=>'vessel-clone-'.randomToken(16)];
    $created = vesselCommand($db, 'token.clone', $cloneArgs);
    specialCheck($created->status === 200, 'Clone vessel holder');
    $instances = $db->payload('items')['instances'];
    $clone = $created->body['token'];
    $copy = $instances[1];
    specialCheck(count($instances) === 2 && $instances[0] === $original && $copy['id'] !== $original['id']
        && $copy['revision'] === 1 && $copy['location']['characterId'] === unitIdForToken($clone)
        && !isset($copy['vesselRequest']) && ($copy['vesselContentTemplateId'] ?? null) === ($phase === 'filled' ? 'flat-potion' : null),
        'Cloning preserves only actual contents and leaves the original intact: '.$phase);
    specialCheck(!empty(vesselCommand($db, 'token.clone', $cloneArgs)->body['deduplicated'])
        && $db->payload('items')['instances'] === $instances, 'Clone replay never issues more stock or decisions');
    if ($phase === 'pending') {
        $cloneItem = ['itemId'=>$copy['id'], 'expectedItemRevision'=>1, 'characterId'=>unitIdForToken($clone), 'tokenId'=>$clone['id']];
        specialCheck(vesselCommand($db, 'item.vessel.resolve', [...$decision, ...$cloneItem])->status === 409,
            'The original request cannot fill the copy');
        specialCheck(vesselCommand($db, 'item.vessel.resolve', [...$decision, 'approve'=>false])->status === 200
            && !array_column($db->payload('items')['instances'], 'vesselRequest'), 'Refusal clears the only outstanding request');
        specialCheck(vesselCommand($db, 'item.drop', $cloneItem)->status === 200, 'The independent copy is immediately usable');
    }
}

function healingPotionFixture(array $model, bool $blocked = true): MemoryConnection {
    $db = specialFixture();
    $source = $db->payload('character:character-player');
    $source['resources']['hp'] = 20;
    $source['resources']['mana'] = 10;
    $source['passiveAbilities'] = [['version'=>1, 'kind'=>'traditional-healing-only', 'enabled'=>$blocked]];
    $db->put('character:character-player', $source);
    $db->put('token:scene-one:token-player', synchronizeOnlineCharacterToken($db->payload('token:scene-one:token-player'), $source));
    $db->put('items', normalizeItemStore(['version'=>1, 'templates'=>[$model], 'instances'=>[
        ['id'=>'dose', 'templateId'=>$model['id'], 'revision'=>1, 'location'=>['kind'=>'inventory', 'characterId'=>'character-player']]
    ]]));
    return $db;
}

$flat = $templates[1];
foreach ([$flat, $potion] as $model) {
    $db = healingPotionFixture($model);
    $dose = vesselArgs($db, ['tokenId'=>'token-player', 'requestId'=>'blocked-potion-'.randomToken(16)]);
    $before = [$db->revision, $db->payload('items'), $db->payload('activity'), $db->payload('character:character-player')];
    foreach ([false, false, true] as $gm) {
        $response = vesselCommand($db, 'item.consume', $dose, $gm);
        specialCheck($response->status === 409 && str_contains($response->getMessage(), 'Circuit magique détruit'),
            'Pure healing is refused before a roll or consumption, including on retry and in GM mode');
        specialCheck([$db->revision, $db->payload('items'), $db->payload('activity'), $db->payload('character:character-player')] === $before,
            'Refusal changes no inventory, receipt, journal or character');
    }
    $db = healingPotionFixture($model, false);
    $db->put('table', ['activeSceneId'=>'scene-one', 'tacticalSync'=>['paused'=>true]]);
    $revision = $db->revision;
    specialCheck(vesselCommand($db, 'item.consume', $dose, false)->status === 423 && $db->revision === $revision,
        'The player cannot consume a fixed or rolled potion on a locked table');
    specialCheck(vesselCommand($db, 'item.consume', $dose)->status === 200 && $db->payload('character:character-player')['resources']['hp'] > 20,
        'An effective GM may still use the item');
}
// A GM can work on a second scene while the player is still viewing the first.
$privatePotion = $potion;
$privatePotion['active']['effects'][] = ['kind'=>'message', 'text'=>'Sur la scène privée', 'theme'=>'neutral', 'durationMs'=>20000];
foreach ([$flat, $privatePotion] as $model) {
    $db = healingPotionFixture($model, false);
    $db->put('scene-index', ['order'=>['scene-one','scene-two']]);
    $db->put('scene:scene-two', ['metadata'=>['id'=>'scene-two', 'name'=>'Annexe']]);
    $db->put('map:scene-two', $db->payload('map:scene-one'));
    $db->put('initiative:scene-two', ['active'=>false, 'round'=>1]);
    $db->put('token-index:scene-two', ['order'=>['clone']]);
    $db->put('token:scene-two:clone', [...$db->payload('token:scene-one:token-player'), 'id'=>'clone',
        'followCharacter'=>false, 'controllerPlayerId'=>'account-player', 'hp'=>13]);
    $inventory = $db->payload('items');
    $inventory['instances'][0]['location']['characterId'] = 'unit_clone';
    $db->put('items', $inventory);
    $dose = vesselArgs($db, ['characterId'=>'unit_clone', 'tokenId'=>'clone']);
    $revision = $db->revision;
    foreach ([[false,'scene-one'], [true,'scene-one'], [false,'scene-two']] as [$gm, $sceneId]) {
        $blocked = vesselCommand($db, 'item.consume', [...$dose, 'sceneId'=>$sceneId], $gm);
        specialCheck($blocked->status === 409 && str_contains($blocked->getMessage(), 'scène') && $db->revision === $revision
            && $db->payload('items') === $inventory && $db->payload('token:scene-two:clone')['hp'] === 13,
            'No stock or HP change for an absent clone or a stale player scene');
    }
    $working = [...$dose, 'sceneId'=>'scene-two', 'requestId'=>'clone-working-scene-'.randomToken(16)];
    $used = vesselCommand($db, 'item.consume', $working);
    $hp = $db->payload('token:scene-two:clone')['hp'];
    specialCheck($used->status === 200 && $hp > 13 && ($model !== $flat || $hp === 20)
        && $db->payload('character:character-player')['resources']['hp'] === 20 && $db->payload('table')['activeSceneId'] === 'scene-one'
        && vesselInstance($db)['location']['kind'] === 'consumed', 'Only the clone on the GM working scene receives its potion');
    specialCheck(!empty(vesselCommand($db, 'item.consume', $working)->body['deduplicated'])
        && $db->payload('token:scene-two:clone')['hp'] === $hp, 'Replaying a second-scene potion is harmless');
    if ($model === $privatePotion) {
        $activity = $db->payload('activity');
        $rolls = $activity['rolls'];
        specialCheck(count($rolls) === 2 && $hp === 13 + array_sum(array_column($rolls, 'total'))
            && count(array_filter($rolls, static fn($roll) => !empty($roll['privateScene'])
                && $roll['sourceSceneId'] === 'scene-two' && $roll['visibility'] === 'gm')) === 2,
            'The private healing roll and bonus stay on their source scene');
        specialCheck(!empty(array_filter($activity['abilityCueEvents'] ?? [], static fn($cue) =>
            $cue['sceneId'] === 'scene-two' && $cue['visibility'] === 'gm')), 'The private item message is restricted to the GM');
        $viewer = ['id'=>'account-player','display_name'=>'Recette','effective_mode'=>'player'];
        $visible = publicPlayerState(domainsToApplicationState($db->domains,0),$viewer,[]);
        specialCheck(!array_intersect(array_column($rolls,'id'),array_column($visible['rolls'] ?? [], 'id'))
            && !in_array('scene-two',array_column($visible['abilityCueEvents'] ?? [], 'sceneId'),true),
            'No private message or roll is disclosed to the player on the published scene');
    }
}
$db = healingPotionFixture([...$flat, 'potion'=>['hp'=>6, 'mana'=>2, 'fatigue'=>0]]);
$mixedArgs = vesselArgs($db, ['tokenId'=>'token-player', 'requestId'=>'mixed-potion-'.randomToken(16)]);
specialCheck(vesselCommand($db, 'item.consume', $mixedArgs, false)->status === 200, 'A mixed potion remains usable');
$revision = $db->revision;
specialCheck(!empty(vesselCommand($db, 'item.consume', $mixedArgs, false)->body['deduplicated']) && $db->revision === $revision
    && $db->payload('character:character-player')['resources']['hp'] === 20 && $db->payload('character:character-player')['resources']['mana'] === 12
    && $db->payload('token:scene-one:token-player')['mana'] === 12 && vesselInstance($db)['revision'] === 2, 'Apply only mana once');

$area = [...$potion, 'active'=>[...$potion['active'], 'targeting'=>['mode'=>'area', 'origin'=>'source', 'rangeCells'=>0, 'radiusCells'=>2]]];
$db = healingPotionFixture($area);
$target = $db->payload($targetKey);
$target['hp'] = 10;
$target['passiveAbilities'] = [['version'=>1, 'kind'=>'traditional-healing-only', 'enabled'=>true]];
$db->put($targetKey, $target);
$activate = vesselArgs($db, ['tokenId'=>'token-player']);
foreach ([false, true] as $opposed) {
    $response = vesselCommand($db, 'item.activate', [...$activate, 'opposed'=>$opposed], false);
    specialCheck($response->status === 409 && str_contains($response->getMessage(), 'Circuit magique détruit')
        && empty($db->payload('items')['pendingUses']) && vesselInstance($db)['revision'] === 1, 'No eligible target, no roll or reservation');
}
$target['passiveAbilities'] = [];
$db->put($targetKey, $target);
$given = vesselCommand($db, 'item.consume', $activate, false);
specialCheck($given->status === 200 && $db->payload($targetKey)['hp'] > 10 && $db->payload('character:character-player')['resources']['hp'] === 20
    && vesselInstance($db)['location']['kind'] === 'consumed', 'An eligible neighbour receives the area heal even if the holder cannot');
fwrite(STDOUT,json_encode(['ok'=>true,'checks'=>$specialChecks],JSON_UNESCAPED_UNICODE)."\n");
