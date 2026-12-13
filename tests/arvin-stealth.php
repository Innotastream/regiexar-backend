<?php
declare(strict_types=1);

define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-special-effects.php';

$agility = 'character-stat-agility';
$characterId = 'character-_YwcFjUB3yk_59Y7';
$options = applicationStatRollOptions(['id' => $characterId], $agility);
specialCheck(array_column($options, 'id') === ['arvin-stealth'], 'Arvin has the configured Agility roll option');
specialCheck(applicationHasPassive(['id' => $characterId], 'blood-tracking'), 'Arvin has Blood Tracking');

$specification = applicationTacticalRollSpecification([
    'id' => $characterId, 'stats' => [['id' => $agility, 'label' => 'Agilité', 'value' => 30]],
], ['kind' => 'stat', 'statId' => $agility, 'rollOptionId' => 'arvin-stealth']);
foreach ([35 => ['success', 25], 45 => ['failure', 45], 33 => ['critical-success', 33],
    55 => ['special-success', 55], 66 => ['critical-failure', 66]] as $raw => [$code, $total]) {
    $outcome = classifyOnlineD100Outcome($raw, $specification['threshold'], $specification['modifier'], $specification['resultModifier'], true, true);
    specialCheck($outcome['code'] === $code && $outcome['threshold'] === 40 && $outcome['result'] === $total, 'Arvin classification and effective result for raw '.$raw);
}

$db = specialFixture();
$source = $db->payload('character:character-player');
$source['stats']['agility'] = 30;
$source['fatigue']['current'] = 0;
$source['passiveAbilities'] = $options;
$db->put('character:character-player', $source);
$tokenKey = 'token:scene-one:token-player';
$db->put($tokenKey, synchronizeOnlineCharacterToken($db->payload($tokenKey), $source));

foreach ([false, true] as $gm) {
    foreach ([false, true] as $sheetOnly) {
        $arguments = [
            'requestId' => 'arvin-roll-'.randomToken(20), 'sceneId' => 'scene-one', 'layerId' => 'ground',
            'tokenId' => $sheetOnly ? '' : 'token-player', 'characterId' => $sheetOnly ? 'character-player' : '',
            'kind' => 'stat', 'statId' => $agility, 'rollOptionId' => 'arvin-stealth',
        ];
        $accountId = $gm ? 'account-gm' : 'account-player';
        $response = runCommand($db, 'token.roll', $arguments, $gm, $accountId);
        $roll = $response->body['roll'] ?? [];
        $outcome = $roll['outcome'] ?? [];
        specialCheck($response->status === 200 && ($roll['label'] ?? '') === 'Furtivité'
            && ($outcome['baseThreshold'] ?? null) === 30 && ($outcome['threshold'] ?? null) === 40
            && ($outcome['resultModifier'] ?? null) === -10,
            'Arvin roll applies on both pawn and sheet for both roles: '.json_encode([$gm, $sheetOnly, $response->status, $response->body]));
        $adjusted = $outcome['code'] === 'success';
        specialCheck($roll['total'] === $outcome['raw'] - ($adjusted ? 10 : 0)
            && $roll['formula'] === ($adjusted ? '1d100-10' : '1d100'), 'Roll output records the actual adjustment only on ordinary success');
        $replay = runCommand($db, 'token.roll', $arguments, $gm, $accountId);
        specialCheck(($replay->body['deduplicated'] ?? false) === true, 'Receipt does not reroll');
    }
}

specialCheck(!isset($db->payload($tokenKey)['concealment']), 'A stat roll does not change concealment');
specialCheck($db->payload('character:character-player')['stats']['agility'] === 30, 'Sheet stat is unchanged');
echo json_encode(['ok' => true], JSON_THROW_ON_ERROR).PHP_EOL;
