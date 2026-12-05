<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-special-effects.php';

$db = specialFixture();
$abilityId = 'ability-emosphere-6a5b9f30-448f-4096-9c4b-49e02941ead2';
$ability = ['id' => $abilityId, 'name' => 'Hémo-sphère de recette', 'effect' => 'complex',
    'formula' => '0', 'castingStatId' => '', 'fatigueCost' => 5, 'cooldownRounds' => 3,
    'restRecharge' => 'long', 'usesPerRest' => 2, 'workflow' => ['version' => 8, 'steps' => [[
        'id' => 'orbs', 'type' => 'counter', 'initial' => 2, 'maximum' => 3, 'combatPersistent' => true,
        'spendOptions' => [['id' => 'shield', 'label' => 'Protection', 'cost' => 1,
            'effect' => ['kind' => 'guard', 'percent' => 25, 'trigger' => 'damage', 'persistAfterEnd' => true]]],
    ]]]];
$sheet = $db->payload('character:character-player');
$db->put('character:character-player', [...$sheet, 'abilities' => [$ability]]);
$db->put('initiative:scene-one', ['active' => false, 'round' => 1]);
$db->put('scene-index', ['order' => ['scene-one', 'scene-two']]);
$db->put('scene:scene-two', ['metadata' => ['id' => 'scene-two', 'name' => 'Scène secondaire fictive']]);
$db->put('map:scene-two', $db->payload('map:scene-one'));
$db->put('initiative:scene-two', ['active' => false, 'round' => 1]);
$original = $db->payload('token:scene-one:token-player');
foreach (['alias-two', 'alias-another'] as $alias) {
    $db->put('token:scene-two:'.$alias, [...$original, 'id' => $alias]);
}
$cloneId = 'legacy-clone';
$db->put('token:scene-two:'.$cloneId, [...$original, 'id' => $cloneId, 'followCharacter' => false,
    'cloneSourceTokenId' => $original['id'], 'abilities' => [$ability], 'fatigue' => ['current' => 0, 'max' => 150]]);
$db->put('token-index:scene-two', ['order' => ['alias-two', 'alias-another', $cloneId]]);

$start = static fn(string $scene, string $source, string $id): TestResponse => runCommand($db, 'ability.complex',
    ['action' => 'start', 'sceneId' => $scene, 'layerId' => 'ground', 'sourceTokenId' => $source,
        'abilityId' => $abilityId, 'requestId' => $id]);
$activity = static fn(): array => $db->payload('activity');
$first = $start('scene-one', 'token-player', 'rest-sphere-first-cast');
specialCheck($first->status === 200 && ($first->body['cast']['restUseCount'] ?? null) === 1,
    'The first linked cast spends one use: '.json_encode($first->body));
$beforeOrbs = $activity()['actionTimers'];
$guard = runCommand($db, 'ability.complex', ['action' => 'command', 'executionId' => $first->body['execution']['id'],
    'expectedRevision' => $first->body['execution']['revision'], 'requestId' => 'rest-sphere-first-shield',
    'command' => ['action' => 'counter-spend', 'optionId' => 'shield', 'targetTokenId' => 'token-monster']]);
specialCheck($guard->status === 200 && $guard->body['execution']['stepStates']['orbs']['value'] === 1
    && $activity()['actionTimers'] === $beforeOrbs && $db->payload('character:character-player')['fatigue']['current'] === 5,
    'Projection spends an orb without taking another rest use or fatigue: '.json_encode($guard->body));

$db->put('table', [...$db->payload('table'), 'activeSceneId' => 'scene-two']);
$second = $start('scene-two', 'alias-two', 'rest-sphere-second-cast');
specialCheck($second->status === 200 && ($second->body['cast']['restUseCount'] ?? null) === 2,
    'The cast receipt reports the total across scenes: '.json_encode($second->body));
$counts = array_column($activity()['actionTimers'], 'restUseCount', 'sceneId');
specialCheck($counts === ['scene-two' => 1, 'scene-one' => 1],
    'Each storage row only retains the use actually spent in its own scene');
$afterTwoCasts = $activity()['actionTimers'];
$replayed = $start('scene-two', 'alias-two', 'rest-sphere-second-cast');
specialCheck($replayed->status === 200 && ($replayed->body['deduplicated'] ?? false)
    && ($replayed->body['cast']['restUseCount'] ?? null) === 2 && $afterTwoCasts === $activity()['actionTimers'],
    'Replaying a cast receipt never adds another per-scene use');
$denied = $start('scene-two', 'alias-another', 'rest-sphere-third-cast');
specialCheck($denied->status === 409 && ($denied->body['code'] ?? '') === 'ability_on_cooldown'
    && $afterTwoCasts === $activity()['actionTimers'] && $db->payload('character:character-player')['fatigue']['current'] === 10,
    'A second linked occurrence cannot bypass the rest quota: '.json_encode($denied->body));
$clone = $start('scene-two', $cloneId, 'rest-sphere-clone-cast');
specialCheck($clone->status === 200 && ($clone->body['cast']['restUseCount'] ?? null) === 1
    && $db->payload('token:scene-two:'.$cloneId)['fatigue']['current'] === 5
    && $db->payload('character:character-player')['fatigue']['current'] === 10,
    'An independent clone carrying a sheet reference keeps its own cast and quota: '.json_encode($clone->body));

$state = domainsToApplicationState($db->domains, $db->revision);
$remote = array_column($afterTwoCasts, null, 'sceneId')['scene-one'];
$state['actionTimers'][] = [...$remote, 'id' => 'duplicate-rest-row'];
$state['actionTimers'][] = [...$remote, 'id' => 'foreign-public-timer', 'sceneId' => 'prepared-public', 'visibility' => 'public'];
$state['actionTimers'][] = [...$remote, 'id' => 'foreign-player-timer', 'sceneId' => 'prepared-foreign', 'ownerPlayerId' => 'account-other'];
$state['actionTimers'][] = [...$remote, 'id' => 'foreign-round-timer', 'sceneId' => 'prepared-round', 'restRecharge' => 'none'];
$state['actionTimers'][] = [...$remote, 'id' => 'foreign-clone-timer', 'sceneId' => 'prepared-clone', 'characterId' => '', 'tokenId' => $cloneId];
$project = static fn(string $account, bool $stream = false): array =>
    publicPlayerState($state, ['id' => $account, 'display_name' => 'Recette'], [], $stream)['actionTimers'];
$ownTimers = $project('account-player');
$otherScene = array_values(array_filter($ownTimers, static fn(array $timer): bool => ($timer['restOnly'] ?? false) === true));
specialCheck(count($ownTimers) === 3 && count($otherScene) === 1 && $otherScene[0]['id'] === $remote['id']
    && $otherScene[0]['sceneId'] === '' && $otherScene[0]['cooldownActive'] === false && $otherScene[0]['turnKey'] === ''
    && $otherScene[0]['restUseCount'] === 1 && $otherScene[0]['characterId'] === 'character-player',
    'The owner receives only the rest quota from outside the scene, without duplicate rows or foreign clocks: '.json_encode($ownTimers));
specialCheck($project('account-other') === [] && $project('account-player', true) === [],
    'Other players and the Stream never receive foreign scene timers');

$clock = ['active' => true, 'combatId' => 'new-combat', 'round' => 1,
    'turnSerial' => 1, 'order' => ['alias-two'], 'currentIndex' => 0];
$db->put('initiative:scene-two', $clock);
$previous = $activity();
foreach ($previous['actionTimers'] as &$timer) {
    if ($timer['sceneId'] === 'scene-two' && $timer['characterId'] === 'character-player') $timer['cooldownActive'] = false;
}
unset($timer);
$db->put('activity', $previous);
$failureAbility = [...$ability, 'fatigueCost' => 0, 'usesPerRest' => 3,
    'castingStatId' => 'character-stat-force', 'reducedFailureCooldown' => true];
$source = [...$db->payload('token:scene-two:alias-two'),
    'stats' => [['id' => 'character-stat-force', 'label' => 'Force', 'value' => '70']]];
$plan = applicationAbilityCastingPlan($failureAbility, $source, 'scene-two', $clock, $previous['actionTimers']);
$records = applicationDomainRecords($db);
$pending = [];
$failed = onlineCommitAbilityCasting($db, $records, $pending, $plan, ['success' => false], $source,
    ['id' => 'account-player', 'effective_mode' => 'player', 'permanent_role' => 'player'], false, false);
$timersAfterFailure = $pending['activity']['payload']['actionTimers'];
$timerAfterFailure = array_values(array_filter($timersAfterFailure,
    static fn(array $timer): bool => $timer['sceneId'] === 'scene-two' && $timer['characterId'] === 'character-player'))[0];
specialCheck($failed['remainingRounds'] === 1 && $failed['restUseCount'] === 2
    && $timerAfterFailure['restRecharge'] === 'long' && $timerAfterFailure['restUseCount'] === 1,
    'A reduced failure starts a local round cooldown while keeping the previous per-scene rest use');
specialCheck(applicationAbilityCastingPlan($failureAbility, $source, 'scene-one', $clock, $timersAfterFailure)['restUseCount'] === 2,
    'The same reduced failure contributes no rest use or round cooldown in another scene');

$duplicate = [...$timerAfterFailure, 'id' => 'older-local-use', 'restUseCount' => 2, 'cooldownActive' => false];
$withDuplicate = [...$previous['actionTimers'], $duplicate];
$db->put('activity', [...$previous, 'actionTimers' => $withDuplicate]);
$moreUses = [...$ability, 'usesPerRest' => 4];
$plan = applicationAbilityCastingPlan($moreUses, $source, 'scene-two', $clock, $withDuplicate);
$records = applicationDomainRecords($db);
$pending = [];
$used = onlineCommitAbilityCasting($db, $records, $pending, $plan, ['success' => true], $source,
    ['id' => 'account-player', 'effective_mode' => 'player', 'permanent_role' => 'player'], false, false);
specialCheck($plan['restUseCount'] === 3 && $used['restUseCount'] === 4,
    'A legacy duplicate in the same scene is not doubled and cannot hide the next genuine use');

echo json_encode(['ok' => true, 'checks' => $specialChecks], JSON_THROW_ON_ERROR).PHP_EOL;
