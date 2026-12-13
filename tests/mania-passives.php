<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);require __DIR__.'/tactical-special-effects.php';
$presets=applicationConfiguredPassiveAbilities(['id'=>'character-amxWfdDZFvFZjLzT']);
function passiveNativeCommand(MemoryConnection $db,string $command,array $args,bool $gm=true):TestResponse{return runCommand($db,$command,['requestId'=>'passive-'.randomToken(18),'sceneId'=>'scene-one','characterId'=>'character-player','tokenId'=>'token-player',...$args],$gm,$gm?'account-gm':'account-player');}
function passiveNativeSource(MemoryConnection $db,array $passives):void{$c=$db->payload('character:character-player');$c['passiveAbilities']=$passives;$db->put('character:character-player',$c);$db->put('token:scene-one:token-player',synchronizeOnlineCharacterToken($db->payload('token:scene-one:token-player'),$c));}
function passiveNativePoisonFixture(array $passives,string $name):array
{
    $db=specialFixture();
    passiveNativeSource($db,$passives);
    $template=['id'=>'native-resistance-test','name'=>$name,'kind'=>'potion','active'=>['version'=>1,'effects'=>[
        ['kind'=>'damage','components'=>[['type'=>'ignore','formula'=>'40']]],
        ['kind'=>'dot','label'=>'Poison de recette','family'=>'poison','formula'=>'40','damageType'=>'ignore','turns'=>3],
    ]]];
    specialCheck(passiveNativeCommand($db,'item.template.create',['template'=>$template])->status===200,'Native potion template');
    specialCheck(passiveNativeCommand($db,'item.spawn',['templateId'=>$template['id'],'itemId'=>'native-bottle',
        'location'=>['kind'=>'inventory','characterId'=>'character-player']])->status===200,'Native potion inventory');
    $args=['requestId'=>'passive-once-'.randomToken(18),'itemId'=>'native-bottle','expectedItemRevision'=>1];
    $result=passiveNativeCommand($db,'item.consume',$args,false);
    specialCheck($result->status===200,'Real potion consumption: '.json_encode($result->body));
    specialCheck($db->payload('character:character-player')['resources']['hp']===70,'Forty ignore-armour potion damage becomes thirty');
    $dots=array_values(array_filter($db->payload('activity')['damageOverTime'],static fn($dot)=>($dot['family']??'')==='poison'));
    specialCheck(count($dots)===1,'The potion applies exactly one poison effect.');
    return [$db,$args,$dots[0]];
}

[$db,$args,$dot]=passiveNativePoisonFixture($presets,'Potion de poison');
specialCheck($dot['remainingTurns']===4&&$dot['formula']==='1d20'&&$dot['sourceItemKind']==='potion','The new five-turn poison potion loses only one turn on Mania');
[,,$custom]=passiveNativePoisonFixture($presets,'Préparation fictive');
specialCheck($custom['remainingTurns']===2&&$custom['formula']==='40'&&$custom['sourceItemKind']==='potion',
    'A custom poison keeps the MJ formula and loses exactly one turn on Mania');
specialCheck(!empty(passiveNativeCommand($db,'item.consume',$args,false)->body['deduplicated']),'Native receipt does not consume twice');specialCheck($db->payload('character:character-player')['resources']['hp']===70,'Native receipt leaves HP untouched');
$records=applicationDomainRecords($db,['activity','token:scene-one:token-player','character:character-player']);$pending=[];
$target=$db->payload('token:scene-one:token-player');$summary=onlineTypedDamageSummary(40,$target,'poison');
$health=applyOnlineAttackDamage($db,$records,$pending,'token:scene-one:token-player',$target,$summary['finalDamage'],false,$summary);
specialCheck($health['appliedDamage']===30&&$summary['elementalResistancePercent']===25&&empty($health['passivePreventedDamage']),'Poison loses 25% to its resistance, without a second potion reduction');specialCheck($pending['character:character-player']['payload']['resources']['hp']===40,'Poison resistance queues the correct durable HP');
$db=specialFixture();passiveNativeSource($db,$presets);$c=$db->payload('character:character-player');$c['abilities']=[['id'=>'native-infusion','name'=>'Infusion de recette','effect'=>'damage','formula'=>'10','damageType'=>'ignore','castingStatId'=>'','manaCost'=>0,'fatigueCost'=>0,'cooldownRounds'=>0,'restRecharge'=>'none','reusableInTurn'=>true,'infusion'=>['version'=>1,'enabled'=>true,'ratio'=>1,'minimumMana'=>0,'refundOnMiss'=>true]]];$db->put('character:character-player',$c);
$result=passiveNativeCommand($db,'token.attack',['sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','attackKind'=>'ability','attackId'=>'native-infusion','infusionMana'=>3,'opposed'=>false]);specialCheck($result->status===200,'Native infused attack: '.json_encode($result->body));
specialCheck($db->payload('token:scene-one:token-monster')['hp']===484,'Native infusion adds six damage to ten base damage');specialCheck($db->payload('character:character-player')['resources']['mana']===97,'Native infusion still spends three mana');specialCheck($db->payload('character:character-player')['fatigue']['current']===1,'Hyperactive remains charged only once');
$db=specialFixture();$c=$db->payload('character:character-player');$c['stats']['force']=55;$c['abilities']=[['id'=>'native-distance','name'=>'Tir de recette','effect'=>'damage','formula'=>'10','damageType'=>'ignore','castingStatId'=>'character-stat-force','projectile'=>true,'rangeCells'=>15,'manaCost'=>0,'fatigueCost'=>0,'cooldownRounds'=>0,'restRecharge'=>'none','reusableInTurn'=>true]];$db->put('character:character-player',$c);$target=$db->payload('token:scene-one:token-monster');$target['passiveAbilities']=array_values(array_filter($presets,static fn($p)=>$p['kind']==='ranged-target-evasion'));$db->put('token:scene-one:token-monster',$target);
$result=passiveNativeCommand($db,'token.attack',['sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','attackKind'=>'ability','attackId'=>'native-distance','statId'=>'character-stat-force','opposed'=>false]);specialCheck($result->status===200,'Native ranged attack: '.json_encode($result->body));$receipt=$db->payload('activity')['attackReceipts'][0]['attack'];specialCheck($receipt['hit']['outcome']['modifier']===-10,'Native target passive lowers attacker threshold by ten');specialCheck($db->payload('character:character-player')['stats']['force']===55,'No edit to attacker base statistic');
echo json_encode(['ok'=>true,'checks'=>$specialChecks,'productionAccess'=>false],JSON_THROW_ON_ERROR)."\n";
