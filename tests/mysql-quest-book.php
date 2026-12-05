<?php

declare(strict_types=1);

if (getenv('XAR_TEST_MYSQL_ALLOW_LOCAL') !== '1') {
    echo "MySQL quest book test skipped: explicit local opt-in required.\n";
    exit(0);
}
$dsn = (string) getenv('XAR_TEST_MYSQL_DSN');
if (preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{3,4});charset=utf8mb4$/D', $dsn, $port) !== 1
    || (int) $port[1] > 65535) throw new RuntimeException('Explicit loopback DSN required.');

require_once __DIR__ . '/../api/v1/domains.php';
require_once __DIR__ . '/../api/v1/online.php';
require_once __DIR__ . '/../api/v1/quest-book.php';

$source = file_get_contents(__DIR__ . '/../api/v1/index.php');
$constantsStart = strpos($source, 'const XAR_API_HOST');
$constantsEnd = strpos($source, 'date_default_timezone_set(');
$schemaStart = strpos($source, 'function ensureCurrentSchema(');
$schemaEnd = strpos($source, 'function backendReleaseState(');
eval(substr($source, $constantsStart, $constantsEnd - $constantsStart));
eval(substr($source, $schemaStart, $schemaEnd - $schemaStart));

function questTestCheck(bool $value, string $label): void
{
    if (!$value) throw new RuntimeException($label);
    echo "PASS $label\n";
}

function questTestRefuses(PDO $db, array $identity, array $command, int $status, string $label): void
{
    try { questBookCommand($db, $identity, $command); }
    catch (QuestBookError $error) {
        questTestCheck($error->status === $status, $label . ' (' . $error->reason . ')');
        return;
    }
    throw new RuntimeException($label);
}

function questTestWrite(string $action, array $data, string $questId = '', int $revision = 0): array
{
    return ['action' => $action, 'requestId' => bin2hex(random_bytes(16)), 'questId' => $questId,
        'expectedRevision' => $revision, substr($action, 5) => $data];
}

function questTestEntry(array $projection, string $id): ?array
{
    return array_column($projection['quests'], null, 'id')[$id] ?? null;
}

function questTestRace(PDO $db, string $schema, array $identity, array $commands): array
{
    $db->beginTransaction();
    $db->query('SELECT singleton_id FROM quest_book_lock WHERE singleton_id = 1 FOR UPDATE')->fetchColumn();
    $workers = [];
    foreach ($commands as $command) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $schema],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('PHP worker could not start.');
        fwrite($pipes[0], json_encode([$identity, $command], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $workers[] = [$process, $pipes[1], $pipes[2]];
    }
    foreach ($workers as [, $stdout]) {
        if (trim((string) fgets($stdout)) !== 'ready') throw new RuntimeException('Worker did not start its command.');
    }
    $db->commit();
    $responses = [];
    foreach ($workers as [$process, $stdout, $stderr]) {
        $response = stream_get_contents($stdout);
        $error = stream_get_contents($stderr);
        fclose($stdout);
        fclose($stderr);
        if (proc_close($process) !== 0) throw new RuntimeException('Worker failed: ' . $error);
        $responses[] = json_decode($response, true, 32, JSON_THROW_ON_ERROR);
    }
    return $responses;
}

$db = new PDO($dsn, (string) getenv('XAR_TEST_MYSQL_USER'), (string) getenv('XAR_TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
if (($argv[1] ?? null) === '--worker') {
    $schema = (string) ($argv[2] ?? '');
    if (preg_match('/^regie_quest_book_[a-f0-9]{16}$/D', $schema) !== 1) throw new RuntimeException('Invalid fixture schema.');
    $db->exec('USE `' . $schema . '`');
    [$identity, $request] = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
    echo "ready\n";
    fflush(STDOUT);
    try {
        $result = questBookCommand($db, $identity, $request);
        echo json_encode(['status' => 200, 'questId' => $result['questId'], 'noteId' => $result['noteId'] ?? null], JSON_THROW_ON_ERROR);
    } catch (QuestBookError $error) {
        echo json_encode(['status' => $error->status, 'reason' => $error->reason], JSON_THROW_ON_ERROR);
    }
    exit;
}

$schema = 'regie_quest_book_' . bin2hex(random_bytes(8));
try {
    $db->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4');
    $db->exec('USE `' . $schema . '`');
    $db->exec('CREATE TABLE schema_migrations (version INT PRIMARY KEY, name VARCHAR(120), checksum VARCHAR(64)) ENGINE=InnoDB');
    $db->exec("INSERT INTO schema_migrations VALUES (29, 'fixture_v29', 'fixture')");
    $db->exec('CREATE TABLE application_domains (domain_key VARCHAR(200) PRIMARY KEY, schema_version INT,
        revision BIGINT, payload JSON, updated_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_state (singleton_id INT PRIMARY KEY, schema_version INT, revision INT, payload JSON) ENGINE=InnoDB');
    $db->exec("INSERT INTO application_state VALUES (1, 19, 7, '{\"fixture\":true}')");
    $insert = $db->prepare('INSERT INTO application_domains VALUES (?, 1, 9, ?, CURRENT_TIMESTAMP(3))');
    foreach (['alpha' => 'p1', 'beta' => 'p2', 'gamma' => 'p3', 'puppet' => 'g1'] as $name => $owner) {
        $insert->execute(['character:' . $name,
            json_encode(['id' => $name, 'name' => ucfirst($name), 'ownerPlayerId' => $owner, 'secretNotes' => 'UNRELATED-PRIVATE-FIELD'], JSON_THROW_ON_ERROR)]);
    }
    $legacy = $db->query('SELECT * FROM application_state')->fetchAll();
    $domains = $db->query('SELECT * FROM application_domains ORDER BY domain_key')->fetchAll();
    ensureCurrentSchema($db);
    ensureCurrentSchema($db);
    migrateQuestBook($db);
    questTestCheck((int) $db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() === 30
        && (int) $db->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() === 2
        && (int) $db->query('SELECT COUNT(*) FROM quest_book_lock')->fetchColumn() === 1,
        'Additive migration 29 to 30 is repeatable and has a single lock record');

    $gm = ['id' => 'g1', 'display_name' => 'MJ fictif', 'effective_mode' => 'gm', 'permanent_role' => 'gm'];
    $otherGm = [...$gm, 'id' => 'g2'];
    $gmPlayer = [...$gm, 'effective_mode' => 'player'];
    $p1 = ['id' => 'p1', 'display_name' => 'Compte fictif', 'effective_mode' => 'player', 'permanent_role' => 'player'];
    $p2 = [...$p1, 'id' => 'p2'];
    $p3 = [...$p1, 'id' => 'p3'];
    $base = ['title' => 'Quête privée test', 'place' => 'Ancien palais', 'status' => 'active', 'tone' => 'wine',
        'audience' => ['alpha', 'beta'], 'blocks' => [
            ['id' => 'assembly', 'heading' => 'Indices', 'text' => "Le **vitrail**\nbrisé.\n\n- Chercher un *sceau*\n- Relever les marques."],
            ['id' => 'other', 'heading' => 'Place', 'text' => 'Commencer près du seuil.'],
        ]];
    $create = questTestWrite('save-quest', $base);
    questTestRefuses($db, $gmPlayer, $create, 403, 'An effective Player with a permanent GM account cannot create quests');
    $createResult = questBookCommand($db, $gm, $create);
    $id = $createResult['questId'];
    $retriedCreate = questBookCommand($db, $gm, $create);
    questTestCheck($retriedCreate['questId'] === $id && count($retriedCreate['quests']) === 1
        && $retriedCreate['quests'][0]['revision'] === 1 && count($retriedCreate['characters']) === 4,
        'Retries have one result and the GM can select the complete roster');
    questTestRefuses($db, $gm, [...$create, 'quest' => [...$base, 'title' => 'Different request']], 409,
        'The same receipt cannot acknowledge different work');
    $playerView = questBookView($db, $p1);
    questTestCheck(!$playerView['canManage'] && $playerView['characters'] === [['id' => 'alpha', 'name' => 'Alpha']]
        && $playerView['quests'][0]['audience'] === ['alpha'] && !$playerView['quests'][0]['sharedWithAll']
        && !str_contains(json_encode($playerView), 'UNRELATED-PRIVATE-FIELD'),
        'Recipients see their own audience identifier and only their own roster');
    questTestCheck(questBookView($db, $p3)['quests'] === [] && questBookView($db, $gmPlayer)['quests'] === [],
        'A different reader and permanent GM in Player mode cannot read the restricted title or passages');
    questTestRefuses($db, $gm, questTestWrite('save-quest', [...$base, 'audience' => ['unknown']]), 422,
        'A typo in an audience cannot silently publish to everyone');
    questTestRefuses($db, $gm, questTestWrite('save-quest', [...$base, 'blocks' => [$base['blocks'][0], $base['blocks'][0]]]), 422,
        'Repeated passage identifiers are rejected before a write');

    $private = ['characterId' => 'alpha', 'privacy' => 'private', 'block' => 'assembly',
        'quote' => 'Chercher un sceau Relever les marques.', 'text' => 'PRIVATE-FIXTURE-TEXT'];
    $writePrivate = questTestWrite('save-note', $private, $id);
    questTestRefuses($db, $p3, $writePrivate, 404, 'Posting directly cannot bypass quest visibility');
    questTestRefuses($db, $p1, [...$writePrivate, 'note' => [...$private, 'characterId' => 'beta']], 422, 'Players cannot sign for another account');
    questTestRefuses($db, $p1, [...$writePrivate, 'note' => [...$private, 'quote' => 'invented text']], 409, 'Fabricated selected text cannot anchor a note');
    $privateResult = questBookCommand($db, $p1, $writePrivate);
    $privateId = $privateResult['noteId'];
    $own = questTestEntry($privateResult, $id);
    questTestCheck($own['revision'] === 1 && $own['notes'][0]['mine'] && $own['notes'][0]['revision'] === 1
        && $own['notes'][0]['authorName'] === 'Alpha' && !array_key_exists('authorId', $own['notes'][0]),
        'A selection across formatted list items anchors a private note with independent revision');
    foreach ([$gm, $otherGm, $p2] as $reader) {
        questTestCheck(questTestEntry(questBookView($db, $reader), $id)['notes'] === [],
            'Private annotation absent from another reader view (' . $reader['id'] . ')');
    }
    questTestRefuses($db, $gm, questTestWrite('save-note', [...$private, 'id' => $privateId], $id, 1), 404,
        'Knowing a private note ID gives a GM no edit access');
    $public = questBookCommand($db, $p2, questTestWrite('save-note', ['characterId' => 'beta', 'privacy' => 'public',
        'block' => 'other', 'quote' => 'près du seuil', 'text' => 'PUBLIC-FIXTURE-TEXT'], $id));
    questTestCheck(questTestEntry($public, $id)['notes'][0]['mine']
        && !questTestEntry(questBookView($db, $p1), $id)['notes'][0]['mine']
        && questTestEntry(questBookView($db, $gm), $id)['notes'][0]['text'] === 'PUBLIC-FIXTURE-TEXT',
        'A public annotation appears to authorized readers and mine remains account-specific');

    $edited = [...$base, 'blocks' => [$base['blocks'][1]]];
    $change = questTestWrite('save-quest', $edited, $id, 1);
    $progress = questTestWrite('save-progress', ['date' => 'Jour 2', 'title' => 'Un indice', 'text' => 'La porte est ouverte.', 'status' => 'paused'], $id, 1);
    $results = questTestRace($db, $schema, $gm, [$change, $progress]);
    $codes = array_column($results, 'status');
    sort($codes);
    questTestCheck($codes === [200, 409] && questTestEntry(questBookView($db, $gm), $id)['revision'] === 2,
        'Two real concurrent edits of one revision cannot overwrite one another');
    if ($results[0]['status'] !== 200) {
        questBookCommand($db, $gm, [...$change, 'expectedRevision' => 2]);
    }
    $edit = questTestWrite('save-note', [...$private, 'id' => $privateId, 'block' => 'other', 'quote' => 'replaced',
        'characterId' => 'beta', 'text' => 'REVISED-PRIVATE-FIXTURE-TEXT'], $id, 1);
    $updated = questBookCommand($db, $p1, $edit);
    $changedNote = array_column(questTestEntry($updated, $id)['notes'], null, 'id')[$privateId];
    questTestCheck($changedNote['block'] === 'assembly' && $changedNote['quote'] === $private['quote']
        && $changedNote['characterId'] === 'alpha' && $changedNote['text'] === 'REVISED-PRIVATE-FIXTURE-TEXT'
        && $changedNote['revision'] === 2, 'An edit remains possible after passage removal and preserves its first anchor and signature');
    questTestRefuses($db, $p1, [...$edit, 'requestId' => bin2hex(random_bytes(16))], 409, 'An old note revision cannot silently override the note');
    $replayed = questBookCommand($db, $p1, $writePrivate);
    questTestCheck($replayed['noteId'] === $privateId
        && array_column(questTestEntry($replayed, $id)['notes'], null, 'id')[$privateId]['revision'] === 2,
        'Receipt replay returns fresh data and never restores the contents of the old annotation');

    $retry = questTestWrite('save-note', ['characterId' => 'beta', 'privacy' => 'private', 'block' => '', 'quote' => '', 'text' => 'One write'], $id);
    $responses = questTestRace($db, $schema, $p2, [$retry, $retry]);
    questTestCheck($responses[0]['status'] === 200 && $responses[0] === $responses[1]
        && count(questTestEntry(questBookView($db, $p2), $id)['notes']) === 2,
        'Two real concurrent deliveries of one request receive the same note with one insert');

    $revision = questTestEntry(questBookView($db, $gm), $id)['revision'];
    questBookCommand($db, $gm, questTestWrite('save-quest', [...$edited, 'audience' => ['beta']], $id, $revision));
    questTestCheck(questTestEntry(questBookView($db, $p1), $id) === null, 'Changing readers revokes access to the whole quest');
    questTestRefuses($db, $p1, $writePrivate, 404, 'An old receipt cannot recover a quest after access has been revoked');

    $publicBook = questBookCommand($db, $gm, questTestWrite('save-quest', [...$base, 'audience' => []]));
    $publicId = $publicBook['questId'];
    $publicView = questTestEntry(questBookView($db, $gmPlayer), $publicId);
    questTestCheck($publicView['sharedWithAll'] && $publicView['audience'] === []
        && questBookView($db, [...$p1, 'id' => 'no-character'])['quests'][0]['id'] === $publicId,
        'Every authenticated reader can read an intentionally public quest without a character');
    $gmNote = questBookCommand($db, $gm, questTestWrite('save-note', ['privacy' => 'private', 'text' => 'GM private'], $publicId));
    questTestCheck(questTestEntry($gmNote, $publicId)['notes'][0]['authorName'] === 'MJ fictif'
        && questTestEntry(questBookView($db, $otherGm), $publicId)['notes'] === [],
        'An effective GM may sign as their account and a different GM cannot read the private note');
    questTestCheck($legacy === $db->query('SELECT * FROM application_state')->fetchAll()
        && $domains === $db->query('SELECT * FROM application_domains ORDER BY domain_key')->fetchAll(),
        'Migration and all quest operations keep legacy state and projected domain records byte-identical');
    ensureCurrentSchema($db);
    questTestCheck(questTestEntry(questBookView($db, $p2), $id) !== null, 'Migration readback retains previously stored quests');
    echo "Local MySQL quest book integration passed.\n";
} finally {
    $db->exec('DROP DATABASE IF EXISTS `' . $schema . '`');
}
