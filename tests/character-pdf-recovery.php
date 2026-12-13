<?php

declare(strict_types=1);

define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-lifecycle.php';

$db = fixture();
$key = 'character:character-player';
$sheet = $db->payload($key);
$sheet['specialSuccessStock'] = 3;
$sheet['personalAdvantageStock'] = 4;
$sheet['armor'] = 28;
$sheet['armorCategory'] = 'special';
$sheet['visionDistance'] = 9;
$sheet['secret'] = ['mentalResistance' => 28, 'mentalResistanceMax' => 40, 'notes' => 'Invisible'];
$sheet['shortcuts'] = [['id' => 'shortcut-init', 'kind' => 'initiative', 'formula' => '1d100']];
$sheet['abilities'] = [
    ['id'=>'ability-one', 'name'=>'Aura', 'effect'=>'healing', 'formula'=>'1d4', 'healingFormula'=>'1d4', 'manaCost'=>2,
        'restRecharge'=>'short', 'usesPerRest'=>2, 'usesPerCombat'=>1, 'cooldownRounds'=>2],
    ['id'=>'ability-two', 'name'=>'Autre', 'effect'=>'healing', 'formula'=>'1d4', 'healingFormula'=>'1d4', 'restRecharge'=>'short', 'usesPerRest'=>1],
];
$launcherIds = ['ability-4a33c46a-af3f-4c90-b504-23f1a493c597', 'leihr-lanceur-stationnaire'];
foreach ($launcherIds as $launcherId) {
    $sheet['abilities'][] = ['id'=>$launcherId, 'name'=>'Lanceur stationnaire', 'effect'=>'device', 'device'=>['kind'=>'launcher'],
        'formula'=>'0', 'restRecharge'=>'short', 'usesPerRest'=>1, 'cooldownRounds'=>2, 'fatigueCost'=>5];
}
$db->put($key, $sheet);
$cloneKey = 'token:scene-one:token-independent';
$clone = $db->payload($cloneKey);
$clone['abilities'] = [['id'=>'ability-one', 'name'=>'Aura du clone', 'effect'=>'healing', 'formula'=>'1d4',
    'healingFormula'=>'1d4', 'restRecharge'=>'long', 'usesPerRest'=>1]];
$db->put($cloneKey, $clone);
$tokenIndex = $db->payload('token-index:scene-one');
$tokenIndex['order'][] = 'token-independent';
$db->put('token-index:scene-one', $tokenIndex);
$db->put('initiative:scene-one', [...$db->payload('initiative:scene-one'), 'combatId' => 'test-combat', 'round' => 3]);
$db->put('activity', [...$db->payload('activity'), 'actionTimers' => [[
    'id'=>'timer-another-ability', 'ownerPlayerId'=>'account-player', 'characterId'=>'character-player', 'tokenId'=>'',
    'sceneId'=>'scene-two', 'abilityId'=>'ability-two', 'restRecharge'=>'short', 'restUseCount'=>1, 'restUseLimit'=>1,
]]]);

$context = ['sceneId'=>'scene-one', 'combatId'=>'test-combat'];
$inputs = [
    'values' => ['ability.ability-one.ready'=>false, 'resource.maxHp'=>9, 'stat.force'=>42.5, 'stock.specialSuccess'=>2,
        'stock.advantage'=>3, 'armor'=>31, 'initiativeBonus'=>6, 'hitThreshold'=>71, 'visionDistance'=>15,
        'resource.mentalResistance'=>29, 'resource.mentalResistanceMax'=>35],
    'expected' => ['ability.ability-one.ready'=>true, 'resource.maxHp'=>100, 'stat.force'=>50, 'stock.specialSuccess'=>3,
        'stock.advantage'=>4, 'armor'=>28, 'initiativeBonus'=>0, 'hitThreshold'=>null, 'visionDistance'=>9,
        'resource.mentalResistance'=>28, 'resource.mentalResistanceMax'=>40],
    'context' => $context,
];
$call = static function (array $recovery, bool $gm = false, string $owner = 'account-player', array $extra = []) use ($db): TestResponse {
    return runCommand($db, 'character.recover-pdf', ['characterId'=>'character-player', 'recovery'=>$recovery, ...$extra], $gm, $owner);
};
$base = ['patch'=>['resources'=>['hp'=>8]], 'expectedResources'=>['hp'=>10]];
$originalTimers = $db->payload('activity')['actionTimers'];
foreach ($launcherIds as $launcherId) {
    $field = 'ability.' . $launcherId . '.ready';
    $oldPdf = ['values'=>[$field=>false], 'expected'=>[$field=>true], 'context'=>$context];
    $rejected = $call($oldPdf, true, 'account-gm', $base);
    requireTactical($rejected->status === 422 && $rejected->body['code'] === 'character_recovery_ability_unavailable'
        && $db->payload($key) === $sheet && $db->payload('activity')['actionTimers'] === $originalTimers
        && $db->payload($cloneKey) === $clone, 'A saved PDF cannot recreate a retired recharge or partially restore resources: ' . $launcherId);
}
$notOwner = $call($inputs, false, 'account-other');
requireTactical($notOwner->status === 403, 'Third party cannot recover this sheet.');
$tooLow = $call($inputs);
requireTactical($tooLow->status === 422 && $tooLow->body['code'] === 'character_resource_import_out_of_bounds'
    && count($db->payload('activity')['actionTimers']) === 1, 'Lower maximum without compatible current resource rejects all changes.');
$badCombat = $call([...$inputs, 'context'=>[...$context, 'combatId'=>'old-combat']], false, 'account-player', $base);
requireTactical($badCombat->status === 409 && $db->payload($key) === $sheet, 'Combat identity verified before writing even on a valid sheet.');
$tooMany = $call([...$inputs, 'values'=>[...$inputs['values'], 'stock.advantage'=>5]], false, 'account-player', $base);
requireTactical($tooMany->status === 403 && $tooMany->body['code'] === 'character_recovery_gm_required'
    && $db->payload($key)['resources']['hp'] === 10, 'Player cannot replenish a reserve while importing valid changes.');
$submitted = $call($inputs, false, 'account-player', $base);
requireTactical($submitted->status === 200 && !isset($submitted->body['character']['secret']), 'Owner imports the complete selected set: ' . $submitted->getMessage());
$recovered = $db->payload($key);
$activity = $db->payload('activity');
requireTactical($recovered['resources']['hp'] === 8 && $recovered['resources']['maxHp'] === 9
    && $recovered['resources']['mana'] === 5 && $recovered['stats']['force'] === 42.5
    && $recovered['armor'] === 31 && $recovered['hitThreshold'] === 71 && $recovered['visionDistance'] === 15,
    'Resources and base statistics are saved without paying to cast.');
requireTactical($recovered['specialSuccessStock'] === 2 && $recovered['personalAdvantageStock'] === 3
    && $recovered['resources']['mentalResistance'] === 29 && $recovered['resources']['mentalResistanceMax'] === 35
    && $recovered['secret']['notes'] === 'Invisible' && $recovered['shortcuts'][0]['formula'] === '1d100-6',
    'Stock decreases, mental values, secrets and initiative shortcut are coherent.');
$timers = array_column($activity['actionTimers'], null, 'abilityId');
requireTactical($timers['ability-one']['restUseCount'] === 2 && $timers['ability-one']['combatUseCount'] === 1
    && $timers['ability-one']['readyRound'] === 5 && $timers['ability-two']['restUseCount'] === 1
    && $activity['rolls'] === [], 'Existing rest/combat/round fields record used only for the selected ability without rolling.');
requireTactical($db->payload($cloneKey) === $clone && $db->payload('token:scene-two:token-copy')['hp'] === 8,
    'PDF restores the same sheet on another scene without updating its independent clone or the clone’s own ability.');
$reset = ['values'=>['ability.ability-one.ready'=>true, 'stock.specialSuccess'=>4],
    'expected'=>['ability.ability-one.ready'=>false, 'stock.specialSuccess'=>2], 'context'=>$context];
requireTactical($call($reset)->status === 403, 'Owner cannot mark available before the next rest.');
$refill = $call($reset, true, 'account-gm');
requireTactical($refill->status === 200 && $db->payload($key)['specialSuccessStock'] === 4, 'MJ is allowed to perform a chosen refill: ' . $refill->getMessage());
$timers = array_column($db->payload('activity')['actionTimers'], null, 'abilityId');
requireTactical($timers['ability-one']['restUseCount'] === 0 && $timers['ability-one']['combatUseCount'] === 0
    && $timers['ability-one']['cooldownActive'] === false && $timers['ability-two']['restUseCount'] === 1,
    'MJ clear only removes the selected ability’s recharge and preserves the other ability.');
$stale = $call($reset, true, 'account-gm');
requireTactical($stale->status === 409 && $stale->body['code'] === 'character_resources_changed', 'Concurrent second import detects stale stocks and flags.');
echo json_encode(['ok' => true, 'checks' => $GLOBALS['checks']], JSON_UNESCAPED_UNICODE) . PHP_EOL;
