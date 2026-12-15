<?php

declare(strict_types=1);

if (getenv('XAR_TEST_MYSQL_ALLOW_LOCAL') !== '1') {
    echo "MySQL purse and private table test skipped: explicit local opt-in required.\n";
    exit(0);
}
$dsn = (string) getenv('XAR_TEST_MYSQL_DSN');
if (!preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{3,4});charset=utf8mb4$/D', $dsn, $port)
    || (int)$port[1] > 65535) throw new RuntimeException('Loopback DSN required.');

require_once __DIR__ . '/../api/v1/domains.php';
require_once __DIR__ . '/../api/v1/online.php';
require_once __DIR__ . '/../api/v1/wallet.php';
require_once __DIR__ . '/../api/v1/private-table.php';

// Use the actual session lookup with the optional private cursor, without running the HTTP dispatcher.
$source = file_get_contents(__DIR__ . '/../api/v1/index.php');
foreach ([['const XAR_API_HOST', 'function sendJson('], ['function utcAfter(', 'function publicAccount('],
    ['function ensureCurrentSchema(', 'function backendReleaseState('],
    ['function deleteSession(', 'function rateBucket(']] as [$start, $end]) {
    $from = strpos($source, $start);
    $to = $from === false ? false : strpos($source, $end, $from);
    if ($from === false || $to === false) throw new RuntimeException("Missing session function $start");
    eval(substr($source, $from, $to - $from));
}

function assertPrivate(bool $condition, string $label): void
{
    if (!$condition) throw new RuntimeException($label);
    echo "PASS $label\n";
}

function refusesPrivate(callable $call, int $status, string $code): void
{
    try { $call(); }
    catch (WalletError $error) {
        assertPrivate($error->status === $status && $error->reason === $code, "Reject $status $code");
        return;
    }
    throw new RuntimeException("Expected $status $code");
}

function privateRequest(string $action, array $fields = []): array
{
    return ['action'=>$action,'requestId'=>bin2hex(random_bytes(16)), ...$fields];
}

function privateDraws(int ...$values): Closure
{
    return static function (int $low, int $high) use (&$values): int {
        $next = array_shift($values);
        if ($next === null || $next < $low || $next > $high) throw new RuntimeException("Unexpected draw $low..$high");
        return $next;
    };
}

$db = new PDO($dsn, (string)getenv('XAR_TEST_MYSQL_USER'), (string)getenv('XAR_TEST_MYSQL_PASSWORD'),
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
if (($argv[1] ?? '') === 'parallel') {
    $schema = $argv[2] ?? '';
    if (!preg_match('/^regie_theft_[a-f0-9]{16}$/D', $schema)) throw new RuntimeException('Unexpected fixture schema.');
    $db->exec("USE $schema");
    $id = $argv[3];
    if ($id === 'loot' || $id === 'loot-player') {
        $who = resolveSession($db, $argv[5], false);
        $result = walletPickpocket($db, $who, $argv[6], $argv[4],
            ['sceneId'=>'ruins_1', 'size'=>'all', ...($id === 'loot' ? ['targetTokenId'=>'g1'] : ['targetId'=>'b'])], privateDraws());
        echo walletCoinValue($result['theft']['coins']);
        exit(0);
    }
    if ($id === 'creature') {
        $who = resolveSession($db, 'first', false);
        $result = walletPickpocket($db, $who, '', $argv[4],
            ['sceneId'=>'ruins_1', 'sourceTokenId'=>'g2', 'targetTokenId'=>'g1', 'size'=>'small'], privateDraws(1,1,2,75,0,76,0));
        echo walletCoinValue($result['theft']['coins']);
        exit(0);
    }
    $who = resolveSession($db, $id === 'a' ? 'alice' : 'bob', false);
    privateTableCommand($db, $who, ['action'=>'send','requestId'=>'dm-'.$argv[4],'peerId'=>$id === 'a' ? 'bob' : 'alice',
        'peerRole'=>'player','text'=>'DM-'.$id]);
    $result = walletPickpocket($db, $who, $id, $argv[4], ['targetId'=>$id === 'a' ? 'b' : 'a','size'=>'small'],
        privateDraws(1,1,2,75,0,76,0));
    echo walletCoinValue($result['theft']['coins']);
    exit(0);
}
$schema = 'regie_theft_' . bin2hex(random_bytes(8));
$db->exec("CREATE DATABASE $schema CHARACTER SET utf8mb4");
try {
    $db->exec("USE $schema");
    $db->exec('CREATE TABLE schema_migrations(version INT PRIMARY KEY, name VARCHAR(120), checksum VARCHAR(64)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE accounts(id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, username VARCHAR(190), display_name VARCHAR(190),
        permanent_role VARCHAR(16), can_administrate TINYINT, auth_revision INT, revoked_at DATETIME(3) NULL,
        takeover_requested_at DATETIME(3) NULL, takeover_request_id BINARY(16) NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE auth_sessions(token_hash BINARY(32) PRIMARY KEY, account_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin UNIQUE,
        effective_mode VARCHAR(16), auth_revision INT, backend_version VARCHAR(40) NOT NULL,
        expires_at DATETIME(3) NOT NULL, last_seen_at DATETIME(3) NOT NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domains(domain_key VARCHAR(192) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
        payload JSON NOT NULL) ENGINE=InnoDB');
    migrateWallet($db);
    $db->exec("INSERT INTO schema_migrations VALUES(34, 'legacy', 'fixture')");
    ensureCurrentSchema($db);
    assertPrivate((int)$db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() === 35, 'The production migration upgrades schema 34.');
    ensureCurrentSchema($db);
    migratePrivateTable($db);
    assertPrivate((int)$db->query('SELECT MAX(version) FROM schema_migrations')->fetchColumn() === 35, 'Repeatable migration.');
    $account = $db->prepare('INSERT INTO accounts VALUES (?, ?, ?, ?, 0, 1, NULL, NULL, NULL)');
    $session = $db->prepare('INSERT INTO auth_sessions VALUES (?, ?, ?, 1, ?, DATE_ADD(UTC_TIMESTAMP(3), INTERVAL 10 MINUTE), UTC_TIMESTAMP(3))');
    $identities = [];
    foreach (['first'=>'gm','second'=>'gm','alice'=>'player','bob'=>'player','gone'=>'player'] as $name=>$mode) {
        $account->execute([$name,$name,ucfirst($name),$mode]);
        $session->execute([tokenHash($name),$name,$mode,XAR_BACKEND_VERSION]);
        $identities[$name] = resolveSession($db, $name, false, true);
    }
    $db->exec("UPDATE accounts SET revoked_at=UTC_TIMESTAMP(3) WHERE id='gone'");
    $gm = $identities['first'];
    $other = $identities['second'];
    $alice = $identities['alice'];
    $bob = $identities['bob'];
    $switch = static function (string $mode) use ($db): array {
        $db->prepare("UPDATE auth_sessions SET effective_mode=? WHERE account_id='second'")->execute([$mode]);
        return resolveSession($db, 'second', false, true);
    };
    $read = static fn(array $id, int $after = 0): array => privateTableInbox($db, $id, $after)['messages'];
    $cursor = static fn(string $name): array => privateTableProjection(resolveSession($db, $name, true, true));
    // Hide character rows and the entire domain schema from this connection.
    $db->exec('CREATE TEMPORARY TABLE application_domains(unavailable INT)');
    $playerPeers = privateTableContacts($db, $alice, false);
    $gmPeers = privateTableContacts($db, $gm, false);
    $db->exec('DROP TEMPORARY TABLE application_domains');
    $put = $db->prepare('INSERT INTO application_domains VALUES (?,?)');
    foreach (['a'=>'alice','b'=>'bob','gone'=>'gone','also-a'=>'alice','notes'=>'bob','clone'=>'bob','unassigned'=>''] as $id=>$owner) {
        $put->execute(['character:'.$id, json_encode(['id'=>$id,'name'=>strtoupper($id),'ownerPlayerId'=>$owner,
            'stats'=>['dexterity'=>60,'instinct'=>60], 'sheetKind'=>$id === 'notes' ? 'notes' : 'character',
            ...($id === 'clone' ? ['cloneSourceCharacterId'=>'b'] : [])], JSON_THROW_ON_ERROR)]);
    }

    $contacts = privateTableContacts($db, $alice);
    assertPrivate($playerPeers === ['contacts'=>$contacts['contacts'],'targets'=>[]],
        'Messaging looks up accounts only, even without access to character data.');
    assertPrivate($contacts['contacts'] === [
        ['id'=>'bob','name'=>'Bob','role'=>'player'],
        ['id'=>'first','name'=>'First','role'=>'gm'],
        ['id'=>'second','name'=>'Second','role'=>'gm'],
    ] && array_column($contacts['targets'],'id') === ['b'], 'Player sees active peers by name and only a valid non-owned theft target.');
    $contacts = privateTableContacts($db, $gm);
    assertPrivate($gmPeers === $contacts, 'The same lightweight lookup preserves MJ contacts.');
    assertPrivate(array_column($contacts['contacts'],'id') === ['alice','bob','second']
        && array_column($contacts['contacts'],'role') === ['player','player','gm'] && $contacts['targets'] === [],
        'The GM directory includes the other GM, excluding self and revoked accounts.');
    $send = static fn(string $peer, string $text): array => privateRequest('send',['text'=>$text,'peerId'=>$peer]);
    foreach ([[$alice,'gone'],[$gm,'second'],[$gm,'gone'],[$bob,'missing']] as [$who,$peer]) {
        refusesPrivate(fn()=>privateTableCommand($db, $who, $send($peer, 'Non')), 404, 'private_contact_missing');
    }
    foreach ([$send('', 'test'),$send('first', "  \n"),$send('first', "\u{00a0}\u{feff}"),$send('first', "test\0"),
        $send('alice', 'test'),$send('first', str_repeat('é',2001))] as $invalid) {
        refusesPrivate(fn()=>privateTableCommand($db, $alice, $invalid), 422, 'invalid_private_request');
    }
    $message = $send('first', ' Discrétion 🗝️ ');
    privateTableCommand($db, $alice, $message);
    privateTableCommand($db, $alice, $message);
    refusesPrivate(fn()=>privateTableCommand($db, $alice, [...$message,'text'=>'autre']), 409, 'private_request_conflict');
    $received = $read($gm);
    assertPrivate(count($received) === 1 && $received[0]['text'] === 'Discrétion 🗝️' && $received[0]['peerId'] === 'alice'
        && !$received[0]['read'] && !$received[0]['outgoing'] && $read($alice)[0]['outgoing']
        && $received[0]['peerRole'] === 'player' && $read($alice)[0]['peerRole'] === 'gm'
        && $read($other) === [] && $read($bob) === [], 'One confidential message, two copies, one MJ only.');
    assertPrivate($cursor('first') === ['privateCursor'=>1] && $cursor('alice') === ['privateCursor'=>1] && $cursor('second') === []
        && !isset(resolveSession($db, 'first')['private_cursor']), 'Session cursor is optional and account-specific.');
    // Legacy clients do not need even the inbox index. A client upgrade reuses the same session.
    $db->exec('CREATE TEMPORARY TABLE private_table_heads(unavailable INT)');
    foreach (['4.5.8', '4.5.9', '4.6.0'] as $oldVersion) {
        $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $oldVersion;
        assertPrivate($cursor('alice') === [] && $cursor('first') === [], "No inbox join for $oldVersion.");
    }
    $db->exec('DROP TEMPORARY TABLE private_table_heads');
    $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = '4.6.1';
    assertPrivate($cursor('alice') === ['privateCursor'=>1] && $cursor('first') === ['privateCursor'=>1]
        && count($read($alice)) === 1 && count($read($gm)) === 1,
        'The first read after upgrading picks up both retained inboxes without any message replay.');
    $mark = privateRequest('read', ['peerId'=>'alice','throughId'=>1]);
    privateTableCommand($db, $gm, $mark);
    assertPrivate($read($gm)[0]['read'], 'Mark the received message read.');
    privateTableCommand($db, $gm, $send('alice','D’accord.'));
    $clear = privateRequest('clear', ['peerId'=>'first','throughId'=>1]);
    privateTableCommand($db, $alice, $clear);
    privateTableCommand($db, $alice, $clear);
    assertPrivate(count($read($gm)) === 2 && count($read($alice)) === 1 && $read($alice)[0]['text'] === 'D’accord.'
        && !$read($alice)[0]['read'], 'Unilateral clear does not remove a later reply or either peer copy.');
    $secondary = $switch('player');
    privateTableCommand($db, $secondary, $send('first','Comme joueur.'));
    privateTableCommand($db, $gm, $send('second','Réponse au joueur.'));
    assertPrivate(count($read($secondary)) === 2 && $cursor('second') === ['privateCursor'=>2]
        && $read($switch('gm')) === [] && $cursor('second') === [], 'A replying MJ writes to the originating player role only.');
    for ($i=0; $i<81; ++$i) privateTableCommand($db, $bob, $send('second', 'B'.$i));
    $page = privateTableInbox($db, $other, 0);
    $next = privateTableInbox($db, $other, 80);
    assertPrivate(count($page['messages']) === 80 && $page['more'] && $page['cursor'] === 81 && $next['cursor'] === 81
        && count($next['messages']) === 1 && !$next['more']
        && $next['messages'][0]['text'] === 'B80' && $cursor('second') === ['privateCursor'=>81]
        && privateTableProjection($switch('player')) === ['privateCursor'=>2],
        'Pagination across the 80-message boundary cannot mix roles.');

    $claim = static fn(array $body = []): array => privateRequest('pickpocket', ['characterId'=>'a','targetId'=>'b','size'=>'small',...$body]);
    $view = static fn(array $identity, string $id): array => walletView($db, $identity, $id)['wallet'];
    $steal = static fn(array $cmd, int ...$values): array => walletPickpocket($db, $alice, $cmd['characterId'], $cmd['requestId'], $cmd, privateDraws(...$values));
    foreach ([[$gm,'b'],[$bob,'b'],[$alice,'gone'],[$alice,'notes'],[$alice,'clone'],[$alice,'unassigned'],[$alice,'also-a']] as [$who,$target]) {
        refusesPrivate(fn()=>walletCommand($db,$who,$claim(['targetId'=>$target])),404,'wallet_not_found');
    }
    foreach ([['size'=>'huge'],['targetId'=>'a'],['targetId'=>''],['requestId'=>'short']] as $fields) {
        refusesPrivate(fn()=>walletCommand($db,$alice,$claim($fields)),422,'invalid_wallet_request');
    }
    $victim = [...walletInitialState(), 'actual'=>walletCoinsForValue(10001), 'coins'=>walletCoinsForValue(10001),
        'pouch'=>walletCoinsForValue(100), 'pouchMint'=>['copper'=>0,'silver'=>100,'gold'=>0],
        'counterfeit'=>walletCoinsForValue(1), 'observedMintValue'=>1];
    unset($victim['knownPouch']);
    walletWriteState($db, 'character:b', $victim);
    $before = $view($bob, 'b');
    $inspect = privateRequest('inspect-coin', ['characterId'=>'b', 'metal'=>'copper', 'ordinal'=>0,
        'expectedCoins'=>$before['coins'], 'expectedFaces'=>$before['coinFaces']]);
    assertPrivate(walletCommand($db, $bob, $inspect) === ['available'=>true],
        'The owner can inspect a coin before the theft.');
    assertPrivate(!array_key_exists('knownPouch', $view($gm,'b')) && !array_key_exists('knownPouch', $before),
        'An accurate pocket does not require an extra balance in a recovery preview.');
    $messages = $read($bob);
    $command = $claim(['raw'=>100,'success'=>false,'coins'=>['gold'=>99]]);
    $now = (int)floor(microtime(true)*1000);
    $pause = ['id'=>bin2hex(random_bytes(16)),'startedAt'=>$now,'endsAt'=>$now + XAR_STRATEGY_BREAK_DURATION_MS];
    $put->execute(['table',json_encode(['strategyBreak'=>$pause],JSON_THROW_ON_ERROR)]);
    refusesPrivate(fn()=>$steal($command),423,'strategy_break_active');
    $db->prepare("UPDATE application_domains SET payload=? WHERE domain_key='table'")
        ->execute([json_encode(['strategyBreak'=>[...$pause, 'stoppedAt'=>$now]],JSON_THROW_ON_ERROR)]);
    $success = $steal($command, 15, 20, 2, 75, 0, 76, 0);
    assertPrivate(walletCommand($db, $bob, $inspect) === ['available'=>false]
        && walletCommand($db, $bob, [...$inspect, 'metal'=>'gold']) === ['available'=>true],
        'Inspecting again rechecks the physical coin while leaving the victim’s visible balance untouched.');
    foreach (['isolate-coin', 'discard-coin'] as $action) {
        refusesPrivate(fn()=>walletCommand($db, $bob, [...$inspect, 'action'=>$action]), 409, 'wallet_balance_changed');
    }
    $loot = walletCoinsForValue(101);
    assertPrivate($success['theft'] === ['success'=>true,'coins'=>$loot] && $success['wallet']['coins'] === $loot
        && $view($gm,'a')['counterfeit'] === $loot && $view($gm,'b')['actual'] === walletCoinsForValue(10000)
        && !isset($view($gm,'b')['pouch']) && $view($bob,'b') === $before && $read($bob) === $messages,
        'A secret success conserves counterfeits, reveals no rolls and leaves both visible counts unchanged.');
    assertPrivate(($view($gm,'b')['knownPouch'] ?? null) === $before['pouch'] && !array_key_exists('knownPouch', $view($bob,'b')),
        'Only the MJ can reconcile the recovery limit with an emptied pocket before counting.');
    foreach (['request-deposit','import-balance'] as $action) {
        refusesPrivate(fn()=>walletCommand($db,$bob,privateRequest($action, ['characterId'=>'b',
            'coins'=>XAR_WALLET_CAPACITY, 'expectedCoins'=>$before['coins']])),409,'wallet_capacity_exceeded');
    }
    assertPrivate($view($bob,'b') === $before, 'An impossible add request cannot expose missing pocket coins.');
    assertPrivate(walletCommand($db,$alice,$command) === $success, 'A lost response cannot repeat a successful theft.');
    refusesPrivate(fn()=>walletCommand($db,$alice,[...$command,'size'=>'large']),409,'wallet_request_conflict');
    refusesPrivate(fn()=>walletCommand($db,$alice,[...$command,'action'=>'withdraw','coins'=>['copper'=>1]]),409,'wallet_request_conflict');
    // Both sides hold counterfeits in both compartments. Inspect balances at the moment the alert is inserted.
    $actorState = walletReadState($db, 'character:a');
    $targetState = walletReadState($db, 'character:b');
    walletWriteState($db, 'character:a', [...$actorState,'pouch'=>walletCoinsForValue(10000),
        'knownPouch'=>walletCoinsForValue(10000),'pouchMint'=>['copper'=>0,'silver'=>0,'gold'=>10000]]);
    walletWriteState($db, 'character:b', [...$targetState,'pouch'=>walletCoinsForValue(100),
        'pouchMint'=>['copper'=>0,'silver'=>100,'gold'=>0],'counterfeit'=>walletCoinsForValue(10000)]);
    $db->exec('CREATE TABLE at_alert(message_id BIGINT, character_key VARCHAR(192), payload JSON) ENGINE=InnoDB');
    $db->exec('CREATE TRIGGER capture_test_alert BEFORE INSERT ON private_table_messages FOR EACH ROW
        INSERT INTO at_alert SELECT NEW.message_id, character_key, payload FROM character_wallets');
    $getStates = static fn(string $table): array => $db->query(
        "SELECT character_key, payload FROM $table ORDER BY character_key")->fetchAll(PDO::FETCH_KEY_PAIR);
    $expectedStates = $getStates('character_wallets');
    $unchanged = static function (int $id) use ($expectedStates, $getStates): bool {
        return $expectedStates === $getStates("at_alert WHERE message_id=$id")
            && $expectedStates === $getStates('character_wallets');
    };
    $attempt = $claim(['size'=>'large','raw'=>1,'success'=>true]);
    $failed = $steal($attempt,41,95);
    $alerts = $read($bob,81);
    assertPrivate($failed['theft'] === ['success'=>false,'coins'=>walletZeroCoins()] && $view($bob,'b') === $before
        && count($alerts) === 1 && $alerts[0]['kind'] === 'theft' && $alerts[0]['peerId'] === '' && !array_key_exists('peerRole',$alerts[0])
        && $alerts[0]['text'] === 'A a tenté de voler B. Aucune pièce n’a été prise.' && !$alerts[0]['read'],
        'A failed source alerts only the victim even if both players fail.');
    assertPrivate($steal($attempt) === $failed && count($read($bob,81)) === 1 && $read($gm,4) === [] && $read($alice,2) === [],
        'Replaying a failed theft cannot reroll or send a second alert.');
    assertPrivate($unchanged(82), 'Failed Dexterity leaves both full wallet records unchanged at the alert and after commit.');
    $blocked = $steal($claim(['size'=>'medium']), 35,44);
    assertPrivate(!$blocked['theft']['success'] && count($read($bob,81)) === 2, 'A stronger defense also emits a single alert.');
    assertPrivate($unchanged(83), 'Winning Instinct leaves both full wallet records unchanged at the alert and after commit.');
    $db->exec('DROP TRIGGER capture_test_alert');
    walletWriteState($db, 'character:a', $actorState);
    walletWriteState($db, 'character:b', $targetState);
    $db->exec("CREATE TRIGGER reject_test_alert BEFORE INSERT ON private_table_messages FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='offline'");
    $retry = $claim();
    try {
        $steal($retry, 90, 90);
        throw new RuntimeException('Missing transactional failure.');
    } catch (PDOException $error) {
        assertPrivate($error->getCode() === '45000' && !$db->inTransaction(), 'A failed private notification rolls back both receipts.');
    }
    $db->exec('DROP TRIGGER reject_test_alert');
    $steal($retry,90,90);
    assertPrivate(count($read($bob,81)) === 3, 'A retry after rollback sends one notification.');
    $steal($claim(), 1, 1, 2, 75, 0, 75);
    $empty = $steal($claim(), 55, 1, 5, 76);
    assertPrivate($empty['theft'] === ['success'=>true,'coins'=>walletZeroCoins()] && count($read($bob,81)) === 3
        && $view($bob,'b') === $before, 'Empty target has no additional disclosure or alert.');
    $count = walletCommand($db, $bob, privateRequest('request-count',['characterId'=>'b']))['wallet']['pendingCount'];
    walletCommand($db, $gm, privateRequest('approve-count',['characterId'=>'b','countRequestId'=>$count['id']]));
    assertPrivate(!isset($view($bob,'b')['pouch']) && $view($bob,'b')['coins'] === walletZeroCoins()
        && !array_key_exists('knownPouch', $view($gm,'b')),
        'A confirmed count alone exposes missing coins in both compartments.');
    walletCommand($db, $gm, privateRequest('set-balance',['characterId'=>'a','coins'=>XAR_WALLET_CAPACITY,'expectedActual'=>$view($gm,'a')['actual']]));
    refusesPrivate(fn()=>$steal($claim()),409,'wallet_capacity_exceeded');
    assertPrivate(count($read($bob,81)) === 3 && $steal($command)['theft'] === $success['theft'], 'A full purse rejects new attempts before rolling, never a receipt.');

    // Two players exchange messages directly, with no copy or cursor change in either MJ inbox.
    $for = static fn(string $id, string $role, string $text): array => [...$send($id,$text),'peerRole'=>$role];
    foreach (['admin','p','',null,[]] as $role) {
        refusesPrivate(fn()=>privateTableCommand($db,$alice,[...$send('bob','Test'),'peerRole'=>$role]),422,'invalid_private_request');
    }
    foreach ([[$alice,'bob','gm'],[$alice,'first','player'],[$gm,'gone','gm'],[$gm,'bob','gm']] as [$who,$id,$role]) {
        refusesPrivate(fn()=>privateTableCommand($db,$who,$for($id,$role,'Interdit')),404,'private_contact_missing');
    }
    $gmBefore = [$read($gm), $read($other), $read($secondary)];
    $direct = $for('bob','player','On se retrouve au port.');
    privateTableCommand($db, $alice, $direct);
    privateTableCommand($db, $alice, $direct);
    refusesPrivate(fn()=>privateTableCommand($db,$alice,[...$direct,'peerRole'=>'gm']),409,'private_request_conflict');
    privateTableCommand($db, $bob, $send('alice','À minuit.'));
    $received = $read($bob,84);
    assertPrivate(count($received) === 2 && $received[0]['peerRole'] === 'player' && $received[0]['peerId'] === 'alice'
        && !$received[0]['outgoing'] && !$received[0]['read'] && $received[1]['outgoing'] && $received[1]['read']
        && array_column($read($alice,2),'text') === ['On se retrouve au port.', 'À minuit.']
        && $gmBefore === [$read($gm), $read($other), $read($secondary)],
        'Direct player messages and retries are invisible to every other inbox.');
    $mark = privateRequest('read', ['peerId'=>'alice','peerRole'=>'player','throughId'=>86]);
    privateTableCommand($db,$bob,$mark);
    assertPrivate($read($bob,84)[0]['read'] && !$read($bob,81)[0]['read'], 'A direct chat cannot mark a theft alert read.');
    privateTableCommand($db,$bob,privateRequest('clear', ['peerId'=>'alice','peerRole'=>'player','throughId'=>86]));
    privateTableCommand($db,$alice,$direct);
    assertPrivate($read($bob,84) === [] && count($read($alice,2)) === 2 && $cursor('bob') === ['privateCursor'=>86],
        'Unilateral clear and retry cannot restore an erased player copy or move the sequence backwards.');

    // The same account can write from both roles. Received messages and replies must remain distinct.
    refusesPrivate(fn()=>privateTableCommand($db,$alice,$for('second','player','Sans invitation')),404,'private_contact_missing');
    privateTableCommand($db,$switch('player'),$for('alice','player','Entre joueurs.'));
    privateTableCommand($db,$switch('gm'),$for('alice','player','En tant que MJ.'));
    assertPrivate(array_column($read($alice,4),'peerRole') === ['player','gm']
        && array_column($read($alice,4),'peerId') === ['second','second'], 'Two roles of one peer produce two separate threads.');
    privateTableCommand($db,$alice,$for('second','player','Réponse privée.'));
    privateTableCommand($db,$alice,$send('second','Réponse au MJ.'));
    assertPrivate(array_column($read($secondary,2),'text') === ['Entre joueurs.', 'Réponse privée.']
        && array_column($read($other,81),'text') === ['En tant que MJ.', 'Réponse au MJ.'],
        'An explicit reply reaches only the secondary player inbox. Unspecified send uses the permanent role.');
    $legacy = privateRequest('read',['peerId'=>'second','throughId'=>8]);
    privateTableCommand($db,$alice,$legacy);
    assertPrivate(array_column($read($alice,4),'read') === [false,true,true,true],
        'Legacy read infers the peer role of the exact last message.');
    $clearPlayer = privateRequest('clear',['peerId'=>'second','peerRole'=>'player','throughId'=>7]);
    privateTableCommand($db,$alice,$clearPlayer);
    refusesPrivate(fn()=>privateTableCommand($db,$alice,[...$clearPlayer,'peerRole'=>'gm']),409,'private_request_conflict');
    privateTableCommand($db,$alice,privateRequest('clear',['peerId'=>'second','throughId'=>7]));
    assertPrivate(array_column($read($alice,4),'peerRole') === ['gm','gm'] && count($read($secondary,2)) === 2,
        'A stale legacy clear cannot fall back to another role or delete the other copy.');
    refusesPrivate(fn()=>privateTableCommand($db,$alice,$for('second','player','Fil effacé')),404,'private_contact_missing');
    privateTableCommand($db,$alice,privateRequest('clear',['peerId'=>'second','throughId'=>8]));
    assertPrivate($read($alice,4) === [] && count($read($other,81)) === 2, 'Legacy clear resolves an existing MJ thread.');

    $ten = [...walletInitialState(),'coins'=>walletCoinsForValue(10),'actual'=>walletCoinsForValue(10)];
    walletWriteState($db, 'character:a', $ten);
    walletWriteState($db, 'character:b', $ten);
    $workers = [];
    $aCursor = $cursor('alice')['privateCursor'];
    $bCursor = $cursor('bob')['privateCursor'];
    $untouched = [$read($gm), $read($other), $read($secondary)];
    $db->beginTransaction();
    walletLockCharacter($db, 'character:a');
    $db->query("SELECT last_id FROM private_table_heads WHERE account_id='alice' AND role_key='p' FOR UPDATE")->fetchColumn();
    $same = bin2hex(random_bytes(16));
    foreach (['a','b','a'] as $id) {
        $worker = proc_open([PHP_BINARY, __FILE__, 'parallel', $schema, $id, $same], [1=>['pipe','w'], 2=>['pipe','w']], $pipes);
        if (!is_resource($worker)) throw new RuntimeException('Worker unavailable');
        $workers[] = [$worker, $pipes];
    }
    $db->commit();
    foreach ($workers as [$worker, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($worker) !== 0 || $out !== '2' || $err !== '') throw new RuntimeException($out . $err);
    }
    $onAlice = array_column($read($alice, $aCursor), 'text');
    $onBob = array_column($read($bob, $bCursor), 'text');
    sort($onAlice);
    sort($onBob);
    assertPrivate($onAlice === ['DM-a','DM-b'] && $onBob === $onAlice && $untouched === [$read($gm), $read($other), $read($secondary)],
        'Simultaneous opposite messages and a retry each produce two private copies, one per participant.');
    assertPrivate($view($gm,'a')['actual'] === $ten['actual'] && $view($gm,'b')['actual'] === $ten['actual']
        && $view($alice,'a')['coins'] === walletCoinsForValue(12) && $view($bob,'b')['coins'] === walletCoinsForValue(12),
        'Opposite thefts and a duplicate retry conserve both balances and keep opposite debits hidden.');
    // Two GMs can exchange messages even when the recipient is currently in player mode.
    $secondary = $switch('player');
    $unchanged = [$read($alice), $read($bob), $read($secondary), $cursor('second')];
    $firstCursor = $cursor('first')['privateCursor'];
    $secondCursor = privateTableInbox($db, $other, 0)['cursor'];
    $note = $for('second','gm','Préparons la suite.');
    privateTableCommand($db, $gm, $note);
    privateTableCommand($db, $gm, $note);
    refusesPrivate(fn()=>privateTableCommand($db,$gm,[...$note,'peerRole'=>'player']),409,'private_request_conflict');
    foreach (['gm','player'] as $peerMode) {
        refusesPrivate(fn()=>privateTableCommand($db,$gm,$for('first',$peerMode,'Moi-même')),422,'invalid_private_request');
    }
    assertPrivate($unchanged === [$read($alice), $read($bob), $read($secondary), $cursor('second')]
        && !in_array('second',array_column(privateTableContacts($db, $secondary, false)['contacts'],'id'),true),
        'The GM note and cursor are absent in every player inbox, including the recipient in player mode.');
    $other = $switch('gm');
    $received = $read($other, $secondCursor);
    assertPrivate(count($received) === 1 && !$received[0]['read'] && !$received[0]['outgoing']
        && $received[0]['peerId'] === 'first' && $received[0]['peerRole'] === 'gm' && $received[0]['text'] === $note['text']
        && $cursor('second')['privateCursor'] === $secondCursor + 1,
        'Only the other GM receives one unread message in the correct role.');
    privateTableCommand($db,$other,privateRequest('read',['peerId'=>'first','peerRole'=>'gm','throughId'=>$received[0]['id']]));
    privateTableCommand($db,$other,$for('first','gm','Bien reçu.'));
    $sent = $read($gm, $firstCursor);
    assertPrivate($read($other,$secondCursor)[0]['read'] && array_column($sent,'peerRole') === ['gm','gm']
        && $sent[0]['outgoing'] && !$sent[1]['outgoing'] && !$sent[1]['read'], 'GM reply stays on its own thread.');
    $playerThread = array_values(array_filter($read($gm),static fn(array $m): bool =>
        $m['peerId'] === 'second' && $m['peerRole'] === 'player'));
    privateTableCommand($db,$gm,privateRequest('clear',['peerId'=>'second','peerRole'=>'gm','throughId'=>$sent[1]['id']]));
    assertPrivate($read($gm,$firstCursor) === [] && count($read($other,$secondCursor)) === 2
        && count($playerThread) === 2 && $playerThread === array_values(array_filter($read($gm),static fn(array $m): bool =>
            $m['peerId'] === 'second' && $m['peerRole'] === 'player'))
        && $unchanged === [$read($alice), $read($bob), $read($switch('player')), $cursor('second')],
        'Clearing the GM thread preserves the recipient copy and the separate player conversation.');
    require __DIR__ . '/fixtures/creature-wallets.php';
    echo "Local MySQL wallet theft integration passed.\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
    $db->exec("DROP DATABASE IF EXISTS $schema");
}
