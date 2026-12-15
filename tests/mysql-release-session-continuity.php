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
    ['function randomToken(', 'function rateBucket('],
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
        takeover_requested_at DATETIME(3) NULL, takeover_request_id BINARY(16) NULL, password_verifier VARCHAR(255) NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE auth_sessions (token_hash BINARY(32) PRIMARY KEY, account_id VARCHAR(128),
        effective_mode VARCHAR(16), auth_revision INT, backend_version VARCHAR(40) NOT NULL,
        expires_at DATETIME(3) NOT NULL, last_seen_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
        KEY account_generation (account_id, backend_version)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE live_connections (id VARCHAR(128) PRIMARY KEY, session_token_hash BINARY(32) NOT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO backend_release_state VALUES (1, '0.19.48', UTC_TIMESTAMP(3), UTC_TIMESTAMP(3))");
    $account = $db->prepare('INSERT INTO accounts VALUES (?, ?, ?, ?, ?, 1, NULL, NULL, NULL, NULL)');
    $session = $db->prepare("INSERT INTO auth_sessions VALUES (?, ?, ?, 1, ?, DATE_ADD(UTC_TIMESTAMP(3), INTERVAL 10 MINUTE),
        DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 45 SECOND))");
    $stream = $db->prepare('INSERT INTO live_connections VALUES (?, ?)');

    $sessions = [
        ['a', 'gm', 'gm', '0.19.34'],
        ['b', 'player', 'player', '0.19.44'],
        ['c', 'old', 'gm', '0.19.33'],
        ['d', 'gm', 'gm', '0.19.33'],
        ['e', 'new', 'gm', XAR_BACKEND_VERSION],
        ['f', 'new', 'gm', '0.19.39'],
        ['g', 'player', 'player', '0.19.43'],
        ['h', 'recent', 'gm', '0.19.45'],
        ['i', 'recent', 'gm', '0.19.43'],
        ['j', 'previous', 'player', '0.19.46'],
        ['k', 'previous', 'player', '0.19.43'],
        ['l', 'previous-gm', 'gm', '0.19.47'],
        ['m', 'previous-player', 'player', '0.19.47'],
        ['n', 'new-player', 'player', XAR_BACKEND_VERSION],
        ['o', 'departing-gm', 'gm', '0.19.48'],
        ['p', 'departing-player', 'player', '0.19.48'],
    ];
    foreach ($sessions as [$letter, $id, $mode, $generation]) {
        if (!in_array($letter, ['d', 'f', 'g', 'i', 'k'], true)) $account->execute([$id, $id, $id, $mode, $mode === 'gm' ? 1 : 0]);
        $hash = tokenHash(str_repeat($letter, 43));
        $session->execute([$hash, $id, $mode, $generation]);
        $stream->execute([$letter, $hash]);
    }

    synchronizeBackendRelease($db);
    sessionCheck(backendReleaseState($db)['backend_version'] === XAR_BACKEND_VERSION, 'La génération avance vers ' . XAR_BACKEND_VERSION . '.');
    foreach (['a' => '0.19.34', 'c' => '0.19.33', 'd' => '0.19.33'] as $letter => $generation) {
        $identity = resolveSession($db, str_repeat($letter, 43));
        sessionCheck($identity['session_backend_version'] === $generation && $identity['takeover_requested_at'] !== null
            && backendSessionNeedsHandoff($identity), "La session $generation reçoit la demande de relève.");
    }
    $currentIdentity = resolveSession($db, str_repeat('e', 43));
    sessionCheck($currentIdentity['takeover_requested_at'] === null && !backendSessionNeedsHandoff($currentIdentity),
        'Une session de la génération courante ne reçoit pas de relève à cause d’un ancien jeton du même compte.');
    sessionCheck(backendSessionNeedsHandoff(resolveSession($db, str_repeat('f', 43))), 'L’ancien jeton du même compte reçoit sa propre relève.');
    foreach (['b', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'o', 'p'] as $token) {
        $identity = resolveSession($db, str_repeat($token, 43));
        sessionCheck($identity['takeover_requested_at'] !== null && backendSessionNeedsHandoff($identity),
            "La session antérieure $token doit se reconnecter.");
    }

    foreach (['a', 'b', 'e', 'h', 'j', 'l', 'm', 'n', 'o', 'p'] as $letter) {
        $_SERVER['HTTP_X_XAR_SESSION'] = str_repeat($letter, 43);
        $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = XAR_RELEASE_ANNOUNCEMENT_VERSION;
        requireSupportedClient([]);
        foreach (['4.4.9', '4.5.0', '4.5.1', '4.5.2', '4.5.3', '4.5.4', '4.5.5', '4.5.6', '4.5.7', '4.5.8', '4.5.9', '4.5.10', '4.6.0', '4.6.1', '4.6.2', '4.6.4', '', '4.5.8-beta', '4.5.9-beta', '4.6.0-beta', '4.6.1-beta', '4.6.2-beta', '4.6.3-beta'] as $version) {
            $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
            try {
                requireSupportedClient([]);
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
    sessionCheck($db->query('SELECT id FROM live_connections ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) === ['e', 'n'],
        'Seuls les nouveaux flux MJ et Joueur survivent au drainage.');
    foreach (['e'=>XAR_BACKEND_VERSION, 'n'=>XAR_BACKEND_VERSION] as $letter => $generation) {
        $identity = resolveSession($db, str_repeat($letter, 43), false);
        sessionCheck($identity['session_backend_version'] === $generation && !backendSessionNeedsHandoff($identity),
            "Le jeton de la génération $generation reste utilisable après le drainage.");
    }
    foreach (['a', 'b', 'c', 'd', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'o', 'p'] as $letter) {
        sessionCheck(resolveSession($db, str_repeat($letter, 43), false) === null, "Le jeton obsolète $letter est révoqué.");
    }
    unset($_SERVER['HTTP_X_XAR_SESSION']);
    $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = XAR_RELEASE_ANNOUNCEMENT_VERSION;
    foreach (['gm', 'player'] as $mode) {
        requireSupportedClient([]);
        $login = createExclusiveSession($db, ['id' => 'departing-' . $mode, 'permanent_role' => $mode, 'auth_revision' => 1], $mode);
        $identity = resolveSession($db, $login['session']['token'], false);
        sessionCheck($identity['session_backend_version'] === XAR_BACKEND_VERSION && $identity['effective_mode'] === $mode
            && $identity['takeover_requested_at'] === null && !backendSessionNeedsHandoff($identity),
            "Le compte $mode précédemment connecté peut revenir avec le client à jour.");
    }
    $state = backendReleaseState($db);
    synchronizeBackendRelease($db);
    sessionCheck(backendReleaseState($db) === $state, 'La fin de drainage est idempotente.');
    echo "Local MySQL release session continuity integration passed.\n";
} finally {
    $db->exec('DROP DATABASE IF EXISTS `' . $schema . '`');
}
