<?php

declare(strict_types=1);

if (getenv('XAR_TEST_MYSQL_ALLOW_LOCAL') !== '1') {
    echo "MySQL rest presets test skipped: explicit local opt-in required.\n";
    exit(0);
}
$dsn = (string) getenv('XAR_TEST_MYSQL_DSN');
if (preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{3,4});charset=utf8mb4$/D', $dsn, $port) !== 1
    || (int) $port[1] > 65535) throw new RuntimeException('Explicit loopback DSN required.');

require_once __DIR__ . '/../api/v1/domains.php';
require_once __DIR__ . '/../api/v1/online.php';
require_once __DIR__ . '/../api/v1/rest-presets.php';

function assertRestPreset(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
    echo "PASS $label\n";
}

function refusesRestPreset(callable $action, int $status, string $reason, string $label): void
{
    try { $action(); }
    catch (RestPresetsError $error) {
        assertRestPreset($error->status === $status && $error->reason === $reason, $label);
        return;
    }
    throw new RuntimeException($label);
}

$db = new PDO($dsn, (string) getenv('XAR_TEST_MYSQL_USER'), (string) getenv('XAR_TEST_MYSQL_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$schema = 'xar_rest_presets_' . bin2hex(random_bytes(6));
$db->exec("CREATE DATABASE `$schema`");
try {
    $db->exec("USE `$schema`");
    $db->exec('CREATE TABLE schema_migrations (version INT PRIMARY KEY, name VARCHAR(120), checksum VARCHAR(64)) ENGINE=InnoDB');
    migrateRestPresets($db);
    migrateRestPresets($db);
    assertRestPreset((int) $db->query('SELECT version FROM schema_migrations')->fetchColumn() === 33, 'Migration 33 réexécutable');
    $gm = ['id' => 'fiction-gm', 'permanent_role' => 'gm', 'effective_mode' => 'gm'];
    $other = [...$gm, 'id' => 'fiction-second-gm'];
    $player = [...$gm, 'effective_mode' => 'player'];
    $short = ['id' => 'preset-bivouac-fictif', 'kind' => 'short', 'name' => '  Refuge de la Brèche  ',
        'targetCharacterIds' => ['fiche-fictive-actuelle', 'ancienne-fiche'],
        'resources' => [
            'hp' => ['percent' => 25, 'fixed' => 0, 'dice' => ' 1D25 '],
            'mana' => ['percent' => 50, 'fixed' => 25, 'dice' => ''],
        ]];
    $long = [...$short, 'id' => 'preset-auberge-fictive', 'kind' => 'long', 'name' => 'Auberge', 'targetCharacterIds' => null];
    $save = static fn (array $preset, int $revision): array =>
        ['action' => 'save', 'expectedRevision' => $revision, 'preset' => $preset];

    $empty = ['ok' => true, 'revision' => 0, 'presets' => []];
    assertRestPreset(restPresetsCommand($db, $gm, null) === $empty, 'Compte sans préréglage');
    refusesRestPreset(fn () => restPresetsCommand($db, $player, null), 403, 'rest_presets_forbidden', 'Lecture refusée en vue Joueur');
    refusesRestPreset(fn () => restPresetsCommand($db, $player, $save($short, 0)), 403, 'rest_presets_forbidden', 'Écriture refusée en vue Joueur');
    refusesRestPreset(fn () => restPresetsCommand($db, $gm, $save([...$short, 'name' => '  '], 0)), 422, 'rest_presets_invalid', 'Nom vide refusé');
    $bad = $short;
    $bad['resources']['hp']['dice'] = '90d6 + 11d4';
    refusesRestPreset(fn () => restPresetsCommand($db, $gm, $save($bad, 0)), 422, 'rest_presets_invalid', 'Limite de dés respectée');
    foreach (['fiche', ['doublon', 'doublon'], ["invalide\n"], [str_repeat('x', 181)],
        array_map(static fn(int $index): string => 'fiche-' . $index, range(1, 41))] as $targets) {
        refusesRestPreset(fn () => restPresetsCommand($db, $gm, $save([...$short, 'targetCharacterIds' => $targets], 0)),
            422, 'rest_presets_invalid', 'Sélection mémorisée invalide refusée');
    }
    assertRestPreset(restPresetsCommand($db, $gm, null) === $empty, 'Écriture invalide annulée');
    $saved = restPresetsCommand($db, $gm, $save($short, 0));
    assertRestPreset($saved['revision'] === 1 && $saved['presets'][0]['name'] === 'Refuge de la Brèche'
        && $saved['presets'][0]['resources']['hp']['dice'] === '1d25', 'Création et normalisation');
    assertRestPreset($saved['presets'][0]['targetCharacterIds'] === $short['targetCharacterIds'], 'Persistance des identifiants exacts');
    assertRestPreset(restPresetsCommand($db, $other, null) === $empty, 'Deux comptes MJ cloisonnés');
    $secondConnection = new PDO($dsn . ';dbname=' . $schema, (string) getenv('XAR_TEST_MYSQL_USER'),
        (string) getenv('XAR_TEST_MYSQL_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    assertRestPreset(restPresetsCommand($secondConnection, $gm, null) === $saved, 'Lecture sur une autre connexion');
    restPresetsCommand($secondConnection, $gm, $save($long, 1));
    refusesRestPreset(fn () => restPresetsCommand($db, $gm, $save($short, 1)), 409, 'rest_presets_conflict', 'Conflit de révision entre deux connexions');
    $edited = restPresetsCommand($db, $gm, $save([...$short, 'name' => 'Bivouac'], 2));
    assertRestPreset($edited['revision'] === 3 && array_column($edited['presets'], 'name') === ['Bivouac', 'Auberge'], 'Modification du court sans écraser le long');
    $deleted = restPresetsCommand($db, $gm, ['action' => 'delete', 'expectedRevision' => 3, 'id' => $short['id']]);
    assertRestPreset($deleted['revision'] === 4 && $deleted['presets'] === [normalizeRestPreset($long)], 'Suppression persistante du seul repos court');
    $cleared = restPresetsCommand($db, $gm, $save([...$long, 'targetCharacterIds' => []], 4));
    assertRestPreset($cleared['presets'][0]['targetCharacterIds'] === [], 'Sélection vide mémorisée explicitement');
    $removed = restPresetsCommand($db, $gm, $save($long, 5));
    assertRestPreset(!array_key_exists('targetCharacterIds', $removed['presets'][0]), 'Mémorisation désactivée sur un préréglage existant');
} finally {
    $db->exec("DROP DATABASE `$schema`");
}
echo "Local MySQL rest presets integration passed.\n";
