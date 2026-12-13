<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/v1/domains.php';
require_once __DIR__ . '/../api/v1/online.php';

// Execute the native stream with a fictitious SQL adapter. No account or
// database connection is loaded; elapsed time still comes from the real loop.
function requireMethod(string $method, array $allowed): void { if (!in_array($method, $allowed, true)) throw new RuntimeException('Unexpected method'); }
function requestSessionToken(): string { return str_repeat('F', 43); }
function resolveSession(PDO $connection, string $token, bool $refresh = true): ?array {
    return ($GLOBALS['sseCase'] ?? '') === 'unauthenticated' ? null : ['id'=>'fixture','takeover_requested_at'=>null];
}
function tokenHash(string $token): string { return hash('sha256', $token, true); }
function utcAfter(int $seconds): string { return gmdate('Y-m-d H:i:s', time()+$seconds); }
function dateTimestamp(mixed $value): int { return 0; }
function backendSessionNeedsHandoff(array $identity): bool { return ($GLOBALS['sseCase'] ?? '') === 'handoff'; }
function sendError(int $status, string $message, string $code=''): never { echo 'ERROR '.$status.' '.$code; exit(0); }
function sendJson(int $status, array $response, bool $headOnly=false): never {
    if ($status!==200) throw new RuntimeException('Unexpected fixture status');
    echo json_encode($response,JSON_THROW_ON_ERROR);
    exit;
}
final class LeaseStatement extends PDOStatement {
    public function __construct() {}
    public function execute(?array $params=null): bool { return true; }
    public function bindValue(string|int $param, mixed $value, int $type=PDO::PARAM_STR): bool { return true; }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {
        return ['global_revision'=>7,'state_schema_version'=>XAR_SESSION_SCHEMA_VERSION,
            'domain_schema_version'=>XAR_DOMAIN_SCHEMA_VERSION,'legacy_revision'=>null,'initialized_at'=>'2026-12-13 00:00:00'];
    }
    public function fetchColumn(int $column=0): mixed { return in_array($GLOBALS['sseCase'], ['quiet', 'catchup'], true) ? 7 : 8; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT, mixed ...$args): array { return []; }
    public function rowCount(): int { return 1; }
}
final class LeasePdo extends PDO {
    public int $fullClockReads=0;
    public function __construct() {}
    public function prepare(string $query, array $options=[]): PDOStatement|false { return new LeaseStatement(); }
    public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false {
        if (str_starts_with($query, 'SELECT global_revision, state_schema_version')) $this->fullClockReads++;
        return new LeaseStatement();
    }
}
if (($argv[1] ?? '') === '--stream') {
    $GLOBALS['sseCase'] = $argv[2] ?? 'idle';
    $_GET=['connectionId'=>rtrim(strtr(base64_encode(str_repeat('f',16)),'+/','-_'),'='),'revision'=>$GLOBALS['sseCase'] === 'catchup' ? '6' : '7'];
    $_SERVER['REQUEST_METHOD']='GET';
    $connection=new LeasePdo();
    register_shutdown_function(static fn()=>fwrite(STDERR,"full-clock-reads={$connection->fullClockReads}\n"));
    if ($GLOBALS['sseCase']==='http-fallback') {
        $_GET=['presence'=>'0'];
        onlineEvents($connection);
    }
    streamOnlineEvents($connection);
}
$checks=0;
function checkLease(bool $value, string $message): void {
    if (!$value) throw new RuntimeException($message); $GLOBALS['checks']++;
}
checkLease(XAR_SSE_STREAM_LIFETIME_SECONDS <= 0.75, 'FastCGI lease is bounded independently of reconnect jitter.');
foreach (['idle','handoff','quiet','catchup','unauthenticated','http-fallback'] as $case) {
    $started=microtime(true);
    $process=proc_open([PHP_BINARY,__FILE__,'--stream',$case],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if (!is_resource($process)) throw new RuntimeException('Fixture child unavailable');
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
    $expectedReads = $case==='unauthenticated' ? 0 : 1;
    checkLease($exit===0 && $error==="full-clock-reads=$expectedReads\n",
        'Each authenticated lease reads the initialized clock just once, without warnings.');
    checkLease(microtime(true)-$started < 5, 'The lease releases its worker before the interactive deadline.');
    if ($case==='http-fallback') {
        checkLease(json_decode($output,true,512,JSON_THROW_ON_ERROR)===['ok'=>true,'revision'=>7,'takeoverRequested'=>false],
            'HTTP fallback reads the same revision and honors the presence opt-out.');
        continue;
    }
    if ($case==='unauthenticated') {
        checkLease(str_contains($output,'ERROR 401 authentication_required') && !str_contains($output,'event:'),'An invalid session cannot open the stream.');
        continue;
    }
    preg_match_all('/^event: ([a-z-]+)\r?$/m', $output, $events);
    $expectedEvents = match ($case) {
        'quiet' => ['presence', 'heartbeat', 'reconnect'],
        'catchup' => ['revision', 'presence', 'heartbeat', 'reconnect'],
        'handoff' => ['presence', 'session-takeover', 'heartbeat', 'revision', 'reconnect'],
        default => ['presence', 'heartbeat', 'revision', 'reconnect'],
    };
    checkLease($events[1] === $expectedEvents, 'Startup and live events keep their order and the relay can reconnect.');
    if ($case !== 'quiet') {
        checkLease(str_contains($output, 'id: ' . ($case === 'catchup' ? '7' : '8')), 'The revision keeps its read cursor.');
    }
    $paddingBlocks = substr_count($output, ':' . str_repeat(' ', XAR_SSE_FLUSH_PADDING_BYTES));
    checkLease($paddingBlocks === (in_array($case, ['quiet', 'catchup'], true) ? 1 : 2),
        'Initial events share one FastCGI flush and subsequent revisions flush independently.');
    checkLease(preg_match('/^event: reconnect\ndata: {"afterMilliseconds":(\d+)}\n\n\z/m', $output, $reconnect) === 1
        && (int) $reconnect[1] >= 250 && (int) $reconnect[1] <= 900,
        'The complete reconnect advice is delivered at the end of the stream without padding.');
}
echo 'Baux SSE PHP : '.$checks." contrôles réussis.\n";
