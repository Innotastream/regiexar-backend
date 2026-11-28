<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-special-effects.php';

function movementFixture(string $origin = 'caster'): MemoryConnection
{
    $db = specialFixture();
    $character = $db->payload('character:character-player');
    $character['abilities'] = [[
        'id'=>'movement-recovery-area', 'name'=>'Zone de recette', 'effect'=>'damage',
        'formula'=>'7', 'damageType'=>'ignore', 'castingStatId'=>'', 'manaCost'=>3, 'fatigueCost'=>2,
        'damageTargeting'=>['mode'=>'area', 'origin'=>$origin, 'radiusCells'=>4,
            'affectCaster'=>false, 'affectAllies'=>true, 'affectEnemies'=>true],
    ]];
    $db->put('character:character-player', $character);
    foreach ([
        'token-player'=>['Lanceur', 20.375, 50],
        'token-monster'=>['Garde', 25.125, 50],
        'token-monster-two'=>['Archer', 27.25, 50],
        'token-independent'=>['Sanglier', 90, 90],
    ] as $id => [$name, $x, $y]) {
        $key = 'token:scene-one:' . $id;
        $db->put($key, [...$db->payload($key), 'name'=>$name, 'x'=>$x, 'y'=>$y, 'layerId'=>'ground', 'size'=>40]);
    }
    $independent = 'token:scene-one:token-independent';
    $db->put($independent, [...$db->payload($independent), 'characterId'=>null, 'controllerPlayerId'=>null]);
    $index = $db->payload('token-index:scene-one');
    $index['order'][] = 'token-independent';
    $db->put('token-index:scene-one', $index);
    return $db;
}

function prepareMovementArea(MemoryConnection $db, string $target = 'token-player'): array
{
    $response = runCommand($db, 'token.attack', [
        'sceneId'=>'scene-one', 'sourceTokenId'=>'token-player', 'targetTokenId'=>$target,
        'attackKind'=>'ability', 'attackId'=>'movement-recovery-area', 'statId'=>'', 'opposed'=>false,
        'requestId'=>'area-movement-' . randomToken(16),
    ]);
    specialCheck($response->status === 200 && !empty($response->body['pendingAreaGate']), 'Preparation opens: ' . json_encode($response->body));
    specialCheck(!isset($response->body['attack']['areaGate']['targetParties']), 'Prepared party positions are private to the GM');
    return $db->payload('activity')['pendingAttacks'][0];
}

function approveMovementArea(MemoryConnection $db, array $attack, string $decision = 'approve'): TestResponse
{
    return runCommand($db, 'token.attack.area.resolve', [
        'attackId'=>$attack['id'], 'confirmed'=>true, 'decision'=>$decision, 'defenseTokenIds'=>[],
    ], true);
}

function restoreMovementArea(MemoryConnection $db, array $attack, string $id, array $position, bool $gm = true): TestResponse
{
    return runCommand($db, 'token.attack.area.resolve', [
        'attackId'=>$attack['id'], 'confirmed'=>true, 'decision'=>'restore-position',
        'tokenId'=>$id, 'expectedPosition'=>$position,
    ], $gm);
}

function mockTokenPlacement(MemoryConnection $db, string $id, array $change): void
{
    $key = 'token:scene-one:' . $id;
    $db->put($key, [...$db->payload($key), ...$change]);
}

function movementRows(TestResponse $response): array
{
    specialCheck($response->status === 409, 'The prepared action should remain pending: ' . json_encode($response->body));
    return array_column($response->body['details']['areaGateMovement'] ?? [], null, 'tokenId');
}

$db = movementFixture();
$gate = prepareMovementArea($db);
$before = $db->payload('character:character-player');
$preparedActivity = $db->payload('activity');
mockTokenPlacement($db, 'token-player', ['x'=>21, 'y'=>50]);
$rows = movementRows(approveMovementArea($db, $gate));
$source = $rows['token-player'];
specialCheck($source['canRestore'] === true && $source['position'] === ['x'=>21.0, 'y'=>50.0]
    && str_contains($source['message'], 'Lanceur a bougé'), 'A named caster can be restored.');
specialCheck(restoreMovementArea($db, $gate, 'token-player', $source['position'], false)->status === 403,
    'A player cannot restore a position.');
specialCheck(restoreMovementArea($db, $gate, 'token-independent', ['x'=>90, 'y'=>90])->status === 409,
    'A GM cannot use the action to restore an unrelated token.');
mockTokenPlacement($db, 'token-player', ['hidden'=>true]);
specialCheck(restoreMovementArea($db, $gate, 'token-player', $source['position'])->status === 409,
    'A token hidden after the diagnostic cannot be moved through the recovery action.');
mockTokenPlacement($db, 'token-player', ['x'=>22, 'hidden'=>false]);
$retry = restoreMovementArea($db, $gate, 'token-player', $source['position']);
specialCheck($retry->status === 409 && !isset($retry->body['details'])
    && str_contains($retry->body['error'], 'Réessayez la validation'), 'A second movement requires revalidating before restoring.');
$retryRow = movementRows(approveMovementArea($db, $gate))['token-player'];
specialCheck($retryRow['canRestore'] && $retryRow['position']['x'] === 22.0, 'A repeated validation diagnoses the current position.');
$done = restoreMovementArea($db, $gate, 'token-player', $retryRow['position']);
specialCheck($done->status === 200 && $done->body['tokenId'] === 'token-player' && !$done->body['deduplicated']
    && ($db->payload('token:scene-one:token-player')['x'] === 20.375), 'Restore uses the exact original point without snapping.');
$noOp = restoreMovementArea($db, $gate, 'token-player', $retryRow['position']);
specialCheck($noOp->status === 200 && $noOp->body['deduplicated'] && $noOp->body['revision'] === $done->body['revision'],
    'A retry after successful restoration makes no change.');
specialCheck($db->payload('activity') === $preparedActivity && $db->payload('character:character-player') === $before,
    'The position correction rolls no dice, applies no effect and spends no resource.');
$approved = approveMovementArea($db, $gate);
specialCheck($approved->status === 200 && count(array_filter($approved->body['areaAttacks'], static fn(array $attack): bool => empty($attack['areaAnchorOnly']))) === 2
    && $db->payload('character:character-player')['resources']['mana'] === $before['resources']['mana'] - 3,
    'The original attack approves and pays only once after correction.');
specialCheck(restoreMovementArea($db, $gate, 'token-player', $retryRow['position'])->status === 409,
    'Only still-pending attacks may authorize restoring a position.');

$db = movementFixture();
$gate = prepareMovementArea($db);
mockTokenPlacement($db, 'token-monster', ['x'=>30]);
specialCheck(approveMovementArea($db, $gate)->status === 200, 'A target moving within the area is still valid.');

$db = movementFixture();
$gate = prepareMovementArea($db);
mockTokenPlacement($db, 'token-monster', ['x'=>78]);
mockTokenPlacement($db, 'token-independent', ['x'=>31, 'y'=>50]);
$rows = movementRows(approveMovementArea($db, $gate));
specialCheck(array_keys($rows) === ['token-monster', 'token-independent'] && $rows['token-monster']['canRestore']
    && !$rows['token-independent']['canRestore'] && $rows['token-independent']['tokenName'] === 'Sanglier',
    'The GM sees the departure and arrival by name. Only the prepared target can be restored: ' . json_encode($rows));
mockTokenPlacement($db, 'token-monster', ['x'=>32]);
mockTokenPlacement($db, 'token-independent', ['x'=>90, 'y'=>90]);
specialCheck(approveMovementArea($db, $gate)->status === 200,
    'Returning to any eligible point in the area permits confirmation without teleporting the target.');

$db = movementFixture('target');
$gate = prepareMovementArea($db, 'token-monster');
mockTokenPlacement($db, 'token-monster', ['x'=>31]);
$anchor = movementRows(approveMovementArea($db, $gate))['token-monster'];
specialCheck($anchor['canRestore'] && $anchor['tokenName'] === 'Garde', 'The anchor of a unit-targeted area is diagnosed strictly.');
specialCheck(restoreMovementArea($db, $gate, 'token-monster', $anchor['position'])->status === 200
    && approveMovementArea($db, $gate)->status === 200, 'Restoring the anchor releases the same prepared attack.');

$db = movementFixture();
$gate = prepareMovementArea($db);
mockTokenPlacement($db, 'token-monster', ['x'=>30, 'layerId'=>'upper']);
$wrongLayer = movementRows(approveMovementArea($db, $gate))['token-monster'];
specialCheck(!$wrongLayer['canRestore'] && str_contains($wrongLayer['message'], 'niveau'),
    'A different level is explained without silently moving the target between floors.');
specialCheck(restoreMovementArea($db, $gate, 'token-monster', $wrongLayer['position'])->status === 409,
    'A direct request cannot force a same-position restore on a different floor.');
$index = $db->payload('token-index:scene-one');
$index['order'] = array_values(array_diff($index['order'], ['token-monster']));
$db->put('token-index:scene-one', $index);
$deleted = movementRows(approveMovementArea($db, $gate))['token-monster'];
specialCheck(!$deleted['canRestore'] && $deleted['tokenName'] === 'Garde'
    && restoreMovementArea($db, $gate, 'token-monster', $wrongLayer['position'])->status === 409,
    'An unindexed legacy token is treated as removed and cannot be resurrected by the action.');
specialCheck(approveMovementArea($db, $gate, 'reject')->status === 200, 'The GM can always refuse the blocked attack.');
fwrite(STDOUT, json_encode(['ok'=>true, 'checks'=>$specialChecks], JSON_THROW_ON_ERROR) . PHP_EOL);
