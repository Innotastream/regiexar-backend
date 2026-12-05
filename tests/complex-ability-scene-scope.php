<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-special-effects.php';

const SCENE_BLOOD_SPHERE = 'ability-emosphere-6a5b9f30-448f-4096-9c4b-49e02941ead2';

function complexSceneFixture(): MemoryConnection
{
    $db = specialFixture();
    $db->put('scene-index', ['order' => ['scene-one', 'scene-two']]);
    $db->put('scene:scene-two', ['metadata' => ['id' => 'scene-two', 'name' => 'Palais en ruine fictif']]);
    $db->put('map:scene-two', $db->payload('map:scene-one'));
    $db->put('token-index:scene-two', ['order' => ['token-player', 'token-monster']]);
    $db->put('initiative:scene-two', ['active' => false, 'order' => [], 'round' => 1]);
    $source = $db->payload('token:scene-one:token-player');
    $source['name'] = 'Arvin, clone indépendant';
    $source['followCharacter'] = false;
    $source['cloneSourceCharacterId'] = 'character-player';
    $source['controllerPlayerId'] = 'account-player';
    $source['specialSuccessStock'] = 3;
    $source['abilities'] = [[
        'id' => SCENE_BLOOD_SPHERE, 'name' => 'Hémo-sphère flottante', 'effect' => 'complex',
        'formula' => '0', 'castingStatId' => '', 'fatigueCost' => 15, 'restRecharge' => 'long', 'usesPerRest' => 1,
        'workflow' => ['version' => 8, 'steps' => [[
            'id' => 'emosphere-orbes', 'type' => 'counter', 'initial' => 0, 'maximum' => 3,
            'radiusCells' => 4, 'visual' => 'orbs', 'combatPersistent' => true, 'gainTrigger' => 'hp-loss-or-condition',
            'gainCondition' => 'Hémorragie', 'spendOnSourceTurn' => true, 'spendOptions' => [
                ['id' => 'guard', 'label' => 'Protection', 'cost' => 1,
                    'effect' => ['kind' => 'guard', 'percent' => 25, 'trigger' => 'damage', 'persistAfterEnd' => true]],
                ['id' => 'burst', 'label' => 'Projection', 'cost' => 1,
                    'effect' => ['kind' => 'damage', 'formula' => '1d2', 'damageType' => 'physical']],
            ],
        ]]],
    ]];
    $db->put('token:scene-two:token-player', $source);
    $db->put('token:scene-two:token-monster', $db->payload('token:scene-one:token-monster'));
    return $db;
}

function complexSceneCommand(MemoryConnection $db, array $args, bool $gm = true): TestResponse
{
    // Same owner in both modes. Only the authenticated effective role differs.
    $GLOBALS['testIdentity'] = ['id' => 'account-player', 'display_name' => 'Arbitre fictif',
        'permanent_role' => 'gm', 'effective_mode' => $gm ? 'gm' : 'player'];
    $GLOBALS['testBody'] = ['command' => 'ability.complex', 'payload' => $args];
    try { commandOnlineState($db, []); }
    catch (TestResponse $response) { return $response; }
    throw new RuntimeException('No complex ability response');
}

function complexSceneStart(string $request, array $overrides = []): array
{
    return [...['action' => 'start', 'sceneId' => 'scene-two', 'layerId' => 'ground', 'sourceTokenId' => 'token-player',
        'abilityId' => SCENE_BLOOD_SPHERE, 'requestId' => $request], ...$overrides];
}

function complexSceneStep(array $execution, string $request, array $command): array
{
    return ['action' => 'command', 'executionId' => $execution['id'], 'expectedRevision' => $execution['revision'],
        'requestId' => $request, 'command' => $command];
}

function complexSceneProjection(MemoryConnection $db, bool $stream = false): array
{
    $state = domainsToApplicationState($db->domains, $db->revision);
    return publicPlayerState($state, ['id' => 'account-player', 'display_name' => 'Recette fictive'], [], $stream);
}

$db = complexSceneFixture();
$start = complexSceneStart('scene-scope-private-start-1');
$publicSource = $db->payload('token:scene-one:token-player');
$publicTarget = $db->payload('token:scene-one:token-monster');
$before = $db->domains;
$denied = complexSceneCommand($db, $start, false);
specialCheck($denied->status === 409 && $denied->body['code'] === 'stale_scene' && $db->domains === $before,
    'A player cannot start a spell on an unpublished scene, even when controlling its caster.');
$unknown = complexSceneCommand($db, complexSceneStart('scene-scope-missing-scene-1', ['sceneId' => 'unknown']));
specialCheck($unknown->status === 409 && $unknown->body['code'] === 'stale_scene' && $db->domains === $before,
    'The GM cannot cast against an unknown scene.');
$otherLevel = complexSceneCommand($db, complexSceneStart('scene-scope-other-level-1', ['layerId' => 'upper']));
specialCheck($otherLevel->status === 403 && $otherLevel->body['code'] === 'ability_source_forbidden' && $db->domains === $before,
    'A local passage preview at another level cannot cast with the token on the actual active level.');

$launch = complexSceneCommand($db, $start);
specialCheck($launch->status === 200 && count($launch->body['rolls'] ?? []) === 0, 'The GM starts the sphere without a roll: ' . $launch->getMessage());
$execution = $launch->body['execution'];
$activationId = 'activation-' . $execution['id'];
$activation = array_column($db->payload('activity')['abilityCueEvents'], null, 'id')[$activationId] ?? [];
specialCheck($execution['sceneId'] === 'scene-two' && $execution['sourceTokenId'] === 'token-player'
    && $execution['sourceName'] === 'Arvin, clone indépendant' && ($activation['visibility'] ?? '') === 'gm'
    && ($activation['sceneId'] ?? '') === 'scene-two', 'The execution and cinematic belong to the private clone and scene.');
specialCheck($db->payload('token:scene-two:token-player')['fatigue']['current'] === 15
    && $db->payload('token:scene-one:token-player') === $publicSource
    && $db->payload('character:character-player')['fatigue']['current'] === 0, 'Only the independent clone pays fatigue.');

$before = $db->domains;
$gmReplay = complexSceneCommand($db, $start);
$playerReplay = complexSceneCommand($db, $start, false);
specialCheck($gmReplay->status === 200 && $gmReplay->body['deduplicated'] === true && $playerReplay->status === 403
    && $db->domains === $before, 'The private launch receipt cannot be replayed in effective Player mode.');
$cancel = complexSceneCommand($db, complexSceneStep($execution, 'scene-scope-private-cancel-1', ['action' => 'cancel']), false);
specialCheck($cancel->status === 409 && $cancel->body['code'] === 'complex_ability_context_changed' && $db->domains === $before,
    'A player cannot cancel the private execution by its ID.');

$map = $db->payload('map:scene-two');
$db->put('map:scene-two', [...$map, 'activeLayerId' => 'upper']);
$wrongLayer = complexSceneCommand($db, complexSceneStep($execution, 'scene-scope-wrong-level-1', ['action' => 'counter-gain']));
specialCheck($wrongLayer->status === 409 && $wrongLayer->body['code'] === 'complex_ability_context_changed',
    'A private execution cannot progress after its active layer changed.');
$db->put('map:scene-two', $map);
foreach (['guard', 'burst'] as $option) {
    $gain = complexSceneCommand($db, complexSceneStep($execution, 'scene-scope-gain-' . $option, ['action' => 'counter-gain']));
    specialCheck($gain->status === 200 && $gain->body['execution']['stepStates']['emosphere-orbes']['value'] === 1,
        'The GM can grant an orb while the scene stays unpublished: ' . $gain->getMessage());
    $execution = $gain->body['execution'];
    $use = complexSceneStep($execution, 'scene-scope-spend-' . $option,
        ['action' => 'counter-spend', 'optionId' => $option, 'targetTokenId' => 'token-monster', 'opposed' => false]);
    $before = $db->domains;
    $denied = complexSceneCommand($db, $use, false);
    specialCheck($denied->status === 409 && $denied->body['code'] === 'complex_ability_context_changed' && $db->domains === $before,
        'The player cannot spend an orb on the unpublished scene.');
    $spent = complexSceneCommand($db, $use);
    specialCheck($spent->status === 200 && $spent->body['execution']['stepStates']['emosphere-orbes']['value'] === 0
        && $db->payload('token:scene-two:token-player')['fatigue']['current'] === 15,
        'The private ' . $option . ' spends one orb and adds zero fatigue: ' . $spent->getMessage());
    $rolls = $spent->body['rolls'];
    $privateRolls = array_filter($rolls, static fn (array $roll): bool => $roll['visibility'] === 'gm' && $roll['revealed'] === false);
    specialCheck($option === 'guard' ? $rolls === [] : $rolls !== [] && count($rolls) === count($privateRolls),
        'Protection has no roll. All offensive dice stay in GM history.');
    $execution = $spent->body['execution'];
    $before = $db->domains;
    $replayed = complexSceneCommand($db, $use);
    specialCheck($replayed->status === 200 && $replayed->body['deduplicated'] === true && $db->domains === $before,
        'An acknowledged spend keeps its exact receipt and does not roll or consume again.');
}
specialCheck($db->payload('token:scene-one:token-monster') === $publicTarget
    && $db->payload('table')['activeSceneId'] === 'scene-one', 'Neither orb changes the identically named public target or the broadcast.');
foreach ([false, true] as $stream) {
    $projected = complexSceneProjection($db, $stream);
    specialCheck($projected['rolls'] === [] && $projected['abilityCueEvents'] === [] && $projected['abilityExecutions'] === []
        && $projected['pendingMapAttacks'] === [], 'Real projections hide casts, dice, visual cues and attacks on the private scene.');
}

$db = complexSceneFixture();
$target = $db->payload('token:scene-two:token-monster');
$db->put('token:scene-two:token-monster', [...$target, 'specialSuccessStock' => 1]);
$launch = complexSceneCommand($db, complexSceneStart('scene-scope-private-opp-start'));
specialCheck($launch->status === 200, 'The launch for a private opposed orb succeeds.');
$gain = complexSceneCommand($db, complexSceneStep($launch->body['execution'],
    'scene-scope-private-opp-gain', ['action' => 'counter-gain']));
specialCheck($gain->status === 200, 'The opposed orb is available.');
$opposed = complexSceneStep($gain->body['execution'], 'scene-scope-private-opp-spend',
    ['action' => 'counter-spend', 'optionId' => 'burst', 'targetTokenId' => 'token-monster', 'opposed' => true]);
// Ordinary hits enter opposition. Each real roll starts with the same unused orb.
$attackId = '';
for ($attempt = 0; $attempt < 50; $attempt++) {
    $trial = new MemoryConnection([]);
    $trial->domains = $db->domains;
    $trial->revision = $db->revision;
    $shot = complexSceneCommand($trial, $opposed);
    if ($shot->status !== 200) throw new RuntimeException($shot->getMessage());
    if (($shot->body['chargeEffect']['status'] ?? '') === 'awaiting-opposition') {
        $attackId = $shot->body['chargeEffect']['attackId'];
        $db = $trial;
        break;
    }
}
specialCheck($attackId !== '', 'An ordinary private hit permits opposition with no second release.');
$defense = ['attackId' => $attackId, 'requestId' => 'scene-scope-private-opp-joker',
    'statId' => 'character-stat-force', 'useJoker' => true];
$denied = runCommand($db, 'token.attack.oppose', $defense);
specialCheck($denied->status === 403 && $denied->body['code'] === 'opposition_forbidden',
    'The private opposition must be resolved by a GM.');
$opposition = runCommand($db, 'token.attack.oppose', $defense, true, 'account-player');
$oppositionRoll = $opposition->body['oppositionRoll'] ?? [];
specialCheck($opposition->status === 200 && ($oppositionRoll['outcome']['joker'] ?? false)
    && $oppositionRoll['visibility'] === 'gm' && $oppositionRoll['revealed'] === false
    && onlineDiscordResultRollContent($opposition->body) === ''
    && complexSceneProjection($db)['rolls'] === [], 'An actual private opposition keeps its Joker and damage history private: ' .
        $opposition->getMessage());
specialCheck($db->payload('token:scene-two:token-monster')['specialSuccessStock'] === 0,
    'The defense Joker uses the private target’s stock.');

$db = complexSceneFixture();
$sound = ['url' => '/media/' . str_repeat('t', 24), 'name' => 'Son fictif.wav', 'contentType' => 'audio/wav',
    'byteSize' => 40, 'durationMs' => 100];
$db->mediaObjects[basename($sound['url'])] = ['content_type' => $sound['contentType'], 'byte_size' => $sound['byteSize'],
    'duration_ms' => $sound['durationMs'], 'pending_delete_at' => null];
$ability = ['id' => 'scene-ritual', 'name' => 'Rituel fictif', 'effect' => 'complex', 'formula' => '0',
    'castingStatId' => 'character-stat-force', 'workflow' => ['version' => 8, 'steps' => [
        ['id' => 'rolls', 'type' => 'rolls', 'formula' => '1d100', 'count' => 1, 'threshold' => 100],
    ]], 'completionCue' => normalizeApplicationAbilityCompletionCue(['sound' => $sound])];
$source = $db->payload('token:scene-two:token-player');
$source['abilities'][] = $ability;
$db->put('token:scene-two:token-player', $source);
$start = complexSceneStart('scene-scope-joker-private-1', ['abilityId' => 'scene-ritual', 'useJoker' => true]);
$cast = complexSceneCommand($db, $start);
$roll = $cast->body['roll'] ?? [];
specialCheck($cast->status === 200 && ($roll['outcome']['joker'] ?? false) && $roll['visibility'] === 'gm'
    && $roll['revealed'] === false && onlineDiscordResultRollContent($cast->body) === '',
    'A private casting Joker succeeds and remains off public surfaces: ' . $cast->getMessage());
specialCheck($db->payload('token:scene-two:token-player')['specialSuccessStock'] === 2, 'The private Joker still costs exactly one charge.');
$command = complexSceneStep($cast->body['execution'], 'scene-scope-joker-step-1', ['action' => 'roll', 'useJoker' => true]);
$result = complexSceneCommand($db, $command);
$roll = $result->body['rolls'][0] ?? [];
specialCheck($result->status === 200 && ($roll['outcome']['joker'] ?? false) && $roll['visibility'] === 'gm'
    && $roll['revealed'] === false && onlineDiscordResultRollContent($result->body) === '',
    'A private Joker within the workflow also stays private: ' . $result->getMessage());
specialCheck($db->payload('token:scene-two:token-player')['specialSuccessStock'] === 1, 'The private step spends its Joker once.');
$completion = array_values(array_filter($db->payload('activity')['abilityCueEvents'] ?? [],
    static fn (array $cue): bool => ($cue['completionCue']['sound'] ?? null) !== null))[0] ?? [];
specialCheck(($completion['visibility'] ?? '') === 'gm' && $completion['completionCue']['sound']['url'] === $sound['url'],
    'A valid completion sound remains available to MJ in the correct scene: ' .
        json_encode([$result->body['execution']['status'], $result->body['execution']['completionCue'], $completion]));
foreach ([false, true] as $stream) {
    $projected = complexSceneProjection($db, $stream);
    specialCheck($projected['rolls'] === [] && $projected['abilityCueEvents'] === [],
        'The forced-public Joker projection cannot leak private dice or the sound.');
}
$db->put('table', [...$db->payload('table'), 'activeSceneId' => 'scene-two']);
specialCheck(complexSceneProjection($db)['rolls'] === [] && complexSceneProjection($db)['abilityCueEvents'] === [],
    'Broadcasting the map later does not retroactively share the stored private dice or cue.');
$public = complexSceneCommand($db, [...$start, 'requestId' => 'scene-scope-joker-public-1']);
specialCheck($public->status === 200 && ($public->body['roll']['outcome']['joker'] ?? false)
    && $public->body['roll']['visibility'] === 'public' && $public->body['roll']['revealed'] === true
    && count(complexSceneProjection($db)['rolls']) === 1 && count(complexSceneProjection($db, true)['rolls']) === 1,
    'On the broadcast scene a casting Joker still uses the established public behavior: ' . $public->getMessage());

$db = complexSceneFixture();
$manual = ['id' => 'scene-ritual-validate', 'name' => 'Arbitrage fictif', 'effect' => 'complex', 'formula' => '0',
    'castingStatId' => 'character-stat-force', 'fatigueCost' => 5, 'workflow' => ['version' => 1,
        'steps' => [['id' => 'instruction', 'type' => 'instruction', 'title' => 'Phase']]]];
$source = $db->payload('token:scene-two:token-player');
$db->put('token:scene-two:token-player', [...$source, 'abilities' => [$manual]]);
$start = complexSceneStart('scene-scope-manual-start', ['abilityId' => 'scene-ritual-validate']);
$attempt = null;
// Exercise the genuine critical-success path without making dice controllable by a request.
for ($trial = 0; $trial < 500; $trial++) {
    $candidate = new MemoryConnection([]);
    $candidate->domains = $db->domains;
    $result = complexSceneCommand($candidate, $start);
    if (!in_array($result->status, [200, 202], true)) throw new RuntimeException($result->getMessage());
    if ($result->status === 202 && $result->body['cast']['success'] === true) {
        $attempt = $result;
        $db = $candidate;
        break;
    }
}
specialCheck($attempt !== null && $attempt->body['pendingValidation'] === true && complexSceneProjection($db)['pendingAbilityCasts'] === [],
    'A private complex cast can wait for a decision without exposing it.');
$decision = ['requestId' => 'scene-scope-manual-approval', 'validationId' => $attempt->body['validation']['id'],
    'decision' => 'approve', 'confirmed' => true];
$map = $db->payload('map:scene-two');
$db->put('map:scene-two', [...$map, 'activeLayerId' => 'upper']);
$stale = runCommand($db, 'ability.resolve', $decision, true, 'account-player');
specialCheck($stale->status === 409 && $stale->body['code'] === 'ability_validation_context_changed',
    'A deferred decision cannot release a workflow from the wrong level.');
$db->put('map:scene-two', $map);
$approved = runCommand($db, 'ability.resolve', $decision, true, 'account-player');
specialCheck($approved->status === 200 && ($approved->body['execution']['sceneId'] ?? '') === 'scene-two'
    && $approved->body['cast']['roll']['visibility'] === 'gm' && $db->payload('token:scene-two:token-player')['fatigue']['current'] === 5,
    'Approval resumes the original private launch and does not charge it twice: ' . $approved->getMessage());
specialCheck(complexSceneProjection($db)['rolls'] === [] && complexSceneProjection($db, true)['abilityExecutions'] === [],
    'The approved private workflow remains separate from the public map.');

echo json_encode(['ok' => true, 'checks' => $specialChecks], JSON_THROW_ON_ERROR) . "\n";
