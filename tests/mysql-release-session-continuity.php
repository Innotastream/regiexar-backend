<?php

declare(strict_types=1);

if (getenv('XAR_TEST_MYSQL_ALLOW_LOCAL') !== '1') {
    echo "MySQL release session continuity test skipped: explicit local opt-in required.\n";
    exit(0);
}
$dsn = (string) getenv('XAR_TEST_MYSQL_DSN');
if (preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{3,4});charset=utf8mb4$/D', $dsn, $port) !== 1
    || (int) $port[1] > 65535) {
    throw new RuntimeException('Explicit loopback DSN required.');
}

$source = file_get_contents(__DIR__ . '/../api/v1/index.php');
if (!is_string($source)) throw new RuntimeException('Source API absente.');
foreach ([
    ['const XAR_API_HOST', 'date_default_timezone_set('],
    ['function clientPolicy(', 'function databaseConnection('],
    ['function acquireMaintenanceLock(', 'function ensureCurrentSchema('],
    ['function backendReleaseState(', 'function readJsonBody('],
    ['function utcAfter(', 'function publicAccount('],
    ['function resolveSession(', 'function rateBucket('],
] as [$start, $end]) {
    $from = strpos($source, $start);
    $to = $from === false ? false : strpos($source, $end, $from);
    if ($from === false || $to === false) throw new RuntimeException("Bornes introuvables pour $start.");
    eval(substr($source, $from, $to - $from));
}

final class SessionPolicyResponse extends RuntimeException
{
    public function __construct(public int $status, public array $payload) { parent::__construct('HTTP ' . $status); }
}
function sendJson(int $status, array $payload): never { throw new SessionPolicyResponse($status, $payload); }
function networkResponseTimingMode(?string $mode = null): string { return ''; }
function sessionCheck(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}

$schema = 'regie_release_sessions_' . bin2hex(random_bytes(8));
$db = new PDO($dsn, (string) getenv('XAR_TEST_MYSQL_USER'), (string) getenv('XAR_TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
try {
    $db->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4');
    $db->exec('USE `' . $schema . '`');
    $db->exec('CREATE TABLE backend_release_state (singleton_id INT PRIMARY KEY, backend_version VARCHAR(40) NOT NULL,
        activated_at DATETIME(3) NOT NULL, drain_completed_at DATETIME(3) NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE accounts (id VARCHAR(128) PRIMARY KEY, username VARCHAR(190), display_name VARCHAR(190),
        permanent_role VARCHAR(16), can_administrate TINYINT, auth_revision INT, revoked_at DATETIME(3) NULL,
        takeover_requested_at DATETIME(3) NULL, takeover_request_id BINARY(16) NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE auth_sessions (token_hash BINARY(32) PRIMARY KEY, account_id VARCHAR(128),
        effective_mode VARCHAR(16), auth_revision INT, backend_version VARCHAR(40) NOT NULL,
        expires_at DATETIME(3) NOT NULL, last_seen_at DATETIME(3) NOT NULL,
        KEY account_generation (account_id, backend_version)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE live_connections (id VARCHAR(128) PRIMARY KEY, session_token_hash BINARY(32) NOT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO backend_release_state VALUES (1, '0.19.34', UTC_TIMESTAMP(3), UTC_TIMESTAMP(3))");
    $account = $db->prepare('INSERT INTO accounts VALUES (?, ?, ?, ?, ?, 1, NULL, NULL, NULL)');
    $session = $db->prepare("INSERT INTO auth_sessions VALUES (?, ?, ?, 1, ?, DATE_ADD(UTC_TIMESTAMP(3), INTERVAL 10 MINUTE),
        DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 45 SECOND))");
    $stream = $db->prepare('INSERT INTO live_connections VALUES (?, ?)');

    $sessions = [
        ['a', 'gm', 'gm', '0.19.34'],
        ['b', 'player', 'player', '0.19.34'],
        ['c', 'old', 'gm', '0.19.33'],
        ['d', 'gm', 'gm', '0.19.33'],
        ['e', 'new', 'gm', '0.19.35'],
    ];
    foreach ($sessions as [$letter, $id, $mode, $generation]) {
        if ($letter !== 'd') $account->execute([$id, $id, $id, $mode, $mode === 'gm' ? 1 : 0]);
        $hash = tokenHash(str_repeat($letter, 43));
        $session->execute([$hash, $id, $mode, $generation]);
        $stream->execute([$letter, $hash]);
    }

    synchronizeBackendRelease($db);
    sessionCheck(backendReleaseState($db)['backend_version'] === XAR_BACKEND_VERSION, 'La génération avance vers 0.19.35.');
    foreach (['a' => 'gm', 'b' => 'player'] as $letter => $mode) {
        $identity = resolveSession($db, str_repeat($letter, 43));
        sessionCheck($identity['effective_mode'] === $mode && $identity['takeover_requested_at'] === null
            && $identity['session_backend_version'] === '0.19.34' && !backendSessionNeedsHandoff($identity),
            "La session $mode conserve son jeton, sa génération et son flux sans demande de relève.");
    }
    $oldIdentity = resolveSession($db, str_repeat('c', 43));
    sessionCheck($oldIdentity['takeover_requested_at'] !== null && backendSessionNeedsHandoff($oldIdentity),
        'La session obsolète distincte reçoit la relève de génération.');
    sessionCheck(backendSessionNeedsHandoff(resolveSession($db, str_repeat('d', 43))), 'La session obsolète du même compte reçoit la relève à sa prochaine lecture.');

    foreach (['a', 'c'] as $letter) {
        $_SERVER['HTTP_X_XAR_SESSION'] = str_repeat($letter, 43);
        foreach (['4.5.0', '4.5.1'] as $version) {
            $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
            requireSupportedClient($db, []);
        }
        foreach (['4.4.9', '4.5.2', '', '4.5.1-beta'] as $version) {
            $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
            try {
                requireSupportedClient($db, []);
                throw new RuntimeException('Version hors liste admise par le drainage.');
            } catch (SessionPolicyResponse $response) {
                sessionCheck($response->status === 426 && $response->payload['code'] === 'client_update_required',
                    "Le jeton $letter ne peut pas faire admettre la version " . ($version ?: '(absente)') . '.');
            }
        }
    }

    $db->exec('UPDATE backend_release_state SET activated_at = DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 31 SECOND)');
    synchronizeBackendRelease($db);
    sessionCheck(backendReleaseState($db)['drain_completed_at'] !== null, 'Le drainage des anciennes générations s’achève.');
    sessionCheck($db->query('SELECT id FROM live_connections ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['a', 'b', 'e'],
        'Les flux 0.19.34 et 0.19.35 survivent au drainage.');
    foreach (['a' => '0.19.34', 'b' => '0.19.34', 'e' => '0.19.35'] as $letter => $generation) {
        $identity = resolveSession($db, str_repeat($letter, 43), false);
        sessionCheck($identity['session_backend_version'] === $generation && !backendSessionNeedsHandoff($identity),
            "Le jeton $letter reste utilisable après la fin du drainage.");
    }
    foreach (['c', 'd'] as $letter) {
        sessionCheck(resolveSession($db, str_repeat($letter, 43), false) === null, "Le jeton obsolète $letter est révoqué.");
    }
    $state = backendReleaseState($db);
    synchronizeBackendRelease($db);
    sessionCheck(backendReleaseState($db) === $state, 'La fin de drainage est idempotente.');
    echo "Local MySQL release session continuity integration passed.\n";
} finally {
    $db->exec('DROP DATABASE IF EXISTS `' . $schema . '`');
}
