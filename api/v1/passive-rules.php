<?php
declare(strict_types=1);
require_once __DIR__.'/passive-abilities.php';
require_once __DIR__.'/health-state.php';
function applicationPassiveSource(array $source,array $state=[]):array {
 if(!unitUsesCharacterSheet($source))return $source;
 foreach([...($state['characters']??[]),...($state['myCharacters']??[])] as $character)if($character['id']===($source['characterId']??''))return $character;
 return $source;
}
function applicationEnabledPassives(array $source,array $state,string $kind):array{return array_values(array_filter(applicationConfiguredPassiveAbilities(applicationPassiveSource($source,$state)),static fn($p)=>$p['enabled']&&$p['kind']===$kind));}
function applicationAgitationCondition(string $label): string {
 return match (onlineConditionKey($label)) {
  'provocation', 'provoque', 'provoquee', 'taunt', 'taunted' => 'provocation',
  'frenesie', 'en frenesie', 'frenetique', 'frenzy', 'rage', 'en rage', 'enrage', 'enragee' => 'frenzy',
  default => '',
 };
}
function applicationPassiveAgitationResistance(array $source, string $label, array $state = []): int {
 return applicationAgitationCondition($label) === '' ? 0
  : max([0, ...array_column(applicationEnabledPassives($source, $state, 'agitation-resistance'), 'percent')]);
}
function applicationAgitationSave(int $threshold, ?callable $roll = null, bool $alwaysRoll = false): array {
 $raw = !$alwaysRoll && $threshold >= 100 ? null : ($roll ?? static fn(): int => random_int(1, 100))();
 return ['threshold' => $threshold, 'rolled' => $raw, 'success' => $raw === null || $raw <= $threshold];
}
function applicationLongRestHitPointBonus(array $source, string $kind, array $state = []): int {
 return $kind === 'long' ? max([0, ...array_column(applicationEnabledPassives($source,$state,'long-rest-hp-bonus'), 'amount')]) : 0;
}
const XAR_MANACEPTION_MAGIC_RESISTANCE = 10;
function applicationMagicResistanceWithManaception(array $source, array $state = [], mixed $baseResistance = null): int {
 $base = normalizeOnlineMagicResistance($baseResistance ?? $source['magicArmor'] ?? 0)['percent'];
 return applicationEnabledPassives($source,$state,'manaception') !== [] ? max($base,XAR_MANACEPTION_MAGIC_RESISTANCE) : $base;
}
function applicationTraditionalHealingOnly(array $source, array $state = []): bool {
 return applicationEnabledPassives($source,$state,'traditional-healing-only') !== [];
}
function applicationMagicHealingDamages(array $source, array $state = []): bool {
 return applicationEnabledPassives($source,$state,'magic-healing-damage') !== [];
}
function applicationStatRollOptions(array $source,string $statId,array $state=[]):array{return array_values(array_filter(applicationEnabledPassives($source,$state,'stat-roll-option'),static fn($p)=>$p['statId']===$statId));}
function applicationResolvePassiveStatRoll(array $source,string $kind,string $statId,mixed $optionId,array $state=[]):?array {
 if($optionId===null||$optionId==='')return null;
 if(!is_string($optionId)||!preg_match('/^[A-Za-z0-9_-]{1,120}$/D',$optionId))throw new RuntimeException('Option de jet invalide.',400);
 if($kind==='stat')foreach(applicationStatRollOptions($source,$statId,$state) as $option)if($option['id']===$optionId)return $option;
 throw new RuntimeException('Ce passif n’est pas disponible pour cette caractéristique.',403);
}
function applicationApplyPassiveStatRoll(array $spec,array $source,array $arguments,array $state=[]):array {
 if (($arguments['rollOptionId'] ?? '') === 'concealment') {
    $stat = applicationResolveCharacterStat($source['stats'] ?? [], (string) ($arguments['statId'] ?? ''));
    if (($spec['kind'] ?? '') !== 'stat' || $stat === null || applicationStatKey($stat) !== 'agility')
        throw new RuntimeException('La Dissimulation se joue avec l’Agilité du pion.', 400);
    $advantages = array_column(applicationStatRollOptions($source, 'character-stat-agility', $state), 'id');
    return [...$spec, 'label'=>'Dissimulation',
        'rollMode'=>in_array('inho-stealth-advantage', $advantages, true) ? 'advantage' : $spec['rollMode']];
 }
 $option=applicationResolvePassiveStatRoll($source,(string)($arguments['kind']??$spec['kind']),(string)($spec['statId']??$arguments['statId']??''),$arguments['rollOptionId']??null,$state);if($option===null)return $spec;
 if(applicationRequestsSpecialSuccess($arguments)||normalizeOnlineD100Modifier($arguments['modifier']??0)!==0)throw new RuntimeException('Choisissez ce passif seul, sans autre modificateur ni Joker.',400);
 $resultModifier = -$option['resultBonus'];
 return [...$spec,
  'label' => $option['rollLabel'],
  'formula' => '1d100'.($resultModifier !== 0 ? ($resultModifier > 0 ? '+' : '').$resultModifier : ''),
  'modifier' => $option['thresholdBonus'] ?? 0,
  'resultModifier' => $resultModifier,
  'modifierMode' => $resultModifier !== 0 ? 'result' : 'threshold',
  'rollMode' => $option['rollMode'] !== 'normal' ? $option['rollMode'] : $spec['rollMode'],
 ];
}
function applicationPassiveEffectMatches(array $passive,array $context):bool {
 $family=$context['family']??applicationEffectFamily($context);
 if(($passive['id']??'')==='mania-self-experimentation'&&$family==='poison')return false;
 return in_array($family,$passive['families'],true)||in_array($context['sourceItemKind']??'',$passive['itemKinds'],true);
}
function applicationPassiveInfusion(?array $definition,array $source=[],array $state=[]):?array {
 if(empty($definition['enabled']))return $definition;
 $ratio=$definition['ratio']??1;foreach(applicationEnabledPassives($source,$state,'infusion-efficiency') as $p)$ratio=max($ratio,$p['ratio']);return [...$definition,'ratio'=>$ratio];
}
function applicationCombatInfusion(?array $definition, array $source = [], array $state = []): ?array {
 return applicationEnabledPassives($source,$state,'infusion-forbidden')!==[] ? null : applicationPassiveInfusion($definition,$source,$state);
}
const XAR_MAX_INFUSION_MANA = 1000000;

function applicationInfusionManaLimit(mixed $maxMana): int {
 if (!is_numeric($maxMana) || !is_finite((float) $maxMana) || $maxMana <= 0) return 0;
 return intdiv((int) min(XAR_MAX_INFUSION_MANA * 5, floor((float) $maxMana)), 5);
}

function applicationAssertInfusionManaLimit(int $value, mixed $maxMana): void {
 $limit = applicationInfusionManaLimit($maxMana);
 if ($value > $limit) {
  throw new RuntimeException('L’infusion est limitée à 20 % du mana maximal de l’unité, soit ' . $limit . ' mana.', 400);
 }
}
function applicationPassiveRangedAttackPenalty(array $target,array $attack=[],array $state=[]):int {
 if(($attack['reach']??'')!=='ranged'&&($attack['projectile']??false)!==true)return 0;
 $penalty=0;foreach(applicationEnabledPassives($target,$state,'ranged-target-evasion') as $p)$penalty=max($penalty,$p['thresholdPenalty']);return $penalty;
}
function applicationPerceptionTargetPenalty(array $target, array $state = []): int {
 return max([0, ...array_column(applicationEnabledPassives($target, $state, 'perception-target-penalty'), 'thresholdPenalty')]);
}
function applicationPoisonResilience(array $source, array $state = []): array {
 $passives = applicationEnabledPassives($source,$state,'poison-resilience');
 return [
  'percent'=>max([0,...array_column($passives,'percent')]),
  'durationReduction'=>max([0,...array_column($passives,'durationReduction')]),
 ];
}
function applicationPassiveEffectTurns(array $source,int $turns,array $context=[],array $state=[]):int {
 $reduction=0;foreach(applicationEnabledPassives($source,$state,'effect-resistance') as $p)if(applicationPassiveEffectMatches($p,$context)&&(($context['harmful']??true)!==false||$p['affectBeneficial']))$reduction=max($reduction,$p['durationReduction']);
 if($turns>0&&($context['harmful']??true)!==false&&($context['family']??applicationEffectFamily($context))==='poison'){
  $poisonReduction=applicationPoisonResilience($source,$state)['durationReduction'];
  if($poisonReduction>0)return max(1,$turns-max($poisonReduction,$reduction));
 }
 return max(0,$turns-$reduction);
}
function applicationPassiveDamageReduction(array $source,int $damage,array $context=[],array $state=[]):array {
 $percent=0;foreach(applicationEnabledPassives($source,$state,'effect-resistance') as $p)if(applicationPassiveEffectMatches($p,$context))$percent=max($percent,$p['percent']);$prevented=min($damage,(int)round($damage*$percent/100));return ['damage'=>$damage-$prevented,'percent'=>$percent,'prevented'=>$prevented];
}
function applicationPoisonHeals(array $source, array $state = []): bool {
 return applicationEnabledPassives($source, $state, 'poison-damage-healing') !== [];
}
function applicationPoisonHealthSplit(array $source, int $damage, ?array $basis, array $state = []): array {
 $unchanged = ['damage'=>$damage,'healing'=>0,'basis'=>$basis];
 if ($damage <= 0 || $basis === null) return $unchanged;
 $parts = applicationGuardDamageParts($damage,$basis);
 $remaining = [];
 $healing = 0;
 foreach ($parts as $part) {
  $element = applicationDamageElement($part['damageElement'] ?? $part['type']);
  if ($element === 'poison' || $element === null && count($parts) === 1 && ($basis['family'] ?? '') === 'poison') $healing += $part['finalDamage'];
  else $remaining[] = $part;
 }
 if ($healing <= 0 || !applicationPoisonHeals($source,$state)) return $unchanged;
 $healing = min($damage,$healing);
 return ['damage'=>$damage-$healing,'healing'=>$healing,'basis'=>[...$basis,'components'=>$remaining,'finalDamage'=>$damage-$healing]];
}
function applicationPassiveItemDuration(array $action,array $source,array $template,array $state):?array {
 $context=['sourceItemKind'=>$template['kind']??'','harmful'=>$action['kind']==='armor-reduction'||$action['kind']==='stats'&&min(array_values($action['bonuses']))<0];
 $path=($action['timing']??'')==='on-hit'?'buffTurns':($action['kind']==='stats'&&$action['duration']['kind']==='rounds'?'duration':(in_array($action['kind'],['immunity','armor-reduction'],true)&&($action['scope']??'')!=='zone'?'turns':''));
 if($path==='')return $action;
 $turns=applicationPassiveEffectTurns($source,$path==='duration'?$action['duration']['turns']:$action[$path],$context,$state);if($turns<=0)return null;
 if($path==='duration')$action['duration']['turns']=$turns;else $action[$path]=$turns;return $action;
}
