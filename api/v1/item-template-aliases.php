<?php
declare(strict_types=1);
require_once __DIR__.'/potion-catalog.php';
require_once __DIR__.'/item-artwork.php';
// Owner-confirmed aliases only; instances keep identity, place and revision.
const APPLICATION_LARGE_HEALING_ALIAS_ID='v370-template-2c015b24b53f455626f889ee';
const APPLICATION_LARGE_HEALING_TEMPLATE_ID='item-template-23001d85-298d-414c-8be9-2405e7a288e5';
function applicationLargeHealingAliasId(mixed $id):mixed{return $id===APPLICATION_LARGE_HEALING_ALIAS_ID?APPLICATION_LARGE_HEALING_TEMPLATE_ID:$id;}
function applicationRecognizedLargeHealingAlias(array $template):bool{
    $permissions=['read'=>true,'pickup'=>true,'destroy'=>false,'transfer'=>true,'boundToCarrier'=>false];
    if(($template['id']??'')!==APPLICATION_LARGE_HEALING_ALIAS_ID||($template['name']??'')!=='Potion supérieure'||($template['kind']??'')!=='object'
        ||($template['description']??'')!=='Effet indiqué : 1d30 %. Type non précisé, à arbitrer par le MJ.'||!empty($template['image'])
        ||array_key_exists('size',$template)&&(!is_int($template['size'])&&!is_float($template['size'])||$template['size']!=40)||array_key_exists('category',$template)&&!in_array($template['category'],['usable','utility'],true)
        ||array_diff(array_keys($template),['id','name','kind','description','image','size','permissions','category']))return false;
    if(array_key_exists('permissions',$template)){if(!is_array($template['permissions']))return false;foreach($template['permissions']as$key=>$value)if(!array_key_exists($key,$permissions)||$permissions[$key]!==$value)return false;}
    return true;
}
function applicationRecognizedLargeHealingCanonical(array $template):bool{
    $active=$template['active']??null;$effects=$active['effects']??null;
    return ($template['id']??'')===APPLICATION_LARGE_HEALING_TEMPLATE_ID&&($template['name']??'')==='Potion de soin grande'&&($template['kind']??'')==='potion'
        &&(!array_key_exists('size',$template)||(is_int($template['size'])||is_float($template['size']))&&$template['size']==40)&&is_array($active)&&is_array($effects)&&count($effects)===1&&($effects[0]['kind']??'')==='heal-max-die'&&(is_int($effects[0]['percent']??null)||is_float($effects[0]['percent']??null))&&$effects[0]['percent']==50
        &&!array_diff(array_keys($active),['version','effects','useLabel','authority'])
        &&($template['potion']['hp']??0)===0&&($template['potion']['mana']??0)===0&&($template['potion']['fatigue']??0)===0;
}
const APPLICATION_POISON_ALIAS_ID='v370-template-8e0a02fe1713a545f9d1aba3';
const APPLICATION_POISON_TEMPLATE_ID='v370-template-fad0fbf7691b2b40a2a9a7dc';
const APPLICATION_POISON_DESCRIPTION='Inflige 1d20 dégâts de poison par tour pendant cinq tours.';
const XAR_ELEMENTAL_POTION_TEMPLATE_ID='item-template-036af6e5-51fd-421b-a7a0-21142bdb05ec';
const XAR_ELEMENTAL_POTION_ALIAS_ID='potion-infused-elemental';
const XAR_ELEMENTAL_POTION_CATALOG_ID='potion-catalog-elemental-component';
const XAR_ELEMENTAL_BREATH_ABILITY_ID='ability-mania-elemental-breath';
const XAR_ELEMENTAL_POTION_LEGACY_DESCRIPTION='Infusion alchimique permettant à Mania de libérer Souffle élémentaire. Un flacon est bu et consommé dès la tentative, avant le jet de Chance ; un échec critique ne le restitue pas. Le souffle permet de choisir Feu, Glace, Foudre ou Acide et inflige 10d6 à chaque unité dans son cône de portée Allonge. Les trois premiers éléments infligent des dégâts magiques, l’acide des dégâts physiques. Cette potion est un composant de compétence et ne se consomme pas séparément.';
function applicationRecognizedPoisonTemplate(array $template,bool $alias):bool{
    $permissions=['read'=>true,'pickup'=>true,'destroy'=>false,'transfer'=>true,'boundToCarrier'=>false];
    if(($template['id']??'')!==($alias?APPLICATION_POISON_ALIAS_ID:APPLICATION_POISON_TEMPLATE_ID)
        ||($template['name']??'')!==($alias?'Poison rudimentaire':'Fiole de poison mortel')||($template['kind']??'')!=='object'
        ||$alias&&array_key_exists('image',$template)&&$template['image']!==null&&$template['image']!==''
        ||!in_array($template['description']??'',['',APPLICATION_POISON_DESCRIPTION],true)||array_key_exists('size',$template)&&(!is_int($template['size'])&&!is_float($template['size'])||$template['size']!=40)
        ||array_key_exists('category',$template)&&!in_array($template['category'],['usable','utility'],true)
        ||array_diff(array_keys($template),['id','name','kind','description','image','size','permissions','category','active','potionColor'])
        ||$alias&&array_key_exists('potionColor',$template)&&$template['potionColor']!=='#83e31d')return false;
    if(array_key_exists('permissions',$template)){
        if(!is_array($template['permissions']))return false;
        foreach($template['permissions']as$key=>$value)if(!array_key_exists($key,$permissions)||$permissions[$key]!==$value)return false;
    }
    $active=$template['active']??null;$effects=$active['effects']??null;
    if (is_array($effects)) $effects=array_values(array_filter($effects,static function($effect):bool{
        if(!is_array($effect))return true;
        ksort($effect);
        return $effect!==['damageType'=>'poison','family'=>'poison','formula'=>'1d20','kind'=>'dot','label'=>'Poison','turns'=>5];
    }));
    $effect=is_array($effects)?($effects[0]??null):null;
    return is_array($active)&&($active['version']??null)===1&&($active['authority']??'')==='gm'
        &&in_array($active['useLabel']??'',['Utiliser · arbitrage MJ','Utiliser'],true)&&($active['ingredientTag']??'')==='poison-vial'
        &&!array_diff(array_keys($active),['version','effects','useLabel','authority','ingredientTag'])
        &&is_array($effects)&&count($effects)===1&&is_array($effect)&&($effect['kind']??'')==='message'
        &&($effect['text']??'')==='Fiole de poison'&&($effect['theme']??'')==='poison'&&($effect['durationMs']??null)===1500
        &&!array_diff(array_keys($effect),['kind','text','theme','durationMs']);
}
function applicationRemapKnownItemIds(mixed $ids,string $aliasId,string $targetId):mixed{
    if(!is_array($ids))return $ids;$result=[];$seen=[];
    foreach($ids as$id){$mapped=$id===$aliasId?$targetId:$id;if(!is_string($mapped)){$result[]=$mapped;continue;}if(array_key_exists($mapped,$seen)&&$seen[$mapped]!==$id)continue;$seen[$mapped]=$id;$result[]=$mapped;}
    return $result;
}
function applicationRemapLargeHealingIds(mixed $ids):mixed{
    return applicationRemapKnownItemIds($ids,APPLICATION_LARGE_HEALING_ALIAS_ID,APPLICATION_LARGE_HEALING_TEMPLATE_ID);
}
function applicationMergeKnownItemTemplateAlias(array $value,string $aliasId,string $targetId,callable $recognizeAlias,callable $recognizeTarget,bool $allowMissingAlias=false):array{
    $aliases=array_values(array_filter($value['templates'],static fn($t)=>is_array($t)&&($t['id']??'')===$aliasId));
    $targets=array_values(array_filter($value['templates'],static fn($t)=>is_array($t)&&($t['id']??'')===$targetId));
    if(count($aliases)>1||($aliases===[]&&!$allowMissingAlias)||($aliases!==[]&&!$recognizeAlias($aliases[0]))
        ||count($targets)!==1||!$recognizeTarget($targets[0]))return $value;
    $aliasItemIds=[];
    foreach($value['instances']as$item)if(is_array($item)&&(($item['templateId']??'')===$aliasId||($item['vesselContentTemplateId']??'')===$aliasId||($item['vesselRequest']['potionTemplateId']??'')===$aliasId))$aliasItemIds[$item['id']??'']=true;
    foreach(is_array($value['pendingUses']??null)?$value['pendingUses']:[]as$use){
        if(!is_array($use))continue;
        if(isset($aliasItemIds[$use['itemId']??''])||($use['templateId']??'')===$aliasId||($use['potionTemplateId']??'')===$aliasId)return $value;
        foreach(is_array($use['itemIds']??null)?$use['itemIds']:[]as$id)if(is_string($id)&&isset($aliasItemIds[$id]))return $value;
    }
    $value['templates']=array_values(array_filter($value['templates'],static fn($t)=>!is_array($t)||($t['id']??'')!==$aliasId));
    $value['instances']=array_map(static function($item)use($aliasId,$targetId){
        if(!is_array($item))return $item;
        if(($item['templateId']??null)===$aliasId)$item['templateId']=$targetId;
        if(($item['vesselContentTemplateId']??'')===$aliasId)$item['vesselContentTemplateId']=$targetId;
        if(is_array($item['vesselRequest']??null)&&($item['vesselRequest']['potionTemplateId']??'')===$aliasId)$item['vesselRequest']['potionTemplateId']=$targetId;
        return $item;
    },$value['instances']);
    if(is_array($value['inventoryCatalog']??null))foreach($value['inventoryCatalog']as$unit=>$ids)$value['inventoryCatalog'][$unit]=applicationRemapKnownItemIds($ids,$aliasId,$targetId);
    if(is_array($value['favorites']??null)){
        $favorites=[];$seen=[];
        foreach($value['favorites']as$entry){
            if(!is_array($entry)){$favorites[]=$entry;continue;}
            $original=$entry['templateId']??null;$mapped=$original===$aliasId?$targetId:$original;$key=json_encode([$entry['accountId']??null,$entry['unitId']??null,$mapped]);
            if(array_key_exists($key,$seen)&&$seen[$key]!==$original)continue;$seen[$key]=$original;
            if(array_key_exists('templateId',$entry))$entry['templateId']=$mapped;$favorites[]=$entry;
        }
        $value['favorites']=$favorites;
    }
    return $value;
}
function applicationElementalPotionText(mixed $value): mixed
{
    if (!is_string($value)) return $value;
    return preg_replace_callback('/(?<![\p{L}\p{N}])potion(s?)\s+(?:[eé]\p{M}*l[eé]\p{M}*mentaires?\s+)?infus[eé]\p{M}*e\1(?![\p{L}\p{N}])/iu',
        static fn (array $match): string => $match[1] === 's' || $match[1] === 'S' ? 'Potions élémentaires' : 'Potion élémentaire',
        $value) ?? $value;
}

function applicationElementalPotionItemDescription(array $template, mixed $description): mixed
{
    if ($description === XAR_ELEMENTAL_POTION_LEGACY_DESCRIPTION
        && (applicationRecognizedElementalPotionAlias($template) || applicationRecognizedElementalPotion($template))) {
        [$families] = applicationPotionCatalogueIndex();
        return $families['elemental-component'][0]['description'];
    }
    return applicationElementalPotionText($description);
}

function applicationElementalPotionStoreLabels(array $store): array
{
    $templates = [];
    foreach (is_array($store['templates'] ?? null) ? $store['templates'] : [] as $index => $template) {
        if (!is_array($template)) continue;
        if (is_string($template['id'] ?? null)) $templates[$template['id']] = $template;
        if (isset($template['name'])) $store['templates'][$index]['name'] = applicationElementalPotionText($template['name']);
        if (isset($template['description'])) {
            $store['templates'][$index]['description'] = applicationElementalPotionItemDescription($template, $template['description']);
        }
    }
    foreach (is_array($store['instances'] ?? null) ? $store['instances'] : [] as $index => $item) {
        if (!is_array($item)) continue;
        if (isset($item['name'])) $store['instances'][$index]['name'] = applicationElementalPotionText($item['name']);
        if (isset($item['description'])) {
            $model = $templates[is_string($item['templateId'] ?? null) ? $item['templateId'] : ''] ?? [];
            $store['instances'][$index]['description'] = applicationElementalPotionItemDescription($model, $item['description']);
        }
    }
    foreach (is_array($store['pendingUses'] ?? null) ? $store['pendingUses'] : [] as $index => $use) {
        if (is_array($use) && isset($use['name'])) {
            $store['pendingUses'][$index]['name'] = applicationElementalPotionText($use['name']);
        }
    }
    return $store;
}

function applicationRecognizedElementalPotionAlias(array $template):bool{
    $permissions=['read'=>true,'pickup'=>true,'destroy'=>false,'transfer'=>true,'boundToCarrier'=>false];
    if(isset($template['permissions'])){
        if(!is_array($template['permissions']))return false;
        foreach($template['permissions']as$key=>$value)if(!array_key_exists($key,$permissions)||$permissions[$key]!==$value)return false;
    }
    return ($template['id']??'')===XAR_ELEMENTAL_POTION_ALIAS_ID
        && is_string($template['name']??null) && itemNameKey(applicationElementalPotionText($template['name']))==='potion elementaire'
        && ($template['kind']??'')==='object'
        && empty($template['image']) && applicationElementalPotionAliasBindings($template)!==null
        && applicationRecognizedElementalPotionComponent($template,'elemental-infusion')
        && (!isset($template['size'])||(is_int($template['size'])||is_float($template['size']))&&$template['size']==40);
}
function applicationElementalPotionAliasBindings(array $template): ?array
{
    $bindings=array_key_exists('stockBindings',$template)?$template['stockBindings']:[];
    if (!is_array($bindings) || !array_is_list($bindings) || count($bindings)>1000) return null;
    foreach ($bindings as $binding) {
        if (!is_array($binding) || !itemId($binding['characterId']??null)
            || ($binding['abilityId']??'')!==XAR_ELEMENTAL_BREATH_ABILITY_ID) return null;
    }
    if (array_key_exists('sourceAbilityId',$template) && $template['sourceAbilityId']!==XAR_ELEMENTAL_BREATH_ABILITY_ID) return null;
    if (array_key_exists('creatorCharacterId',$template)) {
        if (!itemId($template['creatorCharacterId']??null) || ($template['sourceAbilityId']??'')!==XAR_ELEMENTAL_BREATH_ABILITY_ID) return null;
        $bindings[]=['characterId'=>$template['creatorCharacterId'],'abilityId'=>XAR_ELEMENTAL_BREATH_ABILITY_ID];
    }
    return $bindings;
}
function applicationMergeElementalPotionStockBindings(array $target, array $donor): ?array
{
    $bindings=array_key_exists('stockBindings',$target)?$target['stockBindings']:[];
    if (!is_array($bindings) || !array_is_list($bindings) || count($bindings)>1000) return null;
    $seen=[];
    foreach ($bindings as $binding) {
        if (!is_array($binding) || !itemId($binding['characterId']??null) || !itemId($binding['abilityId']??null)) return null;
        $seen[$binding['characterId'].':'.$binding['abilityId']]=true;
    }
    foreach ($donor as $binding) {
        $key=$binding['characterId'].':'.$binding['abilityId'];
        if (isset($seen[$key])) continue;
        if (count($bindings)>=1000) return null;
        $seen[$key]=true;
        $bindings[]=$binding;
    }
    return $bindings;
}
function applicationRecognizedElementalPotionComponent(array $template,string $ingredient):bool{
    $active=$template['active']??[];
    return empty($template['equipment']) && empty($template['potionVessel']) && empty($template['document']) && empty($template['maxHp'])
        && in_array($template['sourceAbilityId']??'',['',XAR_ELEMENTAL_BREATH_ABILITY_ID],true)
        && is_array($active) && in_array($active['ingredientTag']??'',['',$ingredient],true)
        && empty($active['effects']) && empty($active['trap']) && empty($active['targeting']) && empty($active['reusable']);
}
function applicationElementalPotionReference(mixed $id):mixed{
    return in_array($id,[XAR_ELEMENTAL_POTION_ALIAS_ID,XAR_ELEMENTAL_POTION_CATALOG_ID],true)?XAR_ELEMENTAL_POTION_TEMPLATE_ID:$id;
}
function applicationElementalPotionAbilityReference(array $ability):array{
    $itemId=$ability['itemRequirement']['templateId']??null;
    if(is_string($itemId)&&applicationElementalPotionReference($itemId)!==$itemId){
        $ability['itemRequirement']['templateId']=XAR_ELEMENTAL_POTION_TEMPLATE_ID;
    }
    foreach (['name','description'] as $field) if (isset($ability[$field])) {
        $ability[$field] = applicationElementalPotionText($ability[$field]);
    }
    return $ability;
}
function applicationRecognizedElementalPotion(array $template):bool{
    $potion=$template['potion']??[];
    return in_array($template['id']??'',[XAR_ELEMENTAL_POTION_TEMPLATE_ID,XAR_ELEMENTAL_POTION_CATALOG_ID],true)
        && is_string($template['name']??null) && itemNameKey(applicationElementalPotionText($template['name']))==='potion elementaire'
        && in_array($template['kind']??'',['object','potion'],true)
        && applicationRecognizedElementalPotionComponent($template,'elemental-potion')
        && is_array($potion) && empty($potion['hp']) && empty($potion['mana']) && empty($potion['fatigue']);
}
function applicationAbilityUsesElementalPotion(array $ability):bool{
    return ($ability['id']??'')===XAR_ELEMENTAL_BREATH_ABILITY_ID
        && ($ability['effect']??'damage')==='damage'
        && applicationElementalPotionReference($ability['itemRequirement']['templateId']??XAR_ELEMENTAL_POTION_TEMPLATE_ID)===XAR_ELEMENTAL_POTION_TEMPLATE_ID;
}
function applicationResolveElementalPotionAlias(array $value):array{
    if(($value['version']??1)!==1||!is_array($value['templates']??null)||!is_array($value['instances']??null))return $value;
    $named=[];
    foreach($value['templates']as$template)if(is_string($template['id']??null))$named[$template['id']]=$template;
    $alias=$named[XAR_ELEMENTAL_POTION_ALIAS_ID]??null;
    $target=null;
    foreach([XAR_ELEMENTAL_POTION_TEMPLATE_ID,XAR_ELEMENTAL_POTION_CATALOG_ID]as$id){
        if(isset($named[$id])&&applicationRecognizedElementalPotion($named[$id])){$target=$named[$id];break;}
    }
    $hasAliasReference=$alias!==null;
    $oldInstances=[];
    foreach($value['instances']as$index=>$item){
        if(($item['templateId']??'')===XAR_ELEMENTAL_POTION_ALIAS_ID)$oldInstances[$index]=true;
        if(($item['templateId']??'')===XAR_ELEMENTAL_POTION_ALIAS_ID||($item['vesselContentTemplateId']??'')===XAR_ELEMENTAL_POTION_ALIAS_ID
            ||($item['vesselRequest']['potionTemplateId']??'')===XAR_ELEMENTAL_POTION_ALIAS_ID){
            $hasAliasReference=true;
        }
    }
    foreach(is_array($value['inventoryCatalog']??null)?$value['inventoryCatalog']:[]as$ids){
        if(is_array($ids)&&in_array(XAR_ELEMENTAL_POTION_ALIAS_ID,$ids,true))$hasAliasReference=true;
    }
    foreach(is_array($value['favorites']??null)?$value['favorites']:[]as$favorite){
        if(($favorite['templateId']??'')===XAR_ELEMENTAL_POTION_ALIAS_ID)$hasAliasReference=true;
    }
    if($target===null&&!$hasAliasReference)return $value;
    [$families]=applicationPotionCatalogueIndex();
    $preset=$families['elemental-component'][0];
    $working=$value;
    if($hasAliasReference&&($alias===null||applicationRecognizedElementalPotionAlias($alias))
        &&($target!==null||!isset($named[XAR_ELEMENTAL_POTION_TEMPLATE_ID])&&($alias!==null||count($working['templates'])<200))){
        $targetId=$target['id']??XAR_ELEMENTAL_POTION_TEMPLATE_ID;
        $candidate=$working;
        if($target===null)$candidate['templates'][]=['id'=>$targetId,'name'=>$preset['names'][0],'kind'=>$preset['kind'],'description'=>$preset['description']];
        $merged=applicationMergeKnownItemTemplateAlias($candidate,XAR_ELEMENTAL_POTION_ALIAS_ID,$targetId,
            'applicationRecognizedElementalPotionAlias','applicationRecognizedElementalPotion',true);
        $donorBindings=applicationElementalPotionAliasBindings($alias??[]);
        $mergedBindings=$merged!==$candidate&&$donorBindings!==null
            ?applicationMergeElementalPotionStockBindings($target??[],$donorBindings):null;
        if($mergedBindings!==null){
            $working=$merged;
            if ($mergedBindings!==($target['stockBindings']??[])) {
                foreach ($working['templates'] as &$template) {
                    if (($template['id']??'')===$targetId) $template['stockBindings']=$mergedBindings;
                }
                unset($template);
            }
            foreach(array_keys($oldInstances)as$index){
                $name=$working['instances'][$index]['name']??'';
                if(is_string($name)&&itemNameKey(applicationElementalPotionText($name))==='potion elementaire')unset($working['instances'][$index]['name']);
                if(($working['instances'][$index]['description']??null)===XAR_ELEMENTAL_POTION_LEGACY_DESCRIPTION)unset($working['instances'][$index]['description']);
            }
        }
    }
    foreach($working['templates']as&$template){
        if(!is_array($template)||!applicationRecognizedElementalPotion($template))continue;
        $template['category']='ability';
        $template['active']=[...$preset['active'],...($template['active']??[]),'ingredientTag'=>'elemental-potion'];
        $template['potionCatalogRevision']??=1;
        if(empty($template['image'])){
            $image=bundledItemArtwork(['id'=>XAR_ELEMENTAL_POTION_TEMPLATE_ID,'name'=>$preset['names'][0],'kind'=>$preset['kind']]);
            if($image!=='')$template['image']=$image;
        }
    }
    unset($template);
    return $working;
}
function mergeKnownItemTemplateAliases(?array $value):?array{
    if($value===null||($value['version']??1)!==1||!is_array($value['templates']??null)||!is_array($value['instances']??null))return $value;
    $value=applicationMergeKnownItemTemplateAlias($value,APPLICATION_LARGE_HEALING_ALIAS_ID,APPLICATION_LARGE_HEALING_TEMPLATE_ID,'applicationRecognizedLargeHealingAlias','applicationRecognizedLargeHealingCanonical');
    $value=applicationMergeKnownItemTemplateAlias($value,APPLICATION_POISON_ALIAS_ID,APPLICATION_POISON_TEMPLATE_ID,
        static fn(array $t):bool=>applicationRecognizedPoisonTemplate($t,true),static fn(array $t):bool=>applicationRecognizedPoisonTemplate($t,false));
    return applicationResolveElementalPotionAlias($value);
}
