<?php

declare(strict_types=1);

define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-lifecycle.php';

function attackSeriesFixture(string $stage, int $count = 3, int $hp = 40): array
{
    $db = fixture();
    $targetKey = 'token:scene-one:token-monster';
    $db->put($targetKey, [...$db->payload($targetKey), 'hp'=>$hp, 'specialSuccessStock'=>1, 'stats'=>[
        ['id'=>'character-stat-force', 'label'=>'Force', 'value'=>'70'],
    ]]);
    $executionId = 'execution-series-fixture-01';
    $activity = $db->payload('activity');
    $attacks = [];
    for ($index = 1; $index <= $count; $index++) {
        $attack = [
            'id'=>'attack-series-fixture-0'.$index, 'requestId'=>'series-attack-source-0'.$index,
            'sceneId'=>'scene-one', 'layerId'=>'ground', 'complexExecutionId'=>$executionId,
            'sourceTokenId'=>'token-player', 'sourceName'=>'Personnage', 'targetTokenId'=>'token-monster',
            'targetName'=>'Créature', 'attackName'=>'Rafale', 'accountId'=>'account-gm', 'attackerRole'=>'gm',
            'playerName'=>'MJ test', 'status'=>$stage, 'damageType'=>'ignore', 'damageFormula'=>'4',
            'damageRollMode'=>'normal', 'visibility'=>'public',
            'hit'=>['raw'=>45,'outcome'=>classifyOnlineD100Outcome(45, 70)],
        ];
        if ($stage === 'pending') {
            $attack['finalDamage'] = 4;
            $attack['damage'] = ['formula'=>'4','breakdown'=>'4','rawDamage'=>4,'armorPercent'=>0,'preventedDamage'=>0,'finalDamage'=>4];
        }
        $attacks[] = $attack;
        $activity['attackReceipts'][] = ['requestId'=>$attack['requestId'], 'accountId'=>'account-gm', 'expiresAt'=>PHP_INT_MAX, 'attack'=>$attack];
    }
    $activity['pendingAttacks'] = $attacks;
    $activity['abilityExecutions'] = [[
        'id'=>$executionId, 'status'=>'completed', 'currentStepIndex'=>1, 'sceneId'=>'scene-one', 'sourceName'=>'Personnage', 'sourceTokenId'=>'token-player', 'abilityId'=>'ability-series', 'abilityName'=>'Rafale',
        'workflow'=>['steps'=>[['id'=>'strikes', 'type'=>'attack-chain']]],
        'stepStates'=>['strikes'=>['attacks'=>array_map(static fn(array $attack): array => ['requestId'=>$attack['requestId']], $attacks)]],
    ]];
    $db->put('activity', $activity);
    return [$db, [
        'requestId'=>'series-confirmed-batch-001', 'executionId'=>$executionId, 'sceneId'=>'scene-one', 'layerId'=>'ground',
        'attackIds'=>array_column($attacks, 'id'), 'confirmed'=>true, 'decision'=>$stage === 'pending' ? 'approve' : 'skip',
    ], $targetKey];
}

[$db, $args, $targetKey] = attackSeriesFixture('pending');
$before = $db->domains;
foreach ([
    [[...$args,'attackIds'=>array_reverse($args['attackIds'])],409,'stale_attack_series'],
    [[...$args,'attackIds'=>array_slice($args['attackIds'],0,2)],409,'stale_attack_series'],
    [[...$args,'layerId'=>'upper'],409,'stale_attack_series'],
    [[...$args,'confirmed'=>false],400,'invalid_attack_series'],
    [[...$args,'abilityId'=>'parade'],400,'invalid_attack_series'],
] as [$bad, $status, $code]) {
    $rejected = runCommand($db, 'token.attack.series', $bad, true, 'account-gm');
    requireTactical($rejected->status === $status && $rejected->body['code'] === $code && $db->domains === $before,
        'A modified group or invalid decision leaves the series unchanged: ' . $code);
}
requireTactical(runCommand($db, 'token.attack.series', $args)->status === 403 && $db->domains === $before,
    'Only an effective GM can process pending strikes as a series.');
$startRevision = $db->revision;
$answer = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($answer->status === 200 && $answer->body['revision'] === $startRevision + 1
    && array_column($answer->body['attacks'], 'id') === $args['attackIds']
    && array_column($answer->body['attacks'], 'status') === ['applied','applied','applied']
    && $db->payload($targetKey)['hp'] === 28 && $db->payload('activity')['pendingAttacks'] === [],
    'Three approved strikes use each successive HP value and share one revision: ' . $answer->getMessage());
$activity = $db->payload('activity');
$receipt = $activity['resourceReceipts'][0];
requireTactical($receipt['kind'] === 'attack-series' && $receipt['result']['attacks'] === $answer->body['attacks']
    && !isset($receipt['result']['discordContent']) && ($activity['abilityExecutions'][0]['compactDiscordSent'] ?? false),
    'The compact series receipt excludes Discord, which is marked once at completion.');
$replay = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($replay->body['deduplicated'] === true && $replay->body['attacks'] === $answer->body['attacks']
    && $replay->body['revision'] === $answer->body['revision'] && $db->payload('activity') === $activity,
    'The same owner replays the compact result even after the displayed group closed.');
requireTactical(runCommand($db, 'token.attack.series', [...$args,'layerId'=>'upper'], true, 'account-gm')->body['code'] === 'attack_series_request_mismatch'
    && runCommand($db, 'token.attack.series', $args, true, 'account-other-gm')->status === 403,
    'Receipts bind the entire request to the initiating effective GM.');

[$db, $args, $targetKey] = attackSeriesFixture('pending', 3, 3);
$answer = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($answer->status === 200 && array_column($answer->body['attacks'], 'id') === [$args['attackIds'][0]]
    && ($answer->body['stopped']['attackId'] ?? null) === $args['attackIds'][1] && $db->payload($targetKey)['hp'] === -1
    && array_column($db->payload('activity')['pendingAttacks'], 'id') === array_slice($args['attackIds'], 1),
    'A defeated target stops a pending approval series at the exact first invalid strike: ' . $answer->getMessage());
$replay = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($replay->status === 200 && $replay->body['deduplicated'] === true && $replay->body['stopped'] === $answer->body['stopped']
    && $db->payload($targetKey)['hp'] === -1, 'Replaying a stopped approval leaves the committed prefix intact.');

[$db, $args, $targetKey] = attackSeriesFixture('pending');
$activity = $db->payload('activity');
$activity['pendingAttacks'][1]['validationKind'] = 'reaction';
$db->put('activity', $activity);
$answer = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($answer->status === 409 && $answer->body['code'] === 'attack_series_individual_approval_required'
    && $db->payload($targetKey)['hp'] === 40, 'A real reaction keeps the entire plan on the individual path.');

[$db, $args, $targetKey] = attackSeriesFixture('awaiting-opposition', 3, 3);
$answer = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($answer->status === 200 && array_column($answer->body['attacks'], 'status') === ['applied','cancelled','cancelled']
    && $db->payload($targetKey)['hp'] === -1 && $db->payload($targetKey)['specialSuccessStock'] === 1,
    'A skip applies the first hit and cancels remaining defenses only after strictly negative HP: ' . $answer->getMessage());

[$db, $args, $targetKey] = attackSeriesFixture('awaiting-opposition', 3, 4);
$answer = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($answer->status === 200 && array_column($answer->body['attacks'], 'status') === ['applied','applied','cancelled']
    && $db->payload($targetKey)['hp'] === -4,
    'The zero-HP boundary permits the existing no-defense hit before later cancellation.');

[$db, $args, $targetKey] = attackSeriesFixture('awaiting-opposition', 4);
$activity = $db->payload('activity');
$reserved = ['defenseStatId'=>'character-stat-force', 'defenseRollMode'=>'disadvantage'];
$activity['pendingAttacks'][1] += $reserved;
$activity['attackReceipts'][1]['attack'] += $reserved;
$db->put('activity', $activity);
$rollArgs = [...$args,'decision'=>'roll','statId'=>'character-stat-force','jokerCount'=>1,'rollMode'=>'advantage'];
$answer = runCommand($db, 'token.attack.series', $rollArgs, true, 'account-gm');
requireTactical($answer->status === 200 && $db->payload($targetKey)['specialSuccessStock'] === 0,
    'The series consumes the chosen Joker exactly once: ' . $answer->getMessage());
$parries = array_column($answer->body['attacks'], 'opposition');
requireTactical(array_column($parries, 'rollMode') === ['normal', 'disadvantage', 'advantage', 'normal']
    && array_map(static fn(array $parry): int => count($parry['attempts']), $parries) === [1,2,2,1]
    && array_key_exists('rawD100', $parries[0]['attempts'][0]) && $parries[0]['attempts'][0]['rawD100'] === null,
    'The reserved mode and the Joker leave the selected paired d100 for the next eligible roll.');
$replay = runCommand($db, 'token.attack.series', $rollArgs, true, 'account-gm');
requireTactical($replay->body['deduplicated'] === true && $replay->body['attacks'] === $answer->body['attacks']
    && $db->payload($targetKey)['specialSuccessStock'] === 0, 'Replaying the series returns the original dice and spends no Joker.');

[$db, $args, $targetKey] = attackSeriesFixture('awaiting-opposition');
$db->put($targetKey, [...$db->payload($targetKey), 'controllerPlayerId'=>'account-defender']);
$answer = runCommand($db, 'token.attack.series', $args, true, 'account-gm');
requireTactical($answer->status === 403 && count($db->payload('activity')['pendingAttacks']) === 3,
    'The grouped monster control does not take over a player-controlled defense.');

[$db, $args, $targetKey] = attackSeriesFixture('awaiting-opposition');
$before = $db->domains;
$tooMany = runCommand($db, 'token.attack.series', [...$args,'decision'=>'roll','statId'=>'character-stat-force','jokerCount'=>2], true, 'account-gm');
requireTactical($tooMany->status === 409 && $tooMany->body['code'] === 'joker_stock_empty' && $db->domains === $before,
    'A stale Joker stock aborts the transaction and restores the first debit.');

echo 'Séries groupées PHP : ' . $GLOBALS['checks'] . " contrôles réussis\n";
