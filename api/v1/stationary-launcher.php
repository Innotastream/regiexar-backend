<?php
declare(strict_types=1);

const XAR_STATIONARY_LAUNCHER_FATIGUE = 5;

function applicationIsStationaryLauncherId(mixed $id): bool
{
    return in_array($id, ['ability-4a33c46a-af3f-4c90-b504-23f1a493c597', 'leihr-lanceur-stationnaire'], true);
}

function applicationIsStationaryLauncherAbility(array $ability): bool
{
    return ($ability['device']['kind'] ?? '') === 'launcher' && applicationIsStationaryLauncherId($ability['id'] ?? null);
}

function applicationIsStationaryLauncherDevice(array $device): bool
{
    return ($device['definition']['kind'] ?? '') === 'launcher' && applicationIsStationaryLauncherId($device['abilityId'] ?? null);
}

function applicationConfiguredStationaryLauncherAbility(array $ability): array
{
    if (!applicationIsStationaryLauncherAbility($ability)) return $ability;
    return [...$ability,'restRecharge'=>'none','usesPerCombat'=>0,'cooldownRounds'=>0,
        'reusableInTurn'=>false,'difficultyIncrement'=>0,'reducedFailureCooldown'=>false,
        'fatigueCost'=>XAR_STATIONARY_LAUNCHER_FATIGUE,'fatigueCostIncludesPassive'=>true];
}

function applicationStationaryLauncherCycle(array $state, string $unitId, string $operation): ?array
{
    $clock = $state['initiative'] ?? [];
    if (($clock['active'] ?? false) !== true) return null;
    $cycle = ['sceneId'=>$state['activeSceneId'],'combatId'=>(string)($clock['combatId']??''),
        'turnSerial'=>max(0,(int)($clock['turnSerial']??0)),'packed'=>false,'placed'=>false];
    foreach ($state['devices']['devices'] ?? [] as $device) {
        $previous=$device['packCycle']??[];
        if (($device['creatorCharacterId']??'')!==$unitId || !applicationIsStationaryLauncherDevice($device)
            || ($previous['sceneId']??null)!==$cycle['sceneId'] || ($previous['combatId']??null)!==$cycle['combatId']
            || ($previous['turnSerial']??null)!==$cycle['turnSerial']) continue;
        $cycle['packed']=$cycle['packed']||$previous['packed'];
        $cycle['placed']=$cycle['placed']||$previous['placed'];
    }
    if ($cycle[$operation]) dsError($operation==='packed'
        ? 'Cette unité a déjà ramassé le lanceur pendant ce tour.'
        : 'Cette unité a déjà posé le lanceur pendant ce tour.');
    $cycle[$operation]=true;
    return $cycle;
}

function applicationStationaryLauncherFatigue(array $state, array $owner, array $token, int $alreadyPaid=0): int
{
    $cost=max(0,XAR_STATIONARY_LAUNCHER_FATIGUE-$alreadyPaid);
    $fatigue=normalizeApplicationFatigue($owner['fatigue']??null);
    $reserved=applicationReservedOverdriveFatigue($token,$state,$state['activeSceneId']);
    if ($cost>0 && $fatigue['current']+$reserved+$cost>150)
        dsError('Fatigue trop élevée pour poser le lanceur. La pose coûte 5 fatigue.');
    return $cost;
}

function applicationPayStationaryLauncherPlacement(array &$state, array &$owner, array $token, int $alreadyPaid=0): int
{
    $cost=applicationStationaryLauncherFatigue($state,$owner,$token,$alreadyPaid);
    if ($cost>0) {
        $owner['fatigue']=normalizeApplicationFatigue($owner['fatigue']??null);
        $owner['fatigue']['current']+=$cost;
        persistUnitResources($state,$owner);
    }
    return max(0,$alreadyPaid)+$cost;
}

function applicationApplyStationaryLauncherHandling(array &$state, array &$device, array &$owner, array $token, bool $placed): ?array
{
    if (!applicationIsStationaryLauncherDevice($device)) return null;
    $cycle=applicationStationaryLauncherCycle($state,$owner['id'],$placed?'placed':'packed');
    $fatigue=$placed?applicationPayStationaryLauncherPlacement($state,$owner,$token):0;
    if ($cycle!==null) $device['packCycle']=$cycle;
    return ['unitName'=>$owner['name']??'Lanceur stationnaire','placed'=>$placed,'fatigueGained'=>$fatigue];
}
