<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);require __DIR__.'/tactical-special-effects.php';$specialChecks=0;
$source=['id'=>'ability-1e0ff514-d775-46cb-89c9-81c3cdded8d5','name'=>'Rayon de Lune','effect'=>'damage','formula'=>'1d40+10','damageType'=>'magical','manaCost'=>20,'fatigueCost'=>5,'castingStatId'=>'character-stat-spirit-social','cooldownRounds'=>5,'usesPerRest'=>1,'restRecharge'=>'short','damageOverTime'=>['label'=>'Rayon de Lune','formula'=>'1d20','turns'=>5,'damageType'=>'magical'],'damageTargeting'=>['mode'=>'area','origin'=>'point','radiusCells'=>2,'affectCaster'=>false,'affectAllies'=>false,'affectEnemies'=>true],'customData'=>['keep'=>'fixture']];
$upgraded=applicationConfiguredAbilityRules($source);specialCheck($upgraded['damageTargeting']['radiusCells']===4,'Moon radius is four cells, diameter eight');
foreach(['formula','damageType','manaCost','fatigueCost','castingStatId','cooldownRounds','usesPerRest','restRecharge','damageOverTime','customData']as$key)specialCheck($upgraded[$key]===$source[$key],'Moon migration preserves '.$key);
foreach(['affectCaster','affectAllies','affectEnemies']as$key)specialCheck($upgraded['damageTargeting'][$key]===$source['damageTargeting'][$key],'Moon migration preserves '.$key);
specialCheck(applicationConfiguredAbilityRules($upgraded)===$upgraded,'Moon migration is idempotent');$edited=[...$upgraded,'damageTargeting'=>[...$upgraded['damageTargeting'],'radiusCells'=>7,'affectAllies'=>true]];specialCheck(applicationConfiguredAbilityRules($edited)===$edited,'An explicitly edited current preset is preserved');$future=[...$edited,'rulePreset'=>['id'=>'moon-beam-footprint','revision'=>2]];specialCheck(applicationConfiguredAbilityRules($future)===$future,'Future Moon preset settings remain unchanged');$other=[...$source,'id'=>'synthetic-moon-elsewhere'];specialCheck(applicationConfiguredAbilityRules($other)===$other,'No other spell receives the Moon migration');

foreach ([1, 2] as $revision) {
    $legacy = [...$edited, 'rulePreset'=>['id'=>'moon-beam-footprint','revision'=>$revision],
        'damageTargeting'=>[...$edited['damageTargeting'],'origin'=>'target','shape'=>'square','singleTargetHalfMana'=>true,'radiusCells'=>3.5]];
    $corrected = applicationConfiguredAbilityRules($legacy);
    specialCheck($corrected['damageTargeting']['origin']==='point' && $corrected['damageTargeting']['mode']==='area'
        && $corrected['damageTargeting']['radiusCells']===3.5
        && !array_intersect_key($corrected['damageTargeting'],array_fill_keys(['shape','singleTargetHalfMana'],true)),
        'The current or future marker cannot reopen the targeted mode; its legitimate radius edit remains.');
    specialCheck($corrected['rulePreset']===$legacy['rulePreset'] && $corrected['persistentArea']===['version'=>1,'kind'=>'lunar-light','turns'=>5]
        && $corrected['damageOverTime']===$legacy['damageOverTime'], 'The fixed lunar field keeps the marker and the independent damage over time.');
}
$legacy['damageTargeting']['radiusCells']=0;
specialCheck(applicationConfiguredAbilityRules($legacy)['damageTargeting']['radiusCells']===4, 'Invalid targeting falls back to four cells.');
$legacy['damageTargeting']['radiusCells']=3.5;

function moonGroundFixture(array $ability,bool $combat): MemoryConnection
{
    $db = specialFixture();
    $character = $db->payload('character:character-player');
    $character['abilities'] = [[...$ability,'castingStatId'=>'','formula'=>'7','rangeCells'=>20]];
    $character['visionDistance'] = 40;
    $db->put('character:character-player',$character);
    $source = synchronizeOnlineCharacterToken($db->payload('token:scene-one:token-player'),$character);
    $db->put('token:scene-one:token-player',[...$source,'x'=>20,'y'=>50]);
    foreach (['token-monster'=>29,'token-monster-two'=>88] as $id=>$x) {
        $key = 'token:scene-one:'.$id;
        $db->put($key,[...$db->payload($key),'x'=>$x,'y'=>50,'layerId'=>'ground','size'=>40,'hp'=>500,'maxHp'=>500]);
    }
    $db->put('initiative:scene-one',[...$db->payload('initiative:scene-one'),'active'=>$combat]);
    return $db;
}

$groundRequest = ['requestId'=>'moon-fixed-ground-case-001','sceneId'=>'scene-one','layerId'=>'ground','sourceTokenId'=>'token-player',
    'targetTokenId'=>'token-player','attackKind'=>'ability','attackId'=>$source['id'],'opposed'=>true,'oppositionMode'=>'total'];
$db = moonGroundFixture($legacy,false);
$before = $db->domains;
$missing = runCommand($db,'token.attack',$groundRequest);
$single = runCommand($db,'token.attack',[...$groundRequest,'targetTokenId'=>'token-monster','targetingMode'=>'single']);
$shortcut = runCommand($db,'token.roll',['requestId'=>'moon-fixed-ground-shortcut','sceneId'=>'scene-one','tokenId'=>'token-player',
    'kind'=>'ability','abilityId'=>$source['id']]);
specialCheck($missing->status===400&&($missing->body['code']??'')==='attack_area_point_required'
    && $single->status===400&&($single->body['code']??'')==='attack_single_mode_invalid'
    && $shortcut->status===400&&($shortcut->body['code']??'')==='mechanics_attack_required'
    && $db->domains===$before, 'The Moon requires its ground point before spending, including in the former single target and shortcut paths.');

$prepared = runCommand($db,'token.attack',[...$groundRequest,'targetPoint'=>['x'=>62,'y'=>50]]);
specialCheck($prepared->status===200&&!empty($prepared->body['pendingAreaGate']),'An empty ground area can prepare total opposition: '.json_encode($prepared->body));
$gate = $db->payload('activity')['pendingAttacks'][0]['areaGate'];
specialCheck($gate['targetTokenIds']===[]&&$gate['defenseEligibleTokenIds']===[]&&$gate['preparedHit']['outcomes']===[]
    && $db->payload('character:character-player')['resources']['mana']===100
    && empty($db->payload('devices')['spellFields']), 'Preparing at an empty point creates no phantom defense and spends no mana.');
$result = fixtureApproveDefenseGate($db,$prepared);
specialCheck($result->status===200&&empty($result->body['areaAttacks'])&&$db->payload('character:character-player')['resources']['mana']===80,
    'Approving the exact empty point casts once and generates no damage entries: '.json_encode($result->body));
$fields = $db->payload('devices')['spellFields']??[];
$field = $fields[0]??[];
specialCheck(count($fields)===1&&($field['kind']??'')==='lunar-light'&&$field['x']===62&&$field['y']===50
    && $field['radiusCells']===3.5&&$field['remainingTurns']===5,'The light field occupies the selected point and edited radius for five turns.');
$activity = $db->payload('activity');
$impact = array_values(array_filter($activity['abilityCueEvents']??[],
    static fn (array $event): bool => ($event['completionCue']['spell']['presetId']??'')==='moonlight-density'));
specialCheck(count($impact)===1&&($impact[0]['completionCue']['spell']['targetPoint']['x']??null)==62
    && count(array_filter(array_column($activity['playerActions'],'summary'), static fn(string $label): bool => str_contains($label,'Rayon de Lune au sol')))===1,
    'The brief launch cue and journal use the ground point.');
foreach ([false,true] as $streamPov) {
    $view = publicPlayerState(domainsToApplicationState(applicationDomainRecords($db),$db->revision),['id'=>'account-player'],[],$streamPov);
    $public = $view['devices']['spellFields'][0]??[];
    specialCheck(($public['id']??null)===$field['id']&&($public['kind']??null)==='lunar-light'
        && !array_intersect_key($public,array_fill_keys(['sourceTokenId','sourceUnitId','abilityId','castId'],true)),
        'Player and Stream receive only the field geometry and clock.');
}
$entrant = $db->payload('token:scene-one:token-monster-two');
$db->put('token:scene-one:token-monster-two',[...$entrant,'x'=>63]);
for ($turn=1;$turn<=5;$turn++) {
    $advance = specialMechanics($db,'scene.advance',[]);
    $current = $db->payload('devices')['spellFields'][0]??[];
    specialCheck($advance->status===200&&($current['remainingTurns']??-1)===5-$turn&&$current['status']===($turn<5?'active':'ending')
        && $db->payload('token:scene-one:token-monster-two')['hp']===$entrant['hp']
        && empty($db->payload('activity')['damageOverTime']), 'Manual turns age the lunar field without damaging an entrant or starting a DOT.');
}

$db = moonGroundFixture($legacy,true);
$directGround = array_diff_key($groundRequest,['oppositionMode'=>true]);
$prepared = runCommand($db,'token.attack',[...$directGround,'opposed'=>false,'targetPoint'=>['x'=>29,'y'=>50]]);
$resolved = fixtureApproveDefenseGate($db,$prepared);
$actualTarget = $db->payload('token:scene-one:token-monster');
$dot = $db->payload('activity')['damageOverTime'][0]??[];
specialCheck($resolved->status===200&&$actualTarget['hp']===493&&($dot['targetTokenId']??'')==='token-monster'
    && ($dot['remainingTurns']??0)===5&&count($db->payload('devices')['spellFields'])===1,
    'A unit caught at launch still takes damage and receives the existing five-turn DOT: '.json_encode($resolved->body));
$records = applicationDomainRecords($db);
$clockState = onlineDeviceState($db,$records,[]);
$casterClock = $clockState['initiative'];
$otherClock = [...$casterClock,'currentIndex'=>1,'turnSerial'=>$casterClock['turnSerial']+1];
$clockEffects = [];
$clockState['initiative'] = $otherClock;
applicationAdvanceSpellFields($clockState,$casterClock,[],$clockEffects);
specialCheck($clockState['devices']['spellFields'][0]['remainingTurns']===5 && $clockEffects===[],
    'Another unit’s combat turn does not spend the lunar caster’s duration or apply any effect.');
$clockState['initiative'] = [...$casterClock,'round'=>$casterClock['round']+1,'turnSerial'=>$otherClock['turnSerial']+1];
applicationAdvanceSpellFields($clockState,$otherClock,[],$clockEffects);
specialCheck($clockState['devices']['spellFields'][0]['remainingTurns']===4 && $clockEffects===[],
    'The light field advances on the caster’s next combat turn without applying any effect.');
$action = $db->payload('activity')['combatActions'][0];
$undone = runCommand($db,'action.undo',['requestId'=>'moon-ground-undo-case-001','actionId'=>$action['actionIds'][0]],true,'account-gm');
specialCheck($undone->status===200&&empty($db->payload('devices')['spellFields'])&&empty($db->payload('activity')['damageOverTime'])
    && $db->payload('token:scene-one:token-monster')['hp']===500&&$db->payload('character:character-player')['resources']['mana']===100,
    'Undo removes the same visual field and restores the cast and hit: '.json_encode($undone->body));
echo json_encode(['ok'=>true,'checks'=>$specialChecks],JSON_THROW_ON_ERROR).PHP_EOL;
