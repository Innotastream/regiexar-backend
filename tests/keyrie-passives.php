<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-lifecycle.php';

$db = fixture();
$characterId = 'character-keyrie';
$characterKey = 'character:' . $characterId;
$pawnKey = 'token:scene-one:token-player';
$keyrie = [...$db->payload('character:character-player'), 'id'=>$characterId, 'stats'=>['spirit'=>50, 'spiritSocial'=>35]];
$pawn = [...$db->payload($pawnKey), 'characterId'=>$characterId];
$db->put($characterKey, $keyrie);
$db->put($pawnKey, $pawn);
$db->put('roster', ['characterOrder'=>[$characterId], 'players'=>[]]);

$checks = 0;
$check = static function (bool $valid, string $message) use (&$checks): void {
    if (!$valid) throw new RuntimeException($message);
    $checks++;
};
$roll = static fn (array $patch = [], bool $gm = false, string $actor = 'account-player'): TestResponse =>
    runCommand($db, 'token.roll', ['requestId'=>'keyrie-nature-'.randomToken(20), 'kind'=>'stat', 'statId'=>'character-stat-spirit',
        'rollOptionId'=>'keyrie-nature-sense', 'sceneId'=>'scene-one', 'layerId'=>'ground', 'tokenId'=>'token-player', ...$patch], $gm, $actor);

foreach ([false, true] as $gm) {
    $response = $roll([], $gm, $gm ? 'account-gm' : 'account-player');
    $result = $response->body['roll'] ?? [];
    $check($response->status === 200 && ($result['label'] ?? '') === 'Sens de la nature' && $result['formula'] === '1d100'
        && $result['outcome']['baseThreshold'] === 50 && $result['outcome']['threshold'] === 70
        && $result['total'] === $result['outcome']['raw'], 'Le vrai jet de Nature ajoute 20 au seuil en Joueur et MJ.');
}
$check($roll(['rollOptionId'=>''])->body['roll']['outcome']['threshold'] === 50, 'Le jet ordinaire garde le seuil d’Esprit de base.');
$check($roll(['rollOptionId'=>'', 'statId'=>'character-stat-spiritSocial'])->body['roll']['outcome']['threshold'] === 35,
    'La communication utilise un jet de Social ordinaire.');
$check($roll(['statId'=>'character-stat-spiritSocial'])->status === 403 && $roll(['modifier'=>5])->status === 400,
    'Le passif ne s’applique pas au Social et ne cumule pas un modificateur injecté.');
$check($roll([], false, 'another-player')->status === 403, 'Un autre compte ne peut pas faire le jet de Keyrie.');

$db->put($pawnKey, [...$pawn, 'appearanceState'=>['id'=>'bird-recipe', 'label'=>'Buse', 'active'=>true, 'presetId'=>'keyrie-buzzard',
    'boundCharacterId'=>$characterId]]);
$check($roll()->body['roll']['outcome']['threshold'] === 70, 'La petite forme animale garde la même fiche et le passif.');
$hiboursId = 'character-keyrie-hibours-test';
$db->put('character:' . $hiboursId, [...$keyrie, 'id'=>$hiboursId]);
$db->put($pawnKey, [...$pawn, 'characterId'=>$hiboursId, 'transformation'=>['active'=>true, 'baseCharacterId'=>$characterId]]);
$check($roll()->status === 403, 'La fiche Hibours distincte n’hérite pas du passif.');
$db->put($pawnKey, [...$pawn, 'followCharacter'=>false, 'controllerPlayerId'=>'account-player',
    'stats'=>[['id'=>'character-stat-spirit', 'label'=>'Esprit', 'value'=>'50']]]);
$check($roll()->status === 403, 'Un ancien clone autonome ne reçoit pas le passif de la fiche de référence.');
$db->put($characterKey, [...$keyrie, 'stats'=>['spirit'=>95]]);
$db->put($pawnKey, $pawn);
$check($roll()->body['roll']['outcome']['threshold'] === 100, 'Le seuil garde son plafond normal.');

$notes = "• Transformation en petits animaux\n• Communication avec les animaux\n• Agilité améliorée (pas de malus sur terrain difficile)\n• Sens de la nature (bonus sur jets de Nature)\nNote personnelle";
$check(applicationCharacterPassiveNotes([...$keyrie, 'passives'=>$notes]) === "• Transformation en petits animaux\nNote personnelle",
    'Les anciennes lignes dupliquées disparaissent sans effacer les autres notes.');
$check(array_column(applicationConfiguredPassiveAbilities($keyrie), 'kind') === ['stat-roll-option','manual','manual'],
    'Le terrain difficile et la communication sont renseignés pour arbitrage.');
echo json_encode(['ok'=>true, 'keyriePassiveChecks'=>$checks]), "\n";
