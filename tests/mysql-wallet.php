<?php

declare(strict_types=1);

if (getenv('XAR_TEST_MYSQL_ALLOW_LOCAL') !== '1') {
    echo "MySQL wallet test skipped: explicit local opt-in required.\n";
    exit(0);
}
$dsn = (string) getenv('XAR_TEST_MYSQL_DSN');
if (preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{3,4});charset=utf8mb4$/D', $dsn, $port) !== 1
    || (int) $port[1] > 65535) throw new RuntimeException('Explicit loopback DSN required.');

require_once __DIR__ . '/../api/v1/domains.php';
require_once __DIR__ . '/../api/v1/online.php';
require_once __DIR__ . '/../api/v1/wallet.php';

function assertWallet(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
    echo "PASS $label\n";
}

function refusesWallet(callable $action, int $status, string $reason, string $label): void
{
    try { $action(); }
    catch (WalletError $error) {
        assertWallet($error->status === $status && $error->reason === $reason, $label);
        return;
    }
    throw new RuntimeException($label);
}

function walletTestCommand(string $action, array $fields = []): array
{
    return ['characterId' => 'ada', 'action' => $action, 'requestId' => bin2hex(random_bytes(16)), ...$fields];
}

$db = new PDO($dsn, (string) getenv('XAR_TEST_MYSQL_USER'), (string) getenv('XAR_TEST_MYSQL_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$gm = ['id'=>'fiction-gm','permanent_role'=>'gm','effective_mode'=>'gm'];
$ada = ['id'=>'fiction-ada','permanent_role'=>'player','effective_mode'=>'player'];
$boris = ['id'=>'fiction-boris','permanent_role'=>'player','effective_mode'=>'player'];

if (($argv[1] ?? '') === 'worker') {
    $schema = $argv[2] ?? '';
    if (preg_match('/^regie_wallet_[a-f0-9]{12}$/D', $schema) !== 1) throw new RuntimeException('Invalid fixture schema.');
    $db->exec('USE `' . $schema . '`');
    $command = json_decode(base64_decode($argv[3], true), true, 512, JSON_THROW_ON_ERROR);
    $actor = ($argv[4] ?? '') === 'gm' ? $gm : $ada;
    try {
        echo json_encode(['status'=>200, 'result'=>walletCommand($db, $actor, $command)], JSON_THROW_ON_ERROR);
    } catch (WalletError $error) {
        echo json_encode(['status'=>$error->status, 'reason'=>$error->reason], JSON_THROW_ON_ERROR);
    }
    exit(0);
}

function walletTestParallel(PDO $db, string $schema, array $commands, string $role = 'player'): array
{
    $workers = [];
    $db->beginTransaction();
    walletLockCharacter($db, 'character:ada');
    try {
        foreach ($commands as $command) {
            $worker = proc_open([PHP_BINARY, __FILE__, 'worker', $schema,
                base64_encode(json_encode($command, JSON_THROW_ON_ERROR)), $role], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
            if (!is_resource($worker)) throw new RuntimeException('Wallet worker unavailable.');
            $workers[] = [$worker, $pipes];
        }
    } finally {
        $db->commit();
    }
    $results = [];
    foreach ($workers as [$worker, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($worker) !== 0 || $errors !== '') throw new RuntimeException($output . $errors);
        $results[] = json_decode($output, true, 512, JSON_THROW_ON_ERROR)['status'];
    }
    sort($results);
    return $results;
}

$schema = 'regie_wallet_' . bin2hex(random_bytes(6));
$db->exec('CREATE DATABASE `' . $schema . '` CHARACTER SET utf8mb4');
try {
    $db->exec('USE `' . $schema . '`');
    $db->exec('CREATE TABLE schema_migrations (version INT PRIMARY KEY, name VARCHAR(120), checksum VARCHAR(64)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domains (domain_key VARCHAR(192) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, '
        . 'payload JSON NOT NULL) ENGINE=InnoDB');
    $insert = $db->prepare('INSERT INTO application_domains (domain_key, payload) VALUES (?, ?) '
        . 'ON DUPLICATE KEY UPDATE payload = VALUES(payload)');
    $setOwner = static function (array $owner, int $fortune = 2) use ($insert): void {
        $insert->execute(['character:ada', json_encode(['id'=>'ada','name'=>'Ada','ownerPlayerId'=>$owner['id'],
            'fortune'=>$fortune], JSON_THROW_ON_ERROR)]);
    };
    $setOwner($ada);
    $insert->execute(['character:boris', '{"id":"boris","name":"Boris","ownerPlayerId":"fiction-boris"}']);
    migrateWallet($db);
    migrateWallet($db);
    assertWallet((int) $db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() === 32,
        'The standalone wallet migration is additive and repeatable.');
    $view = static fn(array $viewer): array => walletView($db, $viewer, 'ada')['wallet'];
    $write = static fn(array $actor, string $action, array $data = []): array =>
        walletCommand($db, $actor, walletTestCommand($action, $data))['wallet'];
    $gmAsPlayer = [...$gm, 'effective_mode'=>'player'];
    $fakeGm = [...$ada, 'effective_mode'=>'gm'];
    assertWallet($view($ada) === ['characterId'=>'ada','fortune'=>2,
        'capacity'=>['copper'=>0,'silver'=>0,'gold'=>100], 'refill'=>['copper'=>0,'silver'=>50,'gold'=>0],
        'coins'=>walletZeroCoins(), 'pendingCount'=>null,'pendingDeposit'=>null,'lastDeposit'=>null,'countedAt'=>null],
        'An existing character has an empty wallet with the common capacity and the fortune-based refill.');
    refusesWallet(fn() => $view($boris), 404, 'wallet_not_found', 'Another player cannot open the wallet.');
    refusesWallet(fn() => $view($fakeGm), 404, 'wallet_not_found', 'An effective MJ badge is insufficient.');
    refusesWallet(fn() => walletView($db, $gmAsPlayer, null), 403, 'wallet_mj_only', 'A permanent MJ in player mode cannot list counts.');
    refusesWallet(fn() => $write($ada, 'credit', ['coins'=>['silver'=>1]]), 403, 'wallet_mj_only', 'Credit is rejected for a player.');
    refusesWallet(fn() => $write($gm, 'request-count'), 404, 'wallet_not_found', 'An MJ does not request the count for the player.');
    refusesWallet(fn() => $write($ada, 'withdraw', ['coins'=>['gold'=>-1]]), 422, 'invalid_wallet_request', 'Negative coins are rejected.');
    refusesWallet(fn() => $write($gm, 'credit', ['coins'=>['gold'=>101]]), 409, 'wallet_capacity_exceeded', 'Even an empty wallet cannot accept over 100 gold.');

    $payment = walletTestCommand('credit', ['coins'=>['copper'=>100, 'silver'=>49]]);
    $paid = walletCommand($db, $gm, $payment)['wallet'];
    assertWallet($paid['actual'] === $view($ada)['coins'] && $paid['actual']['silver'] === 49, 'Credit adds visible physical money.');
    assertWallet(walletCommand($db, $gm, $payment)['wallet'] === $paid, 'Identical retries do not duplicate money.');
    refusesWallet(fn() => walletCommand($db, $gm, [...$payment,'coins'=>['silver'=>1]]), 409, 'wallet_request_conflict',
        'A request ID cannot perform a different credit for the same wallet.');
    refusesWallet(fn() => $write($gm, 'credit', ['coins'=>['gold'=>100]]), 409, 'wallet_capacity_exceeded', 'Silver and copper already held count towards the cap.');
    refusesWallet(fn() => $write($gm, 'set-counterfeit', ['coins'=>['silver'=>50]]), 422, 'invalid_wallet_request',
        'Counterfeit designation is a subset of actual holdings.');
    $write($gm, 'set-counterfeit', ['coins'=>['silver'=>5]]);
    $beforeTheft = $view($ada);
    $write($gm, 'steal', ['coins'=>['silver'=>43]]);
    assertWallet($view($ada) === $beforeTheft && $view($gm)['actual']['silver'] === 6 && $view($gm)['counterfeit']['silver'] === 5,
        'A theft removes real coins first and does not change the player snapshot.');
    refusesWallet(fn() => $write($ada, 'withdraw', ['coins'=>['silver'=>7]]), 409, 'wallet_insufficient',
        'Withdrawal cannot overdraw the secret physical balance.');
    $withdrawn = $write($ada, 'withdraw', ['coins'=>['silver'=>2]]);
    assertWallet($withdrawn['coins']['silver'] === 47 && !isset($withdrawn['actual'], $withdrawn['counterfeit'])
        && $view($gm)['actual']['silver'] === 4 && $view($gm)['counterfeit']['silver'] === 4,
        'The withdrawal consumes genuine coins first, then debits counterfeit ones where needed.');
    $write($gm, 'credit', ['coins'=>['silver'=>1]]);
    assertWallet($view($ada)['coins']['silver'] === 48 && $view($gm)['actual']['silver'] === 5,
        'A later visible credit leaves unresolved discrepancies in place.');

    $count = $write($ada, 'request-count')['pendingCount'];
    assertWallet($count === $write($ada, 'request-count')['pendingCount'] && is_int($count['requestedAt'])
        && array_keys($count) === ['id','requestedAt']
        && walletView($db, $gm, null)['pendingCounts'] === [['characterId'=>'ada', 'characterName'=>'Ada', ...$count]],
        'Only one count request is open and the MJ queue exposes only the intended data.');
    $rejected = $write($gm, 'reject-count', ['countRequestId'=>$count['id']]);
    assertWallet($rejected['pendingCount'] === null && $rejected['countedAt'] === null && $rejected['coins']['silver'] === 48,
        'A refused count does not change visible funds or the last count date.');
    $count = $write($ada, 'request-count')['pendingCount'];
    $approval = walletTestCommand('approve-count', ['countRequestId'=>$count['id']]);
    $approved = walletCommand($db, $gm, $approval)['wallet'];
    assertWallet($approved['coins']['silver'] === 5 && is_int($approved['countedAt'])
        && walletCommand($db, $gm, $approval)['wallet'] === $approved && !isset($view($ada)['counterfeit']),
        'An approved count reconciles physical holdings without identifying counterfeit coins.');
    refusesWallet(fn() => $write($gm, 'reject-count', ['countRequestId'=>$count['id']]), 409, 'wallet_count_unavailable',
        'An already resolved count cannot be rejected from an old panel.');

    $oldCount = $write($ada, 'request-count')['pendingCount'];
    $setOwner($boris);
    assertWallet($view($boris)['pendingCount'] === null && walletView($db, $gm, null)['pendingCounts'] === [],
        'A transfer hides the former owner’s outstanding count request.');
    refusesWallet(fn() => $write($gm, 'approve-count', ['countRequestId'=>$oldCount['id']]), 409, 'wallet_count_unavailable',
        'A stale MJ confirmation is rejected after ownership changes.');
    refusesWallet(fn() => $write($ada, 'request-count'), 404, 'wallet_not_found', 'The previous owner cannot send another request.');
    $newCount = $write($boris, 'request-count')['pendingCount'];
    assertWallet($newCount['id'] !== $oldCount['id'], 'A new owner can request a new count.');
    $setOwner($ada);

    $withdraw = walletTestCommand('withdraw', ['coins'=>['silver'=>3]]);
    assertWallet(walletTestParallel($db, $schema, [$withdraw, $withdraw]) === [200,200]
        && $view($ada)['coins']['silver'] === 2, 'Concurrent identical withdrawals debit once.');
    $withdraw = walletTestCommand('withdraw', ['coins'=>['silver'=>2]]);
    assertWallet(walletTestParallel($db, $schema, [$withdraw, [...$withdraw,'requestId'=>bin2hex(random_bytes(16))]]) === [200,409]
        && $view($gm)['actual']['silver'] === 0, 'Concurrent different withdrawals cannot jointly overdraw.');
    $setOwner($ada, 0);
    $beforeRefill = $write($gm, 'credit', ['coins'=>['gold'=>70]]);
    assertWallet($beforeRefill['actual'] === ['copper'=>100, 'silver'=>0, 'gold'=>70]
        && $view($ada)['capacity'] === ['copper'=>0, 'silver'=>0, 'gold'=>100]
        && $beforeRefill['refill'] === ['copper'=>50, 'silver'=>0, 'gold'=>0]
        && $view($ada)['refill'] === $beforeRefill['refill'],
        'A ruined character can receive 70 gold in wages and receives a 50-copper allowance per refill.');
    $refill = walletTestCommand('refill');
    $refilled = walletCommand($db, $gm, $refill)['wallet'];
    assertWallet($refilled['actual'] === ['copper'=>150, 'silver'=>0, 'gold'=>70]
        && $refilled['coins'] === $refilled['actual']
        && $refilled['countedAt'] === $approved['countedAt'],
        'Refill adds the allowance without changing the last count.');
    assertWallet(walletCommand($db, $gm, $refill)['wallet'] === $refilled, 'A retry never consumes a second allowance.');
    $anotherGm = [...$gm, 'id'=>'fiction-other-gm'];
    assertWallet($write($anotherGm, 'refill')['actual']['copper'] === 200,
        'A separate refill by a second MJ adds a second allowance.');

    $nearCapacity = $write($gm, 'credit', ['coins'=>['gold'=>29, 'silver'=>97,'copper'=>75]]);
    assertWallet($nearCapacity['coins'] === ['copper'=>275,'silver'=>97,'gold'=>99],
        'A mixed purse can be credited to within 25 copper of the cap.');
    $full = $write($gm, 'refill');
    assertWallet($full['actual'] === ['copper'=>300,'silver'=>97,'gold'=>99]
        && $full['actual'] === $full['coins'] && $write($gm, 'refill') === $full,
        'An allowance is truncated to 25 copper of physical space, and further refills at capacity add nothing.');
    refusesWallet(fn() => $write($gm, 'credit', ['coins'=>['copper'=>1]]), 409, 'wallet_capacity_exceeded',
        'One copper above the mixed 100-gold cap is rejected.');

    $write($gm, 'steal', ['coins'=>['gold'=>70, 'copper'=>25]]);
    $knownFull = $view($ada);
    $refilledAfterTheft = $write($gm, 'refill');
    assertWallet($refilledAfterTheft['actual'] === ['copper'=>325,'silver'=>97,'gold'=>29] && $view($ada) === $knownFull,
        'A secret theft from a visibly full wallet receives one physical allowance without showing changes to the player.');

    $beforeDeposit = $view($gm);
    refusesWallet(fn() => $write($ada, 'request-deposit', ['coins'=>[]]), 422, 'invalid_wallet_request',
        'A zero deposit cannot enter the queue.');
    refusesWallet(fn() => $write($ada, 'request-deposit', ['coins'=>['gold'=>100,'copper'=>1]]), 422, 'invalid_wallet_request',
        'A deposit cannot individually exceed the common cap.');
    refusesWallet(fn() => $write($gm, 'request-deposit', ['coins'=>['gold'=>1]]), 404, 'wallet_not_found',
        'Only the current player can submit a deposit.');
    $count = $write($ada, 'request-count')['pendingCount'];
    usleep(3000);
    $requested = walletTestCommand('request-deposit', ['coins'=>['gold'=>100]]);
    $withDeposit = walletCommand($db, $ada, $requested)['wallet'];
    $deposit = $withDeposit['pendingDeposit'];
    $queue = walletView($db, $gm, null);
    assertWallet($view($gm)['actual'] === $beforeDeposit['actual'] && $withDeposit['coins'] === $beforeDeposit['coins']
        && $withDeposit['lastDeposit'] === null && $withDeposit['pendingCount'] === $count && $deposit['coins']['gold'] === 100,
        'The request accepts the absolute cap without revealing physical headroom or changing either balance.');
    assertWallet($queue['pendingCounts'][0]['id'] === $count['id']
        && $queue['pendingDeposits'] === [['characterId'=>'ada','characterName'=>'Ada', ...$deposit]]
        && array_keys($deposit) === ['id','requestedAt','coins'],
        'Both independent queues omit the internal account ID.');
    assertWallet(walletCommand($db, $ada, $requested)['wallet']['pendingDeposit'] === $deposit,
        'Replaying a submitted deposit returns the same request.');
    refusesWallet(fn() => $write($ada, 'request-deposit', ['coins'=>['silver'=>1]]), 409, 'wallet_deposit_pending',
        'A different request cannot replace a pending deposit.');
    $decision = ['depositRequestId'=>$deposit['id']];
    refusesWallet(fn() => $write($ada, 'approve-deposit', $decision), 403, 'wallet_mj_only',
        'The requester cannot approve their own deposit.');
    refusesWallet(fn() => $write($gm, 'approve-deposit', $decision), 409, 'wallet_capacity_exceeded',
        'Approval independently checks capacity without consuming the request.');
    assertWallet($view($gm)['actual'] === $beforeDeposit['actual'] && $view($ada)['pendingDeposit'] === $deposit,
        'A failed approval is atomic and still leaves the deposit pending.');
    $write($gm, 'reject-count', ['countRequestId'=>$count['id']]);
    $indexedTime = $db->query("SELECT pending_requested_at FROM character_wallets WHERE character_key = 'character:ada'")->fetchColumn();
    assertWallet((int) $indexedTime === $deposit['requestedAt'], 'Resolving the earlier count retains the deposit in the shared queue index.');
    $rejectedDeposit = $write($gm, 'reject-deposit', $decision);
    assertWallet($rejectedDeposit['pendingDeposit'] === null && $rejectedDeposit['lastDeposit']['status'] === 'rejected'
        && $rejectedDeposit['lastDeposit'] === $view($ada)['lastDeposit'] && $rejectedDeposit['actual'] === $beforeDeposit['actual']
        && !array_key_exists('accountId', $rejectedDeposit['lastDeposit']), 'Rejection records only a private decision without adding coins.');
    refusesWallet(fn() => $write($gm, 'approve-deposit', $decision), 409, 'wallet_deposit_unavailable',
        'An old deposit cannot be approved after rejection.');

    $coins = ['copper'=>4,'silver'=>3,'gold'=>2];
    $deposit = $write($ada, 'request-deposit', ['coins'=>$coins])['pendingDeposit'];
    $approval = walletTestCommand('approve-deposit', ['depositRequestId'=>$deposit['id']]);
    $deposited = walletCommand($db, $gm, $approval)['wallet'];
    assertWallet($deposited['actual'] === ['copper'=>329,'silver'=>100,'gold'=>31]
        && $deposited['coins'] === ['copper'=>304,'silver'=>100,'gold'=>101]
        && $deposited['lastDeposit']['coins'] === $coins && $deposited['lastDeposit']['status'] === 'approved'
        && $deposited['countedAt'] === $beforeDeposit['countedAt'] && $deposited['pendingDeposit'] === null
        && walletCommand($db, $gm, $approval)['wallet'] === $deposited,
        'Approval adds exactly the requested coins to both balances once and preserves the count.');

    $deposit = $write($ada, 'request-deposit', ['coins'=>['copper'=>1]])['pendingDeposit'];
    $approval = walletTestCommand('approve-deposit', ['depositRequestId'=>$deposit['id']]);
    $refusal = walletTestCommand('reject-deposit', ['depositRequestId'=>$deposit['id']]);
    assertWallet(walletTestParallel($db, $schema, [$approval,$refusal], 'gm') === [200,409]
        && $view($ada)['pendingDeposit'] === null
        && $view($gm)['actual']['copper'] === 329 + ($view($ada)['lastDeposit']['status'] === 'approved' ? 1 : 0),
        'Concurrent approve and reject can resolve a deposit only once.');

    $outdated = $write($ada, 'request-deposit', ['coins'=>['silver'=>2]])['pendingDeposit'];
    $setOwner($boris, 0);
    assertWallet($view($boris)['pendingDeposit'] === null && $view($boris)['lastDeposit'] === null
        && walletView($db, $gm, null)['pendingDeposits'] === [], 'Reassignment conceals the previous owner’s deposit events.');
    refusesWallet(fn() => $write($gm, 'approve-deposit', ['depositRequestId'=>$outdated['id']]), 409, 'wallet_deposit_unavailable',
        'Reassignment makes a pending deposit unapprovable.');
    assertWallet($write($boris, 'request-deposit', ['coins'=>['silver'=>1]])['pendingDeposit']['id'] !== $outdated['id'],
        'The new owner can submit their own deposit immediately.');
    $db->exec('ALTER TABLE application_domains ADD schema_version INT NOT NULL DEFAULT 1, ADD revision BIGINT NOT NULL DEFAULT 1, '
        . 'ADD updated_by_account_id VARCHAR(128), ADD updated_at DATETIME(3) DEFAULT CURRENT_TIMESTAMP(3)');
    $db->exec('CREATE TABLE application_domain_history (domain_key VARCHAR(192),domain_revision BIGINT,global_revision BIGINT,'
        . 'operation VARCHAR(10),payload JSON,changed_by_account_id VARCHAR(128)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domain_changes (global_revision BIGINT,domain_key VARCHAR(192),'
        . 'domain_revision BIGINT,operation VARCHAR(10)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domain_clock (singleton_id INT PRIMARY KEY,global_revision BIGINT,state_schema_version INT,'
        . 'domain_schema_version INT,legacy_revision BIGINT NULL,initialized_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec('INSERT INTO application_domain_clock VALUES (1,1,22,1,NULL,CURRENT_TIMESTAMP(3))');
    $reassign = static function (array $owner) use ($db, $gm): void {
        $key = 'character:ada';
        $db->beginTransaction();
        $clock = domainClockRecord($db, true);
        $current = applicationDomainRecords($db, [$key])[$key];
        $change = prepareApplicationDomainUpsert($key, [...$current['payload'], 'ownerPlayerId'=>$owner['id']], $current);
        persistDomainChangesInTransaction($db, $gm, $clock, [$change]);
        $db->commit();
    };
    $borisWallet = $view($boris);
    $reassign($ada);
    $reassign($boris);
    assertWallet($view($boris)['pendingDeposit'] === null && walletView($db, $gm, null)['pendingDeposits'] === []
        && $view($boris)['coins'] === $borisWallet['coins'],
        'The production domain write permanently clears an outstanding deposit when a character is assigned away and back.');
    refusesWallet(fn() => $write($gm, 'approve-deposit', ['depositRequestId'=>$borisWallet['pendingDeposit']['id']]), 409,
        'wallet_deposit_unavailable',
        'A stale approval cannot revive a deposit after the same account receives the character again.');
    $db->exec("DELETE FROM application_domains WHERE domain_key = 'character:ada'");
    $setOwner($boris);
    assertWallet($view($boris)['coins'] === walletZeroCoins()
        && (int) $db->query('SELECT COUNT(*) FROM character_wallet_receipts')->fetchColumn() === 0,
        'Deleting a character removes its private wallet and receipts before any reuse of the identifier.');
    echo "Local MySQL wallet integration passed.\n";
} finally {
    $db->exec('DROP DATABASE IF EXISTS `' . $schema . '`');
}
