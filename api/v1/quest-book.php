<?php

declare(strict_types=1);

const XAR_QUEST_IMAGE_MAXIMUM_BYTES = 5 * 1024 * 1024;
const XAR_QUEST_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const XAR_QUEST_MAXIMUM_IMAGES_PER_PASSAGE = 8;
const XAR_QUEST_MAXIMUM_IMAGES = 40;
const XAR_QUEST_HISTORY_LIMIT = 40;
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

function questBookText(mixed $value, ?int $maximum, bool $required = false): string
{
    if (!is_string($value) || str_contains($value, "\0")) questBookInvalid();
    $length = $maximum === null ? preg_match('//u', $value) : preg_match_all('/./us', $value);
    if ($length === false || ($maximum !== null && $length + preg_match_all('/[\x{10000}-\x{10ffff}]/u', $value) > $maximum)) {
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

function questBookScribeCharacter(array $quest, array $roster): ?array
{
    $character = $roster[$quest['scribe']['characterId'] ?? ''] ?? null;
    $accountId = $quest['scribe']['accountId'] ?? '';
    if ($character === null || $accountId === '' || $character['ownerId'] !== $accountId) return null;
    return questBookCanRead($quest, [$character['id'] => $character], false) ? $character : null;
}

function questBookCanWrite(?array $scribe, array $identity): bool
{
    return $scribe !== null && ($identity['effective_mode'] ?? '') === 'player' && $scribe['ownerId'] === $identity['id'];
}

function questBookWriteForbidden(): never
{
    throw new QuestBookError(403, 'quest_book_write_forbidden', 'Ce passage ou ce récit est réservé au MJ et au scribe autorisé.');
}

function questBookChapterVisibility(array $block): string
{
    $visibility = $block['visibility'] ?? 'readers';
    return in_array($visibility, ['readers', 'gm', 'selected'], true) ? $visibility : 'gm';
}

function questBookChapterAudience(array $quest, ?array $block): ?array
{
    $visibility = $block === null ? 'readers' : questBookChapterVisibility($block);
    if ($visibility === 'readers') return null;
    if ($visibility !== 'selected') return [];
    $audience = $block['audience'] ?? [];
    return $quest['audience'] === [] ? $audience
        : array_values(array_intersect($audience, [...$quest['audience'], questBookPersonalCharacterId($quest)]));
}

function questBookCanReadChapter(array $quest, array $block, array $allowed, bool $canManage): bool
{
    if ($canManage) return true;
    $audience = questBookChapterAudience($quest, $block);
    return $audience === null || array_intersect($audience, array_keys($allowed)) !== [];
}

function questBookFindChapter(array $quest, string $id): ?array
{
    return array_column($quest['blocks'], null, 'id')[$id] ?? null;
}

function questBookAuthorizeChapter(array $quest, string $id, array $allowed, bool $canManage, bool $canWrite): array
{
    $block = questBookFindChapter($quest, $id);
    if ($block === null || !questBookCanReadChapter($quest, $block, $allowed, $canManage)) questBookMissing();
    if (!$canManage && (!$canWrite || ($block['scribeEditable'] ?? false) !== true)) questBookWriteForbidden();
    return $block;
}

function questBookNoteAnchorIsHidden(array $quest, array $note, array $allowed, ?array $block): bool
{
    if (($note['hiddenAnchor'] ?? false) === true) return true;
    $audience = questBookChapterAudience($quest, $block);
    $savedAudience = $note['anchorAudience'] ?? null;
    if ($savedAudience !== null) {
        $readers = $audience ?? ($quest['audience'] !== [] ? [...$quest['audience'], questBookPersonalCharacterId($quest)]
            : array_keys($allowed));
        $audience = array_intersect($savedAudience, $readers);
    }
    return $audience !== null && array_intersect($audience, array_keys($allowed)) === [];
}

function questBookKeepEarlierNoteAudiences(array $quest): array
{
    $blocks = array_column($quest['blocks'], null, 'id');
    // Older notes need the previous chapter scope before this write can reveal them.
    foreach ($quest['notes'] as &$note) {
        if (array_key_exists('anchorAudience', $note)) continue;
        $audience = questBookChapterAudience($quest, $blocks[$note['block'] ?? ''] ?? null);
        if ($audience !== null) $note['anchorAudience'] = $audience;
    }
    unset($note);
    return $quest;
}

function questBookCanEditProgress(array $step, array $identity, bool $canManage, bool $canWrite): bool
{
    return $canManage || ($canWrite && ($step['authorId'] ?? null) === $identity['id']);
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
        $scribe = questBookScribeCharacter($quest, $characters);
        $canWrite = questBookCanWrite($scribe, $identity);
        $canShare = questBookCanShare($quest, $allowed, $identity);
        $showShareCharacters = $showShareCharacters || $canShare;
        $blocks = [];
        foreach ($quest['blocks'] as $block) {
            if (!questBookCanReadChapter($quest, $block, $allowed, $canManage)) continue;
            $images = array_map(static function (array $image): array {
                unset($image['mediaId']);
                return $image;
            }, $block['images'] ?? []);
            $scribeEditable = ($block['scribeEditable'] ?? false) === true;
            $view = ['id' => $block['id'], 'heading' => $block['heading'], 'text' => $block['text'], 'images' => $images,
                'canEdit' => $canManage || ($canWrite && $scribeEditable)];
            if ($canManage) {
                $view += ['visibility' => questBookChapterVisibility($block), 'audience' => $block['audience'] ?? [],
                    'scribeEditable' => $scribeEditable];
            }
            $blocks[$block['id']] = $view;
        }
        $notes = [];
        $allChapters = array_column($quest['blocks'], null, 'id');
        foreach ($quest['notes'] as $note) {
            $mine = $note['authorId'] === $identity['id'];
            if ($note['privacy'] === 'private' && !$mine) continue;
            if (!$canManage && questBookNoteAnchorIsHidden($quest, $note, $allowed, $allChapters[$note['block'] ?? ''] ?? null)) continue;
            unset($note['authorId'], $note['hiddenAnchor'], $note['anchorAudience']);
            $notes[] = [...$note, 'mine' => $mine];
        }
        $audience = $canManage || $canShare ? $quest['audience'] : array_values(array_intersect($quest['audience'], array_keys($allowed)));
        $progress = array_map(static function (array $step) use ($identity, $canManage, $canWrite): array {
            $canEdit = questBookCanEditProgress($step, $identity, $canManage, $canWrite);
            unset($step['authorId']);
            return [...$step, 'canEdit' => $canEdit];
        }, $quest['progress']);
        $history = $quest['history'] ?? [];
        unset($quest['sortOrder'], $quest['tone'], $quest['personalCharacterId'], $quest['scribe'], $quest['history']);
        $quests[] = [...$quest, 'category' => questBookCategory($quest),
            'sharedWithAll' => $quest['audience'] === [], 'audience' => $audience,
            'personalCharacter' => $personalCharacter === null ? null : questBookCharacterLabel($personalCharacter),
            'scribeCharacter' => $scribe === null ? null : questBookCharacterLabel($scribe),
            'canShare' => $canShare, 'canWrite' => $canWrite, 'summary' => $quest['summary'] ?? '',
            'blocks' => array_values($blocks), 'notes' => $notes, 'progress' => $progress,
            ...($canManage ? ['history' => $history] : [])];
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

// Always recheck permissions first. Hash the visible data only, before adding any command receipt.
function questBookResponse(array $result, array $identity, string $since = ''): array
{
    $viewTag = hash('sha256', json_encode([$identity['id'], $identity['effective_mode'] ?? '', $result],
        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    return $since === $viewTag ? ['ok' => true, 'unchanged' => true, 'viewTag' => $viewTag] : [...$result, 'viewTag' => $viewTag];
}

function questBookView(PDO $connection, array $identity, string $since = ''): array
{
    $connection->beginTransaction();
    try {
        $result = questBookProjection(questBookReadEntries($connection), questBookCharacterRoster($connection), $identity);
        $connection->commit();
        return questBookResponse($result, $identity, $since);
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function questBookSaveQuest(?array $current, array $data, array $characters, int $expected, string $author = 'MJ'): array
{
    questBookExpectedRevision($current['revision'] ?? 0, $expected);
    if ($current !== null) $current = questBookKeepEarlierNoteAudiences($current);
    $audience = $data['audience'] ?? null;
    $blocks = $data['blocks'] ?? null;
    if (!is_array($audience) || !array_is_list($audience) || !is_array($blocks) || !array_is_list($blocks) || $blocks === []) {
        questBookInvalid('Indique les lecteurs et ajoute au moins un passage.');
    }
    foreach ($audience as $character) {
        if (!isset($characters[questBookReference($character)])) questBookInvalid('Un des lecteurs n’est plus disponible.');
    }
    $passages = [];
    $history = $current['history'] ?? [];
    $previous = array_column($current['blocks'] ?? [], null, 'id');
    foreach ($blocks as $block) {
        if (!is_array($block)) questBookInvalid();
        $id = questBookReference($block['id'] ?? null);
        if (isset($passages[$id])) questBookInvalid('Chaque passage doit avoir un identifiant distinct.');
        $older = $previous[$id] ?? [];
        $images = $older['images'] ?? [];
        $passages[$id] = [...$older, 'id' => $id, 'heading' => questBookText($block['heading'] ?? '', 120),
            'text' => questBookText($block['text'] ?? null, null, $images === []), 'images' => $images];
        if ($older !== [] && questBookChapterTextChanged($older, $passages[$id])) {
            $history = questBookRecordHistory($history, $author, 'chapter', $id, $older['heading'], $older['text']);
        }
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
    $removedRestricted = array_filter(array_diff_key($previous, $passages),
        static fn(array $block): bool => questBookChapterVisibility($block) !== 'readers');
    $notes = $current['notes'] ?? [];
    if ($removedRestricted !== []) {
        $notes = array_map(static fn(array $note): array => isset($removedRestricted[$note['block'] ?? ''])
            ? [...$note, 'hiddenAnchor' => true] : $note, $notes);
    }
    $quest = [...($current ?? []),
        'id' => $current['id'] ?? 'quest-' . bin2hex(random_bytes(16)), 'revision' => $expected + 1,
        'title' => questBookText($data['title'] ?? null, 100, true), 'place' => questBookText($data['place'] ?? '', 70),
        'status' => questBookChoice($data['status'] ?? null, ['active', 'paused', 'done']),
        'category' => $category,
        'audience' => array_values(array_unique($audience)), 'blocks' => array_values($passages),
        'progress' => $current['progress'] ?? [], 'notes' => $notes, 'history' => $history,
    ];
    if ($category !== $previousCategory) unset($quest['sortOrder']);
    if ($personalCharacterId !== '') $quest['personalCharacterId'] = $personalCharacterId;
    else unset($quest['personalCharacterId']);
    return $quest;
}

function questBookRecordHistory(array $history, string $author, string $kind, string $blockId, string $heading, string $text): array
{
    array_unshift($history, ['id' => 'history-' . bin2hex(random_bytes(16)), 'date' => gmdate('c'), 'authorName' => $author,
        'kind' => $kind, 'blockId' => $blockId, 'heading' => $heading, 'text' => $text]);
    return array_slice($history, 0, XAR_QUEST_HISTORY_LIMIT);
}

function questBookChapterTextChanged(array $before, array $after): bool
{
    return $before['heading'] !== $after['heading'] || $before['text'] !== $after['text'];
}

function questBookSaveScribe(array $quest, array $data, array $roster, int $expected): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $id = questBookReference($data['characterId'] ?? null, true);
    if ($id === '') {
        unset($quest['scribe']);
    } else {
        $character = $roster[$id] ?? null;
        if ($character === null || $character['ownerId'] === '' || !questBookCanRead($quest, [$id => $character], false)) {
            questBookInvalid('Choisis un personnage de joueur qui peut lire cette quête.');
        }
        $quest['scribe'] = ['characterId' => $id, 'accountId' => $character['ownerId']];
    }
    $quest['revision']++;
    return $quest;
}

function questBookSaveSummary(array $quest, array $data, int $expected, string $author): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $text = questBookText($data['text'] ?? null, 4000);
    $previous = $quest['summary'] ?? '';
    if ($previous !== $text) {
        $quest['history'] = questBookRecordHistory($quest['history'] ?? [], $author, 'summary', '', '', $previous);
    }
    return [...$quest, 'summary' => $text, 'revision' => $expected + 1];
}

function questBookSaveChapter(array $quest, array $data, array $roster, string $id, ?array $current, int $expected,
    string $author, bool $canManage): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    if (!$canManage && array_intersect(['visibility', 'audience', 'scribeEditable'], array_keys($data)) !== []) {
        questBookWriteForbidden();
    }
    $images = $current['images'] ?? [];
    $block = [...($current ?? []), 'id' => $id, 'heading' => questBookText($data['heading'] ?? '', 120),
        'text' => questBookText($data['text'] ?? null, null, $images === []), 'images' => $images];
    if ($canManage) {
        $visibility = array_key_exists('visibility', $data)
            ? questBookChoice($data['visibility'], ['readers', 'gm', 'selected']) : questBookChapterVisibility($block);
        $audience = $block['audience'] ?? [];
        if (array_key_exists('audience', $data)) {
            $audience = $data['audience'];
            if (!is_array($audience) || !array_is_list($audience)) questBookInvalid();
            $players = questBookPlayerCharacters($roster);
            foreach ($audience as $character) {
                if (!isset($players[questBookReference($character)])) questBookInvalid('Un des lecteurs n’est plus disponible.');
            }
        }
        $editable = array_key_exists('scribeEditable', $data) ? $data['scribeEditable'] : ($block['scribeEditable'] ?? false);
        if (!is_bool($editable)) questBookInvalid();
        $block = [...$block, 'visibility' => $visibility,
            'audience' => $visibility === 'selected' ? array_values(array_unique($audience)) : [], 'scribeEditable' => $editable];
    } elseif ($current === null) {
        $block += ['visibility' => 'readers', 'audience' => [], 'scribeEditable' => true];
    }
    if ($current === null) {
        $quest['blocks'][] = $block;
    } else {
        $quest = questBookKeepEarlierNoteAudiences($quest);
        $index = array_search($id, array_column($quest['blocks'], 'id'), true);
        $quest['blocks'][$index] = $block;
        if (questBookChapterTextChanged($current, $block)) {
            $quest['history'] = questBookRecordHistory($quest['history'] ?? [], $author, 'chapter', $id, $current['heading'], $current['text']);
        }
    }
    $quest['revision']++;
    return $quest;
}

function questBookRestoreHistory(array $quest, array $data, int $expected, string $author): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $id = questBookReference($data['id'] ?? null);
    $snapshot = array_column($quest['history'] ?? [], null, 'id')[$id] ?? null;
    if ($snapshot === null) questBookMissing();
    if ($snapshot['kind'] === 'summary') return questBookSaveSummary($quest, $snapshot, $expected, $author);
    $blockId = $snapshot['blockId'];
    $current = questBookFindChapter($quest, $blockId);
    if ($current === null) questBookMissing();
    return questBookSaveChapter($quest, ['heading' => $snapshot['heading'], 'text' => $snapshot['text']],
        [], $blockId, $current, $expected, $author, true);
}

function questBookShare(array $quest, array $data, array $characters, int $expected): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $quest = questBookKeepEarlierNoteAudiences($quest);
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

function questBookSaveProgress(array $quest, array $data, int $expected, array $identity, string $author,
    bool $canManage, bool $canWrite): array
{
    questBookExpectedRevision($quest['revision'], $expected);
    $id = questBookReference($data['id'] ?? '', true);
    $index = $id === '' ? false : array_search($id, array_column($quest['progress'], 'id'), true);
    if ($id !== '' && $index === false) questBookMissing();
    $previous = $index === false ? null : $quest['progress'][$index];
    if ($previous !== null && !questBookCanEditProgress($previous, $identity, $canManage, $canWrite)) questBookWriteForbidden();
    $step = [...($previous ?? ['authorId' => $identity['id'], 'authorName' => $author]),
        'id' => $id !== '' ? $id : 'step-' . bin2hex(random_bytes(16)), 'date' => questBookText($data['date'] ?? null, 50, true),
        'title' => questBookText($data['title'] ?? null, 100, true), 'text' => questBookText($data['text'] ?? null, 4000, true)];
    if ($index === false) array_unshift($quest['progress'], $step);
    else $quest['progress'][$index] = $step;
    if ($canManage) $quest['status'] = questBookChoice($data['status'] ?? $quest['status'], ['active', 'paused', 'done']);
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
    $blockId = $note['block'] ?? questBookReference($data['block'] ?? '', true);
    $block = questBookFindChapter($quest, $blockId);
    if (!onlineIdentityIsGm($identity) && questBookNoteAnchorIsHidden($quest, $note ?? [], $characters, $block)) {
        questBookMissing();
    }
    questBookExpectedRevision($note['revision'] ?? 0, $expected);
    if ($note === null) {
        $characterId = questBookReference($data['characterId'] ?? '', true);
        if (($characterId === '' && !onlineIdentityIsGm($identity))
            || ($characterId !== '' && !isset($characters[$characterId]))) {
            questBookInvalid('Choisis une fiche que tu peux signer.');
        }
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
    $anchorAudience = questBookChapterAudience($quest, $block);
    $earlierAudience = $note['anchorAudience'] ?? null;
    $note['anchorAudience'] = $anchorAudience === null ? $earlierAudience
        : ($earlierAudience === null ? $anchorAudience : array_values(array_intersect($anchorAudience, $earlierAudience)));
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
        ['save-quest', 'save-progress', 'save-note', 'save-image', 'remove-image', 'move-quest', 'share-quest',
            'save-scribe', 'save-summary', 'save-chapter', 'restore-history']);
    if (!$canManage && in_array($action, ['save-quest', 'move-quest', 'save-scribe', 'restore-history'], true)) {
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
        'restore-history' => $command['history'] ?? null,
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
        $scribe = $canRead ? questBookScribeCharacter($current, $roster) : null;
        $canWrite = questBookCanWrite($scribe, $identity);
        $author = $canManage ? (string) ($identity['display_name'] ?? 'MJ') : ($scribe['name'] ?? '');
        if (!$canManage && !$canWrite && in_array($action, ['save-progress', 'save-image', 'remove-image'], true)) {
            throw new QuestBookError(403, 'quest_book_mj_only', 'La gestion des quêtes est réservée au MJ et au scribe désigné.');
        }
        if ($questId !== '' && !$canRead) questBookMissing();
        if (!$canManage && !$canWrite && in_array($action, ['save-summary', 'save-chapter'], true)) questBookWriteForbidden();
        if ($action === 'share-quest') {
            if (!questBookCanShare($current, $allowed, $identity)) {
                throw new QuestBookError(403, 'quest_book_share_forbidden', 'Seul le joueur du personnage concerné peut partager cette quête.');
            }
        }
        if (is_array($replay) && !hash_equals($replay['signature'], $signature)) {
            throw new QuestBookError(409, 'quest_book_request_conflict', 'Cette référence d’enregistrement a déjà été utilisée.');
        }
        $blockId = null;
        $chapter = null;
        if ($action === 'save-chapter') {
            $requested = questBookReference($data['id'] ?? '', true);
            $blockId = $requested !== '' ? $requested : 'chapter-' . substr(hash('sha256', $identity['id'] . ':' . $requestId), 0, 32);
            if ($requested !== '' || is_array($replay)) {
                $chapter = questBookAuthorizeChapter($current, $blockId, $allowed, $canManage, $canWrite);
            }
        } elseif ($action === 'save-image' || $action === 'remove-image') {
            questBookAuthorizeChapter($current, $data['blockId'], $allowed, $canManage, $canWrite);
        }
        if (is_array($replay)) {
            if (!$canRead) questBookMissing();
            $questId = $replay['quest_id'];
            $noteId = $replay['note_id'];
            if (!$canManage && $action === 'save-note' && $noteId !== null) {
                $note = array_column($current['notes'], null, 'id')[$noteId] ?? null;
                if ($note === null || $note['authorId'] !== $identity['id']
                    || questBookNoteAnchorIsHidden($current, $note, $allowed,
                        questBookFindChapter($current, $note['block'] ?? ''))) questBookMissing();
            }
            if (!$canManage && $action === 'save-progress' && !empty($data['id'])) {
                $step = array_column($current['progress'], null, 'id')[$data['id']] ?? null;
                if ($step === null) questBookMissing();
                if (!questBookCanEditProgress($step, $identity, false, $canWrite)) questBookWriteForbidden();
            }
        } else {
            $noteId = null;
            if ($action === 'move-quest') {
                questBookMove($connection, $current, $data, $expected);
            } else {
                if ($action === 'save-note') {
                    [$next, $noteId] = questBookSaveNote($current, $data, $identity, $allowed, $expected);
                } elseif ($action === 'share-quest') {
                    $next = questBookShare($current, $data, $roster, $expected);
                } elseif ($action === 'save-progress') {
                    $next = questBookSaveProgress($current, $data, $expected, $identity, $author, $canManage, $canWrite);
                } elseif ($action === 'save-scribe') {
                    $next = questBookSaveScribe($current, $data, $roster, $expected);
                } elseif ($action === 'save-summary') {
                    $next = questBookSaveSummary($current, $data, $expected, $author);
                } elseif ($action === 'save-chapter') {
                    $next = questBookSaveChapter($current, $data, $roster, $blockId, $chapter, $expected, $author, $canManage);
                } elseif ($action === 'restore-history') {
                    $next = questBookRestoreHistory($current, $data, $expected, $author);
                } elseif ($action === 'save-image' || $action === 'remove-image') {
                    $next = questBookChangeImage($connection, $current, $command, $identity, $expected);
                } else {
                    $next = questBookSaveQuest($current, $data, $allowed, $expected, $author);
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
        return [...questBookResponse($result, $identity), 'questId' => $questId, ...($noteId !== null ? ['noteId' => $noteId] : []),
            ...($blockId !== null ? ['blockId' => $blockId] : [])];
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
        foreach ($quest['blocks'] as $block) {
            $image = array_column($block['images'] ?? [], null, 'id')[$imageId] ?? null;
            if ($image === null) continue;
            $allowed = !$canManage && ($quest['audience'] !== [] || questBookChapterVisibility($block) === 'selected')
                ? questBookAllowedCharacters(questBookCharacterRoster($connection), $identity) : [];
            if (!questBookCanRead($quest, $allowed, $canManage) || !questBookCanReadChapter($quest, $block, $allowed, $canManage)) {
                questBookImageMissing();
            }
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

function questBookAuthorizeImageUpload(PDO $connection, array $identity, mixed $questId, mixed $blockId): void
{
    if (onlineIdentityIsGm($identity)) return;
    if ($questId === null || $blockId === null) {
        throw new QuestBookError(403, 'quest_book_mj_only', 'Choisis un passage que tu peux illustrer.');
    }
    $questId = questBookReference($questId);
    $blockId = questBookReference($blockId);
    $connection->beginTransaction();
    try {
        $quest = questBookCurrentEntry($connection, $questId);
        $roster = questBookCharacterRoster($connection);
        $allowed = questBookAllowedCharacters($roster, $identity);
        if ($quest === null || !questBookCanRead($quest, $allowed, false)) questBookMissing();
        $canWrite = questBookCanWrite(questBookScribeCharacter($quest, $roster), $identity);
        questBookAuthorizeChapter($quest, $blockId, $allowed, false, $canWrite);
        $connection->commit();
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
            : questBookView($connection, $identity, is_string($_GET['since'] ?? null) ? $_GET['since'] : '');
        sendJson(200, $result, $headOnly);
    } catch (QuestBookError $error) {
        sendError($error->status, $error->getMessage(), $error->reason);
    }
}
