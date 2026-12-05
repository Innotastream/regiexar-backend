<?php

declare(strict_types=1);

final class QuestBookError extends RuntimeException
{
    public function __construct(public int $status, public string $reason, string $message)
    {
        parent::__construct($message);
    }
}

function migrateQuestBook(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS quest_book_lock (singleton_id TINYINT UNSIGNED NOT NULL PRIMARY KEY) ENGINE=InnoDB'
    );
    $connection->exec('INSERT IGNORE INTO quest_book_lock (singleton_id) VALUES (1)');
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS quest_book_entries ('
        . 'sequence_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, '
        . 'quest_id VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE, payload JSON NOT NULL'
        . ') ENGINE=InnoDB'
    );
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS quest_book_receipts ('
        . 'account_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'request_id VARCHAR(80) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'signature CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'quest_id VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'note_id VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NULL, '
        . 'PRIMARY KEY (account_id, request_id)'
        . ') ENGINE=InnoDB'
    );
    $connection->prepare('INSERT IGNORE INTO schema_migrations (version,name,checksum) VALUES (30,:name,:checksum)')
        ->execute([':name' => 'private_quest_book', ':checksum' => hash('sha256', 'quest_book_lock|quest_book_entries|quest_book_receipts|1')]);
}

function questBookInvalid(string $message = 'Données du Livre de Quête invalides.'): never
{
    throw new QuestBookError(422, 'invalid_quest_book', $message);
}

function questBookMissing(): never
{
    throw new QuestBookError(404, 'quest_book_entry_missing', 'Cette entrée du Livre de Quête est introuvable.');
}

function questBookExpectedRevision(int $current, mixed $expected): void
{
    if ($expected !== $current) {
        throw new QuestBookError(409, 'quest_book_conflict', 'Cette entrée a changé. Recharge-la avant d’enregistrer.');
    }
}

function questBookText(mixed $value, int $maximum, bool $required = false): string
{
    if (!is_string($value) || str_contains($value, "\0")) questBookInvalid();
    $length = preg_match_all('/./us', $value);
    if ($length === false || $length + preg_match_all('/[\x{10000}-\x{10ffff}]/u', $value) > $maximum) {
        questBookInvalid();
    }
    $text = trim($value);
    if ($required && $text === '') questBookInvalid('Renseigne tous les champs obligatoires.');
    return $text;
}

function questBookChoice(mixed $value, array $choices): string
{
    if (!in_array($value, $choices, true)) questBookInvalid();
    return $value;
}

function questBookReference(mixed $value, bool $allowEmpty = false): string
{
    if ($allowEmpty && $value === '') return '';
    if (!is_string($value) || preg_match('/^[A-Za-z0-9_-]{1,180}$/D', $value) !== 1) questBookInvalid();
    return $value;
}

function questBookCharacterRoster(PDO $connection): array
{
    $characters = [];
    foreach (applicationDomainRecordsByPrefix($connection, 'character:') as $key => $record) {
        $character = $record['payload'];
        $id = substr($key, strlen('character:'));
        $characters[$id] = [
            'id' => $id,
            'name' => (string) ($character['name'] ?? ''),
            'ownerId' => (string) ($character['ownerPlayerId'] ?? ''),
        ];
    }
    uasort($characters, static fn(array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));
    return $characters;
}

function questBookCanRead(array $quest, array $allowedCharacters, bool $canManage): bool
{
    return $canManage || $quest['audience'] === [] || array_intersect($quest['audience'], array_keys($allowedCharacters)) !== [];
}

function questBookAllowedCharacters(array $characters, array $identity): array
{
    if (onlineIdentityIsGm($identity)) return $characters;
    return array_filter($characters, static fn(array $character): bool => $character['ownerId'] === $identity['id']);
}

function questBookProjection(array $entries, array $characters, array $identity): array
{
    $canManage = onlineIdentityIsGm($identity);
    $allowed = questBookAllowedCharacters($characters, $identity);
    $quests = [];
    foreach ($entries as $quest) {
        if (!questBookCanRead($quest, $allowed, $canManage)) continue;
        $notes = [];
        foreach ($quest['notes'] as $note) {
            $mine = $note['authorId'] === $identity['id'];
            if ($note['privacy'] === 'private' && !$mine) continue;
            unset($note['authorId']);
            $notes[] = [...$note, 'mine' => $mine];
        }
        $audience = $canManage ? $quest['audience'] : array_values(array_intersect($quest['audience'], array_keys($allowed)));
        $quests[] = [...$quest, 'sharedWithAll' => $quest['audience'] === [], 'audience' => $audience, 'notes' => $notes];
    }
    return ['ok' => true, 'canManage' => $canManage, 'quests' => $quests,
        'characters' => array_values(array_map(static fn(array $row): array => ['id' => $row['id'], 'name' => $row['name']], $allowed))];
}

function questBookReadEntries(PDO $connection): array
{
    $records = $connection->query('SELECT payload FROM quest_book_entries ORDER BY sequence_id DESC')->fetchAll(PDO::FETCH_COLUMN);
    return array_map(static fn(string $json): array => json_decode($json, true, 32, JSON_THROW_ON_ERROR), $records);
}

function questBookView(PDO $connection, array $identity): array
{
    $connection->beginTransaction();
    try {
        $result = questBookProjection(questBookReadEntries($connection), questBookCharacterRoster($connection), $identity);
        $connection->commit();
        return $result;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function questBookSaveQuest(?array $current, array $data, array $characters, int $expected): array
{
    questBookExpectedRevision($current['revision'] ?? 0, $expected);
    $audience = $data['audience'] ?? null;
    $blocks = $data['blocks'] ?? null;
    if (!is_array($audience) || !array_is_list($audience) || !is_array($blocks) || !array_is_list($blocks) || $blocks === []) {
        questBookInvalid('Indique les lecteurs et ajoute au moins un passage.');
    }
    foreach ($audience as $character) {
        if (!isset($characters[questBookReference($character)])) questBookInvalid('Un des lecteurs n’est plus disponible.');
    }
    $passages = [];
    foreach ($blocks as $block) {
        if (!is_array($block)) questBookInvalid();
        $id = questBookReference($block['id'] ?? null);
        if (isset($passages[$id])) questBookInvalid('Chaque passage doit avoir un identifiant distinct.');
        $passages[$id] = ['id' => $id, 'heading' => questBookText($block['heading'] ?? '', 120),
            'text' => questBookText($block['text'] ?? null, 4000, true)];
    }
    return [
        'id' => $current['id'] ?? 'quest-' . bin2hex(random_bytes(16)), 'revision' => $expected + 1,
        'title' => questBookText($data['title'] ?? null, 100, true), 'place' => questBookText($data['place'] ?? '', 70),
        'status' => questBookChoice($data['status'] ?? null, ['active', 'paused', 'done']),
        'tone' => questBookChoice($data['tone'] ?? null, ['wine', 'moss', 'ink']),
        'audience' => array_values(array_unique($audience)), 'blocks' => array_values($passages),
        'progress' => $current['progress'] ?? [], 'notes' => $current['notes'] ?? [],
    ];
}

function questBookSaveProgress(array $quest, array $data, int $expected): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $id = questBookReference($data['id'] ?? '', true);
    $index = $id === '' ? false : array_search($id, array_column($quest['progress'], 'id'), true);
    if ($id !== '' && $index === false) questBookMissing();
    $step = ['id' => $id !== '' ? $id : 'step-' . bin2hex(random_bytes(16)), 'date' => questBookText($data['date'] ?? null, 50, true),
        'title' => questBookText($data['title'] ?? null, 100, true), 'text' => questBookText($data['text'] ?? null, 4000, true)];
    if ($index === false) array_unshift($quest['progress'], $step);
    else $quest['progress'][$index] = $step;
    $quest['status'] = questBookChoice($data['status'] ?? null, ['active', 'paused', 'done']);
    $quest['revision']++;
    return $quest;
}

function questBookNormalizeQuote(string $text): string
{
    return trim(preg_replace('/[\s\p{Z}]+/u', ' ', $text));
}

function questBookPassageContainsQuote(string $text, string $quote): bool
{
    $plain = preg_replace('/\*\*([^*\n]+)\*\*|\*([^*\n]+)\*/u', '$1$2', $text);
    $withoutListMarkers = preg_replace('/^-\h+/mu', '', $plain);
    $selection = questBookNormalizeQuote($quote);
    return $selection !== '' && (str_contains(questBookNormalizeQuote($plain), $selection)
        || str_contains(questBookNormalizeQuote($withoutListMarkers), $selection));
}

function questBookSaveNote(array $quest, array $data, array $identity, array $characters, int $expected): array
{
    $id = questBookReference($data['id'] ?? '', true);
    $index = $id === '' ? false : array_search($id, array_column($quest['notes'], 'id'), true);
    if ($id !== '' && ($index === false || $quest['notes'][$index]['authorId'] !== $identity['id'])) questBookMissing();

    $note = $index === false ? null : $quest['notes'][$index];
    questBookExpectedRevision($note['revision'] ?? 0, $expected);
    if ($note === null) {
        $characterId = questBookReference($data['characterId'] ?? '', true);
        if (($characterId === '' && !onlineIdentityIsGm($identity))
            || ($characterId !== '' && !isset($characters[$characterId]))) {
            questBookInvalid('Choisis une fiche que tu peux signer.');
        }
        $blockId = questBookReference($data['block'] ?? '', true);
        $quote = questBookText($data['quote'] ?? '', 400);
        $passage = $blockId === '' ? false : array_search($blockId, array_column($quest['blocks'], 'id'), true);
        if (($blockId !== '' && $passage === false)
            || ($quote !== '' && ($passage === false || !questBookPassageContainsQuote($quest['blocks'][$passage]['text'], $quote)))) {
            throw new QuestBookError(409, 'quest_book_passage_changed', 'Le passage a changé. Relance la sélection depuis le récit.');
        }
        $note = ['id' => 'note-' . bin2hex(random_bytes(16)), 'authorId' => $identity['id'],
            'authorName' => $characters[$characterId]['name'] ?? (string) ($identity['display_name'] ?? 'MJ'),
            'characterId' => $characterId, 'block' => $blockId, 'quote' => $quote];
    }
    $note['revision'] = $expected + 1;
    $note['privacy'] = questBookChoice($data['privacy'] ?? null, ['private', 'public']);
    $note['text'] = questBookText($data['text'] ?? null, 4000, true);
    if ($index === false) array_unshift($quest['notes'], $note);
    else $quest['notes'][$index] = $note;
    return [$quest, $note['id']];
}

function questBookCurrentEntry(PDO $connection, string $id): ?array
{
    if ($id === '') return null;
    $read = $connection->prepare('SELECT payload FROM quest_book_entries WHERE quest_id = ?');
    $read->execute([$id]);
    $payload = $read->fetchColumn();
    return is_string($payload) ? json_decode($payload, true, 32, JSON_THROW_ON_ERROR) : null;
}

function questBookCommand(PDO $connection, array $identity, array $command): array
{
    $canManage = onlineIdentityIsGm($identity);
    $action = questBookChoice($command['action'] ?? null, ['save-quest', 'save-progress', 'save-note']);
    if ($action !== 'save-note' && !$canManage) {
        throw new QuestBookError(403, 'quest_book_mj_only', 'La gestion des quêtes est réservée au MJ.');
    }
    $requestId = $command['requestId'] ?? null;
    $expected = $command['expectedRevision'] ?? 0;
    $questId = questBookReference($command['questId'] ?? '', true);
    if (!is_string($requestId) || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1 || !is_int($expected) || $expected < 0
        || ($action !== 'save-quest' && $questId === '')) questBookInvalid();
    $data = $command[substr($action, strlen('save-'))] ?? null;
    if (!is_array($data)) questBookInvalid();
    $signature = hash('sha256', json_encode(canonicalApplicationDomainValue([$canManage, $action, $questId, $expected, $data]), JSON_THROW_ON_ERROR));

    $connection->beginTransaction();
    try {
        $lock = $connection->query('SELECT singleton_id FROM quest_book_lock WHERE singleton_id = 1 FOR UPDATE');
        if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('quest_book_lock_missing');
        $receipt = $connection->prepare('SELECT signature, quest_id, note_id FROM quest_book_receipts WHERE account_id = ? AND request_id = ?');
        $receipt->execute([$identity['id'], $requestId]);
        $replay = $receipt->fetch(PDO::FETCH_ASSOC);
        $roster = questBookCharacterRoster($connection);
        $allowed = questBookAllowedCharacters($roster, $identity);
        $current = questBookCurrentEntry($connection, is_array($replay) ? $replay['quest_id'] : $questId);
        $canRead = $current !== null && questBookCanRead($current, $allowed, $canManage);
        if (is_array($replay)) {
            if (!$canRead) questBookMissing();
            if (!hash_equals($replay['signature'], $signature)) {
                throw new QuestBookError(409, 'quest_book_request_conflict', 'Cette référence d’enregistrement a déjà été utilisée.');
            }
            $questId = $replay['quest_id'];
            $noteId = $replay['note_id'];
        } else {
            if ($questId !== '' && !$canRead) questBookMissing();
            $noteId = null;
            if ($action === 'save-note') {
                [$next, $noteId] = questBookSaveNote($current, $data, $identity, $allowed, $expected);
            } elseif ($action === 'save-progress') {
                $next = questBookSaveProgress($current, $data, $expected);
            } else {
                $next = questBookSaveQuest($current, $data, $allowed, $expected);
            }
            $questId = $next['id'];
            $payload = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $write = $current === null
                ? $connection->prepare('INSERT INTO quest_book_entries (payload, quest_id) VALUES (?, ?)')
                : $connection->prepare('UPDATE quest_book_entries SET payload = ? WHERE quest_id = ?');
            $write->execute([$payload, $questId]);
            $saveReceipt = $connection->prepare(
                'INSERT INTO quest_book_receipts (account_id, request_id, signature, quest_id, note_id) VALUES (?, ?, ?, ?, ?)'
            );
            $saveReceipt->execute([$identity['id'], $requestId, $signature, $questId, $noteId]);
        }
        $result = questBookProjection(questBookReadEntries($connection), $roster, $identity);
        $connection->commit();
        return [...$result, 'questId' => $questId, ...($noteId !== null ? ['noteId' => $noteId] : [])];
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function serveQuestBook(PDO $connection, string $method, bool $headOnly): never
{
    requireMethod($method, ['GET', 'HEAD', 'POST']);
    $identity = requireIdentity($connection);
    try {
        $result = $method === 'POST'
            ? questBookCommand($connection, $identity, readJsonBody(1024 * 1024))
            : questBookView($connection, $identity);
        sendJson(200, $result, $headOnly);
    } catch (QuestBookError $error) {
        sendError($error->status, $error->getMessage(), $error->reason);
    }
}
