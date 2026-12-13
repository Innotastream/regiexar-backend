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
require_once __DIR__ . '/../api/v1/wallet.php';
require_once __DIR__ . '/../api/v1/rest-presets.php';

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

function questTestMove(string $id, int $revision, string $target, int $targetRevision): array
{
    return ['action' => 'move-quest', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $id,
        'expectedRevision' => $revision, 'move' => ['targetId' => $target, 'targetRevision' => $targetRevision]];
}

function questTestShare(string $id, int $revision, bool $everyone, array $audience): array
{
    return ['action' => 'share-quest', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $id,
        'expectedRevision' => $revision, 'share' => ['everyone' => $everyone, 'audience' => $audience]];
}

function privateConfigPath(): string
{
    return (string) getenv('XAR_TEST_QUEST_MEDIA_ROOT') . DIRECTORY_SEPARATOR . 'test-config.php';
}

function questTestImageMissing(PDO $db, array $identity, string $questId, string $imageId, string $label): void
{
    try { questBookReadImage($db, $identity, $questId, $imageId); }
    catch (QuestBookError $error) {
        questTestCheck($error->status === 404 && $error->reason === 'quest_book_image_missing', $label);
        return;
    }
    throw new RuntimeException($label);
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
$fixtureDir = rtrim((string) (getenv('XAR_TEST_MYSQL_ROOT') ?: sys_get_temp_dir()), '/\\') . DIRECTORY_SEPARATOR . $schema;
if (!mkdir($fixtureDir, 0700)) throw new RuntimeException('Could not create disposable quest media root.');
putenv('XAR_TEST_QUEST_MEDIA_ROOT=' . $fixtureDir);
try {
    $db->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4');
    $db->exec('USE `' . $schema . '`');
    $db->exec('CREATE TABLE schema_migrations (version INT PRIMARY KEY, name VARCHAR(120), checksum VARCHAR(64)) ENGINE=InnoDB');
    $db->exec("INSERT INTO schema_migrations VALUES (29, 'fixture_v29', 'fixture')");
    $db->exec('CREATE TABLE application_domain_clock (singleton_id INT PRIMARY KEY, global_revision BIGINT,
        state_schema_version INT, domain_schema_version INT, legacy_revision BIGINT NULL, initialized_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec("INSERT INTO application_domain_clock VALUES (1, 7, 19, 1, 7, '2026-12-01 10:00:00.000')");
    $db->exec('CREATE TABLE application_domains (domain_key VARCHAR(192) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, schema_version INT,
        revision BIGINT, payload JSON, updated_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_state (singleton_id INT PRIMARY KEY, schema_version INT, revision INT, payload JSON) ENGINE=InnoDB');
    $db->exec("INSERT INTO application_state VALUES (1, 19, 7, '{\"fixture\":true}')");
    $insert = $db->prepare('INSERT INTO application_domains VALUES (?, 1, 9, ?, CURRENT_TIMESTAMP(3))');
    foreach (['alpha' => 'p1', 'beta' => 'p2', 'gamma' => 'p3', 'npc' => '', 'puppet' => 'g1'] as $name => $owner) {
        $insert->execute(['character:' . $name,
            json_encode(['id' => $name, 'name' => ucfirst($name), 'ownerPlayerId' => $owner, 'secretNotes' => 'UNRELATED-PRIVATE-FIELD'], JSON_THROW_ON_ERROR)]);
    }
    $legacy = $db->query('SELECT * FROM application_state')->fetchAll();
    $domains = $db->query('SELECT * FROM application_domains ORDER BY domain_key')->fetchAll();
    ensureCurrentSchema($db);
    ensureCurrentSchema($db);
    migrateQuestBook($db);
    migrateQuestBookImages($db);
    questTestCheck((int) $db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() === XAR_DATABASE_SCHEMA_VERSION
        && (int) $db->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn() === XAR_DATABASE_SCHEMA_VERSION - 28
        && (int) $db->query('SELECT COUNT(*) FROM quest_book_lock')->fetchColumn() === 1,
        'Additive migrations from 29 to the current schema are repeatable and have a single quest book lock record');
    $db->exec('CREATE TABLE media_objects (id VARCHAR(64) PRIMARY KEY, stored_name VARCHAR(96), original_name VARCHAR(180), '
        . 'content_type VARCHAR(96), byte_size INT, public_slug VARCHAR(64), published_at DATETIME(3), '
        . 'pending_delete_at DATETIME(3), uploaded_by_account_id VARCHAR(128)) ENGINE=InnoDB');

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
        && $retriedCreate['quests'][0]['revision'] === 1 && count($retriedCreate['characters']) === 5,
        'Retries have one result and the GM can select the complete roster');
    questTestRefuses($db, $gm, [...$create, 'quest' => [...$base, 'title' => 'Different request']], 409,
        'The same receipt cannot acknowledge different work');
    $playerView = questBookView($db, $p1);
    $gmTag = questBookView($db, $gm)['viewTag'];
    $playerTag = $playerView['viewTag'];
    questTestCheck(questBookView($db, $p1, $playerTag) === ['ok' => true, 'unchanged' => true, 'viewTag' => $playerTag]
        && questBookView($db, $p3, $playerTag)['quests'] === [], 'Conditional read is scoped to the current reader');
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
    questTestCheck(questBookView($db, $p1, $privateResult['viewTag'])['unchanged'] === true,
        'The immediate read after a write needs no second copy of the book');
    questTestCheck(questBookView($db, $gm, $gmTag)['unchanged'] === true
        && questBookView($db, $p1, $playerTag)['viewTag'] !== $playerTag,
        'Only the author receives a new view on a private note, even with no change to the quest revision');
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
    questTestCheck(questBookView($db, $gm, $gmTag)['viewTag'] !== $gmTag, 'Public annotations invalidate the visible view');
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

    $mediaId = str_repeat('Q', 24);
    $regularMediaId = str_repeat('R', 24);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+PL8sAAAAASUVORK5CYII=', true);
    $privateFile = privateMediaDirectory() . DIRECTORY_SEPARATOR . $mediaId . '.quest.png';
    $ordinaryFile = privateMediaDirectory() . DIRECTORY_SEPARATOR . $regularMediaId . '.png';
    file_put_contents($privateFile, $png);
    file_put_contents($ordinaryFile, $png);
    $upload = $db->prepare('INSERT INTO media_objects (id, stored_name, original_name, content_type, byte_size, uploaded_by_account_id) VALUES (?, ?, ?, ?, ?, ?)');
    $upload->execute([$mediaId, basename($privateFile), 'lettre.png', 'image/png', strlen($png), $gm['id']]);
    $upload->execute([$regularMediaId, basename($ordinaryFile), 'objet.png', 'image/png', strlen($png), $gm['id']]);
    questTestCheck(mediaRecord($db, $mediaId) === null && mediaRecord($db, $mediaId, includeQuestImage: true)['id'] === $mediaId
        && mediaRecord($db, $regularMediaId)['id'] === $regularMediaId, 'Quest uploads cannot be fetched or published by ordinary media lookups');

    $existing = questTestEntry(questBookView($db, $gm), $id);
    $attach = ['action' => 'save-image', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $id,
        'expectedRevision' => $existing['revision'], 'blockId' => 'other',
        'image' => ['mediaId' => $mediaId, 'caption' => 'Lettre retrouvée', 'alt' => 'Le sceau de la lettre']];
    questTestRefuses($db, $gmPlayer, $attach, 403, 'A permanent GM in Player mode cannot attach quest images');
    questTestRefuses($db, $otherGm, $attach, 404, 'Another GM cannot use a private unattached upload');
    questTestRefuses($db, $gm, [...$attach, 'image' => ['mediaId' => $regularMediaId]], 404, 'Ordinary media cannot bypass the dedicated private upload');
    $replies = questTestRace($db, $schema, $gm, [$attach, $attach]);
    $withImage = questTestEntry(questBookView($db, $gm), $id);
    $image = $withImage['blocks'][0]['images'][0];
    $imageId = $image['id'];
    questTestCheck($replies[0] === $replies[1] && $replies[0]['status'] === 200 && count($withImage['blocks'][0]['images']) === 1
        && $withImage['revision'] === $existing['revision'] + 1 && mediaDomainReferenceCount($db, $mediaId, questImage: true) === 1,
        'Concurrent retries attach a single private image and pin its stored bytes');
    questTestCheck($image === ['id' => $imageId, 'caption' => 'Lettre retrouvée', 'alt' => 'Le sceau de la lettre']
        && questTestEntry(questBookView($db, $p2), $id)['blocks'][0]['images'][0] === $image
        && file_get_contents(questBookReadImage($db, $p2, $id, $imageId)['path']) === $png,
        'Recipient can load the exact bytes with visible captions but gets no private storage identifier');
    questTestImageMissing($db, $p1, $id, $imageId, 'A nonrecipient cannot use a known image URL');
    questTestImageMissing($db, $p2, $publicId, $imageId, 'An image ID from another quest confers no access');
    questTestImageMissing($db, $gmPlayer, $id, $imageId, 'Only the effective GM can bypass quest audience');

    $audienceChange = [...$edited, 'audience' => ['alpha'], 'blocks' => [['id' => 'other', 'text' => '']]];
    $afterAudience = questBookCommand($db, $gm, questTestWrite('save-quest', $audienceChange, $id, $withImage['revision']));
    $withNewAudience = questTestEntry($afterAudience, $id);
    questTestImageMissing($db, $p2, $id, $imageId, 'Changing the quest audience revokes the already known image URL');
    questTestCheck($withNewAudience['blocks'][0]['images'] === [$image] && $withNewAudience['blocks'][0]['text'] === ''
        && questBookReadImage($db, $p1, $id, $imageId)['type'] === 'image/png',
        'An edit preserves the image, allows an image-only passage and grants the new audience access');
    $remove = ['action' => 'remove-image', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $id,
        'expectedRevision' => $withNewAudience['revision'], 'blockId' => 'other', 'imageId' => $imageId];
    questTestRefuses($db, $p1, $remove, 403, 'An authorized recipient cannot remove images');
    questTestRefuses($db, $gm, [...$remove, 'expectedRevision' => $withImage['revision']], 409,
        'A stale image mutation cannot overwrite a concurrent chapter edit');
    questTestRefuses($db, $gm, $remove, 422, 'The last image in a textless passage cannot be removed');
    $textAgain = questBookCommand($db, $gm, questTestWrite('save-quest', [...$edited, 'audience' => ['alpha']], $id, $withNewAudience['revision']));
    $removed = questBookCommand($db, $gm, [...$remove, 'expectedRevision' => questTestEntry($textAgain, $id)['revision']]);
    questTestCheck(questTestEntry($removed, $id)['blocks'][0]['images'] === [] && mediaDomainReferenceCount($db, $mediaId, questImage: true) === 0,
        'Removing the image from the passage releases its media retention reference');
    questTestImageMissing($db, $p1, $id, $imageId, 'After removal the image URL closes even before retention purges the file');
    $attach['requestId'] = bin2hex(random_bytes(16));
    $attach['expectedRevision'] = questTestEntry($removed, $id)['revision'];
    $withImageAgain = questBookCommand($db, $gm, $attach);
    $newImageId = questTestEntry($withImageAgain, $id)['blocks'][0]['images'][0]['id'];
    questBookCommand($db, $gm, questTestWrite('save-quest', [...$base, 'blocks' => [$base['blocks'][0]]], $id, questTestEntry($withImageAgain, $id)['revision']));
    questTestImageMissing($db, $p1, $id, $newImageId, 'Deleting a passage removes its image even if the quest remains accessible');
    questTestCheck(mediaDomainReferenceCount($db, $mediaId, questImage: true) === 0, 'Removing a whole passage unpins its image');

    $openQuest = [...$base, 'audience' => []];
    $oldEntry = questBookSaveQuest(null, $openQuest, [], 0);
    $oldEntry['tone'] = 'moss';
    unset($oldEntry['category']);
    $db->prepare('INSERT INTO quest_book_entries (quest_id, payload) VALUES (?, ?)')
        ->execute([$oldEntry['id'], json_encode($oldEntry, JSON_THROW_ON_ERROR)]);
    $oldReading = questTestEntry(questBookView($db, $p1), $oldEntry['id']);
    questTestCheck($oldReading['category'] === 'secondary' && !array_key_exists('tone', $oldReading),
        'A pre-category entry is secondary, keeps its audience and no longer exposes its old colour');
    questTestRefuses($db, $gm, questTestWrite('save-quest', [...$openQuest, 'category' => 'cosmetic']), 422,
        'An unknown category cannot be saved');
    $makeQuest = static fn(string $title, string $category, array $audience = []) => questBookCommand($db, $gm,
        questTestWrite('save-quest', [...$openQuest, 'title' => $title, 'category' => $category, 'audience' => $audience]))['questId'];
    $mainOld = $makeQuest('Avant le quai', 'main');
    $side = $makeQuest('Le grimoire du puits', 'secondary');
    $mainMiddle = $makeQuest('La vigie', 'main');
    $personal = $makeQuest('Le passé d’Alpha', 'personal', ['alpha']);
    $mainRecent = $makeQuest('La Passe', 'main');
    $mainIds = static fn(array $projection): array => array_column(array_filter($projection['quests'],
        static fn(array $entry): bool => $entry['category'] === 'main'), 'id');
    $gmReading = questBookView($db, $gm);
    $order = array_values(array_unique(array_column($gmReading['quests'], 'category')));
    questTestCheck($order === ['main', 'secondary', 'personal'] && $mainIds($gmReading) === [$mainRecent, $mainMiddle, $mainOld]
        && questTestEntry(questBookView($db, $p2), $personal) === null,
        'Category priority precedes insertion order and never grants another player access to a personal quest');

    $move = questTestMove($mainMiddle, 1, $mainRecent, 1);
    questTestRefuses($db, $gmPlayer, $move, 403, 'A permanent GM in Player mode cannot reorder quests');
    questTestRefuses($db, $p1, $move, 403, 'Players cannot reorder quests they can read');
    questTestRefuses($db, $gm, questTestMove($mainMiddle, 1, $side, 1), 409, 'Movement across categories is refused');
    questTestRefuses($db, $gm, questTestMove($mainRecent, 1, $mainOld, 1), 409, 'A stale or nonadjacent target cannot skip an intervening quest');
    questTestRefuses($db, $gm, [...$move, 'move' => [...$move['move'], 'targetRevision' => '1']], 422,
        'A malformed target revision is refused');
    $moved = questBookCommand($db, $gm, $move);
    $replayedMove = questBookCommand($db, $gm, $move);
    $viewAfterMove = questBookView($db, $p1);
    questTestCheck($mainIds($moved) === [$mainMiddle, $mainRecent, $mainOld]
        && $mainIds($replayedMove) === $mainIds($moved) && $mainIds($viewAfterMove) === $mainIds($moved)
        && questTestEntry($moved, $mainMiddle)['revision'] === 2 && questTestEntry($moved, $mainRecent)['revision'] === 2
        && questTestEntry($moved, $mainOld)['revision'] === 1 && !str_contains(json_encode($viewAfterMove), 'sortOrder'),
        'A movement is persistent and replay-safe, visible to readers without exposing rank or changing other revisions');
    questTestRefuses($db, $gm, questTestMove($mainMiddle, 2, $mainRecent, 1), 409,
        'A fresh source and stale target revision cannot overwrite a concurrent change');
    $moveRace = questTestRace($db, $schema, $gm,
        [questTestMove($mainMiddle, 2, $mainRecent, 2), questTestMove($mainRecent, 2, $mainMiddle, 2)]);
    $moveCodes = array_column($moveRace, 'status');
    sort($moveCodes);
    questTestCheck($moveCodes === [200, 409] && $mainIds(questBookView($db, $gm)) === [$mainRecent, $mainMiddle, $mainOld],
        'Concurrent exchanges of the same pair commit exactly once');
    $newMain = $makeQuest('Après la vigie', 'main');
    $renamed = questBookCommand($db, $gm, questTestWrite('save-quest', [...$openQuest, 'title' => 'La vigie retrouvée'], $mainMiddle, 3));
    questTestCheck($mainIds($renamed) === [$mainRecent, $mainMiddle, $mainOld, $newMain]
        && questTestEntry($renamed, $mainMiddle)['title'] === 'La vigie retrouvée',
        'A new quest enters after an explicit order, and a title edit keeps category and placement');
    $recategorized = questBookCommand($db, $gm, questTestWrite('save-quest',
        [...$openQuest, 'category' => 'secondary', 'title' => 'La vigie retrouvée'], $mainMiddle, 4));
    questTestCheck($mainIds($recategorized) === [$mainRecent, $mainOld, $newMain]
        && questTestEntry($recategorized, $mainMiddle)['category'] === 'secondary'
        && !array_key_exists('sortOrder', questBookCurrentEntry($db, $mainMiddle)),
        'Only the moved quest loses its former rank after an explicit category change');

    $associated = [...$openQuest, 'category' => 'personal', 'personalCharacterId' => 'alpha', 'audience' => ['beta']];
    questTestRefuses($db, $gm, questTestWrite('save-quest', [...$associated, 'personalCharacterId' => 'npc']), 422,
        'An unassigned character cannot become the owner of a personal quest');
    questTestRefuses($db, $gm, questTestWrite('save-quest', [...$associated, 'personalCharacterId' => null]), 422,
        'An explicitly invalid association does not silently clear the character');
    $linked = questBookCommand($db, $gm, questTestWrite('save-quest', $associated));
    $linkedId = $linked['questId'];
    $ownerView = questBookView($db, $p1);
    $ownerQuest = questTestEntry($ownerView, $linkedId);
    $guestView = questBookView($db, $p2);
    $guestQuest = questTestEntry($guestView, $linkedId);
    questTestCheck($ownerQuest['personalCharacter'] === ['id' => 'alpha', 'name' => 'Alpha']
        && $ownerQuest['canShare'] && $ownerQuest['audience'] === ['beta', 'alpha']
        && !array_key_exists('personalCharacterId', $ownerQuest)
        && !$guestQuest['canShare'] && $guestQuest['audience'] === ['beta'] && $guestView['shareCharacters'] === []
        && array_column($ownerView['shareCharacters'], 'id') === ['alpha', 'beta', 'gamma', 'puppet']
        && $linked['shareCharacters'] === $ownerView['shareCharacters'],
        'The associated player is always a reader and only the owner and GM receive the assigned sharing roster');
    questTestRefuses($db, $p2, questTestShare($linkedId, 1, true, []), 403, 'An invited reader cannot change personal quest sharing');
    questTestRefuses($db, $p3, questTestShare($linkedId, 1, true, []), 404, 'An uninvited player cannot discover or share the quest');
    questTestRefuses($db, $gm, questTestShare($linkedId, 1, true, []), 403, 'The GM edits sharing through quest management');
    questTestRefuses($db, $p1, questTestShare($personal, 1, true, []), 403, 'A legacy personal quest does not infer a sharer from its audience');
    questTestRefuses($db, $p1, questTestShare($mainOld, 1, true, []), 403, 'An ordinary quest grants no sharing right');
    questTestRefuses($db, $p1, questTestShare($linkedId, 1, false, ['npc']), 422, 'Owner cannot invite an unassigned character');
    questTestRefuses($db, $p1, questTestShare($linkedId, 1, true, ['beta']), 422, 'An explicit audience cannot conflict with table-wide sharing');

    $linkedWithImage = questBookCommand($db, $gm, [...$attach, 'questId' => $linkedId, 'expectedRevision' => 1,
        'requestId' => bin2hex(random_bytes(16))]);
    $linkedImageId = questTestEntry($linkedWithImage, $linkedId)['blocks'][1]['images'][0]['id'];
    questTestCheck(file_get_contents(questBookReadImage($db, $p2, $linkedId, $linkedImageId)['path']) === $png,
        'The initial invited reader can read the chapter image');
    $share = questTestShare($linkedId, 2, false, ['gamma']);
    $share['share'] += ['title' => 'Fake title', 'personalCharacterId' => 'beta'];
    $shared = questBookCommand($db, $p1, $share);
    $sharedQuest = questTestEntry($shared, $linkedId);
    questTestCheck(questBookCommand($db, $p1, $share) === $shared
        && $sharedQuest['revision'] === 3 && $sharedQuest['title'] === $ownerQuest['title']
        && $sharedQuest['personalCharacter'] === $ownerQuest['personalCharacter']
        && $sharedQuest['audience'] === ['alpha', 'gamma'] && questTestEntry(questBookView($db, $p2), $linkedId) === null
        && file_get_contents(questBookReadImage($db, $p3, $linkedId, $linkedImageId)['path']) === $png,
        'The player can share only access, with idempotent application and image grants');
    questTestRefuses($db, $p1, [...$share, 'share' => ['everyone' => true, 'audience' => []]], 409,
        'An accepted sharing receipt cannot be reused for a different audience');
    questTestImageMissing($db, $p2, $linkedId, $linkedImageId, 'Revoking a reader also closes a previously known chapter image');
    $shareRace = questTestRace($db, $schema, $p1,
        [questTestShare($linkedId, 3, true, []), questTestShare($linkedId, 3, false, ['beta'])]);
    $shareStatuses = array_column($shareRace, 'status');
    sort($shareStatuses);
    questTestCheck($shareStatuses === [200, 409] && questTestEntry(questBookView($db, $p1), $linkedId)['revision'] === 4,
        'Only one concurrent sharing change can use the same quest revision');
    $ownerOnly = questBookCommand($db, $p1, questTestShare($linkedId, 4, false, []));
    questTestCheck(questTestEntry($ownerOnly, $linkedId)['audience'] === ['alpha']
        && questTestEntry(questBookView($db, $p3), $linkedId) === null,
        'An empty restricted audience means the owner alone');
    $everyone = questBookCommand($db, $p1, questTestShare($linkedId, 5, true, []));
    questTestCheck(questTestEntry($everyone, $linkedId)['sharedWithAll']
        && questTestEntry(questBookView($db, $p3), $linkedId) !== null,
        'The owner can explicitly share with the whole table');

    $updateOwner = $db->prepare('UPDATE application_domains SET payload = ? WHERE domain_key = ?');
    $originalCharacter = array_column($domains, 'payload', 'domain_key')['character:alpha'];
    $character = json_decode($originalCharacter, true, 32, JSON_THROW_ON_ERROR);
    $updateOwner->execute([json_encode([...$character, 'ownerPlayerId' => 'p2'], JSON_THROW_ON_ERROR), 'character:alpha']);
    questTestRefuses($db, $p1, $share, 403, 'An old receipt cannot restore sharing authority after live character ownership changes');
    questTestCheck(questTestEntry(questBookView($db, $p2), $linkedId)['canShare'], 'The new character owner immediately gains sharing authority');
    $updateOwner->execute([$originalCharacter, 'character:alpha']);

    $personalEdit = [...$openQuest, 'category' => 'personal', 'title' => 'Un autre titre', 'audience' => ['gamma']];
    $retitled = questBookCommand($db, $gm, questTestWrite('save-quest', $personalEdit, $linkedId, 6));
    questTestCheck(questTestEntry($retitled, $linkedId)['personalCharacter'] === $ownerQuest['personalCharacter']
        && questTestEntry(questBookView($db, $p1), $linkedId)['canShare'],
        'Omitting the association preserves it when the GM edits the quest');
    $changedCategory = questBookCommand($db, $gm, questTestWrite('save-quest', [...$personalEdit, 'category' => 'main'], $linkedId, 7));
    questTestCheck(questTestEntry($changedCategory, $linkedId)['personalCharacter'] === null
        && questTestEntry(questBookView($db, $p1), $linkedId) === null,
        'Changing the category clears the personal association and its implicit access');

    $scribeQuest = questTestWrite('save-quest', [...$base, 'title' => 'Journal de la compagnie']);
    $scribeId = questBookCommand($db, $gm, $scribeQuest)['questId'];
    $entryFor = fn(array $identity): array => questTestEntry(questBookView($db, $identity), $scribeId);
    $revision = fn(): int => questBookCurrentEntry($db, $scribeId)['revision'];
    $write = fn(string $action, array $data): array => questTestWrite($action, $data, $scribeId, $revision());
    $assign = $write('save-scribe', ['characterId' => 'alpha']);
    questTestRefuses($db, $p1, $assign, 403, 'A reader cannot appoint a scribe');
    questTestRefuses($db, $gm, $write('save-scribe', ['characterId' => 'gamma']), 422,
        'The GM cannot make scribe a character who cannot read the quest');
    questBookCommand($db, $gm, $assign);
    $scribeView = $entryFor($p1);
    questTestCheck($scribeView['scribeCharacter'] === ['id' => 'alpha', 'name' => 'Alpha']
        && $scribeView['canWrite'] && !$scribeView['canShare'] && !$scribeView['blocks'][0]['canEdit']
        && !array_key_exists('scribe', $scribeView) && !array_key_exists('history', $scribeView)
        && !$entryFor($p2)['canWrite'], 'Scribe can edit the quest within delegated rights and obtains no sharing or historic access');
    questTestRefuses($db, $p2, $write('save-summary', ['text' => 'Texte injecté']), 403,
        'A reader cannot edit the story summary');
    questTestRefuses($db, $p1, $write('save-chapter', $base['blocks'][0]), 403,
        'An old chapter remains locked until the GM enables scribe editing');
    $summary = $write('save-summary', ['text' => 'Récit public aux lecteurs']);
    questBookCommand($db, $p1, $summary);
    questBookCommand($db, $p1, $write('save-summary', ['text' => 'Résumé actualisé']));
    $state = $entryFor($gm);
    questTestCheck($entryFor($p2)['summary'] === 'Résumé actualisé' && $state['history'][0]['kind'] === 'summary'
        && $state['history'][0]['text'] === 'Récit public aux lecteurs' && $state['history'][0]['authorName'] === 'Alpha',
        'The scribe updates the summary and only the GM can see its previous version');
    $restoreSummary = ['action' => 'restore-history', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $scribeId,
        'expectedRevision' => $revision(), 'history' => ['id' => $state['history'][0]['id']]];
    questTestRefuses($db, $p1, $restoreSummary, 403, 'Scribe cannot restore history');
    questBookCommand($db, $gm, $restoreSummary);
    questTestCheck($entryFor($p2)['summary'] === 'Récit public aux lecteurs', 'The GM restores a prior summary as a new revision');

    $createChapter = $write('save-chapter', ['heading' => 'Récit du scribe', 'text' => 'Un premier chapitre de la compagnie.']);
    questTestRefuses($db, $p1, [...$createChapter, 'chapter' => [...$createChapter['chapter'], 'visibility' => 'gm']], 403,
        'The scribe cannot set readership even when creating a chapter');
    $createdChapter = questBookCommand($db, $p1, $createChapter);
    $newBlock = $createdChapter['blockId'];
    $chapter = fn(array $identity, string $block): ?array => array_column($entryFor($identity)['blocks'], null, 'id')[$block] ?? null;
    questTestCheck(questBookCommand($db, $p1, $createChapter)['blockId'] === $newBlock
        && array_column($entryFor($gm)['blocks'], 'id') === ['assembly', 'other', $newBlock]
        && $chapter($gm, $newBlock)['visibility'] === 'readers' && $chapter($gm, $newBlock)['scribeEditable']
        && $chapter($p1, $newBlock)['canEdit'] && !$chapter($p2, $newBlock)['canEdit']
        && !array_key_exists('visibility', $chapter($p2, $newBlock)),
        'A scribe chapter is appended once across retries and readers receive no permission metadata');
    $noteOnChapter = $write('save-note', ['characterId' => 'beta', 'privacy' => 'public',
        'block' => $newBlock, 'quote' => 'premier chapitre', 'text' => 'Une annotation ancrée visible pour le moment.']);
    $noteOnChapter['expectedRevision'] = 0;
    $chapterNote = questBookCommand($db, $p2, $noteOnChapter)['noteId'];
    $edit = $write('save-chapter', ['id' => $newBlock, 'heading' => 'Nouveau titre', 'text' => 'Nouveau récit.']);
    questBookCommand($db, $p1, $edit);
    $snapshot = $entryFor($gm)['history'][0];
    questTestCheck($snapshot['kind'] === 'chapter' && $snapshot['blockId'] === $newBlock
        && $snapshot['heading'] === 'Récit du scribe' && $snapshot['text'] === 'Un premier chapitre de la compagnie.',
        'The previous chapter text and title are stored in the GM history');

    $scribeMediaId = str_repeat('S', 24);
    $scribeFile = privateMediaDirectory() . DIRECTORY_SEPARATOR . $scribeMediaId . '.quest.png';
    file_put_contents($scribeFile, $png);
    $upload->execute([$scribeMediaId, basename($scribeFile), 'scribe.png', 'image/png', strlen($png), $p1['id']]);
    questBookAuthorizeImageUpload($db, $gm, null, null);
    questBookAuthorizeImageUpload($db, $p1, $scribeId, $newBlock);
    try {
        questBookAuthorizeImageUpload($db, $p2, $scribeId, $newBlock);
        throw new RuntimeException('An ordinary reader received image upload authority');
    } catch (QuestBookError $error) {
        questTestCheck($error->status === 403, 'Only the scribe or GM can upload an illustration for an editable chapter');
    }
    $scribeAttach = [...$attach, 'questId' => $scribeId, 'blockId' => $newBlock, 'expectedRevision' => $revision(),
        'requestId' => bin2hex(random_bytes(16)), 'image' => ['mediaId' => $scribeMediaId, 'caption' => 'Illustration privée']];
    questBookCommand($db, $p1, $scribeAttach);
    $scribeImage = $chapter($gm, $newBlock)['images'][0]['id'];
    questTestCheck(file_get_contents(questBookReadImage($db, $p2, $scribeId, $scribeImage)['path']) === $png,
        'The chapter reader may read the scribe illustration before its readership is restricted');
    $hide = $write('save-chapter', ['id' => $newBlock, 'heading' => 'Nouveau titre', 'text' => 'Nouveau récit.',
        'visibility' => 'selected', 'audience' => ['alpha', 'gamma'], 'scribeEditable' => true]);
    questBookCommand($db, $gm, $hide);
    questTestCheck($chapter($p2, $newBlock) === null && $entryFor($p2)['notes'] === []
        && in_array($chapterNote, array_column($entryFor($gm)['notes'], 'id'), true)
        && questTestEntry(questBookView($db, $p3), $scribeId) === null,
        'A chapter selection filters the text, sommaire and anchored notes inside the existing quest readership');
    questTestImageMissing($db, $p2, $scribeId, $scribeImage, 'A reader cannot reuse a chapter image after losing chapter access');
    questTestImageMissing($db, $p3, $scribeId, $scribeImage, 'Chapter selection cannot grant access beyond the quest readers');
    $originalGamma = array_column($domains, 'payload', 'domain_key')['character:gamma'];
    $gamma = json_decode($originalGamma, true, 32, JSON_THROW_ON_ERROR);
    $updateOwner->execute([json_encode([...$gamma, 'ownerPlayerId' => 'p2'], JSON_THROW_ON_ERROR), 'character:gamma']);
    questTestCheck($chapter($p2, $newBlock) === null, 'Two characters under one account cannot combine different readerships');
    $updateOwner->execute([$originalGamma, 'character:gamma']);
    questTestRefuses($db, $p2, $noteOnChapter, 404, 'A previously accepted note receipt reveals no newly hidden chapter');
    questTestRefuses($db, $p2, [...$noteOnChapter, 'requestId' => bin2hex(random_bytes(16))], 404,
        'A new note cannot be anchored to a chapter no longer visible');
    $restore = ['action' => 'restore-history', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $scribeId,
        'expectedRevision' => $revision(), 'history' => ['id' => $snapshot['id']]];
    questBookCommand($db, $gm, $restore);
    $restored = $chapter($gm, $newBlock);
    questTestCheck($restored['heading'] === $snapshot['heading'] && $restored['text'] === $snapshot['text']
        && $restored['visibility'] === 'selected' && $restored['audience'] === ['alpha', 'gamma']
        && $restored['images'][0]['id'] === $scribeImage && $entryFor($gm)['history'][0]['text'] === 'Nouveau récit.',
        'Restoring chapter text preserves the current readership, editing rights and image and records the replaced text');

    $gmStep = $write('save-progress', ['date' => 'Jour 1', 'title' => 'Évolution MJ', 'text' => 'Le premier jour.', 'status' => 'paused']);
    questBookCommand($db, $gm, $gmStep);
    $progress = ['date' => 'Jour 2', 'title' => 'Note du scribe', 'text' => 'Le deuxième jour.', 'status' => 'done'];
    questBookCommand($db, $p1, $write('save-progress', $progress));
    [$scribeStep, $gmStep] = $entryFor($p1)['progress'];
    questTestCheck($scribeStep['authorName'] === 'Alpha' && $scribeStep['canEdit'] && !$gmStep['canEdit']
        && !array_key_exists('authorId', $scribeStep) && $entryFor($p2)['status'] === 'paused'
        && !$entryFor($p2)['progress'][0]['canEdit'], 'Scribe entries are signed and editable by their author without changing quest status');
    questTestRefuses($db, $p1, $write('save-progress', [...$progress, 'id' => $gmStep['id']]), 403,
        'Scribe cannot edit a dated entry by the GM');
    questBookCommand($db, $p1, $write('save-progress', [...$progress, 'id' => $scribeStep['id'], 'text' => 'Évolution précisée.']));

    $beforeWrite = $entryFor($gm);
    $legacyWrite = [...$base, 'status' => $beforeWrite['status'], 'blocks' => $beforeWrite['blocks']];
    questBookCommand($db, $gm, $write('save-quest', $legacyWrite));
    $afterWrite = $entryFor($gm);
    questTestCheck($afterWrite['scribeCharacter'] === $beforeWrite['scribeCharacter']
        && $afterWrite['summary'] === $beforeWrite['summary'] && $afterWrite['history'] === $beforeWrite['history']
        && $afterWrite['blocks'] === $beforeWrite['blocks'],
        'An older GM save of the complete quest preserves chapter orders, chapter editing rights, summary, scribe and history');

    $revisionBeforeRace = $revision();
    $editorRace = questTestRace($db, $schema, $p1, [
        $write('save-summary', ['text' => 'Paragraphe A']), $write('save-summary', ['text' => 'Paragraphe B'])]);
    $editorStatuses = array_column($editorRace, 'status');
    sort($editorStatuses);
    questTestCheck($editorStatuses === [200, 409] && $revision() === $revisionBeforeRace + 1,
        'Concurrent scribe edits serialize and the stale writer receives a revision conflict');
    $updateOwner->execute([json_encode([...$character, 'ownerPlayerId' => 'p2'], JSON_THROW_ON_ERROR), 'character:alpha']);
    questTestCheck($entryFor($p2)['scribeCharacter'] === null && !$entryFor($p2)['canWrite'],
        'Transferring the character does not transfer scribe authority with it');
    questTestRefuses($db, $p2, $write('save-summary', ['text' => 'Tentative non autorisée']), 403,
        'The new owner cannot use the former owner’s delegation');
    $updateOwner->execute([$originalCharacter, 'character:alpha']);
    questBookCommand($db, $gm, $write('save-scribe', ['characterId' => '']));
    questTestRefuses($db, $p1, $summary, 403, 'An already accepted scribe command cannot replay after delegation is revoked');
    questTestRefuses($db, $p1, $scribeAttach, 403, 'An upload receipt cannot reopen image editing after revocation');
    questBookCommand($db, $gm, $write('save-quest', [...$base, 'status' => 'paused']));
    questTestCheck($entryFor($p1)['notes'] === [] && $entryFor($p2)['notes'] === []
        && in_array($chapterNote, array_column($entryFor($gm)['notes'], 'id'), true),
        'Removing a restricted chapter does not unmask its public anchored notes');
    questTestRefuses($db, $p2, $noteOnChapter, 404, 'Deleting a restricted chapter does not expose a formerly accepted receipt');

    $sealedText = 'La clef secrète était cachée sous le trône.';
    $sealed = questBookCommand($db, $gm, $write('save-chapter', [
        'heading' => 'En aparté', 'text' => $sealedText, 'visibility' => 'gm']));
    $sealedBlock = $sealed['blockId'];
    $sealedNote = questTestWrite('save-note', ['privacy' => 'public', 'block' => $sealedBlock,
        'quote' => $sealedText, 'text' => 'Le gardien le savait depuis le premier soir.'], $scribeId);
    $sealedNoteId = questBookCommand($db, $gm, $sealedNote)['noteId'];
    $legacySealedNote = questBookCommand($db, $gm, [...$sealedNote, 'requestId' => bin2hex(random_bytes(16))])['noteId'];
    $storedQuest = questBookCurrentEntry($db, $scribeId);
    foreach ($storedQuest['notes'] as &$storedNote) {
        if ($storedNote['id'] === $legacySealedNote) unset($storedNote['anchorAudience']);
    }
    unset($storedNote);
    $rewrite = $db->prepare('UPDATE quest_book_entries SET payload = ? WHERE quest_id = ?');
    $rewrite->execute([json_encode($storedQuest, JSON_THROW_ON_ERROR), $scribeId]);

    questBookCommand($db, $gm, $write('save-chapter', ['id' => $sealedBlock, 'heading' => 'Message à la compagnie',
        'text' => 'Rendez-vous demain en ville.', 'visibility' => 'readers']));
    questTestCheck($chapter($p2, $sealedBlock)['text'] === 'Rendez-vous demain en ville.'
        && !str_contains(json_encode($entryFor($p2), JSON_UNESCAPED_UNICODE), $sealedText)
        && array_intersect([$sealedNoteId, $legacySealedNote], array_column($entryFor($p2)['notes'], 'id')) === []
        && count(array_intersect([$sealedNoteId, $legacySealedNote], array_column($entryFor($gm)['notes'], 'id'))) === 2,
        'Publishing a rewritten private chapter does not publish an older anchored note and its confidential quotation');
    $historyId = $entryFor($gm)['history'][0]['id'];
    questBookCommand($db, $gm, ['action' => 'restore-history', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $scribeId,
        'expectedRevision' => $revision(), 'history' => ['id' => $historyId]]);
    questTestCheck($chapter($p2, $sealedBlock)['text'] === $sealedText
        && !in_array($sealedNoteId, array_column($entryFor($p2)['notes'], 'id'), true),
        'Explicitly restoring a chapter text uses current chapter readership without exposing previously restricted notes');

    $fieldNote = questTestWrite('save-note', ['characterId' => 'alpha', 'privacy' => 'public', 'block' => 'other',
        'quote' => 'Commencer près du seuil.', 'text' => 'Préparer les chevaux.'], $scribeId);
    $fieldNoteId = questBookCommand($db, $p1, $fieldNote)['noteId'];
    questTestCheck(in_array($fieldNoteId, array_column($entryFor($p2)['notes'], 'id'), true),
        'An unrestricted public chapter note remains available to other quest readers');
    questBookCommand($db, $gm, $write('save-chapter', [...$base['blocks'][1], 'visibility' => 'selected', 'audience' => ['alpha']]));
    $refine = questTestWrite('save-note', [...$fieldNote['note'], 'id' => $fieldNoteId,
        'text' => 'Ne pas faire découvrir le refuge.'], $scribeId, 1);
    questBookCommand($db, $p1, $refine);
    questBookCommand($db, $gm, $write('save-chapter', [...$base['blocks'][1], 'visibility' => 'readers']));
    $fieldOwner = array_column($entryFor($p1)['notes'], null, 'id')[$fieldNoteId];
    questTestCheck(!in_array($fieldNoteId, array_column($entryFor($p2)['notes'], 'id'), true)
        && $fieldOwner['text'] === $refine['note']['text'] && !array_key_exists('anchorAudience', $fieldOwner),
        'An edit during restricted readership narrows the annotation without exposing internal readership metadata');
    $privateRefine = questTestWrite('save-note', [...$refine['note'], 'privacy' => 'private'], $scribeId, 2);
    questBookCommand($db, $p1, $privateRefine);
    questTestCheck(in_array($fieldNoteId, array_column($entryFor($p1)['notes'], 'id'), true)
        && !in_array($fieldNoteId, array_column($entryFor($gm)['notes'], 'id'), true),
        'The authorized author can edit and keep the annotation private after expansion');

    $longText = str_repeat("La compagnie traverse les ruines, relève les cartes et compte les étages visités.\n", 80) . 'Dernière ligne du récit.';
    $revisedLongText = str_repeat("Le scribe poursuit son enquête et recopie les événements de la dernière journée.\n", 100) . 'Fin du nouveau récit.';
    $newLongQuest = [...$openQuest, 'title' => 'Le récit intégral', 'blocks' => [
        ['id' => 'long-story', 'heading' => 'Journal de la compagnie', 'text' => $longText],
    ]];
    $longQuest = questBookCommand($db, $gm, questTestWrite('save-quest', $newLongQuest));
    $longId = $longQuest['questId'];
    questTestCheck(questTestEntry($longQuest, $longId)['blocks'][0]['text'] === $longText,
        'An older GM save persists a full chapter beyond four thousand characters');
    $newLongChapter = ['heading' => 'Deuxième récit', 'text' => $revisedLongText];
    $newBlock = questBookCommand($db, $gm, questTestWrite('save-chapter', $newLongChapter, $longId, 1));
    $longChapter = questBookCommand($db, $gm, questTestWrite('save-chapter',
        [...$newLongChapter, 'id' => 'long-story'], $longId, 2));
    $snapshot = questTestEntry($longChapter, $longId)['history'][0];
    questTestCheck($snapshot['text'] === $longText && questTestEntry($longChapter, $longId)['blocks'][0]['text'] === $revisedLongText,
        'The editor and history both preserve full long chapter texts');
    questBookCommand($db, $gm, ['action' => 'restore-history', 'requestId' => bin2hex(random_bytes(16)), 'questId' => $longId,
        'expectedRevision' => 3, 'history' => ['id' => $snapshot['id']]]);
    $afterLong = questTestEntry(questBookView($db, $p1), $longId);
    questTestCheck($afterLong['blocks'][0]['text'] === $longText && $afterLong['blocks'][1]['id'] === $newBlock['blockId']
        && $afterLong['blocks'][1]['text'] === $revisedLongText,
        'Restoring a large passage preserves the full text of both chapters on a fresh player read');
    questTestRefuses($db, $gm, questTestWrite('save-summary', ['text' => $longText], $longId, 4), 422,
        'The chapter limit change leaves the distinct summary bound intact');

    questTestCheck($legacy === $db->query('SELECT * FROM application_state')->fetchAll()
        && $domains === $db->query('SELECT * FROM application_domains ORDER BY domain_key')->fetchAll(),
        'Migration and all quest operations keep legacy state and projected domain records byte-identical');
    ensureCurrentSchema($db);
    questTestCheck(questTestEntry(questBookView($db, $p2), $id) !== null, 'Migration readback retains previously stored quests');
    echo "Local MySQL quest book integration passed.\n";
} finally {
    $db->exec('DROP DATABASE IF EXISTS `' . $schema . '`');
    if (isset($privateFile) && is_file($privateFile)) unlink($privateFile);
    if (isset($ordinaryFile) && is_file($ordinaryFile)) unlink($ordinaryFile);
    if (isset($scribeFile) && is_file($scribeFile)) unlink($scribeFile);
    $mediaDir = $fixtureDir . DIRECTORY_SEPARATOR . 'media';
    if (is_dir($mediaDir)) rmdir($mediaDir);
    rmdir($fixtureDir);
}
