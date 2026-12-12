<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);require __DIR__.'/tactical-special-effects.php';
$specialChecks=0;
function gearFixture(bool $preferFirst=false):MemoryConnection {
 $db=specialFixture();$items=['version'=>1,'templates'=>[],'instances'=>[],'equipmentLoadouts'=>['character-player'=>['sets'=>[['id'=>'pair','name'=>'Paire fictive','itemIds'=>['first','second']]],'equippedItemIds'=>['first','second'],'activeSetId'=>'pair']]];
 $seed=$db->payload('character:character-player');$seed['specialSuccessStock']=20;$db->put('character:character-player',$seed);
 foreach(['first','second'] as $id){$equipment=['version'=>1,'kind'=>'weapon','hands'=>1,'formula'=>$preferFirst&&$id==='second'?'6':'7','damageType'=>'magical','reach'=>'melee','projectile'=>false,'finesse'=>true];$items['templates'][]=['id'=>'template-'.$id,'name'=>'Arme fictive '.$id,'kind'=>'object','equipment'=>$equipment];$items['instances'][]=['id'=>$id,'templateId'=>'template-'.$id,'revision'=>1,'location'=>['kind'=>'inventory','characterId'=>'character-player'],'equipment'=>$equipment];}
 $db->put('items',normalizeItemStore($items));$c=$db->payload('character:character-player');$c['stats']['spirit']=80;$c['stats']['spiritSocial']=12;$c['weaponText']='Paire fictive 2d2+12';$c['weaponAttacks']=[['id'=>'pair-strike','formula'=>'2d2+12','damageType'=>'magical','equipmentBinding'=>['kind'=>'set','id'=>'pair']]];
 $c['abilities'][]=['id'=>'club-new','name'=>'Enchantement fictif','effect'=>'enhancement','formula'=>'0','castingStatId'=>'character-stat-spirit','manaCost'=>20,'attackEnhancement'=>['mode'=>'echo','trigger'=>'enchanted-weapon','formula'=>'2','allyFormula'=>'1','damageType'=>'ignore','turns'=>5]];$db->put('character:character-player',$c);return $db;
}
function gearCommand(MemoryConnection $db,string $command,array $args=[],bool $gm=false):TestResponse{return runCommand($db,$command,['sceneId'=>'scene-one','requestId'=>'gear-'.randomToken(20),'characterId'=>'character-player',...$args],$gm);}
function gearStrike(MemoryConnection $db,string $id='pair-strike',array $args=[],bool $gm=false):TestResponse{return gearCommand($db,'token.attack',['sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','attackKind'=>'weapon','attackId'=>$id,'statId'=>'character-stat-force','useJoker'=>true,'opposed'=>false,...$args],$gm);}

$old=['force'=>54,'spiritSocial'=>0,'intelligence'=>76,'instinct'=>52];$new=applicationCharacterStats($old);
specialCheck($new['spiritSocial']===0&&$new['spirit']===30&&$new['intelligence']===76,'New Esprit never replaces Social, including zero');
specialCheck(array_keys($new)===['force','spiritSocial','intelligence','spirit','instinct'],'Esprit follows Intelligence');
specialCheck(applicationCharacterStats([...$old,'spirit'=>0])['spirit']===0,'Explicit zero Esprit retained');
$rows=applicationUnitStatRows([['id'=>'character-stat-spiritSocial','label'=>'Esprit / Social','value'=>'82'],['id'=>'intelligence','value'=>'61']]);
specialCheck(count($rows)===3&&$rows[0]['label']==='Social'&&$rows[0]['value']==='82','Legacy rows renamed without changing score');
specialCheck(applicationResolveCharacterStat($rows,'character-stat-spirit')['value']==='30','New row resolves independently of Social');
specialCheck(applicationUnitStatRows([])===[],'Inanimate object without characteristics stays empty');
specialCheck(applicationSpiritDomainPayload('activity',['rolls'=>[['statId'=>'spiritSocial']]])===['rolls'=>[['statId'=>'spiritSocial']]],'Historical actions are not rewritten');
try{applicationSpiritDomainPayload('character:future',['characterSchemaVersion'=>11]);specialCheck(false,'Future schema accepted');}catch(RuntimeException){specialCheck(true,'Future schema refused');}

$db=gearFixture();$state=domainsToApplicationState($db->domains,$db->revision);$source=$state['map']['tokens'][0];$source=$db->payload('token:scene-one:token-player');$attack=resolveEquipmentAttack(['equipmentBinding'=>['kind'=>'set','id'=>'pair']],$source,$state);
specialCheck($attack['formula']==='7+7'&&count($attack['damageComponents'])===1&&$attack['damageComponents'][0]['formula']==='7+7','Same-type components merge without dropping second weapon');
specialCheck(count($attack['equipmentItemIds'])===2&&$attack['finesse'],'Both physical identities and finesse retained');
$light=['id'=>'held','name'=>'Torche fictive','x'=>55,'y'=>50,'portable'=>true,'enabled'=>true,'carrierTokenId'=>'token-player','icon'=>'torch'];$state['map']['lights']=[$light];
specialCheck(resolveEquipmentAttack(['equipmentBinding'=>['kind'=>'set','id'=>'pair']],$source,$state)['formula']==='7','Torch suspends second slot');
specialCheck(resolveEquipmentAttack(['naturalWeapon'=>true,'formula'=>'3'],$source,$state)['formula']==='3','Natural attack stays available');
$critical=['status'=>'pending','hit'=>['outcome'=>['code'=>'critical-failure']],'echoAttackContext'=>['torchLightId'=>'held']];specialCheck(!breakAttackTorch($state,$critical),'Pending critical does not break torch');specialCheck(breakAttackTorch($state,$critical,true),'Approved critical breaks torch');specialCheck(!breakAttackTorch($state,$critical,true),'Torch break idempotent');
specialCheck(resolveEquipmentAttack(['equipmentBinding'=>['kind'=>'set','id'=>'pair']],$source,$state)['formula']==='7+7','Second weapon restored without re-equipping');
$r=gearStrike($db);specialCheck($r->status===200,'Native equipped attack: '.json_encode($r->body));specialCheck(($r->body['attack']['appliedDamage']??-1)===14,'Native authority counts both weapons');
$db=gearFixture(true);$r=gearCommand($db,'ability.use',['sourceTokenId'=>'token-player','targetTokenId'=>'token-player','abilityId'=>'club-new','enchantedItemId'=>'second','useJoker'=>true]);specialCheck($r->status===200,'Native enchantment selects one object: '.json_encode($r->body));specialCheck(($r->body['cast']['statId']??'')==='character-stat-spirit','Native new casting stat');
$attack=$db->payload('activity')['attackEnhancements'][0];specialCheck($attack['enchantedItemId']==='first','One enchanted identity');specialCheck(applicationAttackTriggersEnhancement($attack,['echoAttackContext'=>['weaponBased'=>true,'equipmentItemIds'=>['first']]]),'Matching weapon triggers');specialCheck(!applicationAttackTriggersEnhancement($attack,['echoAttackContext'=>['weaponBased'=>true,'equipmentItemIds'=>['second']]]),'Other weapon does not trigger');specialCheck(!applicationAttackTriggersEnhancement($attack,['echoAttackContext'=>['weaponBased'=>true,'equipmentItemIds'=>['first'],'naturalWeapon'=>true]]),'Natural attack excluded');specialCheck(!applicationAttackTriggersEnhancement($attack,['echoAttackContext'=>['weaponBased'=>true,'equipmentItemIds'=>['first'],'projectile'=>true]]),'Projectile excluded');
$items=$db->payload('items');$item=$items['instances'][0];$r=gearCommand($db,'item.equipment.update',['itemId'=>'first','expectedItemRevision'=>1,'name'=>'Arme révisée','equipment'=>[...$item['equipment'],'formula'=>'9']],true);specialCheck($r->status===200,'Per-instance edit route: '.json_encode($r->body));$items=$db->payload('items');specialCheck($items['instances'][0]['equipment']['formula']==='9'&&$items['templates'][0]['equipment']['formula']==='7','Model not changed by instance edit');specialCheck(gearCommand($db,'item.equipment.update',['itemId'=>'first','expectedItemRevision'=>1,'name'=>'Périmé','equipment'=>$item['equipment']],true)->status===409,'Stale revision refused');
$loadout=$items['equipmentLoadouts']['character-player'];$r=gearCommand($db,'item.equipment.set.delete',['setId'=>'pair','expectedLoadout'=>$loadout]);specialCheck($r->status===200,'Set delete route available');specialCheck(count($db->payload('items')['instances'])===2,'Deleting set never destroys weapons');

$db=specialFixture();$m=$db->payload('token:scene-one:token-monster');$m['specialSuccessStock']=10;$m['stats']=[['id'=>'force','label'=>'Force','value'=>'100'],['id'=>'dexterity','label'=>'Dextérité','value'=>'65']];$m['weaponAttacks']=[['id'=>'bite','name'=>'Morsure','formula'=>'7','damageType'=>'ignore','reach'=>'melee'],['id'=>'burst','name'=>'Cercle fictif','formula'=>'6','damageType'=>'ignore','reach'=>'ranged','projectile'=>true,'damageTargeting'=>['mode'=>'area','origin'=>'point','radiusCells'=>2,'affectCaster'=>false,'affectAllies'=>true,'affectEnemies'=>true]]];$m['damageDice']='7';$db->put('token:scene-one:token-monster',$m);
specialCheck(validApplicationWeaponAttacks($m['weaponAttacks']),'Native creature schema accepts basic circle and projectile');
$args=['sourceTokenId'=>'token-monster','targetTokenId'=>'token-monster','attackKind'=>'weapon','attackId'=>'burst','statId'=>'force','opposed'=>false,'useJoker'=>true,'targetPoint'=>['x'=>55,'y'=>50]];
$r=gearCommand($db,'token.attack',$args,true);specialCheck($r->status===200,'Creature point circle native command: '.json_encode($r->body));$r=fixtureApproveDefenseGate($db,$r);specialCheck($r->status===200,'MJ chooses the circle defenses: '.json_encode($r->body));specialCheck(count($r->body['areaAttacks']??[])>=1,'Creature circle generates victims');
specialCheck(($r->body['areaAttacks'][0]['hit']['statId'] ?? '') === 'dexterity'
    && ($r->body['areaAttacks'][0]['hit']['outcome']['baseThreshold'] ?? null) === 65,
    'Range picks the creature’s short-id Dexterity at authoritative area resolution.');
specialCheck(gearCommand($db,'token.attack',[...$args,'targetTokenIds'=>['token-player']],true)->status===400,'Forged area target list refused');
specialCheck(count(normalizeOnlineWeaponAttacks(array_fill(0,30,$m['weaponAttacks'][1]),array_fill(0,30,'6')))===30,'Thirty independent attacks survive normalization');

$db=gearFixture();$c=$db->payload('character:character-player');$c['fatigue']=['current'=>146,'max'=>150];$c['abilities'][]=['id'=>'fatigue-limit','name'=>'Recette fatigue','effect'=>'healing','formula'=>'0','healingFormula'=>'1','castingStatId'=>'','manaCost'=>2,'fatigueCost'=>5,'cooldownRounds'=>0,'restRecharge'=>'none'];$db->put('character:character-player',$c);
$before=$db->domains;$revision=$db->revision;$r=gearCommand($db,'ability.use',['sourceTokenId'=>'token-player','targetTokenId'=>'token-player','abilityId'=>'fatigue-limit']);
specialCheck($r->status===409&&($r->body['code']??'')==='ability_fatigue_insufficient','Native fatigue overflow refused: '.json_encode($r->body));
specialCheck($db->domains===$before&&$db->revision===$revision,'Refusal leaves all resources, activity and revisions unchanged');
$c['fatigue']['current']=145;$db->put('character:character-player',$c);$r=gearCommand($db,'ability.use',['sourceTokenId'=>'token-player','targetTokenId'=>'token-player','abilityId'=>'fatigue-limit']);specialCheck($r->status===200,'Exact fatigue 150 accepted: '.json_encode($r->body));specialCheck($db->payload('character:character-player')['fatigue']['current']===150,'Full fatigue cost paid exactly');
$r=gearCommand($db,'ability.use',['sourceTokenId'=>'token-player','targetTokenId'=>'token-player','abilityId'=>'fatigue-limit']);specialCheck($r->status===409,'Further fatigue cost at 150 refused');
$plan=applicationAbilityCastingPlan(['id'=>'zero-cost','fatigueCost'=>0],['id'=>'clone-fictif','hp'=>20,'fatigue'=>['current'=>150,'max'=>150]],'scene-one',[],[]);specialCheck($plan['fatigueCost']===0,'Zero fatigue cost remains usable at 150');
$plan=applicationAbilityCastingPlan(['id'=>'clone-cost','fatigueCost'=>5],['id'=>'clone-fictif','followCharacter'=>false,'linkedTokenId'=>'independent','characterId'=>'character-player','hp'=>20,'fatigue'=>['current'=>145,'max'=>150]],'scene-one',[],[]);specialCheck($plan['characterId']===''&&$plan['tokenId']==='clone-fictif'&&(float)$plan['fatigueGained']===5.0,'Independent clone plan uses its own fatigue and owner');
$double=applicationSimpleWeaponDamage(['useWeaponDamage'=>true,'mainWeaponOnly'=>true,'weaponDamageMultiplier'=>2],[['id'=>'pair','formula'=>'7+7','damageType'=>'magical','damageComponents'=>[['type'=>'magical','formula'=>'7+7']],'equipmentItemIds'=>['first','second']]],'pair');specialCheck($double['damageFormula']==='7+7+7+7'&&count($double['selectedWeapon']['equipmentItemIds'])===2,'Simple configurable weapon multiplier preserves physical identities');
specialCheck(validApplicationAbilityEffects(['effect'=>'damage','useWeaponDamage'=>true,'weaponDamageMultiplier'=>2]),'Simple multiplier accepted by native schema');specialCheck(!validApplicationAbilityEffects(['effect'=>'damage','weaponDamageMultiplier'=>2]),'Multiplier without weapon refused');specialCheck((applicationAbilityEffectFields(['effect'=>'damage','useWeaponDamage'=>true,'weaponDamageMultiplier'=>2])['weaponDamageMultiplier']??null)===2,'Multiplier survives native normalization');
$independent=['id'=>'fatigued-clone','characterId'=>'character-player','followCharacter'=>false,'stats'=>[['id'=>'character-stat-force','value'=>'100'],['id'=>'character-stat-spirit','value'=>'80']],'fatigue'=>['current'=>75,'max'=>150]];
$rows=applicationEnhancedStatRows($independent,[],'scene-one');specialCheck(array_column($rows,'value','id')['character-stat-force']==='75'&&array_column($rows,'value','id')['character-stat-spirit']==='55','Independent fatigue subtracts from Force and new Esprit');
$plan=applicationAbilityCastingPlan(['id'=>'clone-spirit','castingStatId'=>'character-stat-spirit'],[...$independent,'stats'=>$rows],'scene-one',[],[]);specialCheck($plan['threshold']===55,'Native clone casting uses its own fatigued threshold');
$projected=[...$independent,'stats'=>$rows,'statsIncludeActiveEffects'=>true];specialCheck(applicationEnhancedStatRows($projected,[],'scene-one')===$rows,'Projected effects never apply clone fatigue twice');
$details=onlineStatFatigueDetails($independent,'character-stat-force');specialCheck($details['before']===100&&$details['penalty']===25,'Clone fatigue diagnostic preserves its raw statistic');
$numeric=normalizeItemStore(['version'=>1,'templates'=>[['id'=>'numeric-stock','name'=>'Stock fictif','kind'=>'object']],'instances'=>[],'equipmentLoadouts'=>[0=>['sets'=>[],'equippedItemIds'=>[],'activeSetId'=>'']],'inventoryCatalog'=>[0=>['numeric-stock']]]);specialCheck(isset($numeric['equipmentLoadouts'][0])&&$numeric['inventoryCatalog'][0]===['numeric-stock']&&unitUsesCharacterSheet(['characterId'=>'0']),'Numeric string identities survive PHP associative-key conversion without stock refill');

function pendingGearValidation(bool $success=true):array {
    for($attempt=0;$attempt<500;$attempt++){
        $db=gearFixture(true);$c=$db->payload('character:character-player');foreach($c['abilities'] as &$ability)if($ability['id']==='club-new')$ability['reducedFailureCooldown']=true;unset($ability);$db->put('character:character-player',$c);
        $r=gearCommand($db,'ability.use',['sourceTokenId'=>'token-player','targetTokenId'=>'token-player','abilityId'=>'club-new','enchantedItemId'=>'first']);
        if(($r->body['pendingValidation']??false)&&($r->body['cast']['success']??false)===$success)return [$db,$r->body];
    }
    throw new RuntimeException('No remarkable cast generated in 500 isolated trials.');
}

$db=gearFixture(true);
$items=$db->payload('items');
$items['templates'][0]['id']='v370-template-6f8e72ba624ecbbe481091a0';
$items['instances'][0]['templateId']=$items['templates'][0]['id'];
$db->put('items',$items);
$cast=gearCommand($db,'ability.use',['sourceTokenId'=>'token-player','targetTokenId'=>'token-player','abilityId'=>'club-new','enchantedItemId'=>'first','useJoker'=>true]);
$activity=$db->payload('activity');$effect=$activity['attackEnhancements'][0]??[];
specialCheck($cast->status===200&&($effect['weaponVisualProfile']??'')==='barbed-chain'&&($effect['weaponVisualStartedAt']??0)>0
    &&empty($activity['attackReceipts'])&&empty($activity['abilityCueEvents']),'Native cast creates chain formation with no attack or projectile');
$state=domainsToApplicationState($db->domains,$db->revision);
$visibleIds=['token-player'=>true];
$startedAt=$effect['weaponVisualStartedAt'];
$visible=applicationPublicEnchantedWeaponVisuals($state,$state['map'],'scene-one','ground',false,$visibleIds,static fn()=>true,$startedAt+400);
$weaponVisual=['id'=>$effect['id'],'tokenId'=>'token-player','profile'=>'barbed-chain','startedAt'=>$startedAt];
$casterVisual=['id'=>$effect['id'],'tokenId'=>'token-player','role'=>'caster','startedAt'=>$startedAt];
specialCheck($visible===[$weaponVisual,$casterVisual],'Self cast projects both visual roles on the same visible token');
specialCheck(applicationPublicEnchantedWeaponVisuals($state,$state['map'],'scene-one','ground',false,$visibleIds,static fn()=>true,$startedAt+2300)===[$weaponVisual],
    'The caster aura ends while the actual weapon remains active');
$privateTarget=$state;
$privateTarget['attackEnhancements'][0]['targetTokenId']='token-monster';
specialCheck(applicationPublicEnchantedWeaponVisuals($privateTarget,$state['map'],'scene-one','ground',false,$visibleIds,static fn()=>true,$startedAt+400)===[$casterVisual],
    'A public caster bloom carries no hidden recipient data');
$response=gearStrike($db);
$events=array_values(array_filter($db->payload('activity')['abilityCueEvents']??[],static fn($event)=>($event['completionCue']['spell']['presetId']??'')==='ethereal-weapon-echo'));
$spell=$events[0]['completionCue']['spell']??[];
specialCheck($response->status===200&&count($events)===1&&($spell['weaponProfile']??'')==='barbed-chain'
    &&($spell['effectId']??'')===$effect['id']&&($spell['anchorTokenId']??'')==='token-monster','Native combined attack emits the one enchanted weapon');
specialCheck(applicationPublicSpellVisual($spell,['sceneId'=>'scene-one','layerId'=>'ground','sourceTokenId'=>'token-player',
    'visibleTokenIds'=>['token-player'],'visible'=>static fn()=>true])===null,'Echo cannot expose a hidden target');
$expired=[...$state,'attackEnhancements'=>[]];
specialCheck(applicationPublicEnchantedWeaponVisuals($expired,$state['map'],'scene-one','ground',false,['token-player'=>true],static fn()=>true)===[],
    'Expired enchantment leaves no floating copy');

$tied=gearFixture();$state=domainsToApplicationState($tied->domains,$tied->revision);
$recipient=$tied->payload('token:scene-one:token-player');
foreach (['first','second'] as $index=>$id) {
    $picked=requireEnchantedWeapon($state,$recipient,static fn(int $count): int => $count===2?$index:-1);
    specialCheck($picked['enchantedItemId']===$id,'Only the tie is sent to the random selector');
}
$state['items']['instances'][0]['equipment']['formula']='1d2*1d2';
$state['items']['instances'][1]['equipment']['formula']='1d4';
$noDraw=static function (): never {throw new RuntimeException('A strictly better weapon does not require a random draw');};
specialCheck(requireEnchantedWeapon($state,$recipient,$noDraw)['enchantedItemId']==='second','Native mean respects independent multiplied dice');
$state['items']['equipmentLoadouts']['character-player']['activeSetId']='';
$state['items']['equipmentLoadouts']['character-player']['equippedItemIds']=['first'];
specialCheck(requireEnchantedWeapon($state,$recipient,$noDraw)['enchantedItemId']==='first','Unequipped better weapon cannot win');

$resolveGear=static fn($db,$p,$decision)=>runCommand($db,'ability.resolve',['requestId'=>'gear-validation-'.randomToken(20),'validationId'=>$p['validation']['id'],'decision'=>$decision,'confirmed'=>true],true,'account-gm');
[$db,$p]=pendingGearValidation();specialCheck(gearCommand($db,'item.transfer',['itemId'=>'first','expectedItemRevision'=>1,'targetCharacterId'=>'unit_token-monster'],true)->status===200,'Pending enchantment weapon transfer');
$r=$resolveGear($db,$p,'approve');specialCheck($r->status===200,'Transferred pending enchantment validates: '.json_encode($r->body));$effect=$db->payload('activity')['attackEnhancements'][0];
specialCheck($effect['holder']==='token:token-monster'&&$effect['targetTokenId']==='token-monster'&&$effect['remainingTurns']===5,'Current owner and clock without resetting duration');
[$db,$p]=pendingGearValidation();specialCheck(gearCommand($db,'item.destroy',['itemId'=>'first','expectedItemRevision'=>1],true)->status===200,'Pending weapon destroyed');$before=$db->payload('character:character-player');
$r=$resolveGear($db,$p,'approve');specialCheck($r->status===409&&($db->payload('activity')['attackEnhancements']??[])===[],'Destroyed weapon refuses orphan enchantment');specialCheck($db->payload('character:character-player')===$before,'Refused approval does not change resources');
$r=$resolveGear($db,$p,'reject');specialCheck($r->status===200&&$db->payload('character:character-player')['resources']['mana']==100,'Pending enchantment remains refundable');
[$db,$p]=pendingGearValidation(false);gearCommand($db,'item.destroy',['itemId'=>'first','expectedItemRevision'=>1],true);
$r=$resolveGear($db,$p,'approve');specialCheck($r->status===200&&!$r->body['castSucceeded'],'Critical failure confirmation needs no missing weapon');specialCheck(($db->payload('activity')['attackEnhancements']??[])===[]&&$db->payload('character:character-player')['resources']['mana']==80,'No buff and single attempt cost after failed cast');

echo json_encode(['ok'=>true,'checks'=>$specialChecks]).PHP_EOL;
