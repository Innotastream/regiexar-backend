<?php
declare(strict_types=1);

define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-special-effects.php';

function requireGmIdentity(PDO $connection): array
{
    return ['id' => 'account-gm', 'display_name' => 'MJ test', 'effective_mode' => 'gm', 'permanent_role' => 'gm'];
}

function removeAttackToken(MemoryConnection $connection, array $changes): TestResponse
{
    $GLOBALS['testBody'] = ['stateSchemaVersion' => XAR_SESSION_SCHEMA_VERSION,
        'domainSchemaVersion' => XAR_DOMAIN_SCHEMA_VERSION, 'changes' => $changes];
    try {
        patchApplicationDomains($connection);
    } catch (TestResponse $response) {
        return $response;
    }
    throw new RuntimeException('No domain response');
}

function pendingRemovalAttack(string $name, string $status, string $target = 'token-monster', string $scene = 'scene-one'): array
{
    return [
        'id' => 'attack-removal-' . $name, 'requestId' => 'request-removal-' . $name,
        'sceneId' => $scene, 'layerId' => 'ground', 'sourceTokenId' => 'token-player',
        'targetTokenId' => $target, 'status' => $status, 'accountId' => 'account-player',
        'attackKind' => 'weapon', 'attackId' => 'weapon-1', 'damageFormula' => '5',
        'damageType' => 'physical', 'damage' => ['finalDamage' => 5], 'finalDamage' => 5,
        'createdAt' => (int) floor(microtime(true) * 1000),
    ];
}

function pendingRemovalReceipt(array $attack): array
{
    return [
        'requestId' => $attack['requestId'], 'accountId' => $attack['accountId'],
        'requestSignature' => 'recorded-' . $attack['requestId'],
        'expiresAt' => $attack['createdAt'] + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS,
        'attack' => $attack,
    ];
}

$db = specialFixture();
$waiting = pendingRemovalAttack('opposition', 'awaiting-opposition');
$decision = pendingRemovalAttack('validation', 'pending');
$neighbor = pendingRemovalAttack('other-target', 'pending', 'token-monster-two');
$otherScene = pendingRemovalAttack('other-scene', 'awaiting-opposition', 'token-monster', 'scene-two');
$completed = [...pendingRemovalAttack('historical', 'applied'), 'appliedDamage' => 5];
$zone = [...pendingRemovalAttack('area-decision', 'pending', 'token-player'),
    'areaGate' => ['version' => 1, 'targetTokenIds' => ['token-monster', 'token-monster-two']],
    'validationKind' => 'area-gate'];
$struckDot = ['id'=>'dot-delete-defender','sceneId'=>'scene-one','targetTokenId'=>'token-monster','label'=>'Plaie','formula'=>'5','remainingTurns'=>3];
$neighborDot = [...$struckDot, 'id'=>'dot-delete-neighbor', 'targetTokenId'=>'token-monster-two'];
$otherSceneDot = [...$struckDot, 'id'=>'dot-delete-homonym', 'sceneId'=>'scene-two'];
$before = [
    ...$db->payload('activity'),
    'pendingAttacks' => [$waiting, $decision, $neighbor, $otherScene, $zone],
    'attackReceipts' => array_map('pendingRemovalReceipt', [$waiting, $decision, $neighbor, $otherScene, $completed, $zone]),
    'actionTimers' => [['id' => 'timer-removal-case', 'characterId' => 'character-player', 'abilityId' => 'used-ability',
        'remainingRounds' => 2, 'restUseCount' => 1]],
    'damageOverTime'=>[$struckDot, $neighborDot, $otherSceneDot],
    'pendingDotResolutions'=>[$struckDot, $otherSceneDot],
];
$db->put('activity', $before);
$partyKey = 'token:scene-one:token-monster';
$neighborKey = 'token:scene-one:token-monster-two';
$neighborBefore = $db->payload($neighborKey);
$sourceBefore = $db->payload('character:character-player');
$delete = ['key' => $partyKey, 'operation' => 'delete', 'expectedRevision' => $db->domains[$partyKey]['revision']];
$stale = removeAttackToken($db, [[...$delete, 'expectedRevision' => $delete['expectedRevision'] - 1]]);
specialCheck($stale->status === 409 && $db->payload('activity') === $before && $db->payload($partyKey) !== [],
    'A stale token revision cannot remove the token or its pending attacks.');

// The Store client may send an activity snapshot after already stripping the
// selected token from its local pending list and from its replay receipts.
$clientSnapshot = [...$before,
    'pendingAttacks' => [$neighbor, $zone],
    'attackReceipts' => array_map('pendingRemovalReceipt', [$neighbor, $zone])];
$result = removeAttackToken($db, [$delete, ['key' => 'activity', 'operation' => 'upsert',
    'expectedRevision' => $db->domains['activity']['revision'], 'payload' => $clientSnapshot]]);
specialCheck($result->status === 200 && $db->payload($partyKey) === [],
    'The real MJ patch removes the token: ' . json_encode($result->body));
specialCheck(in_array('activity', array_column($result->body['domains'], 'key'), true),
    'The authoritative activity delta is committed atomically with the deletion.');
$after = $db->payload('activity');
specialCheck(array_column($after['pendingAttacks'], 'id') === [$neighbor['id'], $otherScene['id']],
    'Only the removed party’s opposition, validation and unconfirmed area decision leave the queue.');
specialCheck($after['damageOverTime'] === [$neighborDot, $otherSceneDot]
    && $after['pendingDotResolutions'] === [$otherSceneDot],
    'Deleting the exact target retires its active and pending periodics while preserving other scenes.');
$receipts = array_column($after['attackReceipts'], null, 'requestId');
foreach ([$waiting, $decision, $zone] as $orig) {
    $receipt = $receipts[$orig['requestId']] ?? [];
    specialCheck(($receipt['attack']['status'] ?? '') === 'cancelled'
        && $receipt['requestSignature'] === 'recorded-' . $orig['requestId']
        && $receipt['expiresAt'] > $orig['createdAt'], 'Cancellation keeps the original replay identity.');
}
specialCheck(($receipts[$zone['requestId']]['attack']['areaGate']['resolutionSignature'] ?? '') === '["reject",[]]',
    'An immutable rejection receipt protects a prepared area from release after deletion.');
specialCheck($receipts[$completed['requestId']] === pendingRemovalReceipt($completed),
    'Completed damage remains exactly as recorded in the original receipt.');
specialCheck($receipts[$neighbor['requestId']] === pendingRemovalReceipt($neighbor)
    && $receipts[$otherScene['requestId']] === pendingRemovalReceipt($otherScene),
    'A different target and the same token identifier on another scene retain their original requests.');
specialCheck($db->payload('character:character-player') === $sourceBefore
    && $db->payload($neighborKey) === $neighborBefore && $after['actionTimers'] === $before['actionTimers'],
    'Deleting the defender never refunds an action or harms another token.');

$lateDefense = runCommand($db, 'token.attack.oppose', ['attackId' => $waiting['id'],
    'decision' => 'skip', 'requestId' => 'pending-removal-defense-replay'], true, 'account-gm');
specialCheck($lateDefense->status === 404, 'The deleted defender cannot be handed a new defense.');
$lateApproval = runCommand($db, 'token.attack.resolve', ['attackId' => $decision['id'],
    'decision' => 'approve', 'confirmed' => true], true, 'account-gm');
specialCheck($lateApproval->status === 404 || ($lateApproval->body['attack']['status'] ?? '') === 'cancelled',
    'A late validation cannot recreate damage to a deleted defender.');
$lateArea = runCommand($db, 'token.attack.area.resolve', ['attackId' => $zone['id'],
    'decision' => 'approve', 'confirmed' => true, 'defenseTokenIds' => []], true, 'account-gm');
specialCheck($lateArea->status === 409 && $db->payload($neighborKey) === $neighborBefore,
    'A late area approval cannot redirect damage or reinterpret the original targets.');

$historic = specialFixture();
$historicBefore = [...$historic->payload('activity'), 'pendingAttacks' => [],
    'attackReceipts' => [pendingRemovalReceipt($completed)]];
$historic->put('activity', $historicBefore);
$historicDelete = [...$delete, 'expectedRevision' => $historic->domains[$partyKey]['revision']];
$result = removeAttackToken($historic, [$historicDelete, ['key' => 'activity', 'operation' => 'upsert',
    'expectedRevision' => $historic->domains['activity']['revision'],
    'payload' => [...$historicBefore, 'attackReceipts' => []]]]);
specialCheck($result->status === 200
    && ($historic->payload('activity')['attackReceipts'] ?? []) === $historicBefore['attackReceipts']
    && ($historic->payload('activity')['pendingAttacks'] ?? []) === [],
    'A delete affecting only an old receipt leaves that receipt unchanged.');

$emptyScene = specialFixture();
$orphanDot = [...$struckDot, 'id'=>'dot-no-token-left', 'sceneId'=>'scene-two', 'targetTokenId'=>'removed-long-ago'];
$emptyScene->put('activity', [...$emptyScene->payload('activity'), 'damageOverTime'=>[$orphanDot, $neighborDot],
    'pendingDotResolutions'=>[$orphanDot]]);
$result = removeAttackToken($emptyScene, [['key'=>'scene:scene-two','operation'=>'delete',
    'expectedRevision'=>$emptyScene->domains['scene:scene-two']['revision']]]);
specialCheck($result->status === 200 && $emptyScene->payload('scene:scene-two') === []
    && $emptyScene->payload('activity')['damageOverTime'] === [$neighborDot]
    && $emptyScene->payload('activity')['pendingDotResolutions'] === [],
    'Deleting an inactive scene retires even effects whose original token was removed long ago.');

$transit = applicationCancelPendingAttacksForRemovedTokens(
    ['damageOverTime'=>[$struckDot, $neighborDot]], ['scene-one'=>['token-monster'=>true]],
    (int) floor(microtime(true) * 1000), null, [], ['token-monster'=>true]
);
specialCheck($transit['damageOverTime'] === [$struckDot, $neighborDot],
    'The deletion cleanup preserves the effects of a token reappearing atomically in another scene.');

function pendingRemovalAreaFixture(string $origin = 'caster'): MemoryConnection
{
    $db = specialFixture();
    $character = $db->payload('character:character-player');
    $character['abilities'] = [['id'=>'pending-removal-circle', 'effect'=>'damage', 'name'=>'Cercle de recette',
        'formula'=>'7', 'damageType'=>'ignore', 'castingStatId'=>'', 'manaCost'=>3, 'fatigueCost'=>2,
        'damageTargeting'=>['mode'=>'area', 'origin'=>$origin, 'radiusCells'=>4, 'affectCaster'=>false,
            'affectAllies'=>true, 'affectEnemies'=>true]]];
    $db->put('character:character-player', $character);
    foreach (['token-player'=>20, 'token-monster'=>25, 'token-monster-two'=>27] as $id=>$x) {
        $key = 'token:scene-one:' . $id;
        $db->put($key, [...$db->payload($key), 'x'=>$x, 'y'=>50,
            'stats'=>[['id'=>'character-stat-agility','label'=>'Agilité','value'=>'65']]]);
    }
    return $db;
}

function pendingRemovalPrepareCircle(MemoryConnection $db, string $anchor = 'token-player'): array
{
    $arguments = ['sceneId'=>'scene-one', 'sourceTokenId'=>'token-player', 'targetTokenId'=>$anchor,
        'attackKind'=>'ability', 'attackId'=>'pending-removal-circle', 'requestId'=>'circle-removal-' . randomToken(12)];
    $prepared = runCommand($db, 'token.attack', $arguments);
    specialCheck($prepared->status === 200 && !empty($prepared->body['pendingAreaGate']),
        'A real zone prepares before deletion: ' . json_encode($prepared->body));
    return [$db->payload('activity')['pendingAttacks'][0], $arguments];
}

function pendingRemovalDelete(MemoryConnection $db, array $ids, bool $olderClient = false): TestResponse
{
    $changes = [];
    foreach ($ids as $id) {
        $key = 'token:scene-one:' . $id;
        $changes[] = ['key'=>$key, 'operation'=>'delete', 'expectedRevision'=>$db->domains[$key]['revision']];
    }
    if ($olderClient) {
        $activity = $db->payload('activity');
        $changes[] = ['key'=>'activity', 'operation'=>'upsert', 'expectedRevision'=>$db->domains['activity']['revision'],
            'payload'=>[...$activity, 'pendingAttacks'=>[], 'attackReceipts'=>[]]];
    }
    return removeAttackToken($db, $changes);
}

function pendingRemovalApproval(MemoryConnection $db, array $attack, array $ids): TestResponse
{
    return runCommand($db, 'token.attack.area.resolve',
        ['attackId'=>$attack['id'], 'decision'=>'approve', 'confirmed'=>true, 'defenseTokenIds'=>$ids],
        true, 'account-gm');
}

$db = pendingRemovalAreaFixture();
[$area, $preparedArgs] = pendingRemovalPrepareCircle($db);
$initial = $db->payload('activity')['attackReceipts'][0];
$beforeSource = $db->payload($sourceKey = 'character:character-player');
$beforeSurvivor = $db->payload($neighborKey);
specialCheck(pendingRemovalDelete($db, ['token-monster'], true)->status === 200, 'An old client can remove a target and omit the entire parent.');
$left = $db->payload('activity')['pendingAttacks'][0] ?? [];
$receipt = $db->payload('activity')['attackReceipts'][0] ?? [];
specialCheck(($left['id'] ?? null) === $area['id'] && $left === $receipt['attack']
    && $left['areaGate']['targetTokenIds'] === ['token-monster-two']
    && $left['areaGate']['removedTargetTokenIds'] === ['token-monster']
    && $receipt['requestSignature'] === $initial['requestSignature']
    && $left['areaGate']['preparedHit']['rolled'] === $area['areaGate']['preparedHit']['rolled'],
    'The same prepared attack and dice survive, in both queue and receipt.');
specialCheck((runCommand($db, 'token.attack', $preparedArgs)->body['deduplicated'] ?? false) === true,
    'The original launch remains idempotent.');
specialCheck(pendingRemovalApproval($db, $area, ['unrelated-token'])->status === 400,
    'An arbitrary defense ID is still refused.');
$approved = pendingRemovalApproval($db, $area, ['token-monster']);
specialCheck($approved->status === 200 && $db->payload($partyKey) === []
    && $db->payload($neighborKey)['hp'] === $beforeSurvivor['hp'] - 7
    && $db->payload($sourceKey)['resources']['mana'] === $beforeSource['resources']['mana'] - 3,
    'A stale selection containing the removed target applies damage to its surviving target only: ' . json_encode($approved->body));
specialCheck((pendingRemovalApproval($db, $area, [])->body['deduplicated'] ?? false) === true,
    'Retrying without the withdrawn defender is the same authoritative decision.');

foreach ([
    ['caster', 'token-player', ['token-player']],
    ['caster', 'token-player', ['token-monster', 'token-monster-two']],
    ['target', 'token-monster', ['token-monster']],
] as [$origin, $castAnchor, $deletedIds]) {
    $db = pendingRemovalAreaFixture($origin);
    [$area] = pendingRemovalPrepareCircle($db, $castAnchor);
    $resources = $db->payload($sourceKey);
    specialCheck(pendingRemovalDelete($db, $deletedIds)->status === 200, 'An essential participant can be removed cleanly.');
    specialCheck($db->payload('activity')['pendingAttacks'] === []
        && $db->payload('activity')['attackReceipts'][0]['attack']['status'] === 'cancelled'
        && $db->payload($sourceKey) === $resources,
        'A removed caster or center, or an empty area, cancels without an invented charge or refund.');
}

$db = pendingRemovalAreaFixture();
[$area] = pendingRemovalPrepareCircle($db);
$approved = pendingRemovalApproval($db, $area, ['token-monster','token-monster-two']);
specialCheck($approved->status === 200, 'Both child defenses originally exist.');
$children = array_column($approved->body['areaAttacks'], null, 'targetTokenId');
specialCheck(pendingRemovalDelete($db, ['token-monster'])->status === 200, 'One opposing child can be removed.');
$batch = ['attackId'=>$area['id'], 'confirmed'=>true, 'requestId'=>'batch-after-defender-deleted',
    'defenses'=>array_map(static fn($target): array => ['attackId'=>$children[$target]['id'], 'statId'=>'character-stat-agility'],
        ['token-monster','token-monster-two'])];
$defended = runCommand($db, 'token.attack.area.oppose', $batch, true, 'account-gm');
specialCheck($defended->status === 200 && array_column($defended->body['attacks'], 'id') === [$children['token-monster-two']['id']],
    'A batch still resolves its real sibling when the removed defender has a cancellation receipt: ' . json_encode($defended->body));
specialCheck((runCommand($db, 'token.attack.area.oppose', $batch, true, 'account-gm')->body['deduplicated'] ?? false) === true,
    'The exact stale batch retry keeps the surviving defense roll.');

$db = pendingRemovalAreaFixture();
$character = $db->payload($sourceKey);
$character['abilities'][] = ['id'=>'pending-removal-allocated', 'effect'=>'complex', 'name'=>'Salve de recette',
    'formula'=>'0', 'castingStatId'=>'', 'manaCost'=>3, 'workflow'=>['version'=>8, 'steps'=>[
        ['id'=>'targets', 'type'=>'targets', 'minTargets'=>2, 'maxTargets'=>2, 'allocationTotal'=>3, 'maximumPerTarget'=>2],
        ['id'=>'strikes', 'type'=>'allocated-attacks', 'sourceStepId'=>'targets', 'awarenessMode'=>'none',
            'damageMode'=>'configured', 'hitMode'=>'automatic', 'statId'=>'',
            'damageComponents'=>[['type'=>'magical', 'formula'=>'7', 'ignoreArmor'=>true]]],
    ]]];
$db->put($sourceKey, $character);
$allocatedAbility = $character['abilities'][1];
$allocations = [['tokenId'=>'token-monster', 'count'=>2], ['tokenId'=>'token-monster-two', 'count'=>1]];
$plan = array_map(static fn(string $id): array => ['tokenId'=>$id, 'attackId'=>'pending-removal-allocated',
    'statId'=>'', 'opposed'=>false], ['token-monster','token-monster','token-monster-two']);
$prepared = runCommand($db, 'ability.complex', ['action'=>'start', 'sceneId'=>'scene-one', 'sourceTokenId'=>'token-player',
    'abilityId'=>'pending-removal-allocated', 'requestId'=>'allocation-removal-start', 'initialSelection'=>[
        'allocations'=>$allocations, 'attackPlan'=>$plan,
    ]]);
specialCheck($prepared->status === 200 && !empty($prepared->body['pendingAreaGate']), 'A series prepares before deletion: ' . json_encode($prepared->body));
$parent = $db->payload('activity')['pendingAttacks'][0];
specialCheck(pendingRemovalDelete($db, ['token-monster'])->status === 200, 'One selected target of the series can be deleted.');
$released = pendingRemovalApproval($db, $parent, []);
$execution = $released->body['execution'] ?? [];
specialCheck($released->status === 200 && ($execution['workflow']['steps'][0]['allocationTotal'] ?? null) === 1
    && ($execution['workflow']['steps'][0]['minTargets'] ?? null) === 1
    && array_column($execution['stepStates']['targets']['attackPlan'] ?? [], 'tokenId') === ['token-monster-two'],
    'A series preserves the survivor’s allocated strike, without reallocating the deleted strikes: ' . json_encode($released->body));
specialCheck($db->payload($sourceKey)['abilities'] === $character['abilities'],
    'The adaptation never alters the configured ability.');

function pendingRemovalAllocatedCommand(MemoryConnection $db, array $execution, array $command): TestResponse
{
    return runCommand($db, 'ability.complex', ['action'=>'command','executionId'=>$execution['id'],
        'requestId'=>'remove-allocated-' . randomToken(12), 'expectedRevision'=>$execution['revision'], 'command'=>$command]);
}

function pendingRemovalAllocatedHit(MemoryConnection $db, array $execution, string $target): TestResponse
{
    return runCommand($db, 'token.attack', ['sceneId'=>'scene-one','sourceTokenId'=>'token-player','targetTokenId'=>$target,
        'attackKind'=>'ability','attackId'=>'pending-removal-allocated','statId'=>'','opposed'=>false,
        'complexExecutionId'=>$execution['id'],'requestId'=>'remove-allocated-hit-' . randomToken(12)]);
}

foreach ([false, true] as $alreadyConfirmed) {
    $db = pendingRemovalAreaFixture();
    $character = $db->payload($sourceKey);
    $character['abilities'][] = $allocatedAbility;
    $db->put($sourceKey, $character);
    $series = runCommand($db, 'ability.complex', ['action'=>'start','sceneId'=>'scene-one','sourceTokenId'=>'token-player',
        'abilityId'=>'pending-removal-allocated','requestId'=>'allocated-active-removal-' . randomToken(16),
        'initialSelection'=>['allocations'=>$allocations,'attackPlan'=>$plan]]);
    $initialGate = $db->payload('activity')['pendingAttacks'][0];
    $approved = pendingRemovalApproval($db, $initialGate, []);
    specialCheck($series->status === 200 && $approved->status === 200, 'The series is genuinely active before deletion.');
    $execution = $approved->body['execution'];
    $first = pendingRemovalAllocatedCommand($db, $execution, ['action'=>'prepare-target','targetTokenId'=>'token-monster']);
    $strike = pendingRemovalAllocatedHit($db, $first->body['execution'], 'token-monster');
    specialCheck($first->status === 200 && $strike->status === 200 && $strike->body['attack']['status'] === 'applied',
        'The first actual allocated strike executes: ' . json_encode($strike->body));
    $originalResult = $strike->body['attack'];
    $active = $db->payload('activity')['abilityExecutions'][0];
    if ($alreadyConfirmed) {
        $confirmed = pendingRemovalAllocatedCommand($db, $active, ['action'=>'confirm-attack','attackRequestId'=>$originalResult['requestId']]);
        specialCheck($confirmed->status === 200, 'The first strike is already recorded before deletion.');
        $next = pendingRemovalAllocatedCommand($db, $confirmed->body['execution'], ['action'=>'prepare-target','targetTokenId'=>'token-monster']);
        specialCheck($next->status === 200, 'The removed pawn is preparing its second strike.');
        $active = $next->body['execution'];
    }
    specialCheck(pendingRemovalDelete($db, ['token-monster'])->status === 200, 'The pawn can be deleted mid-series.');
    $current = $db->payload('activity')['abilityExecutions'][0];
    $rows = array_column($current['stepStates']['strikes']['targets'], null, 'tokenId');
    specialCheck($current['revision'] === $active['revision'] + 1 && $current['stepStates']['strikes']['pendingTargetTokenId'] === ''
        && $rows['token-monster']['attackCount'] === 1 && count($rows['token-monster']['attacks']) === 1
        && $rows['token-monster']['attacks'][0]['id'] === $originalResult['id']
        && $rows['token-monster']['attacks'][0]['status'] === 'applied'
        && array_column($current['stepStates']['targets']['attackPlan'], 'tokenId') === ['token-monster','token-monster-two'],
        'The existing receipt is attached once, the executed prefix is kept and the obsolete strike is removed.');
    $currentActivity = $db->payload('activity');
    specialCheck(applicationCancelPendingAttacksForRemovedTokens($currentActivity,
        ['scene-one'=>['token-monster'=>true]], $current['updatedAt'] + 10) === $currentActivity,
        'A repeated cleanup of the same missing pawn leaves the active execution revision unchanged.');
    $next = pendingRemovalAllocatedCommand($db, $current, ['action'=>'prepare-target','targetTokenId'=>'token-monster-two']);
    $last = pendingRemovalAllocatedHit($db, $next->body['execution'], 'token-monster-two');
    $current = $db->payload('activity')['abilityExecutions'][0];
    $finished = pendingRemovalAllocatedCommand($db, $current, ['action'=>'confirm-attack','attackRequestId'=>$last->body['attack']['requestId']]);
    specialCheck($next->status === 200 && $last->status === 200 && $finished->body['execution']['status'] === 'completed',
        'The surviving strike runs and the original series reaches completion.');
}

$db = pendingRemovalAreaFixture();
$character = $db->payload($sourceKey);
$character['abilities'][] = $allocatedAbility;
$db->put($sourceKey, $character);
$series = runCommand($db, 'ability.complex', ['action'=>'start','sceneId'=>'scene-one','sourceTokenId'=>'token-player',
    'abilityId'=>'pending-removal-allocated','requestId'=>'all-allocated-removed-start',
    'initialSelection'=>['allocations'=>$allocations,'attackPlan'=>$plan]]);
$initialGate = $db->payload('activity')['pendingAttacks'][0];
$approved = pendingRemovalApproval($db, $initialGate, []);
$spent = $db->payload($sourceKey)['resources']['mana'];
specialCheck($approved->status === 200 && pendingRemovalDelete($db, ['token-monster','token-monster-two'])->status === 200
    && $db->payload('activity')['abilityExecutions'][0]['status'] === 'completed'
    && $db->payload($sourceKey)['resources']['mana'] === $spent,
    'If every active allocated target is removed, the already cast series ends without a refund.');

$chancePrepared = null;
for ($attempt = 0; $attempt < 35; ++$attempt) {
    $db = pendingRemovalAreaFixture('point');
    $character = $db->payload($sourceKey);
    $ability = $character['abilities'][0];
    $ability['damageTargeting'] = [...$ability['damageTargeting'], 'shape'=>'cone', 'lengthCells'=>4,
        'defenseSelection'=>'gm-agility'];
    $ability['castGate'] = ['version'=>1, 'kind'=>'chance', 'blockOn'=>'critical-failure', 'defenseSelection'=>'gm-agility'];
    $character['abilities'] = [$ability];
    $db->put($sourceKey, $character);
    $launched = runCommand($db, 'token.attack', ['sceneId'=>'scene-one', 'sourceTokenId'=>'token-player',
        'targetTokenId'=>'token-player', 'attackKind'=>'ability', 'attackId'=>$ability['id'],
        'targetPoint'=>['x'=>80, 'y'=>50], 'requestId'=>'pending-removal-cone-' . randomToken(12)]);
    $candidate = $db->payload('activity')['pendingAttacks'][0] ?? null;
    if ($launched->status !== 200 || ($candidate['areaGate']['kind'] ?? null) !== 'chance') break;
    if (($candidate['areaGate']['chanceOutcome']['code'] ?? null) !== 'critical-failure') {
        $chancePrepared = $candidate;
        break;
    }
}
specialCheck($chancePrepared !== null && $chancePrepared['areaGate']['targetTokenIds'] === ['token-monster','token-monster-two'],
    'The chance cone tests the real cast with two targets: ' . json_encode($launched->body));
$paid = $db->payload($sourceKey)['resources']['mana'];
$hp = $db->payload($neighborKey)['hp'];
specialCheck(pendingRemovalDelete($db, ['token-monster'])->status === 200, 'One target of the cone can disappear.');
$remainingCone = $db->payload('activity')['pendingAttacks'][0];
specialCheck($remainingCone['hit'] === $chancePrepared['hit']
    && $remainingCone['areaGate']['chanceOutcome'] === $chancePrepared['areaGate']['chanceOutcome'],
    'The cone keeps its actual casting roll.');
$concluded = pendingRemovalApproval($db, $chancePrepared, ['token-monster']);
specialCheck($concluded->status === 200 && array_column($concluded->body['areaAttacks'], 'targetTokenId') === ['token-monster-two']
    && $db->payload($neighborKey)['hp'] === $hp - 7 && $db->payload($sourceKey)['resources']['mana'] === $paid,
    'The charged cone damages the survivor without charging again or restoring spent resources: ' . json_encode($concluded->body));

$db = pendingRemovalAreaFixture();
$db->put('initiative:scene-one', [...$db->payload('initiative:scene-one'), 'active'=>false]);
$device = ['id'=>'pending-removal-device', 'itemId'=>'old-item', 'abilityId'=>'device-test', 'name'=>'Dispositif',
    'creatorCharacterId'=>'removed-character', 'sourceTokenId'=>'removed-token', 'controllerAccountId'=>'account-player',
    'sceneId'=>'scene-one', 'layerId'=>'ground', 'x'=>28, 'y'=>50, 'status'=>'active', 'revision'=>3,
    'remainingTurns'=>1, 'elapsedTurns'=>0, 'elapsedTicks'=>0, 'mana'=>60, 'waitingForConsent'=>false,
    'definition'=>dsDefinition(['kind'=>'explosive', 'damageFormula'=>'32', 'damageType'=>'ignore', 'radiusCells'=>2, 'delayTurns'=>1])];
$db->put('devices', [...dsEmpty(), 'devices'=>[$device]]);
$trigger = runCommand($db, 'mechanics.command', ['command'=>'scene.advance', 'arguments'=>[
    'sceneId'=>'scene-one', 'requestId'=>'pending-removal-device-trigger',
]], true, 'account-gm');
$frozenDevice = $db->payload('activity')['pendingAttacks'][0] ?? [];
specialCheck($trigger->status === 200 && ($frozenDevice['areaGate']['kind'] ?? '') === 'device-damage',
    'The device authoritatively prepares damage: ' . json_encode($trigger->body));
specialCheck(pendingRemovalDelete($db, ['token-monster'])->status === 200, 'One device recipient can be removed.');
$survivingDevice = $db->payload('activity')['pendingAttacks'][0];
specialCheck($survivingDevice['areaGate']['deviceDamage']['rolled'] === $frozenDevice['areaGate']['deviceDamage']['rolled']
    && !in_array('token-monster', array_column($survivingDevice['areaGate']['deviceDamage']['targets'], 'tokenId'), true),
    'Device recovery preserves the rolled amount and removes only the deleted target row.');
$deviceResolved = pendingRemovalApproval($db, $frozenDevice, ['token-monster']);
specialCheck($deviceResolved->status === 200
    && in_array('token-monster-two', array_column($deviceResolved->body['areaAttacks'], 'targetTokenId'), true)
    && !in_array('token-monster', array_column($deviceResolved->body['areaAttacks'], 'targetTokenId'), true),
    'The device still resolves on its surviving targets: ' . json_encode($deviceResolved->body));

$db = pendingRemovalAreaFixture();
$character = $db->payload($sourceKey);
$character['stats']['dexterity'] = 100;
$character['weaponAttacks'][0] = [...$character['weaponAttacks'][0], 'targetCount'=>2, 'reach'=>'ranged', 'rangeCells'=>10];
$db->put($sourceKey, $character);
$weapon = runCommand($db, 'token.attack', ['sceneId'=>'scene-one','sourceTokenId'=>'token-player',
    'targetTokenId'=>'token-monster','targetTokenIds'=>['token-monster','token-monster-two'],'attackKind'=>'weapon',
    'attackId'=>'main','statId'=>'weapon-skill','weaponSkill'=>100,'requestId'=>'pending-removal-weapon-attack']);
specialCheck($weapon->status === 200 && !empty($weapon->body['pendingAreaGate']), 'The two-target weapon starts: ' . json_encode($weapon->body));
$weaponBefore = $db->payload('activity')['pendingAttacks'][0];
specialCheck(pendingRemovalDelete($db, ['token-monster'])->status === 200, 'The first weapon target can be removed.');
$weaponAfter = $db->payload('activity')['pendingAttacks'][0];
specialCheck($weaponAfter['areaGate']['requestBody']['targetTokenId'] === 'token-monster-two'
    && $weaponAfter['areaGate']['preparedHit']['rolled'] === $weaponBefore['areaGate']['preparedHit']['rolled'],
    'The surviving weapon target becomes the dispatcher primary without rerolling.');
$weaponResolved = pendingRemovalApproval($db, $weaponBefore, []);
specialCheck($weaponResolved->status === 200 && array_column($weaponResolved->body['areaAttacks'], 'targetTokenId') === ['token-monster-two'],
    'A primary weapon deletion still permits confirmation for its companion: ' . json_encode($weaponResolved->body));

fwrite(STDOUT, json_encode(['ok' => true, 'checks' => $specialChecks], JSON_UNESCAPED_UNICODE) . PHP_EOL);
