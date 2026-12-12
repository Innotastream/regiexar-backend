<?php
declare(strict_types=1);
require_once __DIR__.'/device-native-contract.php';
// Persisted 3.5.x devices predate canPack even when their current ability has it.
$legacy=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$gmFixture->domains));
$legacy->mediaObjects=$gmFixture->mediaObjects;
$store=$legacy->payload('devices');$index=dsDevice($store,$stationId);unset($store['devices'][$index]['definition']['canPack']);$legacy->put('devices',$store);
$physical=$legacy->payload('items')['instances'][dsIndex($legacy->payload('items')['instances'],$store['devices'][$index]['itemId'])];
$before=$legacy->payload('character:character-player');$count=count($legacy->payload('items')['instances']);
$pickup=['requestId'=>'legacy-device-pickup-0001','itemId'=>$physical['id'],'expectedItemRevision'=>$physical['revision'],'characterId'=>'character-player','tokenId'=>'token-player','sceneId'=>'scene-one'];
$collected=runCommand($legacy,'item.pickup',$pickup);
requireDevice($collected->status===200,'Legacy station pickup through the actual inventory route: '.json_encode($collected->body));
$item=$legacy->payload('items')['instances'][dsIndex($legacy->payload('items')['instances'],$physical['id'])];
$drop=runCommand($legacy,'item.drop',[...$pickup,'requestId'=>'legacy-device-drop-00001','expectedItemRevision'=>$item['revision']]);
requireDevice($drop->status===200,'Legacy station drops without treating missing canPack as false');
$store=$legacy->payload('devices');$record=$store['devices'][dsDevice($store,$stationId)];
requireDevice($record['status']==='active'&&$record['mana']===20&&$record['itemId']===$physical['id'],'The same legacy device, reserve and item survive the round trip');
requireDevice($legacy->payload('character:character-player')===$before&&count($legacy->payload('items')['instances'])===$count,'No resource or inventory is recreated by legacy pickup');
$store['devices'][dsDevice($store,$stationId)]['definition']['canPack']=false;$legacy->put('devices',$store);
$item=$legacy->payload('items')['instances'][dsIndex($legacy->payload('items')['instances'],$physical['id'])];
requireDevice(runCommand($legacy,'item.pickup',[...$pickup,'requestId'=>'legacy-device-fixed-001','expectedItemRevision'=>$item['revision']])->status===409,'An explicit nontransportable setting is still enforced');

$private=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$gmFixture->domains));
$private->mediaObjects=$gmFixture->mediaObjects;
$private->put('scene-index',['order'=>['scene-one','private-scene']]);
$private->put('scene:private-scene',['metadata'=>['id'=>'private-scene','name'=>'Atelier fictif']]);
$map=['activeLayerId'=>'ground','gridSize'=>50,'naturalWidth'=>1000,'naturalHeight'=>1000,'layers'=>['upper'=>['naturalWidth'=>1000,'naturalHeight'=>1000]]];
$private->put('map:private-scene',$map);
$private->put('initiative:private-scene',['active'=>true,'order'=>['private-source','private-target'],'currentIndex'=>0,'turnSerial'=>0,'round'=>1,'combatId'=>'private-combat']);
$source=$private->payload('token:scene-one:token-player');$source=array_replace($source,['id'=>'private-source','layerId'=>'upper','x'=>40,'y'=>50]);
$target=$private->payload('token:scene-one:token-monster');$target=array_replace($target,['id'=>'private-target','layerId'=>'upper','x'=>60,'y'=>50,'hidden'=>false,'hp'=>100,'maxHp'=>100]);
$private->put('token:private-scene:private-source',$source);$private->put('token:private-scene:private-target',$target);
$private->put('token-index:private-scene',['order'=>['private-source','private-target']]);
$c=$private->payload('character:character-player');$c['resources']['mana']=100;$c['resources']['maxMana']=100;$c['stats']['dexterity']=100;
$c['abilities'][]=['id'=>'private-launcher','name'=>'Lanceur fictif','effect'=>'device','formula'=>'0','castingStatId'=>'','device'=>dsDefinition(['kind'=>'launcher','ammoTemplateId'=>'private-bolt'])];$private->put('character:character-player',$c);
$items=$private->payload('items');$items['templates'][]=['id'=>'private-bolt','name'=>'Carreau fictif','kind'=>'object','image'=>'','description'=>''];
$items['instances'][]=['id'=>'private-bolt-one','templateId'=>'private-bolt','revision'=>1,'location'=>['kind'=>'inventory','characterId'=>'character-player']];$private->put('items',$items);
$beforeTable=$private->payload('table');$beforeMap=$private->payload('map:scene-one');
$deployArgs=['sceneId'=>'private-scene','layerId'=>'upper','characterId'=>'character-player','sourceTokenId'=>'private-source','abilityId'=>'private-launcher'];
requireDevice(deviceCommand($private,'device.deploy',$deployArgs)->status===409,'A player cannot select a nonbroadcast scene for deployment');
$deployed=deviceCommand($private,'device.deploy',$deployArgs,$gm);
requireDevice($deployed->status===200,'GM deploys in the inspected scene and floor: '.json_encode($deployed->body));
$fire=[...$deployArgs,'deviceId'=>$deployed->body['deviceId'],'targetTokenId'=>'private-source','statId'=>'character-stat-dexterity','mana'=>5,'opposed'=>false];
$beforeItems=$private->payload('items');
requireDevice(deviceCommand($private,'launcher.fire',$fire,$gm)->status===400,'A launcher refuses its own operator before payment');
requireDevice($private->payload('items')===$beforeItems&&$private->payload('character:character-player')['resources']['mana']===100,'Self-target refusal consumes no mana or ammunition');
$shot=deviceCommand($private,'launcher.fire',[...$fire,'targetTokenId'=>'private-target'],$gm);
requireDevice($shot->status===200,'The native launcher fires in the GM scene: '.json_encode($shot->body));
requireDevice($private->payload('character:character-player')['resources']['mana']===95,'Native shot charges five personal mana once');
requireDevice($private->payload('items')['instances'][dsIndex($private->payload('items')['instances'],'private-bolt-one')]['location']['kind']==='consumed','Native shot consumes the exact creator ammunition');
requireDevice($private->payload('table')===$beforeTable&&$private->payload('map:scene-one')===$beforeMap&&$private->payload('map:private-scene')===$map,'Device commands never move the published scene or floor');

$sightDb=fixture();
$sightDb->put('initiative:scene-one',['active'=>false,'round'=>1]);
$sightMap=['activeLayerId'=>'ground','grid'=>false,'gridSize'=>50,'naturalWidth'=>1000,'naturalHeight'=>1000,
    'vision'=>['version'=>1,'enabled'=>true,'distance'=>10,'shared'=>false,'isolatedPlayerIds'=>[]]];
$sightDb->put('map:scene-one',$sightMap);
$sightSheet=$sightDb->payload('character:character-player');
$sightSheet['resources']['mana']=$sightSheet['resources']['maxMana']=100;
$sightSheet['stats']['dexterity']=100;
$sightSheet['visionDistance']=10;
$sightSheet['abilities'][]=['id'=>'sight-launcher','name'=>'Lanceur de recette','effect'=>'device','formula'=>'0','castingStatId'=>'',
    'device'=>dsDefinition(['kind'=>'launcher','ammoTemplateId'=>'sight-bolt'])];
$sightDb->put('character:character-player',$sightSheet);
$sightSource=synchronizeOnlineCharacterToken($sightDb->payload('token:scene-one:token-player'),$sightSheet);
$sightDb->put('token:scene-one:token-player',[...$sightSource,'x'=>25,'y'=>50,'layerId'=>'ground']);
$sightTarget=$sightDb->payload('token:scene-one:token-monster');
$sightDb->put('token:scene-one:token-monster',[...$sightTarget,'x'=>40,'y'=>50,'layerId'=>'ground','hp'=>100,'maxHp'=>100]);
$sightDb->put('items',['version'=>1,'templates'=>[['id'=>'sight-bolt','name'=>'Carreau de recette','kind'=>'object']],
    'instances'=>[['id'=>'sight-ammo','templateId'=>'sight-bolt','revision'=>1,'location'=>['kind'=>'inventory','characterId'=>'character-player']]]]);
$sightArgs=['sceneId'=>'scene-one','layerId'=>'ground','characterId'=>'character-player','sourceTokenId'=>'token-player'];
$sightDevice=deviceCommand($sightDb,'device.deploy',[...$sightArgs,'abilityId'=>'sight-launcher']);
requireDevice($sightDevice->status===200,'The player deploys their launcher on the published map.');
$sightFire=[...$sightArgs,'deviceId'=>$sightDevice->body['deviceId'],'targetTokenId'=>'token-monster','statId'=>'character-stat-dexterity','mana'=>5,'opposed'=>false];
$mistMap=[...$sightMap,'visionZones'=>[applicationCreateVisionZone(['id'=>'launcher-mist','sceneId'=>'scene-one','layerId'=>'ground',
    'sourceTokenId'=>'token-player','targetPoint'=>['x'=>50,'y'=>50],'radiusCells'=>4])]];
$sightDb->put('map:scene-one',$mistMap);
$playerView=static function (MemoryConnection $db): array {
    $snapshot=domainsToApplicationState(applicationDomainRecords($db),$db->revision);
    return array_column(publicPlayerState($snapshot,['id'=>'account-player'],[])['map']['tokens'],null,'id');
};
$silhouette=$playerView($sightDb)['token-monster']??[];
requireDevice(!empty($silhouette['dimSilhouette'])&&!array_key_exists('hasHealth',$silhouette),'Mist projects the target as an anonymous silhouette.');
$beforeRefusal=$sightDb->domains;
$refused=deviceCommand($sightDb,'launcher.fire',$sightFire);
requireDevice($refused->status===403&&($refused->body['code']??'')==='attack_target_hidden'&&$sightDb->domains===$beforeRefusal,
    'The player cannot fire on a silhouette. No mana, ammunition or combat record changes.');
$gmSightDb=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$sightDb->domains));
requireDevice(deviceCommand($gmSightDb,'launcher.fire',$sightFire,$gm)->status===200,'The GM retains manual targeting through mist.');

$sightDb->put('map:scene-one',$sightMap);
$visibleTarget=$playerView($sightDb)['token-monster']??[];
requireDevice(($visibleTarget['hasHealth']??null)===true&&!array_key_exists('hp',$visibleTarget)&&!array_key_exists('maxHp',$visibleTarget),
    'A visible target can take damage while its numerical health stays private.');
$readyToFire=array_map(static fn(array $entry):array=>$entry['payload'],$sightDb->domains);
for($attempt=0;$attempt<32;$attempt++){
    $clearShotDb=new MemoryConnection($readyToFire);
    $clearShot=deviceCommand($clearShotDb,'launcher.fire',$sightFire);
    requireDevice($clearShot->status===200,'The player can fire while the target is clearly visible.');
    if(($clearShot->body['attack']['status']??'')==='pending'&&($clearShot->body['attack']['hit']['outcome']['success']??false)===true)break;
}
requireDevice(($clearShot->body['attack']['status']??'')==='pending'&&($clearShot->body['attack']['hit']['outcome']['success']??false)===true,
    'A successful shot awaits damage approval outside combat.');
requireDevice($clearShotDb->payload('character:character-player')['resources']['mana']===95
    && $clearShotDb->payload('items')['instances'][0]['location']['kind']==='consumed','A clear shot pays its five mana and one exact bolt.');
$decision=['attackId'=>$clearShot->body['attack']['id'],'decision'=>'approve','confirmed'=>true];
$clearShotDb->put('map:scene-one',$mistMap);
$beforeDecision=$clearShotDb->domains;
$blockedDecision=runCommand($clearShotDb,'token.attack.resolve',$decision,true,'account-gm');
requireDevice($blockedDecision->status===409&&($blockedDecision->body['code']??'')==='attack_target_hidden'&&$clearShotDb->domains===$beforeDecision,
    'An outstanding player shot cannot apply damage while its target is now a silhouette.');
$clearShotDb->put('map:scene-one',$sightMap);
$approvedShot=runCommand($clearShotDb,'token.attack.resolve',$decision,true,'account-gm');
requireDevice($approvedShot->status===200&&$clearShotDb->payload('token:scene-one:token-monster')['hp']<100
    &&$clearShotDb->payload('character:character-player')['resources']['mana']===95,'Once visible again the same shot resolves with no new cost.');

// Upgrade only the actual owner's sheet after the device has already been placed.
$infusionDb = new MemoryConnection(array_map(static fn(array $entry): array => $entry['payload'], $sightDb->domains));
$deviceBeforeInfusion = $infusionDb->payload('devices')['devices'][0];
requireDevice($deviceBeforeInfusion['status'] === 'active' && $deviceBeforeInfusion['definition']['infusion']['ratio'] === 1,
    'An existing launcher retains its ordinary base ratio.');
$leihr = $infusionDb->payload('character:character-player');
$leihr['name'] = 'Leihr fictif';
$leihr['passiveAbilities'] = [['version'=>1,'id'=>'fixture-mana-efficient','kind'=>'infusion-efficiency','enabled'=>true,'ratio'=>2]];
$infusionDb->put('character:character-player', $leihr);
$sourceKey = 'token:scene-one:token-player';
$staleSource = $infusionDb->payload($sourceKey);
$staleSource['passiveAbilities'] = [[...$leihr['passiveAbilities'][0], 'ratio'=>4]];
$infusionDb->put($sourceKey, $staleSource);
$otherSheet = [...$leihr, 'id'=>'character-unrelated-infusion', 'name'=>'Autre fiche fictive',
    'passiveAbilities'=>[[...$leihr['passiveAbilities'][0], 'ratio'=>6]]];
$infusionDb->put('character:character-unrelated-infusion', $otherSheet);
$roster = $infusionDb->payload('roster');
$roster['characterOrder'][] = 'character-unrelated-infusion';
$infusionDb->put('roster', $roster);
$infusionDb->put('token:scene-one:token-unrelated-infusion', [...$staleSource,
    'id'=>'token-unrelated-infusion','name'=>'Autre pion fictif','characterId'=>'character-unrelated-infusion','x'=>26]);
$index = $infusionDb->payload('token-index:scene-one');
$index['order'][] = 'token-unrelated-infusion';
$infusionDb->put('token-index:scene-one', $index);
$targetKey = 'token:scene-one:token-monster';
$infusionDb->put($targetKey, [...$infusionDb->payload($targetKey), 'armorCategory'=>'special','armor'=>50]);
$infusionFire = [...$sightFire, 'requestId'=>'fixture-leihr-infusion-shot-01'];
$beforeWrong = $infusionDb->domains;
$wrong = deviceCommand($infusionDb,'launcher.fire',[...$infusionFire,'characterId'=>'character-unrelated-infusion','sourceTokenId'=>'token-unrelated-infusion']);
requireDevice($wrong->status === 403 && $infusionDb->domains === $beforeWrong,
    'Even another sheet owned by the same account cannot borrow the already placed personal launcher or spend its ammunition: ' . $wrong->getMessage());
$placedPayloads = array_map(static fn(array $entry): array => $entry['payload'], $infusionDb->domains);
$successful = [];
for ($attempt = 0; $attempt < 160 && count($successful) < 2; $attempt++) {
    $candidate = new MemoryConnection($placedPayloads);
    $response = deviceCommand($candidate, 'launcher.fire', $infusionFire);
    if ($response->status !== 200) throw new RuntimeException($response->getMessage());
    $activity = $candidate->payload('activity');
    $trial = array_column(array_column($activity['attackReceipts'], 'attack'), null, 'id')[$response->body['attack']['id']] ?? [];
    if (($trial['status'] ?? '') !== 'pending' || empty($trial['hit']['outcome']['success'])) continue;
    $kind = empty($trial['deferredAbilityCast']) ? 'ordinary' : 'remarkable';
    $successful[$kind] ??= [$candidate, $trial];
}
requireDevice(count($successful) === 2, 'The same persisted launcher produces ordinary and remarkable successful shots.');
foreach ($successful as $kind => [$firedDb, $shot]) {
    $components = $shot['damage']['components'];
    $physical = array_values(array_filter($components, static fn(array $component): bool => $component['type'] === 'physical'));
    $pure = array_values(array_filter($components, static fn(array $component): bool => $component['type'] === 'ignore'));
    requireDevice($shot['sourceTokenId'] === 'token-player' && count($physical) === 1 && count($pure) === 1
        && $physical[0]['armorPercent'] === 50 && $pure[0]['armorPercent'] === 0
        && $pure[0]['rawDamage'] === 10 && $pure[0]['finalDamage'] === 10
        && $shot['finalDamage'] === $physical[0]['finalDamage'] + 10,
        'Exactly ten pure points are added to the physical roll by the owner\'s current sheet, including ' . $kind . ' shots.');
    $afterFire = $firedDb->domains;
    $retry = deviceCommand($firedDb, 'launcher.fire', $infusionFire);
    requireDevice($retry->status === 200 && !empty($retry->body['deduplicated']) && $firedDb->domains === $afterFire,
        'The original shot receipt is recovered without another payment or roll.');
    $pendingHp = $firedDb->payload($targetKey)['hp'];
    $settled = runCommand($firedDb,'token.attack.resolve',['attackId'=>$shot['id'],'decision'=>'approve','confirmed'=>true],true,'account-gm');
    requireDevice($settled->status === 200 && $firedDb->payload($targetKey)['hp'] === $pendingHp - $physical[0]['finalDamage'] - 10
        && $firedDb->payload('character:character-player')['resources']['mana'] === 95
        && $firedDb->payload('character:character-unrelated-infusion')['resources']['mana'] === 100
        && $firedDb->payload('items')['instances'][0]['location']['kind'] === 'consumed',
        'Approval applies physical plus pure damage exactly once and only the owner pays five mana and one bolt: ' . $settled->getMessage());
}

$beam=['id'=>'hidden-beam','name'=>'Rayon fictif','revision'=>1,'status'=>'active','creatorCharacterId'=>'creator','sceneId'=>'private-scene','layerId'=>'upper','x'=>73,'y'=>22,'mark'=>['x'=>90,'y'=>22],'mana'=>88,'waitingForConsent'=>true,'definition'=>dsDefinition(['kind'=>'beam']),'participants'=>[['characterId'=>'creator','status'=>'approved','mana'=>88],['characterId'=>'guest','status'=>'pending']]];
$characters=[['id'=>'creator','ownerPlayerId'=>'one'],['id'=>'guest','ownerPlayerId'=>'two']];
$projection=publicDeviceStore(['devices'=>[$beam]],['id'=>'two'],$characters,['sceneId'=>'scene-one','layerId'=>'ground'],static fn()=>false);
$invitation=$projection['devices'][0]??[];
requireDevice(($invitation['controlOnly']??false)===true&&$invitation['participants']===[['characterId'=>'guest','status'=>'pending']],'An offscreen invited player receives a private consent control');
foreach(['x','y','mark','mana','ability','image','controllerAccountId'] as $key)requireDevice(!array_key_exists($key,$invitation),'Invitation omits hidden field '.$key);
requireDevice(publicDeviceStore(['devices'=>[$beam]],null,$characters,['sceneId'=>'scene-one','layerId'=>'ground'],static fn()=>false)['devices']===[],'The stream receives no private consent controls');

$beamDb=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$gmFixture->domains));$beamDb->mediaObjects=$gmFixture->mediaObjects;
$beamDb->put('devices',dsEmpty());$beamDb->put('items',['version'=>1,'templates'=>[],'instances'=>[]]);$beamDb->put('initiative:scene-one',['active'=>false,'round'=>1,'turnSerial'=>0,'order'=>[]]);
$c=$beamDb->payload('character:character-player');$c['resources']['mana']=40;$c['resources']['maxMana']=100;$c['abilities'][]=['id'=>'recovery-beam','name'=>'Rayon de récupération fictif','effect'=>'device','formula'=>'0','castingStatId'=>'','manaCost'=>0,'fatigueCost'=>15,'device'=>dsDefinition(['kind'=>'beam'])];$beamDb->put('character:character-player',$c);
$deployed=deviceCommand($beamDb,'device.deploy',['characterId'=>'character-player','sourceTokenId'=>'token-player','abilityId'=>'recovery-beam','mark'=>['x'=>90,'y'=>50]]);
requireDevice($deployed->status===200,'Native beam deployment for recovery');
$bid=$deployed->body['deviceId'];
requireDevice(deviceCommand($beamDb,'beam.consent',['deviceId'=>$bid,'characterId'=>'character-player','approve'=>true,'expectedMana'=>40])->status===200,
    'Native beam accepts its forty-mana contribution even when ordinary infusion is limited to twenty.');
$beam=$beamDb->payload('devices')['devices'][dsDevice($beamDb->payload('devices'),$bid,false)];$beforeSheet=$beamDb->payload('character:character-player');
requireDevice(deviceCommand($beamDb,'device.pack',['deviceId'=>$bid,'sourceTokenId'=>'token-player','expectedRevision'=>$beam['revision']])->status===200,'Native beam can be recovered before firing');
requireDevice(deviceCommand($beamDb,'scene.advance',[],$gm)->status===200,'A turn can pass while the beam is in inventory');
$beam=$beamDb->payload('devices')['devices'][dsDevice($beamDb->payload('devices'),$bid,false)];
requireDevice($beam['status']==='inventory'&&$beam['mana']===40,'A packed beam keeps charge and does not fire');
$invalid=['items'=>$beamDb->payload('items'),'devices'=>$beamDb->payload('devices')];$invalidItem=dsIndex($invalid['items']['instances'],$beam['itemId']);
$invalid['items']['instances'][$invalidItem]['location']=['kind'=>'ground','sceneId'=>'scene-one','layerId'=>'ground','x'=>90,'y'=>50];
$rejected=false;try{synchronizeDeviceItemLocations($invalid,$beam['itemId']);}catch(Throwable $error){$rejected=str_contains($error->getMessage(),'marque distincte');}
requireDevice($rejected,'A generic drop cannot put a beam on its own mark and waste its charge');
$token=$beamDb->payload('token:scene-one:token-player');
requireDevice(deviceCommand($beamDb,'device.place',['deviceId'=>$bid,'sourceTokenId'=>$token['id'],'expectedRevision'=>$beam['revision'],'x'=>$token['x'],'y'=>$token['y'],'mark'=>['x'=>90,'y'=>50]])->status===200,'Native recovered beam is placed with a new aim');
requireDevice($beamDb->payload('character:character-player')===$beforeSheet,'Beam recovery and redeployment do not pay installation or contribution again');
requireDevice(deviceCommand($beamDb,'scene.advance',[],$gm)->status===200,'Native beam completes the new full turn');
$beam=$beamDb->payload('devices')['devices'][dsDevice($beamDb->payload('devices'),$bid,false)];
requireDevice(in_array($beam['status'],['spent','broken'],true),'Beam fires only after redeployment and the full turn');
$item=$beamDb->payload('items')['instances'][dsIndex($beamDb->payload('items')['instances'],$beam['itemId'])];
requireDevice($item['location']['kind']==='consumed','Used beam cannot be recycled into another free charged attack');
$sizeDb=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$gmFixture->domains));$sizeDb->mediaObjects=$gmFixture->mediaObjects;
$station=$sizeDb->payload('devices')['devices'][dsDevice($sizeDb->payload('devices'),$stationId)];$sizing=['requestId'=>'size-native-replay-0001','deviceId'=>$stationId,'expectedRevision'=>$station['revision'],'size'=>80];
requireDevice(deviceCommand($sizeDb,'device.size',$sizing)->status===403,'A player cannot resize a device');
foreach([0,9,10001,25.5,'40'] as $size)requireDevice(deviceCommand($sizeDb,'device.size',[...$sizing,'size'=>$size],$gm)->status===400,'Invalid device size rejected');
$beforeItems=$sizeDb->payload('items');$beforeCharacter=$sizeDb->payload('character:character-player');
requireDevice(deviceCommand($sizeDb,'device.size',$sizing,$gm)->status===200,'The MJ resizes the device through the native command');
requireDevice(deviceCommand($sizeDb,'device.size',$sizing,$gm)->status===200,'Device size command replay is idempotent');
$resized=$sizeDb->payload('devices')['devices'][dsDevice($sizeDb->payload('devices'),$stationId)];
requireDevice($resized['size']===80&&$resized['revision']===$station['revision']+1,'One persisted size change only');
requireDevice($resized['mana']===$station['mana']&&$resized['definition']===$station['definition']&&$sizeDb->payload('items')===$beforeItems&&$sizeDb->payload('character:character-player')===$beforeCharacter,'Visual size does not change reserve, reach, stock or character');
requireDevice(deviceCommand($sizeDb,'device.size',[...$sizing,'requestId'=>'size-native-stale-0001','size'=>20],$gm)->status===409,'A stale size menu cannot overwrite a newer device');

$manual=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$gmFixture->domains));$manual->mediaObjects=$gmFixture->mediaObjects;
$manual->put('devices',dsEmpty());$manual->put('items',['version'=>1,'templates'=>[],'instances'=>[]]);
$clock=['active'=>false,'round'=>7,'turnSerial'=>97,'order'=>[],'currentIndex'=>0,'combatId'=>'old-combat'];$manual->put('initiative:scene-one',$clock);
$c=$manual->payload('character:character-player');$c['resources']['hp']=100;$c['resources']['maxHp']=100;$manual->put('character:character-player',$c);
$monster=$manual->payload('token:scene-one:token-monster');$monster=array_replace($monster,['hp'=>100,'maxHp'=>100,'armorCategory'=>'special','armor'=>20,'layerId'=>'upper','conditions'=>['Étourdi'],'condition'=>'Étourdi',
 'controlEffect'=>['version'=>1,'id'=>'manual-control','label'=>'Contrôle fictif','controllerId'=>'account-player','sourceTokenId'=>'token-player','remainingTurns'=>1,'hasStarted'=>false,'createdTurnSerial'=>97]]);$manual->put('token:scene-one:token-monster',$monster);
$clone=[...$monster,'id'=>'manual-clone','characterId'=>null,'followCharacter'=>false,'controllerPlayerId'=>'account-player','hp'=>50,'maxHp'=>50,'layerId'=>'ground','conditions'=>[],'condition'=>''];unset($clone['controlEffect']);
$manual->put('token:scene-one:manual-clone',$clone);$index=$manual->payload('token-index:scene-one');$index['order'][]='manual-clone';$manual->put('token-index:scene-one',$index);
$activity=$manual->payload('activity');$activity['damageOverTime']=[];$activity['attackEnhancements']=[];
$dot=['id'=>'manual-dot','sceneId'=>'scene-one','targetTokenId'=>'token-monster','label'=>'Poison','formula'=>'10','damageType'=>'physical','remainingTurns'=>3,'combatId'=>'old-combat','lastTurnSerial'=>97];
$activity['damageOverTime']=[$dot,[...$dot,'id'=>'manual-stack','formula'=>'7','damageType'=>'ignore'],[...$dot,'id'=>'manual-clone-dot','targetTokenId'=>'manual-clone','formula'=>'4','damageType'=>'ignore'],
 [...$dot,'id'=>'manual-immune-dot','targetTokenId'=>'token-player'],[...$dot,'id'=>'private-dot','sceneId'=>'unrelated-scene']];
$effect=['id'=>'manual-buff','sceneId'=>'scene-one','holder'=>'character:character-player','targetTokenId'=>'token-player','abilityId'=>'manual-buff','label'=>'Bonus fictif','mode'=>'stats','bonuses'=>['force'=>5],'turns'=>3,'remainingTurns'=>3];
$activity['attackEnhancements']=[$effect,[...$effect,'id'=>'manual-immunity','mode'=>'immunity','family'=>'poison'],[...$effect,'id'=>'manual-rest','expiry'=>'rests','remainingTurns'=>999,'remainingShortRests'=>2],
 [...$effect,'id'=>'manual-next','mode'=>'echo','expiry'=>'after-next-turn','hasStarted'=>false,'remainingTurns'=>1,'formula'=>'1','damageType'=>'ignore'],[...$effect,'id'=>'other-buff','sceneId'=>'unrelated-scene']];
$manual->put('activity',$activity);$devices=dsEmpty();$devices['timedConditions']=[['id'=>'manual-condition','sceneId'=>'scene-one','targetTokenId'=>'token-monster','label'=>'Étourdi','remainingTurns'=>3,'lastTurnSerial'=>97,'introduced'=>true]];$manual->put('devices',$devices);
$beforeCharacter=$manual->payload('character:character-player');$beforeTable=$manual->payload('table');$beforeMap=$manual->payload('map:scene-one');
$args=['requestId'=>'manual-scene-round-native-0001'];requireDevice(deviceCommand($manual,'scene.advance',$args)->status===403,'Only effective MJ can advance the manual scene clock');
requireDevice(deviceCommand($manual,'scene.advance',$args,$gm)->status===200,'Native manual scene round without an initiative order');
$current=$manual->payload('activity');$dots=array_column($current['damageOverTime'],null,'id');$enhancements=array_column($current['attackEnhancements'],null,'id');
requireDevice($manual->payload('token:scene-one:token-monster')['hp']===85&&$manual->payload('token:scene-one:manual-clone')['hp']===46,'Both native poison stacks use their own damage type and clone HP independently');
requireDevice($dots['manual-dot']['remainingTurns']===2&&$dots['manual-dot']['lastManualTurn']===1&&$dots['manual-stack']['remainingTurns']===2,'Native manual poison clock persists independently from old turnSerial');
requireDevice(!isset($dots['manual-immune-dot'])&&$dots['private-dot']['remainingTurns']===3,'Poison immunity removes the poison and other scenes never tick');
requireDevice($enhancements['manual-buff']['remainingTurns']===2&&$enhancements['manual-next']['hasStarted']===true&&$enhancements['manual-rest']['remainingShortRests']===2&&$enhancements['other-buff']['remainingTurns']===3,'Buff expiry advances by its own rule while rests and other scenes stay unchanged');
requireDevice(!isset($manual->payload('token:scene-one:token-monster')['controlEffect'])&&$manual->payload('devices')['timedConditions'][0]['remainingTurns']===2,'Mental control expires after one complete manual turn and timed states advance: '.json_encode(['control'=>$manual->payload('token:scene-one:token-monster')['controlEffect']??null,'conditions'=>$manual->payload('devices')['timedConditions']]));
requireDevice($manual->payload('character:character-player')===$beforeCharacter&&$manual->payload('table')===$beforeTable&&$manual->payload('map:scene-one')===$beforeMap&&$manual->payload('initiative:scene-one')===$clock,'Manual turn changes no personal costs, broadcast, map settings or initiative');
$persisted=$manual->domains;requireDevice(deviceCommand($manual,'scene.advance',$args,$gm)->body['deduplicated']===true&&$manual->domains===$persisted,'Native manual replay repeats neither poison damage nor timer advances');
$resumed=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$persisted));$resumed->mediaObjects=$manual->mediaObjects;
requireDevice(deviceCommand($resumed,'scene.advance',$args,$gm)->body['deduplicated']===true&&$resumed->payload('token:scene-one:manual-clone')['hp']===46,'Manual receipt is read from persisted domains after reconstruction');
requireDevice(deviceCommand($resumed,'scene.advance',['requestId'=>'manual-scene-round-native-0002'],$gm)->status===200,'Next native manual scene round');
$after=$resumed->payload('activity');requireDevice(!in_array('manual-next',array_column($after['attackEnhancements'],'id'),true)&&$resumed->payload('token:scene-one:token-monster')['hp']===70,'End-next-turn buff expires on the second passage and independent poison stacks tick again');
$manualStore=$resumed->payload('devices');$manualStore['manualTurns']['private-clock']=91;
foreach([null,['id'=>'account-player'],['id'=>'other-account']] as $viewer){$public=publicDeviceStore($manualStore,$viewer,[],['sceneId'=>'scene-one','layerId'=>'ground'],static fn()=>false);requireDevice($public['manualTurns']===['scene-one'=>2],'Only the current scene manual counter is public for Player and Stream');}
$pausedClock=publicDeviceStore($manualStore,null,[],['sceneId'=>'scene-one','layerId'=>'ground','paused'=>true],static fn()=>false);requireDevice(json_encode($pausedClock['manualTurns'])==='{}','A paused table does not expose private manual round changes');
$trusted=$resumed->domains['token:scene-one:token-monster'];$forged=$trusted['payload'];$forged['controlEffect']=$monster['controlEffect'];$forged['appearanceState']=['active'=>true,'image'=>'/media/private'];$forged['predatoryMarks']=[['id'=>'forged-mark']];$forged['name']='Legitimate edit';
$safe=prepareApplicationDomainUpsert('token:scene-one:token-monster',$forged,$trusted,true)['payload'];
requireDevice(!isset($safe['controlEffect'])&&!isset($safe['appearanceState'])&&!isset($safe['predatoryMarks'])&&$safe['name']==='Legitimate edit','Stale MJ PATCH cannot resurrect or forge an expired control, appearance or mark');
$protected=$trusted;$protected['payload']['controlEffect']=$monster['controlEffect'];$protected['payload']['appearanceState']=['active'=>true,'image'=>'/media/abcdefghijklmnopqrstuvwx'];$protected['payload']['predatoryMarks']=[['id'=>'real-mark']];
$incoming=$protected['payload'];unset($incoming['controlEffect'],$incoming['appearanceState'],$incoming['predatoryMarks']);$incoming['name']='Another edit';
$safe=prepareApplicationDomainUpsert('token:scene-one:token-monster',$incoming,$protected,true)['payload'];requireDevice(isset($safe['controlEffect'],$safe['appearanceState'],$safe['predatoryMarks']),'Client PATCH cannot revoke authoritative tactical effects');
$internal=prepareApplicationDomainUpsert('token:scene-one:token-monster',$incoming,$protected,false)['payload'];requireDevice(!isset($internal['controlEffect'],$internal['appearanceState'],$internal['predatoryMarks']),'Internal authority can persist legitimate tactical revocation');
foreach([1,3] as $duration){
 $immuneDb=new MemoryConnection(array_map(static fn(array $entry):array=>$entry['payload'],$gmFixture->domains));$immuneDb->mediaObjects=$gmFixture->mediaObjects;$immuneDb->put('devices',dsEmpty());$immuneDb->put('initiative:scene-one',$clock);
 $victim=$immuneDb->payload('token:scene-one:token-monster');$victim['hp']=100;$victim['maxHp']=100;$immuneDb->put('token:scene-one:token-monster',$victim);
 $a=$immuneDb->payload('activity');$a['damageOverTime']=[[...$dot,'id'=>'boundary-poison','formula'=>'7','damageType'=>'ignore']];$a['attackEnhancements']=[[...$effect,'id'=>'boundary-immunity','holder'=>'token:token-monster','targetTokenId'=>'token-monster','mode'=>'immunity','family'=>'poison','remainingTurns'=>$duration]];$immuneDb->put('activity',$a);
 requireDevice(deviceCommand($immuneDb,'scene.advance',[],$gm)->status===200,'Manual immunity boundary advances through existing native damage engine');
 requireDevice($immuneDb->payload('token:scene-one:token-monster')['hp']===($duration>1?100:93)&&count($immuneDb->payload('activity')['damageOverTime'])===($duration>1?0:1),'Active or expiring immunity has the same order as an ordinary combat turn');
}
$capDb = new MemoryConnection($placedPayloads);
$caster = $capDb->payload('character:character-player');
$caster['resources']['mana'] = 24;
$caster['resources']['maxMana'] = 24;
$caster['abilities'][] = ['id'=>'fixture-bounded-battery','name'=>'Station fictive','effect'=>'device','formula'=>'0',
    'castingStatId'=>'','manaCost'=>0,'fatigueCost'=>0,'cooldownRounds'=>0,'device'=>dsDefinition(['kind'=>'battery'])];
$capDb->put('character:character-player',$caster);
$capStation = deviceCommand($capDb,'device.deploy',['abilityId'=>'fixture-bounded-battery','characterId'=>'character-player','sourceTokenId'=>'token-player']);
requireDevice($capStation->status===200 && isset($capStation->body['deviceId']), 'A battery is deployed by the owner: ' . $capStation->getMessage());
$capStationId = $capStation->body['deviceId'];
$charge = deviceCommand($capDb,'battery.charge',['deviceId'=>$capStationId,'sourceTokenId'=>'token-player','mana'=>10]);
requireDevice($charge->status===200 && $charge->body['batteryMana']===20,
    'Battery conversion may charge ten mana even with an infusion limit of four: ' . $charge->getMessage());
$beforeCap = $capDb->domains;
$denied = deviceCommand($capDb,'launcher.fire',[...$infusionFire,'requestId'=>'fixture-cap-launcher-04']);
requireDevice($denied->status===400 && str_contains($denied->getMessage(),'soit 4 mana') && $capDb->domains===$beforeCap,
    'A full battery cannot satisfy the launcher minimum when the shooter max mana allows only four.');
$caster = $capDb->payload('character:character-player');
$caster['resources']['maxMana'] = 29;
$capDb->put('character:character-player',$caster);
$beforeCap = $capDb->domains;
$denied = deviceCommand($capDb,'launcher.fire',[...$infusionFire,'requestId'=>'fixture-cap-launcher-06','mana'=>6]);
requireDevice($denied->status===400 && str_contains($denied->getMessage(),'soit 5 mana') && $capDb->domains===$beforeCap,
    'Twenty per cent of twenty-nine mana floors to five and refusal spends neither ammunition nor battery.');
$shot = deviceCommand($capDb,'launcher.fire',[...$infusionFire,'requestId'=>'fixture-cap-launcher-05']);
$currentDevices = $capDb->payload('devices');
requireDevice($shot->status===200 && $shot->body['manaSpent']===5
    && $currentDevices['devices'][dsDevice($currentDevices,$capStationId)]['mana']===20
    && $capDb->payload('character:character-player')['resources']['mana']===9,
    'The exact personal infusion cap is accepted and paid by the shooter, beside a charged battery.');

function stationPaymentFixture(array $baseline, string $stationId, int $personalMana, int $stationMana, array $ability = []): MemoryConnection
{
    $db = new MemoryConnection(array_map(static fn(array $entry): array => $entry['payload'], $baseline));
    $sheet = $db->payload('character:character-player');
    $sheet['resources']['mana'] = $personalMana;
    $sheet['resources']['maxMana'] = 100;
    if ($ability !== []) $sheet['abilities'][] = $ability;
    $db->put('character:character-player', $sheet);
    $devices = $db->payload('devices');
    $devices['devices'][dsDevice($devices, $stationId)]['mana'] = $stationMana;
    $db->put('devices', $devices);
    return $db;
}

function stationPaymentBalances(MemoryConnection $db, string $stationId): array
{
    $devices = $db->payload('devices');
    return [(float) $db->payload('character:character-player')['resources']['mana'],
        (float) $devices['devices'][dsDevice($devices, $stationId)]['mana']];
}

$blockedFireDb = stationPaymentFixture($beforeCap, $capStationId, 4, 20);
$unchanged = $blockedFireDb->domains;
$blockedFire = deviceCommand($blockedFireDb, 'launcher.fire', [...$infusionFire, 'requestId'=>'fixture-personal-empty-launcher']);
requireDevice($blockedFire->status===409 && $blockedFireDb->domains===$unchanged,
    'The stationary launcher cannot use a charged station to cover missing personal mana or consume a bolt on refusal.');

$infusedSpell = ['id'=>'station-payment-spell','name'=>'Sort infusé de recette','effect'=>'damage','formula'=>'7',
    'damageType'=>'physical','manaCost'=>6,'castingStatId'=>'','rangeCells'=>20,
    'infusion'=>['version'=>1,'enabled'=>true,'ratio'=>1,'minimumMana'=>0,'refundOnMiss'=>true]];
$attackArgs = ['sceneId'=>'scene-one','sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','attackKind'=>'ability',
    'attackId'=>$infusedSpell['id'],'opposed'=>false,'infusionMana'=>5];
foreach ([[5,6,5,200,0,0],[4,20,5,409,4,20],[20,5,5,409,20,5],[0,6,0,200,0,0]] as [$mana,$battery,$infusionMana,$status,$manaAfter,$batteryAfter]) {
    $spellDb = stationPaymentFixture($beforeCap,$capStationId,$mana,$battery,$infusedSpell);
    $unchanged = $spellDb->domains;
    $request = [...$attackArgs,'infusionMana'=>$infusionMana,'requestId'=>'fixture-personal-spell-'.randomToken(12)];
    $attack = runCommand($spellDb,'token.attack',$request);
    requireDevice($attack->status===$status && stationPaymentBalances($spellDb,$capStationId)=== [(float)$manaAfter,(float)$batteryAfter]
        && ($status===200 || $spellDb->domains===$unchanged),
        'The caster pays only the optional bonus, the charged station pays only the initial cost, and refusal is atomic: '.json_encode($attack->body));
    if ($status===200) {
        $replay=runCommand($spellDb,'token.attack',$request);
        requireDevice($replay->status===200 && !empty($replay->body['deduplicated'])
            && stationPaymentBalances($spellDb,$capStationId)=== [(float)$manaAfter,(float)$batteryAfter],
            'Replaying a split attack does not debit either balance twice.');
    }
}

$infusedHeal = [...$infusedSpell,'id'=>'station-payment-heal','name'=>'Soin infusé de recette','effect'=>'healing','healingFormula'=>'7'];
$healArgs = ['sceneId'=>'scene-one','sourceTokenId'=>'token-player','targetTokenId'=>'token-player','abilityId'=>$infusedHeal['id'],'infusionMana'=>5];
foreach ([[5,6,200,0,0],[4,20,409,4,20]] as [$mana,$battery,$status,$manaAfter,$batteryAfter]) {
    $healDb = stationPaymentFixture($beforeCap,$capStationId,$mana,$battery,$infusedHeal);
    $sheet = $healDb->payload('character:character-player');
    $sheet['resources']['hp'] = 20;
    $sheet['resources']['maxHp'] = 100;
    $healDb->put('character:character-player',$sheet);
    $unchanged = $healDb->domains;
    $heal = runCommand($healDb,'ability.use',[...$healArgs,'requestId'=>'fixture-personal-heal-'.randomToken(12)]);
    requireDevice($heal->status===$status && stationPaymentBalances($healDb,$capStationId)=== [(float)$manaAfter,(float)$batteryAfter]
        && ($status===200 ? $healDb->payload('character:character-player')['resources']['hp']==37 : $healDb->domains===$unchanged),
        'Healing uses the same fixed/personal split and refuses a missing personal bonus atomically: '.json_encode($heal->body));
}

$manualHeal = [...$infusedHeal,'manualD100'=>true];
foreach (['approve','reject'] as $decision) {
    $healDb = stationPaymentFixture($beforeCap,$capStationId,5,6,$manualHeal);
    $heal = runCommand($healDb,'ability.use',[...$healArgs,'requestId'=>'fixture-personal-heal-'.randomToken(12)]);
    requireDevice($heal->status===202 && $heal->body['cast']['manaSpent']===11 && stationPaymentBalances($healDb,$capStationId)===[0.0,0.0],
        'Both reserves are charged exactly once when a healing launch waits for the MJ: '.json_encode($heal->body));
    $resolution = ['requestId'=>'fixture-personal-resolve-'.randomToken(12),'validationId'=>$heal->body['validation']['id'],
        'decision'=>$decision,'confirmed'=>true,'outcomeCode'=>'failure'];
    $resolved=runCommand($healDb,'ability.resolve',$resolution,true,'account-gm');
    $expected=$decision==='approve'?[5.0,0.0]:[5.0,6.0];
    requireDevice($resolved->status===200 && stationPaymentBalances($healDb,$capStationId)===$expected,
        'A confirmed miss only refunds personal infusion; rejection refunds both original reserves: '.json_encode($resolved->body));
    requireDevice(runCommand($healDb,'ability.resolve',$resolution,true,'account-gm')->status===200
        && stationPaymentBalances($healDb,$capStationId)===$expected,'Replaying the MJ decision does not issue another refund.');
}

foreach ([true,false] as $controlled) {
    $cloneDb=stationPaymentFixture($beforeCap,$capStationId,25,6);
    $cloneId='fixture-station-independent';
    $cloneKey='token:scene-one:'.$cloneId;
    $cloneDb->put($cloneKey,['id'=>$cloneId,'name'=>'Clone fictif','characterId'=>'character-player','followCharacter'=>false,
        'independent'=>true,'cloneSourceTokenId'=>'token-player','controllerPlayerId'=>$controlled?'account-player':null,
        'x'=>25,'y'=>50,'layerId'=>'ground','hp'=>50,'maxHp'=>50,
        'mana'=>$controlled?5:11,'maxMana'=>100,'abilities'=>[$infusedSpell],'passiveAbilities'=>[]]);
    requireDevice(validApplicationTokenDomain($cloneDb->payload($cloneKey)),'The independent fixture is a valid persisted token.');
    $tokenIndex=$cloneDb->payload('token-index:scene-one');
    $tokenIndex['order'][]=$cloneId;
    $cloneDb->put('token-index:scene-one',$tokenIndex);
    $records=applicationDomainRecords($cloneDb);
    $state=onlineDeviceState($cloneDb,$records,[]);
    $projection=publicDeviceStore($state['devices'],null,$state['characters'],['sceneId'=>'scene-one','layerId'=>'ground',
        'telluricMap'=>$state['map'],'clearlyVisibleTokenIds'=>['token-player',$cloneId]],static fn():bool=>true);
    $stationVisual=array_column($projection['telluricVisuals']??[],null,'id')[$capStationId]??[];
    requireDevice(in_array($cloneId,$stationVisual['linkTokenIds']??[],true)===$controlled
        && in_array('token-player',$stationVisual['linkTokenIds']??[],true),
        'The Stream station links a player and their controlled clone but ignores an uncontrolled mana-using NPC.');
    $cast=runCommand($cloneDb,'token.attack',[...$attackArgs,'sourceTokenId'=>$cloneId,'requestId'=>'fixture-station-clone-'.randomToken(12)],true,'account-gm');
    requireDevice($cast->status===200 && $cloneDb->payload($cloneKey)['mana']===0
        && stationPaymentBalances($cloneDb,$capStationId)===[25.0,$controlled?0.0:6.0],
        'The GM can cast with a player-controlled clone using the station for the spell. An uncontrolled NPC pays the full attempt: '.json_encode($cast->body));
}

$missedSpell=false;
for ($attempt=0;$attempt<20&&!$missedSpell;$attempt++) {
    $missDb=stationPaymentFixture($beforeCap,$capStationId,5,6,[...$infusedSpell,'castingStatId'=>'character-stat-intelligence']);
    $sheet=$missDb->payload('character:character-player');
    $sheet['stats']['intelligence']=1;
    $missDb->put('character:character-player',$sheet);
    $miss=runCommand($missDb,'token.attack',[...$attackArgs,'requestId'=>'fixture-station-miss-'.randomToken(12)]);
    requireDevice($miss->status===200,'The ordinary attack with a characteristic reaches its actual casting roll: '.json_encode($miss->body));
    if (($miss->body['cast']['success']??true)===false) {
        requireDevice(stationPaymentBalances($missDb,$capStationId)===[5.0,0.0],
            'The missed targeted attack refunds optional mana to the payer and keeps its station-paid spell cost.');
        $missedSpell=true;
    }
}
requireDevice($missedSpell,'A missed targeted attack was exercised with isolated native dice.');

$refundDb=stationPaymentFixture($beforeCap,$capStationId,25,6);
$refundToken='private-station-refund-clone';
$refundKey='token:scene-two:'.$refundToken;
$refundDb->put('token-index:scene-two',['order'=>[$refundToken]]);
$refundDb->put($refundKey,['id'=>$refundToken,'name'=>'Clone hors diffusion','followCharacter'=>false,'independent'=>true,
    'characterId'=>'character-player','controllerPlayerId'=>'account-player','x'=>25,'y'=>50,'layerId'=>'ground',
    'hp'=>50,'maxHp'=>50,'mana'=>2,'maxMana'=>100]);
$records=applicationDomainRecords($refundDb);
$pending=[];
onlineDeviceRefund($refundDb,$records,$pending,['kind'=>'token','sceneId'=>'scene-two','tokenId'=>$refundToken,'value'=>5]);
requireDevice(($pending[$refundKey]['payload']['mana']??0)==7
    && !isset($pending['character:character-player']) && !isset($pending['devices']) && !isset($pending['table']),
    'The token refund credits its recorded private scene and leaves both the station and original sheet untouched.');

$craftAbility=['id'=>'station-payment-craft','name'=>'Fabrication fictive','effect'=>'device','formula'=>'0','castingStatId'=>'',
    'manaCost'=>3,'device'=>dsDefinition(['kind'=>'explosive','craftManaCost'=>10])];
$craftDb=stationPaymentFixture($beforeCap,$capStationId,9,20,$craftAbility);
$craftArgs=['characterId'=>'character-player','sourceTokenId'=>'token-player','abilityId'=>$craftAbility['id'],'quantity'=>1];
$unchanged=$craftDb->domains;
requireDevice(deviceCommand($craftDb,'craft.request',$craftArgs)->status===409 && $craftDb->domains===$unchanged,
    'A station cannot make an unaffordable craft request admissible.');
$craftDb=stationPaymentFixture($beforeCap,$capStationId,13,20,$craftAbility);
$request=deviceCommand($craftDb,'craft.request',$craftArgs);
requireDevice($request->status===200 && stationPaymentBalances($craftDb,$capStationId)===[13.0,20.0],
    'A craft request validates personal mana without charging it before approval.');
$approved=deviceCommand($craftDb,'craft.resolve',['craftRequestId'=>$request->body['craftRequestId'],'approve'=>true],$gm);
requireDevice($approved->status===200 && stationPaymentBalances($craftDb,$capStationId)===[3.0,20.0],
    'The approved craft pays the maker and leaves the station unchanged.');
$craftDevices=$craftDb->payload('devices');
$bomb=array_values(array_filter($craftDevices['devices'],static fn(array $device): bool => $device['definition']['kind']==='explosive'))[0];
$launched=deviceCommand($craftDb,'bomb.launch',['deviceId'=>$bomb['id'],'characterId'=>'character-player','sourceTokenId'=>'token-player',
    'delay'=>2,'x'=>45,'y'=>50]);
requireDevice($launched->status===200 && stationPaymentBalances($craftDb,$capStationId)===[0.0,20.0],
    'Using a crafted bomb pays its configured cost personally despite the nearby station: '.json_encode($launched->body));

$domeAbility=['id'=>'station-payment-dome','name'=>'Dôme fictif','effect'=>'device','formula'=>'0','castingStatId'=>'',
    'manaCost'=>6,'device'=>dsDefinition(['kind'=>'dome','channelStartTurn'=>2,'channelManaCost'=>4])];
foreach ([3,4] as $mana) {
    $domeDb=stationPaymentFixture($beforeCap,$capStationId,$mana,20,$domeAbility);
    $dome=deviceCommand($domeDb,'device.deploy',['abilityId'=>$domeAbility['id'],'characterId'=>'character-player','sourceTokenId'=>'token-player']);
    requireDevice($dome->status===200 && stationPaymentBalances($domeDb,$capStationId)===[(float)$mana,14.0],
        'Initial casting of a deployable spell can still draw its configured mana cost from the station: '.json_encode($dome->body));
    $advanced=deviceCommand($domeDb,'scene.advance',[],$gm);
    $devices=$domeDb->payload('devices');
    $field=$devices['devices'][dsDevice($devices,$dome->body['deviceId'],false)];
    requireDevice($advanced->status===200 && stationPaymentBalances($domeDb,$capStationId)===[$mana===3?3.0:0.0,14.0]
        && ($mana===3 ? $field['status']==='stopped' && $field['channelCount']===0 : $field['channelCount']===1),
        'The next channel pays only personal mana, or stops on insufficient reserve without charging the station: '.json_encode($advanced->body));
}

echo json_encode(['ok'=>true,'checks'=>$deviceChecks],JSON_UNESCAPED_UNICODE).PHP_EOL;
