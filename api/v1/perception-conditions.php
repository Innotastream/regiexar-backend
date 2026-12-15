<?php
declare(strict_types=1);
require_once __DIR__ . '/health-state.php';
require_once __DIR__ . '/unit-authority.php';

function perceptionConditionModifiers(array $token, array $state): array
{
    $characterId = unitUsesCharacterSheet($token) ? $token['characterId'] : (isset($token['resources']) ? ($token['id'] ?? '') : '');
    $unit = $token;
    if ($characterId !== '') foreach ($state['characters'] ?? [] as $sheet) {
        if (($sheet['id'] ?? '') === $characterId) {
            $unit = $sheet;
            break;
        }
    }
    $hp = $unit['resources']['hp'] ?? $unit['hp'] ?? null;
    $labels = is_array($unit['conditions'] ?? null) ? $unit['conditions']
        : preg_split('/[,;\r\n]+/u', (string) ($unit['conditions'] ?? $unit['condition'] ?? ''));
    foreach ($state['devices']['timedConditions'] ?? [] as $effect) {
        if (($effect['sceneId'] ?? null) === ($state['activeSceneId'] ?? null) && ($effect['remainingTurns'] ?? 0) > 0
            && ((!empty($token['id']) && ($effect['targetTokenId'] ?? '') === $token['id'])
                || ($characterId !== '' && ($effect['targetCharacterId'] ?? '') === $characterId))) {
            $labels[] = $effect['label'] ?? '';
        }
    }
    $keys = array_map('onlineConditionKey', array_filter($labels, 'is_string'));
    $automatic = ($unit['healthOverride'] ?? '') === 'dead' || (is_numeric($hp) && $hp <= 0)
        || ($hp === null && in_array($unit['publicHealth'] ?? '', ['down','dead'], true))
        || (bool) array_intersect($keys, ['etourdi', 'etourdie', 'sonne', 'sonnee', 'stunned', 'assomme', 'assommee', 'assommes', 'assommees',
            'inconscient', 'inconsciente', 'unconscious', 'petrifie', 'petrifiee', 'petrified', 'ko', 'k.o.', 'k o', 'syncope', 'mort', 'morte', 'dead']);
    $asleep = !$automatic && array_intersect($keys, ['endormi', 'endormie', 'endormis', 'endormies', 'sommeil', 'sleeping', 'asleep']);
    return ['modifier' => $asleep ? -30 : 0, 'resultModifier' => $asleep ? 10 : 0, 'automaticFailure' => $automatic];
}

function applicationAutomaticPerceptionFailure(): array
{
    return [
        'rolled' => ['formula'=>'Sans jet', 'total'=>0, 'breakdown'=>'Échec automatique', 'rawD100'=>null],
        'outcome' => ['raw'=>null, 'threshold'=>null, 'code'=>'failure', 'label'=>'ÉCHEC AUTOMATIQUE', 'success'=>false,
            'automatic'=>true, 'breaksOpposition'=>true, 'effect'=>false, 'requiresGmValidation'=>false],
    ];
}
