<?php
declare(strict_types=1);
require_once __DIR__.'/stackable-effects.php';
require_once __DIR__.'/vision-zones.php';
require_once __DIR__.'/displacement-schema.php';
require_once __DIR__.'/ability-rule-presets.php';
require_once __DIR__ . '/device-state.php';
require_once __DIR__ . '/attack-enhancements.php';
require_once __DIR__ . '/terrain-barrier.php';
require_once __DIR__ . '/tactical-effects.php';
require_once __DIR__ . '/ability-stat-check.php';
require_once __DIR__ . '/cone-area.php';
require_once __DIR__ . '/area-cast-gate.php';
require_once __DIR__.'/area-variants.php';
require_once __DIR__.'/spell-fields.php';
require_once __DIR__.'/elemental-resistances.php';

function applicationDamageComponents(mixed $value): array {
    if (!is_array($value) || !array_is_list($value) || count($value) > 8) return [];
    $parts = []; $seen = [];
    foreach ($value as $entry) {
        if (!is_array($entry) || ($type = applicationDamageType($entry['type'] ?? null)) === null
            || !validApplicationOptionalDamageElement($entry, 'element') || !validApplicationAbilityFormula($entry['formula'] ?? null)) return [];
        $element = applicationDamageElement($entry['element'] ?? null);
        $key = $type . ':' . $element . ':' . (($entry['ignoreArmor'] ?? false) === true ? '1' : '');
        if (isset($seen[$key])) return [];
        $seen[$key] = true;
        $parts[] = ['type' => $type, 'formula' => strtolower(preg_replace('/\s+/', '', $entry['formula'])),
            ...applicationOptionalDamageElement($entry, 'element'), ...(($entry['ignoreArmor'] ?? false) === true ? ['ignoreArmor' => true] : [])];
    }
    return $parts;
}
function applicationCombinedDamageFormula(array $parts): string {
    return sumEffectFormulas(array_column($parts,'formula'));
}
function validApplicationOppositionAbility(mixed $value): bool {
    if(is_array($value)&&(isset($value['consumeOnAttempt'])&&!is_bool($value['consumeOnAttempt'])||isset($value['successTrigger'])&&!in_array($value['successTrigger'],['defense','roll'],true)))return false;
    if (!is_array($value) || !validApplicationDomainIdentifier($value['statId'] ?? null, 120)
        || !is_array($value['options'] ?? null) || !array_is_list($value['options'])
        || count($value['options']) < 1 || count($value['options']) > 8) return false;
    $seen = [];
    foreach ($value['options'] as $option) {
        if (!is_array($option) || !validApplicationDomainIdentifier($option['id'] ?? null, 80)
            || isset($seen[$option['id']]) || !validApplicationDomainText($option['label'] ?? null, 120, false)
            || !is_int($option['manaCost'] ?? null) || $option['manaCost'] < 0 || $option['manaCost'] > 1000000000
            || !is_int($option['reflectPercent'] ?? null) || $option['reflectPercent'] < 0 || $option['reflectPercent'] > 100) return false;
        $seen[$option['id']] = true;
    }
    return true;
}
function applicationOppositionAbility(array $value): array {
    return ['statId' => (string) $value['statId'], 'options' => array_map(
        static fn (array $option): array => ['id' => $option['id'], 'label' => $option['label'],
            'manaCost' => $option['manaCost'], 'reflectPercent' => $option['reflectPercent']], $value['options']),...(($value['consumeOnAttempt']??false)===true?['consumeOnAttempt'=>true]:[]),...(($value['successTrigger']??'')==='roll'?['successTrigger'=>'roll']:[])];
}
function validApplicationDamageOverTime(mixed $value): bool {
    return is_array($value) && validApplicationDomainText($value['label'] ?? null, 120, false)
        && validApplicationAbilityFormula($value['formula'] ?? null)
        && applicationDamageType($value['damageType'] ?? null) !== null
        && validApplicationOptionalDamageElement($value)
        && is_int($value['turns'] ?? null) && $value['turns'] >= 1 && $value['turns'] <= 20;
}
function validApplicationDamageTargeting(mixed $value): bool {
    if(is_array($value)&&($value['shape']??'')==='thorn-wall'&&(($value['origin']??'')!=='point'||($value['radiusCells']??null)!==2||!empty($value['singleTargetHalfMana'])))return false;
    if(is_array($value)&&($value['mode']??'')==='area'&&($value['shape']??'')==='cone')return is_int($value['lengthCells']??null)&&$value['lengthCells']>=1&&$value['lengthCells']<=20
        &&($value['origin']??'point')==='point'&&($value['defenseSelection']??'gm-agility')==='gm-agility'
        &&!isset($value['singleTargetHalfMana'])&&(!isset($value['affectCaster'])||is_bool($value['affectCaster']))&&(!isset($value['affectAllies'])||is_bool($value['affectAllies']))&&(!isset($value['affectEnemies'])||is_bool($value['affectEnemies']));
    return is_array($value) && ($value['mode'] ?? '') === 'area'
        && (is_int($value['radiusCells'] ?? null) || is_float($value['radiusCells'] ?? null)) && is_finite((float)$value['radiusCells']) && floor($value['radiusCells']*2)===$value['radiusCells']*2.0 && $value['radiusCells'] >= 0.5 && $value['radiusCells'] <= 20
        && (!array_key_exists('origin', $value) || in_array($value['origin'], ['target', 'caster', 'point'], true))
        && (!array_key_exists('singleTargetHalfMana', $value) || is_bool($value['singleTargetHalfMana']))
        && (!array_key_exists('affectCaster', $value) || is_bool($value['affectCaster']))
        && (!array_key_exists('affectAllies', $value) || is_bool($value['affectAllies']))
        && (!array_key_exists('affectEnemies', $value) || is_bool($value['affectEnemies']))
        && (($value['affectCaster'] ?? true) || ($value['affectAllies'] ?? true) || ($value['affectEnemies'] ?? true));
}
function applicationDamageAreaAffects(array $targeting, string $sourceId, string $sourceController, string $targetId, string $targetController, string $sourceUnitId='', string $targetUnitId=''): bool {
    if ($sourceId === $targetId || $sourceUnitId!=='' && $sourceUnitId===$targetUnitId) return ($targeting['affectCaster'] ?? true) === true;
    $allied = ($sourceController !== '') === ($targetController !== '');
    return $allied ? ($targeting['affectAllies'] ?? true) === true : ($targeting['affectEnemies'] ?? true) === true;
}

function applicationAreaTargetPoint(mixed $value, string $layerId): ?array {
    if (!is_array($value) || !(is_int($value['x']??null)||is_float($value['x']??null)) || !(is_int($value['y']??null)||is_float($value['y']??null))
        || !is_finite((float)$value['x']) || !is_finite((float)$value['y']) || $value['x']<0 || $value['x']>100 || $value['y']<0 || $value['y']>100) return null;
    $rotation=$value['rotation']??null;
    if(array_key_exists('rotation',$value)&&(!is_int($rotation)||$rotation<0||$rotation>=180))return null;
    return ['x'=>$value['x'],'y'=>$value['y'],'layerId'=>$layerId,...($rotation===null?[]:['rotation'=>$rotation])];
}
function applicationAbilityManaDamageRatio(array $entry): ?float {
    $ratio = $entry['manaDamageRatio'] ?? null;
    if ((!is_int($ratio) && !is_float($ratio)) || !is_finite((float) $ratio) || $ratio <= 0 || $ratio > 1
        || ($entry['effect'] ?? 'damage') !== 'damage' || ($entry['damageTargeting']['mode'] ?? '') === 'area'
        || !empty($entry['useWeaponTargetCount']) || !empty($entry['manualAction'])) return null;
    return (float) $ratio;
}

function validApplicationAbilityEffects(array $entry): bool {
    if(isset($entry['mountedMovement'])&&!is_bool($entry['mountedMovement']))return false;
    if(array_key_exists('rulePreset',$entry)&&applicationAbilityRulePreset($entry['rulePreset'])===null)return false;
    try {
        if(applicationVisionZoneDefinition($entry['visionZone']??null)!==null&&($entry['effect']??'damage')!=='movement')return false;
        applicationDamageVariants($entry['damageVariants']??null);
        $persistentArea=applicationPersistentArea($entry['persistentArea']??null);
        if($persistentArea!==null&&(($entry['effect']??'damage')!=='damage'||($entry['damageTargeting']['mode']??'')!=='area'||($entry['damageTargeting']['shape']??'')==='cone'))return false;
        if(($persistentArea['kind']??'')==='lunar-light'&&($entry['id']??'')!==XAR_LUNAR_LIGHT_ABILITY_ID)return false;
        $areaVariants=applicationAreaVariants($entry['areaVariants']??null);
        if($areaVariants!==[]&&(($entry['effect']??'damage')!=='damage'||($entry['damageTargeting']['mode']??'')!=='area'||($entry['damageTargeting']['shape']??'')==='cone'))return false;
        applicationAbilityItemRequirement($entry['itemRequirement']??null);
        if(applicationChanceCastGate($entry['castGate']??null)!==null && (($entry['effect']??'damage')!=='damage'||($entry['damageTargeting']['shape']??'')!=='cone'||($entry['castingStatId']??null)!==''||!empty($entry['reducedFailureCooldown'])||!empty($entry['projectile'])))return false;
    }catch(RuntimeException){return false;}
    if(is_array($entry['attackEnhancement']??null)&&array_key_exists('fixedArea',$entry['attackEnhancement']))return false;
    if(isset($entry['requiredWeaponAttackId'])&&(empty($entry['useWeaponDamage'])||!validApplicationDomainIdentifier($entry['requiredWeaponAttackId'],180)))return false;
    if(isset($entry['singleEnemy'])){if(($entry['effect']??'damage')!=='damage'||!is_array($entry['singleEnemy'])||!is_int($entry['singleEnemy']['damageRepetitions']??null)||$entry['singleEnemy']['damageRepetitions']<1||$entry['singleEnemy']['damageRepetitions']>10)return false;try{if(isset($entry['singleEnemy']['conditionRider'])&&dsRider($entry['singleEnemy']['conditionRider'])===null)return false;}catch(RuntimeException){return false;}}
    if(isset($entry['weaponDamageMultiplier'])&&(!is_int($entry['weaponDamageMultiplier'])||$entry['weaponDamageMultiplier']<1||$entry['weaponDamageMultiplier']>10||empty($entry['useWeaponDamage'])))return false;
    if(isset($entry['manualD100'])&&(!is_bool($entry['manualD100'])||$entry['manualD100']&&!in_array($entry['effect']??'',['movement','healing','enhancement','summoning','metamorphosis'],true)))return false;
    if(isset($entry['visualD75'])&&(!is_bool($entry['visualD75'])||$entry['visualD75']
        && (($entry['effect']??'')!=='movement'||!empty($entry['manualD100'])||!empty($entry['castingStatId']))))return false;
    try{applicationOutcomeMessages($entry['outcomeMessages']??null);}catch(RuntimeException){return false;}
    if (array_key_exists('attackEnhancement', $entry) && (!in_array($entry['effect'] ?? 'damage', ['damage', 'healing', 'movement', 'enhancement'], true)
        || applicationAttackEnhancement($entry['attackEnhancement']) === null)) return false;
    if (array_key_exists('noDefensePossible', $entry) && (!is_bool($entry['noDefensePossible'])
        || !in_array($entry['effect'] ?? 'damage', ['damage', 'complex'], true))) return false;
    try{if(array_key_exists('tacticalEffect',$entry)&&applicationTacticalEffect($entry['tacticalEffect'])===null)return false;}
    catch(RuntimeException){return false;}
    foreach(['mainWeaponOnly','equippedWeaponOnly','maximumWeaponDamage','useWeaponTargetCount'] as $k)if(array_key_exists($k,$entry)&&!is_bool($entry[$k]))return false;
    if(($entry['useWeaponTargetCount']??false)===true&&($entry['useWeaponDamage']??false)!==true)return false;
    if(isset($entry['weaponDamageMode'])&&!in_array($entry['weaponDamageMode'],['add','replace'],true))return false;
    if(array_key_exists('terrainBarrier',$entry)&&(($entry['effect']??'damage')!=='damage'||applicationTerrainBarrier($entry['terrainBarrier'])===null))return false;
    if (!validApplicationAbilityCastingFields($entry)) return false;
    if(array_key_exists('rangeCells',$entry)&&(!is_numeric($entry['rangeCells'])||$entry['rangeCells']<0||$entry['rangeCells']>1000))return false;
    if(isset($entry['minimumReach'])&&!in_array($entry['minimumReach'],['reach','ranged'],true))return false;
    try{if(isset($entry['knockback'])&&(($entry['effect']??'damage')!=='damage'||applicationKnockback($entry['knockback'])===null))return false;}catch(RuntimeException){return false;}
    try{if(isset($entry['attackApproach'])&&(($entry['effect']??'damage')!=='damage'||($entry['damageTargeting']['mode']??'')==='area'||applicationAttackApproach($entry['attackApproach'])===null))return false;}catch(RuntimeException){return false;}
    if(array_key_exists('reach',$entry)&&!in_array($entry['reach'],['melee','reach','ranged'],true))return false;
    if (array_key_exists('onHitConditions', $entry) && !validApplicationConditions($entry['onHitConditions'])) return false;
    $effect = $entry['effect'] ?? 'damage';
    if (array_key_exists('manaDamageRatio', $entry) && applicationAbilityManaDamageRatio($entry) === null) return false;
    foreach (['formDurationTurns' => 1000, 'formBonusHp' => 1000000000] as $field => $maximum) if (array_key_exists($field, $entry)
        && ($effect !== 'metamorphosis' || !is_int($entry[$field]) || $entry[$field] < 0 || $entry[$field] > $maximum)) return false;
    if (!in_array($effect, ['damage', 'healing', 'metamorphosis', 'movement', 'summoning', 'complex', 'opposition', 'device', 'enhancement', 'check'], true)) return false;
    if (array_key_exists('statCheck',$entry) && ($effect!=='check'||applicationStatCheckDefinition($entry['statCheck'])===null)) return false;
    if ($effect==='check' && !(applicationStatCheckDefinition($entry['statCheck']??null)!==null
        && in_array($entry['castingStatId']??'',applicationStatIds(),true)
        && empty($entry['manualD100']) && empty($entry['useWeaponDamage']) && empty($entry['tacticalEffect'])
        && empty($entry['conditionRider']) && empty($entry['onHitConditions']) && empty($entry['infusion'])
        && empty($entry['castingChoices']) && empty($entry['damageOverTime']) && empty($entry['damageTargeting']))) return false;
    foreach (['projectile','useWeaponDamage'] as $key) if (isset($entry[$key]) && !is_bool($entry[$key])) return false;
    try {
        if (isset($entry['infusion'])) dsInfusion($entry['infusion']);
        if (isset($entry['conditionRider'])) dsRider($entry['conditionRider']);
        if (isset($entry['castingChoices']) && (!is_array($entry['castingChoices']) || count(dsCastingChoices($entry['castingChoices']))!==count($entry['castingChoices']))) return false;
        if ($effect==='device') dsDefinition($entry['device']??null);
    } catch (RuntimeException $error) { return false; }
    if (array_key_exists('opposition', $entry) && (!in_array($effect, ['movement', 'complex', 'opposition'], true) || !validApplicationOppositionAbility($entry['opposition']))) return false;
    if ($effect === 'opposition' && !validApplicationOppositionAbility($entry['opposition'] ?? null)) return false;
    if (array_key_exists('damageOverTime', $entry) && ($effect !== 'damage' || !validApplicationDamageOverTime($entry['damageOverTime']))) return false;
    if (array_key_exists('damageTargeting', $entry) && ($effect !== 'damage' || !validApplicationDamageTargeting($entry['damageTargeting']))) return false;
    if (array_key_exists('completionCue', $entry) && !validApplicationAbilityCompletionCue($entry['completionCue'])) return false;
    if ($effect==='check') return true;
    if ($effect==='device') return true;
    if ($effect === 'complex') {
        if (!validApplicationComplexAbilityWorkflow($entry['workflow'] ?? null)) return false;
        $first = $entry['workflow']['steps'][0] ?? [];
        return !is_array($first) || ($first['firstGateAtCast'] ?? false) !== true
            || ($entry['castingStatId'] ?? '') === ($first['statId'] ?? '');
    }
    if ($effect === 'enhancement') return applicationAttackEnhancement($entry['attackEnhancement'] ?? null) !== null;
    if ($effect === 'movement') return true;
    if ($effect === 'summoning') return validApplicationDomainIdentifier($entry['summonLinkedTokenId'] ?? null, 180);
    if ($effect === 'healing') return validApplicationAbilityFormula($entry['healingFormula'] ?? null)
        && (!array_key_exists('healingMode', $entry) || $entry['healingMode'] === 'self-max-hp-percent');
    if ($effect === 'metamorphosis') return validApplicationDomainIdentifier($entry['formCharacterId'] ?? null, 180);
    if (!array_key_exists('damageComponents', $entry)) return true;
    $parts = applicationDamageComponents($entry['damageComponents']);
    return $parts !== [] && validApplicationAbilityFormula(applicationCombinedDamageFormula($parts));
}
function applicationAbilityEffectFields(array $entry): array {
    if(is_array($entry['attackEnhancement']??null)&&array_key_exists('fixedArea',$entry['attackEnhancement']))
        throw new InvalidArgumentException('Une zone fixe se crée depuis le ciblage d’un objet, sans coordonnées dans une compétence.');
    $casting = applicationAbilityCastingFields($entry);
    $effect = $entry['effect'] ?? 'damage';
    $cue = ($effect === 'complex' || array_key_exists('completionCue', $entry))
        ? ['completionCue' => normalizeApplicationAbilityCompletionCue($entry['completionCue'] ?? null)] : [];
    $conditions = array_key_exists('onHitConditions', $entry) ? ['onHitConditions' => normalizeOnlineConditions($entry['onHitConditions'])] : [];
    if (($manaDamageRatio = applicationAbilityManaDamageRatio($entry)) !== null) $conditions['manaDamageRatio'] = $manaDamageRatio;
    if($gate=applicationChanceCastGate($entry['castGate']??null))$conditions['castGate']=$gate;
    if($variants=applicationDamageVariants($entry['damageVariants']??null,$entry['id']??null))$conditions['damageVariants']=$variants;
    if($variants=applicationAreaVariants($entry['areaVariants']??null))$conditions['areaVariants']=$variants;
    if($area=applicationPersistentArea($entry['persistentArea']??null))$conditions['persistentArea']=$area;
    if($requirement=applicationAbilityItemRequirement($entry['itemRequirement']??null))$conditions['itemRequirement']=$requirement;
    if($visionZone=applicationVisionZoneDefinition($entry['visionZone']??null))$conditions['visionZone']=$visionZone;
    if (in_array($effect, ['damage', 'healing', 'movement', 'enhancement'], true) && applicationAttackEnhancement($entry['attackEnhancement'] ?? null) !== null)
        $conditions['attackEnhancement'] = applicationAttackEnhancement($entry['attackEnhancement']);
    if(array_key_exists('projectile',$entry)) $conditions['projectile']=$entry['projectile']===true;
    if(array_key_exists('mountedMovement',$entry)) $conditions['mountedMovement']=$entry['mountedMovement']===true;
    if(is_numeric($entry['rangeCells']??null)&&$entry['rangeCells']>0)$conditions['rangeCells']=$entry['rangeCells'];
    if(in_array($entry['minimumReach']??'',['reach','ranged'],true))$conditions['minimumReach']=$entry['minimumReach'];
    if($effect==='damage'&&applicationKnockback($entry['knockback']??null)!==null)$conditions['knockback']=applicationKnockback($entry['knockback']);
    if($effect==='damage'&&applicationAttackApproach($entry['attackApproach']??null)!==null)$conditions['attackApproach']=applicationAttackApproach($entry['attackApproach']);
    if(in_array($entry['reach']??'', ['melee','reach','ranged'],true))$conditions['reach']=$entry['reach'];
    if(!empty($entry['manualD100']))$conditions['manualD100']=true;
    if(($entry['visualD75']??false)===true&&$effect==='movement')$conditions['visualD75']=true;
    if($messages=applicationOutcomeMessages($entry['outcomeMessages']??null))$conditions['outcomeMessages']=$messages;
    if(($entry['useWeaponDamage']??false)===true){$conditions['useWeaponDamage']=true;if(($entry['weaponDamageMultiplier']??1)>1)$conditions['weaponDamageMultiplier']=$entry['weaponDamageMultiplier'];if(($entry['weaponDamageMode']??'')==='add')$conditions['weaponDamageMode']='add';}
    if(!empty($entry['requiredWeaponAttackId']))$conditions['requiredWeaponAttackId']=$entry['requiredWeaponAttackId'];
    if(isset($entry['singleEnemy']))$conditions['singleEnemy']=['damageRepetitions'=>$entry['singleEnemy']['damageRepetitions'],...(isset($entry['singleEnemy']['conditionRider'])?['conditionRider'=>dsRider($entry['singleEnemy']['conditionRider'])]:[])];
    if(dsCastingChoices($entry['castingChoices']??null)) $conditions['castingChoices']=dsCastingChoices($entry['castingChoices']);
    if(dsInfusion($entry['infusion']??null)) $conditions['infusion']=dsInfusion($entry['infusion']);
    elseif (($entry['infusion']['enabled'] ?? null) === false) $conditions['infusion'] = ['version' => 1, 'enabled' => false];
    if(applicationTacticalEffect($entry['tacticalEffect']??null))$conditions['tacticalEffect']=applicationTacticalEffect($entry['tacticalEffect']);
    foreach(['mainWeaponOnly','equippedWeaponOnly','maximumWeaponDamage','useWeaponTargetCount'] as $k)if(($entry[$k]??false)===true)$conditions[$k]=true;
    if(applicationTerrainBarrier($entry['terrainBarrier']??null))$conditions['terrainBarrier']=applicationTerrainBarrier($entry['terrainBarrier']);
    if(dsRider($entry['conditionRider']??null)) $conditions['conditionRider']=dsRider($entry['conditionRider']);
    if($effect==='check') return [...$casting,...$cue,...$conditions,'effect'=>'check','statCheck'=>applicationStatCheckDefinition($entry['statCheck']??null)];
    if($effect==='device') return [...$casting,...$cue,...$conditions,'effect'=>'device','device'=>dsDefinition($entry['device'])];
    if (in_array($effect, ['damage', 'complex'], true) && ($entry['noDefensePossible'] ?? false) === true) $conditions['noDefensePossible'] = true;
    $opposition = validApplicationOppositionAbility($entry['opposition'] ?? null) ? ['opposition' => applicationOppositionAbility($entry['opposition'])] : [];
    if ($effect === 'complex') return [
        ...$casting,
        ...$conditions,
        ...$opposition,
        'effect' => 'complex',
        'workflow' => normalizeApplicationComplexAbilityWorkflow($entry['workflow'] ?? null),
        ...$cue,
    ];
    if ($effect === 'opposition') return [...$casting, ...$cue, ...$conditions, ...$opposition, 'effect' => 'opposition'];
    if ($effect === 'enhancement') return [...$casting, ...$cue, ...$conditions, 'effect' => 'enhancement'];
    if ($effect === 'movement') return [...$casting, ...$cue, ...$conditions, ...$opposition, 'effect' => 'movement'];
    if ($effect === 'summoning') return [...$casting, ...$cue, ...$conditions, 'effect' => 'summoning', 'summonLinkedTokenId' => (string) ($entry['summonLinkedTokenId'] ?? '')];
    if ($effect === 'healing') return [
        ...$casting, ...$cue, ...$conditions, 'effect' => 'healing',
        'healingFormula' => (string) ($entry['healingFormula'] ?? '1d6'),
        ...(($entry['healingMode'] ?? '') === 'self-max-hp-percent' ? ['healingMode' => $entry['healingMode']] : []),
    ];
    if ($effect === 'metamorphosis') return [...$casting, ...$cue, ...$conditions, 'effect' => 'metamorphosis', 'formCharacterId' => (string) ($entry['formCharacterId'] ?? ''),
        ...(($entry['formDurationTurns'] ?? 0) > 0 ? ['formDurationTurns' => $entry['formDurationTurns']] : []),
        ...(($entry['formBonusHp'] ?? 0) > 0 ? ['formBonusHp' => $entry['formBonusHp']] : [])];
    $parts = applicationDamageComponents($entry['damageComponents'] ?? []);
    return [...$casting, ...$cue, ...$conditions, ...applicationOptionalDamageElement($entry), ...(array_key_exists('effect', $entry) ? ['effect' => 'damage'] : []), ...($parts !== [] ? ['damageComponents' => $parts] : []),
        ...(validApplicationDamageOverTime($entry['damageOverTime'] ?? null) ? ['damageOverTime' => $entry['damageOverTime']] : []),
        ...(validApplicationDamageTargeting($entry['damageTargeting'] ?? null) ? ['damageTargeting' => [
            'mode' => 'area', 'radiusCells' => $entry['damageTargeting']['lengthCells']??$entry['damageTargeting']['radiusCells'],
            ...(($entry['damageTargeting']['shape']??'')==='cone'?['shape'=>'cone','lengthCells'=>$entry['damageTargeting']['lengthCells'],'defenseSelection'=>'gm-agility']:[]),
            ...(in_array($entry['damageTargeting']['shape']??'',['square','thorn-wall'],true)?['shape'=>$entry['damageTargeting']['shape']]:[]),
            'origin' => $entry['damageTargeting']['origin'] ?? (($entry['damageTargeting']['shape']??'')==='cone'?'point':'target'),
            ...(($entry['damageTargeting']['singleTargetHalfMana']??false)===true?['singleTargetHalfMana'=>true]:[]),
            'affectCaster' => $entry['damageTargeting']['affectCaster'] ?? (($entry['damageTargeting']['shape']??'')!=='cone'),
            'affectAllies' => $entry['damageTargeting']['affectAllies'] ?? true,
            'affectEnemies' => $entry['damageTargeting']['affectEnemies'] ?? true]] : [])];
}
function applicationCustomAttack(mixed $value): array {
    if (!is_array($value)) throw new InvalidArgumentException('Attaque personnalisée invalide.');
    $name = trim((string) ($value['name'] ?? ''));
    $parts = applicationDamageComponents($value['damageComponents'] ?? []);
    if ($name === '' || strlen($name) > 120 || $parts === [] || !validApplicationAbilityFormula(applicationCombinedDamageFormula($parts))) throw new InvalidArgumentException('Renseignez un nom et des formules de dégâts valides.');
    $customStat = ($value['customStat'] ?? false) === true;
    $threshold = $value['threshold'] ?? null; $label = trim((string) ($value['statLabel'] ?? 'Statistique personnalisée'));
    if ($customStat && (!is_numeric($threshold) || (float) $threshold != (int) $threshold || $threshold < 0 || $threshold > 100 || $label === '' || strlen($label) > 120)) throw new InvalidArgumentException('Statistique personnalisée invalide.');
    return ['name' => $name, 'damageComponents' => $parts, 'customStat' => $customStat, 'threshold' => (int) $threshold, 'statLabel' => $label];
}
function applicationSpellInfusion(array $ability): ?array {
    if ($ability === [] || ($ability['infusion']['enabled'] ?? null) === false) return null;
    $explicit = dsInfusion($ability['infusion'] ?? null);
    if ($explicit !== null) return $explicit;
    $default = ['version'=>1, 'enabled'=>true, 'ratio'=>1, 'minimumMana'=>0, 'refundOnMiss'=>empty($ability['castGate'])];
    if (($ability['effect'] ?? '') === 'healing') return $default;
    if (($ability['effect'] ?? 'damage') !== 'damage' || !empty($ability['manualAction'])) return null;
    if (!empty($ability['useWeaponDamage'])) return $default;
    $formulas = !empty($ability['damageComponents']) ? array_column($ability['damageComponents'], 'formula') : [$ability['formula'] ?? ''];
    foreach ($formulas as $formula) if (validEffectFormula($formula) && parseEffectFormula($formula)['max'] > 0) return $default;
    return null;
}

function applicationInfusionAmount(?array $definition, mixed $value, mixed $maxMana): int {
    $value ??= 0;
    if (!is_int($value) || $value < ($definition['minimumMana'] ?? 0) || $value > XAR_MAX_INFUSION_MANA)
        throw new RuntimeException('Renseignez une quantité entière de mana autorisée pour cette infusion.', 400);
    if ($value && $definition === null) throw new RuntimeException('L’infusion est interdite pour ce lanceur ou cette compétence.', 400);
    if ($value) applicationAssertInfusionManaLimit($value, $maxMana);
    return $value;
}

function applicationInfusedDamageComponents(array $parts, string $formula, string $type, int $bonus, ?string $element = null): array {
    if ($parts === []) $parts[] = ['type' => $type, 'formula' => $formula, ...($element === null ? [] : ['element'=>$element])];
    $pure = null;
    foreach ($parts as $index => $part) {
        if ($part['type'] === 'ignore' && empty($part['element'])) { $pure = $index; break; }
    }
    if ($pure === null) $parts[] = ['type'=>'ignore', 'formula'=>(string) $bonus];
    else $parts[$pure]['formula'] .= '+' . $bonus;
    if (!validEffectFormula(applicationCombinedDamageFormula($parts))) throw new RuntimeException('La formule de dégâts avec infusion est hors limites.', 400);
    return $parts;
}

function onlineAttackDamageStrikes(array $attack): array {
    $count = max(1,min(10,(int)($attack['damageRepetitions']??1)));
    if ($count === 1) return [$attack];
    $once = $attack['infusion']['bonusOnFirstStrike'] ?? 0;
    $strikes = array_fill(0,$count,$attack);
    if ($once) {
        $strikes[0]['damageComponents'] = applicationInfusedDamageComponents($attack['damageComponents'] ?? [],
            $attack['damageFormula'], $attack['damageType'], $once, applicationDamageElement($attack['damageElement'] ?? null));
    }
    return $strikes;
}

function onlineSharedAttackDamageBatch(array $attack, array &$batches): array {
    $attack['damageRepetitions'] = max(1,min(10,(int)($attack['damageRepetitions']??1)));
    $key = json_encode(canonicalApplicationDomainValue(array_intersect_key($attack, array_flip([
        'damageFormula','damageType','damageElement','damageComponents','damageRepetitions','damagePercent','knockback','infusion',
    ]))),JSON_THROW_ON_ERROR);
    if (isset($batches[$key])) return $batches[$key];
    $draws = [];
    foreach (onlineAttackDamageStrikes($attack) as $strike) {
        $parts = applicationDamageComponents($strike['damageComponents'] ?? []);
        $formulas = $parts === [] ? [$strike['damageFormula']] : array_column($parts,'formula');
        foreach ($formulas as $formula) {
            $rolled = applicationKnockback($strike['knockback'] ?? null) !== null ? evaluateEffectFormula($formula)
                : ($parts === [] ? onlineRollFormulaWithMode($formula,'normal') : onlineRollFormula($formula));
            $draws[] = $rolled;
        }
    }
    return $batches[$key] = ['id'=>'damage-'.randomToken(20),'draws'=>$draws];
}

function onlineStoredAttackDamageDraws(PDO $connection,array &$records,array $pending,array $attack): ?array {
    $batchId = $attack['sharedDamageBatchId'] ?? null;
    if ($batchId === null) return null;
    if (!isset($pending['activity']['payload']) && !isset($records['activity']))
        $records = array_replace($records,applicationDomainRecords($connection,['activity']));
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records,'activity');
    foreach ($activity['attackReceipts'] ?? [] as $receipt) {
        if (($receipt['attack']['id'] ?? '') !== ($attack['sharedDamageAnchorId'] ?? '')) continue;
        $draws = $receipt['sharedDamageBatches'][$batchId] ?? null;
        if (is_array($draws) && $draws !== []) return $draws;
        break;
    }
    throw new RuntimeException('Le jet de dégâts de cette zone n’est plus disponible.',409);
}

function onlineRollAttackDamage(array $attack, array $target, ?callable $rollFormula = null,array $state=[],?array $source=null,?array $sharedDraws=null): array {
    $sceneId = (string)($attack['sceneId'] ?? $state['activeSceneId'] ?? '');
    if($state!==[])$target=applicationEnhancedResistanceTarget($target,$state,$sceneId);
    $acid = $source !== null && applicationHasMolecularAcid($source,$state,$sceneId);
    if ($rollFormula === null && $sharedDraws !== null) {
        $offset = 0;
        $rollFormula = static function(string $formula) use ($sharedDraws,&$offset): array {
            $rolled = $sharedDraws[$offset++] ?? [];
            if (($rolled['formula'] ?? null) !== normalizeEffectFormula($formula))
                throw new LogicException('Le jet de dégâts partagé ne correspond plus à la frappe.');
            return $rolled;
        };
    }
    $strikes = array_map(static fn(array $strike):array=>onlineRollSingleAttackDamage($strike,$target,$rollFormula,$acid),
        onlineAttackDamageStrikes($attack));
    if (count($strikes) === 1) return $strikes[0];
    $damageRows = array_column($strikes, 'damage');
    $raw = array_sum(array_column($damageRows, 'rawDamage'));
    $final = array_sum(array_column($damageRows, 'finalDamage'));
    $elemental = array_sum(array_column($damageRows, 'elementalPreventedDamage'));
    $poisonHealing = array_sum(array_column($damageRows, 'poisonHealing'));
    $components = [];
    $preservePhysicalArmor = ($attack['damageType'] ?? 'physical') === 'physical' && !empty($target['mixturePetrified']);
    $preserveManaception = array_filter($damageRows, 'applicationDamageHasManaception') !== [];
    foreach ($damageRows as $row) {
        array_push($components, ...($row['components'] ?? ($preservePhysicalArmor || $preserveManaception || isset($row['damageElement']) || isset($row['baseDamageBeforeMixture'])
            ? [['type'=>$attack['damageType'] ?? 'physical', ...$row]] : [])));
    }
    return ['rolled'=>[...$strikes[0]['rolled'],'total'=>$raw,'strikes'=>array_column($strikes,'rolled'),'breakdown'=>implode(' ; ',array_map(static fn($strike,$index)=>'Frappe '.($index+1).' : '.$strike['rolled']['breakdown'],$strikes,array_keys($strikes)))],
        'damage'=>['rawDamage'=>$raw,'finalDamage'=>$final,'preventedDamage'=>$raw-$final,'armorPercent'=>$raw?(int)round(100*($raw-$final-$elemental)/$raw):0,'strikes'=>$damageRows,'components'=>$components,...(array_column($damageRows,'elementalPreventedDamage')!==[]?['elementalPreventedDamage'=>$elemental]:[]),
            ...($poisonHealing>0?['poisonHealing'=>$poisonHealing]:[])]];
}
function onlineRollSingleAttackDamage(array $attack, array $target, ?callable $rollFormula = null, bool $acid = false): array {
    $knockbackRoll=null;
    if($rollFormula===null&&applicationKnockback($attack['knockback']??null)!==null)$rollFormula=static fn(string $formula):array=>evaluateEffectFormula($formula);
    $parts = applicationDamageComponents($attack['damageComponents'] ?? []);
    $percent = max(1, min(100, (int) ($attack['damagePercent'] ?? 100)));
    if ($parts === []) {
        $rolled = $rollFormula!==null?$rollFormula($attack['damageFormula']):onlineRollFormulaWithMode($attack['damageFormula'], 'normal');
        $knockbackRoll=applicationDamageKnockbackRoll($attack['knockback']??null,$rolled);
        $type = $attack['damageType'] ?? 'physical';
        $rawDamage = applicationMolecularAttackDamage((int) round(max(0, (int) $rolled['total']) * $percent / 100), $type, $acid);
        return ['rolled' => $rolled, 'damage' => [...onlineTypedDamageSummary($rawDamage, $target,
            $type, $attack['damageElement'] ?? null), ...($knockbackRoll!==null?['knockbackRoll'=>$knockbackRoll]:[])]];
    }
    $rollFormula ??= static fn (string $formula): array => onlineRollFormula($formula);
    $rollMode = 'normal';
    $attempts = [];
    $attemptCount = $rollMode === 'normal' ? 1 : 2;
    for ($attemptIndex = 0; $attemptIndex < $attemptCount; $attemptIndex += 1) {
        $attemptTotal = 0; $attemptBreakdown = []; $attemptComponents = [];
        foreach ($parts as $part) {
            $componentRoll = $rollFormula($part['formula']);
            $knockbackRoll??=applicationDamageKnockbackRoll($attack['knockback']??null,$componentRoll);
            $componentTotal = (int) ($componentRoll['total'] ?? 0);
            $componentBreakdown = (string) ($componentRoll['breakdown'] ?? $componentTotal);
            $attemptTotal += $componentTotal;
            $attemptBreakdown[] = $part['type'] . ': ' . $componentBreakdown;
            $attemptComponents[] = [
                ...$part,
                'total' => $componentTotal,
                'breakdown' => $componentBreakdown,
            ];
        }
        $attempts[] = [
            'total' => $attemptTotal,
            'breakdown' => implode(' ; ', $attemptBreakdown),
            'rawD100' => null,
            'components' => $attemptComponents,
        ];
    }
    $selectedIndex = selectOnlineRollAttemptIndex($attempts, $rollMode);
    $selected = $attempts[$selectedIndex];
    $results = []; $raw = 0; $final = 0; $elemental = 0;
    foreach ($selected['components'] as $component) {
        $rawDamage = applicationMolecularAttackDamage((int) round(max(0, (int) $component['total']) * $percent / 100), $component['type'], $acid);
        $summary = onlineTypedDamageSummary($rawDamage, $target,
            $component['type'], $component['element'] ?? null, ($component['ignoreArmor'] ?? false) === true);
        $results[] = [
            'type' => $component['type'],
            'formula' => $component['formula'],
            'breakdown' => $component['breakdown'],
            ...$summary,
        ];
        $raw += $summary['rawDamage'];
        $final += $summary['finalDamage'];
        $elemental += $summary['elementalPreventedDamage'] ?? 0;
    }
    return ['rolled' => [
            'formula' => applicationCombinedDamageFormula($parts),
            'total' => $selected['total'],
            'breakdown' => $selected['breakdown'],
            'rawD100' => null,
            'rollMode' => $rollMode,
            'selectedIndex' => $selectedIndex,
            'attempts' => $attempts,
        ],
        'damage' => ['rawDamage' => $raw, 'finalDamage' => $final, 'preventedDamage' => $raw - $final, 'armorPercent' => count($results) === 1 ? $results[0]['armorPercent'] : ($raw ? (int) round(100 * ($raw - $final - $elemental) / $raw) : 0), 'components' => $results, ...(array_column($results,'elementalPreventedDamage')!==[]?['elementalPreventedDamage'=>$elemental]:[]), ...($knockbackRoll!==null?['knockbackRoll'=>$knockbackRoll]:[]),
            ...(($poisonHealing=array_sum(array_column($results,'poisonHealing')))>0?['poisonHealing'=>$poisonHealing]:[])]];
}

// Clients 3.2.2 may still send the former five-field ability. Preserve the new
// effect on existing rows; removal of a row remains an explicit deletion.
function preserveApplicationAbilityRows(array $incoming, array $previous): array {
    $byId = array_column($previous, null, 'id');
    return array_map(static function ($entry) use ($byId) {
        if (!is_array($entry)) return $entry;
        $old = $byId[$entry['id'] ?? ''] ?? [];
        $prayer = applicationConfiguredPrayerAbility($old);
        if (($prayer['visualD75'] ?? false) === true && ($entry['effect'] ?? $prayer['effect'] ?? '') === 'movement'
            && empty($entry['manualD100']) && empty($entry['castingStatId']) && ($entry['visualD75'] ?? true) === true) {
            $entry['visualD75'] = true;
            if (!array_key_exists('outcomeMessages', $entry) && array_key_exists('outcomeMessages', $prayer)) {
                $entry['outcomeMessages'] = $prayer['outcomeMessages'];
            }
        }
        if (($entry['effect'] ?? $old['effect'] ?? '') === 'metamorphosis') foreach (['formDurationTurns', 'formBonusHp'] as $field)
            if (!array_key_exists($field, $entry) && array_key_exists($field, $old)) $entry[$field] = $old[$field];
        foreach (['manaCost', 'hpCost', 'fatigueCost','fatigueCostIncludesPassive','mountedMovement','rulePreset', 'restRecharge', 'usesPerRest', 'reusableInTurn', 'difficultyIncrement', 'cooldownRounds', 'castingStatId', 'reducedFailureCooldown', 'image'] as $field) if (!array_key_exists($field, $entry) && array_key_exists($field, $old)) $entry[$field] = $old[$field];
        if (!array_key_exists('completionCue', $entry) && array_key_exists('completionCue', $old)) $entry['completionCue'] = $old['completionCue'];
        if (($entry['effect'] ?? $old['effect'] ?? '') === 'complex' && is_array($old['workflow'] ?? null)
            && (int) ($old['workflow']['version'] ?? 0) > (int) ($entry['workflow']['version'] ?? 0)) $entry['workflow'] = $old['workflow'];
        if (array_key_exists('effect', $entry)) return $entry;
        if (!array_key_exists('effect', $old) && !array_key_exists('damageComponents', $old)) return $entry;
        foreach (['effect', 'attackEnhancement', 'damageComponents', 'damageOverTime', 'damageTargeting', 'areaVariants', 'persistentArea', 'opposition', 'healingFormula', 'healingMode', 'formCharacterId', 'summonLinkedTokenId', 'onHitConditions', 'workflow', 'completionCue', 'formula', 'damageType'] as $field) if (array_key_exists($field, $old)) $entry[$field] = $old[$field];
        return $entry;
    }, $incoming);
}
function preserveApplicationAbilityExtensions(string $key, array $payload, array $previous): array {
    if(str_starts_with($key,'map:')){if(array_key_exists('visionZones',$previous))$payload['visionZones']=$previous['visionZones'];else unset($payload['visionZones']);}
    if (str_starts_with($key, 'token:') && ($previous['immovable'] ?? false) === true && ($payload['immovable'] ?? true) === true
        && (($payload['x'] ?? $previous['x']) != $previous['x'] || ($payload['y'] ?? $previous['y']) != $previous['y'] || ($payload['layerId'] ?? 'ground') !== ($previous['layerId'] ?? 'ground'))) sendError(409, 'Ce pion est inamovible. Désactivez cette option pour le déplacer.', 'token_immovable');
    if (str_starts_with($key, 'character:') || str_starts_with($key, 'token:')) {
        if (is_array($payload['abilities'] ?? null)) $payload['abilities'] = preserveApplicationAbilityRows($payload['abilities'], $previous['abilities'] ?? []);
    }
    if (str_starts_with($key, 'token:') && !array_key_exists('transformation', $payload)
        && is_array($previous['transformation'] ?? null) && ($payload['characterId'] ?? '') === ($previous['characterId'] ?? '')
        && ($payload['followCharacter'] ?? true) !== false && empty($payload['linkedTokenId'])) $payload['transformation'] = $previous['transformation'];
    if ($key === 'activity') {
        // Periodic damage is server owned; an old or modified MJ snapshot cannot reset its counters.
        $payload['damageOverTime'] = is_array($previous['damageOverTime'] ?? null) ? $previous['damageOverTime'] : [];
        $payload['attackEnhancements'] = is_array($previous['attackEnhancements'] ?? null) ? $previous['attackEnhancements'] : [];
        $payload['pendingDotResolutions'] = $previous['pendingDotResolutions'] ?? [];
        $payload['rollRevelations'] = $previous['rollRevelations'] ?? [];
        unset($payload['discordDiceFailures']);
        if (!empty($previous['discordDiceFailures'])) $payload['discordDiceFailures'] = $previous['discordDiceFailures'];
        $privateConcealmentRolls = [];
        foreach ($previous['rolls'] ?? [] as $roll) {
            if (($roll['rollOptionId'] ?? '') === 'concealment' && is_string($roll['id'] ?? null)) $privateConcealmentRolls[$roll['id']] = $roll;
        }
        foreach ($payload['rolls'] ?? [] as $index => $roll) {
            if (isset($privateConcealmentRolls[$roll['id'] ?? ''])) $payload['rolls'][$index] = $privateConcealmentRolls[$roll['id']];
        }
        $removedGuards = [];
        foreach ($previous['resourceReceipts'] ?? [] as $receipt) if (($receipt['kind'] ?? '') === 'combat-effect' && ($receipt['result']['kind'] ?? '') === 'guard' && ($receipt['result']['decision'] ?? '') === 'remove') $removedGuards[$receipt['result']['effectId']] = true;
        if (is_array($payload['nextAttackGuards'] ?? null)) $payload['nextAttackGuards'] = array_values(array_filter($payload['nextAttackGuards'], static fn ($guard): bool => !isset($removedGuards[$guard['id'] ?? ''])));
        $payload['nextAttackGuards']=[...array_values(array_filter($payload['nextAttackGuards']??[],static fn($g)=>!isset(applicationStackableEffects()[$g['effectId']??'']))),...array_values(array_filter($previous['nextAttackGuards']??[],static fn($g)=>isset(applicationStackableEffects()[$g['effectId']??''])))];
        // Older client normalizers cannot represent casting receipts. Preserve
        // immutable, unexpired authority receipts across their activity writes.
        $now = (int) floor(microtime(true) * 1000);
        $serverReceiptKinds = ['ability-check', 'ability-cast', 'ability-workflow', 'ability-validation', 'ability-cooldown', 'attack-series', 'planned-strikes', 'token-roll', 'combat-effect', 'effect-stack', 'manual-hp-effect', 'shortcut-roll', 'character-create', 'timer-create', 'token-clone', 'token-reinforcement', 'studio-conversation-create', 'map-time-weather', 'item-command', 'passage-command', 'luck-reset', 'strategy-break', 'chrono', 'table-tokens', 'experimental-mixture'];
        $receipts = [];
        foreach ($payload['resourceReceipts'] ?? [] as $receipt) if (is_array($receipt) && !in_array($receipt['kind'] ?? '', $serverReceiptKinds, true) && ($receipt['expiresAt'] ?? 0) > $now) $receipts[$receipt['requestId'] ?? ''] = $receipt;
        foreach ($previous['resourceReceipts'] ?? [] as $receipt) if (is_array($receipt) && in_array($receipt['kind'] ?? '', $serverReceiptKinds, true) && ($receipt['expiresAt'] ?? 0) > $now) $receipts[$receipt['requestId'] ?? ''] = $receipt;
        if (count($receipts) + count($payload['pendingAbilityCasts'] ?? $previous['pendingAbilityCasts'] ?? []) > XAR_RESOURCE_RECEIPT_MAXIMUM) sendError(409, 'Le journal de sécurité des compétences est plein.', 'ability_receipt_capacity');
        if (array_key_exists('resourceReceipts', $payload) || $receipts !== []) $payload['resourceReceipts'] = array_values($receipts);
        // A stale client must never erase or rewind an authoritative workflow.
        $executions = [];
        foreach (normalizeApplicationComplexAbilityExecutions($previous['abilityExecutions'] ?? []) as $execution) $executions[$execution['id']] = $execution;
        foreach (normalizeApplicationComplexAbilityExecutions($payload['abilityExecutions'] ?? []) as $execution) {
            $old = $executions[$execution['id']] ?? null;
            // Existing workflows are command-owned; table snapshots cannot
            // restore spent charges by claiming an equal or newer revision.
            if (!is_array($old)) $executions[$execution['id']] = $execution;
        }
        if (array_key_exists('abilityExecutions', $payload) || $executions !== []) {
            $payload['abilityExecutions'] = trimApplicationComplexAbilityExecutions(array_values($executions));
        }
        $weaponTimers=array_values(array_filter($previous['actionTimers']??[],static fn($timer)=>($timer['kind']??'')==='weapon-turn-limit'));$weaponTimerIds=array_column($weaponTimers,'id');
        $payload['actionTimers']=[...array_values(array_filter($payload['actionTimers']??[],static fn($timer)=>($timer['kind']??'')!=='weapon-turn-limit'&&!in_array($timer['id']??'',$weaponTimerIds,true))),...$weaponTimers];
        $payload['actionTimerTombstones']=array_values(array_filter($payload['actionTimerTombstones']??[],static fn($timer)=>!in_array($timer['id']??'',$weaponTimerIds,true)));
        $timers = array_column($previous['actionTimers'] ?? [], null, 'id');
        foreach ($payload['actionTimers'] ?? [] as $index => $timer) {
            $old = $timers[$timer['id'] ?? ''] ?? [];
            foreach (['abilityId', 'characterId', 'tokenId', 'restRecharge', 'restUseCount', 'restUseLimit', 'reusableInTurn', 'turnKey', 'useCount', 'cooldownActive'] as $field) if (!array_key_exists($field, $timer) && array_key_exists($field, $old)) $payload['actionTimers'][$index][$field] = $old[$field];
        }
        $attacks = array_column($previous['pendingAttacks'] ?? [], null, 'id');
        foreach ($previous['attackReceipts'] ?? [] as $r) if (is_array($r['attack'] ?? null)) $attacks[$r['attack']['id'] ?? ''] = $r['attack'];
        $preserve = static function ($attack) use ($attacks) {
            if (!is_array($attack)) return $attack;
            $old = $attacks[$attack['id'] ?? ''] ?? [];
            if (($old['visibility'] ?? '') === 'gm') $attack['visibility'] = 'gm';
            if (is_array($attack['opposition'] ?? null) && isset($old['opposition']['accountId'])) {
                $attack['opposition']['accountId'] = $old['opposition']['accountId'];
            }
            foreach (['onHitConditions', 'effectsApplied', 'damageComponents', 'damageOverTime', 'dotApplied', 'areaRadiusCells', 'areaAnchorOnly', 'areaGate', 'areaGateParentId', 'oppositionAbility', 'reflection', 'damageModifier', 'validationKind', 'provisionalStatus'] as $field) {
                if (!array_key_exists($field, $attack) && array_key_exists($field, $old)) $attack[$field] = $old[$field];
            }
            foreach (['weaponDamageOverTime', 'weaponDotApplied'] as $field) {
                if (array_key_exists($field, $old)) $attack[$field] = $old[$field];
                else unset($attack[$field]);
            }
            if (($old['attackKind'] ?? '') === 'custom') $attack['attackKind'] = 'custom';
            // A 3.2.16 activity snapshot knows the attack objects but not the
            // complete canonical roll presentation added in 3.2.17. Keep
            // those authoritative fields when that client writes the same
            // pending attack or receipt back without them.
            foreach (['hit', 'opposition'] as $rollKey) {
                if (!is_array($attack[$rollKey] ?? null) || !is_array($old[$rollKey] ?? null)) continue;
                foreach (['label', 'characterName', 'formula', 'total', 'rollMode', 'selectedIndex', 'attempts'] as $field) {
                    if (!array_key_exists($field, $attack[$rollKey]) && array_key_exists($field, $old[$rollKey])) {
                        $attack[$rollKey][$field] = $old[$rollKey][$field];
                    }
                }
            }
            foreach (['hitRoll', 'oppositionRoll', 'damageRoll'] as $rollKey) {
                if (!array_key_exists($rollKey, $attack) && is_array($old[$rollKey] ?? null)) $attack[$rollKey] = $old[$rollKey];
            }
            if (is_array($attack['damage'] ?? null) && is_array($old['damage'] ?? null)) {
                foreach (['rollId', 'total', 'rollMode', 'selectedIndex', 'attempts'] as $field) {
                    if (!array_key_exists($field, $attack['damage']) && array_key_exists($field, $old['damage'])) {
                        $attack['damage'][$field] = $old['damage'][$field];
                    }
                }
            }
            return $attack;
        };
        if (isset($payload['pendingAttacks'])) $payload['pendingAttacks'] = array_map($preserve, $payload['pendingAttacks']);
        foreach ($payload['attackReceipts'] ?? [] as $index => $receipt) if (isset($receipt['attack'])) $payload['attackReceipts'][$index]['attack'] = $preserve($receipt['attack']);
    }
    return $payload;
}
