<?php
declare(strict_types=1);

// Only disposable schemas on the explicitly opted-in loopback SQL server.
if (getenv('XAR_TEST_MYSQL_ALLOW_LOCAL') !== '1') {
    echo "MySQL domain schema test skipped: explicit local opt-in required.\n";
    exit(0);
}
$dsn = (string) getenv('XAR_TEST_MYSQL_DSN');
if (preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{3,4});charset=utf8mb4$/D', $dsn, $port) !== 1
    || (int) $port[1] > 65535) {
    throw new RuntimeException('Explicit loopback DSN required.');
}
require_once __DIR__ . '/../api/v1/domains.php';
require_once __DIR__ . '/../api/v1/online.php';
require_once __DIR__ . '/../api/v1/map-scale-defaults.php';

$source = file_get_contents(__DIR__ . '/../api/v1/index.php');
$constantsStart = strpos($source, 'const XAR_API_HOST');
$constantsEnd = strpos($source, 'date_default_timezone_set(');
$schemaStart = strpos($source, 'function ensureCurrentSchema(');
$schemaEnd = strpos($source, 'function backendReleaseState(');
eval(substr($source, $constantsStart, $constantsEnd - $constantsStart));
eval(substr($source, $schemaStart, $schemaEnd - $schemaStart));

final class CapturedDomainSnapshot extends RuntimeException
{
    public function __construct(public array $payload) { parent::__construct('Captured test response'); }
}
function requireGmIdentity(PDO $connection): array
{
    return ['id' => 'fixture-gm', 'permanent_role' => 'gm', 'effective_mode' => 'gm'];
}
function sendJson(int $status, array $payload, bool $headOnly = false): never
{
    if ($status !== 200) throw new RuntimeException('Unexpected response status.');
    throw new CapturedDomainSnapshot($payload);
}
function sendError(int $status, string $message, string $code = ''): never
{
    throw new RuntimeException($code, $status);
}
function domainSchemaCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function capturedSnapshot(PDO $db, int $since = 0, string $prefix = ''): array
{
    $_GET = ['since' => (string) $since, 'prefix' => $prefix, 'presence' => '0'];
    try { readApplicationDomains($db); }
    catch (CapturedDomainSnapshot $response) { return $response->payload; }
}
function persistedDomainRows(PDO $db): array
{
    return [
        $db->query('SELECT * FROM application_domain_clock ORDER BY singleton_id')->fetchAll(),
        $db->query('SELECT * FROM application_domains ORDER BY domain_key')->fetchAll(),
        $db->query('SELECT * FROM application_domain_changes ORDER BY global_revision, domain_key')->fetchAll(),
    ];
}

$schema = 'regie_domain_schema_' . bin2hex(random_bytes(8));
$db = new PDO($dsn, (string) getenv('XAR_TEST_MYSQL_USER'), (string) getenv('XAR_TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
try {
    $db->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4');
    $db->exec('USE `' . $schema . '`');
    $db->exec('CREATE TABLE application_domain_clock (singleton_id INT PRIMARY KEY, global_revision BIGINT,
        state_schema_version INT, domain_schema_version INT, legacy_revision BIGINT NULL, initialized_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domains (domain_key VARCHAR(200) PRIMARY KEY, schema_version INT,
        revision BIGINT, payload JSON, updated_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domain_changes (global_revision BIGINT, domain_key VARCHAR(200),
        domain_revision BIGINT, operation VARCHAR(10), PRIMARY KEY(global_revision, domain_key)) ENGINE=InnoDB');
    $db->exec("INSERT INTO application_domain_clock VALUES (1, 73, 19, 1, 8, '2026-10-06 12:00:00.000')");
    $character = ['id' => 'fixture-character', 'name' => 'Personnage fictif', 'ownerPlayerId' => 'fixture-player',
        'fatigue' => ['current' => 7, 'max' => 150], 'lore' => ['text' => 'Récit fictif à conserver'],
        'resources' => ['hp' => 19, 'mana' => 12.5], 'legacyOptionalField' => null,
        'abilities' => [['id' => 'fixture-ability', 'name' => 'Compétence conservée']]];
    $documents = ['character:fixture-character' => $character,
        'items' => ['templates' => [], 'instances' => []], 'table' => ['activeSceneId' => 'fixture-scene']];
    $insert = $db->prepare('INSERT INTO application_domains (domain_key, schema_version, revision, payload, updated_at) VALUES (?, 1, ?, ?, ?)');
    foreach ($documents as $key => $payload) {
        $insert->execute([$key, 11, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), '2026-10-06 12:00:00.000']);
    }
    foreach ([19, 20, 12, XAR_SESSION_SCHEMA_VERSION] as $storedVersion) {
        $db->exec('UPDATE application_domain_clock SET state_schema_version = ' . $storedVersion);
        $before = persistedDomainRows($db);
        $snapshot = capturedSnapshot($db);
        domainSchemaCheck($snapshot['stateSchemaVersion'] === XAR_SESSION_SCHEMA_VERSION
            && $snapshot['domainSchemaVersion'] === XAR_DOMAIN_SCHEMA_VERSION
            && is_array($snapshot['domains']) && is_array($snapshot['deleted']),
            "A session last written with schema $storedVersion satisfies the current client contract.");
        domainSchemaCheck($snapshot['revision'] === 73 && $snapshot['reset'] === true
            && count($snapshot['domains']) === 3, 'The complete read preserves the real SQL revision and document set.');
        $returnedCharacters = array_values(array_filter($snapshot['domains'], static fn (array $entry): bool => $entry['key'] === 'character:fixture-character'));
        $readCharacter=$returnedCharacters[0]['payload'];
        domainSchemaCheck(($readCharacter['stats']['spirit']??null)===30&&!array_key_exists('characterSchemaVersion',$readCharacter),'Legacy reads expose default Esprit without fabricating a persisted schema migration.');
        unset($readCharacter['stats']);
        domainSchemaCheck(json_encode($readCharacter, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            === json_encode($character, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) && $returnedCharacters[0]['revision'] === 11,
            'The character retains its lore, abilities, owner, optional null, fractional mana and revision.');
        $delta = capturedSnapshot($db, 73);
        $selected = capturedSnapshot($db, 0, 'character:');
        domainSchemaCheck($delta['stateSchemaVersion'] === XAR_SESSION_SCHEMA_VERSION && $delta['reset'] === false
            && $delta['domains'] === [] && $selected['stateSchemaVersion'] === XAR_SESSION_SCHEMA_VERSION
            && count($selected['domains']) === 1, 'Empty deltas and selected documents advertise the same supported contract.');
        domainSchemaCheck(persistedDomainRows($db) === $before, 'Reading writes no clock, payload, revision or change receipt.');
    }
    foreach (['state_schema_version' => XAR_SESSION_SCHEMA_VERSION + 1,
        'domain_schema_version' => XAR_DOMAIN_SCHEMA_VERSION + 1] as $field => $futureVersion) {
        $db->exec('UPDATE application_domain_clock SET state_schema_version = ' . XAR_SESSION_SCHEMA_VERSION
            . ', domain_schema_version = ' . XAR_DOMAIN_SCHEMA_VERSION . ', ' . $field . ' = ' . $futureVersion);
        $before = persistedDomainRows($db);
        $refused = false;
        try { capturedSnapshot($db); }
        catch (RuntimeException $error) { $refused = $error->getMessage() === 'future_domain_schema'; }
        domainSchemaCheck($refused && persistedDomainRows($db) === $before, "A future $field is refused before any write.");
    }
    $db->exec('UPDATE application_domain_clock SET state_schema_version = ' . XAR_SESSION_SCHEMA_VERSION
        . ', domain_schema_version = ' . XAR_DOMAIN_SCHEMA_VERSION);
    $db->exec('ALTER TABLE application_domains ADD updated_by_account_id VARCHAR(128) NULL');
    $db->exec('CREATE TABLE application_domain_history (history_id BIGINT AUTO_INCREMENT PRIMARY KEY,
        domain_key VARCHAR(200), domain_revision BIGINT, global_revision BIGINT, operation VARCHAR(10),
        payload JSON, changed_by_account_id VARCHAR(128) NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE schema_migrations (version INT PRIMARY KEY, name VARCHAR(120), checksum VARCHAR(64)) ENGINE=InnoDB');
    $layer = ['gridSize' => 28, 'unitScalePreset' => 'custom', 'gridOffsetX' => 4, 'naturalWidth' => 1000,
        'naturalHeight' => 600, 'background' => null];
    $map = [...$layer, 'activeLayerId' => 'upper', 'layers' => ['ground' => $layer, 'upper' => $layer]];
    $maps = ['lobby-fixture' => 'Lobby', 'route-fixture' => 'Village de Deuilroute', 'ordinary-fixture' => 'Scène fictive'];
    upsertApplicationDomain($db, 'scene-index', ['order' => array_keys($maps)], 1, null);
    foreach ($maps as $id => $name) {
        upsertApplicationDomain($db, 'scene:' . $id, ['metadata' => ['id' => $id, 'name' => $name]], 1, null);
        upsertApplicationDomain($db, 'map:' . $id, $map, 1, null);
    }
    migrateApplicationDefaultMapScales($db);
    $converted = applicationDomainRecords($db, ['map:lobby-fixture', 'map:route-fixture', 'map:ordinary-fixture']);
    domainSchemaCheck($converted['map:lobby-fixture']['revision'] === 1
        && $converted['map:lobby-fixture']['payload'] == $map, 'The real data migration preserves the entire Lobby.');
    domainSchemaCheck($converted['map:route-fixture']['payload']['unitScalePreset'] === 'indoor'
        && $converted['map:route-fixture']['payload']['gridSize'] == 75
        && $converted['map:route-fixture']['payload']['layers']['ground']['unitScalePreset'] === 'outdoor'
        && $converted['map:ordinary-fixture']['payload']['gridSize'] == 50,
        'The real migration updates the active mirror and each configured level.');
    domainSchemaCheck((int) $db->query('SELECT COUNT(*) FROM application_domain_history')->fetchColumn() === 2
        && (int) $db->query('SELECT COUNT(*) FROM application_domain_changes WHERE global_revision = 74')->fetchColumn() === 2
        && (int) $db->query('SELECT COUNT(*) FROM schema_migrations WHERE version = 25')->fetchColumn() === 1,
        'Both historical backups, synchronization receipts and the migration are committed together.');
    $token = ['id'=>'original-token','x'=>21,'y'=>57,'size'=>40,'layerId'=>'ground'];
    upsertApplicationDomain($db, 'token:ordinary-fixture:original-token', $token, 1, null);
    migrateApplicationPresetGridSizes($db);
    $converted = applicationDomainRecords($db, ['map:lobby-fixture','map:route-fixture','map:ordinary-fixture','token:ordinary-fixture:original-token']);
    domainSchemaCheck($converted['map:lobby-fixture']['revision'] === 1 && $converted['map:lobby-fixture']['payload'] == $map,
        'The 29 migration retains the full Lobby document.');
    domainSchemaCheck($converted['map:route-fixture']['payload']['gridSize'] === 60
        && $converted['map:route-fixture']['payload']['layers']['upper']['gridSize'] === 60
        && $converted['map:route-fixture']['payload']['layers']['ground']['gridSize'] === 40
        && $converted['map:ordinary-fixture']['payload']['gridSize'] === 40,
        'The 29 migration changes the named grids at the root and on their respective floors.');
    domainSchemaCheck($converted['token:ordinary-fixture:original-token']['revision'] === 1
        && $converted['token:ordinary-fixture:original-token']['payload'] == $token,
        'The existing token dimensions and coordinates do not change.');
    domainSchemaCheck((int) $db->query('SELECT COUNT(*) FROM application_domain_history')->fetchColumn() === 4
        && (int) $db->query('SELECT COUNT(*) FROM application_domain_changes WHERE global_revision = 75')->fetchColumn() === 2
        && (int) $db->query('SELECT COUNT(*) FROM schema_migrations WHERE version = 29')->fetchColumn() === 1,
        'Migration 29 records its changes and backups in one global revision.');

    $db->exec("INSERT INTO schema_migrations VALUES (33, 'fixture_v33', 'fixture')");
    $base = ['name'=>'Pion fictif', 'characterId'=>'fixture-character', 'x'=>34, 'y'=>57, 'size'=>40, 'layerId'=>'upper',
        'hp'=>13, 'maxHp'=>70, 'mana'=>4.5, 'fatigue'=>['current'=>18,'max'=>150]];
    $fromLinkedKey = 'token:ordinary-fixture:linked-clone';
    $alreadyDetachedKey = 'token:route-fixture:detached-clone';
    $controlledKey = 'token:ordinary-fixture:controlled-clone';
    $linkedClone = ['id'=>'linked-clone', 'cloneSourceTokenId'=>'original-token',
        'image'=>'/media/aaaaaaaaaaaaaaaaaaaaaaaa', ...$base];
    $detachedClone = ['id'=>'detached-clone', 'cloneSourceTokenId'=>'original-token', 'followCharacter'=>false, ...$base];
    $controlledClone = ['id'=>'controlled-clone', 'cloneSourceTokenId'=>'original-token', 'cloneSourceCharacterId'=>'previous-origin',
        'controllerPlayerId'=>'other-player', ...$base];
    $unaffected = [
        'token:ordinary-fixture:original-linked' => ['id'=>'original-linked', 'followCharacter'=>true, ...$base],
        'token:ordinary-fixture:companion' => ['id'=>'companion', 'linkedTokenId'=>'companion-profile',
            'cloneSourceTokenId'=>'original-token', ...$base],
        'token:ordinary-fixture:detached-original' => ['id'=>'detached-original', 'cloneSourceCharacterId'=>'fixture-character',
            'followCharacter'=>false, ...$base],
        'token:ordinary-fixture:current-clone' => ['id'=>'current-clone', ...$base, 'characterId'=>null,
            'cloneSourceTokenId'=>'original-token', 'followCharacter'=>false],
    ];
    $snapshots = [
        'detached-combat' => ['map'=>[...$map, 'tokens'=>[$linkedClone, $token]], 'initiative'=>['active'=>true]],
        'presentation:ordinary-fixture' => ['map'=>[...$map, 'tokens'=>[$controlledClone]], 'initiative'=>['active'=>false]],
        'scene:legacy' => ['metadata'=>['id'=>'legacy', 'name'=>'Scène héritée'],
            'combat'=>['map'=>[...$map, 'tokens'=>[$linkedClone, $unaffected['token:ordinary-fixture:original-linked']]],
                'initiative'=>['active'=>true]]],
    ];
    $beforeRepair = [$fromLinkedKey=>$linkedClone, $alreadyDetachedKey=>$detachedClone, $controlledKey=>$controlledClone] + $snapshots;
    foreach ($beforeRepair + $unaffected as $key => $payload) {
        $insert->execute([$key, 11, json_encode($payload, JSON_THROW_ON_ERROR), '2026-10-06 12:00:00.000']);
    }

    $db->exec("CREATE TRIGGER reject_fixture_migration BEFORE INSERT ON schema_migrations FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture rollback'");
    $before = persistedDomainRows($db);
    $historyBefore = $db->query('SELECT * FROM application_domain_history ORDER BY history_id')->fetchAll();
    $refused = false;
    try { ensureCurrentSchema($db); }
    catch (PDOException $error) { $refused = str_contains($error->getMessage(), 'fixture rollback'); }
    domainSchemaCheck($refused && !$db->inTransaction() && persistedDomainRows($db) === $before
        && $db->query('SELECT * FROM application_domain_history ORDER BY history_id')->fetchAll() === $historyBefore,
        'An interrupted clone migration rolls back payloads, revisions, deltas and history together.');
    $db->exec('DROP TRIGGER reject_fixture_migration');

    ensureCurrentSchema($db);
    $converted = applicationDomainRecords($db, array_keys($beforeRepair + $unaffected));
    $expectedClones = [
        $fromLinkedKey => [...$linkedClone, 'characterId'=>null, 'followCharacter'=>false,
            'cloneSourceCharacterId'=>'fixture-character', 'controllerPlayerId'=>'fixture-player'],
        $alreadyDetachedKey => [...$detachedClone, 'characterId'=>null, 'cloneSourceCharacterId'=>'fixture-character'],
        $controlledKey => [...$controlledClone, 'characterId'=>null, 'followCharacter'=>false],
    ];
    foreach ($expectedClones as $key => $payload) {
        domainSchemaCheck($converted[$key]['revision'] === 12 && $converted[$key]['payload'] == $payload,
            'Clone normalization preserves tactical state, provenance and control: ' . $payload['id']);
    }
    domainSchemaCheck($converted[$fromLinkedKey]['payload']['image'] === $linkedClone['image'],
        'An unavailable historical image is left in place and cannot block the binding migration.');
    $snapshots['detached-combat']['map']['tokens'][0] = $expectedClones[$fromLinkedKey];
    $snapshots['presentation:ordinary-fixture']['map']['tokens'][0] = $expectedClones[$controlledKey];
    $snapshots['scene:legacy']['combat']['map']['tokens'][0] = $expectedClones[$fromLinkedKey];
    foreach ($snapshots as $key => $expected) {
        domainSchemaCheck($converted[$key]['revision'] === 12 && $converted[$key]['payload'] == $expected,
            'The same identity rules apply to saved map snapshots: ' . $key);
    }
    foreach ($unaffected as $key => $payload) {
        domainSchemaCheck($converted[$key]['revision'] === 11 && $converted[$key]['payload'] === $payload,
            'Unrelated token is untouched: ' . $payload['id']);
    }
    $delta = capturedSnapshot($db, 75);
    $deltas = array_column($delta['domains'], null, 'key');
    domainSchemaCheck($delta['revision'] === 76 && !$delta['reset'] && $delta['deleted'] === []
        && count($deltas) === count($beforeRepair)
        && ($deltas[$fromLinkedKey]['payload']['followCharacter'] ?? null) === false
        && array_key_exists('characterId', $deltas[$fromLinkedKey]['payload'])
        && $deltas[$fromLinkedKey]['payload']['characterId'] === null,
        'An already connected GM receives corrected token domains in the ordinary incremental read.');
    $embedded = $deltas['scene:legacy']['payload']['combat']['map']['tokens'];
    domainSchemaCheck(!unitUsesCharacterSheet($embedded[0]) && $embedded[0]['characterId'] === null
        && unitUsesCharacterSheet($embedded[1]) && $embedded[1]['characterId'] === 'fixture-character',
        'The incremental legacy scene combat keeps its clone autonomous and its original linked.');
    $backups = $db->query('SELECT domain_key, payload FROM application_domain_history WHERE global_revision = 76')->fetchAll();
    domainSchemaCheck(count($backups) === count($beforeRepair)
        && array_map('jsonColumn', array_column($backups, 'payload', 'domain_key')) == $beforeRepair,
        'The migration leaves one history backup per untouched original token document.');
    $after = persistedDomainRows($db);
    ensureCurrentSchema($db);
    domainSchemaCheck(persistedDomainRows($db) === $after
        && (int) $db->query('SELECT COUNT(*) FROM schema_migrations WHERE version = 34')->fetchColumn() === 1,
        'The upgrade marker prevents rewriting corrected clones at the next request.');

    $stale = prepareApplicationDomainUpsert($controlledKey, [...$controlledClone, 'x'=>53], $converted[$controlledKey], true);
    $db->beginTransaction();
    persistDomainChangesInTransaction($db, [], domainClockRecord($db, true), [$stale]);
    $db->commit();
    $staleResult = applicationDomainRecords($db, [$controlledKey])[$controlledKey];
    domainSchemaCheck($staleResult['payload']['x'] === 53 && !unitUsesCharacterSheet($staleResult['payload'])
        && array_key_exists('characterId', $staleResult['payload']) && $staleResult['payload']['characterId'] === null,
        'A subsequent stale token edit can move the clone without reintroducing a sheet binding.');
    $relinked = prepareApplicationDomainUpsert($controlledKey,
        [...$expectedClones[$controlledKey], 'characterId'=>'fixture-character', 'followCharacter'=>true,
            'cloneSourceCharacterId'=>null, 'cloneSourceTokenId'=>null], $staleResult, true);
    $db->beginTransaction();
    persistDomainChangesInTransaction($db, [], domainClockRecord($db, true), [$relinked]);
    $db->commit();
    domainSchemaCheck(unitUsesCharacterSheet(applicationDomainRecords($db, [$controlledKey])[$controlledKey]['payload']),
        'A deliberate sheet association that clears clone provenance stays available.');
    echo "Local MySQL domain schema integration passed.\n";
} finally {
    if (preg_match('/^regie_domain_schema_[a-f0-9]{16}$/D', $schema) !== 1) throw new RuntimeException('Unsafe fixture cleanup target.');
    $db->exec('DROP DATABASE IF EXISTS `' . $schema . '`');
}
