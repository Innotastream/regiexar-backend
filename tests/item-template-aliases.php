<?php
declare(strict_types=1);
require_once __DIR__.'/../api/v1/dynamic-items.php';
$checks=0;
function poisonCheck(bool $value,string $message):void{global $checks;if(!$value)throw new RuntimeException($message);$checks++;}
function poisonFixture():array{
 $active=['version'=>1,'authority'=>'gm','ingredientTag'=>'poison-vial','useLabel'=>'Utiliser · arbitrage MJ','effects'=>[['kind'=>'message','text'=>'Fiole de poison','theme'=>'poison','durationMs'=>1500]]];
 return ['version'=>1,'templates'=>[
  ['id'=>APPLICATION_POISON_ALIAS_ID,'name'=>'Poison rudimentaire','kind'=>'object','description'=>'','image'=>'','active'=>$active],
  ['id'=>APPLICATION_POISON_TEMPLATE_ID,'name'=>'Fiole de poison mortel','kind'=>'object','description'=>'','image'=>'/assets/item-art/poison-mortel.png','potionColor'=>'#83e31d','active'=>$active]
 ],'instances'=>array_map(static fn($kind,$i)=>['id'=>'copy-'.$kind,'templateId'=>APPLICATION_POISON_ALIAS_ID,'revision'=>$i+3,'location'=>match($kind){'inventory'=>['kind'=>$kind,'characterId'=>'owner'],'ground'=>['kind'=>$kind,'sceneId'=>'scene','layerId'=>'upper','x'=>12,'y'=>25],'consumed'=>['kind'=>$kind,'characterId'=>'owner'],default=>['kind'=>$kind]}],['inventory','ground','consumed','destroyed'],[0,1,2,3]),
 'inventoryCatalog'=>['owner'=>[APPLICATION_POISON_ALIAS_ID,APPLICATION_POISON_TEMPLATE_ID]],
 'favorites'=>[['accountId'=>'player','unitId'=>'owner','templateId'=>APPLICATION_POISON_ALIAS_ID],['accountId'=>'player','unitId'=>'owner','templateId'=>APPLICATION_POISON_TEMPLATE_ID]],'pendingUses'=>[]];
}
$source=poisonFixture();$before=$source;$merged=mergeKnownItemTemplateAliases($source);
poisonCheck($source===$before,'Source untouched');poisonCheck($merged['templates']===[$source['templates'][1]],'Canonical model untouched');
poisonCheck(count($merged['instances'])===count($source['instances']),'No copy lost or created');
foreach($source['instances']as$i=>$copy){$copy['templateId']=APPLICATION_POISON_TEMPLATE_ID;poisonCheck($merged['instances'][$i]===$copy,'Identity, revision and location preserved');}
poisonCheck($merged['inventoryCatalog']['owner']===[APPLICATION_POISON_TEMPLATE_ID],'Catalog aliases deduplicated');
poisonCheck(count($merged['favorites'])===1,'Favorites merged only for the same owner/unit');
poisonCheck(mergeKnownItemTemplateAliases($merged)===$merged,'Idempotent merge');
$normalized=normalizeItemStore($source);poisonCheck(count($normalized['templates'])===1&&count($normalized['instances'])===4,'Production normalizer applies merge');
poisonCheck(normalizeItemStore($normalized)===$normalized,'Production normalization idempotent');
$custom=poisonFixture();$custom['templates'][1]['image']='/media/owner-art';poisonCheck(mergeKnownItemTemplateAliases($custom)['templates'][0]['image']==='/media/owner-art','Canonical custom artwork preserved');
foreach(['name','image','description','size','active','permission','stock','canonical','pending','missing','duplicate','schema']as$guard){
 $value=poisonFixture();
 switch($guard){
  case 'name':$value['templates'][0]['name']='Poison personnel';break;
  case 'image':$value['templates'][0]['image']='/media/custom';break;
  case 'description':$value['templates'][0]['description']='Effet personnel';break;
  case 'size':$value['templates'][0]['size']=41;break;
  case 'active':$value['templates'][0]['active']['effects'][0]['durationMs']=2200;break;
  case 'permission':$value['templates'][0]['permissions']=['destroy'=>true];break;
  case 'stock':$value['templates'][0]['stockBindings']=[['characterId'=>'owner','abilityId'=>'ability']];break;
  case 'canonical':$value['templates'][1]['active']['authority']='owner';break;
  case 'pending':$value['pendingUses']=[['itemId'=>'copy-inventory']];break;
  case 'missing':array_pop($value['templates']);break;
  case 'duplicate':$value['templates'][]=$value['templates'][0];break;
  case 'schema':$value['version']=2;break;
 }
 poisonCheck(mergeKnownItemTemplateAliases($value)===$value,'Guard preserved: '.$guard);
}

function elementalStockFixture():array
{
    $ability=XAR_ELEMENTAL_BREATH_ABILITY_ID;
    return ['version'=>1,'templates'=>[
        ['id'=>XAR_ELEMENTAL_POTION_ALIAS_ID,'name'=>'Potion infusée','kind'=>'object',
            'sourceAbilityId'=>$ability,'creatorCharacterId'=>'character-mania',
            'stockBindings'=>[['characterId'=>'unit_clone','abilityId'=>$ability]],
            'active'=>['version'=>1,'ingredientTag'=>'elemental-infusion','effects'=>[]]],
        ['id'=>XAR_ELEMENTAL_POTION_TEMPLATE_ID,'name'=>'Potion élémentaire','kind'=>'object',
            'image'=>'/media/potion-originale','description'=>'Valeur définie par le MJ.',
            'stockBindings'=>[['characterId'=>'unit_clone','abilityId'=>$ability],['characterId'=>'character-other','abilityId'=>'ability-other']]]
    ],'instances'=>[
        ['id'=>'elemental-clone','templateId'=>XAR_ELEMENTAL_POTION_ALIAS_ID,'revision'=>7,
            'location'=>['kind'=>'inventory','characterId'=>'unit_clone']],
        ['id'=>'elemental-main','templateId'=>XAR_ELEMENTAL_POTION_TEMPLATE_ID,'revision'=>3,
            'location'=>['kind'=>'inventory','characterId'=>'character-mania']]
    ],'inventoryCatalog'=>['unit_clone'=>[XAR_ELEMENTAL_POTION_ALIAS_ID,XAR_ELEMENTAL_POTION_TEMPLATE_ID]],'pendingUses'=>[]];
}

$original=elementalStockFixture();
$fixed=normalizeItemStore($original);
$target=$fixed['templates'][0]??[];
$expectedBindings=[...$original['templates'][1]['stockBindings'],['characterId'=>'character-mania','abilityId'=>XAR_ELEMENTAL_BREATH_ABILITY_ID]];
poisonCheck(count($fixed['templates'])===1 && ($target['id']??'')===XAR_ELEMENTAL_POTION_TEMPLATE_ID,
    'Fusion du modèle historique de Potion élémentaire avec liens du clone.');
poisonCheck($target['stockBindings']===$expectedBindings,'Liens existants préservés, clone dédupliqué et créatrice conservée.');
poisonCheck($target['image']==='/media/potion-originale' && $target['description']==='Valeur définie par le MJ.',
    'Illustration et description du modèle canonique préservées.');
$copies=$original['instances'];
$copies[0]['templateId']=XAR_ELEMENTAL_POTION_TEMPLATE_ID;
poisonCheck($fixed['instances']===$copies && $fixed['inventoryCatalog']['unit_clone']===[XAR_ELEMENTAL_POTION_TEMPLATE_ID],
    'Révision, propriétaire de chaque exemplaire, inventaire du clone et compteur inchangés.');
$withoutCopies=[...$fixed,'instances'=>[]];
$elementalAbility=['id'=>XAR_ELEMENTAL_BREATH_ABILITY_ID];
poisonCheck(readableLinkedStock($withoutCopies,['id'=>'unit_clone','abilities'=>[$elementalAbility]],XAR_ELEMENTAL_POTION_TEMPLATE_ID)
    && readableLinkedStock($withoutCopies,['id'=>'character-mania','abilities'=>[$elementalAbility]],XAR_ELEMENTAL_POTION_TEMPLATE_ID)
    && !readableLinkedStock($withoutCopies,['id'=>'unit_unrelated','abilities'=>[$elementalAbility]],XAR_ELEMENTAL_POTION_TEMPLATE_ID),
    'Le stock vide reste lisible par ses deux titulaires seulement.');
poisonCheck(normalizeItemStore($fixed)===$fixed,'Le retraitement du stock fusionné est idempotent.');

$custom=$original;
$custom['templates'][0]['stockBindings'][]=['characterId'=>'character-related','abilityId'=>'ability-unrelated'];
$retained=mergeKnownItemTemplateAliases($custom);
poisonCheck(count($retained['templates'])===2 && $retained['instances']===$custom['instances']
    && $retained['templates'][1]['stockBindings']===$custom['templates'][1]['stockBindings'],
    'Un lien d’une autre compétence bloque toute fusion ou copie partielle des liens.');

$busy=$original;
$busy['pendingUses']=[['itemId'=>'elemental-clone']];
$retained=mergeKnownItemTemplateAliases($busy);
poisonCheck(count($retained['templates'])===2 && $retained['instances']===$busy['instances']
    && $retained['templates'][1]['stockBindings']===$busy['templates'][1]['stockBindings'],
    'Une activation en attente bloque aussi la copie des liaisons.');

$saturated=$original;
$saturated['templates'][1]['stockBindings']=array_map(static fn(int $i):array=>[
    'characterId'=>'other-owner-'.$i,'abilityId'=>'ability-other'
],range(1,999));
$retained=mergeKnownItemTemplateAliases($saturated);
poisonCheck(count($retained['templates'])===2 && $retained['instances']===$saturated['instances']
    && $retained['templates'][1]['stockBindings']===$saturated['templates'][1]['stockBindings'],
    'La fusion au-delà de 1 000 liens conserve les deux modèles et leurs données.');
$saturated['templates'][0]['creatorCharacterId']='unit_clone';
$bounded=mergeKnownItemTemplateAliases($saturated);
poisonCheck(count($bounded['templates'])===1 && count($bounded['templates'][0]['stockBindings'])===1000,
    'Un doublon du créateur ne fait pas dépasser les 1 000 liens.');

echo "Alias de poison et potion élémentaire : $checks contrôles réussis.\n";
