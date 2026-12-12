<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-special-effects.php';

function manaDamageAbility(): array
{
    return ['id'=>'mana-damage-strike','name'=>'Impact de recette','effect'=>'damage','formula'=>'17',
        'damageType'=>'physical','castingStatId'=>'','manaDamageRatio'=>0.5];
}

function manaDamageFixture(array $target = [], bool $combatActive = true): MemoryConnection
{
    $db = specialFixture();
    $sheet = $db->payload('character:character-player');
    $sheet['abilities'] = [manaDamageAbility()];
    $sheet['specialSuccessStock'] = 1;
    $db->put('character:character-player', $sheet);
    $key = 'token:scene-one:token-monster';
    $db->put($key, [...$db->payload($key),'mana'=>30,'maxMana'=>40,...$target]);
    $initiative = $db->payload('initiative:scene-one');
    $db->put('initiative:scene-one', [...$initiative,'active'=>$combatActive]);
    return $db;
}

function manaDamageRequest(array $overrides = []): array
{
    return ['requestId'=>'mana-damage-'.randomToken(16),'sceneId'=>'scene-one','sourceTokenId'=>'token-player',
        'targetTokenId'=>'token-monster','attackKind'=>'ability','attackId'=>'mana-damage-strike',
        'opposed'=>false,...$overrides];
}

function manaDamageReceipt(MemoryConnection $db, string $requestId): array
{
    return array_column($db->payload('activity')['attackReceipts'], 'attack', 'requestId')[$requestId] ?? [];
}

$ability = manaDamageAbility();
specialCheck(validApplicationAbilities([$ability])
    && normalizeOnlineAbilities([$ability])[0]['manaDamageRatio'] === 0.5, 'The ability round trip retains its private ratio.');
foreach ([0, -0.5, 1.1, '0.5', null] as $invalid) {
    specialCheck(!validApplicationAbilities([[...$ability,'manaDamageRatio'=>$invalid]]), 'Only a positive numeric ratio up to one is valid.');
}
foreach ([['effect'=>'healing'], ['damageTargeting'=>['mode'=>'area','radiusCells'=>2]], ['useWeaponDamage'=>true,'useWeaponTargetCount'=>true]] as $invalid) {
    specialCheck(!validApplicationAbilities([[...$ability,...$invalid]]), 'Only a single targeted damage attack can damage mana.');
}

$legacySurcharge = ['id'=>'ability-ada1c512-1a87-455b-8d87-8ff014b57c78','name'=>'Surcharge de clé',
    'effect'=>'damage','formula'=>'0','damageType'=>'physical','useWeaponDamage'=>true,
    'castingStatId'=>'character-stat-intelligence',
    'infusion'=>['version'=>1,'enabled'=>true,'ratio'=>2,'minimumMana'=>0,'refundOnMiss'=>true]];
$upgraded = normalizeOnlineAbilities([$legacySurcharge])[0];
$infusion = applicationSpellInfusion($upgraded);
specialCheck($infusion['ratio'] === 1 && $infusion['refundOnMiss'] && $upgraded['manaDamageRatio'] === 0.5
    && $upgraded['rulePreset'] === ['id'=>'leihr-surcharge-mana','revision'=>1],
    'The existing Leihr ability moves the double infusion into the passive and carries the new loss.');
$edited = $upgraded;
unset($edited['manaDamageRatio']);
$presetDb = manaDamageFixture();
$presetKey = 'character:character-NsfJkXJmCDX6lzMg';
$presetDb->put($presetKey, [...$presetDb->payload('character:character-player'),
    'id'=>'character-NsfJkXJmCDX6lzMg','abilities'=>[$upgraded]]);
$saved = runCommand($presetDb, 'character.patch', ['characterId'=>'character-NsfJkXJmCDX6lzMg','patch'=>['abilities'=>[$edited]]]);
$reopened = normalizeOnlineAbilities($presetDb->payload($presetKey)['abilities'])[0];
specialCheck($saved->status === 200 && $reopened['rulePreset'] === $upgraded['rulePreset'] && !isset($reopened['manaDamageRatio']),
    'Saving the upgraded ability without the effect keeps it disabled.');
$leihr = ['id'=>'character-NsfJkXJmCDX6lzMg'];
$disabled = [...$leihr,'passiveAbilities'=>[['version'=>1,'id'=>'leihr-infusion-efficiency',
    'kind'=>'infusion-efficiency','enabled'=>false,'ratio'=>2]]];
$oldClone = ['id'=>'token-old-leihr-clone','characterId'=>$leihr['id'],'cloneSourceCharacterId'=>$leihr['id'],'followCharacter'=>false];
specialCheck(applicationCombatInfusion($infusion, $leihr)['ratio'] === 2
    && applicationCombatInfusion($infusion, $disabled)['ratio'] === 1
    && applicationCombatInfusion($infusion, $oldClone, ['characters'=>[$leihr]])['ratio'] === 1,
    'Only Leihr gets the editable passive by default. Disabling it or using an old independent clone keeps the base ratio.');

$key = 'token:scene-one:token-monster';
$db = manaDamageFixture();
$request = manaDamageRequest(['manaDamageRatio'=>1]);
$response = runCommand($db, 'token.attack', $request);
$attack = manaDamageReceipt($db, $request['requestId']);
specialCheck($response->status === 200 && ($attack['status'] ?? '') === 'applied'
    && $attack['appliedDamage'] === 17 && $attack['appliedManaDamage'] === 8.5
    && $db->payload($key)['mana'] === 21.5 && $db->payload($key)['hp'] === 483
    && $db->payload($key)['resourcePulse']['resource'] === 'hp',
    'The server uses the configured fraction, including a half point, and preserves the HP pulse: '.json_encode($response->body));
specialCheck(!isset($response->body['attack']['appliedManaDamage']) && !isset($response->body['attack']['manaDamageRatio'])
    && !str_contains(json_encode($response->body), 'appliedManaDamage'),
    'The attacking player does not receive the private loss amount.');
$beforeReplay = $db->domains;
$replay = runCommand($db, 'token.attack', $request);
specialCheck($replay->status === 200 && !empty($replay->body['deduplicated']) && $db->domains === $beforeReplay,
    'Replaying the attack does not charge mana again.');

$db = manaDamageFixture(['armor'=>50,'armorCategory'=>'special']);
$request = manaDamageRequest();
$response = runCommand($db, 'token.attack', $request);
$attack = manaDamageReceipt($db, $request['requestId']);
specialCheck($response->status === 200 && $attack['appliedDamage'] > 0 && $attack['appliedDamage'] < 17
    && $attack['appliedManaDamage'] == $attack['appliedDamage'] / 2
    && $db->payload($key)['mana'] == 30 - $attack['appliedManaDamage'],
    'Armour reduces the subsequent loss of mana: '.json_encode($attack));

$db = manaDamageFixture();
$activity = $db->payload('activity');
$activity['nextAttackGuards'] = [['id'=>'mana-test-guard','sceneId'=>'scene-one','combatId'=>'special-test',
    'targetTokenId'=>'token-monster','percent'=>50]];
$db->put('activity', $activity);
$request = manaDamageRequest();
$response = runCommand($db, 'token.attack', $request);
$attack = manaDamageReceipt($db, $request['requestId']);
specialCheck($response->status === 200 && ($attack['guardPercent'] ?? 0) === 50 && $attack['appliedDamage'] < 17
    && $attack['appliedManaDamage'] == $attack['appliedDamage'] / 2,
    'The one-attack guard reduces the mana loss through the actual damage: '.json_encode($attack));

foreach ([[4,40,4], [0,0,0]] as [$mana,$maximum,$expected]) {
    $db = manaDamageFixture(['mana'=>$mana,'maxMana'=>$maximum]);
    $request = manaDamageRequest();
    $response = runCommand($db, 'token.attack', $request);
    $attack = manaDamageReceipt($db, $request['requestId']);
    specialCheck($response->status === 200 && $db->payload($key)['hp'] === 483
        && $db->payload($key)['mana'] == 0 && ($attack['appliedManaDamage'] ?? 0) == $expected,
        'Loss never exceeds the reserve and a target without mana still takes the hit.');
}

$db = manaDamageFixture(['armor'=>100,'armorCategory'=>'special']);
$request = manaDamageRequest();
$response = runCommand($db, 'token.attack', $request);
specialCheck($response->status === 200 && $db->payload($key)['mana'] === 30
    && !isset(manaDamageReceipt($db, $request['requestId'])['appliedManaDamage']), 'A blocked hit spends no mana.');

foreach (['skip','cancel'] as $decision) {
    $db = manaDamageFixture();
    $request = manaDamageRequest(['opposed'=>true]);
    $response = runCommand($db, 'token.attack', $request);
    $attack = manaDamageReceipt($db, $request['requestId']);
    specialCheck($response->status === 200 && ($attack['status'] ?? '') === 'awaiting-opposition'
        && $db->payload($key)['mana'] === 30, 'An attack waiting for opposition has not spent mana: '.json_encode($response->body));
    $answer = ['attackId'=>$attack['id'],'requestId'=>'mana-defense-'.randomToken(16),'decision'=>$decision];
    $resolved = runCommand($db, 'token.attack.oppose', $answer, true, 'account-gm');
    specialCheck($resolved->status === 200 && $db->payload($key)['mana'] == ($decision === 'skip' ? 21.5 : 30),
        'Only a resolved damaging blow lowers mana after opposition: '.json_encode($resolved->body));
    $beforeReplay = $db->domains;
    $retry = runCommand($db, 'token.attack.oppose', $answer, true, 'account-gm');
    specialCheck(!empty($retry->body['deduplicated']) && $db->domains === $beforeReplay, 'The opposition receipt is idempotent.');
}

$db = manaDamageFixture(['characterId'=>'character-defender','mana'=>6], false);
$target = $db->payload($key);
$db->put('character:character-defender', ['id'=>'character-defender','ownerPlayerId'=>'account-defender','name'=>'Cible liée',
    'resources'=>['hp'=>100,'maxHp'=>100,'mana'=>30,'maxMana'=>40],'stats'=>[],'fatigue'=>['current'=>0,'max'=>150]]);
$db->put('roster', ['characterOrder'=>['character-player','character-defender'],'players'=>[]]);
$mirrorKey = 'token:scene-two:token-defender-mirror';
$cloneKey = 'token:scene-two:token-defender-autonomous';
$db->put($mirrorKey, [...$target,'id'=>'token-defender-mirror','maxMana'=>3]);
$db->put($cloneKey, [...$target,'id'=>'token-defender-autonomous','followCharacter'=>false,'mana'=>11]);
$request = manaDamageRequest();
$response = runCommand($db, 'token.attack', $request);
$attack = manaDamageReceipt($db, $request['requestId']);
specialCheck($response->status === 200 && ($attack['status'] ?? '') === 'pending'
    && $db->payload('character:character-defender')['resources']['mana'] === 30,
    'The linked sheet waits for the GM approval.');
$args = ['attackId'=>$attack['id'],'decision'=>'approve','confirmed'=>true];
$approved = runCommand($db, 'token.attack.resolve', $args, true, 'account-gm');
specialCheck($approved->status === 200
    && $db->payload('character:character-defender')['resources']['mana'] === 21.5
    && $db->payload($mirrorKey)['mana'] === 21.5 && $db->payload($mirrorKey)['maxMana'] === 40
    && $db->payload($cloneKey)['mana'] === 11,
    'Approval uses canonical linked mana and leaves an autonomous copy untouched: '.json_encode($approved->body));
$beforeReplay = $db->domains;
$retry = runCommand($db, 'token.attack.resolve', $args, true, 'account-gm');
specialCheck($retry->status === 404 && ($retry->body['code'] ?? '') === 'pending_attack_missing'
    && $db->domains === $beforeReplay, 'Approving twice leaves mana unchanged: '.json_encode($retry->body));
$action = $db->payload('activity')['combatActions'][0];
$undo = ['actionId'=>$action['actionIds'][0],'requestId'=>'undo-mana-target-0001','scope'=>'target-damage','tokenId'=>'token-monster'];
$undone = runCommand($db, 'action.undo', $undo, true, 'account-gm');
specialCheck($undone->status === 200 && $db->payload('character:character-defender')['resources']['mana'] == 30
    && $db->payload('character:character-defender')['resources']['hp'] == 100 && $db->payload($mirrorKey)['mana'] == 30,
    'Undoing target damage restores both its HP and mana: '.json_encode($undone->body));
$beforeReplay = $db->domains;
$retry = runCommand($db, 'action.undo', $undo, true, 'account-gm');
specialCheck(!empty($retry->body['deduplicated']) && $db->domains === $beforeReplay, 'Undo is idempotent.');
$complete = runCommand($db, 'action.undo', ['actionId'=>$action['actionIds'][0],'requestId'=>'undo-mana-complete-0001'], true, 'account-gm');
specialCheck($complete->status === 200 && $db->payload('character:character-defender')['resources']['mana'] == 30,
    'A later complete undo does not refund the target mana again.');

$db = manaDamageFixture();
$request = manaDamageRequest(['attackKind'=>'weapon','attackId'=>'main','useJoker'=>true,'manaDamageRatio'=>1]);
$response = runCommand($db, 'token.attack', $request);
specialCheck($response->status === 200 && $db->payload($key)['mana'] === 30
    && !isset(manaDamageReceipt($db, $request['requestId'])['appliedManaDamage']),
    'An ordinary weapon cannot acquire a mana effect from the request.');

echo json_encode(['ok'=>true,'checks'=>$specialChecks], JSON_THROW_ON_ERROR), PHP_EOL;
