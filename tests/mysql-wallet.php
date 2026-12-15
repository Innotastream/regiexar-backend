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
    assertWallet($paid['actual'] === $view($ada)['coins'] && $paid['actual'] === ['copper'=>0,'silver'=>50,'gold'=>0],
        'The credit normalizes 100 copper to one silver in both balances.');
    assertWallet(walletCommand($db, $gm, $payment)['wallet'] === $paid, 'Identical retries do not duplicate money.');
    refusesWallet(fn() => walletCommand($db, $gm, [...$payment,'coins'=>['silver'=>1]]), 409, 'wallet_request_conflict',
        'A request ID cannot perform a different credit for the same wallet.');
    refusesWallet(fn() => $write($gm, 'credit', ['coins'=>['gold'=>100]]), 409, 'wallet_capacity_exceeded', 'Silver and copper already held count towards the cap.');
    refusesWallet(fn() => $write($gm, 'set-counterfeit', ['coins'=>['silver'=>51]]), 422, 'invalid_wallet_request',
        'Counterfeit designation is a subset of actual holdings.');
    $write($gm, 'set-counterfeit', ['coins'=>['silver'=>5]]);
    $beforeTheft = $view($ada);
    $write($gm, 'steal', ['coins'=>['silver'=>44]]);
    assertWallet($view($ada) === $beforeTheft && $view($gm)['actual']['silver'] === 6 && $view($gm)['counterfeit']['silver'] === 5,
        'A theft removes real coins first and does not change the player snapshot.');
    refusesWallet(fn() => $write($ada, 'withdraw', ['coins'=>['silver'=>7]]), 409, 'wallet_insufficient',
        'Withdrawal cannot overdraw the secret physical balance.');
    $withdrawn = $write($ada, 'withdraw', ['coins'=>['silver'=>2]]);
    assertWallet($withdrawn['coins']['silver'] === 48 && !isset($withdrawn['actual'], $withdrawn['counterfeit'])
        && $view($gm)['actual']['silver'] === 4 && $view($gm)['counterfeit']['silver'] === 4,
        'The withdrawal consumes genuine coins first, then debits counterfeit ones where needed.');
    $write($gm, 'credit', ['coins'=>['silver'=>1]]);
    assertWallet($view($ada)['coins']['silver'] === 49 && $view($gm)['actual']['silver'] === 5,
        'A later visible credit leaves unresolved discrepancies in place.');

    $count = $write($ada, 'request-count')['pendingCount'];
    assertWallet($count === $write($ada, 'request-count')['pendingCount'] && is_int($count['requestedAt'])
        && array_keys($count) === ['id','requestedAt']
        && walletView($db, $gm, null)['pendingCounts'] === [['characterId'=>'ada', 'characterName'=>'Ada', ...$count]],
        'Only one count request is open and the MJ queue exposes only the intended data.');
    $rejected = $write($gm, 'reject-count', ['countRequestId'=>$count['id']]);
    assertWallet($rejected['pendingCount'] === null && $rejected['countedAt'] === null && $rejected['coins']['silver'] === 49,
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
    $write($gm, 'credit', ['coins'=>['copper'=>99]]);
    $write($gm, 'set-counterfeit', ['coins'=>['copper'=>1]]);
    $wrapped = $write($gm, 'credit', ['coins'=>['copper'=>1]]);
    assertWallet($wrapped['actual'] === ['copper'=>100,'silver'=>0,'gold'=>0] && $wrapped['counterfeit']['copper'] === 1,
        '99 genuine copper and one fake copper stay separate.');
    $change = $write($ada, 'withdraw', ['coins'=>['copper'=>3]]);
    assertWallet($change['coins'] === ['copper'=>97,'silver'=>0,'gold'=>0] && !isset($change['counterfeit'])
        && $view($gm)['counterfeit']['copper'] === 1, 'A small withdrawal automatically makes change and spends genuine coins first.');
    $write($ada, 'withdraw', ['coins'=>['copper'=>97]]);
    assertWallet($view($gm)['counterfeit'] === walletZeroCoins(), 'A fully withdrawn balance cannot retain counterfeit value.');
    $setOwner($ada, 0);
    $beforeRefill = $write($gm, 'credit', ['coins'=>['gold'=>70]]);
    assertWallet($beforeRefill['actual'] === ['copper'=>0, 'silver'=>0, 'gold'=>70]
        && $view($ada)['capacity'] === ['copper'=>0, 'silver'=>0, 'gold'=>100]
        && $beforeRefill['refill'] === ['copper'=>50, 'silver'=>0, 'gold'=>0]
        && $view($ada)['refill'] === $beforeRefill['refill'],
        'A ruined character can receive 70 gold in wages and receives a 50-copper allowance per refill.');
    $refill = walletTestCommand('refill');
    $refilled = walletCommand($db, $gm, $refill)['wallet'];
    assertWallet($refilled['actual'] === ['copper'=>50, 'silver'=>0, 'gold'=>70]
        && $refilled['coins'] === $refilled['actual']
        && $refilled['countedAt'] === $approved['countedAt'],
        'Refill adds the allowance without changing the last count.');
    assertWallet(walletCommand($db, $gm, $refill)['wallet'] === $refilled, 'A retry never consumes a second allowance.');
    $anotherGm = [...$gm, 'id'=>'fiction-other-gm'];
    assertWallet($write($anotherGm, 'refill')['actual'] === ['copper'=>0,'silver'=>1,'gold'=>70],
        'A separate refill by a second MJ adds a second allowance and converts accumulated copper.');

    $nearCapacity = $write($gm, 'credit', ['coins'=>['gold'=>29, 'silver'=>98,'copper'=>75]]);
    assertWallet($nearCapacity['coins'] === ['copper'=>75,'silver'=>99,'gold'=>99],
        'A mixed purse can be credited to within 25 copper of the cap.');
    $full = $write($gm, 'refill');
    assertWallet($full['actual'] === ['copper'=>0,'silver'=>0,'gold'=>100]
        && $full['actual'] === $full['coins'] && $write($gm, 'refill') === $full,
        'A truncated allowance converts 100 copper to silver and 100 silver to gold, then stops at capacity.');
    refusesWallet(fn() => $write($gm, 'credit', ['coins'=>['copper'=>1]]), 409, 'wallet_capacity_exceeded',
        'One copper above the mixed 100-gold cap is rejected.');

    $write($gm, 'steal', ['coins'=>['gold'=>70, 'copper'=>25]]);
    $knownFull = $view($ada);
    $refilledAfterTheft = $write($gm, 'refill');
    assertWallet($refilledAfterTheft['actual'] === ['copper'=>25,'silver'=>0,'gold'=>30] && $view($ada) === $knownFull,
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

    $rawCoins = ['copper'=>104,'silver'=>102,'gold'=>1];
    $coins = ['copper'=>4,'silver'=>3,'gold'=>2];
    $deposit = $write($ada, 'request-deposit', ['coins'=>$rawCoins])['pendingDeposit'];
    assertWallet($deposit['coins'] === $coins, 'An add request normalizes its denominations before entering the MJ queue.');
    $approval = walletTestCommand('approve-deposit', ['depositRequestId'=>$deposit['id']]);
    $deposited = walletCommand($db, $gm, $approval)['wallet'];
    assertWallet($deposited['actual'] === ['copper'=>29,'silver'=>3,'gold'=>32]
        && $deposited['coins'] === ['copper'=>0,'silver'=>0,'gold'=>100]
        && $view($ada)['coins'] === $deposited['coins'] && !isset($view($ada)['actual'])
        && $deposited['lastDeposit']['coins'] === $coins && $deposited['lastDeposit']['status'] === 'approved'
        && $deposited['countedAt'] === $beforeDeposit['countedAt'] && $deposited['pendingDeposit'] === null
        && walletCommand($db, $gm, $approval)['wallet'] === $deposited,
        'Approval credits the actual wallet once, caps the visible estimate and preserves the last count.');

    $deposit = $write($ada, 'request-deposit', ['coins'=>['copper'=>1]])['pendingDeposit'];
    $approval = walletTestCommand('approve-deposit', ['depositRequestId'=>$deposit['id']]);
    $refusal = walletTestCommand('reject-deposit', ['depositRequestId'=>$deposit['id']]);
    assertWallet(walletTestParallel($db, $schema, [$approval,$refusal], 'gm') === [200,409]
        && $view($ada)['pendingDeposit'] === null
        && $view($gm)['actual']['copper'] === 29 + ($view($ada)['lastDeposit']['status'] === 'approved' ? 1 : 0),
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
    $paymentState = [...walletInitialState(),'actual'=>walletCoinsForValue(10001),'coins'=>walletCoinsForValue(10001),
        'counterfeit'=>walletCoinsForValue(1),'observedMintValue'=>1,'pouch'=>walletCoinsForValue(2),'knownPouch'=>walletCoinsForValue(2),
        'pouchMint'=>walletCoinsForValue(2)];
    walletWriteState($db,'character:ada',$paymentState);
    $charge = walletTestCommand('request-payment',['coins'=>['silver'=>2,'copper'=>25]]);
    foreach ([$gm,$ada] as $actor) refusesWallet(fn()=>walletCommand($db,$actor,$charge),404,'wallet_not_found',
        'A payment request requires the player who owns the character.');
    refusesWallet(fn()=>$write($boris,'request-payment',['coins'=>walletZeroCoins()]),422,'invalid_wallet_request',
        'Zero payment is not queued.');
    refusesWallet(fn()=>$write($boris,'request-payment',['coins'=>walletCoinsForValue(10002)]),409,'wallet_insufficient',
        'Only the main purse can cover the requested payment.');
    $asked = walletCommand($db,$boris,$charge)['wallet'];
    $payment = $asked['pendingPayment'];
    $queue = walletView($db,$gm,null);
    assertWallet($asked === walletCommand($db,$boris,$charge)['wallet'] && $asked['coins'] === $paymentState['coins']
        && $queue['pendingPayments'] === [['characterId'=>'ada','characterName'=>'Ada',...$payment]]
        && !isset($payment['accountId']) && $payment['coins'] === walletCoinsForValue(225),
        'A pending payment appears once in the existing MJ queue and reserves no money.');
    refusesWallet(fn()=>$write($boris,'request-payment',['coins'=>['silver'=>1]]),409,'wallet_payment_pending',
        'A different second payment waits until the first is resolved.');
    $approval = walletTestCommand('approve-payment',['paymentRequestId'=>$payment['id'],'coins'=>['gold'=>88]]);
    foreach ([$boris,$fakeGm,$gmAsPlayer] as $wrong) refusesWallet(fn()=>walletCommand($db,$wrong,$approval),403,'wallet_mj_only',
        'Only a permanent MJ in MJ mode may approve the payment.');
    assertWallet(walletTestParallel($db,$schema,[$approval,$approval],'gm') === [200,200]
        && $view($gm)['actual'] === walletCoinsForValue(9776) && $view($gm)['counterfeit'] === $paymentState['counterfeit']
        && $view($gm)['pouch'] === $paymentState['pouch'] && $view($boris)['lastPayment']['status'] === 'approved'
        && $view($boris)['lastPayment']['coins'] === $payment['coins'] && !isset($view($boris)['pendingPayment'])
        && !isset(walletView($db,$gm,null)['pendingPayments']),
        'Approval makes change from one genuine gold once, preserving the fake copper and side pocket.');
    refusesWallet(fn()=>$write($gm,'reject-payment',['paymentRequestId'=>$payment['id']]),409,'wallet_payment_unavailable',
        'A different decision cannot resolve an approved payment a second time.');
    $write($gm,'steal',['coins'=>walletCoinsForValue(9000)]);
    $missing = $write($boris,'request-payment',['coins'=>['silver'=>20]])['pendingPayment'];
    $decision = ['paymentRequestId'=>$missing['id']];
    refusesWallet(fn()=>$write($gm,'approve-payment',$decision),409,'wallet_insufficient',
        'A hidden shortfall is not exposed on request. The MJ cannot overdraw the real purse.');
    assertWallet($view($boris)['pendingPayment'] === $missing && $view($gm)['actual'] === walletCoinsForValue(776)
        && $write($gm,'reject-payment',$decision)['lastPayment']['status'] === 'rejected'
        && $view($boris)['coins'] === walletCoinsForValue(9776), 'The rejected payment never debits either balance.');
    $stale = $write($boris,'request-payment',['coins'=>['copper'=>50]])['pendingPayment'];
    $reassign($ada);
    $reassign($boris);
    assertWallet(!isset($view($boris)['pendingPayment']) && !isset($view($boris)['lastPayment'])
        && !isset(walletView($db,$gm,null)['pendingPayments']), 'Reassignment clears pending and past payment events permanently.');
    refusesWallet(fn()=>$write($gm,'approve-payment',['paymentRequestId'=>$stale['id']]),409,'wallet_payment_unavailable',
        'An earlier payment cannot be approved after a return to the same owner.');
    $legacy = [
        ...walletInitialState(), 'actual'=>['copper'=>205,'silver'=>203,'gold'=>2],
        'coins'=>['copper'=>350,'silver'=>4,'gold'=>1], 'counterfeit'=>['copper'=>150,'silver'=>1,'gold'=>1],
        'countedAt'=>100, 'pendingDeposit'=>['id'=>'legacy-deposit','accountId'=>$boris['id'],'requestedAt'=>50,
            'coins'=>['copper'=>1000,'silver'=>99,'gold'=>0]]
    ];
    $saveLegacy = $db->prepare('UPDATE character_wallets SET payload = ?, pending_requested_at = 50 WHERE character_key = ?');
    unset($legacy['observedMintValue']);
    $saveLegacy->execute([json_encode($legacy, JSON_THROW_ON_ERROR), 'character:ada']);
    $converted = $view($gm);
    assertWallet(($converted['coinFaces'] ?? null) === 'B////////wM=' && $view($boris)['coinFaces'] === $converted['coinFaces'],
        'An old mixed wallet displays the same packed faces to its owner and the MJ.');
    assertWallet($converted['actual'] === ['copper'=>105,'silver'=>4,'gold'=>4]
        && $converted['coins'] === ['copper'=>50,'silver'=>7,'gold'=>1]
        && $converted['counterfeit'] === ['copper'=>50,'silver'=>2,'gold'=>1] && $converted['countedAt'] === 100,
        'An old mixed balance converts on read without affecting its value, counterfeit value, or last count.');
    assertWallet(walletView($db, $gm, null)['pendingDeposits'][0]['coins'] === ['copper'=>0,'silver'=>9,'gold'=>1],
        'A previously stored deposit uses the same canonical denominations in the queue.');
    $receipt = $db->prepare('INSERT INTO character_wallet_receipts (character_key, account_id, request_id, signature) VALUES (?, ?, ?, ?)');
    $oldCredit = ['copper'=>100,'silver'=>0,'gold'=>0];
    $receipt->execute(['character:ada', $gm['id'], 'old-credit',
        hash('sha256', json_encode(['credit', $oldCredit, null], JSON_THROW_ON_ERROR))]);
    $replayed = walletCommand($db, $gm, walletTestCommand('credit', ['requestId'=>'old-credit','coins'=>$oldCredit]))['wallet'];
    assertWallet($replayed === $converted, 'A receipt saved before conversion still acknowledges the original coin quantities without applying them twice.');
    $write($gm, 'credit', ['coins'=>['copper'=>1]]);
    $persisted = jsonColumn($db->query("SELECT payload FROM character_wallets WHERE character_key = 'character:ada'")->fetchColumn());
    assertWallet($persisted['observedMintValue'] === 10250 && !array_key_exists('coinFaces', $persisted),
        'The first write stores a single observation in copper, not client presentation data.');
    assertWallet($persisted['actual'] === ['copper'=>6,'silver'=>5,'gold'=>4]
        && $persisted['coins'] === ['copper'=>51,'silver'=>7,'gold'=>1]
        && $persisted['counterfeit'] === $converted['counterfeit']
        && $persisted['pendingDeposit']['coins'] === ['copper'=>0,'silver'=>9,'gold'=>1],
        'The next normal write persists previous denominations canonically without a migration.');

    assertWallet((array) walletEmergencyBalances($db, $ada) === [], 'Le PDF ne récupère pas le solde d’un autre joueur.');
    $known = ['copper'=>51,'silver'=>7,'gold'=>1];
    $expectedKnown = ['ada'=>['coins'=>$known], 'boris'=>['coins'=>walletZeroCoins()]];
    $playerRecovery = (array) walletEmergencyBalances($db, $boris);
    $gmRecovery = (array) walletEmergencyBalances($db, $gm);
    ksort($playerRecovery); ksort($gmRecovery);
    assertWallet($playerRecovery === $expectedKnown && $gmRecovery === $expectedKnown, 'Les exports récupèrent seulement la valeur connue.');
    $legacyRequest = $view($boris)['pendingDeposit'];
    $write($gm, 'reject-deposit', ['depositRequestId'=>$legacyRequest['id']]);
    $wantedBalance = ['copper'=>51,'silver'=>9,'gold'=>1];
    refusesWallet(fn() => $write($ada, 'import-balance', ['coins'=>$wantedBalance,'expectedCoins'=>$known]), 404, 'wallet_not_found',
        'La reprise de solde du PDF vérifie le propriétaire de la fiche.');
    refusesWallet(fn() => $write($boris, 'import-balance', ['coins'=>$wantedBalance,'expectedCoins'=>['gold'=>1]]), 409, 'wallet_balance_changed',
        'La reprise refuse un solde intermédiaire qui a changé.');
    $fromPdf = $write($boris, 'import-balance', ['coins'=>$wantedBalance,'expectedCoins'=>$known]);
    assertWallet($fromPdf['coins'] === $known && $fromPdf['pendingDeposit']['coins'] === ['copper'=>0,'silver'=>2,'gold'=>0],
        'Le crédit demandé dans un PDF attend la validation du MJ.');
    $decision = $write($gm, 'approve-deposit', ['depositRequestId'=>$fromPdf['pendingDeposit']['id']]);
    assertWallet($decision['coins'] === $wantedBalance && $decision['counterfeit'] === $converted['counterfeit'],
        'L’approbation applique le delta, préserve la valeur contrefaite et ne déclenche pas de comptage.');

    $reset = ['coins'=>['gold'=>0], 'expectedActual'=>$decision['actual']];
    foreach ([$boris, $gmAsPlayer, $fakeGm] as $actor) {
        refusesWallet(fn() => $write($actor, 'set-balance', $reset), 403, 'wallet_mj_only',
            'Seul le MJ en mode MJ peut définir le solde.');
        refusesWallet(fn() => $write($actor, 'refill', ['expectedActual'=>$decision['actual'], 'expectedRefill'=>$decision['refill']]),
            403, 'wallet_mj_only', 'La confirmation de recharge exige les droits du MJ.');
    }
    foreach ([['coins'=>['gold'=>0]], [...$reset,'coins'=>[]], [...$reset,'expectedActual'=>[]],
        [...$reset,'coins'=>['gold'=>100,'copper'=>1]], [...$reset,'coins'=>['gold'=>-1]],
        [...$reset,'expectedActual'=>['gold'=>101]]] as $invalid) {
        refusesWallet(fn() => $write($gm, 'set-balance', $invalid), 422, 'invalid_wallet_request',
            'Définir exige deux montants explicites compris entre 0 et 100 PO.');
    }
    $confirmation = ['expectedActual'=>$decision['actual'], 'expectedRefill'=>$decision['refill']];
    foreach ([['expectedActual'=>$decision['actual']], ['expectedRefill'=>$decision['refill']],
        [...$confirmation,'expectedRefill'=>[]], [...$confirmation,'expectedActual'=>null]] as $invalid) {
        refusesWallet(fn() => $write($gm, 'refill', $invalid), 422, 'invalid_wallet_request',
            'La confirmation partielle ou vide ne doit jamais provoquer une recharge.');
    }
    assertWallet($view($gm) === $decision, 'Aucune des saisies refusées ne change le solde.');
    $blank = $write($gm, 'set-balance', $reset);
    assertWallet($blank['actual'] === walletZeroCoins() && $blank['coins'] === walletZeroCoins()
        && $blank['counterfeit'] === walletZeroCoins() && $blank['countedAt'] === 100,
        'Le MJ peut vider une bourse ancienne dont le solde connu était inférieur au solde réel.');
    $set = walletTestCommand('set-balance', ['coins'=>['silver'=>825,'copper'=>175], 'expectedActual'=>['gold'=>0]]);
    $funded = walletCommand($db, $gm, $set)['wallet'];
    assertWallet($funded['actual'] === ['copper'=>75,'silver'=>26,'gold'=>8] && $funded['coins'] === $funded['actual'],
        'La définition du solde convertit automatiquement or, argent et cuivre.');
    $write($gm, 'set-counterfeit', ['coins'=>['gold'=>1]]);
    $knownBefore = $view($boris);
    $afterTheft = $write($gm, 'steal', ['coins'=>['gold'=>2]]);
    refusesWallet(fn() => $write($gm, 'set-balance', ['coins'=>['gold'=>3],'expectedActual'=>$funded['actual']]),
        409, 'wallet_balance_changed', 'Un vol intermédiaire rend le formulaire de solde obsolète.');
    assertWallet(walletCommand($db, $gm, $set)['wallet'] === $afterTheft && $view($boris) === $knownBefore,
        'Une répétition tardive ne rejoue pas le crédit et ne révèle pas le vol.');
    refusesWallet(fn() => walletCommand($db, $gm, [...$set,'expectedActual'=>$afterTheft['actual']]),
        409, 'wallet_request_conflict', 'La garde du solde est incluse dans le reçu.');
    $adjusted = $write($gm, 'set-balance', ['coins'=>['silver'=>90],'expectedActual'=>$afterTheft['actual']]);
    $ownerView = $view($boris);
    assertWallet($adjusted['actual'] === ['copper'=>0,'silver'=>90,'gold'=>0] && $adjusted['counterfeit'] === $adjusted['actual']
        && $ownerView['coins'] === ['copper'=>0,'silver'=>90,'gold'=>2] && $ownerView['countedAt'] === 100
        && !isset($ownerView['actual'], $ownerView['counterfeit']), 'Le retrait conserve l’écart secret et limite les fausses pièces.');

    $setOwner($boris, 5);
    $confirmation = ['expectedActual'=>$adjusted['actual'], 'expectedRefill'=>$view($gm)['refill']];
    $setOwner($boris, 4);
    refusesWallet(fn() => $write($gm, 'refill', $confirmation), 409, 'wallet_balance_changed',
        'Changer le niveau de fortune exige une nouvelle confirmation.');
    $setOwner($boris, 5);
    $confirmed = walletTestCommand('refill', $confirmation);
    assertWallet(walletTestParallel($db, $schema, [$confirmed, $confirmed], 'gm') === [200,200]
        && $view($gm)['actual'] === ['copper'=>0,'silver'=>100,'gold'=>99] && $view($boris)['coins'] === XAR_WALLET_CAPACITY,
        'Une confirmation en double accepte l’allocation brute et limite la recharge à la place disponible.');
    refusesWallet(fn() => $write($gm, 'refill', $confirmation), 409, 'wallet_balance_changed',
        'La recharge est refusée quand le solde a changé.');
    $write($gm, 'set-balance', ['expectedActual'=>XAR_WALLET_CAPACITY,'coins'=>['gold'=>10]]);
    $setOwner($boris, 4);
    assertWallet(walletCommand($db, $gm, $confirmed)['wallet']['actual'] === ['copper'=>0,'silver'=>100,'gold'=>9],
        'Une réponse perdue ne provoque aucune seconde recharge, même après un changement de fortune et de solde.');
    refusesWallet(fn() => walletCommand($db, $gm, [...$confirmed, 'expectedRefill'=>['gold'=>30]]),
        409, 'wallet_request_conflict', 'L’allocation confirmée fait partie du reçu.');
    $first = walletTestCommand('set-balance', ['coins'=>['gold'=>20], 'expectedActual'=>['gold'=>10]]);
    $second = walletTestCommand('refill', ['expectedActual'=>['gold'=>10], 'expectedRefill'=>['gold'=>30]]);
    assertWallet(walletTestParallel($db, $schema, [$first, $second], 'gm') === [200,409]
        && in_array(walletCoinValue($view($gm)['actual']), [200000, 400000], true), 'Deux actions MJ concurrentes sur le même solde ne s’écrasent pas.');

    $initial = [...walletInitialState(), 'actual'=>walletCoinsForValue(100000), 'coins'=>walletCoinsForValue(100000),
        'counterfeit'=>walletCoinsForValue(60000)];
    unset($initial['observedMintValue']);
    $saveLegacy->execute([json_encode($initial, JSON_THROW_ON_ERROR), 'character:ada']);
    $visible = $view($boris);
    $theft = walletTestCommand('steal', ['coins'=>['gold'=>8]]);
    $stolen = walletCommand($db, $gm, $theft)['wallet'];
    assertWallet($visible['coinFaces'] === 'PwA=' && $stolen['actual']['gold'] === 2 && $stolen['counterfeit']['gold'] === 2
        && $stolen['coinFaces'] === $visible['coinFaces'] && $view($boris) === $visible
        && walletCommand($db, $gm, $theft)['wallet'] === $stolen, 'A first theft of fakes from a legacy wallet leaves its player response unchanged.');
    $stored = jsonColumn($db->query("SELECT payload FROM character_wallets WHERE character_key = 'character:ada'")->fetchColumn());
    assertWallet($stored['observedMintValue'] === 60000 && !array_key_exists('observedMintValue', $stolen)
        && !array_intersect(['observedMintValue','actual','counterfeit'], array_keys($visible)),
        'Only the private JSON carries the remembered face value.');
    refusesWallet(fn() => $write($boris, 'set-counterfeit', ['coins'=>['gold'=>0]]), 403, 'wallet_mj_only',
        'The owner cannot change the observed counterfeits.');
    refusesWallet(fn() => $view($ada), 404, 'wallet_not_found', 'Other players cannot inspect the visible portraits.');
    $request = $write($boris, 'request-count', ['observedMintValue'=>0, 'coinFaces'=>'AA==']);
    $write($gm, 'reject-count', ['countRequestId'=>$request['pendingCount']['id']]);
    assertWallet($request['coinFaces'] === $visible['coinFaces'] && $view($boris) === $visible,
        'A request, a refusal and client-supplied fields cannot reveal the theft or change appearances.');
    $request = $write($boris, 'request-count');
    $accepted = $write($gm, 'approve-count', ['countRequestId'=>$request['pendingCount']['id']]);
    assertWallet($accepted['coinFaces'] === 'Aw==' && $view($boris)['coinFaces'] === 'Aw=='
        && $view($boris)['coins']['gold'] === 2, 'The MJ-approved count reconciles both hidden coins and portraits.');
    $import = $write($boris, 'import-balance', ['coins'=>['gold'=>1], 'expectedCoins'=>['gold'=>2]]);
    $credit = $write($gm, 'credit', ['coins'=>['gold'=>3]]);
    assertWallet($import['coinFaces'] === 'AQ==' && $credit['coinFaces'] === 'AQ==' && $credit['actual']['gold'] === 4,
        'The emergency import caps the observation before subsequent credits.');
    $write($gm, 'set-counterfeit', ['coins'=>['gold'=>0]]);
    assertWallet(!array_key_exists('coinFaces', $view($gm)) && !array_key_exists('coinFaces', $view($boris)),
        'No bitmap is sent for a genuine wallet.');

    $setOwner($ada, 5);
    $write($gm, 'set-balance', ['coins'=>['gold'=>4,'silver'=>2,'copper'=>2], 'expectedActual'=>$view($gm)['actual']]);
    $write($gm, 'set-counterfeit', ['coins'=>['gold'=>1,'silver'=>1,'copper'=>1]]);
    $selection = static function (string $metal, int $ordinal) use ($view, $ada): array {
        $snapshot = $view($ada);
        return ['metal'=>$metal, 'ordinal'=>$ordinal, 'expectedCoins'=>$snapshot['coins'], 'expectedFaces'=>$snapshot['coinFaces'] ?? ''];
    };
    $gold = $selection('gold', 0);
    $inspect = walletTestCommand('inspect-coin', $gold);
    $db->exec('START TRANSACTION READ ONLY');
    try {
        assertWallet(walletCommand($db, $ada, $inspect) === ['available'=>true]
            && walletCommand($db, $ada, [...$inspect, 'ordinal'=>1]) === ['available'=>true]
            && $db->inTransaction(), 'Inspection reads both strikes without writing a receipt or starting a transaction.');
    } finally {
        $db->rollBack();
    }
    foreach ([$gm, $boris, $gmAsPlayer] as $actor) {
        refusesWallet(fn() => walletCommand($db, $actor, $inspect), 404, 'wallet_not_found',
            'Only the current player owner can check a selected coin.');
        refusesWallet(fn() => $write($actor, 'isolate-coin', $gold), 404, 'wallet_not_found',
            'Only the current player owner can select a coin.');
    }
    foreach ([['metal'=>'platinum'], ['ordinal'=>-1], ['ordinal'=>'0'], ['ordinal'=>100], ['metal'=>'copper','ordinal'=>198],
        ['expectedFaces'=>null], ['expectedFaces'=>str_repeat('A', 85)], ['expectedCoins'=>['gold'=>4]]] as $invalid) {
        refusesWallet(fn() => walletCommand($db, $ada, [...$inspect, ...$invalid]), 422, 'invalid_wallet_request',
            'Inspection requires a complete coin selection.');
        refusesWallet(fn() => $write($ada, 'discard-coin', [...$gold, ...$invalid]), 422, 'invalid_wallet_request',
            'Incomplete and malformed selection data cannot discard a coin.');
    }
    foreach ([['ordinal'=>4], ['expectedFaces'=>''], ['expectedCoins'=>walletZeroCoins()]] as $stale) {
        assertWallet(walletCommand($db, $ada, [...$inspect, ...$stale]) === ['available'=>false],
            'No reason, balance or replacement engraving is sent for a stale selection.');
        refusesWallet(fn() => $write($ada, 'discard-coin', [...$gold, ...$stale]), 409, 'wallet_balance_changed',
            'The selected coin must match the visible denomination and current strike.');
    }
    $isolate = walletTestCommand('isolate-coin', [...$gold,'pouchMint'=>walletZeroCoins(),'counterfeit'=>walletZeroCoins()]);
    assertWallet(walletTestParallel($db, $schema, [$isolate,$isolate]) === [200,200],
        'Concurrent retries of a single selection succeed once.');
    $pocketed = $view($ada);
    $gmPocket = $view($gm);
    $oneGold = ['copper'=>0,'silver'=>0,'gold'=>1];
    assertWallet($pocketed['coins'] === ['copper'=>2,'silver'=>2,'gold'=>3] && $pocketed['pouch'] === $oneGold
        && $pocketed['pouch'] === $gmPocket['pouch'] && $gmPocket['pouchCounterfeit'] === $oneGold
        && $gmPocket['counterfeit'] === ['copper'=>1,'silver'=>1,'gold'=>0]
        && !array_intersect(['pouchMint','pouchCounterfeit','observedMintValue','counterfeit','actual'], array_keys($pocketed)),
        'The two visible counters are separate and only the MJ knows the actual counterfeit value.');
    foreach ([['ordinal'=>1], ['metal'=>'copper'], ['expectedFaces'=>''], ['expectedCoins'=>walletZeroCoins()],
        ['action'=>'discard-coin']] as $changed) {
        refusesWallet(fn() => walletCommand($db, $ada, [...$isolate, ...$changed]), 409, 'wallet_request_conflict',
            'A receipt binds the entire coin selection.');
    }
    $setOwner($boris);
    refusesWallet(fn() => walletCommand($db, $ada, $inspect), 404, 'wallet_not_found',
        'Each inspection rechecks ownership even on a retry.');
    refusesWallet(fn() => walletCommand($db, $ada, $isolate), 404, 'wallet_not_found',
        'A former owner cannot replay a valid pocket receipt.');
    $setOwner($ada, 5);
    refusesWallet(fn() => $write($ada, 'discard-coin', $gold), 409, 'wallet_balance_changed',
        'A separate form cannot spend the selected item twice.');
    refusesWallet(fn() => $write($ada, 'isolate-coin', $selection('silver', 1)), 409, 'wallet_coin_genuine',
        'An authentic silver coin cannot enter the suspicious pouch.');
    assertWallet($view($gm) === $gmPocket, 'Refusing a genuine coin does not change either compartment.');
    $discard = walletTestCommand('discard-coin', $selection('silver', 1));
    $discarded = walletCommand($db, $ada, $discard)['wallet'];
    assertWallet(walletCommand($db, $ada, $discard)['wallet'] === $discarded && $discarded['pouch'] === $oneGold
        && $discarded['coins']['silver'] === 1 && $view($gm)['counterfeit'] === $gmPocket['counterfeit'],
        'Discarding a genuine silver coin does not consume a counterfeit or increase either pocket.');
    $copper = $selection('copper', 0);
    assertWallet(walletTestParallel($db, $schema, [walletTestCommand('isolate-coin', $copper), walletTestCommand('isolate-coin', $copper)]) === [200,409],
        'Two distinct commands cannot isolate the same coin.');
    $pocket = ['copper'=>1,'silver'=>0,'gold'=>1];
    // The 4.5.9 and 4.6.0 UIs both send the original wallet body without pouch fields.
    $prior = $view($gm);
    $oldCredit = walletTestCommand('credit', ['coins'=>['silver'=>1]]);
    $credited = walletCommand($db, $gm, $oldCredit)['wallet'];
    $withdrawn = $write($ada, 'withdraw', ['coins'=>['silver'=>1]]);
    assertWallet($credited['actual']['silver'] === $prior['actual']['silver'] + 1
        && $withdrawn['coins'] === $prior['coins'] && $withdrawn['pouch'] === $pocket
        && walletCommand($db, $gm, $oldCredit)['wallet'] === $prior,
        'Legacy credit, withdrawal and lost-response retry keep reserved coins and counterfeits intact.');
    refusesWallet(fn() => $write($gm, 'refill'), 409, 'wallet_balance_changed',
        'A legacy recharge that does not know about the occupied pouch cannot fill it twice.');
    assertWallet($view($gm) === $prior, 'Refusal of a legacy recharge leaves the entire state intact.');
    $beforeTheft = $view($ada);
    $write($gm, 'steal', ['coins'=>$view($gm)['actual']]);
    assertWallet($view($ada) === $beforeTheft && $view($gm)['pouch'] === $pocket
        && $view($gm)['pouchCounterfeit'] === $pocket, 'A secret theft cannot silently take isolated coins.');
    refusesWallet(fn() => $write($ada, 'isolate-coin', $selection('gold', 0)), 409, 'wallet_balance_changed',
        'A stale visible coin cannot create money after theft.');
    $count = $write($ada, 'request-count')['pendingCount'];
    $counted = $write($gm, 'approve-count', ['countRequestId'=>$count['id']]);
    assertWallet($counted['coins'] === walletZeroCoins() && $counted['pouch'] === $pocket
        && (array) walletEmergencyBalances($db, $ada) === ['ada'=>['coins'=>walletZeroCoins()]],
        'Counting and emergency export only affect spendable coins.');
    $tooMuch = ['coins'=>['gold'=>99],'expectedCoins'=>walletZeroCoins(),'expectedActual'=>walletZeroCoins()];
    foreach ([[$gm,'credit'],[$gm,'set-balance'],[$ada,'request-deposit'],[$ada,'import-balance'],[$gm,'import-balance']] as [$actor,$action]) {
        refusesWallet(fn() => $write($actor, $action, $tooMuch), 409, 'wallet_capacity_exceeded',
            'The side pouch reserves space in every balance and deposit path.');
    }
    $deposit = $write($ada, 'request-deposit', ['coins'=>['gold'=>1]])['pendingDeposit'];
    $confirmation = ['expectedActual'=>walletZeroCoins(),'expectedRefill'=>XAR_WALLET_CAPACITY];
    refusesWallet(fn() => $write($gm, 'refill', $confirmation), 409, 'wallet_balance_changed',
        'A refill preview without a nonempty pouch is outdated.');
    refusesWallet(fn() => $write($gm, 'refill', ['expectedPouch'=>$pocket]), 422, 'invalid_wallet_request',
        'A pouch alone is not a refill confirmation.');
    $full = $write($gm, 'refill', [...$confirmation, 'expectedPouch'=>$pocket]);
    assertWallet($full['actual'] === ['copper'=>99,'silver'=>99,'gold'=>98]
        && walletCoinValue($full['actual']) + walletCoinValue($full['pouch']) === 1000000,
        'A confirmed refill fills only the space remaining outside the pocket.');
    refusesWallet(fn() => $write($gm, 'approve-deposit', ['depositRequestId'=>$deposit['id']]), 409, 'wallet_capacity_exceeded',
        'Approval rechecks the combined capacity.');
    $write($gm, 'reject-deposit', ['depositRequestId'=>$deposit['id']]);
    $debit = walletTestCommand('debit-pouch', ['expectedPouch'=>$pocket,'coins'=>['copper'=>1]]);
    foreach ([$ada, $gmAsPlayer, $fakeGm] as $actor) {
        refusesWallet(fn() => walletCommand($db, $actor, $debit), 403, 'wallet_mj_only',
            'Only an effective and permanent MJ can debit the pouch.');
    }
    foreach ([['coins'=>[]],['coins'=>['gold'=>-1]],['expectedPouch'=>['copper'=>1]],['expectedPouch'=>null]] as $invalid) {
        refusesWallet(fn() => walletCommand($db, $gm, [...$debit, ...$invalid]), 422, 'invalid_wallet_request',
            'An explicit quantity and all three previous amounts are required.');
    }
    refusesWallet(fn() => walletCommand($db, $gm, [...$debit, 'coins'=>['copper'=>1,'silver'=>1]]), 409, 'wallet_insufficient',
        'No implicit change from gold to silver and no partial debit.');
    assertWallet($view($gm)['pouch'] === $pocket, 'The failed mixed debit is atomic.');
    $afterDebit = walletCommand($db, $gm, $debit)['wallet'];
    assertWallet(walletCommand($db, $gm, $debit)['wallet'] === $afterDebit && $afterDebit['pouch'] === $oneGold
        && $afterDebit['pouchCounterfeit'] === $oneGold && $afterDebit['actual'] === $full['actual']
        && $afterDebit['coins'] === $full['coins'], 'The MJ debits only physical pocket contents, once.');
    refusesWallet(fn() => walletCommand($db, $gm, [...$debit, 'expectedPouch'=>$oneGold]), 409, 'wallet_request_conflict',
        'The pocket snapshot is part of the debit receipt.');
    refusesWallet(fn() => $write($gm, 'refill', ['expectedActual'=>$full['actual'],'expectedRefill'=>XAR_WALLET_CAPACITY,'expectedPouch'=>$pocket]),
        409, 'wallet_balance_changed', 'A concurrent pocket debit invalidates the available space shown in the refill preview.');
    $last = ['expectedPouch'=>$oneGold,'coins'=>['gold'=>1]];
    assertWallet(walletTestParallel($db, $schema, [walletTestCommand('debit-pouch', $last), walletTestCommand('debit-pouch', $last)], 'gm') === [200,409]
        && !array_key_exists('pouch', $view($ada)) && !array_key_exists('pouchCounterfeit', $view($gm))
        && $view($ada)['coins'] === $full['coins'], 'Two MJ actions on the final pocket coin cannot debit the purse.');
    assertWallet(walletCommand($db, $ada, $isolate)['wallet'] === $view($ada) && !isset($view($ada)['pouch']),
        'A late retry cannot restore a pocket coin already removed by the MJ.');

    // The GM sorts the real purse, even when the owner last saw a different amount.
    $write($gm, 'set-balance', ['coins'=>['gold'=>8, 'silver'=>6], 'expectedActual'=>$view($gm)['actual']]);
    $write($gm, 'set-counterfeit', ['coins'=>['gold'=>2, 'silver'=>3, 'copper'=>1]]);
    $count = $write($ada, 'request-count')['pendingCount'];
    $shown = $view($ada);
    $real = $write($gm, 'steal', ['coins'=>['gold'=>3]]);
    $transfer = static fn(array $source, array $coins): array => walletTestCommand('isolate-counterfeit', [
        'coins'=>$coins, 'expectedActual'=>$source['actual'], 'expectedCounterfeit'=>$source['counterfeit'],
        'expectedPouch'=>$source['pouch'] ?? walletZeroCoins(),
    ]);
    $amount = ['copper'=>1, 'silver'=>2, 'gold'=>1];
    $oneCopper = ['copper'=>1, 'silver'=>0, 'gold'=>0];
    $oneSilver = ['copper'=>0, 'silver'=>1, 'gold'=>0];
    $sort = $transfer($real, $oneCopper);
    assertWallet($shown === $view($ada) && $real['actual'] === ['copper'=>100, 'silver'=>5, 'gold'=>5],
        'A fake copper alongside 99 genuine copper remains a separate physical denomination.');
    foreach ([$ada, $boris, $gmAsPlayer, $fakeGm] as $actor) {
        refusesWallet(fn() => walletCommand($db, $actor, $sort), 403, 'wallet_mj_only',
            'Only an effective and permanent MJ can sort the physical purse.');
    }
    foreach ([['coins'=>walletZeroCoins()], ['coins'=>['silver'=>1]], ['coins'=>[...$amount,'silver'=>-1]],
        ['coins'=>$amount], ['coins'=>[...$oneGold,'gold'=>2]],
        ['coins'=>[...$amount,'gold'=>0.5]], ['requestId'=>'short'], ['expectedPouch'=>null],
        ['expectedCounterfeit'=>['gold'=>2]], ['expectedActual'=>[]]] as $invalid) {
        refusesWallet(fn() => walletCommand($db, $gm, [...$sort, ...$invalid]), 422, 'invalid_wallet_request',
            'The inspected coin must be unique, with a receipt ID and all three snapshots.');
    }
    $changedSnapshots = [['expectedActual'=>walletCanonicalCoins($real['actual'])],
        ['expectedCounterfeit'=>walletZeroCoins()], ['expectedPouch'=>$oneGold]];
    foreach ($changedSnapshots as $changed) {
        refusesWallet(fn() => walletCommand($db, $gm, [...$sort, ...$changed]), 409, 'wallet_balance_changed',
            'The physical quantities of each metal must still match, even at equal total value.');
    }
    assertWallet($view($gm) === $real && $view($ada) === $shown, 'An invalid selection moves nothing at all.');
    assertWallet(walletTestParallel($db, $schema, [$sort, $sort], 'gm') === [200,200],
        'A double submission of the same MJ transfer has a single effect.');
    assertWallet($view($gm)['pouch'] === $oneCopper, 'Only the inspected copper moved.');
    refusesWallet(fn() => walletCommand($db, $gm, $transfer($view($gm), $oneCopper)),
        409, 'wallet_coin_genuine', 'Neither genuine copper nor a counterfeit of another metal can substitute for this coin.');
    foreach ([$oneSilver, $oneSilver, $oneGold] as $coin) walletCommand($db, $gm, $transfer($view($gm), $coin));
    $sorted = $view($gm);
    $known = $view($ada);
    assertWallet($sorted['actual'] === ['copper'=>99, 'silver'=>3, 'gold'=>4]
        && $sorted['counterfeit'] === ['copper'=>0, 'silver'=>1, 'gold'=>1]
        && $sorted['pouch'] === $amount && $sorted['pouchCounterfeit'] === $amount
        && walletReadState($db, 'character:ada')['pouchMint'] === ['copper'=>1, 'silver'=>200, 'gold'=>10000]
        && $known['coins'] === ['copper'=>99, 'silver'=>3, 'gold'=>7] && $known['pouch'] === $amount
        && $known['coinFaces'] === walletCoinFaces($known['coins'], 10100)
        && $known['countedAt'] === $shown['countedAt'] && $known['pendingCount'] === $count
        && !array_intersect(['actual','counterfeit','observedMintValue','pouchCounterfeit','pouchMint'], array_keys($known)),
        'Both purses reflect the same delta, without revealing the theft or approving a count.');
    foreach ([...$changedSnapshots, ['coins'=>$oneGold]] as $changed) {
        refusesWallet(fn() => walletCommand($db, $gm, [...$sort, ...$changed]), 409, 'wallet_request_conflict',
            'The receipt binds quantities and all physical snapshots.');
    }
    $sorted = walletCommand($db, $gm, $transfer($sorted, $oneSilver))['wallet'];
    $remaining = $transfer($sorted, $oneGold);
    $duplicate = $transfer($sorted, $oneGold);
    assertWallet(walletTestParallel($db, $schema, [$remaining, $duplicate], 'gm') === [200,409]
        && $view($gm)['pouch'] === $real['counterfeit'] && $view($gm)['counterfeit'] === walletZeroCoins()
        && !isset($view($ada)['coinFaces']), 'Only one MJ can move the same remaining fake.');
    $write($gm, 'approve-count', ['countRequestId'=>$count['id']]);
    assertWallet($view($ada)['coins'] === $view($gm)['actual'], 'The owner can still reconcile the purse after sorting.');
    $write($gm, 'debit-pouch', ['expectedPouch'=>$real['counterfeit'], 'coins'=>$real['counterfeit']]);
    assertWallet(walletCommand($db, $gm, $sort)['wallet'] === $view($gm) && !isset($view($ada)['pouch']),
        'A late reply cannot restore counterfeits already removed from the pouch.');

    $setOwner(['id'=>'']);
    $beforeAssignment = $view($gm);
    $write($gm, 'set-balance', ['coins'=>['copper'=>10], 'expectedActual'=>$beforeAssignment['actual']]);
    assertWallet($view($gm)['actual'] === walletCoinsForValue(10) && !isset(walletEmergencyBalances($db, $gm)->ada),
        'An unassigned character can still be managed without a player-facing recovery balance.');
    $setOwner($gm);
    $asPlayer = $view($gmAsPlayer);
    $owned = walletTestCommand('inspect-coin', [
        'metal'=>'copper', 'ordinal'=>0, 'expectedCoins'=>$asPlayer['coins'], 'expectedFaces'=>$asPlayer['coinFaces'] ?? ''
    ]);
    refusesWallet(fn() => walletCommand($db, $gm, $owned), 404, 'wallet_not_found',
        'An effective MJ cannot use player inspection even on a personally owned character.');
    assertWallet(walletCommand($db, $gmAsPlayer, $owned) === ['available'=>true],
        'The same owner in player mode can inspect normally.');

    $setOwner($ada);
    $write($ada, 'request-count');
    $write($ada, 'request-deposit', ['coins'=>['copper'=>1]]);
    $queue = walletView($db, $gm, null);
    assertWallet(count($queue['pendingCounts']) === 1 && count($queue['pendingDeposits']) === 1,
        'The original wallet has both pending requests.');
    $storedBefore = walletReadState($db, 'character:ada');
    foreach ([['sheetKind'=>'notes'], ['independentClone'=>true], ['cloneSourceCharacterId'=>'origin'],
        ['cloneSourceTokenId'=>'old-token'], ['cloneSourceTokenId'=>'0']] as $marker) {
        $insert->execute(['character:ada', json_encode(['id'=>'ada', 'name'=>'Ada', 'ownerPlayerId'=>$ada['id'],
            ...$marker], JSON_THROW_ON_ERROR)]);
        foreach ([$gm, $ada] as $actor) {
            refusesWallet(fn() => $view($actor), 404, 'wallet_not_found', 'A clone or note cannot open a wallet.');
            assertWallet(!isset(walletEmergencyBalances($db, $actor)->ada), 'No clone or note in recovery balances.');
        }
        refusesWallet(fn() => walletCommand($db, $ada, $owned), 404, 'wallet_not_found',
            'A previous selection cannot inspect a clone or note.');
        refusesWallet(fn() => $write($ada, 'withdraw', ['coins'=>['copper'=>1]]), 404, 'wallet_not_found',
            'A clone or note cannot spend from an old wallet.');
        refusesWallet(fn() => $write($gm, 'credit', ['coins'=>['silver'=>1]]), 404, 'wallet_not_found',
            'The MJ cannot credit a clone or note.');
        refusesWallet(fn() => walletCommand($db, $gm, $sort), 404, 'wallet_not_found',
            'A previously valid transfer receipt cannot access a clone or note.');
        assertWallet(walletView($db, $gm, null) === ['pendingCounts'=>[], 'pendingDeposits'=>[]],
            'Requests from a clone or note are hidden from the MJ queue.');
    }
    foreach ([null, false, 0, ''] as $inactive) {
        $insert->execute(['character:ada', json_encode(['id'=>'ada', 'name'=>'Ada', 'ownerPlayerId'=>$ada['id'],
            'independentClone'=>$inactive, 'cloneSourceTokenId'=>$inactive, 'cloneSourceCharacterId'=>$inactive], JSON_THROW_ON_ERROR)]);
        assertWallet(walletReadState($db, 'character:ada') === $storedBefore && walletView($db, $gm, null) === $queue
            && $view($ada)['coins'] === walletEmergencyBalances($db, $ada)->ada['coins'],
            'Inactive clone markers preserve wallet contents and pending requests.');
    }

    $db->exec("DELETE FROM application_domains WHERE domain_key = 'character:ada'");
    $setOwner($boris);
    assertWallet($view($boris)['coins'] === walletZeroCoins()
        && (int) $db->query('SELECT COUNT(*) FROM character_wallet_receipts')->fetchColumn() === 0,
        'Deleting a character removes its private wallet and receipts before any reuse of the identifier.');
    echo "Local MySQL wallet integration passed.\n";
} finally {
    $db->exec('DROP DATABASE IF EXISTS `' . $schema . '`');
}
