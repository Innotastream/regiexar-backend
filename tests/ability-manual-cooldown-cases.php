<?php

declare(strict_types=1);

$cooldownTable = fixture();
applicationResourceReceiptLedgerEnabled($cooldownTable, true);
$cooldownCharacterKey = 'character:character-player';
$cooldownCharacter = $cooldownTable->payload($cooldownCharacterKey);
$cooldownAbility = [
    ...$cooldownCharacter['abilities'][0], 'cooldownRounds' => 3, 'restRecharge' => 'short',
    'usesPerRest' => 3, 'usesPerCombat' => 4, 'reusableInTurn' => true, 'manaCost' => 3, 'fatigueCost' => 12,
];
$cooldownCharacter['abilities'] = [$cooldownAbility];
$cooldownTable->put($cooldownCharacterKey, $cooldownCharacter);
$cooldownClockKey = 'initiative:scene-two';
$cooldownClock = ['active' => true, 'combatId' => 'cooldown-combat', 'round' => 5, 'turnSerial' => 7, 'order' => ['token-copy'], 'currentIndex' => 0];
$cooldownTable->put($cooldownClockKey, $cooldownClock);
$cooldownActivity = $cooldownTable->payload('activity');
$cooldownActivity['actionTimers'] = [[
    'id' => 'timer-cooldown-origin', 'sceneId' => 'scene-two', 'abilityId' => 'ability-one',
    'characterId' => 'character-player', 'tokenId' => '', 'restRecharge' => 'short', 'restUseCount' => 1,
    'combatId' => 'cooldown-combat', 'combatUseLimit' => 4, 'combatUseCount' => 2,
    'cooldown' => 4, 'usedRound' => 5, 'readyRound' => 9, 'cooldownActive' => true,
    'reusableInTurn' => true, 'turnKey' => applicationAbilityTurnKey($cooldownClock), 'useCount' => 2,
]];
$cooldownTable->put('activity', $cooldownActivity);
$cooldownCommand = [
    'sceneId' => 'scene-two', 'combatId' => 'cooldown-combat', 'tokenId' => 'token-copy',
    'abilityId' => 'ability-one', 'requestId' => 'manual-cooldown-rounds-001',
];
$beforeDomains = $cooldownTable->domains;
$deniedCooldown = runCommand($cooldownTable, 'ability.cooldown.start', $cooldownCommand);
requireTactical($deniedCooldown->status === 403 && $cooldownTable->domains === $beforeDomains,
    'Only the GM may start a manual cooldown');
$staleCooldown = runCommand($cooldownTable, 'ability.cooldown.start', [...$cooldownCommand, 'combatId' => 'old'], true, 'account-gm');
requireTactical($staleCooldown->status === 409 && $staleCooldown->body['code'] === 'stale_combat' && $cooldownTable->domains === $beforeDomains,
    'Manual cooldown rejects a stale battle without changing anything');
$roundCooldown = runCommand($cooldownTable, 'ability.cooldown.start', $cooldownCommand, true, 'account-gm');
requireTactical($roundCooldown->status === 200 && $roundCooldown->body['applied'] === true,
    'The GM can start a cooldown from a linked pawn in a private working scene');
$roundTimer = $roundCooldown->body['timer'];
requireTactical($roundTimer['sceneId'] === 'scene-two' && $roundTimer['readyRound'] === 9 && $roundTimer['cooldown'] === 3
    && $roundTimer['characterId'] === 'character-player' && $roundTimer['tokenId'] === '' && $roundTimer['ownerPlayerId'] === 'account-player'
    && $roundTimer['restUseCount'] === 1 && $roundTimer['combatUseCount'] === 2 && $roundTimer['useCount'] === 2
    && $roundTimer['reusableInTurn'] === false && $cooldownTable->payload('table')['activeSceneId'] === 'scene-one',
    'Manual round cooldown follows the real sheet, immediately blocks reuse and preserves both quotas');
$afterActivity = $cooldownTable->payload('activity');
requireTactical($afterActivity['rolls'] === [] && $afterActivity['pendingAttacks'] === [] && $afterActivity['attackReceipts'] === []
    && empty($afterActivity['abilityExecutions']) && empty($afterActivity['abilityCueEvents'])
    && array_column($afterActivity['playerActions'], 'summary') === ['Met une capacité en recharge']
    && array_diff_key($cooldownTable->domains, ['activity' => true]) === array_diff_key($beforeDomains, ['activity' => true]),
    'Starting a cooldown produces no roll, cast, effect, resource or token write');
$roundOwner = ['characterId' => 'character-player', 'tokenId' => ''];
$castingSource = synchronizeOnlineCharacterToken($cooldownTable->payload('token:scene-two:token-copy'), $cooldownCharacter);
$castingBlocked = false;
try {
    applicationAbilityCastingPlan($cooldownAbility, $castingSource, 'scene-two', $cooldownClock, [$roundTimer]);
} catch (RuntimeException $error) {
    $castingBlocked = $error->getMessage() === 'ability_on_cooldown';
}
requireTactical($castingBlocked, 'The usual casting pipeline enforces the manually started recharge');
requireTactical(applicationAbilityCooldownReadiness($roundOwner, $cooldownAbility, 'scene-two', $cooldownClock, [$roundTimer]) === false
    && applicationAbilityCooldownReadiness($roundOwner, $cooldownAbility, 'scene-two', [...$cooldownClock, 'round' => 9], [$roundTimer]) === true,
    'The configured round clock releases the skill normally');
$noopCommand = [...$cooldownCommand, 'requestId' => 'manual-cooldown-rounds-002'];
$noop = runCommand($cooldownTable, 'ability.cooldown.start', $noopCommand, true, 'account-gm');
requireTactical($noop->status === 200 && $noop->body['applied'] === false
    && $cooldownTable->payload('activity')['actionTimers'] === [$roundTimer],
    'A second admin request leaves a running cooldown intact');
$cooldownTable->put($cooldownClockKey, [...$cooldownClock, 'round' => 9]);
$replayedRevision = $cooldownTable->revision;
$replayed = runCommand($cooldownTable, 'ability.cooldown.start', $cooldownCommand, true, 'account-gm');
$replayedNoop = runCommand($cooldownTable, 'ability.cooldown.start', $noopCommand, true, 'account-gm');
requireTactical($replayed->body['timer'] === $roundTimer && $replayedNoop->body['applied'] === false
    && $cooldownTable->revision === $replayedRevision
    && count($cooldownTable->resourceReceiptLedger) === 2,
    'Replaying the applied request or the no-op never starts another cooldown');

$cloneKey = 'token:scene-one:token-independent';
$clone = $cooldownTable->payload($cloneKey);
$clone['controllerPlayerId'] = 'account-player';
$clone['abilities'] = [[...$cooldownAbility, 'restRecharge' => 'long', 'usesPerRest' => 2]];
$cooldownTable->put($cloneKey, $clone);
$cooldownTable->put('initiative:scene-one', ['active' => false, 'order' => [], 'round' => 1]);
$cloneCommand = [
    'sceneId' => 'scene-one', 'combatId' => '', 'tokenId' => 'token-independent', 'abilityId' => 'ability-one',
    'requestId' => 'manual-cooldown-clone-001',
];
$cloneCooldown = runCommand($cooldownTable, 'ability.cooldown.start', $cloneCommand, true, 'account-gm');
$cloneTimer = $cloneCooldown->body['timer'] ?? [];
requireTactical($cloneCooldown->status === 200 && $cloneTimer['characterId'] === '' && $cloneTimer['tokenId'] === 'token-independent'
    && $cloneTimer['restRecharge'] === 'long' && $cloneTimer['restUseCount'] === 2 && $cloneTimer['cooldown'] === 0
    && $cooldownTable->payload($cloneKey) === $clone
    && in_array($roundTimer, $cooldownTable->payload('activity')['actionTimers'], true),
    'A legacy autonomous clone uses its own long rest timer and does not touch the model');

$cloneTimerProjection = static function (array $tokens, string $account, string $scene = 'scene-one', bool $stream = false) use ($cloneTimer, $cooldownCharacter): array {
    $state = [
        'activeSceneId' => $scene,
        'characters' => [$cooldownCharacter],
        'actionTimers' => [$cloneTimer],
        'initiative' => [],
        'map' => ['tokens' => $tokens],
    ];
    $projection = publicPlayerState($state, ['id' => $account, 'display_name' => 'Fictional player'], [], $stream);
    return array_column($projection['actionTimers'], 'id');
};
$transferredClone = [...$clone, 'controllerPlayerId' => 'account-other'];
requireTactical($cloneTimerProjection([$clone], 'account-player') === [$cloneTimer['id']]
    && $cloneTimerProjection([$transferredClone], 'account-player') === []
    && $cloneTimerProjection([$transferredClone], 'account-other') === [$cloneTimer['id']],
    'Only the current controller receives the autonomous cooldown after a control transfer');
$possessedClone = [...$clone, 'controlEffect' => [
    'id' => 'fictional-possession', 'label' => 'Contrôle fictif', 'controllerId' => 'account-other',
]];
requireTactical($cloneTimerProjection([$possessedClone], 'account-other') === [$cloneTimer['id']]
    && $cloneTimerProjection([$possessedClone], 'account-player') === [],
    'Temporary control changes the cooldown viewer without changing the owner stored on the timer');
requireTactical($cloneTimerProjection([], 'account-player') === []
    && $cloneTimerProjection([[...$clone, 'hidden' => true]], 'account-player') === []
    && $cloneTimerProjection([[...$clone, 'followCharacter' => true]], 'account-player') === []
    && $cloneTimerProjection([$clone], 'account-player', 'scene-two') === []
    && $cloneTimerProjection([$clone], 'account-player', 'scene-one', true) === [],
    'Deleted, hidden and linked pawns, equal ids in another scene and the stream do not expose an autonomous cooldown');

$duplicateSceneTimer = [...$cloneTimer, 'id' => 'same-pawn-id-other-scene', 'sceneId' => 'scene-two'];
$otherCloneTimer = [...$cloneTimer, 'id' => 'other-clone', 'tokenId' => 'token-other-clone'];
$cleanupActivity = $cooldownTable->payload('activity');
$cleanupActivity['actionTimers'] = [$cloneTimer, $duplicateSceneTimer, $roundTimer, $otherCloneTimer];
$cleanupTable = fixture();
$cleanupTable->put('activity', $cleanupActivity);
$removal = prepareApplicationDomainDelete($cloneKey, $cleanupTable->domains[$cloneKey]);
$reconciled = array_column(applicationCancelAttacksForDeletedTokens($cleanupTable, [$removal]), null, 'key');
requireTactical($reconciled['activity']['payload']['actionTimers'] === [$duplicateSceneTimer, $roundTimer, $otherCloneTimer]
    && array_column($reconciled['activity']['payload']['actionTimerTombstones'], 'id') === [$cloneTimer['id']],
    'Removing an autonomous clone deletes only its recharge and writes a tombstone in the same patch');
$arrival = prepareApplicationDomainUpsert('token:scene-two:token-independent', $clone, null);
$moving = array_column(applicationCancelAttacksForDeletedTokens($cleanupTable, [$removal, $arrival]), null, 'key');
requireTactical(!isset($moving['activity']), 'A transfer is not treated as a deletion of the moving cooldown');
$sceneRemoval = prepareApplicationDomainDelete('scene:scene-one', $cleanupTable->domains['scene:scene-one']);
$reconciledScene = array_column(applicationCancelAttacksForDeletedTokens($cleanupTable, [$sceneRemoval]), null, 'key');
requireTactical($reconciledScene['activity']['payload']['actionTimers'] === [$duplicateSceneTimer, $roundTimer]
    && array_column($reconciledScene['activity']['payload']['actionTimerTombstones'], 'id') === [$cloneTimer['id'], $otherCloneTimer['id']],
    'Removing a scene purges its autonomous cooldowns and keeps the model and equal ids in another scene');
$afterClientRemoval = [...$cleanupActivity, 'actionTimers' => [$duplicateSceneTimer, $roundTimer, $otherCloneTimer]];
$clientActivity = prepareApplicationDomainUpsert('activity', $afterClientRemoval, $cleanupTable->domains['activity']);
$reconciledClient = array_column(applicationCancelAttacksForDeletedTokens($cleanupTable, [$removal, $clientActivity]), null, 'key');
requireTactical($reconciledClient['activity']['payload']['actionTimers'] === $afterClientRemoval['actionTimers']
    && array_column($reconciledClient['activity']['payload']['actionTimerTombstones'], 'id') === [$cloneTimer['id']],
    'Server writes the tombstone even when the same client patch has already removed the cooldown');

$deletionCooldownTable = deletionFixture();
$deletionActivity = $deletionCooldownTable->payload('activity');
array_push($deletionActivity['actionTimers'], $cloneTimer, $duplicateSceneTimer);
$deletionCooldownTable->put('activity', $deletionActivity);
$sheetDeletion = runCommand($deletionCooldownTable, 'character.delete', ['characterId' => 'character-player']);
requireTactical($sheetDeletion->status === 200 && ($sheetDeletion->body['character']['removedTimers'] ?? -1) === 2
    && $deletionCooldownTable->payload('activity')['actionTimers'] === [$duplicateSceneTimer]
    && in_array($cloneTimer['id'], array_column($deletionCooldownTable->payload('activity')['actionTimerTombstones'], 'id'), true),
    'Direct sheet deletion also removes a cooldown whose autonomous pawn is actually deleted');

$cooldownCharacter['abilities'][] = [...$cooldownAbility, 'id' => 'combat-only', 'restRecharge' => 'none', 'cooldownRounds' => 0];
$cooldownTable->put($cooldownCharacterKey, $cooldownCharacter);
$quotaCommand = [
    'sceneId' => 'scene-two', 'combatId' => 'cooldown-combat', 'characterId' => 'character-player',
    'abilityId' => 'combat-only', 'requestId' => 'manual-cooldown-quota-001',
];
$quotaCooldown = runCommand($cooldownTable, 'ability.cooldown.start', $quotaCommand, true, 'account-gm');
requireTactical($quotaCooldown->status === 200 && $quotaCooldown->body['timer']['combatUseCount'] === 4
    && $quotaCooldown->body['timer']['restUseCount'] === 0 && $quotaCooldown->body['timer']['cooldown'] === 0,
    'A skill whose only limit is combat quota becomes unavailable for that combat');
$outsideCooldown = runCommand($cooldownTable, 'ability.cooldown.start', [
    ...$quotaCommand, 'sceneId' => 'scene-one', 'combatId' => '', 'requestId' => 'manual-cooldown-quota-002',
], true, 'account-gm');
requireTactical($outsideCooldown->status === 422 && $outsideCooldown->body['code'] === 'ability_cooldown_unavailable',
    'A combat-only cooldown cannot start outside a combat');

$cooldownCharacter['abilities'][] = [...$cooldownAbility, 'id' => 'rest-priority', 'cooldownRounds' => 0];
$cooldownTable->put($cooldownCharacterKey, $cooldownCharacter);
$cooldownActivity = $cooldownTable->payload('activity');
$otherSceneRest = [...$roundTimer, 'id' => 'timer-remote-rest', 'abilityId' => 'rest-priority', 'sceneId' => 'scene-one'];
$localRest = [...$roundTimer, 'id' => 'timer-local-rest', 'abilityId' => 'rest-priority', 'cooldownActive' => false];
$cooldownActivity['actionTimers'][] = $otherSceneRest;
$cooldownActivity['actionTimers'][] = $localRest;
$cooldownTable->put('activity', $cooldownActivity);
$restCooldown = runCommand($cooldownTable, 'ability.cooldown.start', [
    ...$quotaCommand, 'abilityId' => 'rest-priority', 'requestId' => 'manual-cooldown-rest-001',
], true, 'account-gm');
$restTimer = $restCooldown->body['timer'] ?? [];
requireTactical($restCooldown->status === 200 && $restTimer['restRecharge'] === 'short' && $restTimer['restUseCount'] === 2
    && $restTimer['combatUseCount'] === 2 && $restTimer['cooldown'] === 0 && $restTimer['cooldownActive'] === false
    && in_array($otherSceneRest, $cooldownTable->payload('activity')['actionTimers'], true),
    'A manual short-rest cooldown fills only the missing uses and preserves combat quotas across scenes');

foreach ([
    ['pendingAbilityCasts', ['abilityId' => 'ability-one', 'characterId' => 'character-player'], 'ability_validation_pending'],
    ['pendingAttacks', ['attackId' => 'ability-one', 'deferredAbilityCast' => ['characterId' => 'character-player']], 'ability_validation_pending'],
    ['pendingAttacks', ['attackId' => 'ability-one', 'areaGate' => ['deferred' => true, 'sourceParty' => ['unitId' => 'character-player']]], 'ability_defense_selection_pending'],
] as [$pendingKey, $pendingCast, $errorCode]) {
    $pendingTable = new MemoryConnection(array_map(static fn (array $domain): array => $domain['payload'], $cooldownTable->domains));
    $pendingActivity = $pendingTable->payload('activity');
    $pendingActivity[$pendingKey] = [$pendingCast];
    $pendingTable->put('activity', $pendingActivity);
    $revision = $pendingTable->revision;
    $pendingCooldown = runCommand($pendingTable, 'ability.cooldown.start',
        [...$cooldownCommand, 'requestId' => 'manual-cooldown-pending-001'], true, 'account-gm');
    requireTactical($pendingCooldown->status === 409 && $pendingCooldown->body['code'] === $errorCode
        && $pendingTable->payload('activity') === $pendingActivity && $pendingTable->revision === $revision,
        'The GM must resolve an already pending cast of this skill before starting a cooldown');
}
