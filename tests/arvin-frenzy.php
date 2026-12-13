<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-lifecycle.php';

$db = fixture();
$characterId = 'character-_YwcFjUB3yk_59Y7';
$characterKey = 'character:' . $characterId;
$pawnKey = 'token:scene-one:token-player';
$arvin = [...$db->payload('character:character-player'), 'id'=>$characterId, 'name'=>'Arvin'];
$pawn = [...$db->payload($pawnKey), 'characterId'=>$characterId];
$db->put($characterKey, $arvin);
$db->put($pawnKey, $pawn);
$db->put('roster', ['characterOrder'=>[$characterId], 'players'=>[]]);

$checks = 0;
$check = static function (bool $valid, string $message) use (&$checks): void {
    if (!$valid) throw new RuntimeException($message);
    $checks++;
};
$coin = static fn (array $patch = [], bool $gm = false, string $actor = 'account-player'): TestResponse =>
    runCommand($db, 'token.roll', ['requestId'=>'arvin-frenzy-'.randomToken(20), 'kind'=>'coin', 'frenzy'=>true,
        'sceneId'=>'scene-one', 'layerId'=>'ground', 'tokenId'=>'token-player', ...$patch], $gm, $actor);

$check($coin([], false, 'another-player')->status === 403, 'Un autre compte ne peut pas déclencher Frénésie.');
$check($coin(['frenzy'=>'true'])->status === 400 && $coin(['kind'=>'stat'])->status === 400
    && $coin(['useJoker'=>true])->status === 400 && $coin(['tokenId'=>''])->status === 400,
    'Frénésie exige une vraie pièce, un pion et un choix booléen.');
$db->put($pawnKey, [...$pawn, 'followCharacter'=>false, 'controllerPlayerId'=>'account-player']);
$check($coin()->status === 403 && $coin([], true, 'account-gm')->status === 403, 'Un clone indépendant n’hérite pas du lancer.');
$db->put($pawnKey, [...$pawn, 'controlEffect'=>['id'=>'temporary-test', 'label'=>'Contrôle', 'controllerId'=>'another-player']]);
$check($coin()->status === 403 && $coin([], false, 'another-player')->status === 403,
    'Le contrôle provisoire ne donne pas le passif au contrôleur ni de droit d’agir au propriétaire.');
$db->put($pawnKey, $pawn);

// Cover both possible faces directly, then exercise the normal route and receipt.
$identity = ['id'=>'account-player', 'effective_mode'=>'player', 'permanent_role'=>'player', 'display_name'=>'Joueur'];
$table = $db->payload('table');
$records = $db->domains;
$pending = [];
$check(!onlineApplyFrenzyCoinOutcome($db, $records, $pending, $table, $identity, 'scene-one', 'token-player', false, 1)
    && $pending === [], 'Pile ne change aucun domaine.');
$check(onlineApplyFrenzyCoinOutcome($db, $records, $pending, $table, $identity, 'scene-one', 'token-player', false, 2)
    && $pending[$characterKey]['payload']['conditions'] === ['Frénésie']
    && $pending[$pawnKey]['payload']['conditions'] === ['Frénésie'], 'Face prépare le statut sur la fiche et le pion.');

foreach ([false, true] as $gm) {
    $db->put($pawnKey, $pawn);
    $db->put($characterKey, $arvin);
    $actor = $gm ? 'account-gm' : 'account-player';
    $requestId = 'arvin-frenzy-receipt-' . $actor;
    $arguments = ['requestId'=>$requestId, 'rollMode'=>'advantage', 'statId'=>'character-stat-agility'];
    $first = $coin($arguments, $gm, $actor);
    $check($first->status === 200, json_encode($first->body, JSON_UNESCAPED_UNICODE));
    $roll = $first->body['roll'];
    $applied = $roll['total'] === 2;
    $check($roll['label'] === 'Pile ou face' && $roll['formula'] === '1d2' && in_array($roll['total'], [1,2], true)
        && ($roll['rollMode'] ?? 'normal') === 'normal' && count($roll['attempts'] ?? []) <= 1
        && $roll['frenzy'] === true && $roll['sourceTokenId'] === 'token-player'
        && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/D', $roll['coinRevealAt']) === 1,
        'Le lancer réel possède le résultat et l’horodatage d’animation attendus.');
    $check($first->body['frenzyApplied'] === $applied
        && in_array('Frénésie', $db->payload($pawnKey)['conditions'] ?? [], true) === $applied
        && in_array('Frénésie', $db->payload($characterKey)['conditions'] ?? [], true) === $applied,
        'Le résultat de la pièce détermine effectivement la condition sans autre effet.');
    $before = $db->revision;
    $replay = $coin($arguments, $gm, $actor);
    $check($replay->body['deduplicated'] === true && $replay->body['roll'] === $roll && $db->revision === $before,
        'Un reçu ne relance pas la pièce, ne décale pas la révélation et ne rejoue pas le statut.');
    $check($coin([...$arguments, 'frenzy'=>false], $gm, $actor)->status === 409,
        'La même référence ne peut être réutilisée pour une pièce neutre.');
    $view = publicPlayerState(domainsToApplicationState($db->domains, $db->revision), ['id'=>'account-player'], []);
    $projected = array_column($view['rolls'], null, 'id')[$roll['id']] ?? [];
    $check(($projected['coinRevealAt'] ?? null) === $roll['coinRevealAt'] && ($projected['frenzy'] ?? false)
        && ($projected['frenzyStarted'] ?? null) === $roll['frenzyStarted'],
        'Le joueur reçoit les informations de synchronisation publiques.');
}

$db->put($characterKey, [...$arvin, 'conditions'=>['Frénésie']]);
$db->put($pawnKey, [...$pawn, 'conditions'=>['Frénésie']]);
$pending = [];
$records = $db->domains;
$check(onlineApplyFrenzyCoinOutcome($db, $records, $pending, $table, $identity, 'scene-one', 'token-player', false, 2)
    && $pending === [], 'Un deuxième Face ne cumule pas la condition.');
$remove = runCommand($db, 'token.conditions.update', ['sceneId'=>'scene-one', 'tokenId'=>'token-player',
    'condition'=>'Frénésie', 'active'=>false], true, 'account-gm');
$check($remove->status === 200 && !in_array('Frénésie', $db->payload($characterKey)['conditions'], true)
    && !in_array('Frénésie', $db->payload($pawnKey)['conditions'], true), 'Le retrait MJ habituel retire le statut.');
$ordinary = $coin(['frenzy'=>false]);
$check($ordinary->status === 200 && !isset($ordinary->body['roll']['frenzy'], $ordinary->body['frenzyApplied'])
    && !in_array('Frénésie', $db->payload($pawnKey)['conditions'], true), 'La pièce ordinaire reste un lancer sans effet.');
echo json_encode(['ok'=>true, 'frenzyChecks'=>$checks]), "\n";
