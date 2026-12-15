<?php
declare(strict_types=1);

// Each side has a private copy and a strictly local sequence. A cursor reveals
// nothing about the activity of other accounts, roles or the shared scene.
function migratePrivateTable(PDO $db): void
{
    $account = 'account_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, role_key CHAR(1) NOT NULL, ';
    $db->exec("CREATE TABLE IF NOT EXISTS private_table_heads ($account
        last_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY (account_id, role_key)) ENGINE=InnoDB");
    $db->exec("CREATE TABLE IF NOT EXISTS private_table_messages ($account
        message_id BIGINT UNSIGNED NOT NULL, peer_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        peer_role CHAR(1) NOT NULL, peer_name VARCHAR(192) NOT NULL, outgoing TINYINT NOT NULL, seen TINYINT NOT NULL,
        body TEXT NOT NULL, created_at BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY(account_id,role_key,message_id), KEY by_peer(account_id,role_key,peer_id,peer_role,message_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS private_table_receipts ($account
        request_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, signature CHAR(64) NOT NULL,
        result JSON NOT NULL, PRIMARY KEY(account_id,role_key,request_id)) ENGINE=InnoDB");
    $db->prepare('INSERT IGNORE INTO schema_migrations (version,name,checksum) VALUES (35,:name,:checksum)')
        ->execute([':name'=>'private_table_messages', ':checksum'=>hash('sha256','private_table_heads|private_table_messages|private_table_receipts|peer_role')]);
}

function privateTableProjection(array $identity): array
{
    $cursor = (int)($identity['private_cursor'] ?? 0);
    return $cursor > 0 ? ['privateCursor'=>$cursor] : [];
}

function privateTableAppend(PDO $db, string $owner, string $role, string $peer, string $peerRole,
    string $name, bool $outgoing, string $text, int $at): void
{
    $db->prepare('INSERT INTO private_table_heads(account_id,role_key,last_id) VALUES(?,?,1)
        ON DUPLICATE KEY UPDATE last_id = last_id + 1')->execute([$owner, $role]);
    $db->prepare('INSERT INTO private_table_messages(account_id,role_key,message_id,peer_id,peer_role,peer_name,outgoing,seen,body,created_at)
        SELECT account_id,role_key,last_id,?,?,?,?,?,?,? FROM private_table_heads WHERE account_id=? AND role_key=?')
        ->execute([$peer, $peerRole, $name, (int)$outgoing, (int)$outgoing, $text, $at, $owner, $role]);
}

function privateTheftAlert(PDO $connection, ?string $ownerId, string $actorName, string $targetName, string $requestId): void
{
    // Called only inside the wallet transaction, protected by its request receipt.
    $owners = $ownerId !== null ? [$ownerId] : $connection
        ->query("SELECT id FROM accounts WHERE permanent_role='gm' AND revoked_at IS NULL ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    $text = $actorName . ' a tenté de voler ' . $targetName . '. Aucune pièce n’a été prise.';
    $at = (int)floor(microtime(true)*1000);
    foreach ($owners as $owner) privateTableAppend($connection, $owner, $ownerId !== null ? 'p' : 'g', '', '', 'Alerte de vol', false, $text, $at);
}

function privatePaymentInfraction(PDO $db, array $character, string $gmId, int $now): void
{
    $participants = [$gmId => ['g' => true]];
    $participants[$character['ownerPlayerId']]['p'] = true;
    foreach (liveOnlinePresence($db) as $entry) {
        if (in_array($entry['mode'], ['player','gm'], true)) $participants[$entry['accountId']][$entry['mode'] === 'gm' ? 'g' : 'p'] = true;
    }
    ksort($participants, SORT_STRING);
    $text = ($character['name'] ?? 'Un personnage') . ' a commis une infraction. Paiement annulé.';
    foreach ($participants as $account => $modes) {
        foreach (['g','p'] as $role) if (isset($modes[$role])) {
            privateTableAppend($db, (string)$account, $role, '', '', 'Infraction', false, $text, $now);
        }
    }
}

// Same sheet exclusions as walletCharacterEligible(), for lists that do not load full character sheets.
const XAR_PRIVATE_CHARACTER_FILTER = <<<'SQL'
    COALESCE(JSON_EXTRACT(c.payload,'$.sheetKind'),'null') IN ('null','"character"')
    AND COALESCE(JSON_EXTRACT(c.payload,'$.independentClone'),'null') IN ('null','false','0','""')
    AND COALESCE(JSON_EXTRACT(c.payload,'$.cloneSourceCharacterId'),'null') IN ('null','false','0','""')
    AND COALESCE(JSON_EXTRACT(c.payload,'$.cloneSourceTokenId'),'null') IN ('null','false','0','""')
    SQL;

function privateTableContacts(PDO $db, array $identity, bool $includeTargets = true): array
{
    $gm = onlineIdentityIsGm($identity);
    $includeTargets = $includeTargets && !$gm;
    $contacts = $targets = $active = [];
    foreach ($db->query('SELECT id,display_name,permanent_role FROM accounts WHERE revoked_at IS NULL ORDER BY display_name,id') as $row) {
        if ($row['id'] === $identity['id']) continue;
        if ($includeTargets) $active[$row['id']] = true;
        $contacts[] = ['id'=>$row['id'],'name'=>$row['display_name'],'role'=>$row['permanent_role']];
    }
    if ($includeTargets) {
        foreach ($db->query("SELECT domain_key, JSON_UNQUOTE(JSON_EXTRACT(payload,'$.name')) AS name,
            JSON_UNQUOTE(JSON_EXTRACT(payload,'$.ownerPlayerId')) AS owner
            FROM application_domains c WHERE domain_key LIKE 'character:%' AND "
            . XAR_PRIVATE_CHARACTER_FILTER . ' ORDER BY name,domain_key') as $row) {
            if (isset($active[$row['owner']])) {
                $targets[] = ['id'=>substr($row['domain_key'], 10), 'name'=>(string)$row['name']];
            }
        }
    }
    return compact('contacts', 'targets');
}

function privateTableInbox(PDO $db, array $identity, int $after): array
{
    $key = [$identity['id'], onlineIdentityIsGm($identity) ? 'g' : 'p'];
    $head = $db->prepare('SELECT last_id FROM private_table_heads WHERE account_id=? AND role_key=?');
    $head->execute($key);
    $cursor = (int)$head->fetchColumn();
    $read = $db->prepare('SELECT message_id,peer_id,peer_role,peer_name,outgoing,seen,body,created_at FROM private_table_messages
        WHERE account_id=? AND role_key=? AND message_id>? AND message_id<=? ORDER BY message_id ASC LIMIT 81');
    $read->execute([...$key,$after,$cursor]);
    $messages = [];
    foreach ($read as $row) {
        if (count($messages) === 80) return ['cursor'=>$cursor,'messages'=>$messages,'more'=>true];
        $messages[] = ['id'=>(int)$row['message_id'], 'peerId'=>$row['peer_id'], 'peerName'=>$row['peer_name'],
            ...($row['peer_id'] === '' ? [] : ['peerRole'=>$row['peer_role'] === 'g' ? 'gm' : 'player']),
            'kind'=>$row['peer_id'] !== '' ? 'chat' : ($row['peer_name'] === 'Infraction' ? 'infraction' : 'theft'),
            'outgoing'=>(bool)$row['outgoing'],
            'text'=>$row['body'], 'createdAt'=>(int)$row['created_at'], 'read'=>(bool)$row['seen']];
    }
    return ['cursor'=>$cursor,'messages'=>$messages,'more'=>false];
}

function privateTableRecipient(PDO $db, string $owner, string $role, string $peer, ?string $requested): array
{
    $other = $db->prepare('SELECT display_name,permanent_role FROM accounts WHERE id=? AND revoked_at IS NULL');
    $other->execute([$peer]);
    $account = $other->fetch();
    if ($account) {
        // Legacy GM replies without a role addressed the peer's player inbox. Never reroute them to a GM inbox.
        $destination = $requested ?? ($role === 'g' ? 'player' : $account['permanent_role']);
        if ($destination === 'player' && $account['permanent_role'] === 'player') return ['p', $account['display_name']];
        if ($account['permanent_role'] === 'gm') {
            if ($destination === 'gm') return ['g', $account['display_name']];
            if ($destination === 'player') {
                // Only an incoming message in this exact conversation opens the secondary player inbox.
                $prior = $db->prepare("SELECT 1 FROM private_table_messages
                    WHERE account_id=? AND role_key=? AND peer_id=? AND peer_role='p' AND outgoing=0 LIMIT 1");
                $prior->execute([$owner, $role, $peer]);
                if ($prior->fetchColumn()) return ['p', $account['display_name']];
            }
        }
    }
    throw new WalletError(404,'private_contact_missing','Ce destinataire est indisponible.');
}

function privateTableCommand(PDO $db, array $identity, array $body): array
{
    $owner = $identity['id'];
    $gm = onlineIdentityIsGm($identity);
    $role = $gm ? 'g' : 'p';
    $peer = $body['peerId'] ?? null;
    $requested = $body['peerRole'] ?? null;
    $action = $body['action'] ?? null;
    $send = $action === 'send';
    $requestId = $body['requestId'] ?? null;
    // Match the client's Unicode trim, including nonbreaking spaces. Keep NUL visible to validation.
    $space = '[\p{Z}\t-\r\x{feff}]';
    $text = $send && is_string($body['text'] ?? null)
        ? (preg_replace("/^$space+|(?<!$space)$space+$/uD", '', $body['text']) ?? '') : '';
    $through = $send ? null : ($body['throughId'] ?? null);
    if (!in_array($action, ['send','read','clear'], true)
        || !is_string($requestId) || !preg_match('/^[a-zA-Z0-9_-]{16,80}$/D', $requestId)
        || !is_string($peer) || $peer === $owner || !preg_match('/^[a-zA-Z0-9_-]{0,128}$/D', $peer)
        || (array_key_exists('peerRole', $body) && ($peer === '' || !in_array($requested, ['gm','player'], true)))
        || ($send ? ($peer === '' || $text === '' || str_contains($text, "\0") || preg_match('/^.{1,2000}$/usD', $text) !== 1)
                  : (!is_int($through) || $through < 1))) {
        throw new WalletError(422, 'invalid_private_request', 'Vérifiez le message et son destinataire.');
    }
    $signature = hash('sha256', json_encode([$action,$peer,$text,$through,...($requested === null ? [] : [$requested])], JSON_THROW_ON_ERROR));
    $db->beginTransaction();
    try {
        $key = [$owner,$role,$requestId];
        // The unique receipt serializes retries, including a lost acknowledgement.
        $reserve = $db->prepare("INSERT IGNORE INTO private_table_receipts(account_id,role_key,request_id,signature,result) VALUES(?,?,?,?,'{}')");
        $reserve->execute([...$key,$signature]);
        if (!$reserve->rowCount()) {
            $existing = $db->prepare('SELECT signature FROM private_table_receipts WHERE account_id=? AND role_key=? AND request_id=?');
            $existing->execute($key);
            if ($existing->fetchColumn() !== $signature) throw new WalletError(409,'private_request_conflict','Cette demande a déjà été utilisée.');
        } elseif ($send) {
            [$destination, $peerName] = privateTableRecipient($db, $owner, $role, $peer, $requested);
            $at = (int)floor(microtime(true)*1000);
            $copies = [
                [$owner,$role,$peer,$destination,$peerName,true],
                [$peer,$destination,$owner,$role,$identity['display_name'],false]
            ];
            if (strcmp($owner, $peer) > 0) $copies = array_reverse($copies);
            foreach ($copies as $copy) privateTableAppend($db, ...[...$copy,$text,$at]);
        } else {
            $peerRole = $peer === '' ? '' : ($requested === 'gm' ? 'g' : 'p');
            if ($peer !== '' && $requested === null) {
                // Older clients identify the conversation by its last displayed message.
                $lookup = $db->prepare('SELECT peer_role FROM private_table_messages
                    WHERE account_id=? AND role_key=? AND peer_id=? AND message_id=?');
                $lookup->execute([$owner, $role, $peer, $through]);
                $peerRole = $lookup->fetchColumn();
            }
            if ($peerRole !== false) {
                $sql = $action === 'clear' ? 'DELETE FROM private_table_messages' : 'UPDATE private_table_messages SET seen=1';
                $db->prepare($sql.' WHERE account_id=? AND role_key=? AND peer_id=? AND peer_role=? AND message_id<=?')
                    ->execute([$owner,$role,$peer,$peerRole,$through]);
            }
        }
        $db->commit();
        return ['ok'=>true];
    } catch (Throwable $err) {
        if ($db->inTransaction()) $db->rollBack();
        throw $err;
    }
}

function servePrivateTable(PDO $connection, string $method, bool $headOnly): never
{
    requireMethod($method, ['GET','HEAD','POST']);
    $identity = requireIdentity($connection);
    try {
        if ($method === 'POST') $result = privateTableCommand($connection, $identity, readJsonBody());
        elseif (($_GET['mode'] ?? '') === 'contacts') $result = privateTableContacts($connection, $identity);
        elseif (($_GET['mode'] ?? '') === 'peers') $result = privateTableContacts($connection, $identity, false);
        else $result = privateTableInbox($connection, $identity, max(0, (int)($_GET['after'] ?? 0)));
        sendJson(200, ['ok'=>true, ...$result], $headOnly);
    } catch (WalletError $err) {
        sendError($err->status, $err->getMessage(), $err->reason);
    }
}
