<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-lifecycle.php';

$db = fixture();
$gohachuId = XAR_GALVANIZING_AURA_CHARACTER_ID;
$pawnKey = 'token:scene-one:token-player';
$giverKey = 'token:scene-one:gohachu-pawn';
$giverSheet = 'character:' . $gohachuId;
$ally = [...$db->payload('character:character-player'), 'stats'=>['force'=>65, 'spirit'=>50, 'spiritSocial'=>48]];
$gohachu = [...$ally, 'id'=>$gohachuId, 'name'=>'Gohachu', 'ownerPlayerId'=>'other-player'];
$pawn = [...$db->payload($pawnKey), 'x'=>20.0, 'y'=>50.0, 'size'=>40, 'layerId'=>'ground'];
$giver = [...$pawn, 'id'=>'gohachu-pawn', 'characterId'=>$gohachuId, 'name'=>'Gohachu', 'x'=>39.0];
$map = ['naturalWidth'=>1000, 'naturalHeight'=>1000, 'gridSize'=>50, 'grid'=>false, 'activeLayerId'=>'ground'];
$db->put('character:character-player', $ally);
$db->put($giverSheet, $gohachu);
$db->put($pawnKey, $pawn);
$db->put($giverKey, $giver);
$db->put('roster', ['characterOrder'=>[$ally['id'], $gohachuId], 'players'=>[]]);
$db->put('token-index:scene-one', ['order'=>['token-player','gohachu-pawn']]);
$db->put('map:scene-one', $map);
$db->put('initiative:scene-one', ['active'=>false, 'order'=>[], 'currentIndex'=>0]);

$checks = 0;
$check = static function (bool $valid, string $message) use (&$checks): void {
    if (!$valid) throw new RuntimeException($message);
    $checks++;
};
$roll = static fn (string $stat, bool $gm = false, array $extra = []): TestResponse =>
    runCommand($db, 'token.roll', ['requestId'=>'gohachu-aura-'.randomToken(20), 'kind'=>'stat', 'statId'=>'character-stat-'.$stat,
        'sceneId'=>'scene-one', 'layerId'=>'ground', 'tokenId'=>'token-player', ...$extra], $gm, $gm ? 'account-gm' : 'account-player');
$read = static fn(): array => publicPlayerState(domainsToApplicationState($db->domains, $db->revision), ['id'=>'account-player'], []);
$move = static fn(float $x): TestResponse => runCommand($db, 'token.move', ['sceneId'=>'scene-one', 'layerId'=>'ground',
    'tokenId'=>'gohachu-pawn', 'x'=>$x, 'y'=>50.0], true, 'account-gm');

$check(applicationMapDistanceInCells($pawn, $giver, $map, false, true) < 3.000001, 'La distance maximale est mesurée bord à bord.');
$statReads = static function (?string $statId) use ($db, $pawn, $giverKey, $giverSheet): array {
    $start = $db->domainReads;
    $records = [];
    onlineEnhancedStatRows($db, $records, [], $pawn, 'scene-one', statId:$statId);
    return ['queries'=>$db->domainReads - $start,
        'loadedAura'=>isset($records[$giverKey], $records[$giverSheet])];
};
$forceReads = $statReads('character-stat-force');
$spiritReads = $statReads('character-stat-spirit');
$noRollReads = $statReads('');
$check(!$forceReads['loadedAura'] && !$noRollReads['loadedAura'] && $forceReads['queries'] === $noRollReads['queries'],
    'Force et les actions sans épreuve ne chargent ni le pion ni la fiche de Gohachu.');
$check($spiritReads['loadedAura'] && $spiritReads['queries'] > $forceReads['queries'] && $statReads(null) === $spiritReads,
    'Esprit et les demandes de toutes les caractéristiques conservent les lectures de l’aura.');
$check($roll('force')->body['roll']['outcome']['threshold'] === 65 && $roll('force', true)->body['roll']['outcome']['threshold'] === 65,
    'Le jet réel de Force reste au seuil normal côté MJ et Joueur.');
$near = $roll('spirit');
$check($near->status === 200 && $near->body['roll']['outcome']['threshold'] === 60, 'Le jet réel d’Esprit du Joueur reçoit +10.');
$check($roll('spiritSocial', true)->body['roll']['outcome']['threshold'] === 58, 'Le jet de Social du MJ reçoit +10.');
$check($roll('spirit', false, ['characterId'=>$ally['id'], 'tokenId'=>''])->body['roll']['outcome']['threshold'] === 60,
    'Le jet depuis la fiche utilise le pion présent.');
$viewerPawn = array_column($read()['map']['tokens'], null, 'id')['token-player'];
$shown = array_column($viewerPawn['stats'], null, 'id');
$check((int) $shown['character-stat-spirit']['value'] === 60 && $shown['character-stat-spiritSocial']['timedBonus'] === 10,
    'Le panneau Joueur reçoit le score effectif et le bonus.');
$check($roll('spirit', true, ['tokenId'=>'gohachu-pawn'])->body['roll']['outcome']['threshold'] === 50,
    'Gohachu reste à son seuil normal.');
$check($move(62)->status === 200 && $roll('spirit')->body['roll']['outcome']['threshold'] === 50,
    'Un geste MJ de sortie de portée retire le bonus.');
$db->put('initiative:scene-one', ['active'=>true, 'combatId'=>'galvanizing-fixture', 'order'=>['token-player','gohachu-pawn'],
    'currentIndex'=>0, 'round'=>1, 'turnSerial'=>1]);
$check($move(39)->status === 200 && $roll('spiritSocial')->body['roll']['outcome']['threshold'] === 58,
    'Le retour dans la zone est immédiat en combat.');
$db->put($giverKey, [...$giver, 'layerId'=>'upper']);
$check($roll('spiritSocial')->body['roll']['outcome']['threshold'] === 48, 'Le bonus ne traverse pas les étages.');
$db->put($giverKey, [...$giver, 'followCharacter'=>false]);
$check($roll('spirit')->body['roll']['outcome']['threshold'] === 50, 'Un clone de Gohachu ne projette pas l’aura.');
$db->put($giverKey, $giver);
$db->put($pawnKey, [...$pawn, 'followCharacter'=>false, 'controllerPlayerId'=>'account-player',
    'stats'=>[['id'=>'character-stat-spirit', 'label'=>'Esprit', 'value'=>'50']]]);
$check($roll('spirit')->body['roll']['outcome']['threshold'] === 50, 'Un clone sous contrôle Joueur ne reçoit pas l’aura.');
$db->put($pawnKey, $pawn);
$check($db->payload('character:character-player')['stats'] === $ally['stats'], 'Les scores enregistrés restent à leur valeur de base.');
$db->put('character:character-player', [...$ally, 'fatigue'=>['current'=>60, 'max'=>150], 'initiativeBonus'=>12]);
$db->put($giverSheet, [...$gohachu, 'fatigue'=>['current'=>60, 'max'=>150]]);
foreach ([true, false] as $combat) {
    $db->put('initiative:scene-one', [...$db->payload('initiative:scene-one'), 'active'=>$combat]);
    foreach (['spirit'=>50, 'spiritSocial'=>48] as $stat=>$base) {
        $self = $roll($stat, true, ['tokenId'=>'gohachu-pawn'])->body['roll']['outcome'];
        $check($self['threshold'] === $base - 10 && !isset($self['fatigue']['timedBonus']), 'Gohachu ne bénéficie jamais de sa propre aura.');
        foreach ([false,true] as $gm) {
            $result = $roll($stat, $gm, ['modifier'=>5])->body['roll'];
            $check($result['outcome']['threshold'] === $base + 5 && $result['outcome']['fatigue']['timedBonus'] === 10
                && str_contains(applicationRollActivityFields($result)['detail'], "seuil $base +10 (effets) −10 (fatigue 60/150) +5 = ".($base+5)),
                'Le journal du bénéficiaire sépare aura, fatigue et ajustement.');
        }
    }
}
$db->put('character:character-player', [...$ally, 'stats'=>['spirit'=>10], 'fatigue'=>['current'=>70,'max'=>150]]);
foreach ([true,false] as $gm) {
    $outcome = $roll('spirit', $gm, ['tokenId'=>'', 'characterId'=>$ally['id'], 'modifier'=>5])->body['roll']['outcome'];
    $check($outcome['fatigue']['before'] === 10 && $outcome['threshold'] === 6
        && str_contains(applicationD100Comparison($outcome), '10 +10 (effets) −20 (fatigue 70/150) → 1 (minimum 1) +5 = 6'),
        'Au seuil minimum, la fiche conserve son score original avant les effets et l’ajustement.');
}
$db->put('character:character-player', [...$ally, 'fatigue'=>['current'=>60, 'max'=>150], 'initiativeBonus'=>12]);
unset($db->domains[$pawnKey]);
$db->put('token-index:scene-one', ['order'=>['gohachu-pawn']]);
foreach ([false,true] as $gm) {
    $sheetOnly = ['tokenId'=>'', 'characterId'=>$ally['id']];
    $initiative = $roll('force', $gm, [...$sheetOnly, 'kind'=>'initiative'])->body['roll'];
    $check($initiative['formula'] === '1d100-12', 'La fiche sans pion conserve le bonus d’initiative.');
    $spirit = $roll('spirit', $gm, $sheetOnly)->body['roll']['outcome'];
    $check($spirit['threshold'] === 40 && $spirit['fatigue']['before'] === 50 && !isset($spirit['fatigue']['timedBonus']),
        'La fatigue reste détaillée sans inventer de présence dans l’aura.');
}
echo json_encode(['ok'=>true, 'galvanizingAuraChecks'=>$checks,
    'domainReads'=>['force'=>$forceReads['queries'], 'spirit'=>$spiritReads['queries'], 'sansJet'=>$noRollReads['queries']]]), "\n";
