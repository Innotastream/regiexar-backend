<?php
declare(strict_types=1);
const XAR_KEYRIE_METAMORPHOSIS = 'ability-a8b354c7-87d2-41c9-83a8-25dd6de77e40';
const XAR_LEGACY_BIRD_ASSET = '/assets/token-forms/keyrie-buzzard-v1.png';
const XAR_ANIMAL_SIZE_REDUCTION = 10;

function applicationCosmeticForms(): array {
    static $forms = null;
    if ($forms === null) {
        foreach ([
            'keyrie-buzzard' => ['Oiseau', '/assets/token-forms/keyrie-buzzard-v2.png'],
            'keyrie-rat' => ['Rat', '/assets/token-forms/keyrie-rat-v1.png'],
            'keyrie-cat' => ['Chat', '/assets/token-forms/keyrie-cat-v1.png'],
        ] as $id => [$name, $asset]) {
            $forms[$id] = ['id' => $id, 'name' => $name, 'asset' => $asset, 'abilityId' => XAR_KEYRIE_METAMORPHOSIS,
                'label' => 'Transformation en animal · '.$name, 'returnCondition' => 'Nausée'];
        }
    }
    return $forms;
}
function applicationCosmeticFormAsset(mixed $value):bool {
    if ($value === XAR_LEGACY_BIRD_ASSET) return true;
    foreach(applicationCosmeticForms() as $form)if($form['asset']===$value)return true;
    return false;
}
function applicationMetamorphosisReturnConditions():array{return [XAR_KEYRIE_METAMORPHOSIS=>'Nausée'];}
function applicationMetamorphosisReturnCondition(array $transformation,array $characters):string{
 $conditions=applicationMetamorphosisReturnConditions();if(in_array($transformation['returnCondition']??null,array_values($conditions),true))return $transformation['returnCondition'];
 foreach($characters as $base)if($base['id']===($transformation['baseCharacterId']??''))foreach($base['abilities']??[] as $ability)if(($ability['formCharacterId']??'')===($transformation['formCharacterId']??'')&&isset($conditions[$ability['id']]))return $conditions[$ability['id']];return '';
}
function applicationAddArbitratedCondition(array &$entity,string $label):array{
 $entries=function_exists('normalizeOnlineConditions')?normalizeOnlineConditions($entity['conditions']??null,$entity['condition']??''):($entity['conditions']??$entity['condition']??[]);
 if(!is_array($entries))$entries=preg_split('/[,;\n]/u',(string)$entries);$entries[]=$label;
 $entity['conditions']=function_exists('normalizeOnlineConditions')?normalizeOnlineConditions($entries):array_values(array_unique($entries));return $entity['conditions'];
}
function applicationCosmeticAppearance(array $token):?array{
 $a=$token['appearanceState']??[];
 return !empty($a['active'])&&isset(applicationCosmeticForms()[$a['presetId']??''])&&($a['boundCharacterId']??'')===($token['characterId']??'')?$a:null;
}
function applicationCosmeticFormImage(array $token,mixed $base):mixed{
 $a=$token['appearanceState']??[];return applicationCosmeticAppearance($token)!==null?applicationCosmeticForms()[$a['presetId']]['asset']:$base;
}
function applicationCosmeticNormalSize(array $token): int|float {
    $size = applicationCosmeticAppearance($token)['baseSize'] ?? $token['size'] ?? 40;
    return is_numeric($size) && is_finite((float)$size) && $size > 0 ? $size + 0 : 40;
}

function applicationResizeCosmeticForm(array $token, int|float $normalSize): array {
    $appearance = applicationCosmeticAppearance($token);
    $token['size'] = $appearance === null ? $normalSize : max(10, $normalSize - XAR_ANIMAL_SIZE_REDUCTION);
    if ($appearance !== null) $token['appearanceState']['baseSize'] = $normalSize;
    return $token;
}

function applicationPreserveCosmeticResize(array $token, array $previous, mixed $requestedAppearance): array {
    $appearance = applicationCosmeticAppearance($previous);
    if ($appearance === null) return $token;
    if (applicationCosmeticAppearance($token) === null) {
        applicationReleaseCosmeticForm($token, $token, false);
        return $token;
    }
    if (!is_numeric($token['size'] ?? null)) return $token;
    $requestedAppearance = is_array($requestedAppearance) ? $requestedAppearance : [];
    $base = $requestedAppearance['baseSize'] ?? null;
    if (($requestedAppearance['id'] ?? null) === $appearance['id'] && (is_int($base) || is_float($base)) && $base >= 10
        && $base <= XAR_UNIT_SIZE_MAXIMUM
        && $token['size'] == max(10, $base - XAR_ANIMAL_SIZE_REDUCTION)) {
        return applicationResizeCosmeticForm($token, $base);
    }
    return $token['size'] != ($previous['size'] ?? null)
        ? applicationResizeCosmeticForm($token, min(XAR_UNIT_SIZE_MAXIMUM, $token['size'] + XAR_ANIMAL_SIZE_REDUCTION)) : $token;
}
function applicationReleaseCosmeticForm(array &$token,array &$owner,bool $condition=true):bool{
 $a=$token['appearanceState']??[];$form=applicationCosmeticForms()[$a['presetId']??'']??null;if(empty($a['active'])||$form===null)return false;
 $token['appearanceState']['active']=false;
 if (is_int($a['baseSize'] ?? null) || is_float($a['baseSize'] ?? null)) $token['size'] = $a['baseSize'];
 $token['image']=($owner['unitKind']??'')==='token'||($owner['id']??'')===($token['id']??'')?($a['baseImage']??null):($owner['portrait']??$owner['image']??null);
 if($condition&&!empty($form['returnCondition'])){
  applicationAddArbitratedCondition($owner,$form['returnCondition']);
  $token['conditions']=$owner['conditions'];$token['condition']=implode(', ',$owner['conditions']);
 }
 return true;
}
function applicationChangeCosmeticForm(array &$token,array &$owner,?array $ability,array $args,string $id):array{
 $formId = $args['formId'] ?? null;
 $form = is_string($formId) ? (applicationCosmeticForms()[$formId] ?? null) : null;
 if($form===null||!is_bool($args['active']??null))throw new RuntimeException('Cette apparence n’est pas disponible.',409);
 $active=applicationCosmeticAppearance($token);
 if(($args['expectedAppearanceId']??'')!==($active['id']??''))throw new RuntimeException('L’apparence du pion a changé. Rouvrez ses actions.',409);
 if($args['active']){
  if($form['abilityId']!==($ability['id']??''))throw new RuntimeException('Cette capacité ne propose pas cette apparence.',409);
  if(!empty($token['transformation']['active']))throw new RuntimeException('Reprenez votre forme normale avant de choisir cette apparence.',409);
  if(!empty($token['appearanceState']['active']))throw new RuntimeException('Reprenez votre forme normale avant de choisir cette apparence.',409);
  $normalSize = applicationCosmeticNormalSize($token);
  $token['appearanceState']=['version'=>1,'id'=>$id,'abilityId'=>$ability['id'],'label'=>$form['label'],'active'=>true,'presetId'=>$form['id'],'boundCharacterId'=>$token['characterId']??'','baseImage'=>$token['image']??null,'image'=>$form['asset']];
  $token = applicationResizeCosmeticForm($token, $normalSize);
  $token['image']=$form['asset'];
 }else{
  if($active===null||$active['presetId']!==$form['id'])throw new RuntimeException('Cette apparence a déjà été retirée.',409);
  applicationReleaseCosmeticForm($token,$owner);
 }
 return ['appearanceChanged'=>true,'active'=>$args['active'],'formId'=>$form['id'],...(!$args['active']?['condition'=>$form['returnCondition']]:[]),'free'=>true];
}
function applicationCosmeticOwnerIndex(array $state,array $owner):int{foreach($state['characters']??[] as $index=>$entry)if($entry['id']===$owner['id'])return $index;return -1;}
