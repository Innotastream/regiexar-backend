<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-special-effects.php';

$leihrId = 'character-NsfJkXJmCDX6lzMg';
$intelligence = 'character-stat-intelligence';
$option = 'leihr-engineer';
$passives = applicationConfiguredPassiveAbilities(['id'=>$leihrId]);
specialCheck(array_column($passives, 'id') === [
    'leihr-infusion-efficiency', 'leihr-strategic-disassembly', $option, 'leihr-manaception',
], 'Leihr keeps the infusion passive and gains the three specified traits');
specialCheck($passives[1]['kind'] === 'manual', 'Strategic disassembly remains an arbitration');
specialCheck(applicationStatRollOptions(['id'=>$leihrId], $intelligence)[0]['choiceLabel'] === 'Ingénierie',
    'Engineering is the optional Intelligence modifier');
specialCheck(applicationMagicResistanceWithManaception(['id'=>$leihrId, 'magicArmor'=>0]) === 10
    && applicationMagicResistanceWithManaception(['id'=>$leihrId, 'magicArmor'=>10]) === 10
    && applicationMagicResistanceWithManaception(['id'=>$leihrId, 'magicArmor'=>25]) === 25,
    'Manaception uses the ordinary magic resistance floor once');
$disabled = array_map(static fn(array $passive): array => [...$passive, 'enabled'=>false], $passives);
specialCheck(applicationMagicResistanceWithManaception(['id'=>$leihrId, 'passiveAbilities'=>$disabled]) === 0,
    'Disabling Manaception restores the independent base resistance');
$clone = ['id'=>'old-independent-clone', 'cloneSourceCharacterId'=>$leihrId, 'followCharacter'=>false];
specialCheck(applicationStatRollOptions($clone, $intelligence) === []
    && applicationMagicResistanceWithManaception($clone) === 0, 'An existing independent clone retains its own passives');

$db = specialFixture();
$character = $db->payload('character:character-player');
$character['id'] = $leihrId;
$character['stats']['intelligence'] = 70;
$db->put('character:'.$leihrId, $character);
$tokenKey = 'token:scene-one:token-player';
$token = $db->payload($tokenKey);
$db->put($tokenKey, synchronizeOnlineCharacterToken([...$token,'characterId'=>$leihrId], $character));
$roll = static fn(array $options = [], bool $gm = false): TestResponse => runCommand($db, 'token.roll', [
    'requestId'=>'leihr-'.randomToken(18), 'sceneId'=>'scene-one', 'layerId'=>'ground', 'tokenId'=>'token-player',
    'kind'=>'stat', 'statId'=>$intelligence, ...$options,
], $gm, $gm ? 'account-gm' : 'account-player');
foreach ([[['rollOptionId'=>$option], false], [['rollOptionId'=>$option, 'tokenId'=>'', 'characterId'=>$leihrId], true]]
    as [$args, $gm]) {
    $result = $roll($args, $gm);
    $value = $result->body['roll'] ?? [];
    specialCheck($result->status === 200 && ($value['rollMode'] ?? '') === 'advantage'
        && count($value['attempts'] ?? []) === 2 && ($value['outcome']['threshold'] ?? null) === 70
        && ($value['label'] ?? '') === 'Ingénierie · Intelligence', 'Engineering uses one authoritative advantage: '.json_encode($result->body));
}
$ordinary = $roll();
specialCheck($ordinary->status === 200 && ($ordinary->body['roll']['rollMode'] ?? '') === 'normal',
    'Ordinary Intelligence retains a normal roll');
specialCheck($roll(['rollOptionId'=>$option, 'statId'=>'character-stat-force'])->status === 403,
    'Another characteristic cannot use Engineering');
echo "Passifs de Leihr conformes.\n";
