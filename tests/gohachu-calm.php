<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-lifecycle.php';

$db = fixture();
$gohachu = 'character-gohachu';
$target = 'token-monster';
$targetKey = 'token:scene-one:'.$target;
$characterKey = 'character:'.$gohachu;
$options = ['formula'=>'0','castingStatId'=>'','manaCost'=>0,'fatigueCost'=>0,'cooldownRounds'=>0];
$caster = $db->payload('character:character-player');
$caster['abilities'] = [
    [...$options,'id'=>'provocation','name'=>'Provocation de recette','effect'=>'movement',
        'conditionRider'=>['version'=>1,'label'=>'Provocation','turns'=>2,'resistanceStatId'=>'character-stat-force'],
        'onHitConditions'=>['Provocation']],
    [...$options,'id'=>'rage','name'=>'Frappe de recette','effect'=>'damage','formula'=>'7','damageType'=>'ignore',
        'onHitConditions'=>['Rage','Affaibli']],
];
$db->put('character:character-player', $caster);
$db->put($characterKey, [...$caster,'id'=>$gohachu,'name'=>'Gohachu de recette','ownerPlayerId'=>'other-player',
    'abilities'=>[], 'stats'=>['spirit'=>40, 'force'=>100], 'fatigue'=>['current'=>90,'max'=>150],
    'resources'=>['hp'=>100,'maxHp'=>100]]);
$db->put($targetKey, [...$db->payload($targetKey),'name'=>'Gohachu de recette','characterId'=>$gohachu,
    'followCharacter'=>true, 'x'=>24, 'hp'=>100, 'maxHp'=>100]);
$db->put('roster', ['characterOrder'=>[$caster['id'], $gohachu],'players'=>[]]);
$db->put('initiative:scene-one', ['active'=>false,'order'=>[],'currentIndex'=>0,'round'=>1]);
$payload = ['sceneId'=>'scene-one','layerId'=>'ground','sourceTokenId'=>'token-player','targetTokenId'=>$target];
$saves = static fn(): array => array_values(array_filter($db->payload('activity')['rolls'] ?? [],
    static fn (array $roll): bool => str_starts_with($roll['label'] ?? '', 'Résistance · ')));
$hasCondition = static fn(string $label): bool => in_array($label, $db->payload($characterKey)['conditions'] ?? [], true);

requireTactical(applicationAgitationSave(50, static fn(): int => 50)['success'], 'L’égalité au seuil résiste.');
requireTactical(!applicationAgitationSave(50, static fn(): int => 51)['success'], 'Juste au-dessus du seuil, l’état s’applique.');
$cast = runCommand($db, 'ability.use', [...$payload,'abilityId'=>'provocation','requestId'=>'provocation-calm-fixture'], true);
requireTactical($cast->status === 200, 'La compétence de provocation est lancée : '.json_encode($cast->body));
$firstSaves = array_reverse($saves());
$spirit = $firstSaves[0] ?? [];
requireTactical(($spirit['label'] ?? '') === 'Résistance · Esprit · Provocation'
    && ($spirit['outcome']['threshold'] ?? null) === 40, 'Le jet applique l’Esprit de base, sans Force ni fatigue.');
$spiritFailed = $spirit['total'] > 40;
requireTactical(count($firstSaves) === ($spiritFailed ? 2 : 1), 'Le seuil fixe n’intervient qu’après l’échec du premier jet.');
$calm = $firstSaves[1] ?? [];
requireTactical(!$spiritFailed || (($calm['label'] ?? '') === 'Résistance · Calme imperturbable · Provocation'
    && ($calm['outcome']['threshold'] ?? null) === 50), 'Calme imperturbable donne exactement un jet à 50.');
$applied = $spiritFailed && $calm['total'] > 50;
requireTactical($hasCondition('Provocation') === $applied, 'La provocation hors combat suit la combinaison des jets.');
requireTactical(count($db->payload('devices')['timedConditions'] ?? []) === ($applied ? 1 : 0), 'Seule la provocation appliquée est temporisée.');

$db->put('initiative:scene-one', ['active'=>true,'combatId'=>'calm-fixture','order'=>['token-player',$target],
    'currentIndex'=>0,'round'=>1,'turnSerial'=>1]);
$attack = runCommand($db, 'token.attack', [...$payload,'attackKind'=>'ability','attackId'=>'rage','requestId'=>'rage-calm-fixture'], true);
$attack = fixtureApproveDefenseGate($db, $attack);
requireTactical($attack->status === 200, 'La frappe est résolue : '.json_encode($attack->body));
$roll = $saves()[0] ?? [];
requireTactical(count($saves()) === count($firstSaves) + 1 && ($roll['outcome']['threshold'] ?? null) === 50, 'La rage a son propre jet de résistance.');
requireTactical($hasCondition('Rage') === ($roll['total'] > 50) && $hasCondition('Affaibli'), 'La résistance à la rage laisse les autres états se résoudre.');
requireTactical($db->payload($characterKey)['resources']['hp'] == 93, 'Les dégâts de la frappe sont conservés.');
echo json_encode(['ok'=>true, 'checks'=>$GLOBALS['checks']], JSON_THROW_ON_ERROR);
