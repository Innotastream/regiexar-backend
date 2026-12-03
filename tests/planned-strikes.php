<?php

declare(strict_types=1);

define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-lifecycle.php';

function plannedStrikeFixture(string $awareness = 'none', array $sequence = ['token-monster','token-monster-two','token-monster']): array
{
    $db = fixture();
    $executionId = 'execution-planned-fixture-01';
    $ability = 'ability-planned-fixture';
    $state = ['allocations'=>[], 'defenseTokenIds'=>[], 'attackPlan'=>[]];
    foreach (array_count_values($sequence) as $tokenId => $count) $state['allocations'][] = ['tokenId'=>$tokenId,'count'=>$count];
    foreach ($sequence as $tokenId) $state['attackPlan'][] = ['tokenId'=>$tokenId,'attackId'=>$ability,'statId'=>'','opposed'=>false,'configured'=>true];
    $activity = $db->payload('activity');
    $activity['abilityExecutions'] = [normalizeApplicationComplexAbilityExecution([
        'id'=>$executionId,'status'=>'active','sceneId'=>'scene-one','layerId'=>'ground','revision'=>2,'currentStepIndex'=>1,
        'controllerAccountId'=>'account-player','sourceTokenId'=>'token-player','characterId'=>'character-player',
        'sourceName'=>'Personnage','abilityId'=>$ability,'abilityName'=>'Valse fictive',
        'workflow'=>['version'=>8,'steps'=>[
            ['id'=>'targets','type'=>'targets','title'=>'Cibles','allocationTotal'=>count($sequence),'maxTargets'=>4,'minTargets'=>1],
            ['id'=>'strikes','type'=>'allocated-attacks','title'=>'Frappes','sourceStepId'=>'targets','awarenessMode'=>$awareness,
                'awarenessStatId'=>'character-stat-instinct','damageMode'=>'configured','hitMode'=>'automatic',
                'damageComponents'=>[['type'=>'ignore','formula'=>'4']]],
        ]],
        'stepStates'=>['targets'=>$state],
    ])];
    $db->put('activity', $activity);
    return [$db, ['action'=>'planned-strikes','executionId'=>$executionId,'expectedRevision'=>2,
        'requestId'=>'planned-test-request-0001','rollMode'=>'advantage']];
}

[$db, $args] = plannedStrikeFixture();
$before = $db->domains;
$startRevision = $db->revision;
$answer = runCommand($db, 'ability.complex', $args, false, 'account-player');
requireTactical($answer->status === 200 && $answer->body['revision'] === $startRevision + 1
    && $answer->body['execution']['status'] === 'completed'
    && array_column($answer->body['attacks'], 'targetTokenId') === ['token-monster','token-monster-two','token-monster'],
    'All planned attacks are confirmed in the original order in one mutation: ' . $answer->getMessage());
$execution = $db->payload('activity')['abilityExecutions'][0];
requireTactical($db->payload('token:scene-one:token-monster')['hp'] === 32
    && $db->payload('token:scene-one:token-monster-two')['hp'] === 31
    && $execution['revision'] === 8 && !isset($answer->body['rollModeResult']),
    'Each strike reads the current staged HP and configured attacks consume no selected roll mode.');
$confirmed = array_merge(...array_column($execution['stepStates']['strikes']['targets'], 'attacks'));
requireTactical(count($confirmed) === 3 && count($db->payload('activity')['attackReceipts']) === 3
    && count($db->payload('activity')['resourceReceipts']) === 1,
    'The execution and canonical strike receipts agree and no extra workflow receipt remains.');
$after = $db->domains;
$replay = runCommand($db, 'ability.complex', $args);
requireTactical($replay->status === 200 && $replay->body['deduplicated'] === true && $db->domains === $after
    && array_column($replay->body['attacks'], 'id') === array_column($answer->body['attacks'], 'id'),
    'A reply lost after commit is reconstructed without replaying a strike.');
requireTactical(runCommand($db, 'ability.complex', [...$args,'rollMode'=>'normal'])->body['code'] === 'planned_strikes_request_mismatch'
    && runCommand($db, 'ability.complex', $args, true, 'account-player')->status === 409
    && runCommand($db, 'ability.complex', $args, false, 'account-other')->status === 403
    && $db->domains === $after, 'The planned receipt binds identity, role, mode and exact request.');

[$db, $args] = plannedStrikeFixture();
$targetKey = 'token:scene-one:token-monster';
$target = $db->payload($targetKey);
$db->put($targetKey, [...$target,'x'=>95]);
$before = $db->domains;
$answer = runCommand($db, 'ability.complex', $args);
requireTactical($answer->status === 409 && $db->domains === $before && !$db->inTransaction(),
    'If the first strike is refused after target preparation the entire command rolls back.');

[$db, $args] = plannedStrikeFixture('none', ['token-monster', 'token-monster', 'token-monster-two']);
$target = $db->payload($targetKey);
$db->put($targetKey, [...$target,'hp'=>1]);
$answer = runCommand($db, 'ability.complex', $args);
$execution = $db->payload('activity')['abilityExecutions'][0];
requireTactical($answer->status === 200 && count($answer->body['attacks']) === 1
    && ($answer->body['stopped']['code'] ?? null) === 'target_already_defeated'
    && $db->payload($targetKey)['hp'] === -3 && $db->payload('token:scene-one:token-monster-two')['hp'] === 35
    && count($db->payload('activity')['attackReceipts']) === 1 && $execution['revision'] === 4
    && empty($execution['stepStates']['strikes']['pendingTargetTokenId'])
    && empty($execution['stepStates']['strikes']['attackRequestId']),
    'A rejected second strike retains the confirmed first strike, with neither a reservation nor a receipt for the second: ' . $answer->getMessage());
$retry = runCommand($db, 'ability.complex', $args);
requireTactical($retry->status === 200 && $retry->body['deduplicated'] === true
    && $retry->body['stopped'] === $answer->body['stopped'] && $db->payload($targetKey)['hp'] === -3,
    'A retry preserves the exact stop and the original strike.');

[$db, $args] = plannedStrikeFixture('once');
$before = $db->domains;
$blocked = runCommand($db, 'ability.complex', $args);
requireTactical($blocked->status === 409 && $blocked->body['code'] === 'complex_planned_strikes_not_ready'
    && $db->domains === $before, 'The batch never substitutes for an unplayed vigilance roll.');
$activity = $db->payload('activity');
$activity['abilityExecutions'][0]['stepStates']['strikes']['targets'] = [
    ['tokenId'=>'token-monster','targetName'=>'Créature','attackCount'=>2,'awarenessRolls'=>[['total'=>41,'success'=>true]],
        'aware'=>true,'awarenessRolled'=>true,'attacks'=>[]],
    ['tokenId'=>'token-monster-two','targetName'=>'Seconde créature','attackCount'=>1,'awarenessRolls'=>[['total'=>57,'success'=>false]],
        'aware'=>false,'awarenessRolled'=>true,'attacks'=>[]],
];
$db->put('activity', $activity);
$alreadyRolled = runCommand($db, 'ability.complex', $args);
requireTactical($alreadyRolled->status === 200 && $alreadyRolled->body['execution']['status'] === 'completed'
    && count($alreadyRolled->body['attacks']) === 3 && empty($alreadyRolled->body['stopped']),
    'Already decided awareness preserves the authorized static series: ' . $alreadyRolled->getMessage());

[$db, $args] = plannedStrikeFixture();
$activity = $db->payload('activity');
$original = $activity['abilityExecutions'][0];
$hit = static fn(int $raw): array => ['rawD100'=>$raw,'total'=>$raw,'formula'=>'1d100','breakdown'=>'['.$raw.']',
    'statId'=>'character-stat-force','threshold'=>70,'success'=>true,'outcomeDetails'=>classifyOnlineD100Outcome($raw, 70)];
$chain = [
    'type'=>'attack-chain','id'=>'chain','title'=>'Chaîne fictive','count'=>3,'resolutionMode'=>'batch','targetMode'=>'once',
    'statId'=>'character-stat-force','damageMode'=>'configured','damageComponents'=>[['type'=>'ignore','formula'=>'4']],
];
$chainState = [
    'plan'=>['targetTokenId'=>'token-monster','attackId'=>$original['abilityId'],'attackKind'=>'ability','configured'=>true,
        'statId'=>'character-stat-force','opposed'=>false],
    'attacks'=>[],'rolls'=>[$hit(40),$hit(43),$hit(45)],'batchReady'=>true,'awaitingAttack'=>true,'queuedAttackCount'=>3,
    'gateAt'=>applicationResourceReceiptClock() - 10,
];
$workflow = ['version'=>8,'steps'=>[$chain]];
$activity['abilityExecutions'][0] = normalizeApplicationComplexAbilityExecution([...$original,
    'currentStepIndex'=>0,'workflow'=>$workflow,'stepStates'=>['chain'=>$chainState]]);
$db->put('activity',$activity);
$answer = runCommand($db, 'ability.complex', $args, true, 'account-gm');
requireTactical($answer->status === 200 && $answer->body['execution']['status'] === 'completed'
    && array_column(array_column($answer->body['attacks'], 'hit'), 'raw') === [40,43,45]
    && $db->payload('token:scene-one:token-monster')['hp'] === 28 && !isset($answer->body['rollModeResult']),
    'An already rolled chain reuses its prepared d100 values rather than consuming the selected mode: ' . $answer->getMessage());

[$db, $args] = plannedStrikeFixture();
$activity = $db->payload('activity');
$chain['oppositionMode'] = 'once';
$chainState['plan']['opposed'] = true;
$activity['abilityExecutions'][0] = normalizeApplicationComplexAbilityExecution([...$original,
    'currentStepIndex'=>0,'workflow'=>['version'=>8,'steps'=>[$chain]],
    'stepStates'=>['chain'=>$chainState],'openingOppositionMode'=>'manual']);
$db->put('activity',$activity);
$answer = runCommand($db, 'ability.complex', $args, true, 'account-gm');
requireTactical($answer->status === 200 && $answer->body['execution']['status'] === 'active'
    && array_column($answer->body['attacks'], 'status') === ['awaiting-opposition']
    && count($db->payload('activity')['attackReceipts']) === 1,
    'A prepared chain still waits for the real first opposition before sending any later strike.');

[$db, $args] = plannedStrikeFixture();
$activity = $db->payload('activity');
$execution = $activity['abilityExecutions'][0];
$execution['workflow']['steps'][1]['damageMode'] = 'weapon';
$execution['workflow']['steps'][1]['damageComponents'] = [];
foreach ($execution['stepStates']['targets']['attackPlan'] as &$plan) {
    $plan['attackId'] = 'planned-weapon-one';
    $plan['statId'] = 'character-stat-force';
    $plan['configured'] = false;
}
unset($plan);
$activity['abilityExecutions'][0] = $execution;
$db->put('activity',$activity);
$character = $db->payload('character:character-player');
$character['weaponText'] = 'Épée fictive / 1d2';
$character['weaponAttacks'] = [['id'=>'planned-weapon-one','name'=>'Épée fictive','formula'=>'1d2','damageType'=>'physical','reach'=>'ranged']];
$db->put('character:character-player',$character);
$answer = runCommand($db, 'ability.complex', $args, true, 'account-gm');
$hitModes = array_column(array_column($answer->body['attacks'] ?? [], 'hit'), 'rollMode');
requireTactical($answer->status === 200 && $hitModes === ['advantage','normal','normal']
    && count($answer->body['rollModeResult']['attempts']) === 2 && $answer->body['rollModeResult']['rollMode'] === 'advantage',
    'Only the first true new weapon hit consumes the selected roll mode: ' . $answer->getMessage());

echo 'Frappes planifiées PHP : ' . $GLOBALS['checks'] . " contrôles réussis\n";
