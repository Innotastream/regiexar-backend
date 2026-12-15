<?php
declare(strict_types=1);
require_once __DIR__.'/passive-rules.php';
require_once __DIR__.'/prayer-reserve.php';
require_once __DIR__.'/effect-formula.php';
require_once __DIR__.'/item-special-effects.php';
require_once __DIR__.'/item-use-enhancements.php';
require_once __DIR__.'/armor-reduction.php';
require_once __DIR__.'/item-use-schema.php';
require_once __DIR__.'/item-payloads.php';
require_once __DIR__ . '/character-statistics.php';
require_once __DIR__.'/elemental-resistances.php';
require_once __DIR__.'/weapon-turn-limits.php';
require_once __DIR__.'/poison-runtime.php';

const XAR_POTION_HEALING_BLOCKED = 'Circuit magique détruit : cette potion ne peut pas lui rendre de PV.';
function applicationPotionOnlyHeals(array $template): bool {
    if ($template['kind'] !== 'potion') return false;
    // Active effects replace the fixed deltas, including inside a reusable vessel.
    if (isset($template['active'])) {
        $effects = $template['active']['effects'];
        return $effects !== [] && !array_filter($effects, static fn($effect) => $effect['kind'] !== 'heal-max-die');
    }
    $potion = $template['potion'];
    return $potion['hp'] > 0 && $potion['mana'] === 0 && $potion['fatigue'] === 0;
}

function activeItemTag(mixed $v):bool{return is_string($v)&&preg_match('/^[a-z][a-z0-9-]{0,59}$/D',$v)===1;}
function activeItemInt(mixed $v,int $min,int $max):bool{return is_int($v)&&$v>=$min&&$v<=$max;}
function activeItemStats():array{return [...array_keys(applicationStatLabels()),'mentalResistance','initiativeBonus'];}
function normalizeActiveItem(mixed $v):?array {
 if($v===null)return null;if(!is_array($v)||($v['version']??0)!==1)itemFailure('Ces effets d’objet proviennent d’une version plus récente.');
 if(!is_array($v['effects']??null)||count($v['effects'])>12)itemFailure('Choisissez au maximum douze effets pour cet objet.');$effects=[];
 foreach($v['effects'] as $e){$kind=$e['kind']??'';
  if(is_array($e)&&($special=applicationSpecialItemEffect($e))!==null){$effects[]=$special;continue;}
  if($kind==='armor-reduction'){$reduction=applicationArmorReductionDefinition($e);if($reduction===null)itemFailure('Réglez une réduction physique ou magique de 1 à 100 points et sa durée.');$effects[]=$reduction;continue;}
  if($kind==='summon'){if(!itemId($e['templateId']??null))itemFailure('Choisissez un modèle du bestiaire.');$effects[]=['kind'=>'summon','templateId'=>$e['templateId'],'controllable'=>($e['controllable']??true)!==false,'nonCombatant'=>($e['nonCombatant']??false)===true];continue;}
  $payload=normalizeItemPayload($e);if($payload){$effects[]=$payload;continue;}
  if($kind==='heal-max-die'){if(!activeItemInt($e['percent']??null,1,100))itemFailure('Pourcentage de soin invalide.');$bonus=$e['bonusFormula']??'';if(!is_string($bonus)||trim($bonus)!==''&&!validEffectFormula($bonus))itemFailure('Le complément de soin doit être un calcul valide.');$effects[]=['kind'=>$kind,'percent'=>$e['percent'],...(trim($bonus)!==''?['bonusFormula'=>normalizeEffectFormula($bonus)]:[])];}
  elseif($kind==='cleanse'){if(!is_array($e['families']??null)||count($e['families'])<1||count($e['families'])>10||array_filter($e['families'],static fn($f)=>!activeItemTag($f)))itemFailure('Familles d’effets invalides.');$effects[]=['kind'=>$kind,'families'=>array_values(array_unique($e['families']))];}
  elseif($kind==='immunity'){if(!activeItemTag($e['family']??null)||!activeItemInt($e['turns']??null,1,999))itemFailure('Durée ou famille d’immunité invalide.');$effects[]=['kind'=>$kind,'family'=>$e['family'],'turns'=>$e['turns']];}
  elseif($kind==='rest-marker')$effects[]=['kind'=>'rest-marker'];
  elseif($kind==='stats'){
   if(!is_array($e['bonuses']??null))itemFailure('Statistiques invalides.');$bonuses=[];foreach($e['bonuses'] as $k=>$n){if(!in_array($k,activeItemStats(),true)||!activeItemInt($n,-100,100))itemFailure('Bonus de statistique invalide.');if($n!==0)$bonuses[$k]=$n;}if(!$bonuses)itemFailure('Renseignez au moins un bonus.');$d=$e['duration']??[];
   if(($d['kind']??'')==='rounds'&&activeItemInt($d['turns']??null,1,999))$duration=['kind'=>'rounds','turns'=>$d['turns']];
   elseif(($d['kind']??'')==='rests'&&activeItemInt($d['shortRests']??null,1,20))$duration=['kind'=>'rests','shortRests'=>$d['shortRests'],'longRest'=>true];else itemFailure('Durée du bonus invalide.');
   $effects[]=['kind'=>$kind,'bonuses'=>$bonuses,'duration'=>$duration];
  }
  elseif($kind==='light'){if(!activeItemInt($e['distance']??null,1,40)||preg_match('/^#[a-f0-9]{6}$/Di',$e['color']??'')!==1)itemFailure('Lumière invalide.');$effects[]=['kind'=>$kind,'distance'=>$e['distance'],'color'=>strtolower($e['color'])];}
  elseif($kind==='message'){if(!is_string($e['text']??null)||trim($e['text'])===''||count(preg_split('//u',$e['text'],-1,PREG_SPLIT_NO_EMPTY))>240||!activeItemInt($e['durationMs']??null,500,30000)||!in_array($e['theme']??'',['neutral','poison','divine','verdant-metal','infernal'],true))itemFailure('Message invalide.');$effects[]=['kind'=>$kind,'text'=>trim($e['text']),'durationMs'=>$e['durationMs'],'theme'=>$e['theme']];}
  else itemFailure('Cet effet d’objet n’est pas pris en charge.');
 }
 $markerOnly=$effects===[['kind'=>'rest-marker']];
 if($markerOnly&&(isset($v['targeting'])||isset($v['trap'])))itemFailure('Cet objet s’utilise directement depuis le stock.');
 if(!empty($v['ingredientTag'])&&!activeItemTag($v['ingredientTag']))itemFailure('Catégorie d’ingrédient invalide.');
 foreach($effects as $effect)if((($effect['kind']??'')==='arbitration-zone'||($effect['kind']??'')==='armor-reduction'&&$effect['scope']==='zone')&&($v['targeting']['mode']??'')!=='area')itemFailure('Une réduction d’armure en zone nécessite une cible de type zone circulaire.');
 return ['version'=>1,'useLabel'=>itemText($v['useLabel']??($markerOnly?'Consommer':'Utiliser'),40),'authority'=>($v['authority']??'')==='gm'?'gm':'owner','effects'=>$effects,...(isset($v['targeting'])?['targeting'=>normalizeItemTargeting($v['targeting'])]:[]),...(isset($v['trap'])?['trap'=>normalizeItemTrap($v['trap'])]:[]),...(($v['reusable']??false)===true?['reusable'=>true]:[]),...(!empty($v['ingredientTag'])?['ingredientTag'=>$v['ingredientTag']]:[])];
}
function applicationDefaultConsumableMarker(array $template, array $item, array $unit): array
{
    if (($template['kind'] ?? '') !== 'object' || isset($template['active']) || isset($template['equipment'])
        || isset($item['equipment']) || isset($template['document']) || !empty($template['potionVessel'])
        || isset($item['vesselRequest']) || isset($item['vesselContentTemplateId'])
        || isset($template['sourceAbilityId']) || !empty($template['stockBindings'])
        || in_array($template['category'] ?? '', ['ability','reading','equipment'], true)) return $template;

    $id = $template['id'];
    foreach ($unit['abilities'] ?? [] as $ability) {
        if (($ability['itemRequirement']['templateId'] ?? null) === $id
            || ($ability['device']['ammoTemplateId'] ?? null) === $id) return $template;
    }
    $name = itemNameKey(str_replace('’', "'", $template['name']));
    if (!in_array($name, ['rations', "bouteille d'alcool", 'aphrodisiaque', 'somnifere'], true)
        && preg_match('/^(?:cachets?|comprimes?|gelules?|pilules?|pastilles?)(?: |$)/D', $name) !== 1) return $template;
    return [...$template, 'active'=>['version'=>1,'useLabel'=>'Consommer','authority'=>'owner','effects'=>[['kind'=>'rest-marker']]]];
}

function applicationEffectFamily(mixed $v):string {
 if(is_array($v)){
  $family=$v['family']??$v['effectFamily']??'';
  if(is_string($family)&&$family!=='')return applicationDamageElement($family)??$family;
  $element=applicationDamageElement($v['damageElement']??null)??applicationDamageElement($v['damageType']??null);
  if(in_array($element,['poison','bleeding'],true))return $element;
 }
 $text=is_string($v)?$v:implode(' ',array_filter([$v['label']??'',$v['name']??'',$v['abilityName']??'',$v['immunityLabel']??'']));
 $text=strtolower(strtr($text,['É'=>'e','é'=>'e','è'=>'e','ê'=>'e','à'=>'a','â'=>'a','ô'=>'o','î'=>'i']));
 return preg_match('/poison|empoison|venin|venom/',$text)?'poison':(preg_match('/saign|hemorrag|haemorrhag|bleed/',$text)?'bleeding':'');
}
function applicationPeriodicDamageElement(array $effect): ?string
{
    $typed = applicationDamageElement($effect['damageElement'] ?? null) ?? applicationDamageElement($effect['damageType'] ?? null);
    if ($typed !== null) return $typed;
    if (($effect['manualHp'] ?? false) === true) return null;
    $family = applicationDamageElement(applicationEffectFamily($effect));
    if ($family !== null) return $family;
    $statusElement = applicationElementalStatusType($effect['label'] ?? null);
    if ($statusElement !== null) return $statusElement;
    $label = strtolower((string) ($effect['label'] ?? ''));
    if (preg_match('/\b(?:feu|burn|burning|fire|flammes?|br[uû]lures?)\b/u', $label)) return 'fire';
    if (preg_match('/\b(?:glace|givre|gel|frost|ice|froid)\b/u', $label)) return 'ice';
    return null;
}

function applicationElementalPeriodicDamageSuppressed(array $entity, array $effect, array $charactersById = []): bool
{
    if (!empty($entity['_allHarmImmunity']) && (($effect['manualHp'] ?? false) !== true || ($effect['direction'] ?? -1) < 0)) return true;
    if (($effect['manualHp'] ?? false) === true) return false;
    $element = applicationPeriodicDamageElement($effect);
    if ($element === 'poison' && applicationPoisonHeals($entity)) return false;
    return applicationElementalStatusImmune($entity, $element, $charactersById);
}
function applicationHasEffectImmunity(array $source,array $state,string $sceneId,string $family):bool {
 foreach($source['conditionImmunities']??[] as $v)if(applicationEffectFamily($v)===$family)return true;$holder=applicationEnhancementHolder($source);
 foreach($state['attackEnhancements']??[] as $e)if(($e['mode']??'')==='immunity'&&($e['family']??'')===$family&&($e['holder']??'')===$holder&&($e['sceneId']??'')===$sceneId&&($e['remainingTurns']??0)>0)return true;return false;
}
function applicationWeaponPoisonConditions(array $weapon, array $source): array {
    $conditions = normalizeOnlineConditions($weapon['onHitConditions'] ?? []);
    return isVarskaPawAttack($weapon, $source)
        ? array_map(static fn(string $label): string => $label === 'Paralysé' ? XAR_VENOM_PARALYSIS_LABEL : $label, $conditions)
        : $conditions;
}

function applicationBeneficialPoisonEnhancement(array $effect): bool
{
    $mode = $effect['mode'] ?? '';
    if (in_array($mode, ['on-attack-dot','on-hit-effects','echo','bonus','replace','next-item-use','immunity','overdrive','arbitration-zone'], true)) return true;
    $bonuses = $effect['bonuses'] ?? [];
    return $mode === 'stats' && is_array($bonuses) && $bonuses !== [] && min($bonuses) >= 0 && max($bonuses) > 0;
}

function applicationCleanseUnitEffects(array &$state,array &$unit,array $families):void {
 $drowLabels=[];
 if(in_array('poison',$families,true))foreach($state['devices']['timedConditions']??[] as $condition){
  if(!empty($condition['drowPoisonStacks'])&&(($unit['id']??'')===($condition['targetCharacterId']??null)||($unit['unitTokenId']??'')===$condition['targetTokenId']))$drowLabels[$condition['label']]=true;
 }
 $ids=[];$clean=static fn($v)=>!in_array(applicationEffectFamily($v),$families,true)&&(!is_string($v)||!isset($drowLabels[$v]));
 $unit['conditions']=array_values(array_filter($unit['conditions']??[],$clean));
 if(isset($unit['conditionsBase']))$unit['conditionsBase']=array_values(array_filter($unit['conditionsBase'],$clean));
 $cleanMap=static function(array &$map)use(&$ids,$unit,$clean):void{foreach($map['tokens']??[] as $i=>$t)if(unitIdForToken($t)===$unit['id']){$ids[]=$t['id'];$t['conditions']=array_values(array_filter($t['conditions']??[],$clean));if(isset($t['conditionsBase']))$t['conditionsBase']=array_values(array_filter($t['conditionsBase'],$clean));$t['condition']=implode(', ',$t['conditions']);$map['tokens'][$i]=$t;}};
 $cleanMap($state['map']);foreach($state['scenes']??[] as $i=>$scene)if(isset($scene['combat']['map'])){$cleanMap($scene['combat']['map']);$state['scenes'][$i]=$scene;}
 foreach(['damageOverTime','pendingDotResolutions'] as $key)$state[$key]=array_values(array_filter($state[$key]??[],static fn($e)=>!in_array($e['targetTokenId']??'',$ids,true)||$clean($e)));
 $holder=($unit['unitKind']??'')==='token'?'token:'.$unit['unitTokenId']:'character:'.$unit['id'];
 $state['attackEnhancements']=array_values(array_filter($state['attackEnhancements']??[],static fn($e)=>($e['holder']??'')!==$holder||($e['mode']??'')==='rest-marker'||$clean($e)
     || (in_array(applicationEffectFamily($e),['poison','bleeding'],true)&&applicationBeneficialPoisonEnhancement($e))));
 if(isset($state['devices'])){$state['devices']['timedConditions']=array_values(array_filter($state['devices']['timedConditions']??[],static fn($e)=>!in_array($e['targetTokenId']??'',$ids,true)||$clean($e)));$state['devices']['pendingRolls']=array_values(array_filter($state['devices']['pendingRolls']??[],static fn($p)=>!in_array($p['effect']['targetTokenId']??'',$ids,true)||$clean($p['effect']['rider']??$p['effect']??[])));}
 foreach($state['abilityExecutions']??[] as $i=>$e)if(($e['status']??'')==='active'&&in_array($e['sourceTokenId']??'',$ids,true)
     &&applicationEffectFamily($e)!=='poison'&&!$clean($e))$state['abilityExecutions'][$i]=[...$e,'status'=>'completed','endedByCure'=>true,'revision'=>$e['revision']+1];
}
function applicationApplyActiveItem(array &$state,array $template,array &$unit,?array $token,array $identity,array $context):array {
 $active=normalizeActiveItem($template['active']??null);if(empty($active['effects']))itemFailure('Cet objet est un prérequis de compétence, il ne s’utilise pas directement.',409);
 if($active['authority']==='gm'&&$identity['role']!=='gm')itemFailure('Cette fiole doit être utilisée par le MJ pour son arbitrage.',403);
 $sceneId=$state['activeSceneId'];$holder=($unit['unitKind']??'')==='token'?'token:'.$unit['unitTokenId']:'character:'.$unit['id'];$clock=$state['initiative']??[];$result=['used'=>true,'itemName'=>$template['name'],'healing'=>0,'rolls'=>[],'messages'=>[],...(isset($context['itemEnhancement'])?['itemEnhancement'=>$context['itemEnhancement']]:[])];
 foreach($active['effects'] as $index=>$baseAction){
  $a=applicationPassiveItemDuration(applicationEnhancedItemAction($baseAction,$context['itemEnhancement']??null),$unit,$template,$state);if($a===null)continue;
  if($a['kind']==='heal-max-die'&&($template['kind']??'')==='potion'&&applicationTraditionalHealingOnly($unit,$state))continue;
  if(($a['kind']==='armor-reduction'||$a['kind']==='stats'&&applicationHarmfulEnhancement($a))
      &&applicationHasAllHarmImmunity($token??$unit,$state,$sceneId))continue;
  if(in_array($a['kind'],['damage','dot','condition'],true)){if(!$token)itemFailure('Placez le pion sur la carte pour utiliser cet effet.',409);applicationItemPayload($state,$template,$unit,$token,$a,$index,$context,$result);}
  if($a['kind']==='stackable-effect')applicationApplyStackableItemEffect($state,$a,$token,$context);
  if($a['kind']==='cleanse')applicationCleanseUnitEffects($state,$unit,$a['families']);
  elseif($a['kind']==='heal-max-die'){$sides=max(1,(int)floor(($unit['resources']['maxHp']??0)*$a['percent']/100));$roll=($context['rollDie'])($sides,$template['name'],$unit['name']);$result['rolls'][]=$roll;$healing=$roll['total'];if(!empty($a['bonusFormula'])){$bonus=($context['rollFormula'])($a['bonusFormula'],$template['name'].' · complément de soin',$unit['name']);$result['rolls'][]=$bonus;$healing+=$bonus['total'];}$old=$unit['resources']['hp'];$unit['resources']['hp']=min($unit['resources']['maxHp'],$old+max(0,$healing)*($context['itemEnhancement']['multipliers']['healing']??1));$result['healing']+=$unit['resources']['hp']-$old;}
  elseif(in_array($a['kind'],['stats','immunity','armor-reduction','rest-marker'],true)){
   if($a['kind']==='armor-reduction'&&$a['scope']==='zone')itemFailure('Une zone doit être créée depuis la carte.',409);
   $d=match($a['kind']){'stats'=>$a['duration'],'rest-marker'=>['kind'=>'rests','shortRests'=>1],default=>['kind'=>'rounds','turns'=>$a['turns']]};
   $mode=match($a['kind']){'immunity','rest-marker'=>$a['kind'],default=>'stats'};
   $label=$mode==='rest-marker'?($context['restMarkerLabel']??$template['name']):$template['name'];
   $e=['id'=>($context['id'])('item-effect'),'abilityId'=>'item-'.$template['id'],'holder'=>$holder,'label'=>$label,'sceneId'=>$sceneId,'targetTokenId'=>$token['id']??'','casterTokenId'=>$token['id']??'','abilityImage'=>$template['image']??'','combatId'=>!empty($clock['active'])&&$d['kind']==='rounds'?($clock['combatId']??''):'','lastTurnSerial'=>$clock['turnSerial']??0,'mode'=>$mode,'turns'=>$d['turns']??1,'remainingTurns'=>$d['turns']??1,'stackGroup'=>'item-'.$template['id'],'effectIndex'=>$index,...($mode==='stats'?['bonuses'=>$a['kind']==='armor-reduction'?applicationArmorReductionBonuses($a):$a['bonuses']]:($mode==='immunity'?['family'=>$a['family']]:[])),...($d['kind']==='rests'?['expiry'=>'rests','remainingShortRests'=>$d['shortRests']]:[])];
   if ($d['kind'] === 'rounds') $e += applicationDotPlacementRound($clock, $e['targetTokenId']);
   $effects=array_values(array_filter($state['attackEnhancements']??[],static fn($old)=>($old['holder']??'')!==$holder||($old['stackGroup']??'')!==$e['stackGroup']||($old['mode']??'')!==$mode||($old['effectIndex']??$index)!==$index));if(count($effects)>=100)itemFailure('Trop d’effets actifs.',409);$effects[]=$e;$state['attackEnhancements']=$effects;
  }
  elseif($a['kind']==='light'){
   if(!$token)itemFailure('Placez le pion sur la carte pour allumer le flambeau.',409);$layerId=$token['layerId']??$state['map']['activeLayerId']??'ground';$map=&$state['map'];$layer=&$map;if(isset($map['layers'][$layerId]))$layer=&$map['layers'][$layerId];$lights=$layer['lights']??[];if(count($lights)>=40)itemFailure('Ce niveau contient déjà trop de lumières.',409);
   $light=['id'=>($context['id'])('light'),'name'=>$template['name'].' allumé','x'=>$token['x'],'y'=>$token['y'],'visionDistance'=>$a['distance'],'enabled'=>true,'portable'=>true,'carrierTokenId'=>null,'color'=>$a['color'],'icon'=>'torch'];$lights[]=$light;$layer['lights']=$lights;if($layerId===($map['activeLayerId']??'ground'))$map['lights']=$lights;$result['lightId']=$light['id'];unset($layer,$map);
  }
  elseif($a['kind']==='message')$result['messages'][]=$a;
 }
 return $result;
}
function applicationItemEffectRest(array &$state,array $ids,string $kind):array {
 $holders=array_map(static fn($id)=>str_starts_with($id,'unit_')?'token:'.substr($id,5):'character:'.$id,$ids);$next=[];$expired=0;
 foreach($state['attackEnhancements']??[] as $e){if(in_array($e['expiry']??'',['long-rest','combat-or-rest'],true)&&in_array($e['holder'],$holders,true)){if($kind==='long'||($e['expiry']??'')==='combat-or-rest'){$expired++;continue;}$next[]=$e;continue;}if(($e['expiry']??'')!=='rests'||!in_array($e['holder'],$holders,true)){$next[]=$e;continue;}$left=$kind==='long'?0:($e['remainingShortRests']??1)-1;if($left<=0)$expired++;else{$e['remainingShortRests']=$left;$next[]=$e;}}
 $state['attackEnhancements']=$next;
 $restHpBonuses = [];
 $beneficiaries = [];
 if ($kind === 'long') foreach (array_unique($ids) as $unitId) {
  $unit = unitById($state, $unitId, false);
  if ($unit) $beneficiaries[] = $unit;
  $bonus = $unit ? applicationLongRestHitPointBonus($unit, $kind, $state) : 0;
  $before = $unit['resources']['hp'] ?? null;
  $maximum = $unit['resources']['maxHp'] ?? null;
  if (!$bonus || !is_numeric($before) || !is_numeric($maximum) || !is_finite((float)$before) || !is_finite((float)$maximum)
      || $maximum <= 0 || $before >= $maximum) continue;
  $after = min(1000000000, +$maximum, $before + $bonus);
  if ($after <= $before) continue;
  $unit['resources']['hp'] = $after;
  $unit['fatigue'] ??= ['current'=>0,'max'=>150];
  persistUnitResources($state, $unit);
  $restHpBonuses[] = ['unitId'=>$unitId, 'hp'=>$after-$before];
 }
 if ($beneficiaries) applicationResetRestPrayers($state, $beneficiaries);
 return ['expired'=>$expired, ...($restHpBonuses !== [] ? ['restHpBonuses'=>$restHpBonuses] : [])];
}
function applicationAttackPoisonStacks(array &$state,array &$attack,array $source,array $target,callable $id):void {
 if($source===[])return;
 if(!empty($attack['poisonStacksProcessed'])||!empty($attack['echoParentId'])||empty($attack['hit']['outcome']['success'])||!in_array($attack['status']??'',['applied','blocked'],true))return;$attack['poisonStacksProcessed']=true;
 $enhancements=applicationActiveAttackEnhancements($source,$state,$attack['sceneId']);
 foreach($enhancements as $e)if(($e['mode']??'')==='on-hit-effects'&&applicationAttackTriggersEnhancement($e,$attack)){$payload=$e['payload'];unset($payload['timing'],$payload['buffTurns'],$payload['trigger']);$unit=unitById($state,unitIdForToken($target));$r=['rolls'=>[],'messages'=>[]];applicationItemPayload($state,['id'=>$e['abilityId'],'name'=>$e['label'],'image'=>$e['abilityImage']??''],$unit,$target,$payload,0,['id'=>$id,'sourceTokenId'=>$source['id']],$r);}
 if(!array_filter($enhancements,static fn($effect)=>($effect['mode']??'')==='on-attack-dot')
    ||applicationElementalPeriodicDamageSuppressed(applicationElementalResistanceTarget($target,$state,$attack['sceneId']),['damageType'=>'poison']))return;
 $clock=$state['initiative']??[];$manualTurn=(int)($state['devices']['manualTurns'][$attack['sceneId']]??0);$key=!empty($clock['active'])?($clock['combatId']??'').':'.($clock['turnSerial']??0):'free:'.$manualTurn;
 foreach($state['attackEnhancements']??[] as $i=>$e){if(($e['mode']??'')!=='on-attack-dot'||!applicationAttackTriggersEnhancement($e,$attack)||!in_array($e['id'],array_column($enhancements,'id'),true)||($e['appliedTargets'][$target['id']]??'')===$key)continue;
  if(!applicationPoisonMayLand($state,$target,$attack['sceneId'],['sourceAbilityId'=>$e['abilityId']??'','damageType'=>'poison','label'=>$e['dot']['label']??'Poison'])){
   $state['attackEnhancements'][$i]['appliedTargets'][$target['id']]=$key;
   continue;
  }
  $d=applicationConfiguredAttackEnhancement((string)($e['abilityId']??''),$e)['dot'];$turns=applicationPassiveEffectTurns($target,$d['turns'],['family'=>'poison','harmful'=>true],$state);if($turns<=0){$state['attackEnhancements'][$i]['appliedTargets'][$target['id']]=$key;continue;}$dotId=$id('dot');$state['damageOverTime'][]=['id'=>$dotId,'sourceAbilityId'=>$e['abilityId']??'','sourceEffectId'=>$e['id'],'sceneId'=>$attack['sceneId'],'combatId'=>!empty($clock['active'])?($clock['combatId']??''):'','sourceName'=>$source['name']??'','sourceTokenId'=>$source['id'],'targetTokenId'=>$target['id'],'label'=>$d['label'],'family'=>'poison','formula'=>$d['formula'],'damageType'=>'poison','remainingTurns'=>$turns,'lastTurnSerial'=>$clock['turnSerial']??0,'lastManualTurn'=>$manualTurn,...applicationDotPlacementRound($clock,$target['id'])];$state['attackEnhancements'][$i]['appliedTargets'][$target['id']]=$key;
  $attack['poisonApplications'][]=['effectId'=>$e['id'],'abilityId'=>$e['abilityId']??'','sourceTokenId'=>$source['id'],'targetTokenId'=>$target['id'],'dotId'=>$dotId];
 }
}
