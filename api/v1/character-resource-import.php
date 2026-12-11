<?php

declare(strict_types=1);

final class CharacterResourceImportError extends RuntimeException
{
    public function __construct(public int $status, public string $reason, string $message)
    {
        parent::__construct($message);
    }
}

function applicationCharacterResourceImportInvalid(): never
{
    throw new CharacterResourceImportError(400, 'invalid_character_resource_import',
        'Sélectionnez uniquement les PV, le mana ou la fatigue à reprendre.');
}

function applicationCharacterResourceImportNumber(mixed $value): bool
{
    return (is_int($value) || is_float($value)) && is_finite((float) $value);
}

function applicationCharacterResourceImport(array $character, mixed $patch, mixed $expected): array
{
    if (!is_array($patch) || !is_array($expected) || array_diff(array_keys($patch), ['resources', 'fatigue'])) {
        applicationCharacterResourceImportInvalid();
    }
    $values = [];
    if (array_key_exists('resources', $patch)) {
        if (!is_array($patch['resources']) || $patch['resources'] === []
            || array_diff(array_keys($patch['resources']), ['hp', 'mana'])) applicationCharacterResourceImportInvalid();
        $values = $patch['resources'];
    }
    if (array_key_exists('fatigue', $patch)) {
        if (!is_array($patch['fatigue']) || array_keys($patch['fatigue']) !== ['current']) applicationCharacterResourceImportInvalid();
        $values['fatigue'] = $patch['fatigue']['current'];
    }
    if ($values === [] || count($values) !== count($expected) || array_diff_key($values, $expected) !== []) {
        applicationCharacterResourceImportInvalid();
    }
    foreach ($values as $key => $value) {
        if (!applicationCharacterResourceImportNumber($value) || !applicationCharacterResourceImportNumber($expected[$key])) {
            applicationCharacterResourceImportInvalid();
        }
    }

    $resources = $character['resources'] ?? [];
    $fatigue = normalizeApplicationFatigue($character['fatigue'] ?? null);
    $current = ['hp' => $resources['hp'] ?? null, 'mana' => $resources['mana'] ?? null, 'fatigue' => $fatigue['current']];
    foreach ($values as $key => $value) {
        if (!is_numeric($current[$key]) || !is_finite((float) $current[$key]) || (float) $current[$key] !== (float) $expected[$key]) {
            throw new CharacterResourceImportError(409, 'character_resources_changed',
                'Les ressources ont changé. Actualisez l’aperçu avant de reprendre le PDF.');
        }
    }
    $maximum = ['hp' => $resources['maxHp'] ?? null, 'mana' => $resources['maxMana'] ?? null, 'fatigue' => $fatigue['max']];
    foreach ($values as $key => $value) {
        if (!is_numeric($maximum[$key]) || !is_finite((float) $maximum[$key]) || (float) $maximum[$key] < 0
            || $value < ($key === 'hp' ? -1000000000 : 0) || $value > min(1000000000, (float) $maximum[$key])) {
            throw new CharacterResourceImportError(422, 'character_resource_import_out_of_bounds',
                'Une valeur du PDF dépasse les limites actuelles de la fiche.');
        }
    }
    $changed = $character;
    foreach ($values as $key => $value) {
        if ((float) $value === (float) $current[$key]) continue;
        if ($key === 'fatigue') $changed['fatigue']['current'] = $value;
        else $changed['resources'][$key] = $value;
    }
    return $changed;
}
