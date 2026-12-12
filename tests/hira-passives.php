<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-special-effects.php';

$hiraId = 'character-hira-59789447';
$agility = 'character-stat-agility';
$option = 'hira-acrobatics';
$db = specialFixture();
$character = $db->payload('character:character-player');
$character['id'] = $hiraId;
$character['stats']['agility'] = 70;
$character['elementalResistances'] = ['poison'=>10];
$character['passives'] = "Attirance Fatale, \n\nContorsionniste de niveau, \n\nSensation de flou: n’ai jamais là ou ont pensé (imprévisible)\n\nImmunité aux poisons\n\nObsessionnellement jalouse\n\nNote personnalisée";
$db->put('character:'.$hiraId, $character);
$tokenKey = 'token:scene-one:token-player';
$token = synchronizeOnlineCharacterToken([...$db->payload($tokenKey), 'characterId'=>$hiraId], $character);
$db->put($tokenKey, $token);
$state = domainsToApplicationState($db->domains, 0);

specialCheck(array_column(applicationConfiguredPassiveAbilities($character), 'id') === [
    'hira-poison-resistance', $option, 'hira-fatal-attraction', 'hira-blur-sensation',
], 'Hira receives four distinct passives');
specialCheck(visibleCharacter($character)['passives'] === "Obsessionnellement jalouse\n\nNote personnalisée",
    'Obsolete descriptions are removed from the existing personal sheet only');
$poison = onlineTypedDamageSummary(20, applicationElementalResistanceTarget($token, $state, 'scene-one'), 'poison');
specialCheck($poison['elementalResistancePercent'] === 60 && $poison['finalDamage'] === 8,
    'The linked pawn benefits once from the fifty points of poison resistance');
specialCheck(applicationPassiveEffectTurns($token, 3, ['family'=>'poison'], $state) === 3,
    'Hira retains the original poison duration');
specialCheck(applicationPassiveEffectTurns(['id'=>'character-amxWfdDZFvFZjLzT'], 3, ['family'=>'poison']) === 2,
    'Mania still reduces poison duration by one turn');
$clone = ['id'=>'old-hira-clone', 'cloneSourceCharacterId'=>$hiraId, 'followCharacter'=>false,
    'passives'=>$character['passives'], 'elementalResistances'=>['poison'=>10]];
specialCheck(applicationCharacterPassiveNotes($clone) === $character['passives']
    && applicationBaseElementalResistances($clone)['poison'] === 10
    && applicationStatRollOptions($clone, $agility) === [], 'Existing independent clones keep their notes and stats');
$legacyPawn = ['id'=>'legacy-hira-pawn', 'characterId'=>$hiraId, 'cloneSourceTokenId'=>'original-pawn'];
specialCheck(applicationStatRollOptions($legacyPawn, $agility, $state) === [], 'An old pawn referencing the original sheet still keeps its own options');

$roll = static fn(array $options = [], bool $gm = false): TestResponse => runCommand($db, 'token.roll', [
    'requestId'=>'hira-'.randomToken(18), 'sceneId'=>'scene-one', 'layerId'=>'ground', 'tokenId'=>'token-player',
    'kind'=>'stat', 'statId'=>$agility, ...$options,
], $gm, $gm ? 'account-gm' : 'account-player');
foreach ([[['rollOptionId'=>$option], false], [['rollOptionId'=>$option, 'tokenId'=>'', 'characterId'=>$hiraId], true]]
    as [$args, $gm]) {
    $result = $roll($args, $gm);
    $value = $result->body['roll'] ?? [];
    specialCheck($result->status === 200 && ($value['rollMode'] ?? '') === 'advantage'
        && count($value['attempts'] ?? []) === 2 && ($value['outcome']['threshold'] ?? null) === 70
        && ($value['label'] ?? '') === 'Acrobaties · Agilité', 'Acrobatics gives one authoritative advantage: '.json_encode($result->body));
}
$ordinary = $roll();
specialCheck($ordinary->status === 200 && ($ordinary->body['roll']['rollMode'] ?? '') === 'normal',
    'Ordinary Agility stays normal');
specialCheck($roll(['rollOptionId'=>$option, 'statId'=>'character-stat-force'])->status === 403,
    'Another characteristic cannot use Acrobatics');
echo json_encode(['ok'=>true, 'checks'=>$specialChecks, 'productionAccess'=>false], JSON_THROW_ON_ERROR)."\n";
