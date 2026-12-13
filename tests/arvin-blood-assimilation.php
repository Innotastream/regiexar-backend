<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require_once __DIR__ . '/tactical-lifecycle.php';

function assertAssimilation(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    $GLOBALS['assimilationChecks']++;
}

$assimilationChecks = 0;
function requireGmIdentity(PDO $connection): array { return $GLOBALS['testIdentity']; }

function assimilationClock(MemoryConnection $db, array $fields): void
{
    $key = 'initiative:scene-one';
    $GLOBALS['testIdentity'] = ['id'=>'account-gm', 'display_name'=>'MJ fictif', 'effective_mode'=>'gm', 'permanent_role'=>'gm'];
    $GLOBALS['testBody'] = ['stateSchemaVersion'=>XAR_SESSION_SCHEMA_VERSION, 'domainSchemaVersion'=>XAR_DOMAIN_SCHEMA_VERSION,
        'changes'=>[['key'=>$key, 'operation'=>'upsert', 'expectedRevision'=>$db->domains[$key]['revision'],
            'payload'=>[...$db->payload($key), ...$fields]]]];
    try { patchApplicationDomains($db); } catch (TestResponse $response) {
        assertAssimilation($response->status === 200, json_encode($response->body, JSON_UNESCAPED_UNICODE));
        return;
    }
    throw new RuntimeException('La mise à jour de l’initiative ne répond pas.');
}

$db = fixture();
$arvinId = XAR_BLOOD_ASSIMILATION_CHARACTER_ID;
$abilityId = XAR_BLOOD_ASSIMILATION_ABILITY_ID;
$characterKey = 'character:' . $arvinId;
$sheet = $db->payload('character:character-player');
$sheet['id'] = $arvinId;
$sheet['resources']['maxHp'] = 250;
$sheet['resources']['hp'] = 200;
$sheet['stats'] = array_fill_keys(array_keys(applicationStatLabels()), 50);
$db->put($characterKey, $sheet);
$db->put('roster', ['characterOrder'=>[$arvinId], 'players'=>[]]);
$token = $db->payload('token:scene-one:token-player');
$token = [...$token, 'characterId'=>$arvinId];
$tokenKey = 'token:scene-one:token-player';
$db->put($tokenKey, $token);
$initialClock = ['active'=>false, 'combatId'=>'', 'order'=>[], 'currentIndex'=>0, 'round'=>1, 'turnSerial'=>0];
$db->put('initiative:scene-one', $initialClock);

$body = ['requestId' => 'arvin-assimilation-fixture-01', 'sceneId' => 'scene-one', 'layerId' => 'ground',
    'sourceTokenId' => 'token-player', 'targetTokenId' => 'token-player', 'abilityId' => $abilityId,
    'bloodAssimilationType'=>'humanoid', 'bloodAssimilationStatId'=>'character-stat-intelligence'];
$use = static fn (array $patch = [], bool $gm = false, string $actor = 'account-player'): TestResponse =>
    runCommand($db, 'ability.use', [...$body, ...$patch], $gm, $actor);
$effects = static fn (): array => array_values(array_filter($db->payload('activity')['attackEnhancements'] ?? [], 'applicationIsBloodAssimilationEnhancement'));

$forbidden = runCommand($db, 'ability.use', $body, false, 'account-other');
assertAssimilation($forbidden->status === 403, 'Un autre compte ne peut pas déclencher le passif.');
$wrongTarget = runCommand($db, 'ability.use', [...$body, 'targetTokenId' => 'token-monster']);
assertAssimilation($wrongTarget->status === 400, 'Le soin ne peut pas être transféré à un autre pion.');
foreach ([['bloodAssimilationType'=>null], ['bloodAssimilationStatId'=>null],
    ['bloodAssimilationType'=>'human'], ['bloodAssimilationType'=>'animal'], ['bloodAssimilationStatId'=>'character-stat-spiritSocial']] as $invalid) {
    assertAssimilation($use($invalid)->status === 400, 'Type et caractéristique doivent être autorisés ensemble.');
}
assertAssimilation($effects() === [] && $db->payload($characterKey)['resources']['hp'] === 200, 'Choix refusé avant le jet, le soin et le bonus.');
$db->put($tokenKey, [...$token, 'followCharacter'=>false, 'controllerPlayerId'=>'account-player',
    'abilities'=>applicationActiveAbilityDefaults($sheet)['abilities']]);
assertAssimilation($use()->status === 403, 'Une copie indépendante de la capacité reste sans effet.');
$db->put($tokenKey, $token);

$cast = runCommand($db, 'ability.use', $body);
assertAssimilation($cast->status === 200, json_encode($cast->body, JSON_UNESCAPED_UNICODE));
$face = $cast->body['roll']['total'];
assertAssimilation($cast->body['roll']['formula'] === '1d5' && $face >= 1 && $face <= 5, 'Le jet est un d5.');
$amount = round($face * 250 / 100);
assertAssimilation($cast->body['appliedDelta'] == $amount, 'Le soin dépend des PV maximum de la fiche.');
$buff = $effects()[0];
assertAssimilation($buff['bonuses'] === ['intelligence'=>10] && $buff['remainingTurns'] === 3 && $buff['combatId'] === '',
    'Bonus d’Intelligence exact, durée manuelle hors combat.');
$projected = publicPlayerState(domainsToApplicationState($db->domains, $db->revision), ['id'=>'account-player'], []);
$visible = array_column($projected['map']['tokens'], null, 'id')['token-player'];
$badge = array_column($visible['buffVisuals'], null, 'id')[$buff['id']];
assertAssimilation(($badge['durationLabel'] ?? '') === 'Jusqu’à désactivation',
    'Le badge hors combat fournit une durée manuelle à afficher.');
$rows = array_column($visible['stats'], null, 'id');
assertAssimilation((int) $rows['character-stat-intelligence']['value'] === 60 && $rows['character-stat-intelligence']['timedBonus'] === 10
    && $db->payload($characterKey)['stats']['intelligence'] === 50, 'Jet et présentation lisent le score bonifié sans modifier la fiche.');
$withoutPawn = fixture();
$withoutPawn->domains = $db->domains;
unset($withoutPawn->domains[$tokenKey]);
$withoutPawn->put('token-index:scene-one', ['order'=>['token-monster']]);
foreach ([$db, $withoutPawn] as $context) foreach ([false, true] as $gm) {
    $sheetRoll = runCommand($context, 'token.roll', ['requestId'=>'assimilation-stat-'.randomToken(20),
        'sceneId'=>'scene-one', 'layerId'=>'ground', 'characterId'=>$arvinId, 'kind'=>'stat', 'statId'=>'character-stat-intelligence'],
        $gm, $gm ? 'account-gm' : 'account-player');
    assertAssimilation($sheetRoll->status === 200 && $sheetRoll->body['roll']['outcome']['threshold'] === 60,
        'Le jet de la fiche bénéficie du bonus même sans pion.');
}
$withoutPawnState = domainsToApplicationState($withoutPawn->domains, $withoutPawn->revision);
$projection = publicPlayerState($withoutPawnState, ['id'=>'account-player'], [])['attackEnhancements'];
assertAssimilation(count($projection) === 1 && $projection[0]['bonuses'] === ['intelligence'=>10]
    && !array_diff(array_keys($projection[0]), ['holder','sceneId','mode','bonuses','turns','remainingTurns']),
    'Sans pion, seul le bonus nécessaire au calcul est transmis au propriétaire.');
assertAssimilation(publicPlayerState($withoutPawnState, ['id'=>'other'], [])['attackEnhancements'] === []
    && publicPlayerState($withoutPawnState, ['id'=>'account-player'], [], true)['attackEnhancements'] === [],
    'Le bonus personnel sans pion reste privé.');
$replay = runCommand($db, 'ability.use', $body);
assertAssimilation($replay->body['deduplicated'] === true && $replay->body['roll']['id'] === $cast->body['roll']['id'], 'Le reçu conserve le même jet.');
assertAssimilation($replay->body['bloodAssimilation']['effectId'] === $buff['id'] && $effects() === [$buff], 'Le reçu reprend le même bonus.');
assertAssimilation($use(['bloodAssimilationStatId'=>'character-stat-spirit'])->status === 409, 'Un même reçu ne change pas la caractéristique.');
$resources = $db->payload($characterKey)['resources'];
assertAssimilation($resources['hp'] == 200 + $amount && $resources['mana'] == 5, 'Un seul soin a été appliqué, sans dépense de mana.');

$manualTurn = runCommand($db, 'mechanics.command', ['command'=>'scene.advance', 'arguments'=>[
    'sceneId'=>'scene-one', 'requestId'=>'assimilation-manual-turn-01']], true, 'account-gm');
assertAssimilation($manualTurn->status === 200 && $effects() === [$buff], 'Hors combat, un tour manuel n’use pas le bonus.');
$animal = $use(['requestId'=>'arvin-assimilation-fixture-02', 'bloodAssimilationType'=>'animal', 'bloodAssimilationStatId'=>'character-stat-agility']);
$second = $effects()[0];
assertAssimilation($animal->status === 200 && count($effects()) === 1 && $second['bonuses'] === ['agility'=>10]
    && $second['id'] !== $buff['id'], 'Relance avec sang animal remplace le bonus précédent.');
$deactivate = ['requestId'=>'arvin-assimilation-remove-01', 'bloodAssimilationDeactivate'=>true];
assertAssimilation($use([...$deactivate, 'bloodAssimilationEffectId'=>$buff['id']])->status === 409, 'Un ancien formulaire ne peut annuler le nouveau bonus.');

$start = ['active'=>true, 'combatId'=>'assimilation-combat-1', 'turnSerial'=>1,
    'order'=>['token-player','token-monster'], 'currentIndex'=>0, 'round'=>1];
assimilationClock($db, $start);
assertAssimilation($effects()[0]['combatId'] === $start['combatId'] && $effects()[0]['remainingTurns'] === 3, 'Un effet hors combat s’attache au nouveau combat sans décompter.');
$combatView = publicPlayerState(domainsToApplicationState($db->domains, $db->revision), ['id'=>'account-player'], []);
$combatPawn = array_column($combatView['map']['tokens'], null, 'id')['token-player'];
$combatBadge = array_column($combatPawn['buffVisuals'], null, 'id')[$second['id']];
assertAssimilation(($combatBadge['remainingTurns'] ?? null) === 3 && !isset($combatBadge['durationLabel']), 'Le badge en combat affiche les tours.');
assertAssimilation($use([...$deactivate, 'bloodAssimilationEffectId'=>$second['id']])->status === 409, 'Le retrait manuel Joueur attend la fin du combat.');
assimilationClock($db, ['turnSerial'=>2, 'currentIndex'=>1]);
assertAssimilation($effects()[0]['remainingTurns'] === 2, 'Fin du premier tour d’Arvin.');
assimilationClock($db, ['turnSerial'=>3, 'currentIndex'=>0, 'round'=>2]);
assertAssimilation($effects()[0]['remainingTurns'] === 2, 'Fin du tour adverse, sans décompte.');
assimilationClock($db, ['active'=>false, 'turnSerial'=>4]);
assertAssimilation($effects()[0]['combatId'] === '' && $effects()[0]['remainingTurns'] === 2, 'La fin de combat garde le reliquat.');
assimilationClock($db, [...$start, 'combatId'=>'assimilation-combat-2', 'turnSerial'=>5]);
assimilationClock($db, ['turnSerial'=>6, 'currentIndex'=>1]);
assertAssimilation($effects()[0]['remainingTurns'] === 1, 'Décompte du reliquat dans le nouveau combat.');
assimilationClock($db, ['turnSerial'=>7, 'currentIndex'=>0, 'round'=>2]);
assimilationClock($db, ['turnSerial'=>8, 'currentIndex'=>1]);
assertAssimilation($effects() === [], 'Le bonus disparaît à la fin du troisième tour cumulé.');

assimilationClock($db, ['active'=>false, 'turnSerial'=>9]);
$third = $use(['requestId'=>'arvin-assimilation-fixture-03', 'bloodAssimilationStatId'=>'character-stat-spirit']);
$exit = [...$deactivate, 'bloodAssimilationEffectId'=>$third->body['bloodAssimilation']['effectId']];
$beforeExit = $db->payload($characterKey)['resources'];
$removed = $use($exit);
assertAssimilation($removed->status === 200 && $removed->body['bloodAssimilationDeactivated'] === true
    && $effects() === [] && $db->payload($characterKey)['resources'] === $beforeExit, 'Retrait manuel sans jet ni soin.');
assertAssimilation($use($exit)->body['deduplicated'] === true, 'Le retrait se rejoue sans réexécution.');

$full = $db->payload($characterKey);
$full['resources']['hp'] = $full['resources']['maxHp'];
$db->put($characterKey, $full);
assimilationClock($db, [...$start, 'combatId'=>'assimilation-combat-3', 'turnSerial'=>10, 'order'=>['token-monster']]);
$fourth = $use(['requestId'=>'arvin-assimilation-fixture-04', 'bloodAssimilationType'=>'animal', 'bloodAssimilationStatId'=>'character-stat-instinct']);
assertAssimilation($fourth->status === 200 && $fourth->body['appliedDelta'] === 0 && $effects()[0]['bonuses'] === ['instinct'=>10],
    'Le bonus est appliqué même si le soin est nul à pleine vie.');
assimilationClock($db, ['turnSerial'=>11, 'round'=>2]);
assertAssimilation($effects()[0]['remainingTurns'] === 2, 'Sans entrée d’Arvin dans l’initiative, un round complet décompte.');
assimilationClock($db, ['turnSerial'=>12, 'round'=>1, 'rewoundTurnSerial'=>12]);
assimilationClock($db, ['turnSerial'=>13, 'round'=>2]);
assertAssimilation($effects()[0]['remainingTurns'] === 2, 'Rejouer le même round après un retour ne décompte pas deux fois.');

echo "Assimilation sanguine : $assimilationChecks contrôles réussis.\n";
