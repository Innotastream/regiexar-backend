<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);
require __DIR__.'/tactical-special-effects.php';
$specialChecks=0;

function ingestionCommand(MemoryConnection $db,string $command,array $args,bool $gm=false,string $account='account-player'):TestResponse
{
    return runCommand($db,$command,[
        'requestId'=>'ingestion-'.randomToken(18),'sceneId'=>'scene-one',
        'characterId'=>'character-player','tokenId'=>'token-player',...$args
    ],$gm,$gm?'account-gm':$account);
}

function ingestionFixture(string $name,array $active,string $kind='potion'):MemoryConnection
{
    $db=specialFixture();
    $template=['id'=>'ingestion-fixture','name'=>$name,'kind'=>$kind,
        'active'=>['version'=>1,'authority'=>'owner',...$active]];
    $result=ingestionCommand($db,'item.template.create',['template'=>$template],true);
    specialCheck($result->status===200,'MJ creates the model: '.json_encode($result->body,JSON_UNESCAPED_UNICODE));
    specialCheck(ingestionCommand($db,'item.spawn',['templateId'=>$template['id'],'itemId'=>'copy',
        'location'=>['kind'=>'inventory','characterId'=>'character-player']],true)->status===200,'MJ gives one dose.');
    return $db;
}

$poison=['kind'=>'dot','label'=>'Poison fictif','family'=>'poison','damageType'=>'poison','formula'=>'1d6','turns'=>3];
$fire=['kind'=>'damage','components'=>[['type'=>'fire','formula'=>'7']]];
$zone=['kind'=>'arbitration-zone','label'=>'Vapeurs','turns'=>2,'color'=>'#a1903d'];
$area=['mode'=>'area','origin'=>'point','rangeCells'=>15,'radiusCells'=>2];
$attack=['useLabel'=>'Lancer','targeting'=>$area,'effects'=>[$fire,$zone,$poison]];
$args=['itemId'=>'copy','expectedItemRevision'=>1];

$db=ingestionFixture('Potion de poison majeur',$attack);
$initial=$db->payload('character:character-player')['resources']['hp'];
$oldToken=$db->payload('token:scene-one:token-monster');
$before=$db->domains;
foreach ([
    ['drink'=>'oui'],
    ['drink'=>true,'targetTokenId'=>'token-monster'],
    ['drink'=>true,'targetPoint'=>['x'=>50,'y'=>50]],
    ['drink'=>true,'opposed'=>true],
] as $invalid) {
    specialCheck(ingestionCommand($db,'item.consume',[...$args,...$invalid])->status===400
        && $db->domains===$before,'Invalid drink arguments never use the dose.');
}
specialCheck(ingestionCommand($db,'item.consume',[...$args,'drink'=>true,'tokenId'=>'token-monster'])->status===409
    && $db->domains===$before,'The selected pawn must actually carry the inventory.');
specialCheck(ingestionCommand($db,'item.consume',[...$args,'drink'=>true],false,'account-other')->status===403
    && $db->domains===$before,'No account can drink from another inventory.');
$drink=[...$args,'drink'=>true,'requestId'=>'ingestion-poison-once'];
specialCheck(ingestionCommand($db,'item.consume',$drink)->status===200,'The player can drink a throwable poison.');
$activity=$db->payload('activity');
$dot=$activity['damageOverTime'][0]??[];
specialCheck(count($activity['damageOverTime']??[])===1 && ($dot['targetTokenId']??'')==='token-player'
    && ($dot['formula']??'')==='1d20' && ($dot['remainingTurns']??0)===5,
    'The familiar poison applies to the drinker alone: '.json_encode($activity['damageOverTime']??[],JSON_UNESCAPED_UNICODE));
specialCheck($db->payload('token:scene-one:token-monster')===$oldToken
    && $db->payload('character:character-player')['resources']['hp']===$initial
    && ($activity['attackEnhancements']??[])===[],'Drinking creates no area and does not apply the throwing damage.');
specialCheck($db->payload('items')['instances'][0]['location']['kind']==='consumed','Exactly one dose was consumed.');
specialCheck((ingestionCommand($db,'item.consume',$drink)->body['deduplicated']??false)
    && $db->payload('activity')===$activity,'A retried request never adds a second poison effect.');

$db=ingestionFixture('Potion de poison majeur',$attack);
$throw=ingestionCommand($db,'item.activate',[...$args,'targetPoint'=>['x'=>50,'y'=>50]]);
specialCheck($throw->status===200 && isset($throw->body['pendingUse']),'Throwing still opens the configured area defense.');
specialCheck(ingestionCommand($db,'item.consume',[...$args,'drink'=>true])->status===409
    && $db->payload('items')['instances'][0]['location']['kind']==='inventory','One pending throw cannot also be drunk.');
$beforeTarget=$db->payload('token:scene-one:token-monster')['hp'];
specialCheck(ingestionCommand($db,'item.defenses.select',['useId'=>$throw->body['pendingUse'],'targetTokenIds'=>[]],true)->status===200,
    'MJ resolves the thrown effects.');
$activity=$db->payload('activity');
specialCheck($db->payload('token:scene-one:token-monster')['hp']===$beforeTarget-7
    && in_array('arbitration-zone',array_column($activity['attackEnhancements'],'mode'),true)
    && in_array('token-monster',array_column($activity['damageOverTime'],'targetTokenId'),true),
    'Native throw preserves the unrelated damage, persistent zone and poison.');

$db=ingestionFixture('Fiole d’ingrédient',['authority'=>'gm','ingredientTag'=>'poison-vial','effects'=>[$poison]],'object');
specialCheck(ingestionCommand($db,'item.consume',[...$args,'drink'=>true])->status===403,'Only the MJ can arbitrate this vial.');
specialCheck(ingestionCommand($db,'item.consume',[...$args,'drink'=>true],true)->status===200,'The MJ can give the same poison to its porter.');

$coating=[...$poison,'timing'=>'on-hit','buffTurns'=>2,'trigger'=>'melee-weapon'];
$db=ingestionFixture('Enduit d’essai',['effects'=>[$coating]]);
specialCheck(ingestionCommand($db,'item.consume',[...$args,'drink'=>true])->status===400,'A weapon coating is not an ingested poison.');

$mixture=['kind'=>'damage','components'=>[['type'=>'poison','formula'=>'5'],['type'=>'fire','formula'=>'7']]];
$db=ingestionFixture('Mélange fictif',['effects'=>[$mixture],'targeting'=>['mode'=>'single','rangeCells'=>15]]);
$beforeHp=$db->payload('character:character-player')['resources']['hp'];
$used=ingestionCommand($db,'item.consume',[...$args,'drink'=>true]);
specialCheck($used->status===200 && ($used->body['damage']??0)===5
    && $db->payload('character:character-player')['resources']['hp']===$beforeHp-5,
    'A custom damage formula includes only its direct poison component when drunk.');

$db=ingestionFixture('Potion de poison majeur',$attack);
$vessel=['id'=>'v370-template-e8b39e7fd0dccc6b6add1b5f','name'=>'Fiole indestructible','kind'=>'object'];
specialCheck(ingestionCommand($db,'item.template.create',['template'=>$vessel],true)->status===200,'The indestructible vial stays compatible.');
specialCheck(ingestionCommand($db,'item.spawn',['templateId'=>$vessel['id'],'itemId'=>'vial',
    'location'=>['kind'=>'inventory','characterId'=>'character-player']],true)->status===200,'MJ gives the same vessel.');
$vial=['itemId'=>'vial','expectedItemRevision'=>1];
specialCheck(ingestionCommand($db,'item.vessel.request',[...$vial,'potionTemplateId'=>'ingestion-fixture'])->status===200,
    'The player requests the existing poison for their vessel.');
$request=$db->payload('items')['instances'][1]['vesselRequest'];
$vial['expectedItemRevision']=2;
specialCheck(ingestionCommand($db,'item.vessel.resolve',[...$vial,'vesselRequestId'=>$request['id'],'approve'=>true],true)->status===200,
    'MJ approves the contents.');
$vial['expectedItemRevision']=3;
specialCheck(ingestionCommand($db,'item.consume',[...$vial,'drink'=>true])->status===200,
    'The player drinks the poison from the vessel.');
$stock=$db->payload('items')['instances'];
specialCheck($stock[0]['location']['kind']==='inventory' && $stock[1]['id']==='vial'
    && $stock[1]['location']['kind']==='inventory' && !isset($stock[1]['vesselContentTemplateId']),
    'Only the approved contents were consumed; the original empty vessel remains.');

$db=specialFixture();
$quick=ingestionCommand($db,'item.quick.create',['name'=>'Fiole de poison de cuisine','templateId'=>'cooking-dish',
    'itemIds'=>['quick-copy'],'quantity'=>1]);
specialCheck($quick->status===200,'A mundane roleplay object with this name can still be recorded.');
$items=normalizeItemStore($db->payload('items'));
specialCheck(!isset($items['templates'][0]['active']),'An ordinary quick object gets no automatic poison effects.');
specialCheck(ingestionCommand($db,'item.consume',['itemId'=>'quick-copy','expectedItemRevision'=>1,'drink'=>true])->status===400,
    'A mundane quick object does not become an active potion.');

$db=ingestionFixture('Plat empoisonné',['useLabel'=>'Manger','effects'=>[$poison]],'object');
specialCheck(ingestionCommand($db,'item.consume',$args)->status===200,'The configured dish can be eaten by its owner.');
$dot=$db->payload('activity')['damageOverTime'][0]??[];
specialCheck(($dot['targetTokenId']??'')==='token-player' && ($dot['formula']??'')==='1d6' && ($dot['remainingTurns']??0)===3,
    'The dish keeps the damage and duration configured in the model.');

$sleep=['kind'=>'condition','rider'=>['version'=>1,'label'=>'Endormi','turns'=>3,'resistance'=>false,'blocksActions'=>true,'blocksMovement'=>true]];
$db=ingestionFixture('Somnifère',['useLabel'=>'Boire','effects'=>[$sleep]]);
specialCheck(ingestionCommand($db,'item.consume',$args)->status===200,'The sleeping draught can be drunk by its owner.');
$status=$db->payload('devices')['timedConditions'][0]??[];
specialCheck(($status['targetTokenId']??'')==='token-player' && ($status['label']??'')==='Endormi'
    && ($status['remainingTurns']??0)===3 && ($status['blocksActions']??false) && ($status['blocksMovement']??false),
    'The configured sleep condition targets the actual drinker.');

echo json_encode(['ok'=>true,'checks'=>$specialChecks,'productionAccess'=>false],JSON_THROW_ON_ERROR)."\n";
