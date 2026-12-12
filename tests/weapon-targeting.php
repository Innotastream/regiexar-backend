<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);require __DIR__.'/tactical-special-effects.php';
$specialChecks=0;
$weapon=['id'=>'main','formula'=>'1d2+6','damageType'=>'ignore','reach'=>'reach','targetCount'=>2,'projectile'=>false,'infusion'=>['version'=>1,'enabled'=>true,'ratio'=>1,'minimumMana'=>0,'refundOnMiss'=>true]];
$normalized=normalizeOnlineWeaponAttacks([$weapon,[...$weapon,'id'=>'crossbow','reach'=>'ranged','targetCount'=>1,'projectile'=>true]],['1d2+6','1d2+6']);
specialCheck($normalized[0]['targetCount']===2&&$normalized[1]['targetCount']===1&&$normalized[0]['reach']==='reach'&&$normalized[1]['reach']==='ranged','Equal formulas retain separate weapon metadata');
foreach([['token-monster','token-monster'],['token-monster','second','third'],[]] as $ids){try{applicationWeaponTargetIds($weapon,'token-monster',$ids);specialCheck(false,'Forged count accepted');}catch(RuntimeException){specialCheck(true,'Forged count rejected');}}
$map=['naturalWidth'=>1000,'naturalHeight'=>1000,'gridSize'=>50];$a=['id'=>'a','x'=>10,'y'=>10,'size'=>40];$b=['id'=>'b','x'=>24,'y'=>24,'size'=>160];
specialCheck(abs(applicationMapDistanceInCells($a,$b,$map,true,true)-.8)<1e-9,'Edges and diagonal metric');
foreach(['melee'=>2,'reach'=>4,'ranged'=>15] as $reach=>$cells){$edge=10+($cells*50+40)/10;$b=[...$a,'id'=>'b','x'=>$edge,'y'=>$edge];specialCheck(applicationWeaponInRange(['reach'=>$reach],$a,$b,$map),'Inclusive range boundary');specialCheck(!applicationWeaponInRange(['reach'=>$reach],$a,[...$b,'x'=>$edge+.01],$map),'Outside boundary rejected');}
specialCheck(applicationAbilityRangeCells(['useWeaponDamage'=>true],[$weapon])===4.0,'Weapon fallback');specialCheck(applicationAbilityRangeCells([],[$weapon])===15.0,'Spell fallback');specialCheck(applicationAbilityRangeCells(['rangeCells'=>30,'useWeaponDamage'=>true],[$weapon])===30.0,'Explicit range wins');
$distant=['reach'=>'ranged','minimumReach'=>'ranged'];$boundary=[...$a,'id'=>'b','x'=>34];
specialCheck(!applicationAbilityTargetInRange($distant,$a,$boundary,$map),'Distance starts after inclusive four-cell Allonge');
specialCheck(applicationAbilityTargetInRange($distant,$a,[...$boundary,'x'=>34.001],$map),'Just after Allonge can be targeted');
function targetingFixture(array $weapon):MemoryConnection {
 $db=specialFixture();$c=$db->payload('character:character-player');$c['stats']=['force'=>81,'agility'=>71,'dexterity'=>61];$c['weaponText']='Arme fictive / 1d2+6';$c['weaponAttacks']=[$weapon];$c['specialSuccessStock']=1;$db->put('character:character-player',$c);
 $second=$db->payload('token:scene-one:token-monster');$second['id']='token-monster-two';$second['x']=65;$db->put('token:scene-one:token-monster-two',$second);return $db;
}
foreach ([false, true] as $isGm) {
    foreach ([
        ['melee', false, false, 'force', 81],
        ['reach', false, true, 'force', 81],
        ['melee', true, false, 'agility', 71],
        ['ranged', true, true, 'dexterity', 61],
    ] as [$reach, $finesse, $projectile, $statId, $threshold]) {
        $db = targetingFixture([...$weapon, 'targetCount'=>1, 'reach'=>$reach, 'finesse'=>$finesse, 'projectile'=>$projectile]);
        $direct = [
            'sceneId'=>'scene-one', 'requestId'=>'weapon-stat-'.randomToken(16), 'sourceTokenId'=>'token-player',
            'targetTokenId'=>'token-monster', 'attackKind'=>'weapon', 'attackId'=>'main',
            'statId'=>'weapon-skill', 'weaponSkill'=>100, 'opposed'=>false, 'useJoker'=>true,
        ];
        $account = $isGm ? 'account-gm' : 'account-player';
        $result = runCommand($db, 'token.attack', $direct, $isGm, $account);
        $hit = $result->body['attack']['hit'] ?? [];
        specialCheck($result->status === 200 && ($hit['statId'] ?? '') === 'character-stat-'.$statId
            && ($hit['outcome']['baseThreshold'] ?? null) === $threshold,
            'The authoritative weapon, not a supplied weapon skill, selects the characteristic and score: '.json_encode($result->body));
        $revision = $db->revision;
        $repeat = runCommand($db, 'token.attack', $direct, $isGm, $account);
        specialCheck($repeat->status === 200 && !empty($repeat->body['deduplicated']) && $db->revision === $revision
            && ($repeat->body['attack']['hit'] ?? []) === $hit,
            'An unchanged historical request signature replays the already recorded roll.');
    }
}
$db = targetingFixture([...$weapon, 'name'=>'Arme fictive', 'targetCount'=>1, 'reach'=>'melee']);
$sheet = $db->payload('character:character-player');
$sheet['weaponText'] .= "\nArme fictive / 1d2+6";
$sheet['weaponAttacks'][] = [...$sheet['weaponAttacks'][0], 'id'=>'throw-mode', 'reach'=>'ranged'];
$sheet['specialSuccessStock'] = 2;
unset($sheet['stats']['dexterity']);
$db->put('character:character-player', $sheet);
$modeRequest = ['sceneId'=>'scene-one', 'sourceTokenId'=>'token-player', 'targetTokenId'=>'token-monster',
    'attackKind'=>'weapon', 'useJoker'=>true, 'opposed'=>false];
$melee = runCommand($db, 'token.attack', [...$modeRequest, 'requestId'=>'same-name-melee-0001', 'attackId'=>'main']);
$throw = runCommand($db, 'token.attack', [...$modeRequest, 'requestId'=>'same-name-throw-0001', 'attackId'=>'throw-mode']);
specialCheck($melee->status === 200 && $throw->status === 200
    && $melee->body['attack']['hit']['statId'] === 'character-stat-force'
    && $throw->body['attack']['hit']['statId'] === 'character-stat-dexterity'
    && $throw->body['attack']['hit']['outcome']['baseThreshold'] === 0,
    'Modes of the same weapon follow their own range, and a missing characteristic stays at its default zero: '
    . json_encode([$melee->body['attack']['hit'] ?? $melee->body, $throw->body['attack']['hit'] ?? $throw->body]));

$db = targetingFixture([...$weapon, 'targetCount'=>1, 'reach'=>'melee']);
$choiceCharacter = $db->payload('character:character-player');
$finesse = [...$choiceCharacter['weaponAttacks'][0], 'finesse'=>true];
$copy = [...$db->payload('token:scene-one:token-player'), 'id'=>'test-finesse-copy',
    'cloneSourceTokenId'=>'token-player', 'followCharacter'=>false, 'controllerPlayerId'=>'account-player',
    'specialSuccessStock'=>1, 'weaponAttacks'=>[$finesse],
    'stats'=>[['id'=>'copy-agility','label'=>'Agilité','value'=>'43']]];
$db->put('token:scene-one:test-finesse-copy', $copy);
$index = $db->payload('token-index:scene-one');
$index['order'][] = $copy['id'];
$db->put('token-index:scene-one', $index);
$hit = runCommand($db, 'token.attack', [...$modeRequest, 'requestId'=>'copy-weapon-finesse-01',
    'sourceTokenId'=>$copy['id'], 'attackId'=>'main']);
specialCheck($hit->status === 200 && $hit->body['attack']['hit']['statId'] === 'copy-agility'
    && $hit->body['attack']['hit']['outcome']['baseThreshold'] === 43
    && $db->payload('character:character-player')['specialSuccessStock'] === 1,
    'A legacy clone uses its own finesse weapon, recognizable Agility and Joker.');

$db = targetingFixture([...$weapon, 'targetCount'=>1, 'reach'=>'melee']);
$chain = ['id'=>'open-weapon-chain','name'=>'Frappes de recette','effect'=>'complex','formula'=>'0',
    'workflow'=>['version'=>5,'steps'=>[['id'=>'chain','type'=>'attack-chain','resolutionMode'=>'individual',
        'targetMode'=>'each','statId'=>'character-stat-agility','count'=>3]]]];
$now = (int) floor(microtime(true) * 1000);
$execution = createApplicationComplexAbilityExecution(['id'=>'execution-open-weapon-chain-test','sceneId'=>'scene-one',
    'sourceTokenId'=>'token-player','controllerAccountId'=>'account-player','ability'=>$chain,'now'=>$now]);
$source = synchronizeOnlineCharacterToken($db->payload('token:scene-one:token-player'), $db->payload('character:character-player'));
$execution = applyApplicationComplexAbilityCommand($execution, ['action'=>'gate-roll','expectedRevision'=>1], [
    'actor'=>['id'=>'account-player','role'=>'player','name'=>'Recette'], 'tokens'=>[$source], 'now'=>$now+1,
    'roll'=>static fn(string $formula): array => ['formula'=>$formula,'total'=>20,'rawD100'=>20,'breakdown'=>'20'],
]);
$db->put('activity', [...$db->payload('activity'), 'abilityExecutions'=>[$execution]]);
$strike = runCommand($db, 'token.attack', [...$modeRequest, 'requestId'=>'unplanned-chain-recipe-01','attackId'=>'main',
    'complexExecutionId'=>$execution['id'],'statId'=>'character-stat-agility']);
specialCheck($execution['stepStates']['chain']['rolls'][0]['threshold'] === 71 && $strike->status === 200
    && $strike->body['attack']['hit']['statId'] === 'character-stat-force',
    'An interactive chain keeps its Agility gate, while a separately rolled unplanned weapon strike uses Force.');

$args=['sceneId'=>'scene-one','requestId'=>'multi-'.randomToken(16),'sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','targetTokenIds'=>['token-monster','token-monster-two'],'attackKind'=>'weapon','attackId'=>'main','statId'=>'character-stat-agility','opposed'=>false,'useJoker'=>true,'infusionMana'=>3];
$db=targetingFixture($weapon);$r=runCommand($db,'token.attack',$args);specialCheck($r->status===200,'Native multi attack: '.json_encode($r->body));
$gate=$r->body['attack'];specialCheck(!empty($r->body['pendingAreaGate']),'Multiple-target weapon waits for MJ defenses');$r=runCommand($db,'token.attack.area.resolve',['attackId'=>$gate['id'],'confirmed'=>true,'decision'=>'approve','defenseTokenIds'=>[]],true);specialCheck($r->status===200,'MJ approves the exact prepared attack');
$activity=$db->payload('activity');$parent=$r->body['areaAttacks'][0]??[];$second=$r->body['areaAttacks'][1]??[];
specialCheck($second!==[],'Two independent attack receipts');specialCheck($parent['hit']['rollId']===$second['hit']['rollId'],'Shared attack roll');specialCheck($db->payload('character:character-player')['resources']['mana']===97,'One infusion payment');specialCheck($db->payload('character:character-player')['specialSuccessStock']===0,'One special success spent');
specialCheck(($parent['hit']['statId'] ?? '') === 'character-stat-force' && ($second['hit']['statId'] ?? '') === 'character-stat-force',
    'Both targets keep Force from the reach weapon despite a supplied Agility id.');
$r=runCommand($db,'token.attack',$args);specialCheck($r->status===200&&$r->body['deduplicated']&&count($r->body['areaAttacks'])===2,'Replay retains both released receipts');specialCheck($db->payload('character:character-player')['resources']['mana']===97,'Replay has no extra cost');
foreach($db->payload('activity')['pendingAttacks']??[] as $attack){$r=runCommand($db,'token.attack.resolve',['attackId'=>$attack['id'],'decision'=>'approve','confirmed'=>true],true,'account-gm');specialCheck($r->status===200,'Each result resolves independently: '.json_encode($r->body));}
specialCheck($db->payload('token:scene-one:token-monster')['hp']<500&&$db->payload('token:scene-one:token-monster-two')['hp']<500,'Damage to each target');
specialCheck(runCommand($db,'token.attack',[...$args,'targetTokenIds'=>['token-monster']])->status===409,'Changed target list cannot reuse receipt');
foreach([['token-monster','token-monster'],['token-monster','token-monster-two','third'],null] as $ids){$db=targetingFixture($weapon);$r=runCommand($db,'token.attack',[...$args,'requestId'=>'forged-'.randomToken(16),'targetTokenIds'=>$ids]);specialCheck($r->status===400,'Invalid target list rejected');specialCheck($db->payload('character:character-player')['resources']['mana']===100,'Invalid request has no cost');}
$db=targetingFixture($weapon);$second=$db->payload('token:scene-one:token-monster-two');$second['x']=99;$db->put('token:scene-one:token-monster-two',$second);$r=runCommand($db,'token.attack',[...$args,'requestId'=>'range-'.randomToken(16),'reach'=>'ranged','targetCount'=>20]);specialCheck($r->status===409,'Range comes from server weapon, not request');specialCheck($db->payload('character:character-player')['resources']['mana']===100,'Out of range has no cost');
foreach(['reach','ranged'] as $reach){$db=targetingFixture($weapon);$records=$db->domains;$pending=[];$r=onlineStructureContact($db,$records,$pending,['id'=>'contact','sceneId'=>'scene-one','sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','status'=>'applied','echoAttackContext'=>['weaponBased'=>true,'projectile'=>false,'reach'=>$reach]]);specialCheck(empty($r['structureContactProcessed']),'No direct contact for '.$reach);}
specialCheck(applicationAttackTriggersEnhancement(['trigger'=>'melee-weapon'],['echoAttackContext'=>['weaponBased'=>true,'projectile'=>false,'reach'=>'reach']]),'Reach weapon retains weapon buffs');
// The victim alone owns the range exemption. Layer and visibility remain mandatory.
$far=['id'=>'far','x'=>99,'y'=>99,'size'=>40,'conditions'=>['Cible']];
specialCheck(applicationWeaponInRange(['reach'=>'melee'],$a,$far,$map),'Cible bypasses weapon range');
specialCheck(!applicationWeaponInRange(['reach'=>'melee'],[...$a,'conditions'=>['Cible']],[...$far,'conditions'=>[]],$map),'Cible on attacker does not extend range');
specialCheck(!applicationWeaponInRange(['reach'=>'melee'],$a,[...$far,'layerId'=>'upper'],$map),'Cible never changes layer');
$circle=[['id'=>'edge','x'=>60.5,'y'=>20,'size'=>160],['id'=>'outside','x'=>60.501,'y'=>20,'size'=>160,'conditions'=>['Cible']]];
specialCheck(array_column(onlineDamageAreaTargets($circle,['id'=>'centre','x'=>40,'y'=>20,'size'=>400],$map,2.5),'id')===['edge'],'Large token edge intersects the unchanged circular radius');
specialCheck(applicationMapDistanceInCells(['id'=>'a','x'=>10,'y'=>10,'size'=>0],['id'=>'b','x'=>15,'y'=>10,'size'=>0],$map,false,true)===1.0,'Zero-sized token does not gain a fictitious radius');
$db=specialFixture();$m=$db->payload('token:scene-one:token-monster');$m['passiveAbilities']=[['version'=>1,'id'=>'opportunity','kind'=>'opportunity-attack']];$db->put('token:scene-one:token-monster',$m);
$r=specialMove($db,90);specialCheck($r->status===200,'Long ordinary movement accepted');$p=$db->payload('devices')['pendingRolls'][0]??[];$strike=$p['strikeTargetPosition']??[];$reactionMap=$db->payload('map:scene-one');$strikeTarget=['id'=>'departure-contact','x'=>$strike['x']??0,'y'=>$strike['y']??0,'size'=>40,'layerId'=>'ground'];
specialCheck(($strike['x']??0)>55&&($strike['x']??0)<90&&applicationWeaponInRange($m['weaponAttacks'][0],$m,$strikeTarget,$reactionMap)&&!applicationWeaponInRange($m['weaponAttacks'][0],$m,[...$strikeTarget,'x'=>$strikeTarget['x']+.0001],$reactionMap),'Reaction preserves the last legal contact at the range boundary');
$r=specialMechanics($db,'opportunity.resolve',['validationId'=>$p['id'],'approve'=>true,'opposed'=>false]);specialCheck($r->status===200,'Reaction after long movement: '.json_encode($r->body));
foreach($db->payload('activity')['pendingAttacks']??[] as $pending)runCommand($db,'token.attack.resolve',['attackId'=>$pending['id'],'decision'=>'approve','confirmed'=>true],true,'account-gm');
specialCheck($db->payload('token:scene-one:token-player')['x']==90,'Reaction does not move victim back');
$reaction=$r->body['attack'];
$stored=array_values(array_filter($db->payload('activity')['attackReceipts'],static fn($entry)=>$entry['attack']['id']===$reaction['id']))[0]['attack'];
$expectedHp=$stored['hit']['outcome']['success']?93:100;
specialCheck($db->payload('character:character-player')['resources']['hp']===$expectedHp,'Departure contact applies damage only when the actual reaction hits');

$db = specialFixture();
$reactor = $db->payload('token:scene-one:token-monster');
$reactor['weaponAttacks'][0]['targetCount'] = 2;
$reactor['passiveAbilities'] = [['version'=>1,'id'=>'opportunity','kind'=>'opportunity-attack']];
$reactor['stats'] = [
    ['id'=>'character-stat-force','label'=>'Force','value'=>'22'],
    ['id'=>'character-stat-agility','label'=>'Agilité','value'=>'83'],
];
$db->put('token:scene-one:token-monster', $reactor);
specialCheck(specialMove($db, 90)->status === 200, 'The target leaves the two-target reaction weapon’s reach.');
$alert = $db->payload('devices')['pendingRolls'][0];
$preparedReaction = specialMechanics($db, 'opportunity.resolve', [
    'validationId'=>$alert['id'], 'approve'=>true, 'opposed'=>false, 'statId'=>'character-stat-agility',
]);
specialCheck($preparedReaction->status === 200 && !empty($preparedReaction->body['pendingAreaGate'])
    && $preparedReaction->body['attack']['hit']['statId'] === 'character-stat-agility',
    'The reaction initially prepares the GM’s Agility roll: '.json_encode($preparedReaction->body));
$reactionDecision = [
    'attackId'=>$preparedReaction->body['attack']['id'], 'confirmed'=>true, 'decision'=>'approve', 'defenseTokenIds'=>[],
];
$approvedReaction = runCommand($db, 'token.attack.area.resolve', $reactionDecision, true, 'account-gm');
$childReaction = $approvedReaction->body['areaAttacks'][0] ?? [];
specialCheck($approvedReaction->status === 200 && ($childReaction['hit']['statId'] ?? '') === 'character-stat-agility'
    && ($childReaction['hit']['outcome']['baseThreshold'] ?? null) === 83
    && ($childReaction['hit']['raw'] ?? null) === $preparedReaction->body['attack']['hit']['raw']
    && ($childReaction['strikeTargetPosition'] ?? null) === $alert['strikeTargetPosition']
    && $db->payload('token:scene-one:token-player')['x'] == 90,
    'Deferred defense uses Agility and the last contact without rerolling or moving the victim: '.json_encode($approvedReaction->body));
$reactionRevision = $db->revision;
$replayedReaction = runCommand($db, 'token.attack.area.resolve', $reactionDecision, true, 'account-gm');
specialCheck($replayedReaction->status === 200 && !empty($replayedReaction->body['deduplicated'])
    && $db->revision === $reactionRevision, 'Replaying the deferred reaction cannot apply it twice.');

$route=initialApplicationComplexMovementState(['x'=>20,'y'=>50,'size'=>40],1,3);$route=appendApplicationComplexMovementPath($route,['x'=>20,'y'=>50],['x'=>60,'y'=>50],null,$map,20,2);$route['status']='completed';
specialCheck(applicationComplexMovementAttackWidth($route,$map)===150.0,'Movement attack width is configurable');
$edge=['id'=>'edge','x'=>40,'y'=>59.5,'size'=>40];$outside=[...$edge,'y'=>59.501];
specialCheck(applicationTargetTouchesComplexMovement($edge,$route,$map)&&!applicationTargetTouchesComplexMovement($outside,$route,$map),'Configured corridor includes exact token edge only');
specialCheck(is_finite(applicationChargeFirstContact($edge,$route,$map))&&!is_finite(applicationChargeFirstContact($outside,$route,$map)),'Charge shares configured corridor width');

$capDb = targetingFixture($weapon);
$caster = $capDb->payload('character:character-player');
$caster['resources']['mana'] = $caster['resources']['maxMana'] = 29;
$caster['resources']['hp'] = 70;
$caster['abilities'][] = ['id'=>'fixture-bounded-heal','name'=>'Soin fictif','effect'=>'healing',
    'healingFormula'=>'1','formula'=>'1','castingStatId'=>'','manaCost'=>0,'fatigueCost'=>0,'cooldownRounds'=>0];
$capDb->put('character:character-player',$caster);
$beforeCap = $capDb->domains;
$denied = runCommand($capDb,'token.attack',[...$args,'requestId'=>'fixture-cap-weapon-06','infusionMana'=>6,'maxMana'=>500]);
specialCheck($denied->status===400 && str_contains($denied->getMessage(),'soit 5 mana') && $capDb->domains===$beforeCap,
    'The effective sheet cap is checked before a multitarget weapon can reserve its defense panel or spend resources.');
$healing = ['sceneId'=>'scene-one','sourceTokenId'=>'token-player','targetTokenId'=>'token-player',
    'abilityId'=>'fixture-bounded-heal','requestId'=>'fixture-cap-heal-06','infusionMana'=>6];
$denied = runCommand($capDb,'ability.use',$healing);
specialCheck($denied->status===400 && str_contains($denied->getMessage(),'soit 5 mana') && $capDb->domains===$beforeCap,
    'Direct healing infusion uses the same authoritative mana cap.');
$accepted = runCommand($capDb,'token.attack',[...$args,'requestId'=>'fixture-cap-weapon-05','infusionMana'=>5]);
specialCheck($accepted->status===200 && !empty($accepted->body['pendingAreaGate']), 'Exactly five mana can be authorized at a maximum of twenty-nine.');
$resolved = runCommand($capDb,'token.attack.area.resolve',['attackId'=>$accepted->body['attack']['id'],
    'confirmed'=>true,'decision'=>'approve','defenseTokenIds'=>[]],true);
specialCheck($resolved->status===200 && $capDb->payload('character:character-player')['resources']['mana']===24,
    'Multitarget infusion pays once, only at the authorized rate.');
specialCheck(applicationInfusionManaLimit(24.999999999999996)===4 && applicationInfusionManaLimit(25)===5,
    'The next whole infusion point never becomes available before reaching its exact threshold.');
fwrite(STDOUT,json_encode(['ok'=>true,'checks'=>$specialChecks],JSON_UNESCAPED_UNICODE)."\n");
