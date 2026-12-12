<?php
declare(strict_types=1);
require_once __DIR__.'/combat-range-policy.php';

function applicationSingleEnemyAttackFields(array $ability,array $targets,array $source,array $target,callable $controller):array {
    if(!isset($ability['singleEnemy']))return [];
    $enemies=array_values(array_filter($targets,static fn($token)=>$token['id']!==$source['id']&&($controller($token)!=='')!==($controller($source)!=='')));
    return count($enemies)===1&&$enemies[0]['id']===$target['id']?$ability['singleEnemy']:[];
}
function applicationTargetIgnoresRange(array $target):bool {
    return in_array('cible',onlineConditionKeys(normalizeOnlineConditions($target['conditions']??null,$target['condition']??'')),true);
}
function applicationWeaponReach(array $weapon):string {
    return in_array($weapon['reach']??'', ['melee','reach','ranged'],true)?$weapon['reach']:(!empty($weapon['projectile'])?'ranged':'melee');
}
function applicationWeaponAttackStatId(array $weapon): string
{
    if (applicationWeaponReach($weapon) === 'ranged') return 'character-stat-dexterity';
    return ($weapon['finesse'] ?? false) === true ? 'character-stat-agility' : 'character-stat-force';
}
function applicationWeaponRangeCells(array $weapon):int {
    return applicationSharedReachPolicy()[applicationWeaponReach($weapon)];
}
function applicationWeaponInRange(array $weapon,array $source,array $target,array $map):bool {
    $source=applicationTokenSpatialFootprint($source,$map);$target=applicationTokenSpatialFootprint($target,$map);
    return ($source['layerId']??'ground')===($target['layerId']??'ground') && (applicationTargetIgnoresRange($target)||dsDistance($source,$target,$map,true,true)<=applicationWeaponRangeCells($weapon)+1e-9);
}
function applicationAbilityRangeCells(array $ability,array $weapons=[],string $requested=''):float {
    if(is_numeric($ability['rangeCells']??null)&&$ability['rangeCells']>0)return (float)$ability['rangeCells'];
    if(in_array($ability['reach']??'', ['melee','reach','ranged'],true))return applicationWeaponRangeCells($ability);
    $usesWeapon=!empty($ability['useWeaponDamage']);
    foreach($ability['workflow']['steps']??[] as $step)if(in_array($step['type']??'',['attack-chain','allocated-attacks'],true)&&($step['damageMode']??'')!=='configured')$usesWeapon=true;
    $required=$ability['requiredWeaponAttackId']??'';$weapon=$required!==''?[]:($weapons[0]??[]);foreach($weapons as $entry)if(($entry['id']??'')===($required?:$requested))$weapon=$entry;
    return applicationWeaponRangeCells($usesWeapon?$weapon:['reach'=>'ranged']);
}
function applicationAbilityTargetInRange(array $ability,array $source,array $target,array $map,array $weapons=[],string $requested=''):bool {
    $source=applicationTokenSpatialFootprint($source,$map);$target=applicationTokenSpatialFootprint($target,$map);
    $reach = applicationSharedReachPolicy();
    $minimum = match ($ability['minimumReach'] ?? '') {'reach' => $reach['melee'], 'ranged' => $reach['reach'], default => 0};
    if($minimum&&dsDistance($source,$target,$map,true,true)<=$minimum+1e-9)return false;
    return ($source['id']??'')!==''&&($source['id']??'')===($target['id']??null)||($source['layerId']??'ground')===($target['layerId']??'ground')&&(applicationTargetIgnoresRange($target)||dsDistance($source,$target,$map,true,true)<=applicationAbilityRangeCells($ability,$weapons,$requested)+1e-9);
}
function applicationWeaponTargetCount(array $weapon):int {
    return is_numeric($weapon['targetCount']??null)?max(1,min(20,(int)$weapon['targetCount'])):1;
}
function applicationWeaponTargetIds(array $weapon,string $primary,mixed $requested=null,bool $singleTarget=false):array {
    $ids=$requested??[$primary];
    if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>($singleTarget?1:applicationWeaponTargetCount($weapon))||($ids[0]??null)!==$primary)
        throw new RuntimeException('Choisissez des cibles distinctes dans la limite prévue par cette arme.',400);
    $seen=[];foreach($ids as $id){if(!is_string($id)||preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$id)!==1||isset($seen[$id]))throw new RuntimeException('Choisissez des cibles distinctes dans la limite prévue par cette arme.',400);$seen[$id]=true;}
    return $ids;
}
function applicationUsableAbilityWeapons(array $ability,array $weapons,?array $equippedWeapons=null):array {
    if(empty($ability['equippedWeaponOnly']))return $weapons;
    $ids=[];foreach($equippedWeapons??$weapons as $w)if(empty($w['naturalWeapon']))foreach($w['equipmentItemIds']??[]as$id)if(!in_array($id,$ids,true))$ids[]=$id;
    $rows=array_values(array_filter($weapons,static fn($w)=>empty($w['naturalWeapon'])&&count($w['equipmentItemIds']??[])===1&&in_array($w['equipmentItemIds'][0],$ids,true)));
    usort($rows,static fn($a,$b)=>array_search($a['equipmentItemIds'][0],$ids,true)<=>array_search($b['equipmentItemIds'][0],$ids,true));return $rows;
}
function applicationSimpleWeaponDamage(array $ability,array $weapons,string $requested='',?array $equippedWeapons=null):array {
    $weapons=applicationUsableAbilityWeapons($ability,$weapons,$equippedWeapons);
    if(!empty($ability['equippedWeaponOnly'])&&($weapons===[]||$requested!==''&&!in_array($requested,array_column($weapons,'id'),true)))throw new RuntimeException('Cette compétence exige une arme équipée en main, hors armes naturelles.',400);
    $required=$ability['requiredWeaponAttackId']??'';if($required!==''&&$requested!==''&&$requested!==$required)throw new RuntimeException('Cette compétence utilise uniquement l’arme configurée.',400);
    $id=$required?:($requested!==''?$requested:(!empty($ability['mainWeaponOnly'])?($weapons[0]['id']??''):''));$weapon=null;
    foreach($weapons as $entry)if($entry['id']===$id){$weapon=$entry;break;}
    if(empty($weapon['formula']))throw new RuntimeException('Choisissez une arme de votre fiche pour cette compétence.',400);
    if(!empty($ability['mainWeaponOnly'])&&$weapon['id']!==($weapons[0]['id']??''))throw new RuntimeException('Cette compétence utilise uniquement l’arme principale.',400);
    $multiplier=$ability['weaponDamageMultiplier']??1;if(!is_int($multiplier)||$multiplier<1||$multiplier>10)throw new RuntimeException('Le multiplicateur des dégâts d’arme doit être compris entre 1 et 10.',400);
    $parts=array_map(static fn($part)=>[...$part,'formula'=>!empty($ability['maximumWeaponDamage'])?(string)applicationMaximumFormula($part['formula']):$part['formula']],$weapon['damageComponents']??[applicationSimpleDamageComponent($weapon['damageType'],$weapon['formula'],applicationDamageElement($weapon['damageElement']??null))]);
    $parts=array_map(static fn($part)=>[...$part,'formula'=>implode('+',array_fill(0,$multiplier,$part['formula']))],$parts);
    if(($ability['weaponDamageMode']??'')==='add')$parts=[...$parts,...(applicationDamageComponents($ability['damageComponents']??[])?:[applicationSimpleDamageComponent($ability['damageType']??'physical',$ability['formula']??'1d6',applicationDamageElement($ability['damageElement']??null))])];
    $merged=[];foreach($parts as $part){$key=applicationDamageComponentKey($part);$merged[$key]=isset($merged[$key])?[...$merged[$key],'formula'=>applicationCombinedDamageFormula([$merged[$key],$part])]:$part;}
    $parts=array_values($merged);if(!validApplicationAbilityFormula(applicationCombinedDamageFormula($parts)))throw new RuntimeException('Les dégâts multipliés dépassent les limites de la formule.',400);return ['selectedWeapon'=>$weapon,'damageComponents'=>$parts,'damageFormula'=>applicationCombinedDamageFormula($parts),'damageType'=>$weapon['damageType']];
}

function applicationAbilityWeaponTargeting(array $ability,array $weapon):?array {
 return ($ability['useWeaponDamage']??false)===true&&($ability['useWeaponTargetCount']??false)===true&&$weapon!==[]?[...$weapon,'targetCount'=>applicationWeaponTargetCount($weapon)]:null;
}
