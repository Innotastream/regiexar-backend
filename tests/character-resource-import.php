<?php

declare(strict_types=1);

define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-lifecycle.php';

$db = fixture();
$key = 'character:character-player';
$sheet = $db->payload($key);
$sheet['fatigue'] = ['current' => 12, 'max' => 150];
$sheet['secret'] = ['notes' => 'Secret de recette'];
$sheet['resources']['mentalResistance'] = 7;
$db->put($key, $sheet);

$legacyCloneKey = 'token:scene-one:token-provenance-clone';
$legacyClone = [
    'id' => 'token-provenance-clone',
    'characterId' => 'character-player',
    'cloneSourceTokenId' => 'token-player',
    'controllerPlayerId' => 'account-player',
    'hp' => 28,
    'maxHp' => 40,
    'mana' => 9,
    'maxMana' => 12,
    'x' => 55,
    'y' => 50,
];
$db->put($legacyCloneKey, $legacyClone);
$tokenIndex = $db->payload('token-index:scene-one');
$tokenIndex['order'][] = $legacyClone['id'];
$db->put('token-index:scene-one', $tokenIndex);

$request = [
    'characterId' => 'character-player',
    'patch' => ['resources' => ['hp' => -0.5, 'mana' => 0], 'fatigue' => ['current' => 0]],
    'expectedResources' => ['hp' => 10, 'mana' => 5, 'fatigue' => 12],
];
$import = static fn (array $input): TestResponse => runCommand($db, 'character.import-resources', $input);
$result = runCommand($db, 'character.import-resources', $request, false, 'account-other');
requireTactical($result->status === 403 && $result->body['code'] === 'character_forbidden', 'Other players cannot update or probe baselines.');
$result = runCommand($db, 'character.import-resources', $request, true, 'account-gm');
requireTactical($result->status === 403 && $result->body['code'] === 'player_mode_required', 'GM mode cannot use a player import.');
foreach ([
    ['resources' => ['hp' => -0.5, 'mana' => 0, 'maxHp' => 200], 'fatigue' => ['current' => 0]],
    ['resources' => ['hp' => -0.5, 'mana' => 0], 'fatigue' => ['current' => '0']],
    ['resources' => ['hp' => -0.5, 'mana' => 0]],
] as $patch) {
    $result = $import([...$request, 'patch' => $patch]);
    requireTactical($result->status === 400 && $result->body['code'] === 'invalid_character_resource_import', 'Rejected extra fields, strings and mismatched field sets.');
}

$result = $import([...$request, 'patch' => ['resources' => ['hp' => 101, 'mana' => 0], 'fatigue' => ['current' => 0]]]);
requireTactical($result->status === 422 && $result->body['code'] === 'character_resource_import_out_of_bounds'
    && $db->payload($key) === $sheet, 'Rejected above-max HP without affecting other imported values.');

$damage = runCommand($db, 'token.resource.adjust', [
    'sceneId' => 'scene-one', 'tokenId' => 'token-player', 'resource' => 'hp', 'delta' => -4, 'requestId' => 'resource-import-damage-001',
], true, 'account-gm');
requireTactical($damage->status === 200 && $db->payload($key)['resources']['hp'] === 6, 'Current sheet recorded genuine intervening token damage.');
$result = $import($request);
requireTactical($result->status === 409 && $result->body['code'] === 'character_resources_changed', 'Concurrent damage invalidates preview.');
requireTactical($db->payload($key)['resources']['mana'] === 5 && $db->payload($key)['fatigue']['current'] === 12, 'No partial writes on conflict.');

$noted = $db->payload($key);
$noted['publicNotes'] = 'Ajout depuis un autre écran';
$db->put($key, $noted);
$fresh = [...$request, 'expectedResources' => ['hp' => 6, 'mana' => 5, 'fatigue' => 12]];
$result = $import($fresh);
$record = $db->payload($key);
requireTactical($result->status === 200 && !isset($result->body['character']['secret']), 'Owner can import and receives a private-field-safe response.');
requireTactical($record['resources'] === ['hp' => -0.5, 'maxHp' => 100, 'mana' => 0, 'maxMana' => 10, 'mentalResistance' => 7]
    && $record['fatigue']['current'] === 0 && $record['fatigue']['max'] === 150, 'Negative fractional HP and zero apply with all other resource data intact.');
requireTactical($record['publicNotes'] === $noted['publicNotes'] && $record['secret'] === $sheet['secret'], 'Concurrent notes and GM fields are preserved.');
requireTactical($db->payload('token:scene-one:token-player')['hp'] === -0.5 && $db->payload('token:scene-two:token-copy')['mana'] === 0
    && $db->payload('token:scene-one:token-independent')['hp'] === 40, 'Linked tokens track the sheet without changing the independent clone.');
requireTactical($db->payload($legacyCloneKey) === $legacyClone
    && unitIdForToken($legacyClone) === 'unit_token-provenance-clone',
    'Legacy clone provenance alone keeps its own identity and resources when importing the original sheet.');

$expected = $result->body['revision'];
$result = $import([...$request, 'expectedResources' => ['hp' => -0.5, 'mana' => 0, 'fatigue' => 0]]);
requireTactical($result->status === 200 && $result->body['revision'] === $expected, 'No-op import does not write or generate another action.');
echo json_encode(['ok' => true, 'checks' => $GLOBALS['checks']], JSON_UNESCAPED_UNICODE) . PHP_EOL;
