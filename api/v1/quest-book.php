<?php

declare(strict_types=1);

const XAR_QUEST_IMAGE_MAXIMUM_BYTES = 5 * 1024 * 1024;
const XAR_QUEST_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const XAR_QUEST_MAXIMUM_IMAGES_PER_PASSAGE = 8;
const XAR_QUEST_MAXIMUM_IMAGES = 40;
const XAR_QUEST_CATEGORY_ORDER = ['main' => 0, 'secondary' => 1, 'personal' => 2];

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

function migrateQuestBookImages(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS quest_book_media_refs ('
        . 'quest_id VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'media_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, '
        . 'PRIMARY KEY (quest_id, media_id), KEY (media_id), '
        . 'CONSTRAINT fk_quest_book_media_entry FOREIGN KEY (quest_id) REFERENCES quest_book_entries (quest_id) ON DELETE CASCADE'
        . ') ENGINE=InnoDB'
    );
    $connection->prepare('INSERT IGNORE INTO schema_migrations (version,name,checksum) VALUES (31,:name,:checksum)')
        ->execute([':name' => 'private_quest_book_images', ':checksum' => hash('sha256', 'quest_book_media_refs|1')]);
}

function questBookInvalid(string $message = 'Données du Livre de Quête invalides.'): never
{
    throw new QuestBookError(422, 'invalid_quest_book', $message);
}

function questBookMissing(): never
{
    throw new QuestBookError(404, 'quest_book_entry_missing', 'Cette entrée du Livre de Quête est introuvable.');
}

function questBookImageMissing(): never
{
    throw new QuestBookError(404, 'quest_book_image_missing', 'Cette image du Livre de Quête est introuvable.');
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
    return $canManage || $quest['audience'] === [] || isset($allowedCharacters[questBookPersonalCharacterId($quest)])
        || array_intersect($quest['audience'], array_keys($allowedCharacters)) !== [];
}

function questBookAllowedCharacters(array $characters, array $identity): array
{
    if (onlineIdentityIsGm($identity)) return $characters;
    return array_filter($characters, static fn(array $character): bool => $character['ownerId'] === $identity['id']);
}

function questBookCategory(array $quest): string
{
    $category = $quest['category'] ?? 'secondary';
    return is_string($category) && isset(XAR_QUEST_CATEGORY_ORDER[$category]) ? $category : 'secondary';
}

function questBookPersonalCharacterId(array $quest): string
{
    $characterId = $quest['personalCharacterId'] ?? '';
    return questBookCategory($quest) === 'personal' && is_string($characterId) ? $characterId : '';
}

function questBookCanShare(array $quest, array $allowedCharacters, array $identity): bool
{
    return ($identity['effective_mode'] ?? '') === 'player' && isset($allowedCharacters[questBookPersonalCharacterId($quest)]);
}

function questBookCharacterLabel(array $character): array
{
    return ['id' => $character['id'], 'name' => $character['name']];
}

function questBookPlayerCharacters(array $characters): array
{
    return array_filter($characters, static fn(array $character): bool => $character['ownerId'] !== '');
}

function questBookRank(array $quest): int
{
    $rank = $quest['sortOrder'] ?? null;
    return is_int($rank) && $rank >= 0 ? $rank : PHP_INT_MAX;
}

function questBookOrderedEntries(array $entries): array
{
    // Equal ranks keep the original sequence order for books and entries without a custom position.
    usort($entries, static function (array $left, array $right): int {
        return (XAR_QUEST_CATEGORY_ORDER[questBookCategory($left)] <=> XAR_QUEST_CATEGORY_ORDER[questBookCategory($right)])
            ?: (questBookRank($left) <=> questBookRank($right));
    });
    return $entries;
}

function questBookProjection(array $entries, array $characters, array $identity): array
{
    $canManage = onlineIdentityIsGm($identity);
    $allowed = questBookAllowedCharacters($characters, $identity);
    $players = questBookPlayerCharacters($characters);
    $showShareCharacters = $canManage;
    $quests = [];
    foreach (questBookOrderedEntries($entries) as $quest) {
        if (!questBookCanRead($quest, $allowed, $canManage)) continue;
        $personalCharacter = $players[questBookPersonalCharacterId($quest)] ?? null;
        $canShare = questBookCanShare($quest, $allowed, $identity);
        $showShareCharacters = $showShareCharacters || $canShare;
        $notes = [];
        foreach ($quest['notes'] as $note) {
            $mine = $note['authorId'] === $identity['id'];
            if ($note['privacy'] === 'private' && !$mine) continue;
            unset($note['authorId']);
            $notes[] = [...$note, 'mine' => $mine];
        }
        $audience = $canManage || $canShare ? $quest['audience'] : array_values(array_intersect($quest['audience'], array_keys($allowed)));
        $blocks = array_map(static function (array $block): array {
            $images = array_map(static function (array $image): array {
                unset($image['mediaId']);
                return $image;
            }, $block['images'] ?? []);
            return [...$block, 'images' => $images];
        }, $quest['blocks']);
        unset($quest['sortOrder'], $quest['tone'], $quest['personalCharacterId']);
        $quests[] = [...$quest, 'category' => questBookCategory($quest),
            'sharedWithAll' => $quest['audience'] === [], 'audience' => $audience,
            'personalCharacter' => $personalCharacter === null ? null : questBookCharacterLabel($personalCharacter),
            'canShare' => $canShare,
            'blocks' => $blocks, 'notes' => $notes];
    }
    return ['ok' => true, 'canManage' => $canManage, 'quests' => $quests,
        'characters' => array_values(array_map('questBookCharacterLabel', $allowed)),
        'shareCharacters' => $showShareCharacters ? array_values(array_map('questBookCharacterLabel', $players)) : []];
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
    $previous = array_column($current['blocks'] ?? [], null, 'id');
    foreach ($blocks as $block) {
        if (!is_array($block)) questBookInvalid();
        $id = questBookReference($block['id'] ?? null);
        if (isset($passages[$id])) questBookInvalid('Chaque passage doit avoir un identifiant distinct.');
        $images = $previous[$id]['images'] ?? [];
        $passages[$id] = ['id' => $id, 'heading' => questBookText($block['heading'] ?? '', 120),
            'text' => questBookText($block['text'] ?? null, 4000, $images === []), 'images' => $images];
    }
    $previousCategory = questBookCategory($current ?? []);
    $category = array_key_exists('category', $data)
        ? questBookChoice($data['category'], array_keys(XAR_QUEST_CATEGORY_ORDER)) : $previousCategory;
    $personalCharacterId = '';
    if ($category === 'personal') {
        $personalCharacterId = questBookPersonalCharacterId($current ?? []);
        if (array_key_exists('personalCharacterId', $data)) {
            $personalCharacterId = questBookReference($data['personalCharacterId'], true);
            if ($personalCharacterId !== '' && ($characters[$personalCharacterId]['ownerId'] ?? '') === '') {
                questBookInvalid('Choisis un personnage attribué à un joueur.');
            }
        }
        if ($personalCharacterId !== '' && $audience !== []) $audience[] = $personalCharacterId;
    }
    return [
        'id' => $current['id'] ?? 'quest-' . bin2hex(random_bytes(16)), 'revision' => $expected + 1,
        'title' => questBookText($data['title'] ?? null, 100, true), 'place' => questBookText($data['place'] ?? '', 70),
        'status' => questBookChoice($data['status'] ?? null, ['active', 'paused', 'done']),
        'category' => $category,
        ...($category === $previousCategory && isset($current['sortOrder']) ? ['sortOrder' => $current['sortOrder']] : []),
        ...($personalCharacterId !== '' ? ['personalCharacterId' => $personalCharacterId] : []),
        'audience' => array_values(array_unique($audience)), 'blocks' => array_values($passages),
        'progress' => $current['progress'] ?? [], 'notes' => $current['notes'] ?? [],
    ];
}

function questBookShare(array $quest, array $data, array $characters, int $expected): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $everyone = $data['everyone'] ?? null;
    $audience = $data['audience'] ?? null;
    if (!is_bool($everyone) || !is_array($audience) || !array_is_list($audience) || ($everyone && $audience !== [])) {
        questBookInvalid('Choisis les lecteurs de la quête ou toute la table.');
    }
    $players = questBookPlayerCharacters($characters);
    foreach ($audience as $character) {
        if (!isset($players[questBookReference($character)])) questBookInvalid('Un des lecteurs n’est plus disponible.');
    }
    if (!$everyone) array_unshift($audience, questBookPersonalCharacterId($quest));
    return [...$quest, 'revision' => $expected + 1, 'audience' => array_values(array_unique($audience))];
}

function questBookMediaIds(?array $quest): array
{
    $ids = [];
    foreach ($quest['blocks'] ?? [] as $block) {
        array_push($ids, ...array_column($block['images'] ?? [], 'mediaId'));
    }
    return array_values(array_unique($ids));
}

function questBookSyncMediaReferences(PDO $connection, ?array $current, array $next): void
{
    $oldIds = questBookMediaIds($current);
    $newIds = questBookMediaIds($next);
    $added = array_diff($newIds, $oldIds);
    if ($added !== []) {
        $insert = $connection->prepare('INSERT INTO quest_book_media_refs (quest_id, media_id) VALUES (?, ?)');
        foreach ($added as $mediaId) $insert->execute([$next['id'], $mediaId]);
    }
    $removed = array_diff($oldIds, $newIds);
    if ($removed !== []) {
        $delete = $connection->prepare('DELETE FROM quest_book_media_refs WHERE quest_id = ? AND media_id = ?');
        foreach ($removed as $mediaId) $delete->execute([$next['id'], $mediaId]);
    }
}

function questBookImageFile(?array $record): ?array
{
    if ($record === null || !onlineMediaIsQuestImage($record) || $record['pending_delete_at'] !== null
        || !in_array($record['content_type'], XAR_QUEST_IMAGE_TYPES, true)
        || (int) $record['byte_size'] <= 0 || (int) $record['byte_size'] > XAR_QUEST_IMAGE_MAXIMUM_BYTES) {
        return null;
    }
    $path = privateMediaDirectory() . DIRECTORY_SEPARATOR . $record['stored_name'];
    if (!is_file($path) || filesize($path) !== (int) $record['byte_size']) return null;
    return ['path' => $path, 'type' => $record['content_type'], 'size' => (int) $record['byte_size']];
}

function questBookChangeImage(PDO $connection, array $quest, array $command, array $identity, int $expected): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $blockId = questBookReference($command['blockId'] ?? null);
    $index = array_search($blockId, array_column($quest['blocks'], 'id'), true);
    if ($index === false) questBookMissing();
    $block = $quest['blocks'][$index];
    $images = $block['images'] ?? [];
    if ($command['action'] === 'save-image') {
        $count = array_sum(array_map(static fn(array $passage): int => count($passage['images'] ?? []), $quest['blocks']));
        if (count($images) >= XAR_QUEST_MAXIMUM_IMAGES_PER_PASSAGE || $count >= XAR_QUEST_MAXIMUM_IMAGES) {
            questBookInvalid('Ce passage ou ce livre de quête contient déjà le nombre maximum d’images.');
        }
        $data = $command['image'];
        $mediaId = questBookReference($data['mediaId'] ?? null);
        $record = mediaRecord($connection, $mediaId, true, includeQuestImage: true);
        if (questBookImageFile($record) === null || $record['uploaded_by_account_id'] !== $identity['id']) {
            questBookImageMissing();
        }
        $images[] = ['id' => 'image-' . bin2hex(random_bytes(16)), 'mediaId' => $mediaId,
            'caption' => questBookText($data['caption'] ?? '', 200), 'alt' => questBookText($data['alt'] ?? '', 200)];
    } else {
        $imageId = questBookReference($command['imageId'] ?? null);
        $imageIndex = array_search($imageId, array_column($images, 'id'), true);
        if ($imageIndex === false) questBookImageMissing();
        if ($block['text'] === '' && count($images) === 1) {
            questBookInvalid('Ajoute du texte au passage avant de retirer sa dernière image.');
        }
        array_splice($images, $imageIndex, 1);
    }
    $quest['blocks'][$index]['images'] = $images;
    $quest['revision']++;
    return $quest;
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

function questBookMove(PDO $connection, array $quest, array $move, int $expected): void
{
    questBookExpectedRevision($quest['revision'], $expected);
    $category = questBookCategory($quest);
    $categoryEntries = array_values(array_filter(questBookOrderedEntries(questBookReadEntries($connection)),
        static fn(array $entry): bool => questBookCategory($entry) === $category));
    $ids = array_column($categoryEntries, 'id');
    $from = array_search($quest['id'], $ids, true);
    $to = array_search($move['targetId'], $ids, true);
    if ($from === false || $to === false || abs($from - $to) !== 1) {
        throw new QuestBookError(409, 'quest_book_conflict', 'L’ordre des quêtes a changé. Recharge le sommaire.');
    }
    questBookExpectedRevision($categoryEntries[$to]['revision'], $move['targetRevision']);
    [$categoryEntries[$from], $categoryEntries[$to]] = [$categoryEntries[$to], $categoryEntries[$from]];

    $write = $connection->prepare('UPDATE quest_book_entries SET payload = ? WHERE quest_id = ?');
    foreach ($categoryEntries as $rank => $entry) {
        if ($rank === $from || $rank === $to) $entry['revision']++;
        elseif (($entry['sortOrder'] ?? null) === $rank) continue;
        $entry['sortOrder'] = $rank;
        $write->execute([json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $entry['id']]);
    }
}

function questBookCommand(PDO $connection, array $identity, array $command): array
{
    $canManage = onlineIdentityIsGm($identity);
    $action = questBookChoice($command['action'] ?? null,
        ['save-quest', 'save-progress', 'save-note', 'save-image', 'remove-image', 'move-quest', 'share-quest']);
    if (!in_array($action, ['save-note', 'share-quest'], true) && !$canManage) {
        throw new QuestBookError(403, 'quest_book_mj_only', 'La gestion des quêtes est réservée au MJ.');
    }
    $requestId = $command['requestId'] ?? null;
    $expected = $command['expectedRevision'] ?? 0;
    $questId = questBookReference($command['questId'] ?? '', true);
    if (!is_string($requestId) || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1 || !is_int($expected) || $expected < 0
        || ($action !== 'save-quest' && $questId === '')) questBookInvalid();
    $data = match ($action) {
        'save-image' => ['blockId' => questBookReference($command['blockId'] ?? null), 'image' => $command['image'] ?? null],
        'remove-image' => ['blockId' => questBookReference($command['blockId'] ?? null), 'imageId' => questBookReference($command['imageId'] ?? null)],
        'move-quest' => $command['move'] ?? null,
        'share-quest' => $command['share'] ?? null,
        default => $command[substr($action, strlen('save-'))] ?? null,
    };
    if (!is_array($data)) questBookInvalid();
    if ($action === 'save-image' && !is_array($data['image'])) questBookInvalid();
    if ($action === 'move-quest') {
        questBookReference($data['targetId'] ?? null);
        if (!is_int($data['targetRevision'] ?? null) || $data['targetRevision'] < 0) questBookInvalid();
    }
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
        if ($action === 'share-quest') {
            if (!$canRead) questBookMissing();
            if (!questBookCanShare($current, $allowed, $identity)) {
                throw new QuestBookError(403, 'quest_book_share_forbidden', 'Seul le joueur du personnage concerné peut partager cette quête.');
            }
        }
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
            if ($action === 'move-quest') {
                questBookMove($connection, $current, $data, $expected);
            } else {
                if ($action === 'save-note') {
                    [$next, $noteId] = questBookSaveNote($current, $data, $identity, $allowed, $expected);
                } elseif ($action === 'share-quest') {
                    $next = questBookShare($current, $data, $roster, $expected);
                } elseif ($action === 'save-progress') {
                    $next = questBookSaveProgress($current, $data, $expected);
                } elseif ($action === 'save-image' || $action === 'remove-image') {
                    $next = questBookChangeImage($connection, $current, $command, $identity, $expected);
                } else {
                    $next = questBookSaveQuest($current, $data, $allowed, $expected);
                }
                $questId = $next['id'];
                $payload = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $write = $current === null
                    ? $connection->prepare('INSERT INTO quest_book_entries (payload, quest_id) VALUES (?, ?)')
                    : $connection->prepare('UPDATE quest_book_entries SET payload = ? WHERE quest_id = ?');
                $write->execute([$payload, $questId]);
                questBookSyncMediaReferences($connection, $current, $next);
            }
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

function questBookReadImage(PDO $connection, array $identity, string $questId, string $imageId): array
{
    $connection->beginTransaction();
    try {
        $quest = questBookCurrentEntry($connection, $questId);
        if ($quest === null) questBookImageMissing();
        $canManage = onlineIdentityIsGm($identity);
        $allowed = $canManage || $quest['audience'] === []
            ? [] : questBookAllowedCharacters(questBookCharacterRoster($connection), $identity);
        if (!questBookCanRead($quest, $allowed, $canManage)) questBookImageMissing();
        foreach ($quest['blocks'] as $block) {
            $image = array_column($block['images'] ?? [], null, 'id')[$imageId] ?? null;
            if ($image === null) continue;
            $file = questBookImageFile(mediaRecord($connection, $image['mediaId'], includeQuestImage: true));
            if ($file === null) questBookImageMissing();
            $connection->commit();
            return $file;
        }
        questBookImageMissing();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function serveQuestBookImage(PDO $connection, string $method, string $questId, string $imageId): never
{
    requireMethod($method, ['GET', 'HEAD']);
    $identity = requireIdentity($connection);
    try {
        $image = questBookReadImage($connection, $identity, $questId, $imageId);
    } catch (QuestBookError $error) {
        sendError($error->status, $error->getMessage(), $error->reason);
    }
    header('Content-Type: ' . $image['type']);
    header('Content-Length: ' . $image['size']);
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    if ($method === 'GET') readfile($image['path']);
    exit;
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
