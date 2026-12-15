<?php

declare(strict_types=1);
require_once __DIR__ . '/private-table.php';
require_once __DIR__ . '/wallet-creatures.php';
require_once __DIR__.'/friendly-fire.php';
require_once __DIR__.'/attack-knockback.php';
require_once __DIR__.'/attack-approach.php';
require_once __DIR__.'/combat-undo.php';
require_once __DIR__.'/effect-formula.php';
require_once __DIR__.'/terrain-effects.php';
require_once __DIR__.'/health-state.php';
require_once __DIR__ . '/character-statistics.php';
require_once __DIR__ . '/character-lore.php';
require_once __DIR__ . "/damage-guard.php";
require_once __DIR__ . '/elemental-resistances.php';
require_once __DIR__ . '/impact-bleeding.php';
require_once __DIR__ . "/ongoing-effects.php";
require_once __DIR__ . '/device-runtime.php';
require_once __DIR__.'/contact-effect-zones-online.php';
require_once __DIR__ . '/luck-reset.php';
require_once __DIR__ . '/special-success.php';
require_once __DIR__ . '/light-glow.php';
require_once __DIR__ . '/diagnostic-collection.php';
require_once __DIR__ . '/simple-weapon-ability.php';
require_once __DIR__ . '/timed-attack-penalty.php';
require_once __DIR__ . '/movement-effect-projection.php';
require_once __DIR__ . '/area-cast-authority.php';
require_once __DIR__.'/targeted-attack-authority.php';
require_once __DIR__.'/total-opposition.php';
require_once __DIR__.'/attack-series.php';
require_once __DIR__.'/planned-strikes.php';
require_once __DIR__.'/monster-reinforcement.php';
require_once __DIR__.'/blood-tracking.php';

const XAR_CONNECTION_SECONDS = 45;
const XAR_MEDIA_MAXIMUM_BYTES = 300 * 1024 * 1024;
const XAR_ABILITY_SOUND_MAXIMUM_UPLOAD_BYTES = 500 * 1024;
const XAR_ABILITY_SOUND_MAXIMUM_UPLOAD_DURATION_MILLISECONDS = 5000;
const XAR_MEDIA_MAINTENANCE_CANDIDATES = 5;
const XAR_SSE_MINIMUM_POLL_MICROSECONDS = 250000;
const XAR_SSE_MAXIMUM_POLL_MICROSECONDS = 750000;
const XAR_SSE_STREAM_LIFETIME_SECONDS = 0.75;
const XAR_SSE_FLUSH_PADDING_BYTES = 8192;
const XAR_IDENTITY_OWNERSHIP_REPAIR_VERSION = 6;
const XAR_ATTACK_RECEIPT_TTL_MILLISECONDS = 24 * 60 * 60 * 1000;
const XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS = 24 * 60 * 60 * 1000;

function onlineReservedHealthCondition(string $value): bool
{
    return in_array(onlineConditionKey($value), ['mort', 'morte', 'dead', 'critique', 'critical', 'ko', 'k.o.', 'k o', 'syncope'], true);
}

function normalizeOnlineCondition(mixed $value): string
{
    if (!is_string($value) || str_contains($value, "\0") || preg_match('/^.{0,240}/us', trim($value), $match) !== 1) return '';
    $label = $match[0];
    if (onlineReservedHealthCondition($label)) return '';
    $aliases = [
        'nausee' => 'Nausée', 'nausea' => 'Nausée', 'nauseated' => 'Nausée',
        'poisoned' => 'Empoisonné',
        'empoisonne' => 'Empoisonné',
        'empoisonnee' => 'Empoisonné',
        'poison' => 'Empoisonné',
        'burning' => 'Enflammé',
        'enflamme' => 'Enflammé',
        'enflammee' => 'Enflammé',
        'enflame' => 'Enflammé',
        'enflamee' => 'Enflammé',
        'brule' => 'Enflammé',
        'brulee' => 'Enflammé',
        'en feu' => 'Enflammé',
        'glace' => 'Glacé',
        'glacee' => 'Glacé',
        'gele' => 'Glacé',
        'gelee' => 'Glacé',
        'congele' => 'Glacé',
        'congelee' => 'Glacé',
        'gel' => 'Glacé',
        'frozen' => 'Glacé',
        'freezing' => 'Glacé',
        'chilled' => 'Glacé',
        'petrified' => 'Pétrifié',
        'petrifie' => 'Pétrifié',
        'petrifiee' => 'Pétrifié',
        'paralyzed' => 'Paralysé',
        'paralyse' => 'Paralysé',
        'paralysee' => 'Paralysé',
        'paralise' => 'Paralysé',
        'paralisee' => 'Paralysé',
        'paralyse · venin' => XAR_VENOM_PARALYSIS_LABEL,
        'poison paralysant' => XAR_VENOM_PARALYSIS_LABEL,
        'venin paralysant' => XAR_VENOM_PARALYSIS_LABEL,
        'empoisonnement paralysant' => XAR_VENOM_PARALYSIS_LABEL,
        'paralysie due au poison' => XAR_VENOM_PARALYSIS_LABEL,
        'paralysie due au venin' => XAR_VENOM_PARALYSIS_LABEL,
        'paralyse venin' => XAR_VENOM_PARALYSIS_LABEL,
        'paralyzing poison' => XAR_VENOM_PARALYSIS_LABEL,
        'paralyzing venom' => XAR_VENOM_PARALYSIS_LABEL,
        'sleeping' => 'Endormi',
        'endormi' => 'Endormi',
        'endormie' => 'Endormi',
        'endormis' => 'Endormi',
        'endormies' => 'Endormi',
        'sommeil' => 'Endormi',
        'asleep' => 'Endormi',
        'restrained' => 'Restreint',
        'restreint' => 'Restreint',
        'restreinte' => 'Restreint',
        'unconscious' => 'Inconscient',
        'inconscient' => 'Inconscient',
        'inconsciente' => 'Inconscient',
        'blinded' => 'Aveuglé',
        'aveugle' => 'Aveuglé',
        'aveuglee' => 'Aveuglé',
        'blind' => 'Aveuglé',
        'deafened' => 'Assourdi',
        'assourdi' => 'Assourdi',
        'assourdie' => 'Assourdi',
        'sourd' => 'Assourdi',
        'sourde' => 'Assourdi',
        'stunned' => 'Étourdi',
        'etourdi' => 'Étourdi',
        'etourdie' => 'Étourdi',
        'sonne' => 'Étourdi',
        'sonnee' => 'Étourdi',
        'assomme' => 'Étourdi',
        'assommee' => 'Étourdi',
        'assommes' => 'Étourdi',
        'assommees' => 'Étourdi',
        'frightened' => 'Effrayé',
        'effraye' => 'Effrayé',
        'effrayee' => 'Effrayé',
        'apeure' => 'Effrayé',
        'apeuree' => 'Effrayé',
        'terrifie' => 'Effrayé',
        'terrifiee' => 'Effrayé',
        'charmed' => 'Charmé',
        'charme' => 'Charmé',
        'charmee' => 'Charmé',
        'influenced' => 'Influencé',
        'influence' => 'Influencé',
        'influencee' => 'Influencé',
        'confused' => 'Confus',
        'confus' => 'Confus',
        'confuse' => 'Confus',
        'confusion' => 'Confus',
        'frenesie' => 'Frénésie', 'frenzy' => 'Frénésie',
        'provocation' => 'Provocation', 'provoque' => 'Provocation', 'provoquee' => 'Provocation', 'taunt' => 'Provocation', 'taunted' => 'Provocation',
        'rage' => 'Rage',
        'desoriente' => 'Confus',
        'desorientee' => 'Confus',
        'prone' => 'À terre',
        'a terre' => 'À terre',
        'renverse' => 'À terre',
        'renversee' => 'À terre',
        'grappled' => 'Agrippé',
        'agrippe' => 'Agrippé',
        'agrippee' => 'Agrippé',
        'saisi' => 'Agrippé',
        'saisie' => 'Agrippé',
        'immobilized' => 'Immobilisé',
        'immobilise' => 'Immobilisé',
        'immobilisee' => 'Immobilisé',
        'hindered' => 'Entravé',
        'entrave' => 'Entravé',
        'entravee' => 'Entravé',
        'slowed' => 'Ralenti',
        'ralenti' => 'Ralenti',
        'ralentie' => 'Ralenti',
        'lenteur' => 'Ralenti',
        'exhausted' => 'Épuisé',
        'epuise' => 'Épuisé',
        'epuisee' => 'Épuisé',
        'fatigue' => 'Épuisé',
        'fatiguee' => 'Épuisé',
        'weakened' => 'Affaibli',
        'affaibli' => 'Affaibli',
        'affaiblie' => 'Affaibli',
        'faiblesse' => 'Affaibli',
        'disarmed' => 'Désarmé',
        'desarme' => 'Désarmé',
        'desarmee' => 'Désarmé',
        'silenced' => 'Muet',
        'muet' => 'Muet',
        'muette' => 'Muet',
        'silence' => 'Muet',
        'invisible' => 'Invisible',
        'invisibility' => 'Invisible',
        'bleeding' => 'Saignement',
        'cible'=>'Cible','target'=>'Cible',
        'saignement' => 'Saignement',
        'saigne' => 'Saignement',
        'hemorragie' => 'Saignement',
    ];
    return $aliases[onlineConditionKey($label)] ?? $label;
}

function normalizeOnlineConditions(mixed $value, mixed $legacy = ''): array
{
    $source = is_array($value) ? $value : preg_split('/[,;\r\n]+/u', is_string($value) ? $value : (is_string($legacy) ? $legacy : ''));
    $conditions = [];
    $seen = [];
    foreach (is_array($source) ? $source : [] as $entry) {
        $label = normalizeOnlineCondition($entry);
        $key = onlineConditionKey($label);
        if ($label === '' || isset($seen[$key])) continue;
        $seen[$key] = true;
        $conditions[] = $label;
        if (count($conditions) >= 100) break;
    }
    return $conditions;
}

function onlineConditionKeys(array $conditions): array
{
    $keys = array_map('onlineConditionKey', $conditions);
    sort($keys, SORT_STRING);
    return $keys;
}

function mergeOnlineConditionPatch(PDO $connection, array $current, array $patch, ?callable $avoided = null): array
{
    if (!array_key_exists('conditions', $patch)) return $patch;
    if (!validApplicationConditions($patch['conditions'])) rejectOnlineCommand($connection, 400, 'Liste d’effets invalide.', 'invalid_conditions');
    $wanted = normalizeOnlineConditions($patch['conditions']);
    $existing = normalizeOnlineConditions($current['conditions'] ?? []);
    $currentKeys = array_fill_keys(onlineConditionKeys($existing), true);
    $statusTarget = [...$current, 'elementalResistances' => array_replace(
        is_array($current['elementalResistances'] ?? null) ? $current['elementalResistances'] : [],
        is_array($patch['elementalResistances'] ?? null) ? $patch['elementalResistances'] : [])];
    $wanted = array_values(array_filter($wanted, static fn (string $label): bool => isset($currentKeys[onlineConditionKey($label)])
        || !applicationElementalConditionSuppressed($statusTarget, $label)));
    if (onlineConditionKeys($wanted) === onlineConditionKeys($existing)) {
        $patch['conditions'] = $existing;
        return $patch;
    }
    if (!array_key_exists('conditionsBase', $patch) || !validApplicationConditions($patch['conditionsBase'])) {
        rejectOnlineCommand($connection, 409, 'Les effets ont pu changer entre-temps. Rechargez la fiche puis ajoutez ou retirez chaque effet.', 'conditions_base_required');
    }
    $base = normalizeOnlineConditions($patch['conditionsBase']);
    $baseKeys = array_fill_keys(onlineConditionKeys($base), true);
    $wantedKeys = array_fill_keys(onlineConditionKeys($wanted), true);
    $merged = array_values(array_filter($existing, static fn (string $condition): bool => !isset($baseKeys[onlineConditionKey($condition)]) || isset($wantedKeys[onlineConditionKey($condition)])));
    $mergedKeys = array_fill_keys(onlineConditionKeys($merged), true);
    foreach ($wanted as $condition) {
        $key = onlineConditionKey($condition);
        if (!isset($baseKeys[$key]) && !isset($mergedKeys[$key]) && !($avoided && $avoided($statusTarget,$condition))) {
            $merged[] = $condition;
            $mergedKeys[$key] = true;
        }
    }
    if (count($merged) > 100) rejectOnlineCommand($connection, 409, 'La fusion dépasse la limite de 100 effets.', 'condition_capacity_reached');
    $patch['conditions'] = $merged;
    return $patch;
}

function onlineResourceNumber(mixed $value): int|float
{
    return is_numeric($value) && is_finite((float) $value) ? 0 + $value : 0;
}

function onlineTokenIsDead(array $token, bool $playerControlled): bool
{
    return onlineHealthState($token['hp'] ?? null, $token['maxHp'] ?? null, $playerControlled, onlineManualDeath($token))['code'] === 'dead';
}

function onlineTokenVisionDistance(array $token, ?array $character = null): int
{
    $usesSheet = unitUsesCharacterSheet($token);
    return normalizeApplicationVisionDistance($usesSheet && $character !== null ? ($character['visionDistance'] ?? null) : ($token['visionDistance'] ?? null));
}

function onlineTokenDarkVision(array $token, ?array $character = null): string
{
    $usesSheet = unitUsesCharacterSheet($token);
    return normalizeApplicationDarkVision($usesSheet && $character !== null
        ? ($character['darkVision'] ?? null) : ($token['darkVision'] ?? null));
}

function onlineDiceAppearance(array $token, bool $playerControlled = false, ?array $character = null): array
{
    if (!$playerControlled) return ($token['frameVariant'] ?? '') === 'boss'
        ? ['color' => '#000000', 'foreground' => '#ffffff']
        : ['color' => '#caa765', 'foreground' => '#29182b'];
    $color = (string) ($character['color'] ?? $token['color'] ?? '#8d72cb');
    if (preg_match('/^#[0-9a-f]{6}$/iD', $color) !== 1) $color = '#8d72cb';
    $red = hexdec(substr($color, 1, 2));
    $green = hexdec(substr($color, 3, 2));
    $blue = hexdec(substr($color, 5, 2));
    return ['color' => strtolower($color), 'foreground' => (299 * $red + 587 * $green + 114 * $blue) >= 128000 ? '#000000' : '#ffffff'];
}

function publicOnlineDiceAppearance(mixed $value): array
{
    if (!is_array($value)) return [];
    foreach (['color', 'foreground'] as $key) if (!is_string($value[$key] ?? null) || preg_match('/^#[0-9a-f]{6}$/iD', $value[$key]) !== 1) return [];
    return ['color' => strtolower($value['color']), 'foreground' => strtolower($value['foreground'])];
}

function onlineUtf8ByteSlice(string $value, int $maximum): string
{
    $bounded = substr($value, 0, $maximum);
    // Preserve the existing byte bound without splitting an accented character or emoji.
    while ($bounded !== '' && preg_match('//u', $bounded) !== 1) $bounded = substr($bounded, 0, -1);
    return $bounded;
}

function onlinePersistedLayerId(array $value): ?string
{
    if (!array_key_exists('layerId', $value)) return 'ground';
    $layerId = trim((string) $value['layerId']);
    return in_array($layerId, ['basement', 'ground', 'upper'], true) ? $layerId : null;
}

function onlineMapRollVisible(array $roll, string $sceneId, string $activeLayerId, array $visibleTokenIds): bool
{
    if (!is_array($roll['mapEvent'] ?? null)) {
        return empty($roll['sourceTokenId']) || ((empty($roll['sourceSceneId']) || (string) $roll['sourceSceneId'] === $sceneId)
            && in_array((string) $roll['sourceTokenId'], $visibleTokenIds, true));
    }
    $event = $roll['mapEvent'];
    if ($sceneId === '' || (string) ($event['sceneId'] ?? '') !== $sceneId) return false;
    if (!in_array($activeLayerId, ['basement', 'ground', 'upper'], true)) return false;
    // Events created before map levels existed belong to the historical ground
    // level. Explicit but invalid layer data is rejected instead of being
    // silently projected on the currently selected level.
    $eventLayerId = onlinePersistedLayerId($event);
    if ($eventLayerId === null || $eventLayerId !== $activeLayerId) return false;
    if (($event['kind'] ?? '') === 'damage' && (($event['applied'] ?? false) !== true || (float) ($event['value'] ?? 0) <= 0)) return false;
    $ids = [];
    foreach (['tokenId', 'sourceTokenId', 'targetTokenId', 'anchorTokenId'] as $key) {
        if (isset($event[$key]) && (string) $event[$key] !== '') $ids[] = (string) $event[$key];
    }
    if ($ids === []) return false;
    if (isset($event['attackId']) && (trim((string) ($event['sourceTokenId'] ?? '')) === '' || trim((string) ($event['targetTokenId'] ?? '')) === '')) return false;
    foreach ($ids as $id) if (!in_array($id, $visibleTokenIds, true)) return false;
    return true;
}

function requireIdentity(PDO $connection, bool $withInbox = false): array
{
    $identity = resolveSession($connection, requestSessionToken(), true, $withInbox);
    if (!is_array($identity)) {
        sendError(401, 'Connexion requise.', 'authentication_required');
    }
    return $identity;
}

function jsonColumn(mixed $value, array $fallback = []): array
{
    if (is_array($value)) {
        return $value;
    }
    if (!is_string($value) || $value === '') {
        return $fallback;
    }
    try {
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        return is_array($decoded) ? $decoded : $fallback;
    } catch (JsonException) {
        return $fallback;
    }
}

function decodeSettingsEncryptionKey(mixed $value): string
{
    $encoded = trim((string) $value);
    if (preg_match('/^[a-fA-F0-9]{64}$/D', $encoded) === 1) {
        $decoded = hex2bin($encoded);
        return is_string($decoded) ? $decoded : '';
    }
    $decoded = base64_decode($encoded, true);
    return is_string($decoded) && strlen($decoded) === 32 ? $decoded : '';
}

function configuredSettingsEncryptionKey(array $configuration): string
{
    $configured = decodeSettingsEncryptionKey($configuration['security']['settingsEncryptionKey'] ?? '');
    if (strlen($configured) === 32) {
        return $configured;
    }
    $environment = decodeSettingsEncryptionKey(getenv('XAR_REGIE_SETTINGS_ENCRYPTION_KEY'));
    if (strlen($environment) === 32) {
        return $environment;
    }
    $path = settingsEncryptionKeyFilePath();
    if ($path === '' || !is_file($path) || !is_readable($path)) {
        return '';
    }
    $persisted = decodeSettingsEncryptionKey(file_get_contents($path));
    return strlen($persisted) === 32 ? $persisted : '';
}

function settingsEncryptionKeyFilePath(): string
{
    $configPath = privateConfigPath();
    $documentRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($configPath === null || $documentRoot === false) {
        return '';
    }
    $privateDirectory = realpath(dirname($configPath));
    if ($privateDirectory === false) {
        return '';
    }
    $documentPrefix = rtrim($documentRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $privatePrefix = rtrim($privateDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if ($privateDirectory === $documentRoot || str_starts_with($privatePrefix, $documentPrefix)) {
        return '';
    }
    return $privateDirectory . DIRECTORY_SEPARATOR . 'settings-encryption.key';
}

function createPrivateSettingsEncryptionKey(array $configuration): string
{
    $existing = configuredSettingsEncryptionKey($configuration);
    if (strlen($existing) === 32) {
        return $existing;
    }
    $path = settingsEncryptionKeyFilePath();
    if ($path === '') {
        return '';
    }
    $lock = fopen($path . '.lock', 'c');
    if ($lock === false) {
        return '';
    }
    try {
        @chmod($path . '.lock', 0600);
        if (!flock($lock, LOCK_EX)) {
            return '';
        }
        $persisted = is_file($path) && is_readable($path)
            ? decodeSettingsEncryptionKey(file_get_contents($path))
            : '';
        if (strlen($persisted) === 32) {
            return $persisted;
        }
        $key = random_bytes(32);
        $temporary = tempnam(dirname($path), 'xar-settings-key-');
        if (!is_string($temporary)) {
            return '';
        }
        $written = file_put_contents($temporary, base64_encode($key) . "\n", LOCK_EX);
        @chmod($temporary, 0600);
        if ($written === false || !rename($temporary, $path)) {
            @unlink($temporary);
            return '';
        }
        @chmod($path, 0600);
        return $key;
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function requireWritableSettingsEncryption(array $configuration): void
{
    if (strlen(createPrivateSettingsEncryptionKey($configuration)) !== 32) {
        sendError(
            503,
            'La clé privée de chiffrement des réglages n’a pas pu être créée hors du dossier public.',
            'settings_encryption_key_required'
        );
    }
}

function previousSettingsEncryptionKeys(array $configuration): array
{
    $values = $configuration['security']['previousSettingsEncryptionKeys'] ?? [];
    if (!is_array($values)) {
        return [];
    }
    return array_values(array_filter(
        array_map(static fn (mixed $value): string => decodeSettingsEncryptionKey($value), array_slice($values, 0, 4)),
        static fn (string $key): bool => strlen($key) === 32
    ));
}

function legacySettingsEncryptionKey(array $configuration): string
{
    $password = (string) ($configuration['database']['password'] ?? '');
    return $password === '' ? '' : hash_hkdf('sha256', $password, 32, 'xar-tsaroth-regie-settings-v1');
}

function decryptSettingsSecrets(array $configuration, ?array $record): array
{
    if (!is_array($record) || empty($record['encrypted_secrets'])) {
        return [];
    }
    $keys = array_values(array_unique(array_filter([
        configuredSettingsEncryptionKey($configuration),
        ...previousSettingsEncryptionKeys($configuration),
        legacySettingsEncryptionKey($configuration),
    ], static fn (string $key): bool => strlen($key) === 32)));
    foreach ($keys as $key) {
        $plain = openssl_decrypt(
            (string) $record['encrypted_secrets'],
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            (string) ($record['secret_nonce'] ?? ''),
            (string) ($record['secret_tag'] ?? '')
        );
        if (is_string($plain)) {
            return jsonColumn($plain);
        }
    }
    throw new RuntimeException('settings_decryption_failed');
}

function encryptSettingsSecrets(array $configuration, array $secrets): array
{
    $nonce = random_bytes(12);
    $tag = '';
    $key = configuredSettingsEncryptionKey($configuration);
    if (strlen($key) !== 32) {
        throw new RuntimeException('settings_encryption_key_required');
    }
    $plain = json_encode($secrets, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $ciphertext = openssl_encrypt(
        $plain,
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag
    );
    if (!is_string($ciphertext) || strlen($tag) !== 16) {
        throw new RuntimeException('settings_encryption_failed');
    }
    return ['ciphertext' => $ciphertext, 'nonce' => $nonce, 'tag' => $tag];
}

function settingsRecord(PDO $connection, bool $forUpdate = false): ?array
{
    $statement = $connection->query(
        'SELECT revision, public_payload, encrypted_secrets, secret_nonce, secret_tag '
        . 'FROM regie_settings WHERE singleton_id = 1' . ($forUpdate ? ' FOR UPDATE' : '')
    );
    $record = $statement === false ? false : $statement->fetch();
    return is_array($record) ? $record : null;
}

function writeSettingsRecord(
    PDO $connection,
    array $configuration,
    array $record,
    array $public,
    array $secrets,
    string $accountId
): int {
    $encrypted = encryptSettingsSecrets($configuration, $secrets);
    $nextRevision = (int) ($record['revision'] ?? 0) + 1;
    $statement = $connection->prepare(
        'INSERT INTO regie_settings '
        . '(singleton_id, revision, public_payload, encrypted_secrets, secret_nonce, secret_tag, updated_by_account_id) '
        . 'VALUES (1, :revision, :public_payload, :encrypted_secrets, :secret_nonce, :secret_tag, :updated_by) '
        . 'ON DUPLICATE KEY UPDATE revision = VALUES(revision), public_payload = VALUES(public_payload), '
        . 'encrypted_secrets = VALUES(encrypted_secrets), secret_nonce = VALUES(secret_nonce), '
        . 'secret_tag = VALUES(secret_tag), updated_by_account_id = VALUES(updated_by_account_id)'
    );
    $statement->bindValue(':revision', $nextRevision, PDO::PARAM_INT);
    $statement->bindValue(':public_payload', json_encode($public, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    $statement->bindValue(':encrypted_secrets', $encrypted['ciphertext'], PDO::PARAM_LOB);
    $statement->bindValue(':secret_nonce', $encrypted['nonce'], PDO::PARAM_LOB);
    $statement->bindValue(':secret_tag', $encrypted['tag'], PDO::PARAM_LOB);
    $statement->bindValue(':updated_by', $accountId);
    $statement->execute();
    return $nextRevision;
}

function validDiscordWebhook(string $value): bool
{
    if ($value === '' || strlen($value) > 2048 || preg_match('/[\x00\r\n]/', $value) === 1) {
        return false;
    }
    $parts = parse_url($value);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $path = (string) ($parts['path'] ?? '');
    return ($parts['scheme'] ?? '') === 'https'
        && in_array($host, ['discord.com', 'www.discord.com', 'discordapp.com'], true)
        && preg_match('#^/api/webhooks/[^/]+/[^/]+/?$#', $path) === 1;
}

function publicSettings(array $record, array $secrets): array
{
    $payload = jsonColumn($record['public_payload'] ?? null, [
        'discord' => [
            'images' => ['enabled' => false],
            'dice' => ['enabled' => false],
            'journal' => ['enabled' => false],
        ],
    ]);
    foreach (['images', 'dice', 'journal'] as $target) {
        $payload['discord'][$target] = [
            'enabled' => (bool) ($payload['discord'][$target]['enabled'] ?? false),
            'configured' => isset($secrets['discord'][$target]) && $secrets['discord'][$target] !== '',
        ];
    }
    return [
        'revision' => (int) ($record['revision'] ?? 0),
        'discord' => $payload['discord'],
        'storage' => ['authority' => 'online', 'origin' => 'https://regie-xar-tsaroth.fr'],
    ];
}

function readOnlineSettings(PDO $connection, array $configuration): array
{
    $record = settingsRecord($connection) ?? ['revision' => 0, 'public_payload' => '{}'];
    return publicSettings($record, decryptSettingsSecrets($configuration, $record));
}

function readOnlineDiscordStatus(PDO $connection, array $configuration, bool $headOnly = false): never
{
    requireGmIdentity($connection);
    $settings = readOnlineSettings($connection, $configuration);
    sendJson(200, ['ok' => true, 'discord' => $settings['discord']], $headOnly);
}

function updateOnlineSettings(PDO $connection, array $configuration): never
{
    $identity = requireAdministratorIdentity($connection);
    requireWritableSettingsEncryption($configuration);
    $payload = readJsonBody(65536);
    $connection->beginTransaction();
    try {
        $record = settingsRecord($connection, true) ?? ['revision' => 0, 'public_payload' => '{}'];
        $public = jsonColumn($record['public_payload'] ?? null);
        $secrets = decryptSettingsSecrets($configuration, $record);
        $public['discord'] ??= [];
        $secrets['discord'] ??= [];
        foreach (['images', 'dice', 'journal'] as $target) {
            $entry = $payload['discord'][$target] ?? [];
            if (!is_array($entry)) {
                throw new InvalidArgumentException('Réglage Discord invalide.');
            }
            $enabled = ($entry['enabled'] ?? false) === true;
            $value = trim((string) ($entry['value'] ?? ''));
            if ($value !== '' && !validDiscordWebhook($value)) {
                throw new InvalidArgumentException('Le webhook Discord est invalide.');
            }
            if ($value !== '') {
                $secrets['discord'][$target] = $value;
            }
            $public['discord'][$target] = ['enabled' => $enabled];
        }
        writeSettingsRecord($connection, $configuration, $record, $public, $secrets, (string) $identity['id']);
        $connection->commit();
    } catch (InvalidArgumentException $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        sendError(400, $error->getMessage(), 'invalid_settings');
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
    sendJson(200, ['ok' => true, 'settings' => readOnlineSettings($connection, $configuration)]);
}

function normalizedBridgeConversationUrl(mixed $value): string
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return '';
    }
    $parts = parse_url($raw);
    $path = (string) ($parts['path'] ?? '');
    if (($parts['scheme'] ?? '') !== 'https' || strtolower((string) ($parts['host'] ?? '')) !== 'chatgpt.com'
        || preg_match('#(?:^|/)c/[A-Za-z0-9_-]+#', $path, $match, PREG_OFFSET_CAPTURE) !== 1) {
        throw new InvalidArgumentException('Une conversation ChatGPT est invalide.');
    }
    $matched = (string) $match[0][0];
    $offset = (int) $match[0][1];
    return 'https://chatgpt.com' . substr($path, 0, $offset + strlen($matched));
}

function cleanBridgeConversations(mixed $value): array
{
    $fallback = [
        'characters' => ['id' => 'characters', 'label' => 'Personnages & portraits', 'url' => ''],
        'scenes' => ['id' => 'scenes', 'label' => 'Scènes, décors & cartes', 'url' => ''],
    ];
    $incoming = [];
    if (is_array($value)) {
        foreach ($value as $entry) {
            if (is_array($entry) && isset($fallback[(string) ($entry['id'] ?? '')])) {
                $incoming[(string) $entry['id']] = $entry;
            }
        }
    }
    foreach ($fallback as $id => &$entry) {
        $candidate = $incoming[$id] ?? [];
        $entry['label'] = substr(trim((string) ($candidate['label'] ?? $entry['label'])), 0, 80) ?: $entry['label'];
        $entry['url'] = normalizedBridgeConversationUrl($candidate['url'] ?? '');
    }
    unset($entry);
    return array_values($fallback);
}

function bridgeSettingsPayload(array $record, array $secrets): array
{
    $public = jsonColumn($record['public_payload'] ?? null);
    $pairingToken = (string) ($secrets['chatgptBridge']['pairingToken'] ?? '');
    return [
        'pairingToken' => $pairingToken,
        'conversations' => cleanBridgeConversations($public['chatgptBridge']['conversations'] ?? []),
    ];
}

function readBridgeSettings(PDO $connection, array $configuration, array $identity): array
{
    $record = settingsRecord($connection) ?? ['revision' => 0, 'public_payload' => '{}'];
    $secrets = decryptSettingsSecrets($configuration, $record);
    $current = bridgeSettingsPayload($record, $secrets);
    if (preg_match('/^[a-f0-9]{64}$/', $current['pairingToken']) === 1) {
        return $current;
    }
    requireWritableSettingsEncryption($configuration);
    $connection->beginTransaction();
    try {
        $record = settingsRecord($connection, true) ?? ['revision' => 0, 'public_payload' => '{}'];
        $public = jsonColumn($record['public_payload'] ?? null);
        $secrets = decryptSettingsSecrets($configuration, $record);
        $secrets['chatgptBridge']['pairingToken'] ??= bin2hex(random_bytes(32));
        $public['chatgptBridge']['conversations'] = cleanBridgeConversations($public['chatgptBridge']['conversations'] ?? []);
        writeSettingsRecord($connection, $configuration, $record, $public, $secrets, (string) $identity['id']);
        $connection->commit();
        return bridgeSettingsPayload(['public_payload' => $public], $secrets);
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function updateBridgeSettings(PDO $connection, array $configuration): never
{
    $identity = requireGmIdentity($connection);
    requireWritableSettingsEncryption($configuration);
    $payload = readJsonBody(65536);
    try {
        $conversations = cleanBridgeConversations($payload['conversations'] ?? []);
        $pairingToken = strtolower(trim((string) ($payload['pairingToken'] ?? '')));
        if (preg_match('/^[a-f0-9]{64}$/', $pairingToken) !== 1) {
            throw new InvalidArgumentException('Le code d’appairage du pont est invalide.');
        }
    } catch (InvalidArgumentException $error) {
        sendError(400, $error->getMessage(), 'invalid_bridge_settings');
    }
    $connection->beginTransaction();
    try {
        $record = settingsRecord($connection, true) ?? ['revision' => 0, 'public_payload' => '{}'];
        $public = jsonColumn($record['public_payload'] ?? null);
        $secrets = decryptSettingsSecrets($configuration, $record);
        $public['chatgptBridge']['conversations'] = $conversations;
        $secrets['chatgptBridge']['pairingToken'] = $pairingToken;
        writeSettingsRecord($connection, $configuration, $record, $public, $secrets, (string) $identity['id']);
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
    sendJson(200, ['ok' => true, 'bridge' => bridgeSettingsPayload(['public_payload' => $public], $secrets)]);
}

function legacyApplicationStateRecord(PDO $connection, bool $forUpdate = false): ?array
{
    $statement = $connection->query(
        'SELECT schema_version, revision, payload FROM application_state WHERE singleton_id = 1'
        . ($forUpdate ? ' FOR UPDATE' : '')
    );
    $record = $statement === false ? false : $statement->fetch();
    if (!is_array($record)) {
        return null;
    }
    return [
        'schemaVersion' => (int) $record['schema_version'],
        'revision' => (int) $record['revision'],
        'state' => jsonColumn($record['payload'] ?? null),
    ];
}

function stateContainsForbiddenSecret(mixed $value, int $depth = 0): bool
{
    if ($depth > 64) {
        return true;
    }
    if (!is_array($value)) {
        return false;
    }
    foreach ($value as $key => $child) {
        if (is_string($key) && preg_match('/^(?:password|passwordVerifier|sessionToken|accessToken|refreshToken|pairingToken|authenticationToken|webhook(?:Url)?|apiKey|clientSecret|secretKey|privateKey)$/i', $key) === 1) {
            return true;
        }
        if (stateContainsForbiddenSecret($child, $depth + 1)) {
            return true;
        }
    }
    return false;
}

function stripForbiddenPlayerData(mixed $value, int $depth = 0): mixed
{
    if ($depth > 64) {
        return null;
    }
    if (!is_array($value)) {
        return $value;
    }
    $clean = [];
    foreach ($value as $key => $child) {
        if (is_string($key) && preg_match('/^(?:_naturalJokerProof|secret|gmNotes|password|passwordVerifier|sessionToken|accessToken|refreshToken|pairingToken|authenticationToken|webhook(?:Url)?|apiKey|clientSecret|secretKey|privateKey)$/i', $key) === 1) {
            continue;
        }
        $clean[$key] = stripForbiddenPlayerData($child, $depth + 1);
    }
    return $clean;
}

function normalizePersistedImageReference(mixed $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    $reference = trim((string) $value);
    if ($reference === '' || strlen($reference) > 2_000_000 || preg_match('/[\x00\r\n]/', $reference) === 1) {
        return null;
    }
    if (applicationCosmeticFormAsset($reference)) return $reference;
    if (preg_match('#^/assets/bestiary/portraits/[a-z0-9][a-z0-9-]{0,59}\.webp$#D', $reference) === 1) return $reference;
    if (preg_match('#^/media/[A-Za-z0-9_-]{24}$#', $reference) === 1) {
        return $reference;
    }
    if (preg_match('#^data:image/(?:png|jpeg|webp|gif);base64,[A-Za-z0-9+/]+={0,2}$#i', $reference) === 1) {
        return $reference;
    }
    if (strlen($reference) > 2048) {
        return null;
    }
    $parts = parse_url($reference);
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
        || strtolower((string) ($parts['host'] ?? '')) !== 'regie-xar-tsaroth.fr' || isset($parts['port'])
        || isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }
    return $reference;
}

function sanitizeStateImageReferences(mixed $value, ?string $field = null, int $depth = 0): mixed
{
    if ($depth > 64) {
        return null;
    }
    if ($field === 'portrait' || $field === 'image' || $field === 'background') {
        return normalizePersistedImageReference($value);
    }
    if (!is_array($value)) {
        return $value;
    }
    $sanitized = [];
    foreach ($value as $key => $child) {
        $sanitized[$key] = sanitizeStateImageReferences($child, is_string($key) ? $key : null, $depth + 1);
    }
    return $sanitized;
}

function applicationPublicCharacterResources(array $character): array {
    $resources = is_array($character['resources'] ?? null) ? $character['resources'] : [];
    $resources['mentalResistance'] = (float) ($resources['mentalResistance'] ?? $character['secret']['mentalResistance'] ?? 0);
    $resources['mentalResistanceMax'] = (float) ($resources['mentalResistanceMax'] ?? $character['secret']['mentalResistanceMax'] ?? 100);
    $character['resources'] = $resources;
    $character['stats'] = applicationCharacterStats($character['stats']??[]);
    if (isset($character['passives'])) $character['passives'] = applicationCharacterPassiveNotes($character);
    $character['fatigue'] = normalizeApplicationFatigue($character['fatigue'] ?? null);
    if(array_key_exists('honorificTitles',$character))$character['honorificTitles']=normalizeApplicationHonorificTitles($character['honorificTitles']);
    if(array_key_exists('fortune',$character))$character['fortune']=normalizeApplicationFortune($character['fortune']);
    unset($character['secret']['mentalResistance'], $character['secret']['mentalResistanceMax']);
    return $character;
}

function visibleCharacter(array $character): array
{
    $visible = stripForbiddenPlayerData(applicationPublicCharacterResources($character));
    unset($visible['elementalResistanceOverrides']);
    return is_array($visible) ? $visible : [];
}

function liveOnlinePresence(PDO $connection): array
{
    $statement = $connection->query(
        'SELECT a.id AS account_id, a.display_name, s.effective_mode, '
        . 'MIN(c.opened_at) AS connected_at, COUNT(*) AS connection_count '
        . 'FROM live_connections c '
        . 'JOIN auth_sessions s ON s.token_hash = c.session_token_hash '
        . 'JOIN accounts a ON a.id = s.account_id '
        . 'WHERE c.expires_at > UTC_TIMESTAMP(3) AND s.expires_at > UTC_TIMESTAMP(3) '
        . 'AND a.revoked_at IS NULL AND a.auth_revision = s.auth_revision '
        . 'GROUP BY a.id, a.display_name, s.effective_mode '
        . 'ORDER BY a.display_name, s.effective_mode'
    );
    $rows = $statement === false ? [] : $statement->fetchAll();
    return array_map(static fn (array $row): array => [
        'accountId' => (string) $row['account_id'],
        'displayName' => (string) $row['display_name'],
        'mode' => (string) $row['effective_mode'],
        'connectedAt' => (string) $row['connected_at'],
        'connections' => (int) $row['connection_count'],
    ], $rows);
}

function normalizeOnlineTokenFrameVariant(mixed $value, bool $playerControlled = false): string
{
    $variant = is_string($value) ? strtolower(trim($value)) : '';
    return in_array($variant, ['player', 'creature', 'elite', 'boss', 'apostle'], true)
        ? $variant
        : ($playerControlled ? 'player' : 'creature');
}

function onlineCharacterOwnerIndex(array $characters): array
{
    $owners = [];
    foreach ($characters as $character) {
        if (!is_array($character)) {
            continue;
        }
        $characterId = trim((string) ($character['id'] ?? ''));
        $ownerPlayerId = trim((string) ($character['ownerPlayerId'] ?? ''));
        if ($characterId !== '') {
            $owners[$characterId] = $ownerPlayerId;
        }
    }
    return $owners;
}

function onlineEffectiveTokenControllerId(array $token, array $characterOwners): string
{
    if(!empty($token['controlEffect']['controllerId']))return $token['controlEffect']['controllerId'];
    $characterId = trim((string) ($token['characterId'] ?? ''));
    if ($characterId !== '' && (unitUsesCharacterSheet($token)||!empty($token['linkedTokenId'])) && array_key_exists($characterId, $characterOwners)) {
        return trim((string) $characterOwners[$characterId]);
    }
    return trim((string) ($token['controllerPlayerId'] ?? ''));
}

function onlineDamageAreaTargets(array $tokens, array $center, array $map, float $radiusCells, bool $fromCenterEdges = false, float $maximumRadiusCells = 20, bool $includeHidden = false): array
{
    $map=[...$map,'tokens'=>!empty($map['tokens'])?$map['tokens']:$tokens];$center=applicationTokenSpatialFootprint($center,$map);
    $width = (float) ($map['naturalWidth'] ?? 0);
    $height = (float) ($map['naturalHeight'] ?? 0);
    $grid = (float) ($map['gridSize'] ?? 0);
    if (!is_finite($radiusCells) || $radiusCells < 0.5 || $radiusCells > min(80,$maximumRadiusCells) || floor($radiusCells*2)!==$radiusCells*2 || $width <= 0 || $height <= 0 || $grid <= 0) return [];
    $layer = onlineTokenLayerId($center, $map);
    return array_values(array_filter($tokens, static function (mixed $token) use ($center, $radiusCells, $map, $layer, $fromCenterEdges, $includeHidden): bool {
        if (!is_array($token) || !$includeHidden && ($token['hidden'] ?? false) === true || onlineTokenLayerId(applicationTokenSpatialFootprint($token,$map), $map) !== $layer) return false;
        return applicationMapDistanceInCells($fromCenterEdges ? $center : ['x'=>$center['x'],'y'=>$center['y'],'layerId'=>$layer],$token,$map,false,true)<=$radiusCells+1e-9;
    }));
}

function onlineTokenControllerIdFromRecords(PDO $connection, array &$records, array $token): string
{
    $characterId = trim((string) ($token['characterId'] ?? ''));
    $characterKey = 'character:' . $characterId;
    if ($characterId !== '' && validApplicationDomainKey($characterKey) && !isset($records[$characterKey])) {
        $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
    }
    $character = $characterId === '' ? [] : applicationDomainPayload($records, $characterKey);
    return onlineEffectiveTokenControllerId($token, onlineCharacterOwnerIndex($character === [] ? [] : [$character]));
}

function onlineMountedRiders(array $tokens,array $mount):array {return applicationMountedRiders($tokens,$mount);}
function onlineMountPilot(array $tokens,array $mount):?array {return applicationMountPilot($tokens,$mount);}

function onlineDismountPosition(PDO $connection, array &$records, array $map, array $tokens,
    array $mount, array $rider, string $accountId, string $sceneId, bool $isGm): array
{
    $occlusion = applicationActiveMapOcclusionState($map, $tokens);
    $distance = max(1.0, (float) ($map['gridSize'] ?? 50));
    $visible = $isGm ? onlineVisiblePathPointTester(null, ['enabled' => false])
        : onlineMapMovementVisibility($connection, $records, $map, $accountId, $sceneId);
    $origin = ['x' => (float) ($mount['x'] ?? 50), 'y' => (float) ($mount['y'] ?? 50)];
    foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
        $goal = ['x' => $origin['x'] + $dx * $distance / $occlusion['naturalWidth'] * 100,
            'y' => $origin['y'] + $dy * $distance / $occlusion['naturalHeight'] * 100];
        $path = findApplicationVisibleTokenPath($occlusion['walls'], $origin, $goal,
            (float) ($rider['size'] ?? 40), (float) $occlusion['naturalWidth'], (float) $occlusion['naturalHeight'], $visible);
        if (($path['blocked'] ?? true) === false) return ['x' => $path['x'], 'y' => $path['y']];
    }
    return $origin;
}

function applyOnlineMountCommand(PDO $connection, array &$records, array &$pending, array $table,
    array $identity, array $arguments, bool $isGm): array
{
    $sceneId = trim((string) ($arguments['sceneId'] ?? ''));
    if ($sceneId === '' || $sceneId !== onlineActiveSceneId($table)) rejectOnlineCommand($connection, 409, 'La scène a changé.', 'stale_scene');
    if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true) rejectOnlineCommand($connection, 423, 'La table est verrouillée.', 'table_locked');
    $mapKey = 'map:' . $sceneId;
    $riderKey = onlineTokenDomainKey($sceneId, $arguments['riderTokenId'] ?? '');
    $mountKey = onlineTokenDomainKey($sceneId, $arguments['mountTokenId'] ?? '');
    if ($riderKey === '' || $mountKey === '' || $riderKey === $mountKey) rejectOnlineCommand($connection, 400, 'Pions invalides.', 'mount_invalid_tokens');
    $records = array_replace($records, applicationDomainRecords($connection, [$mapKey, $riderKey, $mountKey, 'activity']));
    $map = applicationDomainPayload($records, $mapKey);
    if (($arguments['layerId'] ?? '') !== onlineTokenLayerId([], $map)) rejectOnlineCommand($connection, 409, 'Le niveau a changé.', 'stale_token_layer');
    $rider = applicationDomainPayload($records, $riderKey);
    $mount = applicationDomainPayload($records, $mountKey);
    if ($rider === [] || $mount === [] || !onlineTokenOnActiveLayer($rider, $map) || !onlineTokenOnActiveLayer($mount, $map)) rejectOnlineCommand($connection, 409, 'Pion absent de ce niveau.', 'mount_token_missing');
    $accountId = (string) $identity['id'];
    if (!$isGm && (($rider['hidden'] ?? false) === true || onlineTokenControllerIdFromRecords($connection, $records, $rider) !== $accountId)) rejectOnlineCommand($connection, 403, 'Ce cavalier ne vous appartient pas.', 'mount_rider_forbidden');
    $tokens = onlineSceneTokensForLights($connection, $records, $pending, $sceneId);
    foreach([$rider['id'],$mount['id']]as$id){$lock=applicationAbilityMovementLock($pending['activity']['payload']['abilityExecutions']??applicationDomainPayload($records,'activity')['abilityExecutions']??[],$sceneId,$id,$tokens,null,$pending['activity']['payload']['abilityMovementLeases']??applicationDomainPayload($records,'activity')['abilityMovementLeases']??[]);if($lock!==null)rejectOnlineCommand($connection,409,$lock['label'],'ability_movement_locked');}
    $boarding = ($arguments['mount'] ?? false) === true;
    if ($boarding) {
        if (($mount['mountable'] ?? false) !== true || ($mount['hidden'] ?? false) === true || !empty($rider['mountedOnTokenId'])
            || !empty($mount['mountedOnTokenId']) || onlineMountedRiders($tokens, $rider) !== []) rejectOnlineCommand($connection, 409, 'Ce pion ne peut pas monter cette monture.', 'mount_unavailable');
        if (count(onlineMountedRiders($tokens, $mount)) >= max(1, min(20, (int) ($mount['maxRiders'] ?? 1)))) rejectOnlineCommand($connection, 409, 'La monture est pleine.', 'mount_full');
        if (!onlineLightWithinTokenReach($mount, $rider, $map)) rejectOnlineCommand($connection, 409, 'Approchez à deux cases de la monture.', 'mount_out_of_reach');
        if (!$isGm) {
            $visible = onlineMapMovementVisibility($connection, $records, $map, $accountId, $sceneId);
            if (!$visible((float) ($mount['x'] ?? 0), (float) ($mount['y'] ?? 0))) rejectOnlineCommand($connection, 403, 'Monture non visible.', 'mount_not_visible');
        }
        $rider['mountedOnTokenId'] = (string) $mount['id'];
        $rider['mountedAt'] = (int) floor(microtime(true) * 1000);
    } else {
        if ((string) ($rider['mountedOnTokenId'] ?? '') !== (string) $mount['id']) rejectOnlineCommand($connection, 409, 'Ce cavalier n’est plus sur cette monture.', 'mount_not_boarded');
        $rider['mountedOnTokenId'] = null;
        $rider['mountedAt'] = 0;
    }
    $position = $boarding ? ['x' => (float) ($mount['x'] ?? 50), 'y' => (float) ($mount['y'] ?? 50)]
        : onlineDismountPosition($connection, $records, $map, $tokens, $mount, $rider, $accountId, $sceneId, $isGm);
    $rider['x'] = $position['x'];
    $rider['y'] = $position['y'];
    $rider['_movedAt'] = (int) floor(microtime(true) * 1000);
    $rider['_updatedAt'] = $rider['_movedAt'];
    queueOnlineDomainUpsert($pending, $records, $riderKey, $rider);
    if (!$isGm) onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
        'kind' => 'token', 'characterName' => (string) ($rider['name'] ?? 'Pion'),
        'summary' => $boarding ? 'Monte une monture' : 'Descend de monture',
        'detail' => (string) ($mount['name'] ?? 'Monture'),
    ]);
    return ['rider' => $rider, 'mount' => $mount];
}

require_once __DIR__.'/stream-combat-details.php';
require_once __DIR__.'/map-time-weather.php';
require_once __DIR__.'/initiative-batch.php';
require_once __DIR__.'/experimental-mixture.php';
function publicPlayerState(array $fullState, array $identity, array $presence, bool $streamPov = false, bool $includeDoorPeek = false): array
{
    $accountId = $streamPov ? 'stream-public-view' : (string) $identity['id'];
    $storedPreferences = is_array($fullState['playerPreferences'][$accountId] ?? null)
        ? $fullState['playerPreferences'][$accountId]
        : [];
    $preferences = [
        'musicMuted' => ($storedPreferences['musicMuted'] ?? false) === true,
        'ambienceMuted' => ($storedPreferences['ambienceMuted'] ?? false) === true,
        'activePage' => ($storedPreferences['activePage'] ?? '') === 'characters' ? 'characters' : 'map',
        'activeCharacterId' => is_string($storedPreferences['activeCharacterId'] ?? null)
            ? (string) $storedPreferences['activeCharacterId'] : null,
    ];
    $paused = (bool) ($fullState['tacticalSync']['paused'] ?? false);
    $map = $paused && is_array($fullState['tacticalSync']['publishedMap'] ?? null)
        ? $fullState['tacticalSync']['publishedMap']
        : ($fullState['map'] ?? []);
    $effectSceneId = (string) ($paused ? ($fullState['tacticalSync']['publishedActiveScene']['id'] ?? '')
        : ($fullState['activeSceneId'] ?? $fullState['activeScene']['id'] ?? ''));
    $visibleLayerId = onlineTokenLayerId([], is_array($map) ? $map : []);
    $mapScale = applicationMapScaleSettings($map, $visibleLayerId);
    $map = array_replace($map, $mapScale);
    if (!isset($mapScale['unitScaleProfile'])) unset($map['unitScaleProfile']);
    $fog = applicationActiveMapFogState(is_array($map) ? $map : []);
    $occlusion = applicationActiveMapOcclusionState(
        is_array($map) ? $map : [],
        is_array($map['tokens'] ?? null) ? $map['tokens'] : []
    );
    $initiative = $paused && is_array($fullState['tacticalSync']['publishedInitiative'] ?? null)
        ? $fullState['tacticalSync']['publishedInitiative']
        : ($fullState['initiative'] ?? []);
    $active = (bool) ($initiative['active'] ?? false);
    $order = is_array($initiative['order'] ?? null) ? $initiative['order'] : [];
    $activeTokenId = $active ? ($order[(int) ($initiative['currentIndex'] ?? 0)] ?? null) : null;
    $movementOverrides = is_array($initiative['movementOverrides'] ?? null) ? $initiative['movementOverrides'] : [];
    $characterOwners = onlineCharacterOwnerIndex(is_array($fullState['characters'] ?? null) ? $fullState['characters'] : []);
    $charactersById = [];
    foreach (is_array($fullState['characters'] ?? null) ? $fullState['characters'] : [] as $character) {
        if (is_array($character) && is_string($character['id'] ?? null)) $charactersById[$character['id']] = $character;
    }
    $vision = normalizeApplicationVisionSettings($occlusion['vision'] ?? null);
    if ($streamPov) { $vision['shared'] = true; $vision['isolatedPlayerIds'] = []; }
    $isolatedPlayerIds = array_fill_keys($vision['isolatedPlayerIds'], true);
    $viewerIsIsolated = isset($isolatedPlayerIds[$accountId]);
    $visionOrigins = []; $mistObservers=[];
    foreach (($map['tokens'] ?? []) as $candidateToken) {
        if (!is_array($candidateToken) || ($candidateToken['hidden'] ?? false) === true || !onlineTokenOnActiveLayer($candidateToken, $map)) {
            continue;
        }
        $controllerId = onlineEffectiveTokenControllerId($candidateToken, $characterOwners);
        $sharesWithViewer = $vision['shared'] && !$viewerIsIsolated
            ? $controllerId !== '' && !isset($isolatedPlayerIds[$controllerId])
            : $controllerId === $accountId;
        if ($sharesWithViewer) {
            $visionCharacter = $charactersById[(string) ($candidateToken['characterId'] ?? '')] ?? null;
            $origin = [
                'x' => $candidateToken['x'] ?? 50,
                'y' => $candidateToken['y'] ?? 50,
                'visionDistance' => onlineTokenVisionDistance($candidateToken, $visionCharacter),
                'darkVision' => onlineTokenDarkVision($candidateToken, $visionCharacter),
                'source' => 'token',
            ];
            $visionOrigins[]=$origin;
            if(!empty($map['visionZones'])){$physical=applicationTokenSpatialFootprint($candidateToken,$map);$mistObservers[]=[...$origin,'size'=>$physical['size']??40,'mask'=>applicationComputeVisionRenderMask($occlusion,[$origin],$map['gridSize']??50)];}
        }
    }
    $baseVisionMask = applicationComputeVisionRenderMask($occlusion, $visionOrigins, $map['gridSize'] ?? 50);
    $mistSceneId=$paused?($fullState['tacticalSync']['publishedActiveScene']['id']??''):($fullState['activeSceneId']??$fullState['activeScene']['id']??'');
    $mistVision=applicationCreateMistVision($map['visionZones']??[],[...$map,'lightingMode'=>$occlusion['lightingMode']??'normal','customLighting'=>$occlusion['customLighting']??[]],$mistObservers,['sceneId'=>$mistSceneId,'layerId'=>$visibleLayerId]);
    $visionMask=applicationApplyMistVisionMask($baseVisionMask,$mistVision);
    $doorPeek=$includeDoorPeek&&!$streamPov&&!$paused?applicationProjectDoorKeyhole($map,$accountId,$characterOwners,$charactersById,$occlusion,$fog,$mistVision):null;
    $fogCoversPoint = applicationMaskPointTester($fog);
    $strictMask = [...$baseVisionMask, 'version' => XAR_FOG_MASK_VERSION];
    $strictVisionCoversPoint = applicationMaskPointTester($strictMask);
    $tokenVisionCoversPoint = is_string($baseVisionMask['tokenMask'] ?? null)
        ? applicationMaskPointTester([...$strictMask, 'mask' => $baseVisionMask['tokenMask']]) : $strictVisionCoversPoint;
    $baseStrictPointIsHidden = static fn (mixed $x, mixed $y): bool => $fogCoversPoint($x, $y)
        || $strictVisionCoversPoint($x, $y);
    $strictPointIsHidden = static fn (mixed $x,mixed $y): bool => $baseStrictPointIsHidden($x,$y)||applicationMistShadowAtPoint($mistVision,(float)$x,(float)$y);
    $pointIsHidden = static fn (mixed $x, mixed $y): bool => $fogCoversPoint($x, $y)
        || $tokenVisionCoversPoint($x, $y);
    $visibleLights = array_values(array_filter($occlusion['lights'], static fn (array $light): bool =>
        !applicationLightCenterBlocked($occlusion, $light)
        && !$strictPointIsHidden($light['x'], $light['y'])));
    $baseResistanceForToken = static fn(array $token): array => (array) (unitUsesCharacterSheet($token)
        ? ($charactersById[$token['characterId']]['elementalResistances'] ?? $token['elementalResistances'] ?? [])
        : ($token['elementalResistances'] ?? []));
    $resistanceOverrides = [];
    $resistanceOverridesForToken = static function(array $token) use (&$resistanceOverrides, $baseResistanceForToken, $fullState, $effectSceneId, $paused): array {
        if (empty($token['id'])) return [];
        return $resistanceOverrides[$token['id']] ??= $paused
            ? (applicationHasEffectImmunity($token, $fullState, $effectSceneId, 'poison') ? ['poison'=>100] : [])
            : applicationEffectiveElementalResistanceOverrides(
                [...$token, 'elementalResistances'=>$baseResistanceForToken($token)], $fullState, $effectSceneId);
    };
    $resistanceTargetForToken = static fn(array $token): array => [
        'nonCombatant'=>applicationIsBleedingImmuneObject($token),
        'elementalResistances'=>array_replace($baseResistanceForToken($token), $resistanceOverridesForToken($token))
    ];
    $tokens = [];
    foreach (($map['tokens'] ?? []) as $token) {
        if (!is_array($token) || ($token['hidden'] ?? false) === true || !onlineTokenOnActiveLayer($token, $map)) {
            continue;
        }
        $effectiveControllerId = onlineEffectiveTokenControllerId($token, $characterOwners);
        $owned = $effectiveControllerId === $accountId;
        $pilot = $effectiveControllerId === '' ? onlineMountPilot($map['tokens'] ?? [], $token) : null;
        $movementController = $pilot !== null ? onlineEffectiveTokenControllerId($pilot, $characterOwners) : $effectiveControllerId;
        $movementOwned = $movementController !== '' && $movementController === $accountId;
        $movementTokenId = (string) ($pilot['id'] ?? $token['id'] ?? '');
        $mountedMovementStep=!empty($token['mountedOnTokenId'])?applicationActiveAbilityMovementStep($fullState['abilityExecutions']??[],$mistSceneId,(string)$token['id']):null;$mountedMovementAllowed=false;
        if($mountedMovementStep!==null){$body=applicationAbilityMovementSource($token,$map,($mountedMovementStep['mountedMovement']??false)===true);$bodyController=onlineEffectiveTokenControllerId($body,$characterOwners);$bodyPilot=$bodyController===''?onlineMountPilot($map['tokens']??[],$body):null;$movementController=($mountedMovementStep['mountedMovement']??false)===true?($bodyController!==''?$bodyController:($bodyPilot!==null?onlineEffectiveTokenControllerId($bodyPilot,$characterOwners):'')):$effectiveControllerId;$movementOwned=$movementController!==''&&$movementController===$accountId;$movementTokenId=(string)$token['id'];$mountedMovementAllowed=empty($body['immovable'])&&applicationAbilityMovementLock($fullState['abilityExecutions']??[],$mistSceneId,(string)$token['id'],$map['tokens']??[],null,$fullState['abilityMovementLeases']??[])===null;}
        $tokenInView = applicationTerrainBarrierPointVisible($token,$map,static fn($x,$y)=>!$pointIsHidden($x,$y));
        if (!$owned && !$tokenInView) {
            continue;
        }
        $mistVisibility=applicationMistTokenVisibility($mistVision,$token);if($mistVisibility==='hidden')continue;
        // The faded perimeter detects a presence without revealing its sheet.
        if ($mistVisibility==='silhouette'||$tokenInView && !applicationTerrainBarrierPointVisible($token,$map,static fn($x,$y)=>!$baseStrictPointIsHidden($x,$y))) {
            $tokens[] = [
                'id' => $token['id'] ?? null,
                'layerId' => onlineTokenLayerId($token, $map),
                'x' => (float) ($token['x'] ?? 50),
                'y' => (float) ($token['y'] ?? 50),
                'size' => (float) ($token['size'] ?? 40),
                'name' => '?', 'image' => null, 'color' => '#090b0f',
                'frameVariant' => 'creature', 'dimSilhouette' => true,
                'detailsVisible' => false, 'playerControlled' => false,
                'ownedByYou' => false, 'controllable' => false,
                'conditions' => [], 'condition' => '', 'publicHealth' => 'normal',
            ];
            continue;
        }
        $allied = $effectiveControllerId !== '';
        $notesVisible = $allied || ($token['revealDetailsToPlayers'] ?? false) === true;
        $details = $allied || ($token['revealDetailsToPlayers'] ?? false) === true;
        $temporaryMovementAllowed = $active && ($movementOverrides[(string) ($token['id'] ?? '')] ?? false) === true;
        $conditions = normalizeOnlineConditions($token['conditions'] ?? null, $token['condition'] ?? '');
        if ($conditions !== []) $conditions = applicationUnsuppressedConditions($resistanceTargetForToken($token), $conditions);
        $maxHp = $token['maxHp'] ?? null;
        $visible = [
            'id' => $token['id'] ?? null,
            'layerId' => onlineTokenLayerId($token, $map),
            'characterId' => $token['characterId'] ?? null,
            'name' => $token['name'] ?? 'Token',
            ...(applicationDisplayedHonorificTitle(unitUsesCharacterSheet($token)?($charactersById[(string)($token['characterId']??'')]??$token):$token)!==''?['honorificTitle'=>applicationDisplayedHonorificTitle(unitUsesCharacterSheet($token)?($charactersById[(string)($token['characterId']??'')]??$token):$token)]:[]),
            'image' => applicationTacticalImage($token,$token['image'] ?? null),
            'tacticalEffects'=>applicationTacticalEffectsSummary($token),
            'friendlyFire'=>(unitUsesCharacterSheet($token)?($charactersById[(string)($token['characterId']??'')]??$token):$token)['friendlyFire']??false,
            ...(array_key_exists('passiveAbilities',$token)?['passiveAbilities'=>applicationPassiveAbilities($token['passiveAbilities'])]:[]),
            'color' => $token['color'] ?? '#8d72cb',
            'frameVariant' => normalizeOnlineTokenFrameVariant($token['frameVariant'] ?? null, $allied),
            ...(!empty($token['artworkOnly'])?['artworkOnly'=>true]:[]),
            'x' => (float) ($token['x'] ?? 50),
            'y' => (float) ($token['y'] ?? 50),
            'size' => (float) ($token['size'] ?? 40),
            'visionDistance' => onlineTokenVisionDistance($token, $charactersById[(string) ($token['characterId'] ?? '')] ?? null),
            ...(applicationUnitSizeCategoryValid($token['sizeCategory'] ?? null) ? ['sizeCategory' => $token['sizeCategory']] : []),
            'darkVision' => onlineTokenDarkVision($token, $charactersById[(string) ($token['characterId'] ?? '')] ?? null),
            'initiative' => $token['initiative'] ?? null,
            'conditions' => $conditions,
            'condition' => implode(', ', $conditions),
            'healthOverride' => onlineManualDeath($token) ? 'dead' : null,
            'diceAppearance' => onlineDiceAppearance($token, $allied, $charactersById[(string) ($token['characterId'] ?? '')] ?? null),
            'detailsVisible' => $details,
            'tacticalDetailsShared' => ($token['revealDetailsToPlayers'] ?? false) === true,
            'hasHealth' => onlineResourceNumber($maxHp) > 0,
            ...walletCreatureMarker($token, $allied),
            'publicHealth' => onlineHealthState($token['hp'] ?? null, $maxHp, $allied, onlineManualDeath($token))['code'],
            'ownedByYou' => $owned,
            ...($owned?['specialSuccessStock'=>normalizeSpecialSuccessStock($token['specialSuccessStock']??0)]:[]),
            ...($owned && trim((string) ($token['cloneSourceTokenId'] ?? '')) !== '' ? ['independentClone' => true] : []),
            'mountable' => ($token['mountable'] ?? false) === true,
            'mountControllable' => $effectiveControllerId === '' && ($token['mountControllable'] ?? false) === true,
            'maxRiders' => max(1, min(20, (int) ($token['maxRiders'] ?? 1))),
            'mountedOnTokenId' => $token['mountedOnTokenId'] ?? null,
            ...($owned && is_array($token['transformation'] ?? null) ? ['transformation' => $token['transformation']] : []),
            'playerControlled' => $allied,
            'usesCharacterSheet' => unitUsesCharacterSheet($token),
            'temporaryMovementAllowed' => $temporaryMovementAllowed,
            ...(!empty($token['terrainBarrier'])?['terrainBarrier'=>applicationPublicTerrainBarrier($token)]:[]),
            ...(!empty($token['fixedStructure'])?['fixedStructure'=>['version'=>1]]:[]),
            ...(applicationIsNonCombatant($token)?['nonCombatant'=>true]:[]),
            'immovable' => ($token['immovable'] ?? false) === true,
            'controllable' => ($token['immovable'] ?? false) !== true && (empty($token['mountedOnTokenId'])||$mountedMovementAllowed) && $movementOwned && !$paused
                && (!$active || $movementTokenId === $activeTokenId || $temporaryMovementAllowed || ($movementOverrides[$movementTokenId] ?? false) === true),
        ];
        if ($details) {
            $moraleEntity=unitUsesCharacterSheet($token)?($charactersById[(string)($token['characterId']??'')]??[]):$token;
            if(array_key_exists('fortune',$moraleEntity))$visible['fortune']=normalizeApplicationFortune($moraleEntity['fortune']);
            if(array_key_exists('morale',$moraleEntity)) { $visible['morale']=trim((string)$moraleEntity['morale'])?:'Normal'; $visible['moraleExtremes']=normalizeOnlineMoraleExtremes($moraleEntity['moraleExtremes']??[]); }
            foreach (['hp', 'maxHp', 'mana', 'maxMana', 'fatigue', 'damageDice', 'damageType', 'damageElement', 'weaponAttacks', 'hitThreshold', 'armorCategory', 'armor', 'magicArmorCategory', 'magicArmor', 'temporalPerception', 'stats', 'abilities', 'initiativeBonus', 'bonuses', 'penalties', 'resourcePulse'] as $key) {
                if (array_key_exists($key, $token)) {
                    $visible[$key] = $token[$key];
                }
            }
        }
        if($details){$visible['weaponAttacks']=equipmentAttackRows($token['weaponAttacks']??[],$token,$fullState);$visible['enchantableWeapons']=array_map(static fn($item)=>['id'=>$item['id'],'name'=>$item['name']],enchantableWeapons($fullState,$token));}
        if($owned)$visible['abilityWeaponAttacks']=abilityEquipmentAttackRows($token['weaponAttacks']??[],$token,$fullState);
        if ($details && !$paused) {
            $rows=applicationEnhancedStatRows($token,$fullState,(string)($fullState['activeSceneId']??''),unitUsesCharacterSheet($token)?($charactersById[(string)($token['characterId']??'')]??null):null);
            if(array_filter($rows,static fn($row)=>!empty($row['timedBonus']))||!unitUsesCharacterSheet($token)&&($token['fatigue']['current']??0)>50){$visible['stats']=$rows;$visible['statsIncludeActiveEffects']=true;}
        }
        if (!$details) unset($visible['visionDistance'], $visible['darkVision']);
        if (is_array($token['resourcePulse'] ?? null)) {
            $visible['resourcePulse'] = array_intersect_key($token['resourcePulse'], array_fill_keys(['id', 'resource', 'delta', 'at', 'impactBleed'], true));
            if (applicationIsBleedingImmuneObject($token)) unset($visible['resourcePulse']['impactBleed']);
        }
        if ($owned && !$streamPov) {
            if (isset($token['elementalResistances'])) $visible['elementalResistances'] = normalizeApplicationElementalResistances($token['elementalResistances']);
            $overrides = $resistanceOverridesForToken($token);
            if ($overrides !== []) $visible['elementalResistanceOverrides'] = $overrides;
        } else {
            unset($visible['armorCategory'], $visible['armor'], $visible['magicArmorCategory'], $visible['magicArmor']);
        }
        if (isset($token['concealment']['result'])) {
            $visible['concealed'] = true;
            if ($owned && !$streamPov) $visible['concealment'] = $token['concealment'];
        }
        if ($owned && !$streamPov) {
            $holder = unitUsesCharacterSheet($token) ? ($charactersById[$token['characterId']] ?? []) : $token;
            if (!empty($holder['prayerCharges'])) $visible['prayerCharges'] = $holder['prayerCharges'];
        }
        if ($owned && !$streamPov && (isset($token['experimentalMixtureCharges']) || isset($token['experimentalMixture']))) {
            $charges = array_filter(applicationExperimentalMixtureCharges($token), static fn(array $charge): bool => $charge['accountId'] === $accountId);
            if ($charges !== []) $visible['experimentalMixtureCharges'] = array_values(array_map('applicationPublicExperimentalMixture', $charges));
        }
        if ($notesVisible && array_key_exists('notes', $token)) {
            $visible['notes'] = $token['notes'];
        }
        $tokens[] = $visible;
    }
    $visibleIds = array_flip(array_map(static fn (array $token): string => (string) $token['id'], $tokens));
    foreach ($tokens as &$visibleMountToken) {
        if (($visibleMountToken['mountedOnTokenId'] ?? null) !== null
            && !isset($visibleIds[(string) $visibleMountToken['mountedOnTokenId']])) $visibleMountToken['mountedOnTokenId'] = null;
    }
    unset($visibleMountToken);
    $dimIds = array_flip(array_map(static fn (array $token): string => (string) $token['id'],
        array_values(array_filter($tokens, static fn (array $token): bool => ($token['dimSilhouette'] ?? false) === true))));
    $clearlyVisibleIds = array_diff_key($visibleIds, $dimIds);
    $visibleTokenDetails = [];
    $ownedVisibleIds = [];
    foreach ($tokens as $visibleToken) {
        $id = (string) ($visibleToken['id'] ?? '');
        $visibleTokenDetails[$id] = ($visibleToken['detailsVisible'] ?? false) === true;
        if (($visibleToken['ownedByYou'] ?? false) === true && !isset($dimIds[$id])) $ownedVisibleIds[$id] = true;
    }
    $sourceTokensById = [];
    foreach (($map['tokens'] ?? []) as $sourceToken) {
        if (is_array($sourceToken) && trim((string) ($sourceToken['id'] ?? '')) !== '') {
            $sourceTokensById[(string) $sourceToken['id']] = $sourceToken;
        }
    }
    foreach ($tokens as $index => $visibleToken) {
        if (($visibleToken['dimSilhouette'] ?? false) === true) continue;
        $targetId = trim((string) ($sourceTokensById[(string) ($visibleToken['id'] ?? '')]['targetTokenId'] ?? ''));
        if ($targetId !== '' && $targetId !== (string) ($visibleToken['id'] ?? '') && isset($visibleIds[$targetId])) {
            $tokens[$index]['targetTokenId'] = $targetId;
        }
    }
    $visibleOrder = array_values(array_filter($order, static fn (mixed $id): bool => isset($visibleIds[(string) $id])));
    $characters = is_array($fullState['characters'] ?? null) ? $fullState['characters'] : [];
    $myCharacters = [];
    $party = [];
    foreach ($characters as $character) {
        if (!is_array($character)) {
            continue;
        }
        $party[] = [
            'id' => $character['id'] ?? null,
            'ownerPlayerId' => $character['ownerPlayerId'] ?? null,
            'name' => $character['name'] ?? 'Personnage',
            ...(applicationDisplayedHonorificTitle($character)!==''?['honorificTitle'=>applicationDisplayedHonorificTitle($character)]:[]),
            'portrait' => $character['portrait'] ?? null,
            'color' => $character['color'] ?? '#8d72cb',
            'skills' => is_string($character['skills'] ?? null) ? $character['skills'] : '',
            'specialSkills' => is_string($character['specialSkills'] ?? null) ? $character['specialSkills'] : '',
            'passives' => applicationCharacterPassiveNotes($character) ?? '',
            ...(array_key_exists('passiveAbilities',$character)?['passiveAbilities'=>applicationPassiveAbilities($character['passiveAbilities'])]:[]),
            'abilities' => normalizeOnlineAbilities($character['abilities'] ?? []),
        ];
        if (!$streamPov && ($character['ownerPlayerId'] ?? null) === $accountId) {
            $visible = visibleCharacter($character);
            if (is_array($visible['conditions'] ?? null)) $visible['conditions'] = applicationUnsuppressedConditions($character, $visible['conditions']);
            if (applicationHasEffectImmunity($character, $fullState, $effectSceneId, 'poison'))
                $visible['elementalResistanceOverrides'] = ['poison'=>100];
            $myCharacters[] = $visible;
        }
    }
    $luckStatistics = normalizeApplicationLuckStatistics($fullState['luckStatistics'] ?? []);
    $visibleLuckStatistics = [];
    foreach ($myCharacters as $character) {
        $characterId = (string) ($character['id'] ?? '');
        if ($characterId !== '' && isset($luckStatistics[$characterId])) {
            $visibleLuckStatistics[$characterId] = $luckStatistics[$characterId];
        }
    }
    $revelations = array_column($fullState['rollRevelations'] ?? [], null, 'rollId');
    $revealedRolls = array_map(static function (array $roll) use ($revelations): array {
        $roll=applicationForcePublicJoker($roll);
        $entry = $revelations[$roll['id'] ?? ''] ?? null;
        return $entry === null ? $roll : [...$roll, 'revealed' => true, 'gmRevealed' => true, 'revealedAt' => $entry['revealedAt']];
    }, $fullState['rolls'] ?? []);
    $rolls = array_values(array_filter($revealedRolls, static function (mixed $roll) use ($dimIds,$clearlyVisibleIds): bool {
        if (!is_array($roll) || !(($roll['visibility'] ?? '') === 'public' || ($roll['revealed'] ?? false) === true)
            || (($roll['mapEvent']['kind'] ?? '') === 'damage' && ($roll['mapEvent']['applied'] ?? false) !== true)) return false;
        if (($roll['gmRevealed'] ?? false) === true) return true;
        if (($roll['mapEvent']['kind']??'')==='damage'&&!empty($roll['mapEvent']['targetTokenId'])&&!isset($clearlyVisibleIds[$roll['mapEvent']['targetTokenId']]))return false;
        if (is_array($roll['mapEvent'] ?? null)) {
            foreach (['tokenId', 'anchorTokenId', 'sourceTokenId', 'targetTokenId'] as $key) {
                if (isset($dimIds[(string) ($roll['mapEvent'][$key] ?? '')])) return false;
            }
        }
        return true;
    }));
    foreach ($rolls as $rollIndex => $roll) {
        if (($roll['gmRevealed'] ?? false) === true) {
            $rollScene = (string) ($roll['mapEvent']['sceneId'] ?? $roll['sourceSceneId'] ?? '');
            $broadcastScene = (string) ($paused ? ($fullState['tacticalSync']['publishedActiveScene']['id'] ?? '') : ($fullState['activeSceneId'] ?? $fullState['activeScene']['id'] ?? ''));
            if (($roll['outcome']['joker']??false)!==true && $rollScene !== '' && $rollScene !== $broadcastScene) { unset($rolls[$rollIndex]); continue; }
            $rolls[$rollIndex] = onlinePublicRevealedRoll($roll);
            continue;
        }
        $event = is_array($roll['mapEvent'] ?? null) ? $roll['mapEvent'] : [];
        if (isset($event['duel']) && (!isset($clearlyVisibleIds[$event['sourceTokenId'] ?? '']) || !isset($clearlyVisibleIds[$event['targetTokenId'] ?? '']))) {
            unset($roll['mapEvent']['duel']);
            $rolls[$rollIndex] = $roll;
        }
        $rollerTokenId = (string) ($event['tokenId'] ?? $event['sourceTokenId'] ?? $roll['sourceTokenId'] ?? '');
        $attackId = trim((string) ($event['attackId'] ?? ''));
        if ($attackId === '' && ($rollerTokenId === '' || ($roll['rollerRole'] ?? '') !== 'gm'
            || ($visibleTokenDetails[$rollerTokenId] ?? false) === true)) continue;
        $phase = $attackId === '' ? 'roll' : (($event['kind'] ?? '') === 'damage'
            ? 'damage' : (($event['label'] ?? '') === 'Jet OPP' ? 'opposition' : 'hit'));
        $targetTokenId = (string) ($event['targetTokenId'] ?? '');
        $rolls[$rollIndex] = publicOnlineAttackRoll($roll, $visibleTokenDetails[$rollerTokenId] ?? false, $phase,
            $phase === 'damage' && isset($ownedVisibleIds[$targetTokenId]));
    }
    $rolls = array_values($rolls);
    $mapAnimation = publicApplicationMapAnimation($map, $visibleLayerId);
    $bloodTrackingMarks = $streamPov || $effectSceneId === '' ? [] : applicationPublicBloodTrackingMarks($map, $charactersById, $accountId);
    $map = stripForbiddenPlayerData($map);
    $initiative = stripForbiddenPlayerData($initiative);
    $map = is_array($map) ? $map : [];
    $initiative = is_array($initiative) ? $initiative : [];
    unset($map['layers']);
    unset($map['walls']);
    unset($map['mapTimeWeather']);
    unset($map['bloodTrackingMarks']);
    if ($bloodTrackingMarks !== []) $map['bloodTrackingMarks'] = $bloodTrackingMarks;
    if ($mapAnimation !== null) $map['mapAnimation'] = $mapAnimation;
    else unset($map['mapAnimation']);
    // A hidden carrier may cast visible light without leaking its token id.
    $map['lights'] = array_map(static function (array $light) use ($visibleIds): array {
        if (($light['carrierTokenId'] ?? null) !== null && !isset($visibleIds[(string) $light['carrierTokenId']])) {
            $light['carrierTokenId'] = null;
            $light['portable'] = false;
        }
        return $light;
    }, $visibleLights);
    if (is_array($fog)) {
        $map['fog'] = $fog;
    } else {
        unset($map['fog']);
    }
    $map['vision'] = [
        'version' => $vision['version'],
        'enabled' => $vision['enabled'],
        'distance' => $vision['distance'],
        'shared' => $vision['shared'] && !$viewerIsIsolated,
    ];
    $map['visionMask'] = $visionMask;
    $map['lightGlow'] = applicationLightGlow($occlusion, $visionMask, $map['gridSize'] ?? 50);
    $map['lightingMode'] = $occlusion['lightingMode'];
    unset($initiative['movementOverrides'],$initiative['roundBaseOrder'],$initiative['delayedTurnIds'],$initiative['previousRoundOrder']);
    $map['tokens'] = $tokens;
    $initiative['order'] = $visibleOrder;
    $initiative['currentTokenId'] = in_array($activeTokenId, $visibleOrder, true) ? $activeTokenId : null;
    $initiative['currentIndex'] = $initiative['currentTokenId'] === null ? 0 : array_search($activeTokenId, $visibleOrder, true);
    $visibleSceneId = '';
    if ($paused) {
        $publishedScene = $fullState['tacticalSync']['publishedActiveScene'] ?? null;
        if (is_array($publishedScene) && is_string($publishedScene['id'] ?? null)) {
            $visibleSceneId = (string) $publishedScene['id'];
        }
    } elseif (is_string($fullState['activeSceneId'] ?? null)) {
        $visibleSceneId = (string) $fullState['activeSceneId'];
    } elseif (is_array($fullState['activeScene'] ?? null) && is_string($fullState['activeScene']['id'] ?? null)) {
        $visibleSceneId = (string) $fullState['activeScene']['id'];
    }
    $map['passages']=publicPassages($fullState,$map,$visibleLayerId,static fn($entry)=>!$strictPointIsHidden($entry['x'],$entry['y']));
    if(array_key_exists('terrainEffects',$map))$map['terrainEffects']=applicationPublicTerrainEffects($map,$visibleLayerId,static fn($x,$y)=>!$strictPointIsHidden($x,$y));
    if(array_key_exists('visionZones',$map))$map['visionZones']=applicationPublicVisionZones($map['visionZones'],['sceneId'=>$visibleSceneId,'layerId'=>$visibleLayerId,'visible'=>static fn($x,$y)=>!$baseStrictPointIsHidden($x,$y)]);
    $resistanceForVisibleToken = static fn(array $visibleToken): array =>
        $resistanceTargetForToken($sourceTokensById[$visibleToken['id']] ?? $visibleToken);
    foreach ($map['tokens'] as &$visibleToken) if (empty($visibleToken['dimSilhouette']))
        $visibleToken['buffVisuals'] = applicationTokenBuffVisuals($visibleToken, $fullState, $visibleSceneId, $resistanceForVisibleToken);
    unset($visibleToken);
    $visibleActionTimers = [];
    $restUsesInOtherScenes = [];
    foreach (is_array($fullState['actionTimers'] ?? null) ? $fullState['actionTimers'] : [] as $timer) {
        if (!is_array($timer)) continue;
        $owned = ($timer['ownerPlayerId'] ?? null) === $accountId;
        $timerScene = (string) ($timer['sceneId'] ?? '');
        if ($timerScene !== $visibleSceneId) {
            $characterId = (string) ($timer['characterId'] ?? '');
            $abilityId = (string) ($timer['abilityId'] ?? '');
            $restRecharge = $timer['restRecharge'] ?? '';
            if ($streamPov || !$owned || ($timer['visibility'] ?? '') === 'public'
                || $characterId === '' || ($characterOwners[$characterId] ?? '') !== $accountId || $abilityId === ''
                || !in_array($restRecharge, ['short', 'long'], true)) continue;
            $restUseCount = (int) ($timer['restUseCount'] ?? 1);
            $key = $timerScene . "\0" . $characterId . "\0" . $abilityId;
            if ($restUseCount <= ($restUsesInOtherScenes[$key]['restUseCount'] ?? 0)) continue;
            // Only the owner's rest quota crosses scenes; clocks and private scene identity stay local.
            $restUsesInOtherScenes[$key] = [
                'id' => $timer['id'] ?? null, 'characterId' => $characterId, 'abilityId' => $abilityId,
                'tokenId' => '', 'sceneId' => '', 'restOnly' => true, 'restRecharge' => $restRecharge,
                'restUseCount' => $restUseCount, 'restUseLimit' => $timer['restUseLimit'] ?? 1,
                'ownedByYou' => true, 'visibility' => 'private', 'cooldownActive' => false,
                'cooldown' => 0, 'usedRound' => 1, 'readyRound' => 1, 'turnKey' => '', 'useCount' => 0,
                'reusableInTurn' => false,
            ];
            continue;
        }
        $tokenId = (string) ($timer['tokenId'] ?? '');
        if (($timer['visibility'] ?? '') !== 'public' && ($timer['abilityId'] ?? '') !== ''
            && ($timer['characterId'] ?? '') === '' && $tokenId !== '') {
            $owned = !$streamPov && isset($ownedVisibleIds[$tokenId])
                && !unitUsesCharacterSheet($sourceTokensById[$tokenId]);
        }
        if (($timer['visibility'] ?? '') !== 'public' && !$owned) {
            continue;
        }
        $visibleActionTimers[] = [
            'id' => $timer['id'] ?? null,
            'label' => $timer['label'] ?? 'Action',
            'cooldown' => (int) ($timer['cooldown'] ?? 1),
            'usedRound' => (int) ($timer['usedRound'] ?? 1),
            'readyRound' => (int) ($timer['readyRound'] ?? 1),
            'ownerLabel' => $timer['ownerLabel'] ?? 'Personnage',
            'visibility' => ($timer['visibility'] ?? '') === 'public' ? 'public' : 'private',
            'ownedByYou' => $owned,
            ...($owned&&($timer['kind']??'')==='weapon-turn-limit'?['kind'=>'weapon-turn-limit','weaponId'=>$timer['weaponId']??'','unitId'=>$timer['unitId']??'','weaponUseLimit'=>(int)($timer['weaponUseLimit']??1),'combatId'=>$timer['combatId']??'']:[]),
            ...($owned && !empty($timer['abilityId']) ? ['restRecharge' => $timer['restRecharge'] ?? 'none', 'restUseCount' => $timer['restUseCount'] ?? (in_array($timer['restRecharge'] ?? '', ['short', 'long'], true) ? 1 : 0), 'restUseLimit' => $timer['restUseLimit'] ?? 1, 'reusableInTurn' => ($timer['reusableInTurn'] ?? false) === true, 'turnKey' => $timer['turnKey'] ?? '', 'useCount' => $timer['useCount'] ?? 0, 'cooldownActive' => $timer['cooldownActive'] ?? true, 'abilityId' => $timer['abilityId'], 'characterId' => $timer['characterId'] ?? '', 'tokenId' => $timer['tokenId'] ?? '', 'sceneId' => $timer['sceneId'] ?? '',...((int)($timer['combatUseLimit']??0)>0?['combatId'=>$timer['combatId']??'','combatUseCount'=>(int)($timer['combatUseCount']??0),'combatUseLimit'=>(int)$timer['combatUseLimit']]:[])] : []),
        ];
    }
    array_push($visibleActionTimers, ...array_values($restUsesInOtherScenes));
    $visibleAbilityValidations = [];
    if (!$streamPov) foreach ($fullState['pendingAbilityCasts'] ?? [] as $entry) {
        $author = $entry['_private']['identity']['id'] ?? '';
        $knownAuthor = $accountId === $author && ($entry['_private']['isGm'] ?? false) !== true;
        $controller = '';
        foreach ($fullState['characters'] ?? [] as $character) if (($character['id'] ?? '') === ($entry['characterId'] ?? '')) $controller = $character['ownerPlayerId'] ?? '';
        if (empty($entry['characterId'])) foreach ($fullState['map']['tokens'] ?? [] as $token) if (($token['id'] ?? '') === ($entry['sourceTokenId'] ?? '')) $controller = $token['controllerPlayerId'] ?? '';
        $publicContext = ($entry['sceneId'] ?? '') === $visibleSceneId && ($entry['layerId'] ?? 'ground') === $visibleLayerId
            && ($entry['cast']['roll']['visibility'] ?? 'gm') !== 'gm'
            && (empty($entry['sourceTokenId']) || isset($clearlyVisibleIds[$entry['sourceTokenId']]));
        if ($knownAuthor || ($publicContext && $controller !== '' && $accountId === $controller)) $visibleAbilityValidations[] = [...publicOnlineAbilityValidation($entry, $accountId), 'ownedByYou' => true];
    }
    $visibleAbilityExecutions = [];
    foreach (normalizeApplicationComplexAbilityExecutions($fullState['abilityExecutions'] ?? []) as $execution) {
        if ((($execution['status'] ?? '') !== 'active' && ($execution['controllerAccountId'] ?? '') !== $accountId)
            || (string) ($execution['sceneId'] ?? '') !== $visibleSceneId
            || (string) ($execution['layerId'] ?? 'ground') !== $visibleLayerId
            || !isset($clearlyVisibleIds[(string) ($execution['sourceTokenId'] ?? '')])) continue;
        $projectedExecution = publicApplicationComplexAbilityExecution($execution, $accountId, false, $tokens);
        if (is_array($projectedExecution)) $visibleAbilityExecutions[] = $projectedExecution;
    }
    $visibleAbilityMarkers = [];
    foreach (applicationComplexAbilityPlacedMarkers($fullState['abilityExecutions'] ?? [], $visibleSceneId, $visibleLayerId, $fullState['map']['tokens'] ?? [], $fullState['nextAttackGuards'] ?? [], $fullState['initiative'] ?? []) as $marker) {
        $owned = $accountId !== '' && ($marker['controllerAccountId'] ?? '') === $accountId;
        if (in_array($marker['visual'] ?? '', ['orb','guard'], true) ? !isset($clearlyVisibleIds[$marker['sourceTokenId'] ?? '']) : (!$owned && $strictPointIsHidden($marker['x'], $marker['y']))) continue;
        $visibleAbilityMarkers[] = [
            'id' => $marker['id'], 'x' => $marker['x'], 'y' => $marker['y'], 'label' => $marker['label'],
            'executionId' => $marker['executionId'], 'sceneId' => $marker['sceneId'], 'layerId' => $marker['layerId'],
            'ownedByYou' => $owned, 'movable' => $marker['movable'],
            'visual' => $marker['visual'] ?? 'marker', 'percent' => (int) ($marker['percent'] ?? 0), 'orbitIndex' => (int) ($marker['orbitIndex'] ?? 0),
            'sourceTokenId' => (string) ($marker['sourceTokenId'] ?? ''),
        ];
    }
    $visibleAttackTokenIds = array_keys($clearlyVisibleIds);
    $visibleDevices=publicDeviceStore($fullState['devices']??dsEmpty(),$streamPov?null:['id'=>$accountId],$characters,['sceneId'=>$visibleSceneId,'layerId'=>$visibleLayerId,'paused'=>$paused,'initiative'=>$initiative,'authorityState'=>$fullState,'resistanceTargetForToken'=>$resistanceTargetForToken,'items'=>$fullState['items']??[],'map'=>$map,'tokens'=>$map['tokens'],'visibleTokenIds'=>$visibleAttackTokenIds,'clearlyVisibleTokenIds'=>array_keys($clearlyVisibleIds),'telluricMap'=>[...$map,'tokens'=>array_values($sourceTokensById)],'occlusion'=>$occlusion],static fn($location)=>!$strictPointIsHidden($location['x'],$location['y']));
    $enchantedWeapons = applicationPublicEnchantedWeaponVisuals($fullState,$map,$visibleSceneId,$visibleLayerId,
        $paused,$clearlyVisibleIds,static fn($x,$y)=>!$strictPointIsHidden($x,$y));
    foreach($visibleDevices['devices'] as $device)if(empty($device['controlOnly'])&&!in_array($device['status'],['inventory','awaiting-launch'],true))$visibleAttackTokenIds[]=$device['id'];
    $nowMilliseconds = (int) floor(microtime(true) * 1000);
    $visibleAbilityCueEvents = [];
    $visibleStatChecks=[];
    $statCheckTokens=array_column($fullState['map']['tokens']??[],null,'id');
    foreach($streamPov?[]:($fullState['statChecks']??[]) as $check){
        if(($check['sceneId']??'')!==$visibleSceneId||($check['layerId']??'')!==$visibleLayerId
            ||!in_array($check['sourceTokenId']??'', $visibleAttackTokenIds,true)||!in_array($check['targetTokenId']??'', $visibleAttackTokenIds,true))continue;
        $visibleStatChecks[]=publicApplicationStatCheck($check,false,
            onlineEffectiveTokenControllerId($statCheckTokens[$check['sourceTokenId']]??[],$characterOwners)===$accountId,
            onlineEffectiveTokenControllerId($statCheckTokens[$check['targetTokenId']]??[],$characterOwners)===$accountId);
    }
    $visibleRestEvents = array_values(array_filter(is_array($fullState['restEvents'] ?? null) ? $fullState['restEvents'] : [],
        static fn (mixed $event): bool => is_array($event) && (string) ($event['sceneId'] ?? '') === $visibleSceneId
            && (int) ($event['expiresAt'] ?? 0) > (int) floor(microtime(true) * 1000)));
    foreach (is_array($fullState['abilityCueEvents'] ?? null) ? $fullState['abilityCueEvents'] : [] as $event) {
        if (!is_array($event) || ($event['sceneId'] ?? '') !== $visibleSceneId
            || (!empty($event['prayerReading']) && applicationLegacyPrayerClient())
            || ($event['layerId'] ?? '') !== $visibleLayerId
            || (int) ($event['expiresAt'] ?? 0) <= $nowMilliseconds
            || ($event['visibility'] ?? 'gm') !== 'public'
            || !validApplicationAbilityCompletionCue($event['completionCue'] ?? null)
            || !is_array($event['completionCue']['sound'] ?? null)&&($event['completionCue']['visual']['kind']??'')!=='message'&&applicationAbilityIcon($event['completionCue']['icon']??null)===null&&applicationSpellVisual($event['completionCue']['spell']??null)===null) continue;
        $cue=normalizeApplicationAbilityCompletionCue($event['completionCue']);
        if(isset($cue['spell'])){$spell=applicationPublicSpellVisual($cue['spell'],['sceneId'=>$visibleSceneId,'layerId'=>$visibleLayerId,'sourceTokenId'=>$event['sourceTokenId']??'','visibleTokenIds'=>$visibleAttackTokenIds,'visible'=>static fn($x,$y)=>!$strictPointIsHidden($x,$y),'paused'=>$paused]);if($spell!==null)$cue['spell']=$spell;else{unset($cue['spell']);$cue['sound']=null;}}
        if(!is_array($cue['sound']??null)&&($cue['visual']['kind']??'')!=='message'&&applicationAbilityIcon($cue['icon']??null)===null&&applicationSpellVisual($cue['spell']??null)===null)continue;
        $visibleAbilityCueEvents[]=[...array_intersect_key($event,array_flip(['id','sceneId','layerId','sourceTokenId','visibility','createdAt','expiresAt','prayerReading'])),'completionCue'=>$cue];
    }
    $visibleMapPings = [];
    foreach (is_array($fullState['mapPings'] ?? null) ? $fullState['mapPings'] : [] as $ping) {
        if (!is_array($ping)
            || (string) ($ping['sceneId'] ?? '') !== $visibleSceneId
            || (int) ($ping['expiresAt'] ?? 0) <= $nowMilliseconds
            || onlineTokenLayerId(['layerId' => $ping['layerId'] ?? 'ground']) !== onlineTokenLayerId([], $map)) {
            continue;
        }
        $visibleMapPings[] = [
            'id' => $ping['id'] ?? null,
            'x' => (float) ($ping['x'] ?? 0),
            'y' => (float) ($ping['y'] ?? 0),
            'author' => $ping['author'] ?? 'MJ',
            'color' => $ping['color'] ?? '#8d72cb',
            'expiresAt' => (int) ($ping['expiresAt'] ?? 0),
            'createdAt' => (int) ($ping['createdAt'] ?? 0),
            'layerId' => onlineTokenLayerId(['layerId' => $ping['layerId'] ?? 'ground']),
        ];
    }
    $pendingMapAttacks = [];

    foreach (is_array($fullState['pendingAttacks'] ?? null) ? $fullState['pendingAttacks'] : [] as $mapAttack) {
        if (!is_array($mapAttack) || ($mapAttack['visibility'] ?? 'public') === 'gm' || !in_array($mapAttack['status'] ?? '', ['awaiting-opposition', 'pending'], true)
            || (string) ($mapAttack['sceneId'] ?? '') !== $visibleSceneId
            || onlinePersistedLayerId($mapAttack) !== $visibleLayerId
            || !in_array($mapAttack['sourceTokenId'] ?? '', $visibleAttackTokenIds, true)
            || !in_array($mapAttack['targetTokenId'] ?? '', $visibleAttackTokenIds, true)) continue;
        $pendingMapAttacks[] = array_intersect_key(publicOnlineAttackResult(
            $mapAttack,
            $visibleTokenDetails[(string) ($mapAttack['sourceTokenId'] ?? '')] ?? false,
            $visibleTokenDetails[(string) ($mapAttack['targetTokenId'] ?? '')] ?? false
        ), array_flip([
            'id', 'sceneId', 'layerId', 'sourceTokenId', 'sourceName', 'targetTokenId', 'targetName', 'attackName', 'hit', 'opposition', 'status'
        ]));
    }
    $pendingOppositions = [];
    $visibleDamageOverTime = [];
    foreach (is_array($fullState['damageOverTime'] ?? null) ? $fullState['damageOverTime'] : [] as $dot) {
        if (!is_array($dot) || ($dot['sceneId'] ?? '') !== $visibleSceneId
            || !in_array($dot['targetTokenId'] ?? '', $visibleAttackTokenIds, true)
            || applicationElementalPeriodicDamageSuppressed($resistanceTargetForToken($sourceTokensById[$dot['targetTokenId']] ?? []), $dot)) continue;
        $visibleDamageOverTime[] = publicOnlineAttackProjectionFields($dot,
            isset($ownedVisibleIds[$dot['targetTokenId']]) || ($visibleTokenDetails[$dot['targetTokenId']] ?? false)
                ? ['id', 'sceneId', 'targetTokenId', 'label', 'remainingTurns', 'formula', 'damageType', 'manualHp', 'direction']
                : ['id', 'sceneId', 'targetTokenId', 'label', 'remainingTurns']);
    }
    foreach (is_array($fullState['pendingAttacks'] ?? null) ? $fullState['pendingAttacks'] : [] as $attack) {
        if (!is_array($attack)
            || ($attack['visibility'] ?? 'public') === 'gm'
            || (string) ($attack['status'] ?? '') !== 'awaiting-opposition'
            || (string) ($attack['sceneId'] ?? '') !== $visibleSceneId
            || onlinePersistedLayerId($attack) !== $visibleLayerId
            || !in_array($attack['sourceTokenId'] ?? '', $visibleAttackTokenIds, true)
            || !in_array($attack['targetTokenId'] ?? '', $visibleAttackTokenIds, true)
            || (empty($attack['areaGateParentId']) && ($attack['attackerRole'] ?? 'player') !== 'gm'
                && (string) ($attack['accountId'] ?? '') === $accountId)) {
            continue;
        }
        $oppositionTarget = null;
        foreach ($tokens as $candidateToken) {
            if ((string) ($candidateToken['id'] ?? '') === (string) ($attack['targetTokenId'] ?? '')) {
                $oppositionTarget = $candidateToken;
                break;
            }
        }
        if (!is_array($oppositionTarget) || ($oppositionTarget['ownedByYou'] ?? false) !== true) continue;
        $pendingOppositions[] = [
            'id' => $attack['id'] ?? null,
            'sceneId' => $attack['sceneId'] ?? null,
            'layerId' => onlinePersistedLayerId($attack),
            'sourceTokenId' => $attack['sourceTokenId'] ?? null,
            'sourceName' => $attack['sourceName'] ?? 'Attaquant',
            'targetTokenId' => $attack['targetTokenId'] ?? null,
            'targetName' => $attack['targetName'] ?? 'Cible',
            'attackName' => $attack['attackName'] ?? 'Attaque',
            ...(!empty($attack['defenseStatId'])?['defenseStatId'=>$attack['defenseStatId'],'defenseRollMode'=>$attack['defenseRollMode']??'normal']:[]),
            'hit' => publicOnlineAttackRoll(
                $attack['hit'] ?? [],
                $visibleTokenDetails[(string) ($attack['sourceTokenId'] ?? '')] ?? false,
                'hit'
            ),
            'createdAt' => $attack['createdAt'] ?? 0,
        ];
    }
    $movementEffectZones=$streamPov?[]:applicationPublicMovementEffectZones($fullState,[...$map,'tokens'=>array_values($sourceTokensById)],$tokens,$visibleSceneId,$visibleLayerId,static fn($x,$y)=>!$strictPointIsHidden($x,$y),$paused);
    $failureId = $streamPov ? null : applicationDiscordDiceFailureId($fullState, $accountId);
    return [
        ...($failureId !== null ? ['discordDiceFailureId' => $failureId] : []),
        'strategyBreak' => applicationStrategyBreakProjection($fullState['strategyBreak'] ?? null),
        'chrono' => applicationChronoProjection($fullState['chrono'] ?? null),
        'tableTokens' => applicationTableTokensProjection($fullState['tableTokens'] ?? null, $identity),
        ...($streamPov?applicationStreamCombatDetails($fullState,[...$map,'tokens'=>array_values($sourceTokensById)],$fullState['initiative']??[],$map['tokens'],(string)($fullState['activeScene']['id']??'')):[]),
        'schemaVersion' => $fullState['schemaVersion'] ?? 1,
        'revision' => $fullState['revision'] ?? 0,
        'updatedAt' => $fullState['updatedAt'] ?? null,
        'session' => stripForbiddenPlayerData($fullState['session'] ?? []),
        'party' => $party,
        'presence' => $presence,
        'myPlayer' => ['id' => $accountId, 'name' => (string) ($identity['display_name'] ?? ''), 'role' => 'player'],
        'preferences' => $preferences,
        'myCharacters' => $myCharacters,
        'luckStatistics' => $visibleLuckStatistics,
        'characterTombstones' => array_values(array_filter(
            is_array($fullState['characterTombstones'] ?? null) ? $fullState['characterTombstones'] : [],
            static fn (mixed $entry): bool => is_array($entry)
                && (!isset($entry['ownerPlayerId']) || (string) $entry['ownerPlayerId'] === $accountId)
        )),
        'tacticalLocked' => $paused,
        'playerMovementMode' => $active ? 'combat' : 'free',
        'map' => $map,
        ...($includeDoorPeek&&!$streamPov?['doorPeek'=>$doorPeek]:[]),
        'initiative' => $initiative,
        'activeScene' => stripForbiddenPlayerData($paused
            ? ($fullState['tacticalSync']['publishedActiveScene'] ?? null)
            : ($fullState['activeScene'] ?? null)),
        // Explicit revelations have already passed the scene/damage guards above
        // and lost private anchor ids. Requiring those removed ids here erased
        // their public animation (notably every forced-public Joker).
        'rolls' => stripForbiddenPlayerData(array_slice(array_values(array_filter($rolls,
            static fn (array $roll): bool => ($roll['gmRevealed'] ?? false) === true
                || onlineMapRollVisible($roll, $visibleSceneId, $visibleLayerId, $visibleAttackTokenIds))), 0, 30)),
        'items' => publicItemStore($fullState['items'] ?? [], $characters, $streamPov?null:['id' => $accountId], ['sceneId' => $visibleSceneId, 'layerId' => $visibleLayerId, 'paused' => $paused,'tokens'=>$streamPov?[]:$map['tokens'],'map'=>$map], static fn($location) => !$strictPointIsHidden($location['x'], $location['y'])),
        'devices' => $visibleDevices,
        'actionTimers' => $visibleActionTimers,
        'abilityExecutions' => $visibleAbilityExecutions,
        'abilityMovementLeases'=>publicAbilityMovementLeases($fullState['abilityMovementLeases']??[],['sceneId'=>$visibleSceneId,'visibleTokenIds'=>array_keys($clearlyVisibleIds)]),
        'damageOverTime' => $visibleDamageOverTime,
        'armorReductionZones' => $paused ? [] : applicationPublicArmorReductionZones($fullState['attackEnhancements'] ?? [],$visibleSceneId,$visibleLayerId,static fn($x,$y)=>!$strictPointIsHidden($x,$y)),
        ...($enchantedWeapons!==[]?['enchantedWeaponVisuals'=>$enchantedWeapons]:[]),
        ...($movementEffectZones!==[]?['movementEffectZones'=>$movementEffectZones]:[]),
        'attackEnhancements' => [
            ...($streamPov || $paused ? [] : applicationUnplacedSheetBonuses($fullState['attackEnhancements'] ?? [], $myCharacters, $sourceTokensById, $visibleSceneId)),
            ...array_values(array_map(static fn(array $effect):array=>applicationPublicOverdriveEffect($effect,!$streamPov&&(in_array(str_replace('character:','',$effect['holder']??''),array_column($myCharacters,'id'),true)||isset($ownedVisibleIds[$effect['targetTokenId']??'']))),array_filter($fullState['attackEnhancements'] ?? [], static fn(array $effect): bool =>
            in_array($effect['expiry']??'',['rests','long-rest','combat-or-rest'],true)
                ? (in_array($effect['expiry']??'',['long-rest','combat-or-rest'],true)&&in_array(str_replace('character:','',$effect['holder']??''),array_column($myCharacters,'id'),true))|| (bool)array_filter($map['tokens']??[],static fn($t)=>applicationEnhancementHolder($t)===($effect['holder']??'')&&(($visibleTokenDetails[$t['id']]??false)||isset($ownedVisibleIds[$t['id']])))
                : ($effect['sceneId'] ?? '') === $visibleSceneId && (($visibleTokenDetails[$effect['targetTokenId'] ?? ''] ?? false) || isset($ownedVisibleIds[$effect['targetTokenId'] ?? ''])))))],
        'nextAttackGuards' => array_values(array_map(static fn(array $guard): array => publicOnlineAttackProjectionFields($guard,
            ['id', 'sceneId', 'targetTokenId', 'label', 'percent', 'trigger', 'persistent','effectId','budget','lifecycle','damageTypes','stackGroup','armorStacking']),
            array_filter($fullState['nextAttackGuards'] ?? [], static fn(array $guard): bool => ($guard['sceneId'] ?? '') === $visibleSceneId
                && (($visibleTokenDetails[$guard['targetTokenId'] ?? ''] ?? false) || isset($ownedVisibleIds[$guard['targetTokenId'] ?? '']))))),
        'abilityMarkers' => $visibleAbilityMarkers,
        'abilityCueEvents' => $visibleAbilityCueEvents,
        'restEvents' => $visibleRestEvents,
        'pendingAbilityCasts' => $visibleAbilityValidations,
        'statChecks' => $visibleStatChecks,
        'pendingOppositions' => array_slice($pendingOppositions, 0, XAR_PENDING_ATTACK_MAXIMUM),
        'pendingMapAttacks' => array_slice($pendingMapAttacks, 0, XAR_PENDING_ATTACK_MAXIMUM),
        'mapPings' => $visibleMapPings,
        'tracks' => stripForbiddenPlayerData($fullState['tracks'] ?? []),
        'audio' => stripForbiddenPlayerData($fullState['audio'] ?? null),
    ];
}

function requestedOnlineStateRevision(): ?int
{
    if (!array_key_exists('since', $_GET)) {
        return null;
    }
    $value = $_GET['since'];
    if (!is_string($value) && !is_int($value)) {
        sendError(400, 'Révision conditionnelle invalide.', 'invalid_since_revision');
    }
    $raw = trim((string) $value);
    if (preg_match('/^(?:0|[1-9][0-9]{0,18})$/D', $raw) !== 1) {
        sendError(400, 'Révision conditionnelle invalide.', 'invalid_since_revision');
    }
    $revision = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($revision === false) {
        sendError(400, 'Révision conditionnelle invalide.', 'invalid_since_revision');
    }
    return (int) $revision;
}

function onlineStateRevisionIsCurrent(int $requestedRevision, int $globalRevision): bool
{
    return $requestedRevision === $globalRevision;
}

function readOnlineState(PDO $connection, bool $headOnly = false): never
{
    $streamPov = ($_GET['view'] ?? '') === 'stream';
    $identity = requireIdentity($connection, !$streamPov && !$headOnly);
    $inbox = $streamPov ? [] : privateTableProjection($identity);
    if ($streamPov && ($identity['permanent_role'] ?? '') !== 'gm') sendError(403, 'La diffusion commune est réservée au lien Stream du MJ.', 'stream_forbidden');
    // Certains comptes ont été ajoutés une seconde fois au roster avant que
    // l'ancien propriétaire player-... ne soit rapproché du compte authentifié.
    // La réparation doit précéder le chemin `since`, sinon un joueur déjà
    // connecté peut recevoir "unchanged" indéfiniment et ne jamais revoir ses
    // fiches. Une lecture HEAD reste strictement sans effet de bord.
    if (!$headOnly) {
        repairOnlineRosterOwnershipsOnRead($connection, $identity);
    }
    $since = requestedOnlineStateRevision();
    if ($since !== null) {
        $clock = domainClockRecord($connection);
        if ($clock['initializedAt'] === null) {
            ensureDomainStoreInitialized($connection);
            $clock = domainClockRecord($connection);
        }
        if (onlineStateRevisionIsCurrent($since, (int) $clock['globalRevision'])) {
            sendJson(200, [
                'ok' => true,
                'unchanged' => true,
                ...$inbox,
                'state' => null,
                'revision' => (int) $clock['globalRevision'],
            ], $headOnly);
        }
    }
    // Common Stream vision only needs the published scene, even when its
    // capability belongs to an MJ. Keep the complete world for private MJ reads.
    $record = !$streamPov && (string) $identity['effective_mode'] === 'gm'
        ? domainApplicationStateRecord($connection)
        : playerApplicationStateRecord($connection);
    $presence = $streamPov ? [] : liveOnlinePresence($connection);
    if (!is_array($record) || $record['state'] === []) {
        sendJson(200, ['ok' => true, ...$inbox, 'state' => null, 'revision' => 0, 'presence' => $presence], $headOnly);
    }
    $state = sanitizeStateImageReferences($record['state']);
    $state['revision'] = $record['revision'];
    $state['chrono'] = applicationChronoProjection($state['chrono'] ?? null);
    $visible = $streamPov ? publicPlayerState($state, $identity, [], true) : ((string) $identity['effective_mode'] === 'gm' ? applicationCompatiblePrayerActivity($state) : publicPlayerState($state, $identity, $presence, false, true));
    unset($visible['discordDiceFailures']);
    sendJson(200, ['ok' => true, ...$inbox, 'state' => $visible, 'revision' => $record['revision'], 'presence' => $presence], $headOnly);
}

function rejectLegacyOnlineState(PDO $connection): never
{
    requireGmIdentity($connection);
    sendJson(426, [
        'ok' => false,
        'error' => 'Cette version utilise encore l’ancien état global. Installez une version compatible avec les documents révisionnés depuis Microsoft Store dès qu’elle y est disponible.',
        'code' => 'domain_client_required',
        'minimumVersion' => '1.16.0',
        'latestVersion' => '1.16.0',
        'storeId' => '9N5N5M67N704',
    ]);
}

function findEntryIndex(array $entries, string $id): int
{
    foreach ($entries as $index => $entry) {
        if (is_array($entry) && (string) ($entry['id'] ?? '') === $id) {
            return (int) $index;
        }
    }
    return -1;
}

function onlineDeclaredLegacyOwnerAliases(): array
{
    // These are the only historical owner identifiers verified by the owner.
    // Never derive ownership from a display name, username or character name.
    return [
        'player-7fd6193e-b970-4d76-bbb9-11fc8ef8d386' => 'ada',
        'player-f11f894b-660c-4d2d-97e6-5de1b2b785e7' => 'innota',
    ];
}

function rosterMigrationCandidateIndex(
    array $players,
    string $accountId,
    array $identity
): int {
    $accountAliases = array_values(array_unique(array_filter(array_map(
        static fn (mixed $value): string => strtolower(trim((string) $value)),
        [$identity['username'] ?? '', $identity['display_name'] ?? '']
    ))));
    $declaredOwnerIds = [];
    foreach (onlineDeclaredLegacyOwnerAliases() as $ownerId => $accountAlias) {
        if (in_array($accountAlias, $accountAliases, true)) {
            $declaredOwnerIds[strtolower($ownerId)] = true;
        }
    }
    $candidates = [];
    foreach ($players as $index => $player) {
        if (!is_array($player)) {
            continue;
        }
        $id = strtolower(trim((string) ($player['id'] ?? '')));
        if ($id === strtolower($accountId)) {
            continue;
        }
        if (isset($declaredOwnerIds[$id])) {
            $candidates[(int) $index] = true;
        }
    }
    return count($candidates) === 1 ? (int) array_key_first($candidates) : -1;
}

function onlineRosterOwnershipRepairVersion(array $roster): int
{
    return max(0, (int) ($roster['_ownershipRepairVersion'] ?? 0));
}

function onlineRosterOwnershipRepairStatus(PDO $connection): array
{
    ensureDomainStoreInitialized($connection);
    $roster = applicationDomainPayload(applicationDomainRecords($connection, ['roster']), 'roster');
    return [
        'version' => onlineRosterOwnershipRepairVersion($roster),
        'appliedAccounts' => max(0, (int) ($roster['_ownershipRepairAppliedAccounts'] ?? 0)),
        'appliedCharacters' => max(0, (int) ($roster['_ownershipRepairAppliedCharacters'] ?? 0)),
        'appliedTokens' => max(0, (int) ($roster['_ownershipRepairAppliedTokens'] ?? 0)),
        'declaredCharacters' => max(0, (int) ($roster['_ownershipRepairDeclaredCharacters'] ?? 0)),
        'declaredCharactersMissing' => max(0, (int) ($roster['_ownershipRepairDeclaredCharactersMissing'] ?? 0)),
        'declaredCharactersAmbiguous' => max(0, (int) ($roster['_ownershipRepairDeclaredCharactersAmbiguous'] ?? 0)),
        'unassignedCharacters' => max(0, (int) ($roster['_ownershipRepairUnassignedCharacters'] ?? 0)),
        'removedRosterGhosts' => max(0, (int) ($roster['_ownershipRepairRemovedRosterGhosts'] ?? 0)),
        'retainedRosterOnlyPlayers' => max(0, (int) ($roster['_ownershipRepairRetainedRosterOnlyPlayers'] ?? 0)),
        'duplicateActiveAccountDisplays' => max(0, (int) ($roster['_ownershipRepairDuplicateActiveAccountDisplays'] ?? 0)),
        'declaredTokens' => max(0, (int) ($roster['_ownershipRepairDeclaredTokens'] ?? 0)),
        'declaredTokensIncorrect' => max(0, (int) ($roster['_ownershipRepairDeclaredTokensIncorrect'] ?? 0)),
    ];
}

function onlineDuplicateActiveAccountDisplayCount(array $accounts): int
{
    $counts = [];
    foreach ($accounts as $account) {
        if (!is_array($account)) {
            continue;
        }
        $displayName = strtolower(trim((string) ($account['display_name'] ?? '')));
        if ($displayName !== '') {
            $counts[$displayName] = ($counts[$displayName] ?? 0) + 1;
        }
    }
    return array_sum(array_map(static fn (int $count): int => max(0, $count - 1), $counts));
}

function onlineCharacterOwnerIdsAfterRepair(
    array $records,
    array $proposals,
    array $declaredAssignments
): array {
    $reassignedOwners = [];
    foreach ($proposals as $accountId => $proposal) {
        $oldId = (string) ($proposal['oldId'] ?? '');
        if ($oldId !== '') {
            $reassignedOwners[$oldId] = (string) $accountId;
        }
    }
    $owners = [];
    foreach ($records as $key => $record) {
        if (!str_starts_with($key, 'character:')) {
            continue;
        }
        $ownerPlayerId = (string) (applicationDomainPayload($records, $key)['ownerPlayerId'] ?? '');
        $ownerPlayerId = (string) ($declaredAssignments[$key] ?? $reassignedOwners[$ownerPlayerId] ?? $ownerPlayerId);
        if ($ownerPlayerId !== '') {
            $owners[$ownerPlayerId] = true;
        }
    }
    return $owners;
}

function onlineRetainedRosterOnlyPlayerCount(
    array $roster,
    array $accounts,
    array $records,
    array $proposals,
    array $declaredAssignments
): int {
    $retainedIds = onlineCharacterOwnerIdsAfterRepair($records, $proposals, $declaredAssignments);
    foreach ($accounts as $account) {
        if (is_array($account) && (string) ($account['id'] ?? '') !== '') {
            $retainedIds[(string) $account['id']] = true;
        }
    }
    $retainedRosterOnlyPlayers = 0;
    foreach (is_array($roster['players'] ?? null) ? $roster['players'] : [] as $player) {
        $playerId = is_array($player) ? (string) ($player['id'] ?? '') : '';
        if ($playerId !== '' && !isset($retainedIds[$playerId])) {
            $retainedRosterOnlyPlayers++;
        }
    }
    return $retainedRosterOnlyPlayers;
}

function onlineUnassignedCharacterCountAfterRepair(
    array $records,
    array $accounts,
    array $proposals,
    array $declaredAssignments = []
): int
{
    $activeAccountIds = [];
    foreach ($accounts as $account) {
        if (is_array($account) && (string) ($account['id'] ?? '') !== '') {
            $activeAccountIds[(string) $account['id']] = true;
        }
    }
    $reassignedOwners = [];
    foreach ($proposals as $accountId => $proposal) {
        $oldId = (string) ($proposal['oldId'] ?? '');
        if ($oldId !== '') {
            $reassignedOwners[$oldId] = (string) $accountId;
        }
    }
    $unassigned = 0;
    foreach ($records as $key => $record) {
        if (!str_starts_with($key, 'character:')) {
            continue;
        }
        $ownerPlayerId = (string) (applicationDomainPayload($records, $key)['ownerPlayerId'] ?? '');
        $ownerPlayerId = (string) ($declaredAssignments[$key] ?? $reassignedOwners[$ownerPlayerId] ?? $ownerPlayerId);
        if ($ownerPlayerId === '' || !isset($activeAccountIds[$ownerPlayerId])) {
            $unassigned++;
        }
    }
    return $unassigned;
}

function onlineUniqueAccountIdForAlias(array $accounts, string $alias): string
{
    $alias = strtolower(trim($alias));
    if ($alias === '') {
        return '';
    }
    $matches = [];
    foreach (['username', 'display_name'] as $field) {
        foreach ($accounts as $account) {
            if (!is_array($account) || strtolower(trim((string) ($account[$field] ?? ''))) !== $alias) {
                continue;
            }
            $accountId = (string) ($account['id'] ?? '');
            if ($accountId !== '') {
                $matches[$accountId] = true;
            }
        }
    }
    return count($matches) === 1 ? (string) array_key_first($matches) : '';
}

function onlineDeclaredCharacterAssignmentAnalysis(array $records, array $accounts): array
{
    $declaredCharacterGroups = [
        ['aliases' => ['kokaku'], 'accountAlias' => 'goldark'],
        ['aliases' => ['inho'], 'accountAlias' => 'innota'],
        ['aliases' => ['ada'], 'accountAlias' => 'ada'],
        ['aliases' => ['vraska'], 'accountAlias' => 'ada'],
        ['aliases' => ['gohachu', 'gohachu forgefer'], 'accountAlias' => 'hohachu'],
    ];
    $charactersByDeclaredName = [];
    foreach ($declaredCharacterGroups as $declaration) {
        foreach ($declaration['aliases'] as $characterAlias) {
            $charactersByDeclaredName[$characterAlias] = [];
        }
    }
    foreach ($records as $key => $record) {
        if (!str_starts_with($key, 'character:')) {
            continue;
        }
        $characterName = strtolower(trim((string) (applicationDomainPayload($records, $key)['name'] ?? '')));
        if (array_key_exists($characterName, $charactersByDeclaredName)) {
            $charactersByDeclaredName[$characterName][] = $key;
        }
    }
    $assignments = [];
    $missing = 0;
    $ambiguous = 0;
    foreach ($declaredCharacterGroups as $declaration) {
        $characterKeys = [];
        foreach ($declaration['aliases'] as $characterAlias) {
            $characterKeys = array_merge($characterKeys, $charactersByDeclaredName[$characterAlias]);
        }
        if ($characterKeys === []) {
            $missing++;
            continue;
        }
        if (count($characterKeys) !== 1) {
            $ambiguous++;
            continue;
        }
        $accountId = onlineUniqueAccountIdForAlias($accounts, (string) $declaration['accountAlias']);
        if ($accountId !== '') {
            $assignments[$characterKeys[0]] = $accountId;
        }
    }
    return ['assignments' => $assignments, 'missing' => $missing, 'ambiguous' => $ambiguous];
}

function onlineDeclaredCharacterAssignments(array $records, array $accounts): array
{
    return onlineDeclaredCharacterAssignmentAnalysis($records, $accounts)['assignments'];
}

function onlinePendingDomainPayload(array $pending, array $records, string $key): array
{
    if (is_array($pending[$key]['payload'] ?? null)) {
        return $pending[$key]['payload'];
    }
    return applicationDomainPayload($records, $key);
}

function onlineDeclaredTokenTargets(array $records, array $assignments): array
{
    $byCharacterId = [];
    $byLinkedTokenId = [];
    foreach ($assignments as $key => $accountId) {
        $character = applicationDomainPayload($records, (string) $key);
        $characterId = trim((string) ($character['id'] ?? substr((string) $key, strlen('character:'))));
        $accountId = trim((string) $accountId);
        if ($characterId === '' || $accountId === '') {
            continue;
        }
        $byCharacterId[$characterId] = $accountId;
        foreach (is_array($character['linkedTokens'] ?? null) ? $character['linkedTokens'] : [] as $linkedToken) {
            $linkedTokenId = is_array($linkedToken) ? trim((string) ($linkedToken['id'] ?? '')) : '';
            if ($linkedTokenId !== '') {
                $byLinkedTokenId[$linkedTokenId] = !isset($byLinkedTokenId[$linkedTokenId]) || $byLinkedTokenId[$linkedTokenId] === $accountId
                    ? $accountId : '';
            }
        }
    }
    return compact('byCharacterId', 'byLinkedTokenId');
}

function onlineDeclaredTokenTargetAccountId(array $token, array $targets): string
{
    $characterId = trim((string) ($token['characterId'] ?? ''));
    $target = trim((string) ($targets['byCharacterId'][$characterId] ?? ''));
    if ($target !== '') {
        return $target;
    }
    $linkedTokenId = trim((string) ($token['linkedTokenId'] ?? ''));
    $target = trim((string) ($targets['byLinkedTokenId'][$linkedTokenId] ?? ''));
    if ($linkedTokenId !== '' && $target !== '') {
        return $target;
    }
    return '';
}

function onlineDeclaredTokenOwnershipStatus(array $records, array $pending, array $assignments): array
{
    $effectiveRecords = $records;
    foreach ($pending as $key => $change) {
        if (is_array($change['payload'] ?? null)) {
            $effectiveRecords[(string) $key] = ['payload' => $change['payload']];
        }
    }
    $targets = onlineDeclaredTokenTargets($effectiveRecords, $assignments);
    $matched = 0;
    $correct = 0;
    foreach ($effectiveRecords as $key => $record) {
        if (!str_starts_with((string) $key, 'token:')) {
            continue;
        }
        $token = applicationDomainPayload($effectiveRecords, (string) $key);
        $target = onlineDeclaredTokenTargetAccountId($token, $targets);
        if ($target === '') {
            continue;
        }
        $matched++;
        if ((string) ($token['controllerPlayerId'] ?? '') === $target) {
            $correct++;
        }
    }
    return ['matched' => $matched, 'correct' => $correct, 'incorrect' => max(0, $matched - $correct)];
}

function queueOnlineDeclaredCharacterAssignments(
    array &$pending,
    array $records,
    array $assignments,
    int $now
): array {
    $changedCharacters = 0;
    $changedTokens = 0;
    $changedAccounts = [];
    $targets = onlineDeclaredTokenTargets($records, $assignments);
    foreach ($assignments as $key => $accountId) {
        $character = onlinePendingDomainPayload($pending, $records, (string) $key);
        if ((string) ($character['ownerPlayerId'] ?? '') === (string) $accountId) {
            continue;
        }
        $character['ownerPlayerId'] = (string) $accountId;
        $character['_updatedAt'] = $now;
        queueOnlineDomainUpsert($pending, $records, (string) $key, $character);
        $changedCharacters++;
        $changedAccounts[(string) $accountId] = true;
    }

    foreach ($records as $key => $record) {
        if (str_starts_with($key, 'token:')) {
            $token = onlinePendingDomainPayload($pending, $records, $key);
            $target = onlineDeclaredTokenTargetAccountId($token, $targets);
            if ($target !== '' && (string) ($token['controllerPlayerId'] ?? '') !== $target) {
                $token['controllerPlayerId'] = $target;
                $token['_updatedAt'] = $now;
                queueOnlineDomainUpsert($pending, $records, $key, $token);
                $changedTokens++;
            }
            continue;
        }
        if (!str_starts_with($key, 'presentation:') && $key !== 'detached-combat') {
            continue;
        }
        $presentation = onlinePendingDomainPayload($pending, $records, $key);
        if (!is_array($presentation['map']['tokens'] ?? null)) {
            continue;
        }
        $changed = false;
        foreach ($presentation['map']['tokens'] as &$token) {
            if (!is_array($token)) {
                continue;
            }
            $target = onlineDeclaredTokenTargetAccountId($token, $targets);
            if ($target !== '' && (string) ($token['controllerPlayerId'] ?? '') !== $target) {
                $token['controllerPlayerId'] = $target;
                $token['_updatedAt'] = $now;
                $changed = true;
            }
        }
        unset($token);
        if ($changed) {
            queueOnlineDomainUpsert($pending, $records, $key, $presentation);
        }
    }

    $activity = onlinePendingDomainPayload($pending, $records, 'activity');
    $activityChanged = false;
    foreach (is_array($activity['actionTimers'] ?? null) ? $activity['actionTimers'] : [] as $index => $timer) {
        if (!is_array($timer)) {
            continue;
        }
        $target = (string) ($targets['byCharacterId'][(string) ($timer['characterId'] ?? '')] ?? '');
        if ($target !== '' && (string) ($timer['ownerPlayerId'] ?? '') !== $target) {
            $activity['actionTimers'][$index]['ownerPlayerId'] = $target;
            $activity['actionTimers'][$index]['updatedAt'] = gmdate('c');
            $activityChanged = true;
        }
    }
    if ($activityChanged) {
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    }
    return ['characters' => $changedCharacters, 'tokens' => $changedTokens, 'accounts' => array_keys($changedAccounts)];
}

function onlineIdentityLegacyOwnerId(array $records, string $accountId, array $identity): string
{
    $roster = applicationDomainPayload($records, 'roster');
    $players = is_array($roster['players'] ?? null) ? $roster['players'] : [];
    $ownerCharacterCounts = [];
    foreach ($records as $key => $record) {
        if (!str_starts_with($key, 'character:')) {
            continue;
        }
        $character = applicationDomainPayload($records, $key);
        $ownerPlayerId = (string) ($character['ownerPlayerId'] ?? '');
        if ($ownerPlayerId === '' || $ownerPlayerId === $accountId) {
            continue;
        }
        $ownerCharacterCounts[$ownerPlayerId] = ($ownerCharacterCounts[$ownerPlayerId] ?? 0) + 1;
    }

    $candidates = [];
    $rosterIndex = rosterMigrationCandidateIndex($players, $accountId, $identity);
    if ($rosterIndex >= 0) {
        $rosterOwnerId = (string) ($players[$rosterIndex]['id'] ?? '');
        if (($ownerCharacterCounts[$rosterOwnerId] ?? 0) > 0) {
            $candidates[$rosterOwnerId] = true;
        }
    }
    return count($candidates) === 1 ? (string) array_key_first($candidates) : '';
}

function onlineRosterOwnershipProposals(array $records, array $accounts): array
{
    $accountIds = [];
    foreach ($accounts as $account) {
        if (is_array($account) && (string) ($account['id'] ?? '') !== '') {
            $accountIds[(string) $account['id']] = true;
        }
    }

    $characterCounts = [];
    foreach ($records as $key => $record) {
        if (!str_starts_with($key, 'character:')) {
            continue;
        }
        $ownerPlayerId = (string) (applicationDomainPayload($records, $key)['ownerPlayerId'] ?? '');
        if ($ownerPlayerId !== '') {
            $characterCounts[$ownerPlayerId] = ($characterCounts[$ownerPlayerId] ?? 0) + 1;
        }
    }

    $proposals = [];
    $claims = [];
    foreach ($accounts as $account) {
        if (!is_array($account)) {
            continue;
        }
        $accountId = (string) ($account['id'] ?? '');
        // Un compte peut déjà posséder une fiche créée après l'incident tout en
        // ayant encore ses anciennes fiches sur un propriétaire historique.
        // Dans ce cas, il faut fusionner les deux ensembles au lieu de sauter le
        // compte entier.
        if ($accountId === '') {
            continue;
        }
        $candidateIdentity = [
            'id' => $accountId,
            'username' => (string) ($account['username'] ?? ''),
            'display_name' => (string) ($account['display_name'] ?? ''),
        ];
        $oldId = onlineIdentityLegacyOwnerId($records, $accountId, $candidateIdentity);
        if ($oldId === '' || $oldId === $accountId || isset($accountIds[$oldId])
            || ($characterCounts[$oldId] ?? 0) === 0) {
            continue;
        }
        $proposals[$accountId] = ['oldId' => $oldId, 'identity' => $candidateIdentity];
        $claims[$oldId][] = $accountId;
    }
    foreach ($proposals as $accountId => $proposal) {
        if (count($claims[(string) $proposal['oldId']] ?? []) !== 1) {
            unset($proposals[$accountId]);
        }
    }
    return $proposals;
}

function queueOnlinePlayerOwnershipRepair(
    array &$pending,
    array $records,
    array &$roster,
    string $oldId,
    string $accountId,
    int $now
): void {
    $preferences = is_array($roster['playerPreferences'] ?? null) ? $roster['playerPreferences'] : [];
    if (is_array($preferences[$oldId] ?? null)) {
        $legacyPreferences = $preferences[$oldId];
        $accountPreferences = is_array($preferences[$accountId] ?? null) ? $preferences[$accountId] : [];
        $preferences[$accountId] = array_replace($legacyPreferences, $accountPreferences);
    }
    unset($preferences[$oldId]);
    $roster['playerPreferences'] = $preferences;
    foreach (['playerTombstones', 'characterTombstones'] as $listKey) {
        if (!is_array($roster[$listKey] ?? null)) {
            continue;
        }
        foreach ($roster[$listKey] as &$entry) {
            if (!is_array($entry)) {
                continue;
            }
            if (($entry['ownerPlayerId'] ?? null) === $oldId) {
                $entry['ownerPlayerId'] = $accountId;
            }
            if ($listKey === 'playerTombstones' && ($entry['id'] ?? null) === $oldId) {
                $entry['id'] = $accountId;
            }
        }
        unset($entry);
    }
    foreach ($records as $key => $record) {
        if (str_starts_with($key, 'character:')) {
            $payload = applicationDomainPayload($records, $key);
            if (($payload['ownerPlayerId'] ?? null) === $oldId) {
                $payload['ownerPlayerId'] = $accountId;
                $payload['_updatedAt'] = $now;
                queueOnlineDomainUpsert($pending, $records, $key, $payload);
            }
        } elseif (str_starts_with($key, 'token:')) {
            $payload = applicationDomainPayload($records, $key);
            if (($payload['controllerPlayerId'] ?? null) === $oldId) {
                $payload['controllerPlayerId'] = $accountId;
                $payload['_updatedAt'] = $now;
                queueOnlineDomainUpsert($pending, $records, $key, $payload);
            }
        } elseif (str_starts_with($key, 'presentation:') || $key === 'detached-combat') {
            $payload = applicationDomainPayload($records, $key);
            if (!is_array($payload['map']['tokens'] ?? null)) {
                continue;
            }
            $changed = false;
            foreach ($payload['map']['tokens'] as &$token) {
                if (is_array($token) && ($token['controllerPlayerId'] ?? null) === $oldId) {
                    $token['controllerPlayerId'] = $accountId;
                    $token['_updatedAt'] = $now;
                    $changed = true;
                }
            }
            unset($token);
            if ($changed) {
                queueOnlineDomainUpsert($pending, $records, $key, $payload);
            }
        }
    }
    $activity = applicationDomainPayload($records, 'activity');
    $activityChanged = false;
    foreach (is_array($activity['actionTimers'] ?? null) ? $activity['actionTimers'] : [] as $index => $timer) {
        if (is_array($timer) && ($timer['ownerPlayerId'] ?? null) === $oldId) {
            $activity['actionTimers'][$index]['ownerPlayerId'] = $accountId;
            $activity['actionTimers'][$index]['updatedAt'] = gmdate('c');
            $activityChanged = true;
        }
    }
    if ($activityChanged) {
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    }
}

function repairOnlineRosterOwnershipsOnRead(PDO $connection, array $identity): int
{
    // Une seule réconciliation globale par version. Le marqueur reste dans le
    // roster et n'impose ni migration SQL ni révocation des sessions.
    ensureDomainStoreInitialized($connection);
    $rosterRecords = applicationDomainRecords($connection, ['roster']);
    $roster = applicationDomainPayload($rosterRecords, 'roster');
    if (onlineRosterOwnershipRepairVersion($roster) >= XAR_IDENTITY_OWNERSHIP_REPAIR_VERSION) {
        return 0;
    }

    $repaired = 0;
    $changed = false;
    $connection->beginTransaction();
    try {
        $clock = domainClockRecord($connection, true);
        $records = applicationDomainRecords($connection);
        $roster = applicationDomainPayload($records, 'roster', [
            'players' => [], 'characterOrder' => [], 'playerPreferences' => [],
            'playerTombstones' => [], 'characterTombstones' => [],
        ]);
        if (onlineRosterOwnershipRepairVersion($roster) < XAR_IDENTITY_OWNERSHIP_REPAIR_VERSION) {
            $accountsStatement = $connection->query(
                'SELECT id, username, display_name FROM accounts WHERE revoked_at IS NULL ORDER BY id'
            );
            $accounts = $accountsStatement === false ? [] : $accountsStatement->fetchAll();
            // Préparer toutes les propositions avant d'écrire empêche deux
            // comptes homonymes de réclamer le même propriétaire historique.
            $proposals = onlineRosterOwnershipProposals($records, $accounts);
            $declaredAnalysis = onlineDeclaredCharacterAssignmentAnalysis($records, $accounts);
            $declaredAssignments = $declaredAnalysis['assignments'];
            $pending = [];
            $players = is_array($roster['players'] ?? null) ? $roster['players'] : [];
            $now = (int) floor(microtime(true) * 1000);
            $repairedAccountIds = [];
            foreach ($proposals as $accountId => $proposal) {
                $oldId = (string) $proposal['oldId'];
                $pendingIndex = findEntryIndex($players, $oldId);
                $accountIndex = findEntryIndex($players, (string) $accountId);
                $displayName = (string) ($proposal['identity']['display_name'] ?? 'Compte relié');
                if ($accountIndex >= 0) {
                    $players[$accountIndex]['name'] = $displayName;
                    $players[$accountIndex]['_updatedAt'] = $now;
                    if ($pendingIndex >= 0 && $pendingIndex !== $accountIndex) {
                        array_splice($players, $pendingIndex, 1);
                    }
                } elseif ($pendingIndex >= 0) {
                    $players[$pendingIndex]['id'] = (string) $accountId;
                    $players[$pendingIndex]['name'] = $displayName;
                    $players[$pendingIndex]['_updatedAt'] = $now;
                } else {
                    $players[] = [
                        'id' => (string) $accountId,
                        'name' => $displayName,
                        '_updatedAt' => $now,
                    ];
                }
                queueOnlinePlayerOwnershipRepair($pending, $records, $roster, $oldId, (string) $accountId, $now);
                $repaired++;
                $repairedAccountIds[(string) $accountId] = true;
            }

            $declaredRepair = queueOnlineDeclaredCharacterAssignments(
                $pending,
                $records,
                $declaredAssignments,
                $now
            );
            foreach ($declaredRepair['accounts'] as $accountId) {
                $repairedAccountIds[(string) $accountId] = true;
            }
            $repaired = count($repairedAccountIds);

            $accountsById = [];
            foreach ($accounts as $account) {
                if (is_array($account) && (string) ($account['id'] ?? '') !== '') {
                    $accountsById[(string) $account['id']] = $account;
                }
            }
            foreach (array_unique(array_values($declaredAssignments)) as $accountId) {
                $account = $accountsById[(string) $accountId] ?? null;
                if (!is_array($account)) {
                    continue;
                }
                $accountIndex = findEntryIndex($players, (string) $accountId);
                $displayName = trim((string) ($account['display_name'] ?? '')) ?: trim((string) ($account['username'] ?? ''));
                if ($accountIndex < 0) {
                    $players[] = [
                        'id' => (string) $accountId,
                        'name' => $displayName !== '' ? $displayName : 'Compte relié',
                        '_updatedAt' => $now,
                    ];
                } else {
                    $players[$accountIndex]['name'] = $displayName !== '' ? $displayName : 'Compte relié';
                    $players[$accountIndex]['_updatedAt'] = $now;
                }
            }

            $roster['players'] = $players;
            $retainedRosterOnlyPlayers = onlineRetainedRosterOnlyPlayerCount(
                $roster,
                $accounts,
                $records,
                $proposals,
                $declaredAssignments
            );
            $removedRosterGhosts = 0;
            $roster['_ownershipRepairVersion'] = XAR_IDENTITY_OWNERSHIP_REPAIR_VERSION;
            $roster['_ownershipRepairAppliedAccounts'] = $repaired;
            $roster['_ownershipRepairAppliedCharacters'] = (int) $declaredRepair['characters'];
            $roster['_ownershipRepairAppliedTokens'] = (int) $declaredRepair['tokens'];
            $roster['_ownershipRepairDeclaredCharacters'] = count($declaredAssignments);
            $roster['_ownershipRepairDeclaredCharactersMissing'] = (int) $declaredAnalysis['missing'];
            $roster['_ownershipRepairDeclaredCharactersAmbiguous'] = (int) $declaredAnalysis['ambiguous'];
            $roster['_ownershipRepairRemovedRosterGhosts'] = $removedRosterGhosts;
            $roster['_ownershipRepairRetainedRosterOnlyPlayers'] = $retainedRosterOnlyPlayers;
            $roster['_ownershipRepairDuplicateActiveAccountDisplays'] = onlineDuplicateActiveAccountDisplayCount($accounts);
            $roster['_ownershipRepairUnassignedCharacters'] = onlineUnassignedCharacterCountAfterRepair(
                $records,
                $accounts,
                $proposals,
                $declaredAssignments
            );
            $tokenOwnershipStatus = onlineDeclaredTokenOwnershipStatus($records, $pending, $declaredAssignments);
            $roster['_ownershipRepairDeclaredTokens'] = (int) $tokenOwnershipStatus['matched'];
            $roster['_ownershipRepairDeclaredTokensIncorrect'] = (int) $tokenOwnershipStatus['incorrect'];
            queueOnlineDomainUpsert($pending, $records, 'roster', $roster);
            if ($pending !== []) {
                persistDomainChangesInTransaction($connection, $identity, $clock, array_values($pending));
                $changed = true;
            }
        }
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
    if ($changed) {
        cleanupApplicationDomainHistory($connection);
    }
    return $repaired;
}

function cleanPlayerCharacter(array $character, string $accountId): array
{
    $character = playerCharacterPatch([], $character);
    $id = (string) ($character['id'] ?? '');
    if (preg_match('/^character-[A-Za-z0-9_-]{8,150}$/', $id) !== 1) {
        $id = 'character-' . randomToken(12);
    }
    $character['id'] = $id;
    $character['ownerPlayerId'] = $accountId;
    $character['_updatedAt'] = (int) floor(microtime(true) * 1000);
    return $character;
}

function validOnlineRollFormula(string $formula): bool { return validEffectFormula($formula); }

function normalizeOnlineDamageType(mixed $value): string
{
    return applicationDamageType($value) ?? 'physical';
}

function normalizeOnlineTemporalPerception(mixed $value): string
{
    return strtolower(trim((string) $value)) === 'fast' ? 'fast' : 'normal';
}

function normalizeOnlineMagicResistance(mixed $value = 0): array
{
    $percent = is_numeric($value) ? max(0, min(100, (int) $value)) : 0;
    return ['category' => $percent > 0 ? 'special' : 'none', 'percent' => $percent];
}

function normalizeOnlineArmorProfile(mixed $category, mixed $value): array
{
    $percent = max(0, min(100, is_numeric($value) ? (int) $value : 0));
    $fixed = ['none' => 0, 'light' => 10, 'medium' => 20, 'heavy' => 30];
    $requested = strtolower(trim((string) $category));
    if (!array_key_exists($requested, $fixed) && $requested !== 'special') {
        $requested = array_search($percent, $fixed, true);
        $requested = is_string($requested) ? $requested : 'special';
    }
    return ['category' => $requested, 'percent' => $requested === 'special' ? $percent : $fixed[$requested]];
}

function extractOnlineDamageFormulas(mixed $value): array
{
    $text = (string) $value;
    preg_match_all('/(?:^|[^A-Za-z0-9_])([+\-]?(?:\d*)d\d+(?:\s*[+\-x×*]\s*(?:(?:\d*)d\d+|\d+))*)(?=$|[^A-Za-z0-9_])/i', $text, $matches);
    $formulas = [];
    foreach ($matches[1] ?? [] as $candidate) {
        $formula = strtolower(str_replace(' ', '', (string) $candidate));
        if (validOnlineRollFormula($formula)) {
            $formulas[] = $formula;
        }
        if (count($formulas) === 30) break;
    }
    return $formulas;
}

function onlineWeaponNamesFromText(mixed $value): array
{
    $text = (string) $value;
    preg_match_all('/(?:^|[^A-Za-z0-9_])([+\-]?(?:\d*)d\d+(?:\s*[+\-]\s*(?:(?:\d*)d\d+|\d+))*)(?=$|[^A-Za-z0-9_])/i', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $names = []; $previousEnd = 0;
    foreach ($matches as $match) {
        $prefix = substr($text, $previousEnd, $match[1][1] - $previousEnd);
        $parts = preg_split('/[\n,;]+/u', $prefix);
        $prefix = end($parts) ?: '';
        $names[] = substr(trim(preg_replace('/^[\s•*\/|:=\-]+|[\s\/|:=\-]+$/u', '', $prefix) ?? ''), 0, 120);
        $previousEnd = $match[0][1] + strlen($match[0][0]);
        if (count($names) === 30) break;
    }
    return $names;
}

function normalizeOnlineWeaponAttacks(mixed $value, array $formulas, mixed $weaponText = ""): array
{
    $entries = is_array($value) ? array_values($value) : [];
    $names = onlineWeaponNamesFromText($weaponText);
    $requested = array_slice(array_values(array_filter(array_map(
        static fn (mixed $formula): string => strtolower(str_replace(' ', '', (string) $formula)), $formulas
    ))), 0, 30);
    $previousFormula = static fn (mixed $entry): string => is_array($entry)
        ? strtolower(str_replace(' ', '', (string) ($entry['formula'] ?? ''))) : '';
    $assigned = array_fill(0, count($requested), -1); $used = [];
    foreach ($requested as $index => $formula) {
        if ($previousFormula($entries[$index] ?? null) === $formula) { $assigned[$index] = $index; $used[$index] = true; }
    }
    foreach ($requested as $index => $formula) {
        if ($assigned[$index] >= 0) continue;
        foreach ($entries as $priorIndex => $entry) {
            if (isset($used[$priorIndex]) || $previousFormula($entry) !== $formula) continue;
            $assigned[$index] = $priorIndex; $used[$priorIndex] = true; break;
        }
    }
    $normalized = [];
    $seen = [];
    foreach ($requested as $index => $formula) {
        $priorIndex = $assigned[$index] >= 0 ? $assigned[$index] : (!isset($used[$index]) ? $index : -1);
        if ($priorIndex >= 0) $used[$priorIndex] = true;
        $source = is_array($entries[$priorIndex] ?? null) ? $entries[$priorIndex] : [];
        $fallback = 'weapon-' . ($index + 1);
        $baseId = preg_replace('/[^A-Za-z0-9_-]+/', '-', substr((string) ($source['id'] ?? $fallback), 0, 120)) ?: $fallback;
        $id = $baseId;
        for ($suffix = 2; isset($seen[$id]); $suffix += 1) {
            $suffixText = '-' . $suffix;
            $id = substr($baseId, 0, 120 - strlen($suffixText)) . $suffixText;
        }
        $seen[$id] = true;
        $name = substr(trim((string) ($names[$index] ?? '') ?: (string) ($source['name'] ?? '')), 0, 120);
        $normalized[] = ['id' => $id, ...($name !== '' ? ['name' => $name] : []), 'formula' => $formula, 'damageType' => normalizeOnlineDamageType($source['damageType'] ?? null),
            ...applicationOptionalDamageElement($source),
            ...(array_key_exists('projectile',$source)?['projectile'=>$source['projectile']===true]:[]),
            ...(array_key_exists('naturalWeapon',$source)?['naturalWeapon'=>$source['naturalWeapon']===true]:[]),
            ...(normalizeWeaponAttackTurnLimit($source['maxAttacksPerTurn']??null)?['maxAttacksPerTurn'=>normalizeWeaponAttackTurnLimit($source['maxAttacksPerTurn'])]:[]),
            ...(array_key_exists('finesse',$source)?['finesse'=>$source['finesse']===true]:[]),
            ...(isset($source['equipmentBinding'])?['equipmentBinding'=>normalizeEquipmentBinding($source['equipmentBinding'])]:[]),
            ...(array_key_exists('reach',$source)?['reach'=>applicationWeaponReach($source)]:[]),
            ...(array_key_exists('targetCount',$source)?['targetCount'=>applicationWeaponTargetCount($source)]:[]),
            ...(validApplicationDamageTargeting($source['damageTargeting']??null)?['damageTargeting'=>$source['damageTargeting']]:[]),
            ...(dsInfusion($source['infusion']??null)?['infusion'=>dsInfusion($source['infusion'])]:[]),
            'onHitConditions' => normalizeOnlineConditions($source['onHitConditions'] ?? [])];
    }
    return $normalized;
}

function normalizeOnlineLinkedTokens(mixed $value): array
{
    $value = stripForbiddenPlayerData($value);
    if (!is_array($value)) {
        return [];
    }
    $normalized = [];
    $seen = [];
    foreach (array_slice($value, 0, 200) as $index => $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $fallback = 'linked-token-' . ((int) $index + 1);
        $baseId = preg_replace('/[^A-Za-z0-9_-]+/', '-', substr((string) ($entry['id'] ?? $fallback), 0, 120)) ?: $fallback;
        $id = $baseId;
        for ($suffix = (int) $index + 1; isset($seen[$id]); $suffix += 1) {
            $suffixText = '-' . $suffix;
            $id = substr($baseId, 0, 120 - strlen($suffixText)) . $suffixText;
        }
        $seen[$id] = true;
        $entry['id'] = $id;
        $entry['image'] = normalizePersistedImageReference($entry['image'] ?? null);
        $entry['visionDistance'] = normalizeApplicationVisionDistance($entry['visionDistance'] ?? null);
        $entry['darkVision'] = normalizeApplicationDarkVision($entry['darkVision'] ?? null);
        if (array_key_exists('elementalResistances', $entry)) $entry['elementalResistances'] = normalizeApplicationElementalResistances($entry['elementalResistances']);
        if (array_key_exists('sizeCategory',$entry) && !applicationUnitSizeCategoryValid($entry['sizeCategory'])) unset($entry['sizeCategory']);
        $entry['size']=max(10,min(1000,is_numeric($entry['size']??null)?(float)$entry['size']:40));
        $normalized[] = $entry;
    }
    return $normalized;
}

function migrateOnlineCombatCharacterPayload(array $character): array
{
    $physical = normalizeOnlineArmorProfile($character['armorCategory'] ?? null, $character['armor'] ?? 0);
    $magical = normalizeOnlineMagicResistance($character['magicArmor'] ?? 0);
    $character['characterSchema'] = 'xar-tsaroth.character-sheet';
    $character['characterSchemaVersion'] = 10;
    $character = applicationPublicCharacterResources($character);
    $character['armorCategory'] = $physical['category'];
    $character['armor'] = $physical['percent'];
    $character['magicArmorCategory'] = $magical['category'];
    $character['magicArmor'] = $magical['percent'];
    if (array_key_exists('elementalResistances', $character)) $character['elementalResistances'] = normalizeApplicationElementalResistances($character['elementalResistances']);
    $character['temporalPerception'] = 'normal';
    $character['darkVision'] = normalizeApplicationDarkVision($character['darkVision'] ?? null);
    $character['linkedTokens'] = normalizeOnlineLinkedTokens($character['linkedTokens'] ?? []);
    $character['abilities'] = normalizeOnlineAbilities($character['abilities'] ?? []);
    $character['weaponAttacks'] = normalizeOnlineWeaponAttacks($character['weaponAttacks'] ?? [], extractOnlineDamageFormulas($character['weaponText'] ?? ''), $character['weaponText'] ?? '');
    unset($character['speed']);
    return $character;
}

function migrateOnlineCombatTokenPayload(array $token, ?array $character = null): array
{
    if (is_array($character) && ($token['followCharacter'] ?? true) !== false && trim((string) ($token['linkedTokenId'] ?? '')) === '') {
        $token = synchronizeOnlineCharacterToken($token, $character);
    } else {
        $physical = normalizeOnlineArmorProfile($token['armorCategory'] ?? null, $token['armor'] ?? 0);
        $magical = normalizeOnlineMagicResistance($token['magicArmor'] ?? 0);
        $token['armorCategory'] = $physical['category'];
        $token['armor'] = $physical['percent'];
        $token['magicArmorCategory'] = $magical['category'];
        $token['magicArmor'] = $magical['percent'];
        if (array_key_exists('elementalResistances', $token)) $token['elementalResistances'] = normalizeApplicationElementalResistances($token['elementalResistances']);
        $token['temporalPerception'] = 'normal';
        $token['darkVision'] = normalizeApplicationDarkVision($token['darkVision'] ?? null);
        $token['abilities'] = normalizeOnlineAbilities($token['abilities'] ?? []);
        $formula = strtolower(str_replace(' ', '', (string) ($token['damageDice'] ?? '')));
        $formulas = validOnlineRollFormula($formula) ? [$formula] : array_values(array_filter(array_map(
            static fn (mixed $entry): string => is_array($entry) ? strtolower(str_replace(' ', '', (string) ($entry['formula'] ?? ''))) : '',
            is_array($token['weaponAttacks'] ?? null) ? $token['weaponAttacks'] : []
        ), 'validOnlineRollFormula'));
        $seed = $token['weaponAttacks'] ?? ($formulas !== [] ? [['id' => 'weapon-1', 'formula' => $formula, 'damageType' => $token['damageType'] ?? null, ...applicationOptionalDamageElement($token)]] : []);
        $token['weaponAttacks'] = normalizeOnlineWeaponAttacks($seed, $formulas);
        $token['damageType'] = normalizeOnlineDamageType($token['damageType'] ?? null);
    }
    $token['temporalPerception'] = 'normal';
    unset($token['speed']);
    return $token;
}

function normalizeOnlineAbilities(mixed $value): array
{
    if (!is_array($value)) {
        return [];
    }
    $normalized = [];
    $seen = [];
    foreach (array_slice($value, 0, 200) as $index => $entry) {
        if (!is_array($entry)) {
            continue;
        }
        if(applicationIsRetiredAbility($entry['id']??null))continue;
        $entry=applicationConfiguredAbilityText(applicationConfiguredAbilityRules($entry));
        $fallback = 'ability-' . ((int) $index + 1);
        $baseId = preg_replace('/[^A-Za-z0-9_-]+/', '-', substr((string) ($entry['id'] ?? $fallback), 0, 120)) ?: $fallback;
        $id = $baseId;
        for ($suffix = (int) $index + 1; isset($seen[$id]); $suffix += 1) {
            $suffixText = '-' . $suffix;
            $id = substr($baseId, 0, 120 - strlen($suffixText)) . $suffixText;
        }
        $seen[$id] = true;
        $name = substr(trim((string) ($entry['name'] ?? $entry['label'] ?? 'Nouvelle capacité')), 0, 120);
        $formula = strtolower(str_replace(' ', '', substr((string) ($entry['formula'] ?? $entry['damageFormula'] ?? '1d6'), 0, 100)));
        if (!validOnlineRollFormula($formula)) {
            $formula = '1d6';
        }
        $type = normalizeOnlineDamageType($entry['damageType'] ?? null);
        $dot = $entry['damageOverTime'] ?? [];
        $hasSeparatePoisonDamage = is_array($dot)
            && (($dot['damageType'] ?? null) === 'poison' || applicationDamageElement($dot['damageElement'] ?? null) === 'poison');
        if (($entry['effect'] ?? 'damage') === 'damage' && empty($entry['damageComponents']) && !isset($entry['damageElement'])
            && !$hasSeparatePoisonDamage && applicationDamageElement($type) === null && applicationEffectFamily($entry) === 'poison') $type = 'poison';
        $normalized[] = [
            ...applicationAbilityEffectFields($entry),
            ...(applicationAbilityRulePreset($entry['rulePreset']??null)!==null?['rulePreset'=>applicationAbilityRulePreset($entry['rulePreset'])]:[]),
            'id' => $id,
            'name' => $name !== '' ? $name : 'Nouvelle capacité',
            'formula' => $formula,
            'damageType' => $type,
            'description' => substr((string) ($entry['description'] ?? ''), 0, 2000),
        ];
    }
    return $normalized;
}

function normalizeOnlineD100Difficulty(mixed $value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    return is_numeric($value) ? max(0, min(100, (int) $value)) : null;
}

function normalizeOnlineMoraleExtremes(mixed $value): array
{
    $source = is_array($value) ? $value : [];
    $label = static fn (mixed $candidate): string => is_string($candidate) && trim($candidate) !== ''
        ? substr(trim($candidate), 0, 120) : 'À personnaliser';
    return ['low' => $label($source['low'] ?? null), 'high' => $label($source['high'] ?? null)];
}

function playerCharacterPatch(array $current, array $patch): array
{
    // A player may edit ordinary effects, but cannot create or remove the MJ's health override.
    $current = applicationPublicCharacterResources($current);
    if (applicationLegacyMagicHealingClient()) {
        if (array_key_exists('passiveAbilities', $patch)) $patch = applicationPreserveLegacyMagicHealingPassives($patch, $current);
        $patch = applicationPreserveLegacyMagicHealingTokens($patch, $current, 'linkedTokens');
    }
    $manualDeath = onlineManualDeath($current);
    $allowed = [
        'name', 'sheetKind', 'surname', 'givenName', 'race', 'age', 'className', 'advancedClass', 'profession',
        'previousProfession', 'pronouns', 'portrait', 'color', 'resources', 'stats', 'temporaryStats', 'fatigue', 'morale',
        'armorCategory', 'armor', 'magicArmorCategory', 'magicArmor', 'elementalResistances', 'temporalPerception', 'visionDistance', 'darkVision', 'initiativeBonus', 'conditions', 'publicNotes', 'lore', 'armorText', 'hitThreshold', 'weaponText', 'weaponAttacks',
        'passives', 'passiveAbilities', 'skills', 'specialSkills', 'languages', 'inventory', 'personalAdvantageStock', 'specialSuccessStock',
        'shortcuts', 'abilities', 'linkedTokens', 'conditionImmunities', 'friendlyFire',
    ];
    foreach ($allowed as $key) {
        if(in_array($key,['personalAdvantageStock','specialSuccessStock'],true))continue;
        if (array_key_exists($key, $patch)) {
            if ($key === 'portrait') {
                $current[$key] = normalizePersistedImageReference($patch[$key]);
            } elseif ($key === 'lore') {
                if ($patch[$key] !== ($current[$key] ?? '')) throw new RuntimeException('Le lore est en lecture seule.', 403);
            } elseif ($key === 'conditions' || $key === 'conditionImmunities') {
                $current[$key] = normalizeOnlineConditions($patch[$key]);
            } elseif($key==='passiveAbilities'){$current[$key]=applicationPassiveAbilities($patch[$key]);
            } elseif ($key === 'abilities') {
                $current[$key] = normalizeOnlineAbilities(preserveApplicationAbilityRows(is_array($patch[$key]) ? $patch[$key] : [], $current[$key] ?? []));
            } elseif ($key === 'weaponAttacks') {
                $current[$key] = normalizeOnlineWeaponAttacks($patch[$key], extractOnlineDamageFormulas($patch['weaponText'] ?? $current['weaponText'] ?? ''), $patch['weaponText'] ?? $current['weaponText'] ?? '');
            } elseif ($key === 'temporalPerception') {
                $current[$key] = normalizeOnlineTemporalPerception($patch[$key]);
            } elseif ($key === 'darkVision') {
                $current[$key] = normalizeApplicationDarkVision($patch[$key]);
            } elseif ($key === 'magicArmorCategory') {
                continue;
            } elseif ($key === 'elementalResistances') {
                $current[$key] = normalizeApplicationElementalResistances(array_replace(
                    normalizeApplicationElementalResistances($current[$key] ?? null), is_array($patch[$key]) ? $patch[$key] : []
                ));
            } elseif ($key === 'magicArmor') {
                $profile = normalizeOnlineMagicResistance($patch[$key]);
                $current['magicArmorCategory'] = $profile['category'];
                $current['magicArmor'] = $profile['percent'];
            } elseif ($key === 'armorCategory') {
                $valueKey = 'armor';
                $profile = normalizeOnlineArmorProfile($patch[$key], $patch[$valueKey] ?? $current[$valueKey] ?? 0);
                $current[$key] = $profile['category'];
                $current[$valueKey] = $profile['percent'];
            } elseif ($key === 'armor') {
                $categoryKey = 'armorCategory';
                $profile = normalizeOnlineArmorProfile($patch[$categoryKey] ?? $current[$categoryKey] ?? null, $patch[$key]);
                $current[$categoryKey] = $profile['category'];
                $current[$key] = $profile['percent'];
            } elseif ($key === 'hitThreshold') {
                $current[$key] = normalizeOnlineD100Difficulty($patch[$key]);
            } elseif ($key === 'morale') {
                $nextMorale = is_string($patch[$key]) ? trim($patch[$key]) : '';
                $currentMorale = (string) ($current[$key] ?? 'Normal');
                if (!in_array($currentMorale, ['extreme-low', 'extreme-high'], true)
                    && in_array($nextMorale, ['Angoissé', 'Stressé', 'Normal', 'Détendu', 'Confiant'], true)) {
                    $current[$key] = $nextMorale;
                }
            } elseif ($key === 'linkedTokens') {
                $current[$key] = normalizeOnlineLinkedTokens($patch[$key]);
            } elseif (in_array($key, ['resources', 'stats', 'temporaryStats', 'fatigue'], true)) {
                $nestedPatch = stripForbiddenPlayerData($patch[$key]);
                if (is_array($nestedPatch)) {
                    $nestedCurrent = is_array($current[$key] ?? null) ? $current[$key] : [];
                    $current[$key] = array_replace($nestedCurrent, $nestedPatch);
                }
            } else {
                $current[$key] = stripForbiddenPlayerData($patch[$key]);
            }
        }
    }
    $current['characterSchema'] = 'xar-tsaroth.character-sheet';
    if (is_array($current['resources'] ?? null)) {
        foreach (['hp' => 'maxHp', 'mana' => 'maxMana'] as $resource => $maximumKey) {
            $resources = &$current['resources'];
            if (array_key_exists($maximumKey, $resources)) $resources[$maximumKey] = max(0, min(1000000000, is_numeric($resources[$maximumKey]) && is_finite((float) $resources[$maximumKey]) ? 0 + $resources[$maximumKey] : 0));
            if (array_key_exists($resource, $resources)) $resources[$resource] = max($resource === 'hp' ? -1000000000 : 0, min($resources[$maximumKey] ?? 1000000000, is_numeric($resources[$resource]) && is_finite((float) $resources[$resource]) ? 0 + $resources[$resource] : 0));
            unset($resources);
        }
    }
    $current['conditions'] = normalizeOnlineConditions($current['conditions'] ?? []);
    if ($manualDeath || array_key_exists('healthOverride', $current)) $current['healthOverride'] = $manualDeath ? 'dead' : null;
    $physicalArmor = normalizeOnlineArmorProfile($current['armorCategory'] ?? null, $current['armor'] ?? 0);
    $magicalArmor = normalizeOnlineMagicResistance($current['magicArmor'] ?? 0);
    $current['armorCategory'] = $physicalArmor['category'];
    $current['armor'] = $physicalArmor['percent'];
    $current['magicArmorCategory'] = $magicalArmor['category'];
    $current['magicArmor'] = $magicalArmor['percent'];
    $current['temporalPerception'] = normalizeOnlineTemporalPerception($current['temporalPerception'] ?? null);
    $current['visionDistance'] = normalizeApplicationVisionDistance($current['visionDistance'] ?? null);
    $current['fatigue'] = normalizeApplicationFatigue($current['fatigue'] ?? null);
    $current['stats'] = applicationCharacterStats($current['stats']??[]);
    $current['darkVision'] = normalizeApplicationDarkVision($current['darkVision'] ?? null);
    $current['weaponAttacks'] = configuredWeaponTurnLimits(normalizeOnlineWeaponAttacks($current['weaponAttacks'] ?? [], extractOnlineDamageFormulas($current['weaponText'] ?? ''), $current['weaponText'] ?? ''),$current);
    unset($current['speed']);
    // A historical full-sheet copy with an empty morale must remain a no-op.
    // New sheets default to Normal; an existing label changes only when the
    // player explicitly selects one of the ordinary levels above.
    $current['moraleExtremes'] = normalizeOnlineMoraleExtremes($current['moraleExtremes'] ?? []);
    $current['characterSchemaVersion'] = 10;
    if (isset($current['passives'])) $current['passives'] = applicationCharacterPassiveNotes($current);
    $current['_updatedAt'] = (int) floor(microtime(true) * 1000);
    return $current;
}

require_once __DIR__ . '/character-resource-import.php';
require_once __DIR__ . '/ability-cooldown.php';
require_once __DIR__ . '/character-pdf-recovery.php';

function legacyWholePlayerCharacterPatch(array $patch): bool
{
    $legacySignature = [
        'name', 'color', 'portrait', 'resources', 'stats', 'fatigue', 'armor', 'speed',
        'initiativeBonus', 'conditions', 'armorText', 'hitThreshold', 'weaponText',
        'inventory', 'shortcuts', 'abilities', 'linkedTokens',
    ];
    $currentSignature = [
        'name', 'color', 'portrait', 'resources', 'stats', 'fatigue', 'armorCategory', 'armor', 'magicArmorCategory', 'magicArmor', 'temporalPerception',
        'initiativeBonus', 'conditions', 'armorText', 'hitThreshold', 'weaponText', 'weaponAttacks',
        'inventory', 'shortcuts', 'abilities', 'linkedTokens',
    ];
    $lightingSignature = [...$currentSignature, 'visionDistance', 'darkVision'];
    $keys = array_keys($patch);
    return count($patch) >= 24 && (
        count(array_intersect($legacySignature, $keys)) === count($legacySignature)
        || count(array_intersect($currentSignature, $keys)) === count($currentSignature)
        || count(array_intersect($lightingSignature, $keys)) === count($lightingSignature)
    );
}

function playerCharacterPatchChangesCurrent(array $current, array $patch): bool
{
    $current = applicationPublicCharacterResources($current);
    $candidate = playerCharacterPatch($current, $patch);
    foreach (array_keys($patch) as $key) {
        if ($key === 'speed') continue;
        $candidateValue = array_key_exists($key, $candidate) ? $candidate[$key] : null;
        $currentValue = array_key_exists($key, $current) ? $current[$key] : null;
        if (canonicalApplicationDomainValue($candidateValue) !== canonicalApplicationDomainValue($currentValue)) {
            return true;
        }
    }
    return false;
}

require_once __DIR__.'/natural-jokers.php';
function onlineRollFormula(string $formula): array { $roll=evaluateEffectFormula($formula);unset($roll['dice']);return applicationMarkNaturalRoll($roll); }

function normalizeOnlineRollMode(mixed $value): string
{
    $mode = (string) $value;
    return in_array($mode, ['advantage', 'disadvantage'], true) ? $mode : 'normal';
}

function onlineRollModeForKind(mixed $value, mixed $kind): string
{
    return in_array((string) $kind, ['stat', 'luck', 'custom-stat'], true)
        ? normalizeOnlineRollMode($value)
        : 'normal';
}

function selectOnlineRollAttemptIndex(array $attempts, mixed $mode, bool $d100RollUnder = false): int
{
    $rollMode = $d100RollUnder ? normalizeOnlineRollMode($mode) : 'normal';
    if ($rollMode === 'normal' || count($attempts) < 2) {
        return 0;
    }
    $first = is_array($attempts[0] ?? null) ? $attempts[0] : [];
    $second = is_array($attempts[1] ?? null) ? $attempts[1] : [];
    if (is_int($first['rawD100'] ?? null) && is_int($second['rawD100'] ?? null)) {
        return $rollMode === 'advantage'
            ? ((int) $second['rawD100'] < (int) $first['rawD100'] ? 1 : 0)
            : ((int) $second['rawD100'] > (int) $first['rawD100'] ? 1 : 0);
    }
    return 0;
}

function onlineRollFormulaWithMode(
    string $formula,
    mixed $mode,
    ?int $threshold = null,
    int $modifier = 0,
    bool $d100RollUnder = false
): array
{
    $rollMode = $d100RollUnder ? normalizeOnlineRollMode($mode) : 'normal';
    $attempts = [onlineRollFormula($formula)];
    if ($rollMode !== 'normal') {
        $attempts[] = onlineRollFormula($formula);
    }
    $selectedIndex = selectOnlineRollAttemptIndex($attempts, $rollMode, $d100RollUnder);
    $selected = $attempts[$selectedIndex];
    $selected['rollMode'] = $rollMode;
    $selected['selectedIndex'] = $selectedIndex;
    $selected['attempts'] = array_map(static fn (array $attempt): array => [
        'total' => (int) $attempt['total'],
        'breakdown' => (string) $attempt['breakdown'],
        'rawD100' => $attempt['rawD100'] ?? null,
    ], $attempts);
    return $selected;
}

function rejectOnlineCommand(PDO $connection, int $status, string $message, string $code, array $details = []): never
{
    if (onlineStagingPlannedStrike($connection)) {
        throw new OnlinePlannedStrikeRejection($status, $message, $code, $details);
    }
    if ($connection->inTransaction()) {
        $connection->rollBack();
    }
    sendError($status, $message, $code, $details);
}

function queueOnlineDomainUpsert(array &$pending, array $records, string $key, mixed $payload): void
{
    if ($key === 'activity' && !empty($pending[$key]['deferActivityUpsert'])) {
        $pending[$key]['payload'] = $payload;
        return;
    }
    if (is_array($payload) && str_starts_with($key, 'token:')) {
        $previous = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
        $payload = preserveApplicationAbilityExtensions($key, $payload, $previous);
        if (!empty($payload['transformation']['active']) && !empty($previous['transformation']['active'])
            && ($payload['transformation']['requestId'] ?? '') === ($previous['transformation']['requestId'] ?? '') && is_numeric($payload['hp'] ?? null)) {
            $tracked = applicationTrackTransformationHp($previous, $payload['hp']);
            foreach (['remainingBonusHp', 'lastHp'] as $field) if (isset($tracked['transformation'][$field])) $payload['transformation'][$field] = $tracked['transformation'][$field];
        }
    }
    $prepared = prepareApplicationDomainUpsert($key, $payload, $records[$key] ?? null);
    if ($prepared !== null) {
        if($key==='activity'&&isset($pending[$key]['settledOverdriveDebtIds']))$prepared['settledOverdriveDebtIds']=$pending[$key]['settledOverdriveDebtIds'];
        $pending[$key] = $prepared;
    }
}

function queueOnlineDomainDelete(array &$pending, array $records, string $key): void
{
    $prepared = prepareApplicationDomainDelete($key, $records[$key] ?? null);
    if ($prepared !== null) {
        $pending[$key] = $prepared;
    }
}

function onlineSelectedRawD100(mixed $rolled): ?int
{
    $raw = is_array($rolled)
        ? ($rolled['rawD100'] ?? $rolled['outcome']['raw'] ?? null)
        : $rolled;
    if (!is_int($raw) && !is_float($raw) && !is_string($raw)) return null;
    if (!is_numeric($raw) || (float) $raw !== (float) (int) $raw) return null;
    $value = (int) $raw;
    return $value >= 1 && $value <= 100 ? $value : null;
}

function onlineIdentityIsGm(array $identity): bool
{
    return (string) ($identity['effective_mode'] ?? '') === 'gm'
        && (string) ($identity['permanent_role'] ?? '') === 'gm';
}

function onlineIsPreviousStoreRelease(): bool
{
    return trim((string) ($_SERVER['HTTP_X_XAR_CLIENT_VERSION'] ?? '')) === '4.4.5';
}

function onlineCharacterLuckThreshold(PDO $connection, array &$records, array $pending, string $characterId): ?int
{
    if (!isset($records['luck'])) $records = array_replace($records, applicationDomainRecords($connection, ['luck']));
    $luck = is_array($pending['luck']['payload'] ?? null) ? $pending['luck']['payload'] : applicationDomainPayload($records, 'luck', ['characters' => []]);
    $record = normalizeApplicationLuckStatistics($luck['characters'] ?? [])[$characterId] ?? null;
    return is_array($record) ? ($record['rollCount'] === 0 ? 50 : (int) round(round($record['rawTotal'] / $record['rollCount'], 2))) : null;
}

function onlineUnitLuckThreshold(PDO $connection, array &$records, array $pending, array $source): ?int
{
    $owner = applicationAbilityCastingOwner($source);
    if ($owner['characterId'] !== '') return onlineCharacterLuckThreshold($connection, $records, $pending, $owner['characterId']);
    if ($owner['tokenId'] === '') return null;
    $independentClone = ($source['independentClone'] ?? false) === true
        || validApplicationDomainIdentifier($source['cloneSourceTokenId'] ?? null, 80);
    return onlineCharacterLuckThreshold($connection, $records, $pending, unitIdForToken($source))
        ?? ($independentClone ? 50 : null);
}

function onlineRecordCharacterLuckD100(
    PDO $connection,
    array &$records,
    array &$pending,
    array $identity,
    mixed $characterId,
    mixed $rolled,
    bool $damage = false
): bool {
    $raw = onlineSelectedRawD100($rolled);
    $id = trim((string) $characterId);
    if ($damage || $raw === null || onlineIdentityIsGm($identity) || !validApplicationDomainIdentifier($id, 180)) return false;
    $characterKey = 'character:' . $id;
    if (!isset($records[$characterKey])) {
        $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
    }
    $character = applicationDomainPayload($records, $characterKey);
    if ($character === [] || (string) ($character['ownerPlayerId'] ?? '') !== (string) ($identity['id'] ?? '')) return false;
    if (!isset($records['luck'])) {
        $records = array_replace($records, applicationDomainRecords($connection, ['luck']));
    }
    $luck = is_array($pending['luck']['payload'] ?? null)
        ? $pending['luck']['payload']
        : applicationDomainPayload($records, 'luck', ['characters' => []]);
    $statistics = normalizeApplicationLuckStatistics($luck['characters'] ?? []);
    $previous = is_array($statistics[$id] ?? null) ? $statistics[$id] : null;
    if ($previous === null && count($statistics) >= XAR_LUCK_CHARACTER_MAXIMUM) {
        rejectOnlineCommand($connection, 409, 'Le calculateur de chance a atteint sa limite de personnages.', 'luck_character_limit');
    }
    if ((int) ($previous['rollCount'] ?? 0) >= XAR_LUCK_ROLL_MAXIMUM) {
        rejectOnlineCommand($connection, 409, 'Le calculateur de chance a atteint sa limite de sécurité pour ce personnage.', 'luck_roll_limit');
    }
    $now = gmdate('c');
    $statistics[$id] = [
        'rollCount' => (int) ($previous['rollCount'] ?? 0) + 1,
        'rawTotal' => (int) ($previous['rawTotal'] ?? 0) + $raw,
        'startedAt' => (string) ($previous['startedAt'] ?? $now),
        'updatedAt' => $now,
    ];
    $luck['characters'] = $statistics;
    queueOnlineDomainUpsert($pending, $records, 'luck', $luck);
    return true;
}

function onlineDeleteCharacterLuck(PDO $connection, array &$records, array &$pending, string $characterId): void
{
    if (!validApplicationDomainIdentifier($characterId, 180)) return;
    if (!isset($records['luck'])) {
        $records = array_replace($records, applicationDomainRecords($connection, ['luck']));
    }
    $luck = is_array($pending['luck']['payload'] ?? null)
        ? $pending['luck']['payload']
        : applicationDomainPayload($records, 'luck', ['characters' => []]);
    $statistics = normalizeApplicationLuckStatistics($luck['characters'] ?? []);
    if (!array_key_exists($characterId, $statistics)) return;
    unset($statistics[$characterId]);
    $luck['characters'] = $statistics;
    queueOnlineDomainUpsert($pending, $records, 'luck', $luck);
}

function onlineActiveSceneId(array $table): string
{
    $sceneId = (string) ($table['activeSceneId'] ?? '');
    return validApplicationDomainKey('scene:' . $sceneId) ? $sceneId : '';
}

function onlineTokenDomainKey(string $sceneId, mixed $tokenId): string
{
    $key = 'token:' . $sceneId . ':' . trim((string) $tokenId);
    return validApplicationDomainKey($key) ? $key : '';
}

function onlineSceneTokenRecords(PDO $connection, string $sceneId, array $records = []): array
{
    $indexKey = 'token-index:' . $sceneId;
    if (!isset($records[$indexKey])) {
        $records = array_replace($records, applicationDomainRecords($connection, [$indexKey]));
    }
    $index = applicationDomainPayload($records, $indexKey, ['order' => []]);
    $keys = [];
    foreach (is_array($index['order'] ?? null) ? $index['order'] : [] as $tokenId) {
        $key = onlineTokenDomainKey($sceneId, $tokenId);
        if ($key !== '' && !isset($records[$key])) {
            $keys[] = $key;
        }
    }
    return $keys === [] ? $records : array_replace($records, applicationDomainRecords($connection, $keys));
}

function onlineLightPendingDomainPayload(array $records, array $pending, string $key, array $fallback = []): array
{
    if (isset($pending[$key])) {
        return ($pending[$key]['operation'] ?? '') === 'upsert' && is_array($pending[$key]['payload'] ?? null)
            ? $pending[$key]['payload'] : $fallback;
    }
    return applicationDomainPayload($records, $key, $fallback);
}

function onlineSceneTokensForLights(PDO $connection, array &$records, array $pending, string $sceneId): array
{
    $records = onlineSceneTokenRecords($connection, $sceneId, $records);
    $prefix = 'token:' . $sceneId . ':';
    $keys = [];
    foreach (array_keys($records) as $key) if (str_starts_with($key, $prefix)) $keys[$key] = true;
    foreach (array_keys($pending) as $key) if (str_starts_with($key, $prefix)) $keys[$key] = true;
    $tokens = [];
    foreach (array_keys($keys) as $key) {
        $token = onlineLightPendingDomainPayload($records, $pending, $key);
        if ($token !== []) $tokens[] = $token;
    }
    return $tokens;
}

function onlineLightWithinTokenReach(array $light, array $token, array $map): bool
{
    $activeLayerId = onlineTokenLayerId([], $map);
    $layer = is_array($map['layers'][$activeLayerId] ?? null) ? $map['layers'][$activeLayerId] : $map;
    $width = max(1.0, is_numeric($layer['naturalWidth'] ?? null) ? (float) $layer['naturalWidth'] : 1600.0);
    $height = max(1.0, is_numeric($layer['naturalHeight'] ?? null) ? (float) $layer['naturalHeight'] : 900.0);
    $grid = max(12.0, min(240.0, is_numeric($map['gridSize'] ?? null) ? (float) $map['gridSize'] : 50.0));
    $deltaX = abs(((float) $light['x'] - (float) ($token['x'] ?? 0)) / 100 * $width);
    $deltaY = abs(((float) $light['y'] - (float) ($token['y'] ?? 0)) / 100 * $height);
    return $deltaX <= 2 * $grid + 1.0e-6 && $deltaY <= 2 * $grid + 1.0e-6;
}

function onlineStoredMapLight(array $map, string $lightId): ?array
{
    $activeLayerId = onlineTokenLayerId([], $map);
    $definedLayers = array_values(array_filter(['basement', 'ground', 'upper'],
        static fn (string $id): bool => is_array($map['layers'][$id] ?? null)));
    if ($definedLayers === []) {
        $lights = normalizeApplicationMapLights($map['lights'] ?? []);
        foreach ($lights as $index => $light) {
            if ((string) $light['id'] === $lightId) return ['layerId' => $activeLayerId, 'index' => $index, 'light' => $light, 'legacy' => true];
        }
        return null;
    }
    foreach (array_values(array_unique([$activeLayerId, ...$definedLayers])) as $layerId) {
        $lights = normalizeApplicationMapLights($map['layers'][$layerId]['lights'] ?? []);
        foreach ($lights as $index => $light) {
            if ((string) $light['id'] === $lightId) return ['layerId' => $layerId, 'index' => $index, 'light' => $light, 'legacy' => false];
        }
    }
    return null;
}

function onlinePlaceStoredMapLight(array $map, string $lightId, array $light, string $targetLayerId): array
{
    $activeLayerId = onlineTokenLayerId([], $map);
    $definedLayers = array_values(array_filter(['basement', 'ground', 'upper'],
        static fn (string $id): bool => is_array($map['layers'][$id] ?? null)));
    if ($definedLayers === []) {
        $map['lights'] = normalizeApplicationMapLights([
            ...array_values(array_filter(normalizeApplicationMapLights($map['lights'] ?? []),
                static fn (array $entry): bool => (string) $entry['id'] !== $lightId)),
            $light,
        ]);
        return $map;
    }
    foreach ($definedLayers as $layerId) {
        $map['layers'][$layerId]['lights'] = array_values(array_filter(
            normalizeApplicationMapLights($map['layers'][$layerId]['lights'] ?? []),
            static fn (array $entry): bool => (string) $entry['id'] !== $lightId
        ));
    }
    $map['layers'][$targetLayerId] ??= ['lights' => []];
    $targetLights = normalizeApplicationMapLights($map['layers'][$targetLayerId]['lights'] ?? []);
    if (count($targetLights) >= XAR_MAP_LIGHT_MAXIMUM) throw new DomainException('Ce niveau contient déjà le maximum de lumières.', 409);
    $map['layers'][$targetLayerId]['lights'] = normalizeApplicationMapLights([...$targetLights, $light]);
    $map['lights'] = normalizeApplicationMapLights($map['layers'][$activeLayerId]['lights'] ?? []);
    return $map;
}

function onlineReconcileCarriedLightsForScene(
    PDO $connection,
    array &$records,
    array &$pending,
    string $sceneId,
    array $forcedDropTokenIds = []
): bool {
    $mapKey = 'map:' . $sceneId;
    if (!validApplicationDomainKey($mapKey)) return false;
    if (!isset($records[$mapKey])) $records = array_replace($records, applicationDomainRecords($connection, [$mapKey]));
    $map = onlineLightPendingDomainPayload($records, $pending, $mapKey);
    if ($map === []) return false;
    $records = onlineSceneTokenRecords($connection, $sceneId, $records);
    $forced = array_fill_keys(array_map('strval', $forcedDropTokenIds), true);
    $prefix = 'token:' . $sceneId . ':';
    $tokenById = [];
    foreach ($records as $tokenKey => $_record) {
        if (!str_starts_with($tokenKey, $prefix)) continue;
        $storedToken = applicationDomainPayload($records, $tokenKey);
        if ($storedToken === []) continue;
        $tokenId = (string) ($storedToken['id'] ?? '');
        if (($pending[$tokenKey]['operation'] ?? '') === 'delete') {
            $forced[$tokenId] = true;
            $tokenById[$tokenId] = $storedToken;
            continue;
        }
        $token = onlineLightPendingDomainPayload($records, $pending, $tokenKey);
        if ($token !== []) $tokenById[(string) ($token['id'] ?? '')] = $token;
    }
    foreach ($pending as $tokenKey => $change) {
        if (!str_starts_with($tokenKey, $prefix) || ($change['operation'] ?? '') !== 'upsert') continue;
        $token = is_array($change['payload'] ?? null) ? $change['payload'] : [];
        if ($token !== []) $tokenById[(string) ($token['id'] ?? '')] = $token;
    }
    $activeLayerId = onlineTokenLayerId([], $map);
    $definedLayers = array_values(array_filter(['basement', 'ground', 'upper'],
        static fn (string $id): bool => is_array($map['layers'][$id] ?? null)));
    $legacy = $definedLayers === [];
    $sourceLayerIds = $legacy ? [$activeLayerId] : $definedLayers;
    $collections = [];
    foreach ($sourceLayerIds as $layerId) {
        $collections[$layerId] = normalizeApplicationMapLights($legacy ? ($map['lights'] ?? []) : ($map['layers'][$layerId]['lights'] ?? []));
    }
    $seenLights = [];
    $seenCarriers = [];
    $transfers = [];
    $changed = false;
    foreach ($sourceLayerIds as $layerId) {
        $retained = [];
        foreach ($collections[$layerId] as $light) {
            $lightId = (string) $light['id'];
            if (isset($seenLights[$lightId])) { $changed = true; continue; }
            $seenLights[$lightId] = true;
            $carrierId = is_string($light['carrierTokenId'] ?? null) ? $light['carrierTokenId'] : '';
            if ($carrierId === '') { $retained[] = $light; continue; }
            $carrier = $tokenById[$carrierId] ?? null;
            $position = is_array($carrier) ? [
                'x' => max(0.0, min(100.0, is_numeric($carrier['x'] ?? null) ? (float) $carrier['x'] : (float) $light['x'])),
                'y' => max(0.0, min(100.0, is_numeric($carrier['y'] ?? null) ? (float) $carrier['y'] : (float) $light['y'])),
            ] : ['x' => $light['x'], 'y' => $light['y']];
            $viable = is_array($carrier) && !isset($forced[$carrierId])
                && applicationTokenCanCarryLight($carrier) && !isset($seenCarriers[$carrierId]);
            if (!$viable) {
                $retained[] = [...$light, ...$position, 'carrierTokenId' => null];
                $changed = true;
                continue;
            }
            $seenCarriers[$carrierId] = true;
            $carrierLayerId = onlineTokenLayerId($carrier, $map);
            if ($carrierLayerId !== $layerId) {
                $transfers[] = ['sourceLayerId' => $layerId, 'targetLayerId' => $carrierLayerId, 'light' => [...$light, ...$position]];
                $changed = true;
            } else {
                $retained[] = $light;
            }
        }
        $collections[$layerId] = $retained;
    }
    foreach ($transfers as $transfer) {
        $target = $transfer['targetLayerId'];
        $source = $transfer['sourceLayerId'];
        $collections[$target] ??= [];
        if (count($collections[$target]) >= XAR_MAP_LIGHT_MAXIMUM) {
            $collections[$source][] = [...$transfer['light'], 'carrierTokenId' => null];
        } else {
            $collections[$target][] = $transfer['light'];
        }
    }
    if (!$changed) return false;
    if ($legacy) {
        $map['lights'] = normalizeApplicationMapLights($collections[$activeLayerId]);
    } else {
        foreach ($sourceLayerIds as $layerId) $map['layers'][$layerId]['lights'] = normalizeApplicationMapLights($collections[$layerId] ?? []);
        foreach (array_keys($collections) as $layerId) {
            if (!isset($map['layers'][$layerId])) $map['layers'][$layerId] = ['lights' => normalizeApplicationMapLights($collections[$layerId])];
        }
        $map['lights'] = normalizeApplicationMapLights($map['layers'][$activeLayerId]['lights'] ?? []);
    }
    queueOnlineDomainUpsert($pending, $records, $mapKey, $map);
    return true;
}

function removeOnlineTokenIdsFromInitiative(array $initiative, array $tokenIds): array
{
    $removed = array_fill_keys(array_map('strval', $tokenIds), true);
    if ($removed === []) {
        return $initiative;
    }
    $previous = $initiative;
    $filter = static fn(array $ids): array => array_values(array_filter($ids, static fn(mixed $id): bool => !isset($removed[(string) $id])));
    foreach (['roundBaseOrder', 'delayedTurnIds'] as $field) {
        if (isset($initiative[$field])) $initiative[$field] = $filter($initiative[$field]);
    }
    foreach (['order', 'delayedTurnIds'] as $field) {
        if (isset($initiative['previousRoundOrder'][$field])) $initiative['previousRoundOrder'][$field] = $filter($initiative['previousRoundOrder'][$field]);
    }
    $order = is_array($initiative['order'] ?? null) ? array_values($initiative['order']) : [];
    $currentIndex = min(max(0, (int) ($initiative['currentIndex'] ?? 0)), max(0, count($order) - 1));
    $nextOrder = $filter($order);
    if ($nextOrder !== $order) {
        $initiative['order'] = $nextOrder;
        $initiative['currentIndex'] = 0;
        if ($nextOrder === []) {
            $initiative['active'] = false;
            $initiative['turnsStarted'] = false;
            unset($initiative['roundBaseOrder'], $initiative['delayedTurnIds'], $initiative['previousRoundOrder'], $initiative['rewoundTurnSerial']);
        } elseif (($initiative['active'] ?? false) === true) {
            $candidates = $filter([...array_slice($order, $currentIndex), ...array_slice($order, 0, $currentIndex)]);
            if ($candidates !== []) $initiative['currentIndex'] = (int) array_search($candidates[0], $nextOrder, true);
        }
    }
    if (isset($initiative['movementOverrides'])) {
        $nextId = $nextOrder[$initiative['currentIndex'] ?? 0] ?? null;
        $initiative['movementOverrides'] = $nextId === ($order[$currentIndex] ?? null)
            ? array_diff_key($initiative['movementOverrides'], $removed) : [];
    }
    if ($initiative !== $previous) $initiative['_updatedAt'] = (int) floor(microtime(true) * 1000);
    return $initiative;
}

function onlineInitiativeTokenIsDead(PDO $connection, array &$records, array $token, array $pending = []): bool
{
    $characterKey = 'character:' . ($token['characterId'] ?? '');
    $character = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
    if (unitUsesCharacterSheet($token) && $character !== []) {
        $token['hp'] = $character['resources']['hp'] ?? $token['hp'] ?? null;
        $token['maxHp'] = $character['resources']['maxHp'] ?? $token['maxHp'] ?? null;
        $token['healthOverride'] = onlineManualDeath($character) ? 'dead' : null;
    }
    if (onlineManualDeath($token)) return true;
    if (!is_numeric($token['hp'] ?? null) || $token['hp'] >= 0) return false;
    $controlled = $character === []
        ? onlineTokenControllerIdFromRecords($connection, $records, $token) !== ''
        : onlineEffectiveTokenControllerId($token, onlineCharacterOwnerIndex([$character])) !== '';
    return onlineTokenIsDead($token, $controlled);
}

function onlinePruneDeadInitiative(PDO $connection, array &$records, array &$pending, bool $inspectRoster = true): array
{
    $candidates = [];
    foreach ($pending as $key => $change) {
        if (($change['operation'] ?? '') !== 'upsert') continue;
        if (str_starts_with($key, 'token:')) {
            $token = $change['payload'];
            if (($token['hp'] ?? 0) < 0 || onlineManualDeath($token)) $candidates[$key] = true;
        } elseif ($inspectRoster && str_starts_with($key, 'initiative:')) {
            $sceneId = substr($key, 11);
            $initiative = $change['payload'];
            foreach ([...($initiative['order'] ?? []), ...($initiative['roundBaseOrder'] ?? []), ...($initiative['delayedTurnIds'] ?? []),
                ...($initiative['previousRoundOrder']['order'] ?? []), ...($initiative['previousRoundOrder']['delayedTurnIds'] ?? []),
                ...array_keys($initiative['movementOverrides'] ?? [])] as $id) {
                $tokenKey = onlineTokenDomainKey($sceneId, $id);
                if ($tokenKey !== '') $candidates[$tokenKey] = true;
            }
        }
    }
    $missing = array_diff_key($candidates, $pending, $records);
    if ($missing !== []) $records = array_replace($records, applicationDomainRecords($connection, array_keys($missing)));
    $deadByClock = [];
    foreach ($candidates as $key => $_) {
        if (($pending[$key]['operation'] ?? '') === 'delete') continue;
        $token = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
        if ($token === [] || !onlineInitiativeTokenIsDead($connection, $records, $token, $pending)) continue;
        [, $sceneId, $id] = explode(':', $key, 3);
        $deadByClock['initiative:' . $sceneId][] = $id;
        if (isset($token['initiative'])) {
            $token['initiative'] = null;
            queueOnlineDomainUpsert($pending, $records, $key, $token);
        }
    }
    $missingClocks = array_diff_key($deadByClock, $pending, $records);
    if ($missingClocks !== []) $records = array_replace($records, applicationDomainRecords($connection, array_keys($missingClocks)));
    $ended = [];
    foreach ($deadByClock as $key => $ids) {
        if (($pending[$key]['operation'] ?? '') === 'delete') continue;
        $before = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
        $after = removeOnlineTokenIdsFromInitiative($before, $ids);
        if ($after === $before) continue;
        queueOnlineDomainUpsert($pending, $records, $key, $after);
        if (!empty($before['active']) && empty($after['active'])) $ended[$key] = true;
    }
    return $ended;
}

function onlineFinishPrunedCombat(PDO $connection, array &$records, array &$pending, array $identity, array $ended): void
{
    if ($ended === []) return;
    $otherClocks = array_filter(array_diff_key($pending, $ended), static fn(string $key): bool => str_starts_with($key, 'initiative:'), ARRAY_FILTER_USE_KEY);
    $pending = array_diff_key($pending, $otherClocks);
    applyApplicationDamageOverTimeOnTurn($connection, $records, $pending, $identity);
    $pending = array_column(onlineAdvanceDevicesOnChanges($connection, $records, array_values($pending), $identity), null, 'key') + $otherClocks;
}

function removeOnlineCharacterFromCombat(array $combat, string $characterId, array $knownTokenIds = []): array
{
    $map = is_array($combat['map'] ?? null) ? $combat['map'] : [];
    $tokens = is_array($map['tokens'] ?? null) ? $map['tokens'] : [];
    $removed = array_fill_keys(array_map('strval', $knownTokenIds), true);
    $retained = [];
    foreach ($tokens as $token) {
        if (!is_array($token)) {
            continue;
        }
        $tokenId = (string) ($token['id'] ?? '');
        if ((string) ($token['characterId'] ?? '') === $characterId || isset($removed[$tokenId])) {
            if ($tokenId !== '') {
                $removed[$tokenId] = true;
            }
            continue;
        }
        $retained[] = $token;
    }
    if ($retained !== $tokens) {
        $map['tokens'] = $retained;
        $combat['map'] = $map;
    }
    if (is_array($combat['initiative'] ?? null) && $removed !== []) {
        $combat['initiative'] = removeOnlineTokenIdsFromInitiative($combat['initiative'], array_keys($removed));
    }
    return $combat;
}

function sortedOnlineInitiativeOrder(array $order, array $records, string $sceneId): array
{
    $prepared = [];
    foreach ($order as $tokenId) {
        $id = (string) $tokenId;
        $key = onlineTokenDomainKey($sceneId, $id);
        if ($key === '' || !isset($records[$key]) || isset($prepared[$id]) || applicationIsNonCombatant(applicationDomainPayload($records,$key))) {
            continue;
        }
        $prepared[$id] = count($prepared);
    }
    $ids = array_keys($prepared);
    usort($ids, static function (string $leftId, string $rightId) use ($records, $sceneId, $prepared): int {
        $left = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $leftId));
        $right = applicationDomainPayload($records, onlineTokenDomainKey($sceneId, $rightId));
        $initiative = (is_numeric($left['initiative'] ?? null) ? (float) $left['initiative'] : INF)
            <=> (is_numeric($right['initiative'] ?? null) ? (float) $right['initiative'] : INF);
        return $initiative !== 0 ? $initiative : $prepared[$leftId] <=> $prepared[$rightId];
    });
    return $ids;
}

function onlineRecordTokenInitiative(PDO $connection, array &$records, array &$pending, string $sceneId, array $token, int|float $total): void
{
    if(applicationIsNonCombatant($token))rejectOnlineCommand($connection,403,'Cet élément ne participe pas au combat.','fixed_structure_cannot_act');
    if (onlineInitiativeTokenIsDead($connection, $records, $token, $pending))
        rejectOnlineCommand($connection, 409, 'Ce pion est mort et ne peut plus lancer son initiative.', 'dead_initiative');
    $records = onlineSceneTokenRecords($connection, $sceneId, $records);
    $tokenKey = onlineTokenDomainKey($sceneId, (string) $token['id']);
    if (($token['controllerPlayerId'] ?? null) === '') $token['controllerPlayerId'] = null;
    $token['initiative'] = $total;
    $token['_updatedAt'] = (int) floor(microtime(true) * 1000);
    $forSort = $records;
    $forSort[$tokenKey] = [...($records[$tokenKey] ?? []), 'payload' => $token];
    $initiativeKey = 'initiative:' . $sceneId;
    $records = array_replace($records, applicationDomainRecords($connection, [$initiativeKey]));
    $initiative = applicationDomainPayload($records, $initiativeKey);
    $order = is_array($initiative['order'] ?? null) ? $initiative['order'] : [];
    $current = ($initiative['active'] ?? false) === true ? ($order[(int) ($initiative['currentIndex'] ?? 0)] ?? null) : null;
    if (!in_array($token['id'], $order, true)) $order[] = $token['id'];
    $prepared = sortedOnlineInitiativeOrder($order, $forSort, $sceneId);
    $initiative['order'] = $order;
    $initiative = applicationSetPreparedInitiativeOrder($initiative, $prepared, $current);
    $initiative['_updatedAt'] = $token['_updatedAt'];
    queueOnlineDomainUpsert($pending, $records, $tokenKey, $token);
    queueOnlineDomainUpsert($pending, $records, $initiativeKey, $initiative);
}

function onlineMapViewerSight(PDO $connection, array &$records, array $map, string $accountId, string $sceneId,
    ?array $sceneTokens = null, bool $includeMist = false): array
{
    if ($sceneTokens === null) {
        $records = onlineSceneTokenRecords($connection, $sceneId, $records);
        $sceneTokens = [];
        foreach ($records as $key => $record) {
            if (!str_starts_with($key, 'token:' . $sceneId . ':')) continue;
            $candidate = applicationDomainPayload($records, $key);
            if ($candidate !== []) $sceneTokens[] = $candidate;
        }
    }
    $map['tokens'] = $sceneTokens;
    $vision = applicationMapVisionSettings($map);
    $isolated = array_fill_keys($vision['isolatedPlayerIds'], true);
    $viewerIsIsolated = isset($isolated[$accountId]);
    $origins = [];
    foreach ($sceneTokens as $candidate) {
        if (($candidate['hidden'] ?? false) === true || !onlineTokenOnActiveLayer($candidate, $map)) continue;
        $controllerId = onlineTokenControllerIdFromRecords($connection, $records, $candidate);
        $sharesWithViewer = $vision['shared'] && !$viewerIsIsolated
            ? $controllerId !== '' && !isset($isolated[$controllerId])
            : $controllerId === $accountId;
        if ($sharesWithViewer) {
            $character = applicationDomainPayload($records, 'character:' . ($candidate['characterId'] ?? ''));
            $character = $character !== [] ? $character : null;
            $origin = [
                'x' => $candidate['x'] ?? 50,
                'y' => $candidate['y'] ?? 50,
                'visionDistance' => onlineTokenVisionDistance($candidate, $character),
                'darkVision' => onlineTokenDarkVision($candidate, $character),
                'source' => 'token',
            ];
            if ($includeMist && !empty($map['visionZones'])) {
                $origin['size'] = applicationTokenSpatialFootprint($candidate, $map)['size'] ?? 40;
            }
            $origins[] = $origin;
        }
    }
    return [$map, applicationActiveMapOcclusionState($map, $sceneTokens), $origins];
}

function onlineMapMovementVisibility(PDO $connection, array &$records, array $map, string $accountId, string $sceneId, ?array $sceneTokens = null): Closure
{
    [$map, $occlusion, $origins] = onlineMapViewerSight($connection, $records, $map, $accountId, $sceneId, $sceneTokens);
    $vision = applicationComputeVisionMask($occlusion, $origins, $map['gridSize'] ?? 50);
    return onlineVisiblePathPointTester(applicationActiveMapFogState($map), $vision);
}

function onlineMapDirectAttackVisibility(PDO $connection, array &$records, array $map, string $accountId, string $sceneId, ?array $sceneTokens = null): Closure
{
    $layerId = onlineTokenLayerId([], $map);
    $map = array_replace($map, applicationMapScaleSettings($map, $layerId));
    [$map, $occlusion, $origins] = onlineMapViewerSight($connection, $records, $map, $accountId, $sceneId, $sceneTokens, true);
    $grid = $map['gridSize'] ?? 50;
    // The render mask keeps this strict mask and adds a separate token halo for silhouettes.
    $vision = applicationComputeVisionMask($occlusion, $origins, $grid);
    $fogCovers = applicationMaskPointTester(applicationActiveMapFogState($map));
    $visionCovers = applicationMaskPointTester([...$vision, 'version' => XAR_FOG_MASK_VERSION]);
    $clear = static fn (float $x, float $y): bool => !$fogCovers($x, $y) && !$visionCovers($x, $y);
    $mistObservers = empty($map['visionZones']) ? [] : array_map(static fn (array $origin): array =>
        [...$origin, 'mask' => applicationComputeVisionRenderMask($occlusion, [$origin], $grid)], $origins);
    $mist = applicationCreateMistVision($map['visionZones'] ?? [],
        [...$map, 'lightingMode' => $occlusion['lightingMode'], 'customLighting' => $occlusion['customLighting']], $mistObservers,
        ['sceneId' => $sceneId, 'layerId' => $layerId]);
    return static fn (array $target): bool => empty($target['hidden']) && empty($target['dimSilhouette']) && onlineTokenOnActiveLayer($target, $map)
        && applicationTerrainBarrierPointVisible($target, $map, $clear) && applicationMistTokenVisibility($mist, $target) === 'clear';
}

function onlineAttackTargetVisible(PDO $connection, array &$records, array $map, array $target, string $accountId, string $sceneId, ?Closure $visible = null): bool
{
    if (!onlineTokenOnActiveLayer($target, $map)) return false;
    $visible ??= onlineMapMovementVisibility($connection, $records, $map, $accountId, $sceneId);
    return applicationTerrainBarrierPointVisible($target,$map,$visible);
}

function onlineGmTokenVisibleToPlayers(PDO $connection, array &$records, array $table, array $source, string $sceneId): bool
{
    if (($source['hidden'] ?? false) === true || empty($source['id'])) return false;
    return onlineGmTokenVisibility($connection, $records, $table, $sceneId)($source);
}

function applyOnlineLightCarryCommand(
    PDO $connection,
    array &$records,
    array &$pending,
    array $table,
    array $identity,
    array $arguments,
    bool $isGm
): array {
    $accountId = (string) $identity['id'];
    $requestId = trim((string) ($arguments['requestId'] ?? ''));
    if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
        rejectOnlineCommand($connection, 400, 'Référence de transport invalide.', 'invalid_light_request');
    }
    $signature = [
        'kind' => 'light-carry',
        'requestId' => $requestId,
        'sceneId' => trim((string) ($arguments['sceneId'] ?? '')),
        'layerId' => trim((string) ($arguments['layerId'] ?? '')),
        'lightId' => trim((string) ($arguments['lightId'] ?? '')),
        'tokenId' => trim((string) ($arguments['tokenId'] ?? '')),
        'carry' => ($arguments['carry'] ?? false) === true,
    ];
    $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $activity = applicationDomainPayload($records, 'activity');
    $now = (int) floor(microtime(true) * 1000);
    $receipts = array_values(array_filter(
        is_array($activity['resourceReceipts'] ?? null) ? $activity['resourceReceipts'] : [],
        static fn (mixed $entry): bool => is_array($entry) && (int) ($entry['expiresAt'] ?? 0) > $now
    ));
    $receipt = applicationFindResourceReceipt($connection, $receipts, $requestId, $now);
    if ($receipt !== null) {
        if ((string) ($receipt['accountId'] ?? '') !== $accountId) {
            rejectOnlineCommand($connection, 403, 'Ce reçu de lumière appartient à un autre compte.', 'light_receipt_forbidden');
        }
        $operation = is_array($receipt['operation'] ?? null) ? $receipt['operation'] : [];
        foreach ($signature as $key => $value) {
            if (($operation[$key] ?? null) !== $value) {
                rejectOnlineCommand($connection, 409, 'Cette référence a déjà servi à une autre action de lumière.', 'light_receipt_mismatch');
            }
        }
        return ['light' => is_array($operation['light'] ?? null) ? $operation['light'] : null, 'deduplicated' => true];
    }
    if (count($receipts) >= XAR_RESOURCE_RECEIPT_MAXIMUM) {
        rejectOnlineCommand($connection, 429, 'Le journal de sécurité des lumières est plein. Réessayez après expiration.', 'light_receipt_capacity_reached');
    }
    $sceneId = $signature['sceneId'];
    if ($sceneId === '' || $sceneId !== onlineActiveSceneId($table)) {
        rejectOnlineCommand($connection, 409, 'La scène a changé. Rouvrez les actions du pion.', 'stale_scene');
    }
    $mapKey = 'map:' . $sceneId;
    $tokenKey = onlineTokenDomainKey($sceneId, $signature['tokenId']);
    $records = array_replace($records, applicationDomainRecords($connection, [$mapKey, $tokenKey]));
    $map = applicationDomainPayload($records, $mapKey);
    $layerId = onlineTokenLayerId([], $map);
    if ($signature['layerId'] !== $layerId) {
        rejectOnlineCommand($connection, 409, 'Le niveau actif a changé.', 'stale_token_layer');
    }
    if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true) {
        rejectOnlineCommand($connection, 423, 'La table est temporairement verrouillée par le MJ.', 'table_locked');
    }
    $records = onlineSceneTokenRecords($connection, $sceneId, $records);
    $tokens = onlineSceneTokensForLights($connection, $records, $pending, $sceneId);
    $token = onlineLightPendingDomainPayload($records, $pending, $tokenKey);
    if ($token === [] || !onlineTokenOnActiveLayer($token, $map)) {
        rejectOnlineCommand($connection, 409, 'Ce pion n’est plus sur ce niveau.', 'stale_token_layer');
    }
    $controllerId = onlineTokenControllerIdFromRecords($connection, $records, $token);
    if (!$isGm && (($token['hidden'] ?? false) === true || $controllerId !== $accountId)) {
        rejectOnlineCommand($connection, 403, 'Vous ne pouvez pas utiliser ce pion.', 'token_forbidden');
    }
    $stored = onlineStoredMapLight($map, $signature['lightId']);
    $effective = null;
    foreach (applicationMapLightsForLayer($map, $layerId, $tokens) as $candidate) {
        if ((string) $candidate['id'] === $signature['lightId']) { $effective = $candidate; break; }
    }
    if ($stored === null || !is_array($effective)) {
        rejectOnlineCommand($connection, 409, 'Cette lumière n’est plus sur ce niveau.', 'light_missing');
    }
    $light = $stored['light'];
    if (($light['portable'] ?? false) !== true) {
        rejectOnlineCommand($connection, 403, 'Le MJ n’a pas rendu cette lumière transportable.', 'light_not_portable');
    }
    $carry = $signature['carry'];
    $changed = false;
    if ($carry) {
        if (($light['carrierTokenId'] ?? null) !== $token['id']) {
            if (($light['carrierTokenId'] ?? null) !== null) {
                rejectOnlineCommand($connection, 409, 'Cette lumière est déjà transportée.', 'light_already_carried');
            }
            if (!applicationTokenCanCarryLight($token)) {
                rejectOnlineCommand($connection, 409, 'Une unité hors combat ne peut pas prendre de lumière.', 'light_carrier_incapacitated');
            }
            $candidateCollections = [];
            foreach (['basement', 'ground', 'upper'] as $candidateLayerId) {
                if (is_array($map['layers'][$candidateLayerId] ?? null)) {
                    $candidateCollections[] = normalizeApplicationMapLights($map['layers'][$candidateLayerId]['lights'] ?? []);
                }
            }
            if ($candidateCollections === []) $candidateCollections[] = normalizeApplicationMapLights($map['lights'] ?? []);
            foreach ($candidateCollections as $candidateLights) {
                foreach ($candidateLights as $candidate) {
                    if ((string) $candidate['id'] !== $signature['lightId']
                        && (string) ($candidate['carrierTokenId'] ?? '') === (string) $token['id']) {
                        rejectOnlineCommand($connection, 409, 'Cette unité transporte déjà une lumière.', 'light_carrier_occupied');
                    }
                }
            }
            if (!onlineLightWithinTokenReach($effective, $token, $map)) {
                rejectOnlineCommand($connection, 409, 'Approchez le pion à deux cases de la lumière pour la prendre.', 'light_out_of_reach');
            }
            if (!$isGm) {
                $visible = onlineMapMovementVisibility($connection, $records, $map, $accountId, $sceneId);
                if (!$visible((float) $effective['x'], (float) $effective['y'])) {
                    rejectOnlineCommand($connection, 403, 'Cette lumière n’est pas visible depuis ce pion.', 'light_not_visible');
                }
            }
            $light = [...$light, 'x' => (float) ($token['x'] ?? $light['x']), 'y' => (float) ($token['y'] ?? $light['y']), 'carrierTokenId' => (string) $token['id']];
            $changed = true;
        }
    } else {
        if ((string) ($light['carrierTokenId'] ?? '') !== (string) $token['id']) {
            rejectOnlineCommand($connection, 409, 'Cette lumière n’est plus transportée par ce pion.', 'light_not_carried_by_token');
        }
        $light = [...$light, 'x' => (float) ($token['x'] ?? $light['x']), 'y' => (float) ($token['y'] ?? $light['y']), 'carrierTokenId' => null];
        $changed = true;
    }
    if ($changed) {
        try {
            $map = onlinePlaceStoredMapLight($map, $signature['lightId'], $light, $layerId);
        } catch (DomainException $error) {
            rejectOnlineCommand($connection, $error->getCode(), $error->getMessage(), 'light_layer_capacity_reached');
        }
        queueOnlineDomainUpsert($pending, $records, $mapKey, $map);
        if (!$isGm) {
            onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
                'kind' => 'light',
                'characterName' => (string) ($token['name'] ?? 'Pion'),
                'summary' => $carry ? 'Prend une lumière' : 'Pose une lumière',
                'detail' => (string) ($light['name'] ?? 'Lumière'),
            ]);
        }
    }
    $operation = [...$signature, 'light' => $light];
    $activity = is_array($pending['activity']['payload'] ?? null) ? $pending['activity']['payload'] : $activity;
    $receipts[] = [
        'requestId' => $requestId,
        'accountId' => $accountId,
        'expiresAt' => $now + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS,
        'operation' => $operation,
    ];
    $activity['resourceReceipts'] = $receipts;
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    return ['light' => $light, 'deduplicated' => false];
}

function onlineResolvePendingAttackDecision(PDO $connection, array &$records, array &$pending, array $identity,
    string $attackId, string $decision, bool $automatic = false, ?array &$visibility = null, ?array $validatedParties = null): ?array
{
    $result = [];
    $explicitRefusal = $decision === 'reject';
    if (!$automatic || !isset($records['activity'])) {
        $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    }
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $pendingAttacks = is_array($activity['pendingAttacks'] ?? null) ? array_values($activity['pendingAttacks']) : [];
    $pendingIndex = findEntryIndex($pendingAttacks, $attackId);
    if ($automatic && ($pendingIndex < 0 || !onlineAttackReadyForGroupedAutomaticDamage($pendingAttacks[$pendingIndex]))) return null;
    if ($pendingIndex < 0) rejectOnlineCommand($connection, 404, 'Cette attaque n’est plus en attente.', 'pending_attack_missing');
    $attack = $pendingAttacks[$pendingIndex];
    if (!is_array($attack)) rejectOnlineCommand($connection, 404, 'Cette attaque n’est plus en attente.', 'pending_attack_missing');
    $sharedCast = ($attack['attackKind'] ?? '') === 'ability' && ($attack['attackId'] ?? '') === XAR_PRECISION_SERPENTAIRE_ID
        && ($attack['validationKind'] ?? '') === 'outcome';
    if ($sharedCast && !empty($attack['weaponAttackParentId']) && findEntryIndex($pendingAttacks, $attack['weaponAttackParentId']) >= 0) {
        return onlineResolvePendingAttackDecision($connection, $records, $pending, $identity, $attack['weaponAttackParentId'], $decision);
    }
    $sharedTargets = $sharedCast && !empty($attack['deferredAbilityCast'])
        ? array_values(array_filter($pendingAttacks, static fn($entry) =>
            ($entry['weaponAttackParentId'] ?? '') === $attack['id'] && ($entry['validationKind'] ?? '') === 'outcome')) : [];
    if(($attack['validationKind']??'')==='area-gate')rejectOnlineCommand($connection,409,'Utilisez le tableau des esquives de cette zone.','area_gate_decision_required');
    if ((string) ($attack['status'] ?? '') !== 'pending') {
        rejectOnlineCommand($connection, 409, 'Cette attaque attend d’abord un jet d’opposition.', 'opposition_required');
    }
    $parties = $validatedParties;
    $skipPrimary = false;
    $skipAll = false;
    $skippedTargets = [];
    if ($automatic) {
        try { $parties = onlinePendingAttackParties($connection, $records, $attack, true, $pending, $visibility); }
        catch (RuntimeException $error) {
            if (in_array($error->getCode(), [404, 409], true)) return null;
            throw $error;
        }
        $hasDamage = ($attack['validationKind'] ?? '') !== 'outcome' || ($attack['provisionalStatus'] ?? '') === 'applied';
        if ($hasDamage && (int) $attack['finalDamage'] > 0 && (!is_numeric($parties['target']['maxHp'] ?? null)
            || (float) $parties['target']['maxHp'] <= 0 || onlineTokenIsDead($parties['target'], $parties['targetController'] !== ''))) {
            return null;
        }
    }
    if ($decision === 'approve' && $sharedCast && !empty($attack['deferredAbilityCast']) && $parties === null) {
        $unavailableTargetCodes = ['attack_target_out_of_range', 'target_already_defeated'];
        $primaryErrorCode = null;
        try { $parties = onlinePendingAttackParties($connection, $records, $attack, true, $pending, $visibility, $primaryErrorCode); }
        catch (RuntimeException $primaryError) {
            if (!in_array($primaryError->getCode(), [404, 409], true)) throw $primaryError;
            $allTargetsUnavailable = in_array($primaryErrorCode, $unavailableTargetCodes, true) || !empty($attack['precisionPrimaryRemoved']);
            foreach ($sharedTargets as $child) {
                $childErrorCode = null;
                try { $parties = onlinePendingAttackParties($connection, $records, $child, true, $pending, $visibility, $childErrorCode); break; }
                catch (RuntimeException $error) {
                    if (!in_array($error->getCode(), [404, 409], true)) throw $error;
                    if ($childErrorCode === 'attack_source_defeated') {
                        rejectOnlineCommand($connection, 409, $error->getMessage(), $childErrorCode);
                    }
                    $allTargetsUnavailable = $allTargetsUnavailable && in_array($childErrorCode, $unavailableTargetCodes, true);
                }
            }
            if ($parties !== null || $allTargetsUnavailable) {
                $skipPrimary = true;
                $skipAll = $parties === null;
                if ($skipAll) $decision = 'reject';
                $skippedTargets[] = $attack['targetName'];
            }
        }
    }
    array_splice($pendingAttacks, $pendingIndex, 1);
    $activity['pendingAttacks'] = $pendingAttacks;
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    if ($decision === 'approve') {
        $parties ??= onlinePendingAttackParties($connection, $records, $attack);
        if(!empty($attack['oppositionAbility']['ability']['opposition']['consumeOnAttempt'])||($attack['oppositionAbility']['ability']['opposition']['successTrigger']??'')==='roll'){$previousStatus=$attack['status'];$attack['status']=$attack['provisionalStatus']??'applied';onlineApplyOppositionAbility($connection,$records,$pending,$attack,$identity);$attack['status']=$previousStatus;}
        $targetKey = $parties['targetKey'];
        $target = $parties['target'];
        if (is_array($attack['deferredAbilityCast'] ?? null)) {
            $saved = $attack['deferredAbilityCast']; $source = $parties['source'];
            $abilities = normalizeOnlineAbilities($source['abilities'] ?? []);
            if (!empty($saved['deviceId'])) {
                $records = array_replace($records, applicationDomainRecords($connection, ['devices']));
                $store = dsStore(applicationDomainPayload($records, 'devices', dsEmpty()));
                $device = $store['devices'][dsDevice($store, $saved['deviceId'], false)];
                if ($device['definition']['kind'] !== 'launcher') rejectOnlineCommand($connection, 409, 'Le dispositif de cette attaque a changé.', 'device_changed');
                $abilities = normalizeOnlineAbilities([onlineLauncherAbility($device, $saved['deviceMana'], $saved['ability']['castingStatId'], $source, onlineDeviceState($connection,$records,$pending))]);
            }
            $abilityIndex = findEntryIndex($abilities, (string) ($attack['attackId'] ?? ''));
            if($abilityIndex>=0&&!empty($abilities[$abilityIndex]['areaVariants']))$abilities[$abilityIndex]=applicationWithAreaVariant($abilities[$abilityIndex],$saved['areaVariantId']??null);
            if ($abilityIndex < 0 || $abilities[$abilityIndex] != applicationElementalPotionAbilityReference($saved['ability'])
                || ($source['characterId'] ?? '') !== ($saved['sourceCharacterId'] ?? $saved['characterId'])
                || $parties['sourceController'] !== ($saved['controllerAccountId'] ?? '')) {
                rejectOnlineCommand($connection, 409, 'La capacité ou son porteur a changé. Refusez cette attaque.', 'ability_validation_context_changed');
            }
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            $plan = onlineResumedAbilityPlan($saved['plan'], applicationDomainPayload($records, 'initiative:' . $attack['sceneId']), $activity);
            $deferredSound=null;
            $attack['cast'] = onlineCommitAbilityCasting($connection, $records, $pending, $plan, $attack['cast'], $source, $saved['identity'], false, false, true, $deferredSound);
            if($deferredSound!==null)$attack['deferredCompletionSound']=$deferredSound;
            $activity = $pending['activity']['payload'];
        }
        $projectileWasPending = ($attack['projectileGate']['pending'] ?? false) === true;
        if ($projectileWasPending) $attack['projectileGate']['pending'] = false;
        if ($skipPrimary) {
            $attack['status'] = 'rejected';
            $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
        } elseif($projectileWasPending&&$attack['projectileGate']['percent']>0&&($attack['opposed']??false)&&!($attack['hit']['outcome']['breaksOpposition']??false)) {
            $attack['status']='awaiting-opposition';unset($attack['validationKind'],$attack['provisionalStatus']);$activity['pendingAttacks'][]=$attack;
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        } elseif (in_array($attack['validationKind'] ?? '', ['outcome', 'reaction'], true)) {
            $provisionalStatus = in_array($attack['provisionalStatus'] ?? '', ['applied', 'blocked', 'missed', 'defended'], true)
                ? (string) $attack['provisionalStatus']
                : 'rejected';
            if ($provisionalStatus === 'applied' && (int) ($attack['finalDamage'] ?? 0) > 0) {
                $health = applyOnlineAttackDamage($connection, $records, $pending, $targetKey, $target, (int) $attack['finalDamage'], true,
                    [...$attack['damage'], 'damageType'=>$attack['damageType']], manaDamageRatio: $attack['manaDamageRatio'] ?? null);
                $attack = onlineRecordAttackGuard($attack, $health);
                $attack['status'] = $health['appliedDamage'] > 0 ? 'applied' : 'blocked';
                $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
            } else {
                $attack['status'] = $provisionalStatus === 'applied' ? 'blocked' : $provisionalStatus;
                onlineApplyOppositionAbility($connection, $records, $pending, $attack, $identity);
                $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
            }
        } else {
            $health = applyOnlineAttackDamage($connection, $records, $pending, $targetKey, $target, max(0, (int) ($attack['finalDamage'] ?? 0)), true,
                [...$attack['damage'], 'damageType'=>$attack['damageType']], manaDamageRatio: $attack['manaDamageRatio'] ?? null);
            $attack = onlineRecordAttackGuard($attack, $health);
            $attack['status'] = $health['appliedDamage'] > 0 ? 'applied' : 'blocked';
            $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
        }
        if (!$skipPrimary) {
            onlineApplyOppositionAbility($connection,$records,$pending,$attack,$identity);
            $result['discordContent'] = onlineAttackDiscordContent($attack);
        }
    } else {
        $attack['status'] = 'rejected';
        $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
    }
    $usesExistingVisualPath = $decision === 'approve' && !$skipPrimary
        && (!empty($attack['hit']['outcome']['requiresGmValidation']) || applicationAttackVisualWaitsForDamage($activity,$attack));
    if ($usesExistingVisualPath) {
        if (isset($attack['attackApproach'])) {
            // The visual needs the authoritative path. Keep retaliation before movement as on immediate resolution.
            $attack = onlineApplyThornWallRetaliation($connection, $records, $pending, $attack);
            $attack = onlineApplyAttackApproach($connection, $records, $pending, $attack);
        }
        $visualState=onlineEquipmentState($connection,$records,$pending,(string)$attack['sceneId']);
        $visualMap=[...$visualState['map'],'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,(string)$attack['sceneId'])];
        $activity=$pending['activity']['payload']??$activity;
        appendApplicationAttackVisualEvent($activity,$attack,$visualMap,$visualState['items'],[],true,empty($attack['hit']['outcome']['requiresGmValidation']),$visualState['devices']['devices']??[]);
        queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    }
    unset($attack['deferredAbilityCast'], $attack['oppositionAbility'], $attack['cast']['pendingValidation']);
    $attack = applyOnlineAttackConditions($connection, $records, $pending, $attack);
    $attack = onlineFinalizeAttackDamageRoll($attack);
    if ($explicitRefusal) {
        $refundedFatigue = onlineSettleInhoFirstStrikeRefusal($connection, $records, $pending, $attack);
        if ($refundedFatigue !== null) $result['refundedCosts'] = ['fatigue' => $refundedFatigue];
    }
    $activity = $pending['activity']['payload'] ?? $activity;
    $activity = onlineMergeAttackActivityRolls($activity, $attack, applicationDomainPayload($records, 'initiative:' . (string) ($attack['sceneId'] ?? '')));
    $receipts = is_array($activity['attackReceipts'] ?? null) ? array_values($activity['attackReceipts']) : [];
    foreach ($receipts as $index => $receipt) {
        if (is_array($receipt) && (string) ($receipt['requestId'] ?? '') === (string) ($attack['requestId'] ?? '')) {
            $receipts[$index]['attack'] = $attack;
            $receipts[$index]['expiresAt'] = (int) floor(microtime(true) * 1000) + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS;
        }
    }
    $activity['attackReceipts'] = $receipts;
    foreach ($activity['resourceReceipts'] ?? [] as $i => $receipt) {
        if (($receipt['kind'] ?? '') !== 'ability-cast' || ($receipt['requestId'] ?? '') !== ($attack['requestId'] ?? '')
            || ($receipt['accountId'] ?? '') !== ($attack['accountId'] ?? '') || !is_array($attack['cast'] ?? null)) continue;
        $activity['resourceReceipts'][$i]['result'] = [...$receipt['result'], 'cast' => $attack['cast'],
            'castSucceeded' => $attack['cast']['success'],
            ...onlineAttackResponseRollFields($attack, ($attack['attackerRole'] ?? '') === 'gm', true, false)];
        $activity['resourceReceipts'][$i]['expiresAt'] = (int) floor(microtime(true) * 1000) + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS;
    }
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    if (($attack['validationKind'] ?? '') === 'outcome') {
        $remarkableLabel = (string) ($attack['opposition']['outcome']['label'] ?? $attack['hit']['outcome']['label'] ?? 'le résultat remarquable');
        onlineAppendPlayerAction($connection, $records, $pending, $identity, (string) ($attack['sceneId'] ?? ''), [
            'kind' => 'attack', 'attackId'=>$attack['id'],
            'characterName' => (string) ($attack['sourceName'] ?? 'Attaquant'),
            'targetName' => (string) ($attack['targetName'] ?? 'Cible'),
            'summary' => ($decision === 'approve' ? 'Le MJ valide ' : 'Le MJ refuse ') . $remarkableLabel,
            'detail' => onlineAttackHistoryDetail($attack) . ' · ' . ($decision === 'approve' ? 'résultat final ' . (string) ($attack['status'] ?? '') : 'aucun PV retiré'),
        ]);
    }
    if (($attack['status'] ?? '') === 'applied') {
        onlineAppendAppliedDamageAction($connection, $records, $pending, [
            'id' => (string) ($attack['accountId'] ?? ''),
            'display_name' => (string) ($attack['playerName'] ?? 'Joueur'),
        ], $attack);
    }
    if ($decision === 'approve' && !$skipPrimary) $attack = onlineApplyAttackEchoes($connection, $records, $pending, $attack, true);
    if ($decision === 'approve' && !$skipPrimary && !$usesExistingVisualPath) {
        $activity = $pending['activity']['payload'] ?? $activity;
        onlineAppendConcludedEnemyAttackVisual($connection, $records, $pending, $activity, $attack,
            $parties['source'], $parties['target'], true);
    }
    $result['attack'] = $attack;
    $result = [...$result, ...onlineAttackResponseRollFields($attack, true, true, true)];
    if (onlineWantsTotalOpposition($attack) || !empty($attack['complexExecutionId'])) {
        $result = onlineResolveTotalOppositionResults($connection, $records, $pending, $result, true);
    }
    foreach ($sharedTargets as $targetAttack) {
        $childDecision = $decision;
        if ($decision === 'approve') {
            try {
                onlinePendingAttackParties($connection, $records, $targetAttack, true, $pending);
            } catch (RuntimeException $error) {
                if (!in_array($error->getCode(), [404, 409], true)) throw $error;
                $childDecision = 'reject';
                $skippedTargets[] = $targetAttack['targetName'];
            }
        }
        if ($skipAll) $skippedTargets[] = $targetAttack['targetName'];
        $child = onlineResolvePendingAttackDecision($connection, $records, $pending, $identity, $targetAttack['id'], $childDecision);
        $result['areaAttacks'][] = $child['attack'];
        if (!empty($child['discordContent'])) {
            $result['discordContent'] = dsTextSlice(implode("\n\n", array_filter([$result['discordContent'] ?? '', $child['discordContent']])), 0, 1900);
        }
    }
    if ($skippedTargets !== []) $result['skippedTargets'] = $skippedTargets;
    return $result;
}

function onlineAutomaticDamageFamily(array $attack): ?string
{
    return $attack['areaGateParentId'] ?? $attack['weaponAttackParentId']
        ?? (($attack['areaRadiusCells'] ?? 0) >= 0.5 && empty($attack['areaGate']) ? ($attack['id'] ?? null) : null);
}

function onlineAttackReadyForGroupedAutomaticDamage(?array $attack): bool
{
    $damage = $attack['finalDamage'] ?? null;
    $kind = $attack['validationKind'] ?? '';
    return ($attack['status'] ?? '') === 'pending' && (is_int($damage) || is_float($damage)) && is_finite($damage) && $damage >= 0
        && onlineAutomaticDamageFamily($attack) !== null
        && !in_array($kind, ['area-gate', 'reaction'], true) && empty($attack['areaGate']) && empty($attack['projectileGate']['pending'])
        && !($kind === 'outcome' && ($attack['attackKind'] ?? '') === 'ability'
            && ($attack['attackId'] ?? '') === XAR_PRECISION_SERPENTAIRE_ID && !empty($attack['weaponAttackParentId']))
        && empty($attack['complexExecutionId']) && empty($attack['deferredAbilityCast']) && empty($attack['oppositionAbility'])
        && ($kind === 'outcome' ? in_array($attack['provisionalStatus'] ?? '', ['applied', 'blocked', 'missed', 'defended'], true) : $damage > 0);
}

function onlineResolveAutomaticAttackGroup(PDO $connection, array &$records, array &$pending, array $identity, array $attackIds): array
{
    $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $queued = array_column($activity['pendingAttacks'] ?? [], null, 'id');
    $first = null;
    $result = ['attackCount'=>0, 'skippedAttackIds'=>[]];
    $notifications = [];
    $visibility = [];
    $previousActivity = $pending['activity'] ?? null;
    // Consequences still share the same working payload. Normalize the full
    // journal once for this transaction, after the last related result.
    $pending['activity']['payload'] = $activity;
    $pending['activity']['deferActivityUpsert'] = true;
    try {
        foreach ($attackIds as $id) {
            $attack = $queued[$id] ?? null;
            if (!onlineAttackReadyForGroupedAutomaticDamage($attack)) {
                $result['skippedAttackIds'][] = $id;
                continue;
            }
            if ($first === null) {
                $first = $attack;
                $scene = $attack['sceneId'];
                $records = array_replace($records, applicationDomainRecords($connection, ['scene:'.$scene, 'map:'.$scene, 'initiative:'.$scene]));
                $records = onlineSceneTokenRecords($connection, $scene, $records);
            }
            if (onlineAutomaticDamageFamily($attack) !== onlineAutomaticDamageFamily($first)
                || $attack['sceneId'] !== $first['sceneId'] || ($attack['layerId'] ?? 'ground') !== ($first['layerId'] ?? 'ground')) {
                $result['skippedAttackIds'][] = $id;
                continue;
            }
            $resolution = onlineResolvePendingAttackDecision($connection, $records, $pending, $identity, $id, 'approve', true, $visibility);
            if ($resolution === null) {
                $result['skippedAttackIds'][] = $id;
                continue;
            }
            $result['attack'] ??= $resolution['attack'];
            $result['attackCount']++;
            if (!empty($resolution['discordContent'])) $notifications[] = $resolution['discordContent'];
        }
        $staged = $pending['activity'];
    } finally {
        if ($previousActivity === null) unset($pending['activity']);
        else $pending['activity'] = $previousActivity;
    }
    if ($result['attackCount'] > 0) {
        if (isset($staged['settledOverdriveDebtIds'])) $pending['activity']['settledOverdriveDebtIds'] = $staged['settledOverdriveDebtIds'];
        queueOnlineDomainUpsert($pending, $records, 'activity', $staged['payload']);
    }
    return $result + ['deduplicated'=>$result['attackCount'] === 0, 'discordContent'=>dsTextSlice(implode("\n\n", $notifications), 0, 1900)];
}

function onlinePendingAttackParties(PDO $connection, array &$records, array $attack, bool $deferErrors = false,
    array $queued = [], ?array &$visibility = null, ?string &$errorCode = null): array
{
    $reject = static function (int $status, string $message, string $code) use ($connection, $deferErrors, &$errorCode): never {
        $errorCode = $code;
        if ($deferErrors) throw new RuntimeException($message, $status);
        rejectOnlineCommand($connection, $status, $message, $code);
    };
    $load = static function (array $keys) use ($connection, &$records, $deferErrors): void {
        if ($deferErrors) $keys = array_values(array_filter($keys, static fn($key) => !isset($records[$key])));
        if ($keys !== []) $records = array_replace($records, applicationDomainRecords($connection, $keys));
    };
    $fieldId=$attack['spellFieldId']??$attack['cast']['spellFieldId']??'';
    if($fieldId!==''&&empty($attack['deferredAbilityCast'])){
        $records=array_replace(applicationDomainRecords($connection,['activity']),$records);
        foreach(($queued['activity']['payload']??applicationDomainPayload($records,'activity'))['pendingAttacks']??[]as$parent)if(!empty($parent['deferredAbilityCast'])&&($parent['spellFieldId']??$parent['cast']['spellFieldId']??'')===$fieldId)$reject(409,'Validez le lancement de la zone avant ses cibles.','field_cast_validation_pending');
    }
    $sceneId = trim((string) ($attack['sceneId'] ?? ''));
    if ($sceneId === '' || (($attack['attackerRole'] ?? 'player') !== 'gm'
        && $sceneId !== onlineActiveSceneId(applicationDomainPayload($records, 'table')))) {
        $reject( 409, 'Revenez sur la scène de cette attaque avant de la résoudre.', 'stale_scene');
    }
    $load(['scene:' . $sceneId]);
    if (applicationDomainPayload($records, 'scene:' . $sceneId) === []) {
        $reject( 409, 'Cette scène n’existe plus.', 'stale_scene');
    }
    $sourceKey = onlineTokenDomainKey($sceneId, $attack['sourceTokenId'] ?? '');
    $targetKey = onlineTokenDomainKey($sceneId, $attack['targetTokenId'] ?? '');
    $load(array_values(array_filter([$sourceKey, $targetKey])));
    $source = $sourceKey === '' ? [] : ($queued[$sourceKey]['payload'] ?? applicationDomainPayload($records, $sourceKey));
    $target = $targetKey === '' ? [] : ($queued[$targetKey]['payload'] ?? applicationDomainPayload($records, $targetKey));
    if (!empty($attack['deviceOrigin'])) {
        $load(['devices']);
        $store = dsStore(applicationDomainPayload($records, 'devices', dsEmpty()));
        $index = dsDevice($store, $attack['deviceOrigin'], false); $device = $store['devices'][$index];
        if ($device['id'] !== ($attack['sourceTokenId'] ?? '') || $device['sceneId'] !== $sceneId || $device['layerId'] !== ($attack['layerId'] ?? '')) $reject( 409, 'L’origine de ce dispositif a changé.', 'device_origin_changed');
        $source = [...$device, 'hp'=>1, 'maxHp'=>1, 'hidden'=>false, 'controllerPlayerId'=>$device['controllerAccountId']];
    }
    if ($source === [] || $target === []) {
        $reject( 404, 'Un token de cette attaque n’existe plus.', 'attack_party_missing');
    }
    if (!empty($attack['areaGateParentId']) && (unitIdForToken($source) !== ($attack['areaGateParties']['sourceUnitId'] ?? null) || empty($attack['areaAnchorOnly'])&&unitIdForToken($target) !== ($attack['areaGateParties']['targetUnitId'] ?? null))) {
        $reject( 409, 'Une unité de ce souffle a changé de fiche. Le MJ doit annuler cette attaque.', 'area_attack_party_changed');
    }
    $mapKey = 'map:' . $sceneId;
    $load([$mapKey, 'initiative:' . $sceneId]);
    $map = applicationDomainPayload($records, $mapKey);
    $attackLayerId = onlinePersistedLayerId($attack);
    if ($attackLayerId === null || $attackLayerId !== onlineTokenLayerId([], $map)
        || !onlineTokenOnActiveLayer($source, $map) || !onlineTokenOnActiveLayer($target, $map)) {
        $reject( 409, 'Les pions de cette attaque doivent être sur le niveau actif.', 'stale_token_layer');
    }
    $sourceController = onlineTokenControllerIdFromRecords($connection, $records, $source);
    $targetController = onlineTokenControllerIdFromRecords($connection, $records, $target);
    if (!$deferErrors || !empty($attack['targetRangeCells']) && empty($attack['areaRadiusCells'])) {
        $map['tokens'] = onlineSceneTokensForLights($connection, $records, $queued, $sceneId);
    }
    $areaAttack = is_numeric($attack['areaRadiusCells'] ?? null) && $attack['areaRadiusCells'] >= 0.5;
    foreach (['source', 'target'] as $partyName) {
        $partyCharacterId = trim((string) (${$partyName}['characterId'] ?? ''));
        $partyCharacter = $partyCharacterId !== '' ? ($queued['character:' . $partyCharacterId]['payload'] ?? applicationDomainPayload($records, 'character:' . $partyCharacterId)) : [];
        if ($partyCharacter !== []) ${$partyName} = synchronizeOnlineCharacterToken(${$partyName}, $partyCharacter);
    }
    if (($attack['attackerRole'] ?? 'player') === 'gm') {
        if (($source['hidden'] ?? false) === true || ($target['hidden'] ?? false) === true
            || (!$areaAttack && (string) ($source['id'] ?? '') === (string) ($target['id'] ?? ''))) {
            $reject( 409, 'Un pion de cette attaque est masqué ou n’est plus une cible distincte.', 'attack_parties_changed');
        }
    } elseif (($source['hidden'] ?? false) === true || $sourceController !== (string) ($attack['accountId'] ?? '')
        || ($target['hidden'] ?? false) === true
        || (!$areaAttack && ($attack['attackKind']??'weapon')!=='weapon' && $targetController === (string) ($attack['accountId'] ?? ''))) {
        $reject( 409, 'L’attaquant et la cible ne sont plus adversaires.', 'attack_parties_changed');
    }
    if (!$areaAttack && empty($attack['echoParentId']) && (!is_numeric($source['hp'] ?? null) || (float) $source['hp'] <= 0 || onlineTokenIsDead($source, $sourceController !== ''))) {
        $reject( 409, 'L’attaquant est KO ou mort. Le MJ doit annuler cette attaque.', 'attack_source_defeated');
    }
    if (($attack['attackKind'] ?? '') === 'ability' && ($attack['attackId'] ?? '') === XAR_PRECISION_SERPENTAIRE_ID
        && ($attack['validationKind'] ?? '') === 'outcome' && onlineTokenIsDead($target, $targetController !== '')) {
        $reject(409, 'Cette cible est déjà morte.', 'target_already_defeated');
    }
    if (($attack['sourceSight'] ?? false) === true) {
        $viewKey = 'source:'.$sceneId.':'.$source['id'];
        $targetView = $visibility[$viewKey] ?? null;
        if ($targetView === null) {
            $visibilityMap = $queued[$mapKey]['payload'] ?? $map;
            $visibilityMap['tokens'] = $map['tokens'] ?? onlineSceneTokensForLights($connection,$records,$queued,$sceneId);
            $character = [];
            if (unitUsesCharacterSheet($source)) {
                $characterKey = 'character:'.$source['characterId'];
                if (!isset($queued[$characterKey]) && !isset($records[$characterKey])) $load([$characterKey]);
                $character = $queued[$characterKey]['payload'] ?? applicationDomainPayload($records,$characterKey);
            }
            $targetView = onlineAbilitySourceVisibility($visibilityMap,$source,$character ?: null,$sceneId)['token'];
            if ($visibility !== null) $visibility[$viewKey] = $targetView;
        }
        if (!$targetView($target)) {
            $reject(409,'La cible n’est plus visible par le lanceur. Le MJ peut annuler cette attaque.','attack_target_hidden');
        }
    } elseif (($attack['attackerRole'] ?? 'player') !== 'gm' && $sceneId === onlineActiveSceneId(applicationDomainPayload($records, 'table'))) {
        $mapKey = 'map:' . $sceneId;
        $load([$mapKey]);
        $visibilityMap = applicationDomainPayload($records, $mapKey);
        $accountId = (string) ($attack['accountId'] ?? '');
        if (!$areaAttack && empty($attack['areaGateParentId'])) {
            $viewKey = 'direct:'.$sceneId.':'.$accountId;
            $targetView = $visibility[$viewKey] ?? null;
            if ($targetView === null) {
                $tokens = $map['tokens'] ?? onlineSceneTokensForLights($connection, $records, $queued, $sceneId);
                $targetView = onlineMapDirectAttackVisibility($connection, $records, $queued[$mapKey]['payload'] ?? $visibilityMap, $accountId, $sceneId, $tokens);
                if ($visibility !== null) $visibility[$viewKey] = $targetView;
            }
            $targetVisible = $targetView($target);
        } elseif ($visibility !== null) {
            $test = $visibility[$sceneId.':'.$accountId] ??= onlineMapMovementVisibility($connection, $records, $visibilityMap, $accountId, $sceneId);
            $targetVisible = applicationTerrainBarrierPointVisible($target, $visibilityMap, $test);
        } else {
            $targetVisible = onlineAttackTargetVisible($connection, $records, $visibilityMap, $target, $accountId, $sceneId);
        }
        if (!$targetVisible) {
            $reject( 409, 'La cible n’est plus visible par l’attaquant.', 'attack_target_hidden');
        }
    }
    if (!empty($attack['targetRangeCells']) && empty($attack['areaRadiusCells']) && empty($attack['echoParentId'])
        && !applicationAbilityTargetInRange(['rangeCells' => $attack['targetRangeCells'], 'minimumReach' => $attack['minimumReach'] ?? ''],
            [...$source, ...($attack['strikeSourcePosition'] ?? [])], [...$target, ...($attack['strikeTargetPosition'] ?? [])], $map)) {
        $reject(409, 'La cible est désormais hors de portée. Le MJ peut annuler cette attaque.', 'attack_target_out_of_range');
    }
    return [
        'sourceKey' => $sourceKey,
        'targetKey' => $targetKey,
        'source' => $source,
        'target' => $target,
        'sourceController' => $sourceController,
        'targetController' => $targetController,
    ];
}

function onlineAttackArmorPercent(array $target, string $damageType, ?int &$withoutManaception = null): int
{
    $withoutManaception = null;
    if ($damageType === 'physical' && !empty($target['mixturePetrified'])) return 75;
    $damageType = applicationDamageArmorType($damageType);
    if ($damageType === 'ignore') return 0;
    $profile = $damageType === 'magical'
        ? normalizeOnlineMagicResistance($target['magicArmor'] ?? 0)
        : normalizeOnlineArmorProfile($target['armorCategory'] ?? null, $target['armor'] ?? 0);
    $minimum = $damageType === 'magical' ? applicationMagicResistanceWithManaception($target, baseResistance:0) : 0;
    $base = max($minimum, (int) $profile['percent']);
    $bonus = (int)($target['resistanceBonuses'][$damageType] ?? 0);
    $percent = min(100, $base + $bonus);
    if ($minimum > 0) $withoutManaception = min(100, $base - $minimum + $bonus);
    return $damageType === 'physical' && !empty($target['mixtureAcid']) ? min(0, $percent) : $percent;
}

function onlineAttackDamageSummary(int $rawDamage, int $armorPercent): array
{
    $raw = max(0, $rawDamage);
    $armor = min(100, $armorPercent);
    $final = max(0, (int) round($raw * (100 - $armor) / 100));
    return ['rawDamage' => $raw, 'armorPercent' => $armor, 'preventedDamage' => $raw - $final, 'finalDamage' => $final];
}

function onlineTypedDamageSummary(int $rawDamage, array $target, string $damageType, mixed $damageElement = null, bool $ignoreArmor = false): array
{
    if (!empty($target['_mixtureDamageImmunity'])) {
        return ['rawDamage'=>$rawDamage,'armorPercent'=>0,'preventedDamage'=>$rawDamage,'finalDamage'=>0,'invulnerable'=>true];
    }
    $withoutManaception = null;
    $summary = onlineAttackDamageSummary($rawDamage, $ignoreArmor ? 0 : onlineAttackArmorPercent($target, $damageType, $withoutManaception));
    if ($withoutManaception !== null && $withoutManaception < $summary['armorPercent'])
        $summary['armorWithoutManaception'] = $withoutManaception;
    $element = applicationDamageElement($damageElement) ?? applicationDamageElement($damageType);
    if ($element !== null) {
        $resistances = applicationEffectiveElementalResistances($target, [], '');
        $poisonHealing = $element === 'poison' && applicationPoisonHeals($target);
        $percent = $poisonHealing ? 0 : $resistances[$element];
        $final = applicationReduceElementalDamage($summary['finalDamage'], $percent);
        $summary = [...$summary, 'damageElement' => $element, 'elementalResistancePercent' => $percent,
            ...($poisonHealing ? ['poisonHealing'=>$final] : []),
            'elementalPreventedDamage' => $summary['finalDamage'] - $final,
            'preventedDamage' => $summary['rawDamage'] - $final, 'finalDamage' => $final];
    }
    $vulnerable = !empty($target['mixtureLightning']) && !isset($summary['poisonHealing']) && in_array($damageType, ['physical','magical'], true);
    if ($vulnerable) {
        $base = $summary['finalDamage'];
        $summary += ['baseDamageBeforeMixture'=>$base,'mixtureVulnerable'=>true];
        $summary['finalDamage'] = applicationApplyMixtureVulnerability($base, $summary);
        $summary['preventedDamage'] = $summary['rawDamage'] - $summary['finalDamage'];
    }
    return $summary;
}

function onlineOpposedOutcomeScore(mixed $value): array
{
    $outcome = is_array($value) ? $value : [];
    $ranks = ['critical-failure' => 0, 'failure' => 1, 'success' => 2, 'special-success' => 3, 'critical-success' => 4];
    $code = (string) ($outcome['code'] ?? '');
    $result = $outcome['result'] ?? ($outcome['raw'] ?? PHP_INT_MAX);
    return [
        'rank' => $ranks[$code] ?? (($outcome['success'] ?? false) === true ? 2 : 1),
        'result' => is_numeric($result) ? (int) $result : PHP_INT_MAX,
    ];
}

function onlineDefenderWinsOpposition(mixed $attackerOutcome, mixed $defenderOutcome): bool
{
    if (is_array($attackerOutcome) && ($attackerOutcome['automatic'] ?? false) === true) return is_array($defenderOutcome) && ($defenderOutcome['success'] ?? false) === true;
    $attacker = onlineOpposedOutcomeScore($attackerOutcome);
    $defender = onlineOpposedOutcomeScore($defenderOutcome);
    return $defender['rank'] > $attacker['rank']
        || ($defender['rank'] === $attacker['rank'] && $defender['result'] < $attacker['result']);
}

function onlineCanonicalRequestValue(mixed $value): mixed
{
    if (!is_array($value)) return $value;
    if (array_is_list($value)) return array_map('onlineCanonicalRequestValue', $value);
    ksort($value, SORT_STRING);
    foreach ($value as $key => $entry) $value[$key] = onlineCanonicalRequestValue($entry);
    return $value;
}

function onlineCommandRequestSignature(string $kind, mixed $value): string
{
    return hash('sha256', json_encode(
        [$kind, onlineCanonicalRequestValue($value)],
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    ));
}

function onlineCharacterCreateRequestSignature(array $arguments): string
{
    $character = playerCharacterPatch(
        [],
        is_array($arguments['character'] ?? null) ? $arguments['character'] : []
    );
    unset($character['id'], $character['ownerPlayerId'], $character['_updatedAt']);
    return onlineCommandRequestSignature('character.create', $character);
}

function onlineTimerCreateRequestSignature(string $sceneId, array $arguments): string
{
    return onlineCommandRequestSignature('timer.create', [
        'sceneId' => $sceneId,
        'characterId' => trim((string) ($arguments['characterId'] ?? '')),
        'label' => substr(trim((string) ($arguments['label'] ?? '')), 0, 120),
        'cooldown' => max(1, min(999, (int) ($arguments['cooldown'] ?? 1))),
        'visibility' => ($arguments['visibility'] ?? '') === 'public' ? 'public' : 'private',
    ]);
}

function onlineTokenCloneRequestSignature(array $arguments): string
{
    return onlineCommandRequestSignature('token.clone', [
        'sceneId' => trim((string) ($arguments['sceneId'] ?? '')),
        'tokenId' => trim((string) ($arguments['tokenId'] ?? '')),
    ]);
}

function onlinePlayerTokenRollRequestSignature(
    string $fallbackSceneId,
    array $arguments
): string {
    $kind = in_array(($arguments['kind'] ?? ''), ['coin', 'luck', 'stat', 'hit', 'initiative', 'damage', 'ability', 'custom'], true)
        ? (string) $arguments['kind'] : 'custom';
    return onlineCommandRequestSignature('token.roll', [
        'sceneId' => trim((string) ($arguments['sceneId'] ?? $fallbackSceneId)),
        'layerId' => trim((string) ($arguments['layerId'] ?? '')),
        'tokenId' => trim((string) ($arguments['tokenId'] ?? '')),
        'characterId' => trim((string) ($arguments['characterId'] ?? '')),
        'kind' => $kind,
        ...(isset($arguments['rollOptionId'])&&$arguments['rollOptionId']!==''?['rollOptionId'=>$arguments['rollOptionId']]:[]),
        'statId' => trim((string) ($arguments['statId'] ?? '')),
        'abilityId' => trim((string) ($arguments['abilityId'] ?? '')),
        'weaponId' => trim((string) ($arguments['weaponId'] ?? '')),
        'label' => substr(trim((string) ($arguments['label'] ?? '')), 0, 120),
        'formula' => strtolower(preg_replace('/\s+/', '', trim((string) ($arguments['formula'] ?? ''))) ?? ''),
        'threshold' => is_numeric($arguments['threshold'] ?? null)
            ? max(0, min(100, (int) $arguments['threshold'])) : null,
        'modifier' => normalizeOnlineD100Modifier($arguments['modifier'] ?? 0),
        'modifierMode' => ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold',
        'rollMode' => $kind === 'ability'
            ? normalizeOnlineRollMode($arguments['rollMode'] ?? 'normal')
            : onlineRollModeForKind($arguments['rollMode'] ?? 'normal', $kind),
        'visibility' => in_array($arguments['visibility'] ?? '', ['public', 'gm', 'queued'], true)
            ? (string) $arguments['visibility'] : 'public',
    ]);
}

function onlinePlayerTokenRollAuthoritySignature(
    string $sceneId,
    string $layerId,
    string $tokenId,
    string $characterId,
    string $kind,
    string $label,
    string $formula,
    ?int $threshold,
    int $modifier,
    int $resultModifier,
    string $modifierMode,
    string $rollMode,
): string {
    return onlineCommandRequestSignature('token.roll.authority', [
        'sceneId' => $sceneId,
        'layerId' => $layerId,
        'tokenId' => $tokenId,
        'characterId' => $characterId,
        'kind' => $kind,
        'label' => $label,
        'formula' => strtolower(preg_replace('/\s+/', '', $formula) ?? ''),
        'threshold' => $threshold,
        'modifier' => $modifier,
        'resultModifier' => $resultModifier,
        'modifierMode' => $modifierMode,
        'rollMode' => $rollMode,
    ]);
}

function onlineShortcutRollRequestSignature(
    string $fallbackSceneId,
    array $arguments
): string {
    return onlineCommandRequestSignature('roll', [
        'sceneId' => trim((string) ($arguments['sceneId'] ?? $fallbackSceneId)),
        'characterId' => trim((string) ($arguments['characterId'] ?? '')),
        'shortcutId' => trim((string) ($arguments['shortcutId'] ?? '')),
        'rollMode' => 'normal',
    ]);
}

function onlineShortcutRollAuthoritySignature(
    string $sceneId,
    string $characterId,
    array $shortcut,
    string $formula,
    string $rollMode
): string {
    return onlineCommandRequestSignature('roll.authority', [
        'sceneId' => $sceneId,
        'characterId' => $characterId,
        'shortcutId' => trim((string) ($shortcut['id'] ?? '')),
        'kind' => (string) ($shortcut['kind'] ?? 'roll'),
        'label' => (string) ($shortcut['label'] ?? 'Jet'),
        'formula' => strtolower(preg_replace('/\s+/', '', $formula) ?? ''),
        'rollMode' => $rollMode,
    ]);
}

function onlinePersistentCommandReceipt(
    PDO $connection,
    array &$records,
    string $kind,
    string $requestId,
    string $accountId,
    string $requestSignature,
    string $codePrefix
): array {
    $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $activity = applicationDomainPayload($records, 'activity');
    $now = (int) floor(microtime(true) * 1000);
    $receipts = array_values(array_filter(
        is_array($activity['resourceReceipts'] ?? null) ? $activity['resourceReceipts'] : [],
        static fn (mixed $entry): bool => is_array($entry) && (int) ($entry['expiresAt'] ?? 0) > $now
    ));
    $receipt = applicationFindResourceReceipt($connection, $receipts, $requestId, $now);
    if ($receipt !== null) {
        if ((string) ($receipt['accountId'] ?? '') !== $accountId) {
            rejectOnlineCommand($connection, 403, 'Ce reçu appartient à un autre compte.', $codePrefix . '_receipt_forbidden');
        }
        if ((string) ($receipt['kind'] ?? '') !== $kind
            || !is_string($receipt['requestSignature'] ?? null)
            || !hash_equals((string) $receipt['requestSignature'], $requestSignature)) {
            rejectOnlineCommand($connection, 409, 'Cette référence a déjà servi à une autre commande.', $codePrefix . '_request_mismatch');
        }
        if (!is_array($receipt['result'] ?? null)) {
            rejectOnlineCommand($connection, 409, 'Le reçu de cette commande est incohérent.', $codePrefix . '_receipt_invalid');
        }
        return ['activity' => $activity, 'receipts' => $receipts, 'receipt' => $receipt, 'now' => $now];
    }
    if (count($receipts) + ($kind === 'ability-validation' ? 0 : count($activity['pendingAbilityCasts'] ?? [])) >= XAR_RESOURCE_RECEIPT_MAXIMUM) {
        rejectOnlineCommand($connection, 429, 'Le journal de sécurité des commandes est plein. Réessayez après expiration.', $codePrefix . '_receipt_capacity_reached');
    }
    return ['activity' => $activity, 'receipts' => $receipts, 'receipt' => null, 'now' => $now];
}

function onlineStorePersistentCommandReceipt(
    array &$records,
    array &$pending,
    array $context,
    string $kind,
    string $requestId,
    string $accountId,
    string $actionId,
    string $sourceKey,
    string $requestSignature,
    array $result,
    string $authoritySignature = ''
): void {
    $activity = is_array($pending['activity']['payload'] ?? null)
        ? $pending['activity']['payload']
        : (is_array($context['activity'] ?? null) ? $context['activity'] : []);
    $receipts = is_array($context['receipts'] ?? null) ? $context['receipts'] : [];
    $receipt = [
        'kind' => $kind,
        'requestId' => $requestId,
        'accountId' => $accountId,
        'actionId' => $actionId,
        'sourceKey' => $sourceKey,
        'expiresAt' => (int) ($context['now'] ?? floor(microtime(true) * 1000)) + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS,
        'requestSignature' => $requestSignature,
        'result' => $result,
    ];
    if ($authoritySignature !== '') $receipt['authoritySignature'] = $authoritySignature;
    $receipts[] = $receipt;
    $activity['resourceReceipts'] = $receipts;
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
}

function onlineAttackRequestSignature(string $sceneId, array $arguments, ?bool $hasCastingCheck = null): string
{
    $kind = in_array($arguments['attackKind'] ?? '', ['ability', 'custom'], true)
        ? (string) $arguments['attackKind']
        : 'weapon';
    $attackId = $kind === 'ability'
        ? (string) ($arguments['abilityId'] ?? $arguments['attackId'] ?? '')
        : (string) ($arguments['attackId'] ?? '');
    $usesHitOptions = $kind !== 'ability' || $hasCastingCheck !== false;
    return json_encode([
        'token.attack',
        $sceneId,
        (string) ($arguments['sourceTokenId'] ?? ''),
        (string) ($arguments['targetTokenId'] ?? ''),
        ...(array_key_exists('approachPoint',$arguments)?[['approachPoint'=>$arguments['approachPoint']??null]]:[]),
        ...(array_key_exists('targetTokenIds',$arguments)?[['targetTokenIds'=>$arguments['targetTokenIds']]]:[]),
        ...(array_key_exists('targetPoint',$arguments)||array_key_exists('targetingMode',$arguments)?[['targetPoint'=>$arguments['targetPoint']??null,'targetingMode'=>$arguments['targetingMode']??'area']]:[]),
        $kind,
        $attackId,
        (string) ($arguments['statId'] ?? ''),
        ($arguments['statId'] ?? '') === 'weapon-skill' ? ($arguments['weaponSkill'] ?? null) : null,
        $usesHitOptions ? normalizeOnlineD100Modifier($arguments['hitModifier'] ?? 0) : 0,
        $usesHitOptions && ($arguments['hitModifierMode'] ?? '') === 'result' ? 'result' : 'threshold',
        normalizeOnlineD100Modifier($arguments['damageModifier'] ?? 0),
        $usesHitOptions ? normalizeOnlineRollMode($arguments['rollMode'] ?? 'normal') : 'normal',
        ($arguments['opposed'] ?? false) === true,
        ...(onlineWantsTotalOpposition($arguments) ? ['total'] : []),
        ...(applicationRequestsSpecialSuccess($arguments)?['joker']:[]),
        ...(array_key_exists('variantId',$arguments)?[['variantId'=>$arguments['variantId']]]:[]),
        ...(array_key_exists('areaVariantId',$arguments)?[['areaVariantId'=>$arguments['areaVariantId']]]:[]),
        $kind === 'custom' ? onlineCanonicalRequestValue($arguments['customAttack'] ?? null) : null,
        ...(trim((string) ($arguments['complexExecutionId'] ?? '')) !== '' ? [trim((string) $arguments['complexExecutionId'])] : []),
        ...((array_key_exists('infusionMana',$arguments) || array_key_exists('weaponAttackId',$arguments)) ? [[...(array_key_exists('infusionMana',$arguments)?['infusionMana'=>$arguments['infusionMana']]:[]),...(array_key_exists('weaponAttackId',$arguments)?['weaponAttackId'=>$arguments['weaponAttackId']]:[])]] : []),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function onlineLegacyAttackReceiptMatchesRequest(array $attack, string $sceneId, array $arguments): bool
{
    $kind = in_array($arguments['attackKind'] ?? '', ['ability', 'custom'], true)
        ? (string) $arguments['attackKind']
        : 'weapon';
    $attackId = $kind === 'ability'
        ? (string) ($arguments['abilityId'] ?? $arguments['attackId'] ?? '')
        : (string) ($arguments['attackId'] ?? '');
    return (string) ($attack['sceneId'] ?? '') === $sceneId
        && (string) ($attack['sourceTokenId'] ?? '') === (string) ($arguments['sourceTokenId'] ?? '')
        && (string) ($attack['targetTokenId'] ?? '') === (string) ($arguments['targetTokenId'] ?? '')
        && (string) ($attack['attackKind'] ?? 'weapon') === $kind
        && (string) ($attack['attackId'] ?? '') === $attackId
        && (($attack['opposed'] ?? false) === true) === (($arguments['opposed'] ?? false) === true);
}

function onlineResourceRequestSignature(array $table, array $arguments, bool $isGm): string
{
    $formula = strtolower((string) preg_replace('/\s+/', '', trim((string) ($arguments['formula'] ?? ''))));
    $signature = [
        'token.resource.adjust',
        $isGm ? trim((string) ($arguments['sceneId'] ?? '')) : onlineActiveSceneId($table),
        trim((string) ($arguments['tokenId'] ?? '')),
        (string) ($arguments['resource'] ?? ''),
        $formula,
        $formula !== ''
            ? (is_numeric($arguments['direction'] ?? null) ? (int) $arguments['direction'] : 0)
            : (is_numeric($arguments['delta'] ?? null) ? (int) $arguments['delta'] : 0),
    ];
    $fallbackCharacterId = $isGm ? trim((string) ($arguments['characterId'] ?? '')) : '';
    $allowNoopAtLimit = $isGm && ($arguments['allowNoopAtLimit'] ?? false) === true;
    // Preserve byte-for-byte signatures created by the 0.16.3 token-only route.
    if ($fallbackCharacterId !== '' || $allowNoopAtLimit) {
        $signature[] = 'gm-character-fallback-v1';
        $signature[] = $fallbackCharacterId;
        $signature[] = $allowNoopAtLimit;
    }
    if (($arguments['impactDamage'] ?? false) === true) $signature[] = 'impact-damage';
    return json_encode($signature, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function onlineLegacyResourceReceiptMatchesRequest(array $operation, array $table, array $arguments, bool $isGm): bool
{
    $sceneId = $isGm ? trim((string) ($arguments['sceneId'] ?? '')) : onlineActiveSceneId($table);
    return ($arguments['impactDamage'] ?? false) !== true
        && (string) ($operation['kind'] ?? '') === 'resource-adjust'
        && (string) ($operation['sceneId'] ?? '') === $sceneId
        && (string) ($operation['tokenId'] ?? '') === trim((string) ($arguments['tokenId'] ?? ''))
        && (!$isGm || trim((string) ($arguments['characterId'] ?? '')) === ''
            || (string) ($operation['characterId'] ?? '') === trim((string) ($arguments['characterId'] ?? '')))
        && (string) ($operation['resource'] ?? '') === (string) ($arguments['resource'] ?? '');
}

function onlinePingRequestSignature(string $sceneId, string $layerId, array $arguments): string
{
    return json_encode([
        'ping',
        $sceneId,
        $layerId,
        max(0.0, min(100.0, (float) ($arguments['x'] ?? 50))),
        max(0.0, min(100.0, (float) ($arguments['y'] ?? 50))),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function onlineOppositionRequestSignature(string $attackId, array $arguments): string
{
    $decision = array_key_exists('decision', $arguments) ? $arguments['decision'] : 'roll';
    if (!is_string($decision) || !in_array($decision, ['roll', 'cancel', 'skip'], true)) {
        throw new InvalidArgumentException('invalid_opposition_decision');
    }
    $signature = [
        'token.attack.oppose',
        $attackId,
        $decision,
        (string) ($arguments['statId'] ?? ''),
        normalizeOnlineD100Modifier($arguments['modifier'] ?? 0),
        ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold',
        normalizeOnlineRollMode($arguments['rollMode'] ?? 'normal'),
        ...(applicationRequestsSpecialSuccess($arguments)?['joker']:[]),
    ];
    if (trim((string) ($arguments['abilityId'] ?? '')) !== '' || trim((string) ($arguments['optionId'] ?? '')) !== '') {
        $signature[] = (string) ($arguments['abilityId'] ?? '');
        $signature[] = (string) ($arguments['optionId'] ?? '');
    }
    return json_encode($signature, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function onlineOppositionAbilitySelection(PDO $connection, array $target, array $arguments): ?array
{
    $abilityId = trim((string) ($arguments['abilityId'] ?? ''));
    $optionId = trim((string) ($arguments['optionId'] ?? ''));
    if ($abilityId === '') {
        if ($optionId !== '') rejectOnlineCommand($connection, 400, 'Choix de parade sans compétence.', 'opposition_option_invalid');
        return null;
    }
    $abilities = normalizeOnlineAbilities($target['abilities'] ?? []);
    $index = findEntryIndex($abilities, $abilityId);
    $ability = $index < 0 ? null : $abilities[$index];
    if (!is_array($ability) || !in_array($ability['effect'] ?? '', ['movement', 'opposition', 'complex'], true)
        || !validApplicationOppositionAbility($ability['opposition'] ?? null)) {
        rejectOnlineCommand($connection, 404, 'Cette compétence ne peut pas servir de parade.', 'opposition_ability_missing');
    }
    $options = $ability['opposition']['options'];
    $selected = findEntryIndex($options, $optionId);
    if ($selected < 0) rejectOnlineCommand($connection, 400, 'Choix de parade indisponible.', 'opposition_option_invalid');
    $option = $options[$selected];
    $mana = (int) ($ability['manaCost'] ?? 0) + $option['manaCost'];
    if ($mana > 1000000000) rejectOnlineCommand($connection, 400, 'Coût de parade invalide.', 'opposition_cost_invalid');
    return ['ability' => $ability, 'option' => $option,
        'castingAbility' => [...$ability, 'manaCost' => $mana, 'castingStatId' => ''],
        'statId' => $ability['opposition']['statId']];
}

function onlineApplyOppositionAbility(PDO $connection, array &$records, array &$pending, array &$attack, array $identity): void
{
    $selection = $attack['oppositionAbility'] ?? null;
    if (!is_array($selection) || !in_array($attack['status']??'',['defended','applied','blocked'],true)) return;
    $rule=$selection['ability']['opposition']??[];$applies=($rule['successTrigger']??'')==='roll'?($attack['opposition']['outcome']['success']??false)===true:($attack['status']??'')==='defended';
    if(!$applies&&empty($rule['consumeOnAttempt']))return;
    $parties = onlinePendingAttackParties($connection, $records, $attack);
    $target = $parties['target'];
    $targetCharacterId = trim((string) ($target['characterId'] ?? ''));
    if ($targetCharacterId !== '') {
        $records = array_replace($records, applicationDomainRecords($connection, ['character:' . $targetCharacterId]));
        $character = applicationDomainPayload($records, 'character:' . $targetCharacterId);
        if ($character !== []) $target = synchronizeOnlineCharacterToken($target, $character);
    }
    if (($target['characterId'] ?? '') !== ($selection['characterId'] ?? '')
        || $parties['targetController'] !== ($selection['controllerId'] ?? '')) {
        rejectOnlineCommand($connection, 409, 'Le défenseur a changé. Refusez cette attaque.', 'opposition_ability_context_changed');
    }
    $selected = onlineOppositionAbilitySelection($connection, $target, $selection);
    if ($selected === null || $selected['ability'] !== (is_array($selection['ability'] ?? null) ? applicationElementalPotionAbilityReference($selection['ability']) : null)) {
        rejectOnlineCommand($connection, 409, 'La compétence de parade a changé. Refusez cette attaque.', 'opposition_ability_context_changed');
    }
    $sceneId = (string) $attack['sceneId'];
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $initiative = applicationDomainPayload($records, 'initiative:' . $sceneId);
    $plan = onlinePrepareAbilityCasting($connection, $selected['castingAbility'], $target, $sceneId, $initiative, $activity);
    $cast = onlineCommitAbilityCasting($connection, $records, $pending, $plan, ['success' => true, 'roll' => null], $target, $identity, false);
    $damage = $applies&&$selected['option']['reflectPercent']>0?onlineRollAttackDamage($attack, $target,null,onlineAttackEnhancementState($connection,$records,$pending,(string)$attack['sceneId']),$parties['source'],onlineStoredAttackDamageDraws($connection,$records,$pending,$attack)):['damage'=>['finalDamage'=>0],'rolled'=>['formula'=>'0','breakdown'=>'0']];
    $basis = max(0, (int) ($damage['damage']['finalDamage'] ?? 0));
    $requested = (int) round($basis * $selected['option']['reflectPercent'] / 100);
    $applied = 0;
    if ($requested > 0) {
        $reflectionTarget = applicationEnhancedResistanceTarget($parties['source'], onlineAttackEnhancementState($connection,$records,$pending,$sceneId), $sceneId);
        $reflected = applicationReflectedDamageBasis($damage['damage'], (string)$attack['damageType'], $requested, $reflectionTarget);
        if ($reflected['finalDamage'] > 0) {
            $health = applyOnlineAttackDamage($connection, $records, $pending, $parties['sourceKey'], $parties['source'], $reflected['finalDamage'], true, $reflected);
            $applied = (int) ($health['appliedDamage'] ?? 0);
        }
    }
    $attack['reflection'] = [
        'abilityName' => $selected['ability']['name'], 'optionLabel' => $selected['option']['label'],
        'percent' => $selected['option']['reflectPercent'], 'basis' => $basis, 'appliedDamage' => $applied,
        'manaSpent' => $cast['manaSpent'], 'remainingRounds' => $cast['remainingRounds'],
        'formula' => $damage['rolled']['formula'], 'breakdown' => $damage['rolled']['breakdown'],
    ];
    if($applies&&($attack['opposition']['outcome']['success']??false)===true){
        if(!empty($selected['ability']['conditionRider']))onlineDeviceRider($connection,$records,$pending,['id'=>'reaction-'.$attack['id'],'status'=>'applied','sceneId'=>$sceneId,'sourceTokenId'=>$target['id'],'targetTokenId'=>$parties['source']['id'],'conditionRider'=>$selected['ability']['conditionRider'],'attackName'=>$selected['ability']['name']]);
        $visualState=onlineDeviceState($connection,$records,$pending);$activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
        appendApplicationAttackVisualEvent($activity,['id'=>'reaction-'.$attack['id'],'attackId'=>$selected['ability']['id'],'attackKind'=>'ability','status'=>'applied','sceneId'=>$sceneId,'layerId'=>$attack['layerId']??'ground','sourceTokenId'=>$target['id'],'targetTokenId'=>$parties['source']['id'],'visibility'=>$attack['visibility']??'public','hit'=>['outcome'=>['success'=>true]]],$visualState['map'],$visualState['items']);
        queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    }
    unset($attack['oppositionAbility']);
}

function publicOnlineAttackProjectionFields(array $source, array $fields): array
{
    return array_intersect_key($source, array_fill_keys($fields, true));
}

function onlineAdjustedAttackD100Value(mixed $raw, mixed $result): ?int
{
    return is_int($raw) && $raw >= 1 && $raw <= 100 && is_int($result)
        && $result !== $raw && $result >= $raw - 100 && $result <= $raw + 100 ? $result : null;
}

function onlineAppliedAttackD100Result(mixed $outcome): ?int
{
    if (!is_array($outcome)) return null;
    $applied = $outcome['resultModifierApplied'] ?? null;
    if (($outcome['joker'] ?? false) === true || ($outcome['automatic'] ?? false) === true || $applied === false
        || ($applied !== true && ($outcome['resultCustomized'] ?? false) !== true)) return null;
    return onlineAdjustedAttackD100Value($outcome['raw'] ?? null, $outcome['result'] ?? null);
}

function onlineNormalizeAttackDuel(mixed $value): ?array
{
    if (!is_array($value) || !in_array($value['result'] ?? '', ['hit', 'defended'], true)
        || !is_int($value['resolvedAt'] ?? null) || $value['resolvedAt'] <= 0) return null;
    foreach (['attackFace', 'defenseFace'] as $key) {
        $face = $value[$key] ?? null;
        if ($face !== 'Joker' && !($key === 'attackFace' && $face === 'Auto') && !(is_int($face) && $face >= 1 && $face <= 100)) return null;
    }
    $duel = publicOnlineAttackProjectionFields($value, ['attackFace', 'defenseFace', 'result', 'resolvedAt']);
    $attackResult = onlineAdjustedAttackD100Value($duel['attackFace'], $value['attackResult'] ?? null);
    $defenseResult = onlineAdjustedAttackD100Value($duel['defenseFace'], $value['defenseResult'] ?? null);
    if ($attackResult !== null) $duel['attackResult'] = $attackResult;
    if ($defenseResult !== null) $duel['defenseResult'] = $defenseResult;
    return $duel;
}

function onlineNormalizeAttackSeriesId(mixed $value): ?string
{
    return is_string($value) && preg_match('/^[A-Za-z0-9_:-]{1,260}$/D', $value) === 1 ? $value : null;
}

function publicOnlineAttackRoll(mixed $value, bool $detailsVisible = false, string $phase = 'hit', bool $armorVisible = false): array
{
    $source = is_array($value) ? $value : [];
    $public = publicOnlineAttackProjectionFields($source, [
        'id', 'rollId', 'raw', 'total', 'formula', 'breakdown', 'rollMode', 'selectedIndex',
        'visibility', 'revealed', 'rollerName', 'rollerRole', 'characterName', 'defenderName', 'createdAt',
        'skipped', 'reason', 'requiresGmValidation', 'cancelled', 'sourceTokenId', 'sourceSceneId', 'initiativeBatchId',
        'frenzy', 'frenzyStarted', 'coinRevealAt', 'prayerRank',
    ]);
    $resourceLabel = $phase === 'roll' && in_array($source['mapEvent']['label'] ?? null, ['Ajout de PV', 'Retrait de PV'], true)
        ? (string) $source['mapEvent']['label'] : null;
    $fallbackLabel = $phase === 'opposition' ? 'Jet OPP' : ($phase === 'damage' ? 'Jet DMG' : ($phase === 'roll' ? ($resourceLabel ?? 'Jet') : 'Jet ATK'));
    $public['label'] = $detailsVisible
        ? substr((string) ($source['label'] ?? $fallbackLabel), 0, 120)
        : $fallbackLabel;
    if ($detailsVisible) {
        $public += publicOnlineAttackProjectionFields($source, ['statId', 'statLabel']);
    }
    if (is_array($source['attackSeries'] ?? null)) {
        $series = $source['attackSeries'];
        $public['attackSeries'] = publicOnlineAttackProjectionFields($series,
            $detailsVisible ? ['index', 'count', 'phase', 'name', 'weapon', 'target'] : ['index', 'count', 'phase']);
        $seriesId = onlineNormalizeAttackSeriesId($series['seriesId'] ?? null);
        if ($seriesId !== null) $public['attackSeries']['seriesId'] = $seriesId;
        if (isset($source['mapEvent']['targetName'])) $public['attackSeries']['target'] = $source['mapEvent']['targetName'];
    }
    if ($phase === 'damage' && ($detailsVisible || $armorVisible) && is_array($source['damageStrikes'] ?? null)) {
        $strikeFields = ['formula', 'total', 'breakdown'];
        if ($armorVisible) array_push($strikeFields, 'rawDamage', 'finalDamage', 'preventedDamage', 'armorPercent', 'elementalPreventedDamage');
        $public['damageStrikes'] = array_map(static fn(array $strike): array => publicOnlineAttackProjectionFields($strike, $strikeFields),
            array_values(array_filter(array_slice($source['damageStrikes'], 0, 10), 'is_array')));
    }
    if (is_array($source['attempts'] ?? null)) {
        $public['attempts'] = [];
        foreach (array_slice($source['attempts'], 0, 2) as $attempt) {
            if (is_array($attempt)) {
                $public['attempts'][] = publicOnlineAttackProjectionFields($attempt, ['rawD100', 'total', 'breakdown']);
            }
        }
    }
    if (is_array($source['outcome'] ?? null)) {
        $public['outcome'] = publicOnlineAttackProjectionFields($source['outcome'], [
            'raw', 'result', 'resultModifier', 'resultModifierApplied', 'resultCustomized', 'modifier', 'code', 'label', 'success',
            'effect', 'immediate', 'automatic', 'breaksOpposition', 'requiresGmValidation', 'joker',
        ]);
        if (($source['outcome']['bestStat'] ?? false) === true) $public['outcome']['bestStat'] = true;
        if ($detailsVisible) {
            $public['outcome'] += publicOnlineAttackProjectionFields($source['outcome'], ['baseThreshold', 'threshold', 'fatigue']);
        }
    }
    if (is_array($source['diceAppearance'] ?? null)) {
        $public['diceAppearance'] = publicOnlineDiceAppearance($source['diceAppearance']);
    }
    if (is_array($source['mapEvent'] ?? null)) {
        $public['mapEvent'] = publicOnlineAttackProjectionFields($source['mapEvent'], [
            'kind', 'value', 'label', 'tokenId', 'anchorTokenId', 'sourceTokenId', 'targetTokenId',
            'attackId', 'sceneId', 'layerId', 'tone', 'applied', 'targetName',
        ]);
        $duel = onlineNormalizeAttackDuel($source['mapEvent']['duel'] ?? null);
        if ($duel !== null) $public['mapEvent']['duel'] = $duel;
        if ($phase === 'roll' && !$detailsVisible) $public['mapEvent']['label'] = $resourceLabel ?? 'Jet';
        if (is_array($source['mapEvent']['diceAppearance'] ?? null)) {
            $public['mapEvent']['diceAppearance'] = publicOnlineDiceAppearance($source['mapEvent']['diceAppearance']);
        }
    }
    if ($phase === 'damage') {
        $appliedDamage = max(0, onlineResourceNumber($source['mapEvent']['value'] ?? 0));
        $public['label'] = 'Jet DMG';
        if ($armorVisible && is_array($source['damageMitigation'] ?? null)) {
            $public['damageMitigation'] = publicOnlineAttackProjectionFields($source['damageMitigation'],
                ['rawDamage', 'armorPercent', 'preventedDamage', 'finalDamage', 'elementalPreventedDamage', 'guardPreventedDamage',
                    'passivePreventedDamage', 'poisonConvertedDamage']);
        } elseif (!$detailsVisible) {
            $visibleSeries = isset($public['attackSeries']['seriesId']) ? $public['attackSeries'] : null;
            $public = publicOnlineAttackProjectionFields($public, [
                'id', 'visibility', 'revealed', 'createdAt', 'mapEvent', 'label',
            ]);
            if ($visibleSeries !== null) $public['attackSeries'] = $visibleSeries;
            $public['characterName'] = substr((string) ($source['mapEvent']['targetName'] ?? 'Cible'), 0, 120);
            $public['formula'] = (string) $appliedDamage;
            $public['total'] = $appliedDamage;
            $public['breakdown'] = $appliedDamage . ' PV perdus';
        }
    }
    if ($phase === 'damage' || $phase === 'roll') {
        if (in_array($source['rollKind'] ?? '', ['damage','custom-damage'], true)) $public['rollKind'] = $source['rollKind'];
        $batchId = onlineNormalizeAttackSeriesId($source['damageBatchId'] ?? null);
        if ($batchId !== null) $public['damageBatchId'] = $batchId;
        $diceCount = $source['damageDiceCount'] ?? null;
        $validCount = is_int($diceCount) && $diceCount >= 2 && $diceCount <= 30000;
        if (($source['summedDamageDice'] ?? false) === true || $validCount) {
            $public['summedDamageDice'] = true;
            if ($validCount && isset($public['formula']) && $public['formula'] === ($source['formula'] ?? null))
                $public['damageDiceCount'] = $diceCount;
        }
    }
    return $public;
}

function publicOnlineAttackResult(array $attack, bool $hitDetailsVisible = false, bool $oppositionDetailsVisible = false): array
{
    $status = (string) ($attack['status'] ?? 'resolved');
    if ($status === 'blocked') $status = 'resolved';
    $public = [
        'id' => $attack['id'] ?? null,
        'requestId' => $attack['requestId'] ?? null,
        'sceneId' => $attack['sceneId'] ?? null,
        'layerId' => onlinePersistedLayerId($attack),
        'sourceTokenId' => $attack['sourceTokenId'] ?? null,
        'sourceName' => $attack['sourceName'] ?? 'Attaquant',
        'targetTokenId' => $attack['targetTokenId'] ?? null,
        'targetName' => $attack['targetName'] ?? 'Cible',
        'attackName' => $attack['attackName'] ?? 'Attaque',
        'damageType' => normalizeOnlineDamageType($attack['damageType'] ?? null),
        ...(!empty($attack['defenseStatId']) ? ['defenseStatId' => $attack['defenseStatId'], 'defenseRollMode' => $attack['defenseRollMode'] ?? 'normal'] : []),
        ...(($attack['attackId']??'')==='ability-mania-elemental-breath' && empty($attack['hit'])
            ? [] : ['hit'=>publicOnlineAttackRoll($attack['hit'] ?? [], $hitDetailsVisible, 'hit')]),
        'status' => $status,
        ...(($attack['validationKind']??'')==='area-gate'&&$status==='pending'?['validationKind'=>'area-gate']:[]),
        ...(!empty($attack['chanceCastCriticalFailure'])?['chanceCastCriticalFailure'=>true]:[]),
        ...($status==='pending' && onlineWantsTotalOpposition($attack['areaGate'] ?? []) ? ['areaGate'=>['oppositionMode'=>'total']] : []),
        'createdAt' => $attack['createdAt'] ?? 0,
    ];
    if (is_array($attack['opposition'] ?? null)) {
        $public['opposition'] = publicOnlineAttackRoll($attack['opposition'], $oppositionDetailsVisible, 'opposition');
    }
    if(isset($attack['thornWallRetaliation']))$public['thornWallRetaliation']=['appliedDamage'=>$attack['thornWallRetaliation']['appliedDamage']];
    if (is_array($attack['reflection'] ?? null)) {
        $public['reflection'] = publicOnlineAttackProjectionFields($attack['reflection'], ['abilityName', 'optionLabel', 'percent', 'appliedDamage']);
    }
    if ($status === 'applied') {
        $public['appliedDamage'] = max(0, onlineResourceNumber($attack['appliedDamage'] ?? 0));
    }
    if (isset($attack['resolvedAt'])) $public['resolvedAt'] = $attack['resolvedAt'];
    if (!empty($attack['echoAttacks'])) $public['echoAttacks'] = array_map(static fn(array $echo): array => publicOnlineAttackResult($echo, $hitDetailsVisible, false), $attack['echoAttacks']);
    return $public;
}

function onlineAppendPlayerAction(PDO $connection, array &$records, array &$pending, array $identity, string $sceneId, array $action, ?array $activityOverride = null): array
{
    if (!isset($records['activity'])) {
        $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    }
    $activity = $activityOverride ?? (is_array($pending['activity']['payload'] ?? null)
        ? $pending['activity']['payload']
        : applicationDomainPayload($records, 'activity'));
    $entries = array_values(array_filter(is_array($activity['playerActions'] ?? null) ? $activity['playerActions'] : [],
        static fn (mixed $entry): bool => is_array($entry) && ($entry['kind'] ?? '') !== 'movement'));
    $originalIds=array_fill_keys(array_column(applicationDomainPayload($records,'activity')['playerActions']??[],'id'),true);
    $groupId='';foreach($entries as $previousEntry)if(!isset($originalIds[$previousEntry['id']])&&!empty($previousEntry['groupId'])){$groupId=$previousEntry['groupId'];break;}
    if($groupId==='')$groupId='group-'.randomToken(16);
    $entry = [
        'id' => 'action-' . randomToken(12),
        'kind' => substr((string) ($action['kind'] ?? 'action'), 0, 40),
        'actorId' => substr((string) ($identity['id'] ?? ''), 0, 128),
        'actorName' => onlineUtf8ByteSlice((string) ($identity['display_name'] ?? 'Joueur'), 120),
        'characterName' => onlineUtf8ByteSlice((string) ($action['characterName'] ?? ''), 120),
        'targetName' => onlineUtf8ByteSlice((string) ($action['targetName'] ?? ''), 120),
        'summary' => onlineUtf8ByteSlice((string) ($action['summary'] ?? 'Action effectuée'), 240),
        'detail' => onlineUtf8ByteSlice((string) ($action['detail'] ?? ''), XAR_PLAYER_ACTION_DETAIL_MAXIMUM_BYTES),
        'sceneId' => substr($sceneId, 0, 80),
        'createdAt' => gmdate('c'),
        'groupId'=>$groupId,
        ...(!empty($action['attackId'])?['attackId'=>substr(preg_replace('/[^A-Za-z0-9_-]/','',(string)$action['attackId']),0,120)]:[]),
    ];
    if (is_array($action['operation'] ?? null)) {
        $entry['operation'] = $action['operation'];
    }
    if (is_array($action['undo'] ?? null)) {
        $entry['undo'] = $action['undo'];
    }
    array_unshift($entries, $entry);
    $activity['playerActions'] = array_slice($entries, 0, XAR_PLAYER_ACTION_MAXIMUM);
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    return $entry;
}

function onlineElementalConditionCharacterToken(PDO $connection,array &$records,array $pending,string $characterId,string $sceneId): ?array
{
    if ($sceneId==='') return null;
    $related=applicationCharacterTokenDomainRecords($connection,$characterId);
    $records=array_replace($records,$related);
    $prefix='token:'.$sceneId.':';
    foreach ($related as $key=>$_) {
        if (!str_starts_with($key,$prefix)) continue;
        $token=$pending[$key]['payload']??applicationDomainPayload($records,$key);
        if (unitUsesCharacterSheet($token) && !onlineManualDeath($token)) return $token;
    }
    return null;
}

function onlineElementalConditionApplication(PDO $db,array &$records,array &$pending,string $sceneId,string $label,
    array $statusTarget,array $unit,?array $token): ?array
{
    if (applicationElementalSavingConditionLabel($label)===null) return null;
    $initiativeKey='initiative:'.$sceneId;
    if ($sceneId!=='' && !isset($records[$initiativeKey]) && !isset($pending[$initiativeKey]))
        $records=array_replace($records,applicationDomainRecords($db,[$initiativeKey]));
    if (!empty(($pending[$initiativeKey]['payload']??applicationDomainPayload($records,$initiativeKey))['active'])) return null;
    $save=applicationElementalConditionSave($statusTarget,$label);
    if ($save===null || $save['rolled']===null) return $save;
    if (!isset($pending['activity']) && !isset($records['activity']))
        $records=array_replace($records,applicationDomainRecords($db,['activity']));
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    applicationRecordElementalConditionSave($activity,$unit,$sceneId,$label,$save,$token);
    queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    return $save;
}

function applyOnlineTokenConditionUpdate(PDO $connection, array &$records, array &$pending, array $identity, string $sceneId, array $arguments, bool $isGm, bool $characterOnly = false, bool $logAction = true): array
{
    $requestedSceneId = $characterOnly ? $sceneId : trim((string) ($arguments['sceneId'] ?? ''));
    if (!$characterOnly && ($requestedSceneId === '' || (!$isGm && $requestedSceneId !== $sceneId)
        || !validApplicationDomainKey('scene:' . $requestedSceneId))) {
        rejectOnlineCommand($connection, 409, 'La scène a changé avant la modification de l’effet.', 'stale_scene');
    }
    if (!is_bool($arguments['active'] ?? null)) rejectOnlineCommand($connection, 400, 'Indiquez si l’effet doit être ajouté ou retiré.', 'invalid_condition_active');
    $rawCondition = $arguments['condition'] ?? null;
    if (!is_string($rawCondition) || preg_match('/^[^\x00]{1,240}$/uD', trim($rawCondition)) !== 1) rejectOnlineCommand($connection, 400, 'Indiquez un effet de 1 à 240 caractères.', 'invalid_condition');
    $condition = normalizeOnlineCondition($rawCondition);
    if ($condition === '') rejectOnlineCommand($connection, 400, 'Choisissez un effet ordinaire de 1 à 240 caractères. Les états de santé sont gérés séparément.', 'invalid_condition');
    $tokenKey = $characterOnly ? '' : onlineTokenDomainKey($requestedSceneId, $arguments['tokenId'] ?? '');
    $records = array_replace($records, applicationDomainRecords($connection, $tokenKey !== '' ? [$tokenKey] : []));
    $token = $tokenKey === '' ? [] : applicationDomainPayload($records, $tokenKey);
    $accountId = (string) ($identity['id'] ?? '');
    $controllerId = $token === [] ? '' : onlineTokenControllerIdFromRecords($connection, $records, $token);
    if (!$characterOnly && ($token === [] || (!$isGm && ($controllerId !== $accountId || ($token['hidden'] ?? false) === true)))) {
        rejectOnlineCommand($connection, 403, 'Vous ne pouvez pas modifier les effets de ce pion.', 'token_forbidden');
    }
    $characterId = $characterOnly ? trim((string) ($arguments['characterId'] ?? '')) :
        (unitUsesCharacterSheet($token) ? trim((string) ($token['characterId'] ?? '')) : '');
    $characterKey = $characterId !== '' ? 'character:' . $characterId : '';
    if ($characterOnly && !validApplicationDomainKey($characterKey)) rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
    if ($characterKey !== '') $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
    $character = $characterKey !== '' ? applicationDomainPayload($records, $characterKey) : [];
    if ($characterOnly && $character === []) rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
    if ($character !== [] && !$isGm && ($character['ownerPlayerId'] ?? null) !== $accountId) {
        rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient plus.', 'character_forbidden');
    }
    $entity = $character !== [] ? $character : $token;
    $conditions = normalizeOnlineConditions($entity['conditions'] ?? null, $entity['condition'] ?? '');
    $key = onlineConditionKey($condition);
    $index = null;
    foreach ($conditions as $candidateIndex => $candidate) if (onlineConditionKey($candidate) === $key) { $index = $candidateIndex; break; }
    $active = $arguments['active'];
    $save=null;
    if ($active && applicationElementalStatusType($condition)!==null) {
        $statusToken=$token?:onlineElementalConditionCharacterToken($connection,$records,$pending,$characterId,$requestedSceneId);
        if ($statusToken!==null && !isset($records['activity']) && !isset($pending['activity']))
            $records=array_replace($records,applicationDomainRecords($connection,['activity']));
        $statusTarget=$statusToken===null?$entity:applicationElementalResistanceTarget($statusToken,
            onlineAttackEnhancementState($connection,$records,$pending,$requestedSceneId),$requestedSceneId,$character);
        if (applicationElementalConditionSuppressed($statusTarget,$condition))
            rejectOnlineCommand($connection,409,'Ce personnage est immunisé contre cet état.','elemental_status_immune');
        if ($index===null) $save=onlineElementalConditionApplication($connection,$records,$pending,$requestedSceneId,$condition,$statusTarget,$entity,$statusToken);
    }
    $changed = $active ? $index === null && empty($save['success']) : $index !== null;
    if ($changed && $active && count($conditions) >= 100) rejectOnlineCommand($connection, 409, 'Ce pion possède déjà 100 effets.', 'condition_capacity_reached');
    if ($changed) {
        if ($active) $conditions[] = $condition;
        else array_splice($conditions, $index, 1);
        $now = (int) floor(microtime(true) * 1000);
        $entity['healthOverride'] = onlineManualDeath($entity) ? 'dead' : null;
        $entity['conditions'] = $conditions;
        $entity['_updatedAt'] = $now;
        if ($character !== []) {
            $character = $entity;
            queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
            $relatedRecords = applicationCharacterTokenDomainRecords($connection, $characterId);
            $records = array_replace($records, $relatedRecords);
            foreach ($relatedRecords as $relatedKey => $record) {
                $related = applicationDomainPayload($records, $relatedKey);
                if (!unitUsesCharacterSheet($related)) continue;
                $related['conditions'] = $conditions;
                $related['condition'] = implode(', ', $conditions);
                $related['healthOverride'] = $entity['healthOverride'];
                $related['_updatedAt'] = $now;
                queueOnlineDomainUpsert($pending, $records, $relatedKey, $related);
                if ($relatedKey === $tokenKey) $token = $related;
                if ($active && $characterOnly && str_starts_with($relatedKey, 'token:' . $requestedSceneId . ':')) onlineGainBleedingCharges($connection, $records, $pending, $requestedSceneId, $related, 0, [$condition]);
            }
        } else {
            $token = $entity;
            $token['condition'] = implode(', ', $conditions);
            queueOnlineDomainUpsert($pending, $records, $tokenKey, $token);
        }
        if ($active && !$characterOnly) onlineGainBleedingCharges($connection, $records, $pending, $requestedSceneId, $token, 0, [$condition]);
        if ($logAction) onlineAppendPlayerAction($connection, $records, $pending, $identity, $requestedSceneId, [
            'kind' => 'condition', 'characterName' => (string) ($entity['name'] ?? $token['name'] ?? 'Pion'),
            'summary' => ($active ? 'Ajoute l’effet ' : 'Retire l’effet ') . $condition,
            'detail' => (string) ($entity['name'] ?? $token['name'] ?? 'Pion'),
        ]);
    }
    return ['tokenId' => (string) ($token['id'] ?? ''), 'characterId' => $character !== [] ? $characterId : '', 'sceneId' => $requestedSceneId, 'conditions' => $conditions, 'condition' => implode(', ', $conditions), 'changed' => $changed,
        ...($save===null?[]:['elementalSave'=>$save])];
}

function onlineAdjustTokenResource(
    PDO $connection,
    array &$records,
    array &$pending,
    array $table,
    array $identity,
    array $arguments,
    bool $isGm,
    string $sceneId,
    ?Closure $publicTokenVisibility = null
): array {
    $result = [];
    $accountId = (string) $identity['id'];
    if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true) {
        rejectOnlineCommand($connection, 423, 'Les ressources sont verrouillées pendant la préparation du MJ.', 'table_locked');
    }
    $requestId = trim((string) ($arguments['requestId'] ?? ''));
    if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
        rejectOnlineCommand($connection, 400, 'Référence de modification invalide.', 'invalid_resource_request');
    }
    if (array_key_exists('impactDamage', $arguments) && !is_bool($arguments['impactDamage'])) {
        rejectOnlineCommand($connection, 400, 'Type de dégâts invalide.', 'invalid_resource_delta');
    }
    $resourceRequestSignature = onlineResourceRequestSignature($table, $arguments, $isGm);
    $resourceSceneId = $isGm ? trim((string) ($arguments['sceneId'] ?? '')) : $sceneId;
    if (!isset($records['activity'])) $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $now = (int) floor(microtime(true) * 1000);
    $resourceReceipts = array_values(array_filter(
        is_array($activity['resourceReceipts'] ?? null) ? $activity['resourceReceipts'] : [],
        static fn (mixed $entry): bool => is_array($entry) && (int) ($entry['expiresAt'] ?? 0) > $now
    ));
    $resourceReceipt = applicationFindResourceReceipt($connection, $resourceReceipts, $requestId, $now);
    if ($resourceReceipt !== null && (string) ($resourceReceipt['accountId'] ?? '') !== $accountId) {
        rejectOnlineCommand($connection, 403, 'Ce reçu de ressource appartient à un autre compte.', 'resource_receipt_forbidden');
    }
    if (is_array($resourceReceipt)) {
        $operation = is_array($resourceReceipt['operation'] ?? null) ? $resourceReceipt['operation'] : [];
        $storedSignature = (string) ($resourceReceipt['requestSignature'] ?? '');
        $sameRequest = $storedSignature !== ''
            ? hash_equals($storedSignature, $resourceRequestSignature)
            : onlineLegacyResourceReceiptMatchesRequest($operation, $table, $arguments, $isGm);
        if (!$sameRequest) {
            rejectOnlineCommand($connection, 409, 'Cette référence désigne une autre modification de ressource.', 'resource_request_mismatch');
        }
        if (($operation['kind'] ?? '') !== 'resource-adjust' || (string) ($operation['requestId'] ?? '') !== $requestId) {
            rejectOnlineCommand($connection, 409, 'Le reçu de ressource est incohérent.', 'resource_receipt_invalid');
        }
        $receiptActions = is_array($activity['playerActions'] ?? null) ? array_values($activity['playerActions']) : [];
        $receiptActionIndex = findEntryIndex($receiptActions, (string) ($resourceReceipt['actionId'] ?? ''));
        $result['token'] = ['id' => $operation['tokenId'] ?? null];
        $result['appliedDelta'] = onlineResourceNumber($operation['appliedDelta'] ?? 0);
        $result['repaired'] = ($operation['repaired'] ?? false) === true;
        $result['current'] = onlineResourceNumber($operation['current'] ?? 0);
        $result['maximum'] = onlineResourceNumber($operation['maximum'] ?? 0);
        $result['deduplicated'] = true;
        $result['action'] = $receiptActionIndex >= 0 ? $receiptActions[$receiptActionIndex] : null;
        if (!$isGm) unset($result['action']['operation']['impactBleeding']);
        if (trim((string) ($operation['formula'] ?? '')) !== '') {
            $result['resourceRoll'] = [
                'formula' => (string) $operation['formula'],
                'total' => (int) ($operation['rollTotal'] ?? 0),
                'breakdown' => (string) ($operation['rollBreakdown'] ?? ''),
            ];
        }
        $rollId = (string) ($operation['rollId'] ?? '');
        if ($rollId !== '') {
            foreach (is_array($activity['rolls'] ?? null) ? $activity['rolls'] : [] as $storedRoll) {
                if (is_array($storedRoll) && ($storedRoll['id'] ?? '') === $rollId) {
                    $result['roll'] = $storedRoll;
                    break;
                }
            }
        }
    } else {
        if (count($resourceReceipts) >= XAR_RESOURCE_RECEIPT_MAXIMUM) {
            rejectOnlineCommand(
                $connection,
                429,
                'Le journal de sécurité des ressources est plein. Réessayez après expiration des anciens reçus.',
                'resource_receipt_capacity_reached'
            );
        }
        $resource = (string) ($arguments['resource'] ?? '');
        $formula = strtolower(str_replace(' ', '', trim((string) ($arguments['formula'] ?? ''))));
        $resourceRoll = null;
        if ($formula !== '') {
            if (!str_contains($formula, 'd') || str_contains($formula, '-') || str_starts_with($formula, '+') || !validOnlineRollFormula($formula)) {
                rejectOnlineCommand($connection, 400, 'Utilisez une formule de dés positive, par exemple 2d6+4.', 'invalid_resource_formula');
            }
            $rolled = onlineRollFormula($formula);
            $direction = is_numeric($arguments['direction'] ?? null) ? (int) $arguments['direction'] : 0;
            if (!in_array($direction, [-1, 1], true) || (int) $rolled['total'] <= 0) {
                rejectOnlineCommand($connection, 400, 'Le jet de ressource doit produire une valeur positive.', 'invalid_resource_roll');
            }
            $requestedDelta = min(1000000000, (int) $rolled['total']) * $direction;
            $resourceRoll = [
                'formula' => substr((string) $rolled['formula'], 0, 100),
                'total' => (int) $rolled['total'],
                'breakdown' => substr((string) $rolled['breakdown'], 0, 500),
                'rawD100' => onlineSelectedRawD100($rolled),
            ];
        } else {
            $requestedDelta = is_numeric($arguments['delta'] ?? null) ? (int) $arguments['delta'] : 0;
        }
        $impactDamage = ($arguments['impactDamage'] ?? false) === true;
        if ($impactDamage && ($resource !== 'hp' || $requestedDelta >= 0)) {
            rejectOnlineCommand($connection, 400, 'Un impact doit retirer des points de vie.', 'invalid_resource_delta');
        }
        $adjustment = applyOnlineTokenResourceAdjustment(
            $connection,
            $records,
            $pending,
            $resourceSceneId,
            $arguments['tokenId'] ?? '',
            $resource,
            $requestedDelta,
            $accountId,
            $isGm,
            $isGm ? (trim((string) ($arguments['characterId'] ?? '')) ?: null) : null,
            $isGm && ($arguments['allowNoopAtLimit'] ?? false) === true,
            $impactDamage
        );
        $impactBleeding = $adjustment['impactBleeding'] ?? null;
        unset($adjustment['impactBleeding']);
        onlineRecordCharacterLuckD100(
            $connection,
            $records,
            $pending,
            $identity,
            $adjustment['characterId'] ?? '',
            $resourceRoll,
            $resource === 'hp' && $requestedDelta < 0
        );
        $resourceDiceRoll = null;
        if ($resource === 'hp' && is_array($resourceRoll)) {
            $sourceKey = onlineTokenDomainKey($resourceSceneId, $arguments['tokenId'] ?? '');
            $sourceToken = $sourceKey !== ''
                ? ($pending[$sourceKey]['payload'] ?? applicationDomainPayload($records, $sourceKey)) : [];
            $characterId = (string) ($adjustment['characterId'] ?? '');
            if ($sourceToken !== [] && $isGm && trim((string) ($arguments['characterId'] ?? '')) !== ''
                && (string) ($sourceToken['characterId'] ?? '') !== $characterId) $sourceToken = [];
            $mapKey = 'map:' . $resourceSceneId;
            if (!isset($records[$mapKey])) $records = array_replace($records, applicationDomainRecords($connection, [$mapKey]));
            $resourceMap = $pending[$mapKey]['payload'] ?? applicationDomainPayload($records, $mapKey);
            $tokenOnMap = $sourceToken !== [] && onlineTokenOnActiveLayer($sourceToken, $resourceMap);
            $character = $characterId !== ''
                ? ($pending['character:' . $characterId]['payload'] ?? applicationDomainPayload($records, 'character:' . $characterId)) : [];
            $publicRoll = $tokenOnMap
                ? (!$isGm || ($publicTokenVisibility ?? onlineGmTokenVisibility($connection, $records, $table, $resourceSceneId))($sourceToken))
                : ($sourceToken === [] && $isGm && $character !== []
                    && trim((string) ($character['ownerPlayerId'] ?? '')) !== ''
                    && $resourceSceneId === onlineActiveSceneId($table)
                    && ($table['tacticalSync']['paused'] ?? false) !== true);
            $applied = abs((int) ($adjustment['appliedDelta'] ?? 0));
            $resourceDiceRoll = onlineRollEntry($identity, $resourceRoll,
                $requestedDelta < 0 ? 'Retrait de PV · ' . $applied . ' PV retirés'
                    : 'Ajout de PV · ' . $applied . ' PV rendus',
                (string) ($adjustment['token']['name'] ?? 'Personnage'));
            if ($isGm) $resourceDiceRoll['rollerRole'] = 'gm';
            if (!$publicRoll) {
                $resourceDiceRoll['visibility'] = 'gm';
                $resourceDiceRoll['revealed'] = false;
            }
            if ($tokenOnMap) {
                $tokenId = (string) ($sourceToken['id'] ?? '');
                $resourceDiceRoll['mapEvent'] = [
                    'kind' => 'roll', 'sceneId' => $resourceSceneId,
                    'layerId' => onlineTokenLayerId($sourceToken, $resourceMap),
                    'tokenId' => $tokenId, 'anchorTokenId' => $tokenId, 'sourceTokenId' => $tokenId,
                    'value' => $resourceRoll['total'],
                    'label' => $requestedDelta < 0 ? 'Retrait de PV' : 'Ajout de PV',
                    'diceAppearance' => onlineDiceAppearance($sourceToken, !$isGm),
                ];
            }
            $activity = $pending['activity']['payload'] ?? $activity;
            $activity['rolls'] = array_slice([$resourceDiceRoll, ...($activity['rolls'] ?? [])], 0, 100);
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        }
        $operation = [
            'kind' => 'resource-adjust',
            'requestId' => $requestId,
            'sceneId' => $resourceSceneId,
            'tokenId' => (string) ($arguments['tokenId'] ?? ''),
            'characterId' => (string) ($adjustment['characterId'] ?? ''),
            'resource' => $resource,
            'appliedDelta' => onlineResourceNumber($adjustment['appliedDelta']),
            'previous' => onlineResourceNumber($adjustment['previous']),
            'current' => onlineResourceNumber($adjustment['current']),
            'maximum' => onlineResourceNumber($adjustment['maximum']),
            'repaired' => ($adjustment['repaired'] ?? false) === true,
        ];
        if (is_array($resourceRoll)) {
            $operation['formula'] = $resourceRoll['formula'];
            $operation['rollTotal'] = $resourceRoll['total'];
            $operation['rollBreakdown'] = $resourceRoll['breakdown'];
        }
        if (is_array($resourceDiceRoll)) $operation['rollId'] = $resourceDiceRoll['id'];
        $delta = onlineResourceNumber($adjustment['appliedDelta']);
        $resourceLabel = $resource === 'mana' ? 'mana' : 'PV';
        $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $resourceSceneId, [
            'kind' => 'resource',
            'characterName' => (string) ($adjustment['token']['name'] ?? 'Token'),
            'summary' => ($delta >= 0 ? 'Soigne / récupère ' : 'Dépense / perd ') . abs($delta) . ' ' . $resourceLabel,
            'detail' => (is_array($resourceRoll) ? $resourceRoll['formula'] . ' → ' . $resourceRoll['total'] . ' · ' : '')
                . 'Nouvelle valeur : ' . $adjustment['current'] . '/' . $adjustment['maximum'],
            'operation' => [...$operation, ...($impactBleeding !== null ? ['impactBleeding'=>$impactBleeding] : [])],
        ]);
        $activity = is_array($pending['activity']['payload'] ?? null)
            ? $pending['activity']['payload']
            : $activity;
        $resourceReceipts[] = [
            'requestId' => $requestId,
            'accountId' => $accountId,
            'actionId' => (string) ($action['id'] ?? ''),
            'requestSignature' => $resourceRequestSignature,
            'expiresAt' => $now + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS,
            'operation' => $operation,
        ];
        $activity['resourceReceipts'] = $resourceReceipts;
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        if ($resource === 'hp' && $delta < 0) {
            $targetKey = onlineTokenDomainKey($resourceSceneId, $arguments['tokenId'] ?? '');
            $target = $pending[$targetKey]['payload'] ?? applicationDomainPayload($records, $targetKey);
            $characterKey = 'character:' . ($adjustment['characterId'] ?? '');
            $character = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
            if ($target !== [] && $character !== []) $target = synchronizeOnlineCharacterToken($target, $character);
            onlineGainBleedingCharges($connection, $records, $pending, $resourceSceneId, $target, abs((float) $delta));
        }
        $result = [...$result, ...$adjustment];
        $result['deduplicated'] = false;
        $result['resourceRoll'] = $resourceRoll;
        if (is_array($resourceDiceRoll)) $result['roll'] = $resourceDiceRoll;
        $result['action'] = $action;
        if (!$isGm) unset($result['action']['operation']['impactBleeding']);
    }
    return $result;
}

function onlineRecoverRest(
    PDO $connection,
    array &$records,
    array &$pending,
    array $table,
    array $identity,
    array $arguments
): array {
    if (!onlineIdentityIsGm($identity)) {
        rejectOnlineCommand($connection, 403, 'La récupération de repos est réservée au MJ.', 'gm_required');
    }
    $sceneId = $arguments['sceneId'] ?? null;
    if (!is_string($sceneId) || $sceneId !== onlineActiveSceneId($table)) {
        rejectOnlineCommand($connection, 409, 'La scène a changé pendant le repos.', 'rest_scene_changed');
    }
    $adjustments = $arguments['adjustments'] ?? null;
    if (!is_array($adjustments) || !array_is_list($adjustments) || $adjustments === [] || count($adjustments) > 80) {
        rejectOnlineCommand($connection, 400, 'Indiquez de 1 à 80 récupérations de repos.', 'invalid_rest_adjustments');
    }

    $plan = [];
    $requests = [];
    $characters = [];
    foreach ($adjustments as $adjustment) {
        if (!is_array($adjustment)) {
            rejectOnlineCommand($connection, 400, 'Récupération de repos invalide.', 'invalid_rest_adjustment');
        }
        $requestId = $adjustment['requestId'] ?? null;
        $characterId = $adjustment['characterId'] ?? null;
        $tokenId = $adjustment['tokenId'] ?? '';
        $resource = $adjustment['resource'] ?? null;
        if (!is_string($requestId) || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1
            || !is_string($characterId) || !validApplicationDomainKey('character:' . $characterId)
            || !is_string($tokenId) || ($tokenId !== '' && onlineTokenDomainKey($sceneId, $tokenId) === '')
            || !in_array($resource, ['hp', 'mana'], true)
            || ($adjustment['allowNoopAtLimit'] ?? null) !== true
            || array_key_exists('impactDamage', $adjustment)) {
            rejectOnlineCommand($connection, 400, 'Récupération de repos invalide.', 'invalid_rest_adjustment');
        }
        if (isset($requests[$requestId]) || isset($characters[$characterId][$resource])) {
            rejectOnlineCommand($connection, 400, 'Une récupération est présente plusieurs fois dans ce repos.', 'duplicate_rest_adjustment');
        }
        $requests[$requestId] = true;
        $characters[$characterId][$resource] = true;
        $formula = $adjustment['formula'] ?? null;
        $delta = $adjustment['delta'] ?? null;
        $direction = $adjustment['direction'] ?? null;
        if (array_key_exists('formula', $adjustment)) {
            if (!is_string($formula) || $direction !== 1 || array_key_exists('delta', $adjustment)) {
                rejectOnlineCommand($connection, 400, 'Indiquez une formule de récupération positive.', 'invalid_rest_adjustment');
            }
            $amount = ['formula' => $formula, 'direction' => 1];
        } else {
            if (!is_int($delta) || $delta < 1 || $delta > 1000000000 || array_key_exists('direction', $adjustment)) {
                rejectOnlineCommand($connection, 400, 'Indiquez une valeur de récupération positive.', 'invalid_rest_adjustment');
            }
            $amount = ['delta' => $delta];
        }
        $plan[] = [
            'sceneId' => $sceneId, 'requestId' => $requestId, 'characterId' => $characterId,
            'tokenId' => $tokenId, 'resource' => $resource, 'allowNoopAtLimit' => true, ...$amount,
        ];
    }
    if (count($characters) > 40) {
        rejectOnlineCommand($connection, 400, 'Le repos peut cibler jusqu’à 40 fiches à la fois.', 'invalid_rest_adjustments');
    }

    $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $publicTokenVisibility = onlineGmTokenVisibility($connection, $records, $table, $sceneId);
    // Keep the working activity (including receipts) available to each adjustment.
    // Normalize it once at the end, as for grouped automatic damage.
    $pending['activity']['payload'] = applicationDomainPayload($records, 'activity');
    $pending['activity']['deferActivityUpsert'] = true;
    $result = ['adjustments' => [], 'rolls' => [], 'deduplicated' => true];
    foreach ($plan as $adjustment) {
        $response = onlineAdjustTokenResource($connection, $records, $pending, $table, $identity, $adjustment,
            true, $sceneId, $publicTokenVisibility);
        $result['adjustments'][] = $response;
        if ($response['deduplicated']) continue;
        $result['deduplicated'] = false;
        if (isset($response['roll'])) $result['rolls'][] = $response['roll'];
    }
    $activity = $pending['activity']['payload'];
    unset($pending['activity']);
    if (!$result['deduplicated']) {
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        $result['discordContent'] = onlineDiscordResultRollContent($result);
    }
    return $result;
}

function applyOnlineTokenResourceAdjustment(
    PDO $connection,
    array &$records,
    array &$pending,
    string $sceneId,
    mixed $tokenId,
    string $resource,
    int|float $requestedDelta,
    string $accountId,
    bool $isGm,
    ?string $characterIdFallback = null,
    bool $allowNoopAtLimit = false,
    bool $impactDamage = false
): array {
    $characterOnlyAdjustment = $isGm && $characterIdFallback !== null && trim($characterIdFallback) !== '';
    if (($sceneId === '' || !validApplicationDomainKey('scene:' . $sceneId)) && !$characterOnlyAdjustment) {
        rejectOnlineCommand($connection, 409, 'Aucune scène de combat active.', 'combat_required');
    }
    $deltaLimit = $allowNoopAtLimit ? 2000000000 : 1000000000;
    $requestedDelta = max(-$deltaLimit, min($deltaLimit, onlineResourceNumber($requestedDelta)));
    if (!in_array($resource, ['hp', 'mana'], true) || $requestedDelta == 0) {
        rejectOnlineCommand($connection, 400, 'Indiquez une ressource et une variation numérique non nulle.', 'invalid_resource_delta');
    }
    $tokenKey = onlineTokenDomainKey($sceneId, $tokenId);
    $records = array_replace($records, applicationDomainRecords($connection, $tokenKey !== '' ? [$tokenKey] : []));
    $token = $tokenKey === '' ? [] : ($pending[$tokenKey]['payload'] ?? applicationDomainPayload($records, $tokenKey));
    $currentCharacterId = $token !== [] && unitUsesCharacterSheet($token)
        ? trim((string) ($token['characterId'] ?? ''))
        : '';
    if ($characterIdFallback !== null) {
        $expectedCharacterId = trim($characterIdFallback);
        if ($expectedCharacterId === '' && $currentCharacterId !== '') {
            rejectOnlineCommand($connection, 409, 'Le pion autonome de cette action est désormais lié à une autre fiche.', 'resource_target_changed');
        }
        if ($expectedCharacterId !== '' && $currentCharacterId !== $expectedCharacterId) $token = [];
    }
    if ($token === [] && (!$isGm || $characterIdFallback === null || trim($characterIdFallback) === '')) {
        rejectOnlineCommand($connection, 404, 'Token introuvable.', 'token_missing');
    }
    $effectiveControllerId = '';
    if ($token !== []) {
        $effectiveControllerId = onlineTokenControllerIdFromRecords($connection, $records, $token);
        if (!$isGm && ($effectiveControllerId !== $accountId || ($token['hidden'] ?? false) === true)) {
            rejectOnlineCommand($connection, 403, 'Vous ne pouvez pas modifier les ressources de ce token.', 'token_forbidden');
        }
    }
    $maximumKey = $resource === 'mana' ? 'maxMana' : 'maxHp';
    $character = null;
    $characterKey = '';
    $affectedLightScenes = $tokenKey !== '' ? [$sceneId => true] : [];
    $characterId = $characterIdFallback !== null ? trim($characterIdFallback) : $currentCharacterId;
    if ($characterId !== '') {
        $characterKey = 'character:' . $characterId;
        if (validApplicationDomainKey($characterKey)) {
            $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
            $candidate = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
            if ($candidate !== []) {
                if (!$isGm && ($candidate['ownerPlayerId'] ?? null) !== $accountId) {
                    rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
                }
                $character = $candidate;
                $resources = is_array($character['resources'] ?? null) ? $character['resources'] : [];
                $token[$resource] = $resources[$resource] ?? ($token[$resource] ?? 0);
                $token[$maximumKey] = $resources[$maximumKey] ?? ($token[$maximumKey] ?? 0);
            }
        }
    }
    if ($characterIdFallback !== null && $characterId !== '' && !is_array($character)) {
        rejectOnlineCommand($connection, 404, 'La fiche originale de cette action n’existe plus.', 'resource_character_missing');
    }
    if ($token === [] && !is_array($character)) {
        rejectOnlineCommand($connection, 404, 'La fiche et le token de cette action n’existent plus.', 'resource_target_missing');
    }
    $maximum = max(0, min(1000000000, onlineResourceNumber($token[$maximumKey] ?? 0)));
    if ($maximum <= 0) {
        rejectOnlineCommand($connection, 409, 'Ce token ne possède pas de maximum pour cette ressource.', 'resource_missing');
    }
    $storedResource = onlineResourceNumber($token[$resource] ?? 0);
    $minimum = $resource === 'hp' ? -1000000000 : 0;
    $previous = max($minimum, min($maximum, $storedResource));
    if ($resource === 'hp' && $requestedDelta < 0 && $impactDamage) {
        $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
        if (applicationHasMixtureDamageImmunity($character ?? $token, $activity, $sceneId)) {
            $requestedDelta = 0;
            $allowNoopAtLimit = true;
        }
    }
    $current = max($minimum, min($maximum, $previous + $requestedDelta));
    $appliedDelta = $current - $previous;
    $resourceRepaired = $storedResource != $previous;
    $resourceChanged = $appliedDelta != 0 || $resourceRepaired;
    if (!$resourceChanged && !$allowNoopAtLimit) {
        rejectOnlineCommand($connection, 409, 'La ressource est déjà à sa limite.', 'resource_limit');
    }
    $now = (int) floor(microtime(true) * 1000);
    $pulse = $appliedDelta != 0 ? [
        'id' => 'resource-' . randomToken(12),
        'resource' => $resource,
        'delta' => $appliedDelta,
        'at' => $now,
    ] : null;
    $impactBleeding = $impactDamage && $resource === 'hp' && $appliedDelta < 0
        ? onlineApplyImpactBleeding($connection, $records, $pending, $sceneId, $token, $character,
            $previous, $current, $maximum, $effectiveControllerId !== '', $pulse['id'])
        : null;
    $targetPulse = $impactBleeding !== null ? [...$pulse, 'impactBleed' => true] : $pulse;
    if ($resourceChanged) {
        $token[$resource] = $current;
        if ($targetPulse !== null) $token['resourcePulse'] = $targetPulse;
        else unset($token['resourcePulse']);
        $token['_updatedAt'] = $now;
    }
    if ($resourceChanged && is_array($character)) {
        $resources = is_array($character['resources'] ?? null) ? $character['resources'] : [];
        $resources[$resource] = $current;
        $character['resources'] = $resources;
    $character['stats'] = applicationCharacterStats($character['stats']??[]);
        $character['_updatedAt'] = $now;
        queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
        $characterTokenRecords = applicationCharacterTokenDomainRecords($connection, $characterId);
        $records = array_replace($records, $characterTokenRecords);
        foreach ($characterTokenRecords as $relatedTokenKey => $record) {
            $relatedToken = $pending[$relatedTokenKey]['payload'] ?? applicationDomainPayload($records, $relatedTokenKey);
            if (!unitUsesCharacterSheet($relatedToken)) continue;
            $relatedToken[$resource] = $current;
            $relatedToken[$maximumKey] = $maximum;
            $relatedToken['_updatedAt'] = $now;
            if ($pulse !== null) $relatedToken['resourcePulse'] = $relatedTokenKey === $tokenKey ? $targetPulse : $pulse;
            else unset($relatedToken['resourcePulse']);
            if ($relatedTokenKey === $tokenKey) $token = $relatedToken;
            queueOnlineDomainUpsert($pending, $records, $relatedTokenKey, $relatedToken);
            $segments = explode(':', (string) $relatedTokenKey, 3);
            if (count($segments) === 3) $affectedLightScenes[$segments[1]] = true;
        }
    } elseif ($resourceChanged && $tokenKey !== '') {
        queueOnlineDomainUpsert($pending, $records, $tokenKey, $token);
    }
    if ($resource === 'hp' && $resourceChanged && $current <= 0) {
        foreach (array_keys($affectedLightScenes) as $affectedSceneId) {
            onlineReconcileCarriedLightsForScene($connection, $records, $pending, (string) $affectedSceneId);
        }
    }
    return [
        'token' => [
            'id' => $token['id'] ?? $tokenId,
            'name' => $token['name'] ?? ($character['name'] ?? 'Token'),
            'hp' => $token['hp'] ?? null,
            'maxHp' => $token['maxHp'] ?? null,
            'mana' => $token['mana'] ?? null,
            'maxMana' => $token['maxMana'] ?? null,
            'resourcePulse' => $targetPulse,
        ],
        'resource' => $resource,
        'characterId' => is_array($character) ? $characterId : '',
        'previous' => $previous,
        'appliedDelta' => $appliedDelta,
        'repaired' => $resourceRepaired,
        ...($impactBleeding !== null ? ['impactBleeding'=>$impactBleeding] : []),
        'current' => $current,
        'maximum' => $maximum,
    ];
}

function onlineAppendAppliedDamageAction(PDO $connection, array &$records, array &$pending, array $identity, array $attack): ?array
{
    $appliedDamage = max(0, onlineResourceNumber($attack['appliedDamage'] ?? 0));
    $healing = max(0, onlineResourceNumber($attack['appliedHealing'] ?? 0));
    if ($appliedDamage <= 0 && $healing <= 0) return null;
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    if (is_array($attack['damageRoll'] ?? null)) {
        $activity = onlineMergeAttackActivityRolls($activity, $attack, applicationDomainPayload($records, 'initiative:' . (string) ($attack['sceneId'] ?? '')));
    } else {
        // Legacy pending attacks did not retain their damage die. Preserve the
        // public HP-loss event without pretending that it is the missing roll.
        $damageEvent = onlineRollEntry($identity, [
            'formula' => (string) $appliedDamage, 'total' => $appliedDamage, 'breakdown' => $appliedDamage . ' PV perdus'
        ], (string) ($attack['targetName'] ?? 'La cible') . ' · PV perdus', (string) ($attack['targetName'] ?? 'La cible'));
        $damageEvent['mapEvent'] = [
            'kind' => 'damage', 'applied' => true, 'value' => $appliedDamage, 'label' => 'PV perdus',
            'targetName' => (string) ($attack['targetName'] ?? 'Cible'),
            'targetTokenId' => $attack['targetTokenId'], 'sourceTokenId' => $attack['sourceTokenId'],
            'anchorTokenId' => $attack['targetTokenId'], 'attackId' => $attack['id'], 'sceneId' => $attack['sceneId'],
            'layerId' => onlineTokenLayerId(['layerId' => $attack['layerId'] ?? 'ground'])
        ];
        $activity['rolls'] = array_slice([$damageEvent, ...($activity['rolls'] ?? [])], 0, 100);
    }
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    $sceneId = (string) ($attack['sceneId'] ?? '');
    return onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
        'kind' => 'resource',
        'characterName' => (string) ($attack['sourceName'] ?? 'Attaquant'),
        'targetName' => (string) ($attack['targetName'] ?? 'Cible'),
        'summary' => (string) ($attack['targetName'] ?? 'La cible') . ($appliedDamage > 0 ? ' perd '.$appliedDamage.' PV' : '')
            . ($healing > 0 ? ' · Corps toxique rend '.$healing.' PV' : ''),
        'detail' => onlineAttackHistoryDetail($attack) . ' · dégâts appliqués après ' . (string) ($attack['attackName'] ?? 'attaque') . ' · '
            . onlineResourceNumber($attack['currentHp'] ?? 0) . '/' . onlineResourceNumber($attack['maximumHp'] ?? 0) . ' PV',
        'operation' => [
            'kind' => 'resource-adjust',
            'requestId' => 'damage-' . (string) ($attack['id'] ?? randomToken(12)),
            'sceneId' => $sceneId,
            'tokenId' => (string) ($attack['targetTokenId'] ?? ''),
            'characterId' => (string) ($attack['characterId'] ?? ''),
            'resource' => 'hp',
            'appliedDelta' => $healing-$appliedDamage,
            'previous' => onlineResourceNumber($attack['previousHp'] ?? 0),
            'current' => onlineResourceNumber($attack['currentHp'] ?? 0),
            'maximum' => onlineResourceNumber($attack['maximumHp'] ?? 0),
            'repaired' => false,
        ],
    ]);
}

function onlineGainBleedingCharges(PDO $connection, array &$records, array &$pending, string $sceneId, array $target, float $hpLost, array $addedConditions = []): void {
    if ($sceneId === '' || ($target['id'] ?? '') === '' || $hpLost <= 0 && $addedConditions === []) return;
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    if (!is_array($activity['abilityExecutions'] ?? null) || $activity['abilityExecutions'] === []) return;
    $eligible = $eligibleOutsideCombat = false;
    foreach ($activity['abilityExecutions'] as $execution) {
        $step = $execution['workflow']['steps'][$execution['currentStepIndex'] ?? -1] ?? null;
        if (($execution['status'] ?? '') === 'active' && ($execution['sceneId'] ?? '') === $sceneId
            && ($step['type'] ?? '') === 'counter' && in_array($step['gainTrigger'] ?? '', ['hp-loss', 'bleeding-hp-loss', 'condition-applied', 'hp-loss-or-condition'], true)) {
            $eligible = true;
            if (!empty($step['activateOutsideCombat']) && empty($execution['combatId'])) {
                $eligibleOutsideCombat = true;
                break;
            }
        }
    }
    if (!$eligible) return;
    $initiativeKey = 'initiative:' . $sceneId;
    if (!isset($pending[$initiativeKey]) && !isset($records[$initiativeKey]))
        $records = array_replace($records, applicationDomainRecords($connection, [$initiativeKey]));
    $initiative = $pending[$initiativeKey]['payload'] ?? applicationDomainPayload($records, $initiativeKey);
    $outsideCombat = ($initiative['active'] ?? false) !== true;
    $combatId = $outsideCombat ? '' : (string) ($initiative['combatId'] ?? '');
    if ($outsideCombat ? !$eligibleOutsideCombat : $combatId === '') return;
    $records = array_replace($records, applicationDomainRecords($connection));
    $map = $pending['map:' . $sceneId]['payload'] ?? applicationDomainPayload($records, 'map:' . $sceneId);
    $layerId = onlineTokenLayerId($target, $map);
    $tokens = [];
    foreach ($records as $key => $_record) {
        if (!str_starts_with($key, 'token:' . $sceneId . ':')) continue;
        $token = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
        if ($token !== []) $tokens[] = $token;
    }
    $next = applicationComplexAbilityGainBleedingCharges($activity['abilityExecutions'], [
        'sceneId' => $sceneId, 'layerId' => $layerId, 'target' => $target, 'tokens' => $tokens,
        'map' => $map, 'hpLost' => $hpLost, 'addedConditions' => $addedConditions, 'combatId' => $combatId, 'outsideCombat' => $outsideCombat,
    ]);
    if ($next !== $activity['abilityExecutions']) {
        $activity['abilityExecutions'] = $next;
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    }
}

function onlineAttackApproachPlan(PDO $connection,array &$records,array &$pending,array $attack,?string $actorId=null,?bool $isGm=null):?array {
    try {
    if(empty($attack['attackApproach']))return null;$actorId??=(string)($attack['accountId']??'');$isGm??=($attack['attackerRole']??'')==='gm';$sceneId=$attack['sceneId'];
    $map=$pending['map:'.$sceneId]['payload']??applicationDomainPayload($records,'map:'.$sceneId);$tokens=onlineSceneTokensForLights($connection,$records,$pending,$sceneId);$byId=array_column($tokens,null,'id');$source=$byId[$attack['sourceTokenId']]??null;$target=$byId[$attack['targetTokenId']]??null;
    if($source===null||$target===null)throw new RuntimeException('Le lanceur ou la cible a quitté la scène.',409);
    $bodyId=$source['mountedOnTokenId']??$source['id'];$body=$byId[$bodyId]??$source;
    if(!$isGm&&!empty($source['mountedOnTokenId'])&&($attack['mountedMovement']??false)===true){$controller=onlineTokenControllerIdFromRecords($connection,$records,$body);$pilot=$controller===''?onlineMountPilot($tokens,$body):null;if($pilot!==null)$controller=onlineTokenControllerIdFromRecords($connection,$records,$pilot);if($controller!==$actorId)throw new RuntimeException('Vous ne pilotez pas cette monture.',403);}
    $state=onlineDeviceState($connection,$records,$pending);$movementGroup=!empty($source['mountedOnTokenId'])&&($attack['mountedMovement']??false)!==true?[$source]:array_values(array_filter($tokens,static fn($token)=>$token['id']===$bodyId||($token['mountedOnTokenId']??'')===$bodyId));
    if (!$isGm) {
        foreach ($movementGroup as $token) {
            $resistanceTarget=null;
            foreach ($state['devices']['timedConditions'] ?? [] as $condition) {
                if ($condition['sceneId'] === $sceneId && !empty($condition['blocksMovement']) && ($condition['remainingTurns'] ?? 0) > 0
                    && ($condition['targetTokenId'] === $token['id'] || unitUsesCharacterSheet($token) && ($condition['targetCharacterId'] ?? '') === $token['characterId'])
                    && !applicationElementalConditionSuppressed($resistanceTarget??=applicationElementalResistanceTarget($token,$state,$sceneId), $condition['label'] ?? null))
                    throw new RuntimeException('Ce personnage est immobilisé jusqu’à la fin de son effet.',423);
            }
        }
    }
    $movementSource=applicationAttackApproachMovementSource($source,[...$map,'tokens'=>$tokens],($attack['mountedMovement']??false)===true);
    if(!empty($attack['targetRangeCells'])&&!applicationAbilityTargetInRange(['rangeCells'=>$attack['targetRangeCells'],...(isset($attack['minimumReach'])?['minimumReach'=>$attack['minimumReach']]:[])],$movementSource,$target,[...$map,'tokens'=>$tokens]))throw new RuntimeException('La cible est hors de portée de la compétence.',409);
    $layer=$body['layerId']??'ground';$level=[...$map,...($map['layers'][$layer]??[]),'tokens'=>$tokens,'activeLayerId'=>$layer];unset($level['layers']);$visibleRecords=array_replace($records,$pending);
    if (!empty($attack['sourceSight'])) {
        $key='character:'.($source['characterId']??'');
        $character=$pending[$key]['payload']??applicationDomainPayload($records,$key);
        $vision=onlineAbilitySourceVisibility($level,$source,$character?:null,$sceneId);
        if (!$vision['token']($target)) throw new RuntimeException('La cible n’est plus visible par le lanceur.',403);
        $level['_chargeVisible']=$vision['point'];
    } else {
        $level['_chargeVisible']=$isGm?static fn()=>true:onlineMapMovementVisibility($connection,$visibleRecords,$level,$actorId,$sceneId,$tokens);
        if(!$isGm&&!onlineMapDirectAttackVisibility($connection,$visibleRecords,$level,$actorId,$sceneId,$tokens)($target))throw new RuntimeException('La cible n’est plus visible.',403);
    }
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    return applicationPlanAttackApproach($attack,$level,$activity['abilityExecutions']??[],$activity['abilityMovementLeases']??[]);
    } catch(RuntimeException $error){rejectOnlineCommand($connection,$error->getCode()>=400&&$error->getCode()<600?(int)$error->getCode():409,$error->getMessage(),'attack_approach_blocked');}
}
function onlineApplyAttackApproach(PDO $connection,array &$records,array &$pending,array $attack):array {
    if(empty($attack['attackApproach'])||isset($attack['approachApplied'])||isset($attack['echoParentId'])||!empty($attack['areaAnchorOnly'])||!in_array($attack['status']??'',['applied','blocked'],true))return $attack;
    $plan=onlineAttackApproachPlan($connection,$records,$pending,$attack);if($plan===null)return $attack;$now=(int)floor(microtime(true)*1000);$leaseId='approach-'.$attack['id'];$expiresAt=$now+applicationCombatAnimationDuration($plan['durationMs'])+1600;
    $attack['approachApplied']=[...$plan,'startedAt'=>$now,...(!empty($plan['moved'])?['leaseId'=>$leaseId,'expiresAt'=>$expiresAt]:[])];if(empty($plan['moved']))return $attack;
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');$activity['abilityMovementLeases']=normalizeAbilityMovementLeases([...array_values(array_filter($activity['abilityMovementLeases']??[],static fn($lease)=>$lease['expiresAt']>$now&&$lease['id']!==$leaseId)),['id'=>$leaseId,'sceneId'=>$attack['sceneId'],'sourceTokenId'=>$attack['sourceTokenId'],'tokenIds'=>array_column($plan['moves'],'tokenId'),'expiresAt'=>$expiresAt]]);queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    $sceneId=$attack['sceneId'];$map=$pending['map:'.$sceneId]['payload']??applicationDomainPayload($records,'map:'.$sceneId);$tokens=onlineSceneTokensForLights($connection,$records,$pending,$sceneId);$source=array_column($tokens,null,'id')[$plan['physicalTokenId']];
    $opportunities=onlineOpportunityRequests($connection,$records,$pending,[...$map,'tokens'=>$tokens],$source,$plan['from'],$plan['to'],$plan['path'],$sceneId);
    if($opportunities!==[]){$store=$pending['devices']['payload']??applicationDomainPayload($records,'devices',dsEmpty());if(count($store['pendingRolls'])+count($opportunities)>1000)throw new RuntimeException('Traitez les réactions en attente.',429);$store['pendingRolls']=[...$store['pendingRolls'],...$opportunities];queueOnlineDomainUpsert($pending,$records,'devices',$store);}
    $trap=onlineDeviceSelectScene(onlineDeviceState($connection,$records,$pending),$sceneId);if(queueItemTrapPassages($trap,$source,$plan['from'],$plan['to'],$plan['path'],static fn($prefix)=>$prefix.'-'.randomToken(16)))queueOnlineDomainUpsert($pending,$records,'items',$trap['items']);
    foreach($plan['moves']as$move){$key=onlineTokenDomainKey($sceneId,$move['tokenId']);$token=$pending[$key]['payload']??applicationDomainPayload($records,$key);if($token!==[]){if(in_array($token['id'],$plan['dismountTokenIds']??[],true))unset($token['mountedOnTokenId'],$token['mountedAt']);queueOnlineDomainUpsert($pending,$records,$key,[...$token,'x'=>$move['to']['x'],'y'=>$move['to']['y'],'_movedAt'=>$now,'_updatedAt'=>$now]);}}
    foreach($plan['moves']as$move){$moved=$pending[onlineTokenDomainKey($sceneId,$move['tokenId'])]['payload']??null;if($moved!==null)onlineContactZoneMovement($connection,$records,$pending,['id'=>$attack['accountId']??'mechanics-authority','display_name'=>$attack['playerName']??'Mechanics','effective_mode'=>'gm','permanent_role'=>'gm'],$sceneId,$moved,$plan['from'],$plan['to'],$plan['path']);}
    return $attack;
}
function onlineApplyThornWallRetaliation(PDO $connection, array &$records, array &$pending, array $attack): array {
    if(empty($attack['thornWallRetaliates'])||isset($attack['thornWallRetaliation'])
        ||!in_array($attack['status']??'',['applied','blocked','missed','defended'],true))return $attack;
    $key=onlineTokenDomainKey($attack['sceneId'],$attack['sourceTokenId']);
    $records=array_replace($records,applicationDomainRecords($connection,[$key]));
    $source=$pending[$key]['payload']??applicationDomainPayload($records,$key);
    $attack['thornWallRetaliation']=['appliedDamage'=>0];
    if(!$source||($source['maxHp']??0)<=0||onlineTokenIsDead($source,onlineTokenControllerIdFromRecords($connection,$records,$source)!==''))return $attack;
    $damageType='physical';
    $result=onlineRollAttackDamage(['damageFormula'=>'1d30+10','damageType'=>$damageType],$source);
    $damage=$result['damage'];$rolled=$result['rolled'];
    $health=$damage['finalDamage']>0?applyOnlineAttackDamage($connection,$records,$pending,$key,$source,$damage['finalDamage'],false,[...$damage,'damageType'=>$damageType]):[];
    $attack['thornWallRetaliation']=['appliedDamage'=>$health['appliedDamage']??0,'rawDamage'=>$damage['rawDamage'],'formula'=>$rolled['formula'],'breakdown'=>$rolled['breakdown']];
    return $attack;
}
function applyOnlineAttackConditions(PDO $connection, array &$records, array &$pending, array $attack): array {
    $attack=onlineApplyThornWallRetaliation($connection,$records,$pending,$attack);
    if(!empty($attack['cast']['spellFieldId']))$attack['spellFieldId']=$attack['cast']['spellFieldId'];
    $attack=onlineApplyAttackApproach($connection,$records,$pending,$attack);
    $attack = onlineStructureContact($connection,$records,$pending,$attack);
    $attack = onlineApplyTerrainBarrier($connection,$records,$pending,$attack);
    $agitationSave = null;
    $attack = onlineDeviceRider($connection, $records, $pending, $attack, $agitationSave);
    $attack = onlineApplyAttackKnockback($connection, $records, $pending, $attack);
    if (($attack['areaAnchorOnly'] ?? false) || ($attack['effectsApplied'] ?? false) || !in_array($attack['status'] ?? '', ['applied', 'blocked'], true)) return $attack;
    $conditions = normalizeOnlineConditions($attack['onHitConditions'] ?? []);
    $key = onlineTokenDomainKey((string) $attack['sceneId'], (string) $attack['targetTokenId']);
    $target = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
    if ($target === []) return $attack;
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    $immunePoison=applicationHasEffectImmunity($target,$activity,(string)$attack['sceneId'],'poison');
    if($immunePoison)$conditions=array_values(array_filter($conditions,static fn($c)=>applicationEffectFamily($c)!=='poison'));
    $owner = applicationAbilityCastingOwner($target);
    $characterKey = $owner['characterId'] !== '' ? 'character:' . $owner['characterId'] : '';
    $character = [];
    if ($characterKey !== '' && ($conditions !== [] || isset($attack['damageOverTime']) || isset($attack['weaponDamageOverTime']))) {
        $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
        $character = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
    }
    $statusTarget = $conditions !== [] || isset($attack['damageOverTime']) || isset($attack['weaponDamageOverTime'])
        ? applicationElementalResistanceTarget($target, onlineAttackEnhancementState($connection,$records,$pending,(string)$attack['sceneId'],$activity), (string)$attack['sceneId'], $character)
        : $target;
    $conditions = applicationUnsuppressedConditions($statusTarget, $conditions);
    $previousConditions = normalizeOnlineConditions($target['conditions'] ?? [], $target['condition'] ?? '');
    $riderLabel=empty($attack['riderApplied'])?null:applicationElementalSavingConditionLabel($attack['conditionRider']['label']??null);
    $criticalLabel=empty($attack['riderApplied'])||($attack['hit']['outcome']['code']??'')!=='critical-success'
        ?null:applicationElementalSavingConditionLabel($attack['conditionRider']['criticalLabel']??null);
    $timedConditions = empty($attack['riderApplied']) ? [] : normalizeOnlineConditions([
        $attack['conditionRider']['label'] ?? '',
        ($attack['hit']['outcome']['code'] ?? '') === 'critical-success' ? ($attack['conditionRider']['criticalLabel'] ?? '') : '',
    ]);
    $avoided=[];
    $conditions=array_values(array_filter($conditions,static function(string $label)use($connection,&$records,&$pending,$attack,$statusTarget,$target,$character,$riderLabel,$criticalLabel,$timedConditions,&$agitationSave,&$avoided):bool {
        $canonical=applicationElementalSavingConditionLabel($label);
        if ($canonical===null) {
            if (applicationAgitationCondition($label) === '') return true;
            $unit = $character ?: $target;
            if (in_array($label, $timedConditions, true) && (applicationAgitationCondition($label) === 'provocation'
                || applicationPassiveAgitationResistance($unit, $label) > 0)) return false;
            $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
            $lastRoll = $activity['rolls'][0]['id'] ?? null;
            $resisted = onlineDeviceAgitationResisted($activity, $unit, $target, (string) $attack['sceneId'], $label, (string) ($attack['sourceTokenId'] ?? ''), $agitationSave);
            if (($activity['rolls'][0]['id'] ?? null) !== $lastRoll) queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            return !$resisted;
        }
        if ($canonical===$riderLabel||$canonical===$criticalLabel) return false;
        return !($avoided[$canonical]??= !empty(onlineElementalConditionApplication($connection,$records,$pending,(string)$attack['sceneId'],
            $label,$statusTarget,$character?:$target,$target)['success']));
    }));
    if ($conditions !== [] && $characterKey !== '') {
        $character['conditions'] = normalizeOnlineConditions([...($character['conditions'] ?? []), ...$conditions]);
        $character['_updatedAt'] = (int) floor(microtime(true) * 1000);
        queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
        $related = applicationCharacterTokenDomainRecords($connection, $owner['characterId']); $records = array_replace($records, $related);
        foreach ($related as $tokenKey => $record) {
            $token = $pending[$tokenKey]['payload'] ?? applicationDomainPayload($records, $tokenKey);
            if (!unitUsesCharacterSheet($token)) continue;
            queueOnlineDomainUpsert($pending, $records, $tokenKey, synchronizeOnlineCharacterToken($token, $character));
        }
        $target = $pending[$key]['payload'] ?? synchronizeOnlineCharacterToken($target, $character);
    } elseif ($conditions !== []) {
        $target['conditions'] = normalizeOnlineConditions([...($target['conditions'] ?? []), ...$conditions]);
        $target['condition'] = implode(', ', $target['conditions']); $target['_updatedAt'] = (int) floor(microtime(true) * 1000);
        queueOnlineDomainUpsert($pending, $records, $key, $target);
    }
    $addedConditions = array_values(array_filter($conditions, static fn(string $label): bool => !in_array(onlineConditionKey($label), array_map('onlineConditionKey', $previousConditions), true)));
    if ((($attack['status'] ?? '') === 'applied' && (float) ($attack['appliedDamage'] ?? 0) > 0) || $addedConditions !== []) {
        if ($characterKey !== '' && $conditions === []) {
            $character = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
            if ($character !== []) $target = synchronizeOnlineCharacterToken($target, $character);
        }
        onlineGainBleedingCharges($connection, $records, $pending, (string) $attack['sceneId'], $target, (float) ($attack['appliedDamage'] ?? 0), $addedConditions);
    }
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $dotEffectState=null;
    foreach ([['damageOverTime','dot-','dotApplied'],['weaponDamageOverTime','weapon-dot-','weaponDotApplied']] as [$field,$prefix,$flag]) {
        $dot=$attack[$field]??null;
        if(!validApplicationDamageOverTime($dot)||!empty($attack[$flag])
            ||applicationElementalPeriodicDamageSuppressed($statusTarget,$dot)
            ||($immunePoison&&applicationEffectFamily($dot)==='poison'))continue;
        $weaponBleeding=$field==='weaponDamageOverTime';
        if($weaponBleeding&&(applicationIsBleedingImmuneObject($target)
            ||onlineTokenIsDead($target,onlineTokenControllerIdFromRecords($connection,$records,$target)!=='')
            ||applicationHasEffectImmunity($target,$activity,(string)$attack['sceneId'],'bleeding')))continue;
        $dots = is_array($activity['damageOverTime'] ?? null) ? $activity['damageOverTime'] : [];
        $dotId = $prefix . (string) ($attack['id'] ?? '');
        if (findEntryIndex($dots, $dotId) < 0) {
            $initiative = $pending['initiative:' . $attack['sceneId']]['payload'] ?? applicationDomainPayload($records, 'initiative:' . $attack['sceneId']);
            $dotEffectState??=onlineDeviceState($connection,$records,$pending);
            $dot['turns']=applicationPassiveEffectTurns($target,$dot['turns'],['family'=>applicationEffectFamily($dot),'harmful'=>true],$dotEffectState);
            if($weaponBleeding&&$dot['turns']<=0)continue;
            $poisonMeta=applicationPeriodicDamageElement($dot)==='poison'&&($attack['attackKind']??'')==='ability'?['sourceAbilityId'=>$attack['attackId']??'']:[];
            if(applicationPeriodicDamageElement($dot)==='poison'){
                $poisonState=[...onlineAttackEnhancementState($connection,$records,$pending,$attack['sceneId'],$activity),'initiative'=>$initiative];
                $allowed=applicationPoisonMayLand($poisonState,$statusTarget,$attack['sceneId'],[...$dot,...$poisonMeta]);
                $activity['rolls']=$poisonState['rolls']??($activity['rolls']??[]);
                $dots=$poisonState['damageOverTime']??$dots;
                if(!$allowed)$dot['turns']=0;
            }
            if($dot['turns']>0)$dots[] = ['id' => $dotId, 'sceneId' => (string) $attack['sceneId'],
                'combatId' => ($initiative['active'] ?? false) === true ? (string) ($initiative['combatId'] ?? '') : '',
                'sourceName' => (string) ($attack['sourceName'] ?? 'Attaquant'),
                'targetTokenId' => (string) $attack['targetTokenId'], 'label' => $dot['label'],
                'formula' => $dot['formula'], 'damageType' => $dot['damageType']==='ignore' && applicationPeriodicDamageElement($dot)==='poison' ? 'poison' : $dot['damageType'], ...$poisonMeta,
                ...applicationOptionalDamageElement($dot), ...(!empty($dot['family'])?['family'=>$dot['family']]:[]),
                'remainingTurns' => $dot['turns'], 'lastTurnSerial' => (int) ($initiative['turnSerial'] ?? 0),
                ...($weaponBleeding?['targetIdentity'=>applicationImpactBleedingTargetIdentity($target),'lastManualTurn'=>(int)($dotEffectState['devices']['manualTurns'][$attack['sceneId']]??0)]:[]),
                ...applicationDotPlacementRound($initiative, $target['id'])];
            $activity['damageOverTime'] = $dots;
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            $attack[$flag] = true;
        }
    }
    $attack['effectsApplied'] = true;
    $sourceId=(string)($attack['sourceTokenId']??'');
    $source=$sourceId!==''?($pending[onlineTokenDomainKey($attack['sceneId'],$sourceId)]['payload']??applicationDomainPayload($records,onlineTokenDomainKey($attack['sceneId'],$sourceId))):[];
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    $effectState=[...onlineAttackEnhancementState($connection,$records,$pending,(string)$attack['sceneId'],$activity),'initiative'=>$pending['initiative:'.$attack['sceneId']]['payload']??applicationDomainPayload($records,'initiative:'.$attack['sceneId']),'devices'=>$pending['devices']['payload']??applicationDomainPayload($records,'devices')];
    $enhancements=applicationActiveAttackEnhancements($source,$effectState,(string)$attack['sceneId']);
    $needsUnits=(bool)array_filter($enhancements,static fn($effect)=>($effect['mode']??'')==='on-hit-effects');
    if($needsUnits)$effectState=onlineDeviceSelectScene(onlineDeviceState($connection,$records,$pending),(string)$attack['sceneId']);
    elseif (empty($effectState['initiative']['active']) && !isset($records['devices']) && !isset($pending['devices'])) {
        foreach ($enhancements as $effect) {
            if (($effect['mode'] ?? '') !== 'on-attack-dot' || !applicationAttackTriggersEnhancement($effect, $attack)) continue;
            $records = array_replace($records, applicationDomainRecords($connection, ['devices']));
            $effectState['devices'] = applicationDomainPayload($records, 'devices');
            break;
        }
    }
    applicationAttackPoisonStacks($effectState,$attack,$source,$target,static fn($p)=>$p.'-'.randomToken(16));
    if($needsUnits){onlineDeviceFlush($effectState,$records,$pending);$activity=$pending['activity']['payload']??$activity;}
    $activity['damageOverTime']=$effectState['damageOverTime']??[];$activity['attackEnhancements']=$effectState['attackEnhancements']??[];
    if(isset($effectState['rolls']))$activity['rolls']=$effectState['rolls'];
    if(!empty($attack['poisonApplications'])){
        $mapKey='map:'.$attack['sceneId'];if(!isset($records[$mapKey]))$records=array_replace($records,applicationDomainRecords($connection,[$mapKey]));
        $visualMap=$pending[$mapKey]['payload']??applicationDomainPayload($records,$mapKey);$visualMap['tokens']=onlineSceneTokensForLights($connection,$records,$pending,(string)$attack['sceneId']);
        foreach(applicationTrustedPoisonImpactVisuals($attack,['map'=>$visualMap,'approved'=>true])as$effect){
            $venom=$effect['spell'];appendApplicationAbilityCueEvent($activity,normalizeApplicationAbilityCompletionCue(['spell'=>$venom]),
                $venom['sceneId'],$venom['layerId'],$attack['sourceTokenId'],$attack['visibility']??'public','cue-effect-'.substr(hash('sha256','hit:'.$effect['key']),0,32));
        }
    }

    queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    if (!empty($attack['drowCoating'])) onlineApplyDrowCoatingHit($connection,$records,$pending,$attack,$target);
    return $attack;
}

function onlineConsumeNextAttackGuard(PDO $connection, array &$records, array &$pending, string $tokenKey, int $damage, bool $attack = true, ?array $damageBasis = null): array
{
    $parts = explode(':', $tokenKey, 3);
    if (count($parts) !== 3 || $damage <= 0) return ['damage' => $damage, 'prevented' => 0, 'percent' => 0];
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $guards = is_array($activity['nextAttackGuards'] ?? null) ? $activity['nextAttackGuards'] : [];
    if ($guards === []) return ['damage' => $damage, 'prevented' => 0, 'percent' => 0];
    $initiative = $pending['initiative:' . $parts[1]]['payload'] ?? applicationDomainPayload($records, 'initiative:' . $parts[1]);
    foreach ($guards as $index => $guard) {
        if (!is_array($guard) || ($guard['sceneId'] ?? '') !== $parts[1]
            || ($guard['targetTokenId'] ?? '') !== $parts[2] || (($guard['lifecycle']??'')!=='status'&&(($initiative['active'] ?? false) !== true
            || ($guard['combatId'] ?? '') !== ($initiative['combatId'] ?? ''))) || (!$attack && ($guard['trigger'] ?? '') !== 'damage')
            || !applicationGuardCoversDamage($guard, $damageBasis)) continue;
        $group = (string) ($guard['stackGroup'] ?? '');
        $indices = [$index]; $percent = max(1, min(100, (int) ($guard['percent'] ?? 0)));
        if ($group !== '') foreach ($guards as $otherIndex => $other) {
            if ($otherIndex === $index || ($other['stackGroup'] ?? '') !== $group
                || ($other['sceneId'] ?? '') !== $parts[1] || ($other['targetTokenId'] ?? '') !== $parts[2]
                || (($other['lifecycle']??'')!=='status'&&($other['combatId'] ?? '') !== ($initiative['combatId'] ?? '')) || (!$attack && ($other['trigger'] ?? '') !== 'damage')
                || !applicationGuardCoversDamage($other, $damageBasis)) continue;
            $percent = min(100, $percent + max(1, (int) ($other['percent'] ?? 0))); $indices[] = $otherIndex;
        }
        $matchedGuards = array_map(static fn(int $i): array => $guards[$i], $indices);
        $mitigated = applicationMitigateGuardedDamage($damage, $matchedGuards, $damageBasis);
        $prevented = $mitigated['prevented'];
        $guards = applicationConsumeGuardIndices($guards,$indices);
        $activity['nextAttackGuards'] = $guards;
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        return ['damage' => $damage - $prevented, 'prevented' => $prevented, 'percent' => $percent,
            'guards' => $matchedGuards];
    }
    return ['damage' => $damage, 'prevented' => 0, 'percent' => 0];
}

function onlineRecordAttackGuard(array $attack, array $health): array
{
    $attack = [...$attack, ...$health];
    if (($health['guardPercent'] ?? 0) <= 0 && ($health['passivePercent']??0)<=0 && empty($health['poisonConvertedDamage'])) return $attack;
    $attack['finalDamage'] = $health['appliedDamage'];
    $attack['damage']['finalDamage'] = $health['appliedDamage'];
    $attack['damage']['preventedDamage'] = (int) ($attack['damage']['preventedDamage'] ?? 0) + $health['guardPreventedDamage'] + ($health['passivePreventedDamage']??0) + ($health['poisonConvertedDamage']??0);
    if (!empty($health['poisonConvertedDamage'])) {
        $attack['damage']['poisonConvertedDamage'] = $health['poisonConvertedDamage'];
        $attack['damage']['appliedHealing'] = $health['appliedHealing'];
    }
    return $attack;
}

function onlineApplyMagicalHealing(PDO $connection, array &$records, array &$pending, string $sceneId, array $target,
    int $amount, string $accountId, bool $environmental = false): array
{
    $target = $pending[onlineTokenDomainKey($sceneId, $target['id'])]['payload'] ?? $target;
    $owner = applicationAbilityCastingOwner($target);
    $characterId = $owner['characterId'];
    $key = 'character:' . $characterId;
    $sheet = $characterId !== '' ? ($pending[$key]['payload'] ?? applicationDomainPayload($records, $key)) : [];
    if (!applicationMagicHealingDamages($sheet ?: $target)) {
        return applyOnlineTokenResourceAdjustment($connection, $records, $pending, $sceneId, $target['id'], 'hp', $amount, $accountId, true, null, true);
    }
    $rules = $sheet !== [] ? synchronizeOnlineCharacterToken($target, $sheet) : $target;
    $state = onlineAttackEnhancementState($connection, $records, $pending, $sceneId);
    $damage = onlineApplyMixtureDamage($connection, $records, $pending, $sceneId, $target, 'magical', $amount, $state, $environmental);
    return [
        'appliedDelta'=>-($damage['appliedDamage'] ?? 0),
        'previous'=>$damage['previousHp'] ?? $rules['hp'] ?? 0,
        'current'=>$damage['currentHp'] ?? $rules['hp'] ?? 0,
        'maximum'=>$damage['maximumHp'] ?? $rules['maxHp'] ?? 0,
        'characterId'=>$characterId,
        'healingInverted'=>true,
        'damageMitigation'=>$damage['damageMitigation'] ?? null,
        ...(isset($damage['manaceptionCredit']) ? ['manaceptionCredit'=>$damage['manaceptionCredit']] : []),
    ];
}

function onlineInvertedHealingRoll(array $roll, array $adjustment, array $target, string $sceneId, ?array $source, bool $public): array
{
    $damage = -$adjustment['appliedDelta'];
    if (!$public) {
        $roll['visibility'] = 'gm';
        $roll['revealed'] = false;
    }
    $roll['label'] .= ' · Soin inversé';
    if ($damage > 0) $roll = onlineDamageRollPresentation($roll);
    if ($adjustment['damageMitigation'] !== null) $roll['damageMitigation'] = $adjustment['damageMitigation'];
    if (isset($adjustment['manaceptionCredit'])) $roll['manaceptionCredit'] = $adjustment['manaceptionCredit'];
    $roll['mapEvent'] = [
        'kind'=>$damage > 0 ? 'damage' : 'roll', 'applied'=>$damage > 0, 'value'=>$damage,
        'label'=>'Soin magique inversé','sceneId'=>$sceneId,'layerId'=>onlineTokenLayerId($target),
        'targetTokenId'=>$target['id'],'anchorTokenId'=>$target['id'],'targetName'=>$target['name'] ?? 'Cible',
        ...($source !== null ? ['sourceTokenId'=>$source['id']] : []),
    ];
    return $roll;
}

function applyOnlineAttackDamage(PDO $connection, array &$records, array &$pending, string $tokenKey, array $token, int $damage, bool $consumeAttackGuard = true, ?array $damageBasis = null, bool $impactDamage = true, ?float $manaDamageRatio = null): array
{
    $token = $pending[$tokenKey]['payload'] ?? $token;
    $character = null;
    $characterKey = '';
    $tokenSegments = explode(':', $tokenKey, 3);
    $affectedLightScenes = count($tokenSegments) === 3 ? [$tokenSegments[1] => true] : [];
    $characterId = trim((string) ($token['characterId'] ?? ''));
    $followsCharacter = unitUsesCharacterSheet($token);
    if ($followsCharacter && $characterId !== '') {
        $characterKey = 'character:' . $characterId;
        if (validApplicationDomainKey($characterKey)) {
            $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
            $candidate = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
            if ($candidate !== []) {
                $character = $candidate;
                $resources = is_array($character['resources'] ?? null) ? $character['resources'] : [];
                $token['hp'] = $resources['hp'] ?? ($token['hp'] ?? 0);
                $token['maxHp'] = $resources['maxHp'] ?? ($token['maxHp'] ?? 0);
            }
        }
    }
    $maximum = max(0, min(1000000000, onlineResourceNumber($token['maxHp'] ?? 0)));
    if ($maximum <= 0) rejectOnlineCommand($connection, 409, 'Cette cible ne possède pas de points de vie.', 'target_health_missing');
    $previous = max(-1000000000, min($maximum, onlineResourceNumber($token['hp'] ?? 0)));
    $controllerId = onlineTokenControllerIdFromRecords($connection, $records, $token);
    if (onlineTokenIsDead($token, $controllerId !== '')) rejectOnlineCommand($connection, 409, 'Cette cible est déjà morte.', 'target_already_defeated');
    $requestedDamage = max(0, min(2000000000, $damage));
    if ($requestedDamage <= 0) rejectOnlineCommand($connection, 409, 'Aucun dégât effectif ne peut être appliqué.', 'attack_damage_not_effective');
    $damageSceneId = $tokenSegments[1] ?? '';
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    if (applicationHasMixtureDamageImmunity($character ?? $token, $activity, $damageSceneId)) {
        return ['previousHp'=>$previous,'currentHp'=>$previous,'maximumHp'=>$maximum,'appliedDamage'=>0,
            'guardPercent'=>0,'guardPreventedDamage'=>0,'invulnerable'=>true];
    }
    $conversion = applicationPoisonHealthSplit($character ?? $token, $requestedDamage, $damageBasis);
    $guard = onlineConsumeNextAttackGuard($connection, $records, $pending, $tokenKey, $conversion['damage'], $consumeAttackGuard, $conversion['basis']);
    $passive=applicationPassiveDamageReduction($character??$token,$guard['damage'],$conversion['basis']??[]);
    $manaceptionCredit = null;
    if (($counterfactual = applicationManaceptionDamageCounterfactual($conversion['damage'], $conversion['basis'])) !== null) {
        $unguarded = applicationMitigateGuardedDamage($counterfactual['finalDamage'], $guard['guards'] ?? [], $counterfactual)['damage'];
        $otherPassives = applicationPassiveDamageReduction($character ?? $token, $unguarded, $counterfactual);
        $absorbed = (int) (min($previous + 1000000000, $otherPassives['damage']) - min($previous + 1000000000, $passive['damage']));
        if ($absorbed > 0) {
            if (!isset($pending['devices']) && !isset($records['devices']))
                $records = array_replace($records, applicationDomainRecords($connection, ['devices']));
            $store = $pending['devices']['payload'] ?? applicationDomainPayload($records, 'devices', dsEmpty());
            $manaceptionCredit = applicationManaceptionCredit($store, $token, $absorbed);
            if ($manaceptionCredit !== null) queueOnlineDomainUpsert($pending, $records, 'devices', $store);
        }
    }
    $afterDamage = max(-1000000000, $previous - $passive['damage']);
    $applied = $previous - $afterDamage;
    $appliedManaDamage = 0;
    if ($manaDamageRatio !== null && $applied > 0) {
        $reserve = $character['resources'] ?? $token;
        $maxMana = max(0, min(1000000000, onlineResourceNumber($reserve['maxMana'] ?? 0)));
        $mana = max(0, min($maxMana, onlineResourceNumber($reserve['mana'] ?? 0)));
        $appliedManaDamage = min($mana, round($applied * $manaDamageRatio * 2) / 2);
        if ($appliedManaDamage > 0) $token['mana'] = $mana - $appliedManaDamage;
    }
    $current = min($maximum, $afterDamage + $conversion['healing']);
    $healed = $current - $afterDamage;
    $delta = $current - $previous;
    $now = (int) floor(microtime(true) * 1000);
    $pulse = ['id' => 'resource-' . randomToken(12), 'resource' => 'hp', 'delta' => $delta, 'at' => $now];
    $bleeding = $impactDamage && onlineApplyImpactBleeding($connection, $records, $pending, $tokenSegments[1] ?? '',
        $token, $character, $previous, $current, $maximum, $controllerId !== '', $pulse['id']);
    $targetPulse = $bleeding ? [...$pulse, 'impactBleed' => true] : $pulse;
    $token['hp'] = $current;
    if ($delta != 0) $token['resourcePulse'] = $targetPulse;
    $token['_updatedAt'] = $now;
    if (is_array($character)) {
        $resources = is_array($character['resources'] ?? null) ? $character['resources'] : [];
        $resources['hp'] = $current;
        if ($appliedManaDamage > 0) $resources['mana'] = $token['mana'];
        $character['resources'] = $resources;
    $character['stats'] = applicationCharacterStats($character['stats']??[]);
        $character['_updatedAt'] = $now;
        queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
        $relatedRecords = applicationCharacterTokenDomainRecords($connection, $characterId);
        $records = array_replace($records, $relatedRecords);
        foreach ($relatedRecords as $relatedTokenKey => $record) {
            $related = $pending[$relatedTokenKey]['payload'] ?? applicationDomainPayload($records, $relatedTokenKey);
            if (!unitUsesCharacterSheet($related)) continue;
            $related['hp'] = $current;
            $related['maxHp'] = $maximum;
            if ($appliedManaDamage > 0) {
                $related['mana'] = $resources['mana'];
                $related['maxMana'] = $maxMana;
            }
            $related['_updatedAt'] = $now;
            if ($delta != 0) $related['resourcePulse'] = $relatedTokenKey === $tokenKey ? $targetPulse : $pulse;
            if ($relatedTokenKey === $tokenKey) $token = $related;
            queueOnlineDomainUpsert($pending, $records, $relatedTokenKey, $related);
            $segments = explode(':', (string) $relatedTokenKey, 3);
            if (count($segments) === 3) $affectedLightScenes[$segments[1]] = true;
        }
    } else {
        queueOnlineDomainUpsert($pending, $records, $tokenKey, $token);
    }
    if ($current <= 0) {
        foreach (array_keys($affectedLightScenes) as $affectedSceneId) {
            onlineReconcileCarriedLightsForScene($connection, $records, $pending, (string) $affectedSceneId);
        }
    }
    return [
        'previousHp' => $previous,
        'currentHp' => $current,
        'maximumHp' => $maximum,
        'appliedDamage' => $applied,
        ...($manaceptionCredit !== null ? ['manaceptionCredit'=>$manaceptionCredit] : []),
        ...($appliedManaDamage > 0 ? ['appliedManaDamage'=>$appliedManaDamage] : []),
        ...($conversion['healing'] > 0 ? ['appliedHealing'=>$healed,'poisonConvertedDamage'=>$conversion['healing']] : []),
        'guardPercent' => $guard['percent'], 'guardPreventedDamage' => $guard['prevented'],
        ...($passive['percent']?['passivePercent'=>$passive['percent'],'passivePreventedDamage'=>$passive['prevented']]:[]),
        'resourcePulse' => $delta != 0 ? $targetPulse : null,
        'characterId' => is_array($character) ? $characterId : '',
    ];
}

function onlineOutcomeResultLabel(mixed $outcome, mixed $fallback = '—'): string
{
    $outcome = is_array($outcome) ? $outcome : [];
    if (($outcome['joker'] ?? false) === true) return 'Joker';
    $value = (string) ($outcome['result'] ?? $outcome['raw'] ?? $fallback);
    $adjustment = (int) ($outcome['resultModifier'] ?? 0);
    if ($adjustment !== 0 && ($outcome['resultModifierApplied'] ?? null) === false) {
        return $value . ' · ajustement ' . ($adjustment > 0 ? '+' : '−') . abs($adjustment) . ' non appliqué';
    }
    if ($adjustment !== 0 || ($outcome['resultCustomized'] ?? false) === true) {
        return $value . ' · personnalisé (dé ' . (string) ($outcome['raw'] ?? '—')
            . ($adjustment < 0 ? ' − ' : ' + ') . abs($adjustment) . ')';
    }
    return $value;
}

function onlineSignedCalculationNumber(mixed $value): string
{
    $number = is_numeric($value) ? (int) $value : 0;
    return ($number > 0 ? '+' : ($number < 0 ? '−' : '')) . abs($number);
}

function onlineD100ModifierSummary(mixed $value): string
{
    $outcome = is_array($value) ? $value : [];
    $parts = [];
    $thresholdModifier = (int) ($outcome['modifier'] ?? 0);
    $resultModifier = (int) ($outcome['resultModifier'] ?? 0);
    if ($thresholdModifier !== 0) {
        $parts[] = ($thresholdModifier > 0 ? 'bonus' : 'malus') . ' de seuil ' . onlineSignedCalculationNumber($thresholdModifier);
    }
    if ($resultModifier !== 0) {
        $parts[] = ($outcome['resultModifierApplied'] ?? null) === false
            ? 'ajustement de résultat ' . onlineSignedCalculationNumber($resultModifier) . ' non appliqué'
            : ($resultModifier < 0 ? 'bonus' : 'malus') . ' de résultat ' . onlineSignedCalculationNumber($resultModifier);
    }
    return implode(' · ', $parts);
}

function onlineD100CalculationDetail(mixed $value, string $label): string
{
    $entry = is_array($value) ? $value : [];
    $outcome = is_array($entry['outcome'] ?? null) ? $entry['outcome'] : [];
    if (($outcome['automatic'] ?? false) === true) return $label . ' : lancement sans jet';
    $roll = onlineAttackRollForPresentation($entry, $label, (string) ($entry['characterName'] ?? 'Personnage'));
    $presentation = applicationRollPresentation($roll);
    $parts = [$presentation['type']];
    foreach ($presentation['calculations'] as $calculation) {
        $parts[] = $calculation['formula'] . ' : ' . $calculation['total']
            . ($calculation['ignored'] ? ' (jet ignoré)' : '');
    }
    $comparison = applicationD100Comparison($outcome);
    if ($comparison !== '') $parts[] = $comparison;
    if ($presentation['outcome'] !== '') $parts[] = $presentation['outcome'];
    if (($outcome['breaksOpposition'] ?? false) === true) $parts[] = 'résultat immédiat · opposition brisée · validation MJ requise';
    return implode(' · ', $parts);
}

function onlineAttackRollForPresentation(array $entry, string $label, string $characterName): array
{
    $roll = [
        'id' => (string) ($entry['rollId'] ?? ''),
        'label' => $label,
        'characterName' => trim($characterName) !== '' ? $characterName : 'Personnage',
        'formula' => trim((string) ($entry['formula'] ?? '')) ?: '1d100',
        'total' => $entry['total'] ?? $entry['outcome']['result'] ?? $entry['raw'] ?? 0,
        'rollMode' => normalizeOnlineRollMode($entry['rollMode'] ?? 'normal'),
        'selectedIndex' => (int) ($entry['selectedIndex'] ?? 0),
        'outcome' => is_array($entry['outcome'] ?? null) ? $entry['outcome'] : [],
    ];
    if (is_array($entry['attempts'] ?? null)) $roll['attempts'] = $entry['attempts'];
    return $roll;
}

function onlineStoredAttackRoll(array $attack, string $phase): ?array
{
    $storedKey = $phase . 'Roll';
    if (is_array($attack[$storedKey] ?? null)) return $attack[$storedKey];
    if ($phase === 'cast' && is_array($attack['cast']['roll'] ?? null)) return $attack['cast']['roll'];
    $entry = is_array($attack[$phase] ?? null) ? $attack[$phase] : [];
    if ($entry === [] || ($entry['skipped'] ?? false) === true || ($entry['cancelled'] ?? false) === true) return null;
    if ($phase === 'damage') return null;
    if (!is_array($entry['outcome'] ?? null) || ($entry['outcome']['automatic'] ?? false) === true) return null;
    if (trim((string) ($entry['rollId'] ?? '')) === '') return null;
    $label = $phase === 'opposition' ? 'Jet OPP' : 'Jet ATK';
    if (trim((string) ($entry['statLabel'] ?? '')) !== '') $label .= ' · ' . (string) $entry['statLabel'];
    $characterName = $phase === 'opposition'
        ? (string) ($entry['defenderName'] ?? $attack['targetName'] ?? 'Défenseur')
        : (string) ($attack['sourceName'] ?? 'Attaquant');
    return [
        ...onlineAttackRollForPresentation($entry, $label, $characterName),
        'breakdown' => (string) ($entry['breakdown'] ?? ''),
        'visibility' => (string) ($entry['visibility'] ?? 'public'),
        'revealed' => ($entry['revealed'] ?? true) === true,
        ...((is_array($entry['diceAppearance'] ?? null)) ? ['diceAppearance' => $entry['diceAppearance']] : []),
        ...((is_array($entry['mapEvent'] ?? null)) ? ['mapEvent' => $entry['mapEvent']] : []),
    ];
}

function onlineAttackRollBundle(array $attack): array
{
    $castRoll = onlineStoredAttackRoll($attack, 'cast');
    $hitRoll = onlineStoredAttackRoll($attack, 'hit');
    $oppositionRoll = onlineStoredAttackRoll($attack, 'opposition');
    $damageRoll = onlineStoredAttackRoll($attack, 'damage');
    if (in_array($attack['status'] ?? '', ['applied', 'blocked', 'defended'], true) && empty($attack['opposition']['skipped'])) {
        $face = static fn(array $roll) => ($roll['outcome']['joker'] ?? false) === true ? 'Joker' : ($roll['outcome']['raw'] ?? $roll['raw'] ?? null);
        $duel = onlineNormalizeAttackDuel([
            'attackFace' => ($attack['hit']['outcome']['automatic'] ?? false) === true ? 'Auto' : $face($attack['hit'] ?? []),
            'defenseFace' => $face($attack['opposition'] ?? []),
            'attackResult' => onlineAppliedAttackD100Result($attack['hit']['outcome'] ?? []),
            'defenseResult' => onlineAppliedAttackD100Result($attack['opposition']['outcome'] ?? []),
            'result' => $attack['status'] === 'defended' ? 'defended' : 'hit',
            'resolvedAt' => $attack['resolvedAt'] ?? null,
        ]);
        if ($duel !== null) {
            if (($attack['status'] ?? '') === 'applied' && is_array($damageRoll['mapEvent'] ?? null)) $damageRoll['mapEvent']['duel'] = $duel;
            elseif (is_array($oppositionRoll['mapEvent'] ?? null)) $oppositionRoll['mapEvent']['duel'] = $duel;
        }
    }
    if (is_array($attack['attackSeries'] ?? null)) {
        $series = [...$attack['attackSeries'], 'target' => $attack['targetName'] ?? '',
            'weapon' => ($attack['attackKind'] ?? '') === 'weapon' ? ($attack['attackName'] ?? '') : ''];
        if ($hitRoll !== null) $hitRoll['attackSeries'] = [...$series, 'phase' => 'hit'];
        if ($oppositionRoll !== null) $oppositionRoll['attackSeries'] = [...$series, 'phase' => 'opposition'];
        if ($damageRoll !== null) $damageRoll['attackSeries'] = [...$series, 'phase' => 'damage'];
    }
    $effectRoll = ($attack['attackKind'] ?? '') === 'ability' ? $damageRoll : null;
    $echoRolls = [];
    foreach ($attack['echoAttacks'] ?? [] as $echo) $echoRolls = [...$echoRolls, ...onlineAttackRollBundle($echo)['rolls']];
    $rolls = applicationUniqueRolls([$castRoll, $hitRoll, $oppositionRoll, $damageRoll, ...$echoRolls]);
    return [
        'roll' => $effectRoll ?? $castRoll ?? $hitRoll ?? $oppositionRoll ?? $damageRoll,
        'castRoll' => $castRoll,
        'hitRoll' => $hitRoll,
        'oppositionRoll' => $oppositionRoll,
        'effectRoll' => $effectRoll,
        'damageRoll' => $damageRoll,
        'rolls' => $rolls,
    ];
}

function onlineAttackResponseRollFields(array $attack, bool $isGm, bool $hitDetailsVisible = false, bool $oppositionDetailsVisible = false): array
{
    $bundle = onlineAttackRollBundle($attack);
    if ($isGm) return $bundle;
    $project = static function (mixed $roll, string $phase, bool $detailsVisible): ?array {
        if (!is_array($roll) || (($roll['visibility'] ?? '') !== 'public' && ($roll['revealed'] ?? false) !== true)) return null;
        return publicOnlineAttackRoll($roll, $detailsVisible, $phase);
    };
    $castRoll = $project($bundle['castRoll'], 'hit', $hitDetailsVisible);
    $hitRoll = $project($bundle['hitRoll'], 'hit', $hitDetailsVisible);
    $oppositionRoll = $project($bundle['oppositionRoll'], 'opposition', $oppositionDetailsVisible);
    $damageRoll = $project($bundle['damageRoll'], 'damage', false);
    $echoRolls = [];
    foreach ($attack['echoAttacks'] ?? [] as $echo) $echoRolls = [...$echoRolls, ...onlineAttackResponseRollFields($echo, false, $hitDetailsVisible)['rolls']];
    $effectRoll = ($attack['attackKind'] ?? '') === 'ability' ? $damageRoll : null;
    return [
        'roll' => $effectRoll ?? $castRoll ?? $hitRoll ?? $oppositionRoll ?? $damageRoll,
        'castRoll' => $castRoll,
        'hitRoll' => $hitRoll,
        'oppositionRoll' => $oppositionRoll,
        'effectRoll' => $effectRoll,
        'damageRoll' => $damageRoll,
        'rolls' => applicationUniqueRolls([$castRoll, $hitRoll, $oppositionRoll, $damageRoll, ...$echoRolls]),
    ];
}

function onlineFinalizeAttackDamageRoll(array $attack): array
{
    if (!is_array($attack['damageRoll'] ?? null)) return $attack;
    $damageRoll = $attack['damageRoll'];
    $deviceRoll = $attack['deviceDamagePresentation'] ?? [];
    if ($deviceRoll !== []) $damageRoll = [...$damageRoll,...array_intersect_key($deviceRoll,array_flip(['formula','total','breakdown']))];
    $damageRoll = onlineDamageRollPresentation($damageRoll,$attack['sharedDamageBatchId'] ?? $deviceRoll['id'] ?? null);
    if (is_array($attack['damage'] ?? null)) {
        $defenses = array_filter(publicOnlineAttackProjectionFields($attack,
            ['guardPreventedDamage','passivePreventedDamage','poisonConvertedDamage']), static fn(mixed $amount): bool =>
            (is_int($amount) || is_float($amount)) && $amount > 0);
        $damageRoll['damageMitigation'] = [
            'rawDamage' => max(0, (int) ($attack['damage']['rawDamage'] ?? 0)),
            'armorPercent' => min(100, (int) ($attack['damage']['armorPercent'] ?? 0)),
            'preventedDamage' => (int) ($attack['damage']['preventedDamage'] ?? 0),
            'finalDamage' => max(0, (int) ($attack['damage']['finalDamage'] ?? 0)),
            ...array_intersect_key($attack['damage'], array_fill_keys(['damageElement','elementalResistancePercent','elementalPreventedDamage','poisonHealing','appliedHealing'], true)),
            ...$defenses,
        ];
        if (is_array($damageRoll['damageStrikes'] ?? null)) {
            foreach ($damageRoll['damageStrikes'] as $index => $strike) {
                $summary = $attack['damage']['strikes'][$index] ?? null;
                if (is_array($strike) && is_array($summary)) {
                    $damageRoll['damageStrikes'][$index] = [...$strike, ...publicOnlineAttackProjectionFields($summary,
                        ['rawDamage','finalDamage','preventedDamage','armorPercent','elementalPreventedDamage'])];
                }
            }
        }
    }
    $appliedDamage = max(0, onlineResourceNumber($attack['appliedDamage'] ?? 0));
    $applied = ($attack['status'] ?? '') === 'applied' && $appliedDamage > 0;
    $healed = max(0, onlineResourceNumber($attack['appliedHealing'] ?? 0));
    $damageRoll['rollerRole'] = ($attack['attackerRole'] ?? 'player') === 'gm' ? 'gm' : 'player';
    $public = ($applied || $healed>0) && ($attack['visibility'] ?? 'public') !== 'gm';
    $damageRoll['visibility'] = $public ? 'public' : 'gm';
    $damageRoll['revealed'] = $public;
    if ($applied || $healed>0) {
        $damageRoll['characterName'] = substr((string) ($attack['targetName'] ?? 'Cible'), 0, 120);
        $damageRoll['mapEvent'] = [
            'kind' => $applied ? 'damage' : 'roll', 'applied' => $applied,
            'value' => $applied ? $appliedDamage : $healed, 'label' => $applied ? 'PV perdus' : 'Corps toxique',
            'targetName' => (string) ($attack['targetName'] ?? 'Cible'),
            'targetTokenId' => (string) ($attack['targetTokenId'] ?? ''),
            'sourceTokenId' => (string) ($attack['sourceTokenId'] ?? ''),
            'anchorTokenId' => (string) ($attack['targetTokenId'] ?? ''),
            'attackId' => (string) ($attack['id'] ?? ''),
            'sceneId' => (string) ($attack['sceneId'] ?? ''),
            'layerId' => onlineTokenLayerId(['layerId' => $attack['layerId'] ?? 'ground']),
        ];
    } else {
        unset($damageRoll['mapEvent']);
    }
    $attack['damageRoll'] = $damageRoll;
    if (is_array($attack['damage'] ?? null)) {
        $storedAttempts = is_array($attack['damage']['attempts'] ?? null) ? $attack['damage']['attempts'] : [];
        $publicAttempts = is_array($damageRoll['attempts'] ?? null) ? $damageRoll['attempts'] : [];
        $attack['damage']['rollId'] = (string) ($damageRoll['id'] ?? '');
        $attack['damage']['total'] = $damageRoll['total'] ?? 0;
        $attack['damage']['rollMode'] = normalizeOnlineRollMode($damageRoll['rollMode'] ?? 'normal');
        $attack['damage']['selectedIndex'] = (int) ($damageRoll['selectedIndex'] ?? 0);
        // Le jet public normal n'expose volontairement aucune tentative, mais le
        // reçu MJ conserve son calcul interne unique pour le détail d'historique.
        $attack['damage']['attempts'] = $publicAttempts !== [] ? $publicAttempts : $storedAttempts;
    }
    return $attack;
}

function onlineDamageRollPresentation(array $roll, ?string $batchId = null): array
{
    $formulas = isset($roll['damageStrikes']) ? array_column($roll['damageStrikes'],'formula') : [$roll['formula'] ?? ''];
    $diceCount = array_sum(array_map('effectFormulaDiceCount',$formulas));
    if ($diceCount > 1) {
        $roll['damageDiceCount'] = $diceCount;
        $roll['summedDamageDice'] = true;
    }
    if ($batchId !== null) $roll['damageBatchId'] = $batchId;
    return $roll;
}

function onlineMergeAttackActivityRolls(array $activity, array $attack, array $initiative = []): array
{
    $activity['abilityExecutions'] = applicationComplexAbilityUpdateAttackResult($activity['abilityExecutions'] ?? [], $attack);
    if(array_key_exists('active',$initiative)) applicationSettleChainFailureTimers($activity,(string)($attack['sceneId']??''),$initiative);
    $attackRolls = onlineAttackRollBundle($attack)['rolls'];
    if ($attackRolls === []) return $activity;
    $identifiers = [];
    foreach ($attackRolls as $roll) {
        $id = trim((string) ($roll['id'] ?? ''));
        if ($id !== '') $identifiers[$id] = true;
    }
    $existing = array_values(array_filter(
        is_array($activity['rolls'] ?? null) ? $activity['rolls'] : [],
        static fn (mixed $roll): bool => !is_array($roll)
            || trim((string) ($roll['id'] ?? '')) === ''
            || !isset($identifiers[(string) $roll['id']])
    ));
    $activity['rolls'] = array_slice(applicationUniqueRolls([...$attackRolls, ...$existing]), 0, 100);
    return $activity;
}

function onlineDamageComponentDetail(array $component, string $fallbackType = 'physical'): string
{
    $labels = ['physical' => 'physique', 'magical' => 'magique', 'ignore' => 'sans armure', 'fire'=>'feu', 'ice'=>'glace', 'poison'=>'poison', 'bleeding'=>'saignement'];
    $type = normalizeOnlineDamageType($component['type'] ?? $fallbackType);
    $element = applicationDamageElement($component['damageElement'] ?? null);
    $formula = onlineUtf8ByteSlice((string) ($component['formula'] ?? 'jet'), 100);
    $breakdown = onlineUtf8ByteSlice((string) ($component['breakdown'] ?? ''), 180);
    $elemental = (int) ($component['elementalPreventedDamage'] ?? 0);
    $armorPrevention = (int) ($component['preventedDamage'] ?? 0) - $elemental;
    return ($labels[$type] ?? 'physique') . ' ' . $formula . ($breakdown !== '' ? ' [' . $breakdown . ']' : '')
        . ' = ' . max(0, (int) ($component['rawDamage'] ?? 0))
        . ' · armure ' . (int) ($component['armorPercent'] ?? 0) . ' % : ' . ($armorPrevention < 0 ? '+' . abs($armorPrevention) : '−' . $armorPrevention)
        . ($element === null ? '' : ' · résistance ' . $labels[$element] . ' ' . (int) ($component['elementalResistancePercent'] ?? 0)
            . ' % : ' . ($elemental < 0 ? '+' . abs($elemental) : '−' . $elemental))
        . ' · final ' . max(0, (int) ($component['finalDamage'] ?? 0));
}

function onlineDamageCalculationDetail(mixed $value, string $damageType = 'physical'): string
{
    $damage = is_array($value) ? $value : [];
    $rollDetail = '';
    if (is_numeric($damage['total'] ?? $damage['rawDamage'] ?? null)) {
        $presentation = applicationRollPresentation([
            'label' => 'Jet DMG',
            'formula' => (string) ($damage['formula'] ?? 'Jet'),
            'total' => $damage['total'] ?? $damage['rawDamage'],
            'rollMode' => $damage['rollMode'] ?? 'normal',
            'selectedIndex' => $damage['selectedIndex'] ?? 0,
            'attempts' => $damage['attempts'] ?? [],
        ]);
        $calculations = [];
        foreach ($presentation['calculations'] as $calculation) {
            $calculations[] = $calculation['formula'] . ' : ' . $calculation['total']
                . ($calculation['ignored'] ? ' (jet ignoré)' : '');
        }
        $rollDetail = $presentation['type'] . ' · ' . implode(' · ', $calculations);
    }
    $components = array_values(array_filter(is_array($damage['components'] ?? null) ? array_slice($damage['components'], 0, 12) : [], 'is_array'));
    if ($components !== []) {
        $details = array_map(static fn (array $component): string => onlineDamageComponentDetail($component, $damageType), $components);
        return ($rollDetail !== '' ? $rollDetail . ' · ' : 'Jet DMG ') . implode(' | ', $details)
            . ' · total brut ' . max(0, (int) ($damage['rawDamage'] ?? 0))
            . ((int) ($damage['preventedDamage'] ?? 0) < 0 ? ' · amplifié +' . abs((int) $damage['preventedDamage']) : ' · absorbé ' . max(0, (int) ($damage['preventedDamage'] ?? 0)))
            . ' · final ' . max(0, (int) ($damage['finalDamage'] ?? 0));
    }
    if (!is_numeric($damage['rawDamage'] ?? null)) return '';
    return ($rollDetail !== '' ? $rollDetail . ' · ' : 'Jet DMG ')
        . onlineDamageComponentDetail([...$damage, 'type' => $damageType], $damageType);
}

function onlineAttackHistoryDetail(array $attack, bool $includeOpposition = true): string
{
    $parts = [];
    if (is_array($attack['hit'] ?? null)) {
        $hitLabel = 'Jet ATK';
        if (trim((string) ($attack['hit']['statLabel'] ?? '')) !== '') $hitLabel .= ' · ' . (string) $attack['hit']['statLabel'];
        $parts[] = onlineD100CalculationDetail($attack['hit'], $hitLabel);
    }
    if ($includeOpposition && is_array($attack['opposition']['outcome'] ?? null)) {
        $oppositionLabel = 'Jet OPP';
        if (trim((string) ($attack['opposition']['statLabel'] ?? '')) !== '') $oppositionLabel .= ' · ' . (string) $attack['opposition']['statLabel'];
        $parts[] = onlineD100CalculationDetail($attack['opposition'], $oppositionLabel);
    }
    $damage = onlineDamageCalculationDetail($attack['damage'] ?? null, normalizeOnlineDamageType($attack['damageType'] ?? null));
    if ($damage !== '') $parts[] = $damage;
    if (isset($attack['thornWallRetaliation'])) $parts[] = 'Ronces en retour : ' . $attack['thornWallRetaliation']['appliedDamage'] . ' PV';
    return onlineUtf8ByteSlice(implode(' · ', array_filter($parts)), XAR_PLAYER_ACTION_DETAIL_MAXIMUM_BYTES);
}

function onlineAttackDiscordModifierSummary(array $attack): string
{
    $parts = [];
    $hit = onlineD100ModifierSummary($attack['hit']['outcome'] ?? null);
    $opposition = onlineD100ModifierSummary($attack['opposition']['outcome'] ?? null);
    $damageModifier = (int) ($attack['damageModifier'] ?? 0);
    if ($hit !== '') $parts[] = 'ATK : ' . $hit;
    if ($opposition !== '') $parts[] = 'OPP : ' . $opposition;
    if ($damageModifier !== 0) $parts[] = ($damageModifier > 0 ? 'bonus' : 'malus') . ' de dégâts ' . onlineSignedCalculationNumber($damageModifier);
    return implode(' · ', $parts);
}

function onlineAttackDiscordContent(array $attack): string
{
    if (($attack['visibility'] ?? 'public') === 'gm') return '';
    $hit = is_array($attack['hit'] ?? null) ? $attack['hit'] : [];
    $outcome = is_array($hit['outcome'] ?? null) ? $hit['outcome'] : [];
    $content = ($attack['areaAnchorOnly'] ?? false)
        ? '**' . safeOnlineDiscordLabel($attack['sourceName'] ?? 'Lanceur') . ' lance '
            . safeOnlineDiscordLabel($attack['attackName'] ?? 'Capacité') . (isset($attack['targetPoint']) ? ' au sol**' : ' autour de lui**')
        : '**' . safeOnlineDiscordLabel($attack['sourceName'] ?? 'Attaquant')
            . ' attaque ' . safeOnlineDiscordLabel($attack['targetName'] ?? 'Cible') . ' avec ' . safeOnlineDiscordLabel($attack['attackName'] ?? 'Attaque') . '**';
    if (($outcome['automatic'] ?? false) === true) {
        $content .= "\n\n**" . safeOnlineDiscordLabel($attack['sourceName'] ?? 'Attaquant') . "**\nJet ATK\nLancement sans jet";
    } else {
        $hitLabel = 'Jet ATK' . (trim((string) ($hit['statLabel'] ?? '')) !== '' ? ' · ' . (string) $hit['statLabel'] : '');
        $content .= "\n\n" . onlineDiscordRollContent(onlineAttackRollForPresentation($hit, $hitLabel, (string) ($attack['sourceName'] ?? 'Attaquant')));
    }
    if (is_array($attack['opposition']['outcome'] ?? null)) {
        $opposition = $attack['opposition'];
        $oppositionLabel = 'Jet OPP' . (trim((string) ($opposition['statLabel'] ?? '')) !== '' ? ' · ' . (string) $opposition['statLabel'] : '');
        $content .= "\n\n" . onlineDiscordRollContent(onlineAttackRollForPresentation($opposition, $oppositionLabel, (string) ($opposition['defenderName'] ?? $attack['targetName'] ?? 'Défenseur')));
    }
    $modifiers = onlineAttackDiscordModifierSummary($attack);
    if ($modifiers !== '') $content .= "\n" . 'Modificateurs · ' . $modifiers;
    if (($attack['status'] ?? '') === 'defended') {
        $content .= "\n" . 'Attaque parée ou esquivée';
        if (is_array($attack['reflection'] ?? null)) {
            $content .= "\n" . safeOnlineDiscordLabel($attack['reflection']['abilityName'] ?? 'Renvoi')
                . ' · ' . safeOnlineDiscordLabel($attack['reflection']['optionLabel'] ?? 'Défense')
                . ' · ' . max(0, (int) ($attack['reflection']['appliedDamage'] ?? 0)) . ' PV renvoyés';
        }
    } elseif (($attack['status'] ?? '') === 'applied' && onlineResourceNumber($attack['appliedDamage'] ?? 0) > 0) {
        $content .= "\n" . 'Jet DMG **' . max(0, onlineResourceNumber($attack['appliedDamage'])) . '** — PV perdus';
    } elseif (in_array($attack['status'] ?? '', ['blocked', 'missed'], true) && !($attack['areaAnchorOnly'] ?? false)) {
        $content .= "\n" . 'Aucun PV perdu';
    }
    return substr($content, 0, 1900);
}

function onlineCompactComplexResult(array $execution, array $receipts): ?string
{
    if (($execution['status'] ?? '') !== 'completed') return null;
    $byRequest = [];
    foreach ($receipts as $receipt) if (is_array($receipt['attack'] ?? null)
        && ($receipt['attack']['complexExecutionId'] ?? '') === ($execution['id'] ?? '')) {
        $byRequest[(string) ($receipt['requestId'] ?? '')] = $receipt['attack'];
    }
    $lines = ['**' . safeOnlineDiscordLabel($execution['sourceName'] ?? 'Personnage') . ' · '
        . safeOnlineDiscordLabel($execution['abilityName'] ?? 'Compétence') . '**'];
    $damages = [];
    $number = 0;
    foreach ($execution['workflow']['steps'] ?? [] as $step) {
        $state = $execution['stepStates'][$step['id'] ?? ''] ?? [];
        if (($step['type'] ?? '') === 'attack-chain') {
            foreach ($state['rolls'] ?? [] as $index => $gate) {
                $lines[] = 'Jet préalable ' . ($index + 1) . ' : ' . (int) ($gate['total'] ?? 0)
                    . ' ' . (($gate['success'] ?? false) ? 'réussi' : 'raté');
            }
            $strikes = $state['attacks'] ?? [];
        } elseif (($step['type'] ?? '') === 'allocated-attacks') {
            $strikes = [];
            $byTarget = [];
            foreach ($state['targets'] ?? [] as $target) {
                $byTarget[$target['tokenId']] = $target;
            }
            $plan = $execution['stepStates'][$step['sourceStepId'] ?? '']['attackPlan'] ?? [];
            if (is_array($plan) && $plan !== []) {
                $indexes = [];
                foreach ($plan as $planned) {
                    $tokenId = (string) ($planned['tokenId'] ?? '');
                    $index = $indexes[$tokenId] ?? 0;
                    $strike = $byTarget[$tokenId]['attacks'][$index] ?? null;
                    if (!is_array($strike)) return null;
                    $strikes[] = $strike;
                    $indexes[$tokenId] = $index + 1;
                }
            } else foreach ($state['targets'] ?? [] as $target) foreach ($target['attacks'] ?? [] as $strike) $strikes[] = $strike;
        } else continue;
        $seenAwareness = [];
        foreach ($strikes as $strike) {
            $attack = $byRequest[(string) ($strike['requestId'] ?? '')] ?? null;
            if (!is_array($attack) || in_array($attack['status'] ?? '', ['pending', 'awaiting-opposition'], true)) return null;
            if (($attack['visibility'] ?? 'public') === 'gm') return '';
            $number++;
            $targetId = (string) ($attack['targetTokenId'] ?? '');
            $parts = [];
            if (($step['type'] ?? '') === 'allocated-attacks' && !isset($seenAwareness[$targetId])) {
                $seenAwareness[$targetId] = true;
                foreach ($byTarget[$targetId]['awarenessRolls'] ?? [] as $awareness) {
                    $parts[] = 'VIG ' . (int) ($awareness['total'] ?? 0) . ' ' . (($awareness['success'] ?? false) ? 'réussie' : 'ratée');
                }
            }
            $hit = $attack['hit'] ?? [];
            $parts[] = 'ATK ' . (int) ($hit['raw'] ?? $hit['total'] ?? 0) . ' '
                . (($hit['outcome']['success'] ?? false) ? 'réussie' : 'ratée');
            if (is_array($attack['opposition']['outcome'] ?? null)) {
                $opposition = $attack['opposition'];
                $parts[] = 'OPP ' . (int) ($opposition['raw'] ?? $opposition['total'] ?? 0) . ' '
                    . (($opposition['outcome']['success'] ?? false) ? 'réussie' : 'ratée');
            }
            $targetName = safeOnlineDiscordLabel($attack['targetName'] ?? 'Cible');
            $lines[] = $number . '. ' . $targetName . ' : ' . implode(' · ', $parts);
            $damage = max(0, (int) ($attack['appliedDamage'] ?? 0));
            if ($damage > 0) $damages[] = $targetName . ' −' . $damage . ' PV';
        }
    }
    if ($number === 0 && count($lines) === 1) return null;
    $lines[] = 'Dégâts : ' . ($damages === [] ? '0 PV' : implode(' · ', $damages));
    return substr(implode("\n", $lines), 0, 1900);
}

function synchronizeOnlineCharacterToken(array $token, array $character, ?array $map = null): array
{
    if(!unitUsesCharacterSheet($token)&&empty($token['linkedTokenId']))return $token;
    $updatedAt = (int) ($character['_updatedAt'] ?? floor(microtime(true) * 1000));
    $token['controllerPlayerId'] = $character['ownerPlayerId'] ?? null;
    $linkedId = (string) ($token['linkedTokenId'] ?? '');
    if ($linkedId !== '') {
        $linked = null;
        foreach (is_array($character['linkedTokens'] ?? null) ? $character['linkedTokens'] : [] as $entry) {
            if (is_array($entry) && (string) ($entry['id'] ?? '') === $linkedId) {
                $linked = $entry;
                break;
            }
        }
        if ($linked === null) {
            return $token;
        }
        $linkedCategory=applicationUnitSizeCategory($linked);
        $previousCategory=$token['sizeCategory']??null;
        foreach (['name', 'color', 'image', 'size', 'visionDistance', 'darkVision', 'elementalResistances'] as $key) {
            if (array_key_exists($key, $linked)) {
                if ($key === 'size' && applicationUnitSizeCategoryValid($previousCategory) && $linkedCategory!=='custom') continue;
                if ($key === 'size' && is_numeric($linked[$key])) $token = applicationResizeCosmeticForm($token, $linked[$key] + 0);
                else $token[$key] = $key==='image'?applicationTacticalImage($token,$linked[$key]):$linked[$key];
            }
        }
        if (applicationUnitSizeCategoryValid($previousCategory)) {
            if ($linkedCategory === 'custom') $token['sizeCategory'] = $linkedCategory;
            elseif ($linkedCategory !== $previousCategory && $map !== null) {
                $token['sizeCategory'] = $linkedCategory;
                $token = applicationScaleUnitForMap($token, $map, $token['layerId'] ?? null);
            }
        }
        $token['controllerPlayerId'] = $character['ownerPlayerId'] ?? null;
        $token['_updatedAt'] = $updatedAt;
        return $token;
    }
    if (($token['followCharacter'] ?? true) === false) {
        return $token;
    }
    if(unitUsesCharacterSheet($token))$token['friendlyFire']=($character['friendlyFire']??false)===true;
    if (unitUsesCharacterSheet($token)) $token['specialSuccessStock'] = normalizeSpecialSuccessStock($character['specialSuccessStock'] ?? 0);
    if (unitUsesCharacterSheet($token) && (isset($token['prayerCharges']) || isset($character['prayerCharges']))) {
        $token = preserveApplicationPrayerCharges($token, $character);
    }
    if(array_key_exists('honorificTitles',$character)||array_key_exists('honorificTitle',$token))$token['honorificTitle']=applicationDisplayedHonorificTitle($character);
    if(array_key_exists('fortune',$character)||array_key_exists('fortune',$token))$token['fortune']=normalizeApplicationFortune($character['fortune']);
    if (array_key_exists('passiveAbilities', $character)) $token['passiveAbilities'] = applicationPassiveAbilities($character['passiveAbilities']);
    else unset($token['passiveAbilities']);
    $token['healthOverride'] = onlineManualDeath($character) ? 'dead' : null;
    $token['conditions'] = normalizeOnlineConditions($character['conditions'] ?? []);
    $token['condition'] = implode(', ', $token['conditions']);
    if (isset($character['conditionImmunities']) || isset($token['conditionImmunities']))
        $token['conditionImmunities'] = normalizeOnlineConditions($character['conditionImmunities'] ?? []);
    if (trim((string) ($character['name'] ?? '')) !== '') {
        $token['name'] = (string) $character['name'];
    }
    if (trim((string) ($character['color'] ?? '')) !== '') {
        $token['color'] = (string) $character['color'];
    }
    if (array_key_exists('portrait', $character)) {
        $token['image'] = applicationTacticalImage($token,$character['portrait']);
    }
    $resources = is_array($character['resources'] ?? null) ? $character['resources'] : [];
    foreach (['hp', 'maxHp', 'mana', 'maxMana'] as $key) {
        if (is_numeric($resources[$key] ?? null)) {
            $token[$key] = (float) $resources[$key];
        }
    }
    $physicalArmor = normalizeOnlineArmorProfile($character['armorCategory'] ?? null, $character['armor'] ?? 0);
    $magicalArmor = normalizeOnlineMagicResistance($character['magicArmor'] ?? 0);
    $token['armorCategory'] = $physicalArmor['category'];
    $token['armor'] = $physicalArmor['percent'];
    $token['magicArmorCategory'] = $magicalArmor['category'];
    $token['magicArmor'] = $magicalArmor['percent'];
    if (array_key_exists('elementalResistances', $character) || array_key_exists('elementalResistances', $token))
        $token['elementalResistances'] = normalizeApplicationElementalResistances($character['elementalResistances'] ?? null);
    $token['temporalPerception'] = normalizeOnlineTemporalPerception($character['temporalPerception'] ?? null);
    $token['visionDistance'] = normalizeApplicationVisionDistance($character['visionDistance'] ?? null);
    $token['darkVision'] = normalizeApplicationDarkVision($character['darkVision'] ?? null);
    if (is_numeric($character['initiativeBonus'] ?? null)) {
        $token['initiativeBonus'] = (float) $character['initiativeBonus'];
    }
    $token['stats'] = applicationEffectiveCharacterStats($character);
    $token['fatigue'] = normalizeApplicationFatigue($character['fatigue'] ?? null);
    $token['hitThreshold'] = normalizeOnlineD100Difficulty($character['hitThreshold'] ?? null);
    $token['abilities'] = normalizeOnlineAbilities($character['abilities'] ?? []);
    $token['weaponAttacks'] = configuredWeaponTurnLimits(normalizeOnlineWeaponAttacks($character['weaponAttacks'] ?? [], extractOnlineDamageFormulas($character['weaponText'] ?? ''), $character['weaponText'] ?? ''),$character);
    $token['damageDice'] = $token['weaponAttacks'][0]['formula'] ?? '';
    $token['_updatedAt'] = $updatedAt;
    return $token;
}

function normalizeOnlineD100Modifier(mixed $value): int
{
    return max(-100, min(100, is_numeric($value) ? (int) $value : 0));
}

function classifyOnlineD100Outcome(mixed $rawValue, mixed $threshold = null, mixed $modifier = 0, mixed $resultModifier = 0, bool $remarkable = true, bool $minimumOne = false, bool $criticalFailureAsFailure = false): ?array
{
    if (!is_numeric($rawValue)) {
        return null;
    }
    $raw = (int) $rawValue;
    if ($raw < 1 || $raw > 100) {
        return null;
    }
    $baseThreshold = $threshold === null ? null : max(0, min(100, (int) $threshold));
    $appliedModifier = normalizeOnlineD100Modifier($modifier);
    $appliedResultModifier = normalizeOnlineD100Modifier($resultModifier);
    $effectiveThreshold = $baseThreshold === null ? null : max($minimumOne ? 1 : 0, min(100, $baseThreshold + $appliedModifier));
    $common = [
        'raw' => $raw,
        'baseThreshold' => $baseThreshold,
        'modifier' => $appliedModifier,
        'threshold' => $effectiveThreshold,
    ];
    $adjustedResult = static fn(bool $apply): array => $appliedResultModifier !== 0 ? [
        'resultModifier' => $appliedResultModifier,
        'resultModifierApplied' => $apply,
        'result' => $apply ? $raw + $appliedResultModifier : $raw,
    ] : [];
    $immediate = ['effect' => true, 'immediate' => true, 'breaksOpposition' => true, 'requiresGmValidation' => true];
    if ($remarkable && in_array($raw, [1, 11, 22, 33, 44], true)) {
        return [...$common, ...$adjustedResult(false), 'code' => 'critical-success', 'label' => 'RÉUSSITE CRITIQUE', 'success' => true, ...$immediate];
    }
    if ($remarkable && $raw === 55) {
        return [...$common, ...$adjustedResult(false), 'code' => 'special-success', 'label' => 'RÉUSSITE SPÉCIALE', 'success' => true, ...$immediate];
    }
    if ($remarkable && in_array($raw, [66, 77, 88, 99, 100], true)) {
        if($criticalFailureAsFailure)return [...$common,...$adjustedResult(false),'code'=>'failure','label'=>'ÉCHEC','success'=>false,'effect'=>false,'criticalFailurePrevented'=>true];
        return [...$common, ...$adjustedResult(false), 'code' => 'critical-failure', 'label' => 'ÉCHEC CRITIQUE', 'success' => false, ...$immediate];
    }
    if ($effectiveThreshold === null) {
        return null;
    }
    $success = $raw <= $effectiveThreshold;
    return [...$common, ...$adjustedResult($success), 'code' => $success ? 'success' : 'failure', 'label' => $success ? 'RÉUSSITE' : 'ÉCHEC', 'success' => $success, 'effect' => false];
}

function applyOnlineD100ResultToRoll(array &$rolled, ?array $outcome): void
{
    if(($outcome['joker']??false)===true)return;
    if (($outcome['resultModifierApplied'] ?? null) !== false) return;
    $rolled['formula'] = '1d100';
    $rolled['total'] = $outcome['raw'];
    $rolled['breakdown'] = '[' . $outcome['raw'] . ']';
    if (is_array($rolled['attempts'] ?? null)) $rolled['attempts'] = array_map(static fn(array $attempt): array => [
        ...$attempt, 'total' => $attempt['rawD100'], 'breakdown' => '[' . $attempt['rawD100'] . ']',
    ], $rolled['attempts']);
}

function onlineRollEntry(array $identity, array $rolled, string $label, string $characterName, ?array $outcome = null): array
{
    applyOnlineD100ResultToRoll($rolled, $outcome);
    $entry = [
        'id' => randomToken(12),
        'label' => substr($label, 0, 120),
        'characterName' => substr($characterName, 0, 120),
        'formula' => $rolled['formula'],
        'total' => $rolled['total'],
        'breakdown' => $rolled['breakdown'],
        'visibility' => 'public',
        'revealed' => true,
        'rollerName' => (string) $identity['display_name'],
        'rollerRole' => 'player',
        'createdAt' => gmdate('c'),
        'rollMode' => normalizeOnlineRollMode($rolled['rollMode'] ?? 'normal'),
        'selectedIndex' => max(0, min(1, (int) ($rolled['selectedIndex'] ?? 0))),
    ];
    if (($entry['rollMode'] ?? 'normal') !== 'normal') {
        $entry['attempts'] = $rolled['attempts'] ?? [];
    }
    if ($outcome !== null) {
        $entry['outcome'] = $outcome;
    }
    if (count($rolled['strikes'] ?? []) > 1) $entry['damageStrikes'] = array_map(
        static fn(array $strike): array => array_intersect_key($strike, array_flip(['formula', 'total', 'breakdown'])),
        array_slice($rolled['strikes'], 0, 10));
    return applicationCopyNaturalRoll($rolled,$entry);
}

function safeOnlineDiscordLabel(mixed $value): string
{
    $singleLine = preg_replace('/[\r\n]+/', ' ', (string) $value) ?? 'Jet';
    return substr(preg_replace('/([*_`~|\\\\])/', '\\\\$1', $singleLine) ?? 'Jet', 0, 180);
}

function onlineDiscordRollContent(array $roll): string
{
    $presentation = applicationRollPresentation($roll);
    $lines = [
        '**' . safeOnlineDiscordLabel($presentation['character']) . '**',
        safeOnlineDiscordLabel($presentation['type']),
    ];
    foreach ($presentation['calculations'] as $calculation) {
        $lines[] = safeOnlineDiscordLabel($calculation['formula']) . ' : '
            . safeOnlineDiscordLabel($calculation['total']) . ($calculation['ignored'] ? ' (jet ignoré)' : '');
    }
    if ($presentation['comparison'] !== '') $lines[] = safeOnlineDiscordLabel($presentation['comparison']);
    if ($presentation['outcome'] !== '') $lines[] = '**' . safeOnlineDiscordLabel($presentation['outcome']) . '**';
    $content = implode("\n", $lines);
    return substr($content, 0, 1900);
}

function onlineDiscordResultRollContent(array $result): string
{
    return onlineUtf8ByteSlice(implode("\n\n", array_map('onlineDiscordRollContent', applicationPublicResultRolls($result))), 1900);
}

function onlineDiscordRevealedRollsContent(array $rolls): string
{
    $count = count($rolls);
    $message = '**' . $count . ' jets révélés**';
    $label = static fn(mixed $value): string => onlineUtf8ByteSlice(safeOnlineDiscordLabel($value), 180);
    foreach ($rolls as $index => $roll) {
        $presentation = applicationRollPresentation($roll);
        $kept = array_filter($presentation['calculations'], static fn(array $calculation): bool => !$calculation['ignored']);
        $line = implode(' · ', array_filter([
            $label($presentation['character']),
            $label($presentation['type']),
            implode(' / ', array_map(static fn(array $calculation): string => $label($calculation['total']), $kept)),
            $label($presentation['outcome'])
        ], static fn(string $part): bool => $part !== ''));
        if (strlen($message) + strlen($line) + 1 > 1800) {
            $message .= "\n… " . ($count - $index) . ' autre(s) jet(s) dans le journal de la Régie.';
            break;
        }
        $message .= "\n" . $line;
    }
    return $message;
}

function onlineGroupedDiceDiscord(string $command, array $arguments, array $result, bool $compactComplex): bool
{
    return $compactComplex || match ($command) {
        'roll.reveal' => array_key_exists('rollIds', $arguments),
        'ability.complex' => ($arguments['action'] ?? '') === 'planned-strikes',
        'token.attack.area.oppose', 'token.attack.area.resolve', 'rest.recover', 'token.attack.series' => true,
        'token.attack.resolve' => array_key_exists('attackIds', $arguments),
        'token.attack' => count(array_filter($result['areaAttacks'] ?? [],
            static fn(array $attack): bool => empty($attack['areaAnchorOnly']))) > 1,
        default => false,
    };
}

function recordOnlineDiceDiscordFailure(PDO $connection, array $identity): void
{
    $accountId = (string) ($identity['id'] ?? '');
    if ($accountId === '') return;
    $now = (int) floor(microtime(true) * 1000);
    $connection->beginTransaction();
    try {
        $clock = domainClockRecord($connection, true);
        $records = applicationDomainRecords($connection, ['activity']);
        $activity = applicationDomainPayload($records, 'activity');
        if ($activity === [] || (int) ($activity['discordDiceFailures'][$accountId]['at'] ?? 0) > $now - 15000) {
            $connection->rollBack();
            return;
        }
        $recent = array_filter($activity['discordDiceFailures'] ?? [],
            static fn (mixed $entry): bool => is_array($entry) && (int) ($entry['at'] ?? 0) >= $now - 120000);
        $activity['discordDiceFailures'] = array_slice([
            $accountId => ['id' => randomToken(16), 'at' => $now],
        ] + $recent, 0, 64, true);
        $pending = [];
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        persistDomainChangesInTransaction($connection, $identity, $clock, array_values($pending));
        $connection->commit();
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function deferOnlineDiceDiscord(PDO $connection, array $configuration, array $identity, array $messages, bool $notifyFailure): void
{
    register_shutdown_function(static function () use ($connection, $configuration, $identity, $messages, $notifyFailure): void {
        ignore_user_abort(true);
        fastcgi_finish_request();
        $failed = false;
        foreach ($messages as [$content, $diagnosticCode]) {
            $discord = tryPostOnlineDiscordText($connection, $configuration, 'dice', $content);
            if ($discord['error'] === '') continue;
            $failed = true;
            if (function_exists('recordBackendDiagnostic')) {
                recordBackendDiagnostic(['source' => 'php-discord', 'code' => $diagnosticCode, 'message' => $discord['error']]);
            }
        }
        if ($failed && $notifyFailure) {
            try {
                recordOnlineDiceDiscordFailure($connection, $identity);
            } catch (Throwable) {
                if (function_exists('recordBackendDiagnostic')) {
                    recordBackendDiagnostic(['source' => 'php-discord', 'code' => 'dice_delivery_notice_failed']);
                }
            }
        }
    });
}

function tryPostOnlineDiscordText(PDO $connection, array $configuration, string $target, string $content): array
{
    try {
        $record = settingsRecord($connection);
        $public = jsonColumn($record['public_payload'] ?? null);
        $secrets = decryptSettingsSecrets($configuration, $record);
        $webhook = trim((string) ($secrets['discord'][$target] ?? ''));
        if (($public['discord'][$target]['enabled'] ?? false) !== true || !validDiscordWebhook($webhook)) {
            return ['posted' => false, 'error' => ''];
        }
        if (!function_exists('curl_init')) {
            return ['posted' => false, 'error' => 'Discord indisponible sur le serveur.'];
        }
        $request = curl_init($webhook . (str_contains($webhook, '?') ? '&' : '?') . 'wait=true');
        if ($request === false) {
            return ['posted' => false, 'error' => 'Connexion Discord indisponible.'];
        }
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'content' => substr(trim($content), 0, 1900),
                'allowed_mentions' => ['parse' => []],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ];
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }
        curl_setopt_array($request, $options);
        $response = curl_exec($request);
        $status = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        $failed = $response === false;
        unset($request);
        if ($failed || $status < 200 || $status >= 300) {
            return ['posted' => false, 'error' => 'Discord a refusé ou interrompu l’envoi.'];
        }
        return ['posted' => true, 'error' => ''];
    } catch (Throwable) {
        return ['posted' => false, 'error' => 'Publication Discord indisponible.'];
    }
}

function onlinePerformAttackOpposition(
    PDO $connection, array &$records, array &$pending, array $identity, array $arguments, bool $isGm, string $sceneId,
    bool $automatic = false, ?array $validatedParties = null
): array {
    $accountId = (string) $identity['id'];
    $result = [];
    $requestId = trim((string) ($arguments['requestId'] ?? ''));
    if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
        rejectOnlineCommand($connection, 400, 'Référence d’opposition invalide.', 'invalid_opposition_request');
    }
    $attackId = trim((string) ($arguments['attackId'] ?? ''));
    if (preg_match('/^attack-[A-Za-z0-9_-]{12,80}$/D', $attackId) !== 1) {
        rejectOnlineCommand($connection, 400, 'Référence d’attaque invalide.', 'invalid_attack');
    }
    try {
        $oppositionRequestSignature = onlineOppositionRequestSignature($attackId, $arguments);
    } catch (InvalidArgumentException) {
        rejectOnlineCommand($connection, 400, 'Décision d’opposition invalide.', 'invalid_opposition_decision');
    }
    if (!isset($records['activity'])) $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $receipts = is_array($activity['attackReceipts'] ?? null) ? array_values($activity['attackReceipts']) : [];
    $deduplicatedAttack = null;
    foreach ($receipts as $receipt) {
        $candidate = is_array($receipt['attack'] ?? null) ? $receipt['attack'] : [];
        if ((string) ($candidate['id'] ?? '') === $attackId
            && (string) ($candidate['opposition']['requestId'] ?? '') === $requestId) {
            $deduplicatedAttack = $candidate;
            break;
        }
    }
    if ($deduplicatedAttack === null) {
        $deduplicatedAttack = applicationReadDirectAttackReceipt($connection, $requestId, applicationResourceReceiptClock(), $attackId)['attack'] ?? null;
    }
    if (is_array($deduplicatedAttack)) {
        $storedSignature = (string) ($deduplicatedAttack['opposition']['requestSignature'] ?? '');
        if ($storedSignature !== '' && !hash_equals($storedSignature, $oppositionRequestSignature)) {
            rejectOnlineCommand($connection, 409, 'Cette référence désigne une autre opposition.', 'opposition_request_mismatch');
        }
        $rolledByGm = ($deduplicatedAttack['opposition']['rolledByGm'] ?? false) === true;
        $oppositionAccountId = (string) ($deduplicatedAttack['opposition']['accountId'] ?? '');
        $retryAllowed = $oppositionAccountId !== ''
            ? $oppositionAccountId === $accountId && ($rolledByGm ? $isGm : !$isGm)
            : ($isGm ? $rolledByGm : (!$rolledByGm && (string) ($deduplicatedAttack['defenderAccountId'] ?? '') === $accountId));
        if (!$retryAllowed) {
            rejectOnlineCommand($connection, 403, 'Ce reçu d’opposition appartient à un autre intervenant.', 'opposition_receipt_forbidden');
        }
        $result['attack'] = $isGm ? $deduplicatedAttack : publicOnlineAttackResult($deduplicatedAttack, false, true);
        $result = [...$result, ...onlineAttackResponseRollFields($deduplicatedAttack, $isGm, false, true)];
        $result['deduplicated'] = true;
    } else {
        $pendingAttacks = is_array($activity['pendingAttacks'] ?? null) ? array_values($activity['pendingAttacks']) : [];
        $pendingIndex = findEntryIndex($pendingAttacks, $attackId);
        if ($pendingIndex < 0 || !is_array($pendingAttacks[$pendingIndex] ?? null)
            || (string) ($pendingAttacks[$pendingIndex]['status'] ?? '') !== 'awaiting-opposition') {
            rejectOnlineCommand($connection, 404, 'Cette opposition n’est plus en attente.', 'pending_opposition_missing');
        }
        $attack = $pendingAttacks[$pendingIndex];
        // Older preparations linked the receipt but could leave the pending copy disconnected.
        if (empty($attack['areaGateParentId'])) {
            foreach ($receipts as $receipt) {
                $stored = $receipt['attack'] ?? [];
                if (($stored['id'] ?? '') !== $attackId || empty($stored['areaGateParentId'])) continue;
                $attack['areaGateParentId'] = $stored['areaGateParentId'];
                $attack['areaGateParties'] = $stored['areaGateParties'] ?? [];
                break;
            }
        }
        if (!$isGm && ($attack['visibility'] ?? 'public') === 'gm') {
            rejectOnlineCommand($connection, 403, 'Cette attaque privée doit être résolue par le MJ.', 'opposition_forbidden');
        }
        $attackSceneId = trim((string) ($attack['sceneId'] ?? ''));
        if (!$isGm && $attackSceneId !== $sceneId) rejectOnlineCommand($connection, 409, 'La scène de cette opposition n’est plus active.', 'stale_scene');
        $targetKey = onlineTokenDomainKey($attackSceneId, $attack['targetTokenId'] ?? '');
        $initiativeKey = 'initiative:' . $attackSceneId;
        $records = array_replace($records, applicationDomainRecords($connection, array_values(array_filter([$targetKey, $initiativeKey]))));
        $decision = in_array($arguments['decision'] ?? '', ['cancel', 'skip'], true) ? $arguments['decision'] : 'roll';
        if ($decision === 'skip' && !$isGm) rejectOnlineCommand($connection, 403, 'Seul le MJ peut retirer le droit d’opposition.', 'gm_required');
        $target = $targetKey === '' ? [] : applicationDomainPayload($records, $targetKey);
        if ($target === [] && $decision !== 'cancel') rejectOnlineCommand($connection, 404, 'Le token défenseur n’existe plus.', 'attack_target_missing');
        $defenderAccountId = $target === [] ? '' : onlineTokenControllerIdFromRecords($connection, $records, $target);
        if (!$isGm && ($defenderAccountId === '' || $defenderAccountId !== $accountId)) {
            rejectOnlineCommand($connection, 403, 'Cette opposition appartient au contrôleur de la cible.', 'opposition_forbidden');
        }
        if ($decision === 'cancel') {
            if (!$isGm) rejectOnlineCommand($connection, 403, 'Seul le MJ peut annuler une opposition.', 'gm_required');
            array_splice($pendingAttacks, $pendingIndex, 1);
            $attack['status'] = 'cancelled';
            $attack['opposition'] = ['requestId' => $requestId, 'requestSignature' => $oppositionRequestSignature, 'accountId' => $accountId, 'cancelled' => true, 'rolledByGm' => true];
            $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
            foreach ($receipts as $index => $receipt) {
                if (is_array($receipt) && (string) ($receipt['attack']['id'] ?? '') === $attackId) {
                    $receipts[$index]['attack'] = $attack;
                    $receipts[$index]['expiresAt'] = $attack['resolvedAt'] + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS;
                }
            }
            $activity['pendingAttacks'] = $pendingAttacks;
            $activity['attackReceipts'] = $receipts;
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            onlineAppendPlayerAction($connection, $records, $pending, $identity, $attackSceneId, [
                'kind' => 'opposition', 'attackId'=>$attack['id'],
                'targetName' => (string) ($attack['targetName'] ?? 'Cible'),
                'summary' => 'Opposition annulée pour ' . (string) ($attack['targetName'] ?? 'la cible'),
                'detail' => (string) ($attack['sourceName'] ?? 'Attaquant') . ' · ' . (string) ($attack['attackName'] ?? 'Attaque'),
            ]);
            $result['attack'] = $attack;
        } else {
            $parties = $validatedParties ?? onlinePendingAttackParties($connection, $records, $attack);
            $targetKey = $parties['targetKey'];
            $target = $pending[$targetKey]['payload'] ?? $parties['target'];
            $defenderAccountId = $parties['targetController'];
            if (empty($attack['areaRadiusCells']) && ($attack['attackerRole'] ?? 'player') !== 'gm'
                && $defenderAccountId === (string) ($attack['accountId'] ?? '')) {
                rejectOnlineCommand($connection, 409, 'La cible appartient désormais à l’attaquant. Le MJ doit annuler cette opposition.', 'opposition_target_no_longer_adverse');
            }
            $targetCharacterId = trim((string) ($target['characterId'] ?? ''));
            if ($targetCharacterId !== '') {
                $characterKey = 'character:' . $targetCharacterId;
                if (validApplicationDomainKey($characterKey)) {
                    $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
                    $targetCharacter = $pending[$characterKey]['payload'] ?? applicationDomainPayload($records, $characterKey);
                    if ($targetCharacter !== []) $target = synchronizeOnlineCharacterToken($target, $targetCharacter);
                }
            }
            if (!is_numeric($target['maxHp'] ?? null) || onlineResourceNumber($target['maxHp']) <= 0) {
                rejectOnlineCommand($connection, 409, 'Cette cible ne possède pas de points de vie.', 'target_health_missing');
            }
            if (onlineTokenIsDead($target, $defenderAccountId !== '')) {
                rejectOnlineCommand($connection, 409, 'Cette cible est déjà morte.', 'target_already_defeated');
            }
            $targetKo = (float) ($target['hp'] ?? 0) <= 0 || $decision === 'skip';
            $attack['defenderAccountId'] = $defenderAccountId;
            $outcome = null;
            $rolled = [];
            $statLabel = '';
            if (!empty($attack['defenseStatId']) && !empty($arguments['abilityId'])) rejectOnlineCommand($connection, 409, 'Cette attaque autorise uniquement l’esquive prévue.', 'opposition_ability_disallowed');
            $defenseAbility = onlineOppositionAbilitySelection($connection, $target, $arguments);
            if ($defenseAbility !== null) {
                if ($targetKo) rejectOnlineCommand($connection, 409, 'Un personnage KO ne peut utiliser une parade.', 'opposition_ability_defeated');
                onlinePrepareAbilityCasting($connection, $defenseAbility['castingAbility'], $target,
                    $attackSceneId, applicationDomainPayload($records, $initiativeKey), $activity);
                $attack['oppositionAbility'] = [
                    'abilityId' => $defenseAbility['ability']['id'], 'optionId' => $defenseAbility['option']['id'],
                    'ability' => $defenseAbility['ability'], 'characterId' => $target['characterId'] ?? '',
                    'controllerId' => $defenderAccountId,
                ];
            }
            if ($targetKo) {
                $attack['opposition'] = ['requestId' => $requestId, 'requestSignature' => $oppositionRequestSignature,
                    'accountId' => $accountId, 'skipped' => true,
                    'reason' => $decision === 'skip' ? ($automatic ? 'no-defense-stat' : 'gm-disallowed') : 'target-ko',
                    'rolledByGm' => $isGm, ...($automatic ? ['automatic'=>true] : [])];
            } else {
                $requestedDefenseStatId = $attack['defenseStatId'] ?? $defenseAbility['statId'] ?? (string) ($arguments['statId'] ?? '');
                $stats = onlineEnhancedStatRows($connection,$records,$pending,$target,$attackSceneId,statId:$requestedDefenseStatId);
                $resolvedDefenseStat = !empty($attack['defenseStatId']) ? applicationAbilityCastingStat($stats, (string) $requestedDefenseStatId) : null;
                $statIndex = findEntryIndex($stats, (string) ($resolvedDefenseStat['id'] ?? $requestedDefenseStatId));
                if ($statIndex < 0 || !is_numeric($stats[$statIndex]['value'] ?? null)) {
                    rejectOnlineCommand($connection, 404, 'Cette statistique de défense n’existe plus sur le token.', 'opposition_stat_missing');
                }
                $threshold = max(0, min(100, (int) $stats[$statIndex]['value']));
                $modifierValue = normalizeOnlineD100Modifier($arguments['modifier'] ?? 0);
                $modifierMode = ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold';
                $thresholdModifier = $modifierMode === 'threshold' ? $modifierValue : 0;
                $resultModifier = ($modifierMode === 'result' ? $modifierValue : 0)-applicationPredatoryResultBonus($target,(string)$attack['sourceTokenId'],'defense',(string)$stats[$statIndex]['id']);
                $rollMode = applicationOverdriveRollMode($target,$pending['activity']['payload']??applicationDomainPayload($records,'activity'),$attackSceneId,(string)$stats[$statIndex]['id'],normalizeOnlineRollMode(!empty($attack['defenseStatId']) ? ($attack['defenseRollMode'] ?? 'normal') : ($arguments['rollMode'] ?? 'normal')));
                $formula = '1d100' . ($resultModifier !== 0 ? ($resultModifier > 0 ? '+' : '') . $resultModifier : '');
                $joker=applicationRequestsSpecialSuccess($arguments);
                $rolled = $joker?onlineConsumeSpecialSuccess($connection,$records,$pending,$target,$attackSceneId):onlineRollFormulaWithMode($formula, $rollMode, $threshold, $thresholdModifier, true);
                $outcome = $joker?applicationSpecialSuccessOutcome($threshold):classifyOnlineD100Outcome($rolled['rawD100'] ?? null, $threshold, $thresholdModifier, $resultModifier, true, true,applicationRollCriticalFailureProtected($target,$pending['activity']['payload']??applicationDomainPayload($records,'activity'),$attackSceneId));
                applyOnlineD100ResultToRoll($rolled, $outcome);
                if ($outcome !== null) {
                    $fatigue = onlineStatFatigueDetails($target, (string) ($stats[$statIndex]['id'] ?? ''), $targetCharacter ?? null, $stats[$statIndex]['timedBonus'] ?? 0);
                    if ($fatigue !== null) $outcome['fatigue'] = $fatigue;
                }
                $statLabel = substr(trim((string) ($stats[$statIndex]['label'] ?? 'Statistique')), 0, 120);
                if ($outcome !== null) $outcome['resultCustomized'] = $modifierMode === 'result';
                $defenseRoll = onlineRollEntry($identity, $rolled, 'Opposition · ' . $statLabel, (string) ($target['name'] ?? 'Défenseur'), $outcome);
                onlineAwardNaturalJoker($connection,$records,$pending,$target,$defenseRoll,$outcome,$attackSceneId);
                if (($attack['visibility'] ?? 'public') === 'gm') {
                    $defenseRoll['visibility'] = 'gm';
                    $defenseRoll['revealed'] = false;
                    if ($isGm && $attackSceneId !== onlineActiveSceneId(applicationDomainPayload($records, 'table'))) {
                        $defenseRoll = onlinePrivateSceneRoll($defenseRoll, $attackSceneId);
                    }
                }
                onlineRecordCharacterLuckD100($connection, $records, $pending, $identity, $targetCharacterId, $rolled);
                $defenseDice = onlineDiceAppearance($target, $defenderAccountId !== '', $targetCharacter ?? null);
                $defenseRoll['diceAppearance'] = $defenseDice;
                $defenseRoll['mapEvent'] = [
                    'sceneId' => $attackSceneId,
                    'layerId' => onlineTokenLayerId(['layerId' => $attack['layerId'] ?? 'ground']),
                    'attackId' => $attackId,
                    'anchorTokenId' => (string) ($attack['sourceTokenId'] ?? ''), 'diceAppearance' => $defenseDice,
                    'kind' => 'roll',
                    'value' => $outcome['result'] ?? $rolled['rawD100'] ?? $rolled['total'],
                    'label' => 'Jet OPP',
                    'tokenId' => (string) ($target['id'] ?? ''),
                    'sourceTokenId' => (string) ($target['id'] ?? ''),
                    'targetTokenId' => (string) ($attack['sourceTokenId'] ?? ''),
                    'tone' => (string) ($outcome['code'] ?? 'normal'),
                ];
                $attack['defenderAccountId'] = $defenderAccountId;
                $attack['opposition'] = [
                    'rollId' => $defenseRoll['id'], 'diceAppearance' => $defenseDice,
                    'label' => $defenseRoll['label'], 'characterName' => $defenseRoll['characterName'],
                    'requestId' => $requestId,
                    'requestSignature' => $oppositionRequestSignature,
                    'accountId' => $accountId,
                    'statId' => (string) ($stats[$statIndex]['id'] ?? ''),
                    'statLabel' => $statLabel,
                    'defenderName' => substr((string) ($target['name'] ?? 'Défenseur'), 0, 120),
                    'rolledByGm' => $isGm,
                    ...($automatic ? ['automatic'=>true] : []),
                    'raw' => $rolled['rawD100'] ?? null,
                    'total' => $rolled['total'],
                    'formula' => $rolled['formula'],
                    'breakdown' => $rolled['breakdown'],
                    'rollMode' => $rolled['rollMode'] ?? 'normal',
                    'selectedIndex' => $rolled['selectedIndex'] ?? 0,
                    'attempts' => $rolled['attempts'] ?? [],
                    'outcome' => $outcome,
                ];
                $attack['oppositionRoll'] = $defenseRoll;
            }
            array_splice($pendingAttacks, $pendingIndex, 1);
            $immediateOutcome = !$targetKo && ($outcome['breaksOpposition'] ?? false) === true;
            $defenderWins = !$targetKo && ($immediateOutcome
                ? ($outcome['success'] ?? false) === true
                : onlineDefenderWinsOpposition($attack['hit']['outcome'] ?? null, $outcome));
            if ($defenderWins) {
                if ($immediateOutcome) {
                    $attack['status'] = 'pending';
                    $attack['validationKind'] = 'outcome';
                    $attack['provisionalStatus'] = 'defended';
                    $pendingAttacks[] = $attack;
                } else {
                    $initiative = applicationDomainPayload($records, $initiativeKey);
                    if ($defenseAbility !== null && ($initiative['active'] ?? false) !== true) {
                        $attack['status'] = 'pending';
                        $attack['validationKind'] = 'reaction';
                        $attack['provisionalStatus'] = 'defended';
                        $pendingAttacks[] = $attack;
                    } else {
                        $attack['status'] = 'defended';
                        onlineApplyOppositionAbility($connection, $records, $pending, $attack, $identity);
                        $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
                        $result['discordContent'] = onlineAttackDiscordContent($attack);
                    }
                }
            } else {
                if(!$immediateOutcome&&(applicationDomainPayload($records,$initiativeKey)['active']??false)===true){$previousStatus=$attack['status'];$attack['status']='applied';onlineApplyOppositionAbility($connection,$records,$pending,$attack,$identity);$attack['status']=$previousStatus;}
                if(empty($defenseAbility['ability']['opposition']['consumeOnAttempt'])&&($defenseAbility['ability']['opposition']['successTrigger']??'')!=='roll')unset($attack['oppositionAbility']);
                $damageFormula = trim((string) ($attack['damageFormula'] ?? ''));
                if (strlen($damageFormula) > 100 || !validOnlineRollFormula($damageFormula)) {
                    rejectOnlineCommand($connection, 409, 'La formule de dégâts mémorisée n’est plus valide.', 'stale_attack_damage');
                }
                $damageResult = onlineRollAttackDamage($attack, $target,null,onlineAttackEnhancementState($connection,$records,$pending,(string)$attack['sceneId']),$parties['source'],
                    onlineStoredAttackDamageDraws($connection,$records,$pending,$attack));
                $damageRolled = $damageResult['rolled'];
                $damageType = normalizeOnlineDamageType($attack['damageType'] ?? null);
                $damageSummary = $damageResult['damage'];
                $attackerIdentity = ['display_name' => (string) ($attack['playerName'] ?? 'Joueur')];
                $damageRoll = onlineRollEntry($attackerIdentity, $damageRolled, (string) ($attack['attackName'] ?? 'Attaque') . ' · Dégâts', (string) ($attack['sourceName'] ?? 'Attaquant'));
                $damageRoll['visibility'] = 'gm';
                $damageRoll['revealed'] = false;
                $attack['damageRoll'] = $damageRoll;
                $attack['damage'] = [
                    ...$damageSummary,
                    'formula' => $damageRoll['formula'],
                    'breakdown' => $damageRoll['breakdown'],
                    'rollId' => $damageRoll['id'],
                    'total' => $damageRoll['total'],
                    'rollMode' => $damageRoll['rollMode'],
                    'selectedIndex' => $damageRoll['selectedIndex'],
                    'attempts' => $damageRolled['attempts'] ?? [],
                ];
                $attack['finalDamage'] = (int) $damageSummary['finalDamage'];
                $initiative = applicationDomainPayload($records, $initiativeKey);
                if ($immediateOutcome || $defenseAbility!==null&&(!empty($defenseAbility['ability']['opposition']['consumeOnAttempt'])||($defenseAbility['ability']['opposition']['successTrigger']??'')==='roll')&&($initiative['active']??false)!==true) {
                    $attack['status'] = 'pending';
                    $attack['validationKind'] = $immediateOutcome?'outcome':'reaction';
                    $attack['provisionalStatus'] = (int) $damageSummary['finalDamage'] > 0 ? 'applied' : 'blocked';
                    $pendingAttacks[] = $attack;
                } elseif ((int) $damageSummary['finalDamage'] <= 0) {
                    $attack['status'] = 'blocked';
                    $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
                    $result['discordContent'] = onlineAttackDiscordContent($attack);
                } elseif (($initiative['active'] ?? false) === true || !empty($attack['areaGateParentId'])) {
                    $health = applyOnlineAttackDamage($connection, $records, $pending, $targetKey, $target, (int) $damageSummary['finalDamage'], true,
                        [...$damageSummary, 'damageType'=>$attack['damageType']], manaDamageRatio: $attack['manaDamageRatio'] ?? null);
                    $attack = onlineRecordAttackGuard($attack, $health);
                    $attack['status'] = $health['appliedDamage'] > 0 ? 'applied' : 'blocked';
                    $attack['resolvedAt'] = (int) floor(microtime(true) * 1000);
                    $result['discordContent'] = onlineAttackDiscordContent($attack);
                } else {
                    $attack['status'] = 'pending';
                    $pendingAttacks[] = $attack;
                }
            }
            if(($attack['status']??'')!=='pending')onlineApplyOppositionAbility($connection,$records,$pending,$attack,$identity);
            $attack = applyOnlineAttackConditions($connection, $records, $pending, $attack);
            $attack = onlineFinalizeAttackDamageRoll($attack);
            $activity = $pending['activity']['payload'] ?? $activity;
            $activity = onlineMergeAttackActivityRolls($activity, $attack, applicationDomainPayload($records, 'initiative:' . (string) ($attack['sceneId'] ?? '')));
            foreach ($pendingAttacks as $pendingAttackIndex => $pendingAttack) {
                if (is_array($pendingAttack) && (string) ($pendingAttack['id'] ?? '') === $attackId) {
                    $pendingAttacks[$pendingAttackIndex] = $attack;
                    break;
                }
            }
            $receiptExpiry = (int) floor(microtime(true) * 1000) + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS;
            foreach ($receipts as $index => $receipt) {
                if (is_array($receipt) && (string) ($receipt['attack']['id'] ?? '') === $attackId) {
                    $receipts[$index]['attack'] = $attack;
                    $receipts[$index]['expiresAt'] = $receiptExpiry;
                }
            }
            $activity['pendingAttacks'] = $pendingAttacks;
            $activity['attackReceipts'] = $receipts;
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            $oppositionActivityDetail = $targetKo
                ? ($decision === 'skip' ? ($automatic ? 'Aucune caractéristique de défense applicable' : 'Opposition non autorisée par le MJ') : 'Cible KO : aucun jet d’opposition')
                : onlineAttackHistoryDetail($attack) . ' · ' . ($defenderWins ? 'attaque arrêtée' : 'attaque maintenue');
            if ($immediateOutcome) $oppositionActivityDetail .= ' · résultat immédiat · validation MJ en attente';
            onlineAppendPlayerAction($connection, $records, $pending, $identity, $attackSceneId, [
                'kind' => 'opposition', 'attackId'=>$attack['id'],
                'characterName' => (string) ($target['name'] ?? 'Défenseur'),
                'targetName' => (string) ($attack['sourceName'] ?? 'Attaquant'),
                'summary' => $targetKo
                    ? (string) ($target['name'] ?? 'Défenseur') . ($decision === 'skip'
                        ? ($automatic ? ' · aucune caractéristique de défense applicable' : ' : opposition non autorisée par le MJ')
                        : ' est KO : attaque sans opposition')
                    : (string) ($target['name'] ?? 'Défenseur') . ' oppose ' . $statLabel . ' à ' . (string) ($attack['sourceName'] ?? 'Attaquant'),
                'detail' => $oppositionActivityDetail,
            ]);
            if (($attack['status'] ?? '') === 'applied') {
                onlineAppendAppliedDamageAction($connection, $records, $pending, [
                    'id' => (string) ($attack['accountId'] ?? ''),
                    'display_name' => (string) ($attack['playerName'] ?? 'Joueur'),
                ], $attack);
            }
            $attack = onlineApplyAttackEchoes($connection, $records, $pending, $attack);
            $activity=$pending['activity']['payload']??$activity;
            if(applicationAttackVisualWaitsForDamage($activity,$attack)){
                $visualState=onlineEquipmentState($connection,$records,$pending,(string)$attack['sceneId']);
                $visualMap=[...$visualState['map'],'tokens'=>onlineSceneTokensForLights($connection,$records,$pending,(string)$attack['sceneId'])];
                appendApplicationAttackVisualEvent($activity,$attack,$visualMap,$visualState['items'],[],false,true,$visualState['devices']['devices']??[]);
                queueOnlineDomainUpsert($pending,$records,'activity',$activity);
            } else {
                // An exceptional initial hit can only reach opposition after its own approval.
                onlineAppendConcludedEnemyAttackVisual($connection, $records, $pending, $activity, $attack,
                    $parties['source'], $parties['target'], !empty($attack['hit']['outcome']['requiresGmValidation']));
            }
            $result['attack'] = $isGm ? $attack : publicOnlineAttackResult($attack, false, true);
            $result = [...$result, ...onlineAttackResponseRollFields($attack, $isGm, false, true)];
        }
    }
    return $result;
}

function onlinePerformAreaOppositions(
    PDO $connection, array &$records, array &$pending, array $identity, array $arguments, bool $isGm, string $sceneId
): array {
    if (!$isGm) rejectOnlineCommand($connection, 403, 'Les défenses groupées sont réservées au MJ.', 'gm_required');
    $requestId = $arguments['requestId'] ?? null;
    $parentId = $arguments['attackId'] ?? null;
    $defenses = $arguments['defenses'] ?? null;
    if (($arguments['confirmed'] ?? false) !== true || !is_string($requestId)
        || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1
        || !is_string($parentId) || preg_match('/^attack-[A-Za-z0-9_-]{12,80}$/D', $parentId) !== 1
        || !is_array($defenses) || !array_is_list($defenses) || $defenses === [] || count($defenses) > XAR_PENDING_ATTACK_MAXIMUM) {
        rejectOnlineCommand($connection, 400, 'Confirmez une liste valide de défenses pour cette zone.', 'invalid_area_opposition');
    }
    $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $activity = applicationDomainPayload($records, 'activity');
    $receiptAttacks = [];
    foreach ($activity['attackReceipts'] ?? [] as $receipt) {
        $attack = $receipt['attack'] ?? [];
        if (!empty($attack['id'])) $receiptAttacks[$attack['id']] = $attack;
    }
    if (!isset($receiptAttacks[$parentId])) {
        foreach (applicationArchivedAttackFamily($connection, $parentId, applicationResourceReceiptClock()) as $receipt) {
            $attack = $receipt['attack'];
            $receiptAttacks[$attack['id']] ??= $attack;
        }
    }
    $parent = $receiptAttacks[$parentId] ?? [];
    if (($parent['status'] ?? '') !== 'resolved' || empty($parent['areaGate'])
        || (($parent['attackerRole'] ?? '') !== 'gm' && ($parent['sceneId'] ?? '') !== $sceneId)) {
        rejectOnlineCommand($connection, 409, 'Cette zone ne correspond plus à la scène active ou a été annulée.', 'stale_area_opposition');
    }
    $selected = [];
    foreach ($defenses as $defense) {
        $id = is_array($defense) ? ($defense['attackId'] ?? null) : null;
        if (!is_string($id) || isset($selected[$id])
            || ($receiptAttacks[$id]['areaGateParentId'] ?? '') !== $parentId) {
            rejectOnlineCommand($connection, 409, 'Une défense a changé ou appartient à une autre action.', 'stale_area_opposition');
        }
        foreach (['statId', 'abilityId', 'optionId', 'rollMode'] as $field) {
            if (isset($defense[$field]) && (!is_string($defense[$field]) || strlen($defense[$field]) > 160)) {
                rejectOnlineCommand($connection, 400, 'Choix de défense groupée invalide.', 'invalid_area_opposition');
            }
        }
        $selected[$id] = ['attackId' => $id, 'decision' => 'roll', 'statId' => $defense['statId'] ?? '',
            'abilityId' => $defense['abilityId'] ?? '', 'optionId' => $defense['optionId'] ?? '',
            'rollMode' => normalizeOnlineRollMode($defense['rollMode'] ?? 'normal')];
    }
    // Child receipts already own the outcome. A retry of this exact plan reuses their rolls without another ledger.
    $signature = onlineCommandRequestSignature('token.attack.area.oppose', [$requestId, $parentId, array_values($selected)]);
    $attacks = [];
    $notifications = [];
    $deduplicated = true;
    foreach ($selected as $id => $defense) {
        $child = $receiptAttacks[$id];
        if (($child['status'] ?? '') === 'cancelled' && !empty($child['removedParty'])) continue;
        $defense['requestId'] = 'area-opp-' . hash('sha256', $signature . ':' . $id);
        $result = onlinePerformAttackOpposition($connection, $records, $pending, $identity, $defense, true, $sceneId);
        $attacks[] = $result['attack'];
        $deduplicated = $deduplicated && ($result['deduplicated'] ?? false) === true;
        if (!empty($result['discordContent'])) $notifications[] = $result['discordContent'];
    }
    return ['attacks' => $attacks, 'deduplicated' => $deduplicated, 'discordContent' => implode("\n\n", $notifications)];
}

function onlineDispatchTargetAttack(
    PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments, bool $isGm, array $context
): array {
    $result=onlinePerformTargetAttack($connection,$records,$pending,$table,$identity,$arguments,$isGm,$context);
    $total = onlineWantsTotalOpposition($arguments);
    if ($total && $isGm && !empty($result['pendingAreaGate']) && empty($result['deduplicated'])
        && onlineTotalAreaLaunchCanResolve($result['attack']['areaGate'] ?? [])) {
        try {
            $resolution = onlineResolveAreaCastGate($connection, $records, $pending, $identity, [
                'attackId'=>$result['attack']['id'], 'confirmed'=>true, 'decision'=>'approve', 'oppositionMode'=>'total',
            ], true);
        } catch (RuntimeException $error) {
            rejectOnlineCommand($connection, in_array($error->getCode(), [400,403,404,409,429], true) ? $error->getCode() : 400, $error->getMessage(), 'area_gate_refused');
        }
        $result = [...$result, ...$resolution, 'pendingAreaGate'=>false];
    }
    if ($total || !empty($arguments['complexExecutionId'])) {
        $result = onlineResolveTotalOppositionResults($connection, $records, $pending, $result, $isGm, $total);
    }
    return $result;
}

function commandOnlineState(PDO $connection, array $configuration): never
{
    onlineResetContactUndoExclusions($connection);
    $identity = requireIdentity($connection);
    $body = readJsonBody(2 * 1024 * 1024);
    $command = trim((string) ($body['command'] ?? ''));
    $arguments = is_array($body['payload'] ?? null) ? $body['payload'] : [];
    $automaticRevealBatch = $command === 'roll.reveal' && array_key_exists('rollIds', $arguments);
    $plannedStrikes = $command === 'ability.complex' && ($arguments['action'] ?? '') === 'planned-strikes';
    $accountId = (string) $identity['id'];
    $isGm = (string) $identity['effective_mode'] === 'gm' && (string) $identity['permanent_role'] === 'gm';
    ensureDomainStoreInitialized($connection);
    $connection->beginTransaction();
    try {
        $clock = domainClockRecord($connection, true);
        $records = applicationDomainRecords($connection, ['table']);
        if (!isset($records['table'])) {
            rejectOnlineCommand($connection, 409, 'Aucune table en ligne n’a encore été ouverte par un MJ.', 'state_missing');
        }
        $table = applicationDomainPayload($records, 'table');
        $sceneId = onlineActiveSceneId($table);
        if ($command === 'token.roll' && array_key_exists('frenzy', $arguments) && !is_bool($arguments['frenzy'])) {
            rejectOnlineCommand($connection, 400, 'Indiquez si ce lancer concerne Frénésie.', 'invalid_frenzy_choice');
        }
        foreach ([$arguments, is_array($arguments['command'] ?? null) ? $arguments['command'] : []] as $jokerArguments) {
            if (array_key_exists('useJoker', $jokerArguments) && !is_bool($jokerArguments['useJoker'])) rejectOnlineCommand($connection, 400, 'Le choix du Joker doit être activé ou désactivé.', 'invalid_joker_choice');
        }
        $mixtureFromGenericCommand = (in_array($command, ['ability.use', 'ability.complex'], true) || $command === 'token.roll' && ($arguments['kind'] ?? null) === 'ability')
                && ($arguments['abilityId'] ?? null) === XAR_EXPERIMENTAL_MIXTURE_ID
            || $command === 'token.attack' && ($arguments['attackKind'] ?? null) === 'ability'
                && ($arguments['attackId'] ?? null) === XAR_EXPERIMENTAL_MIXTURE_ID;
        if (($mixtureFromGenericCommand || $command === 'ability.mixture') && onlineIsPreviousStoreRelease()) {
            rejectOnlineCommand($connection, 409, 'La Mixture expérimentale nécessite la Régie 4.4.6. Mettez le client à jour depuis Microsoft Store.', 'experimental_mixture_client_update');
        }
        if ($mixtureFromGenericCommand) {
            rejectOnlineCommand($connection, 400, 'Ouvrez la Mixture expérimentale pour choisir ses composants.', 'experimental_mixture_required');
        }
        if (!$isGm && !in_array($command, ['ensure-player', 'chrono'], true)
            && applicationStrategyBreakActive($table['strategyBreak'] ?? null)) {
            rejectOnlineCommand($connection, 423, 'Point Strat en cours : les actions des joueurs sont en pause.', 'strategy_break_active');
        }
        $pending = [];
        $result = [];
        $commandActionAlreadyLogged = false;
        $mechanicsApplied = null; $mechanicsAbility = null; $mechanicsArguments = null; $mechanicsStrikePosition = null;
        if ($command === 'mechanics.command') {
            try { $mechanicsApplied = onlineDeviceCommands($connection, $records, $pending, $identity, $arguments); }
            catch (RuntimeException $error) { rejectOnlineCommand($connection, in_array($error->getCode(), [400,403,404,409,423,429], true) ? $error->getCode() : 409, $error->getMessage(), 'device_command_rejected'); }
            $shot = $mechanicsApplied['effects'][0] ?? null;
            if (($shot['type'] ?? '') === 'attack') {
                $mechanicsArguments = $arguments; $device = $mechanicsApplied['state']['devices']['devices'][dsDevice($mechanicsApplied['state']['devices'], $shot['deviceId'])];
                $mechanicsAbility = onlineLauncherAbility($device, $shot['manaSpent'], $shot['statId'], unitById($mechanicsApplied['state'],$shot['sourceCharacterId'],false)??$mechanicsApplied['state']['map']['tokens'][dsIndex($mechanicsApplied['state']['map']['tokens'],$shot['sourceTokenId'])], $mechanicsApplied['state']);
                $command = 'token.attack';
                $arguments = ['requestId'=>$arguments['arguments']['requestId'], 'sceneId'=>$device['sceneId'], 'sourceTokenId'=>$shot['sourceTokenId'], 'targetTokenId'=>$shot['targetTokenId'],
                    'attackKind'=>'ability', 'attackId'=>$device['id'], 'statId'=>$shot['statId'], 'opposed'=>$shot['opposed'], 'rollMode'=>$shot['rollMode']??'normal'];
            } elseif (($shot['type'] ?? '') === 'opportunity.attack') {
                $mechanicsStrikePosition=$shot['strikeTargetPosition']??null;
                $mechanicsArguments=$arguments;$command='token.attack';
                $arguments=['requestId'=>$arguments['arguments']['requestId'],'sceneId'=>$shot['sceneId'],'sourceTokenId'=>$shot['sourceTokenId'],'targetTokenId'=>$shot['targetTokenId'],
                    'attackKind'=>'weapon','attackId'=>$shot['attackId'],'statId'=>$shot['statId'],'opposed'=>$shot['opposed'],'rollMode'=>$shot['rollMode']??'normal'];
            }
        }

        if ($isGm && !in_array($command, ['strategy-break','chrono','table-tokens','map.time-weather','map.animation','map.blood-tracking','token.initiative.batch','ability.mixture','rest.recover','token.attack.series','character.recover-pdf','ability.cooldown.start','stat.duel.start'], true) && !in_array(
            $command,
            ['timer.delete', 'luck.reset', 'unit.friendly-fire', 'mechanics.command', 'passage.create', 'passage.visibility', 'passage.edit', 'passage.link', 'passage.remove', 'passage.use', 'ensure-player', 'admin.character.delete', 'token.move', 'token.mount', 'door.interact', 'rest.announce', 'item.category.create', 'item.template.delete', 'item.quick.create', 'item.equipment.create', 'item.equipment.update', 'item.equipment.set', 'item.equipment.set.delete', 'item.equipment.equip', 'item.vessel.request','item.vessel.resolve','item.activate','item.defenses.select','item.trap.resolve','item.use.cancel','item.opposition','item.opposition.validate','item.template.create', 'item.template.update', 'item.spawn', 'item.move', 'item.configure', 'item.transfer', 'item.drop', 'item.pickup', 'item.loot', 'item.favorite.set', 'item.consume', 'item.effects.rest', 'item.destroy', 'tokens.layers', 'tokens.transform', 'token.clone', 'token.reinforce', 'token.conditions.update', 'character.conditions.update', 'light.carry', 'token.resource.adjust', 'ability.use', 'ability.complex', 'ability.resolve', 'ability.check.respond', 'token.roll', 'roll.reveal', 'combat.effect.remove', 'combat.effect.stack', 'combat.effect.periodic-hp', 'combat.dot.resolve', 'action.undo', 'token.attack', 'token.attack.oppose', 'token.attack.area.oppose', 'token.attack.resolve', 'token.attack.area.resolve', 'ping'],
            true
        )) {
            rejectOnlineCommand($connection, 403, 'Cette commande est réservée au mode Joueur.', 'player_mode_required');
        }

        if ($command === 'map.animation') {
            try { $result = onlineMapAnimationCommand($connection, $records, $pending, $identity, $arguments); }
            catch (RuntimeException $error) {
                $status = in_array($error->getCode(), [400, 403, 409], true) ? $error->getCode() : 400;
                rejectOnlineCommand($connection, $status, $error->getMessage(), 'map_animation_rejected');
            }
            $commandActionAlreadyLogged = true;
        } elseif($command==='map.time-weather'){try{$result=onlineMapTimeWeatherCommand($connection,$records,$pending,$table,$identity,$arguments);}catch(RuntimeException $error){rejectOnlineCommand($connection,in_array($error->getCode(),[400,403,404,409],true)?$error->getCode():400,$error->getMessage(),'map_time_weather_rejected');}$commandActionAlreadyLogged=true;} elseif ($command === 'table-tokens') {
            $result = onlineTableTokensCommand($connection, $records, $pending, $table, $identity, $arguments);
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'strategy-break') {
            $result = onlineStrategyBreakCommand($connection, $records, $pending, $table, $identity, $arguments);
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'chrono') {
            $result = onlineChronoCommand($connection, $records, $pending, $table, $identity, $arguments);
        } elseif ($command === 'luck.reset') {
            $result = onlineResetCharacterLuck($connection, $records, $pending, $identity, $arguments, $sceneId);
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'mechanics.command') {
            $result = $mechanicsApplied['result'];
            if (!($result['deduplicated'] ?? false)) {
                $attacks = onlineDeviceEffects($connection, $records, $pending, $identity, $mechanicsApplied['effects'], $arguments['arguments']['requestId']??null);
                if ($attacks !== []) $result['attacks'] = $attacks;
                onlineDeviceRememberResult($records, $pending, $arguments['arguments']['requestId'], $result);
            }
        } elseif (in_array($command, ['item.vessel.request','item.vessel.resolve','item.activate','item.defenses.select','item.trap.resolve','item.use.cancel','item.opposition','item.opposition.validate','item.category.create', 'item.template.delete', 'item.quick.create', 'item.equipment.create', 'item.equipment.update', 'item.equipment.set', 'item.equipment.set.delete', 'item.equipment.equip', 'item.template.create', 'item.template.update', 'item.spawn', 'item.move', 'item.configure', 'item.transfer', 'item.drop', 'item.pickup', 'item.loot', 'item.favorite.set', 'item.consume', 'item.effects.rest', 'item.destroy'], true)) {
            $result = onlineItemCommand($connection, $records, $pending, $table, $identity, $command, $arguments, $isGm);
            if ($command !== 'item.use.cancel') dsAssertItemLimits(onlineDeviceState($connection,$records,$pending));
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'roll.reveal') {
            $result = onlineGmRevealRoll($connection, $records, $pending, $table, $identity, $arguments);
        } elseif ($command === 'combat.effect.periodic-hp') {
            $result = onlineCreateManualHpEffect($connection, $records, $pending, $identity, $arguments);
            $commandActionAlreadyLogged = true;
        } elseif($command==='combat.effect.stack'){
            $result=onlineStackableEffectCommand($connection,$records,$pending,$identity,$arguments);
        } elseif (in_array($command, ['combat.effect.remove', 'combat.dot.resolve'], true)) {
            $result = onlineCombatEffectCommand($connection, $records, $pending, $table, $identity, $arguments, $command === 'combat.dot.resolve');
        } elseif ($command === 'ensure-player') {
            $records = applicationDomainRecords($connection);
            $roster = applicationDomainPayload($records, 'roster', [
                'players' => [], 'characterOrder' => [], 'playerPreferences' => [],
                'playerTombstones' => [], 'characterTombstones' => [],
            ]);
            $players = is_array($roster['players'] ?? null) ? $roster['players'] : [];
            $accountIndex = findEntryIndex($players, $accountId);
            // Une reprise d’ancien propriétaire n’est possible que si la table
            // historique exacte et l’ensemble des comptes actifs produisent
            // une proposition globale non ambiguë pour ce compte.
            $accountsStatement = $connection->query(
                'SELECT id, username, display_name FROM accounts WHERE revoked_at IS NULL ORDER BY id'
            );
            $activeAccounts = $accountsStatement === false ? [] : $accountsStatement->fetchAll();
            $ownershipProposals = onlineRosterOwnershipProposals($records, $activeAccounts);
            $proposedOldId = trim((string) ($ownershipProposals[$accountId]['oldId'] ?? ''));
            $pendingIndex = $proposedOldId !== '' ? findEntryIndex($players, $proposedOldId) : -1;
            if ($accountIndex >= 0 && $pendingIndex >= 0) {
                $candidateId = (string) ($players[$pendingIndex]['id'] ?? '');
                $accountCharacters = 0;
                $candidateCharacters = 0;
                foreach ($records as $key => $record) {
                    if (!str_starts_with($key, 'character:')) {
                        continue;
                    }
                    $ownerPlayerId = (string) (applicationDomainPayload($records, $key)['ownerPlayerId'] ?? '');
                    $accountCharacters += $ownerPlayerId === $accountId ? 1 : 0;
                    $candidateCharacters += $ownerPlayerId === $candidateId ? 1 : 0;
                }
                if ($accountCharacters !== 0 || $candidateCharacters === 0) {
                    $pendingIndex = -1;
                }
            }
            $now = (int) floor(microtime(true) * 1000);
            $oldId = '';
            $rosterChanged = false;
            if ($accountIndex < 0 && $pendingIndex < 0) {
                if (count($players) >= 1000) {
                    rejectOnlineCommand($connection, 409, 'La table a atteint sa limite de joueurs.', 'player_limit');
                }
                $players[] = ['id' => $accountId, 'name' => (string) $identity['display_name'], '_updatedAt' => $now];
                $rosterChanged = true;
            } elseif ($accountIndex < 0) {
                $oldId = (string) ($players[$pendingIndex]['id'] ?? '');
                $players[$pendingIndex]['id'] = $accountId;
                $players[$pendingIndex]['name'] = (string) $identity['display_name'];
                $players[$pendingIndex]['_updatedAt'] = $now;
                $rosterChanged = true;
            } else {
                if ((string) ($players[$accountIndex]['name'] ?? '') !== (string) $identity['display_name']) {
                    $players[$accountIndex]['name'] = (string) $identity['display_name'];
                    $players[$accountIndex]['_updatedAt'] = $now;
                    $rosterChanged = true;
                }
                if ($pendingIndex >= 0) {
                    $oldId = (string) ($players[$pendingIndex]['id'] ?? '');
                    array_splice($players, $pendingIndex, 1);
                    $rosterChanged = true;
                }
            }
            if ($oldId !== '' && $oldId !== $accountId) {
                $preferences = is_array($roster['playerPreferences'] ?? null) ? $roster['playerPreferences'] : [];
                if (isset($preferences[$oldId]) && !isset($preferences[$accountId])) {
                    $preferences[$accountId] = $preferences[$oldId];
                }
                unset($preferences[$oldId]);
                $roster['playerPreferences'] = $preferences;
                foreach (['playerTombstones', 'characterTombstones'] as $listKey) {
                    if (!is_array($roster[$listKey] ?? null)) {
                        continue;
                    }
                    foreach ($roster[$listKey] as &$entry) {
                        if (!is_array($entry)) {
                            continue;
                        }
                        if (($entry['ownerPlayerId'] ?? null) === $oldId) {
                            $entry['ownerPlayerId'] = $accountId;
                        }
                        if ($listKey === 'playerTombstones' && ($entry['id'] ?? null) === $oldId) {
                            $entry['id'] = $accountId;
                        }
                    }
                    unset($entry);
                }
                foreach ($records as $key => $record) {
                    if (str_starts_with($key, 'character:')) {
                        $payload = applicationDomainPayload($records, $key);
                        if (($payload['ownerPlayerId'] ?? null) === $oldId) {
                            $payload['ownerPlayerId'] = $accountId;
                            $payload['_updatedAt'] = $now;
                            queueOnlineDomainUpsert($pending, $records, $key, $payload);
                        }
                    } elseif (str_starts_with($key, 'token:')) {
                        $payload = applicationDomainPayload($records, $key);
                        if (($payload['controllerPlayerId'] ?? null) === $oldId) {
                            $payload['controllerPlayerId'] = $accountId;
                            $payload['_updatedAt'] = $now;
                            queueOnlineDomainUpsert($pending, $records, $key, $payload);
                        }
                    } elseif (str_starts_with($key, 'presentation:') || $key === 'detached-combat') {
                        $payload = applicationDomainPayload($records, $key);
                        if (!is_array($payload['map']['tokens'] ?? null)) {
                            continue;
                        }
                        $changed = false;
                        foreach ($payload['map']['tokens'] as &$token) {
                            if (is_array($token) && ($token['controllerPlayerId'] ?? null) === $oldId) {
                                $token['controllerPlayerId'] = $accountId;
                                $token['_updatedAt'] = $now;
                                $changed = true;
                            }
                        }
                        unset($token);
                        if ($changed) {
                            queueOnlineDomainUpsert($pending, $records, $key, $payload);
                        }
                    }
                }
                $activity = applicationDomainPayload($records, 'activity');
                $activityChanged = false;
                foreach (is_array($activity['actionTimers'] ?? null) ? $activity['actionTimers'] : [] as $index => $timer) {
                    if (is_array($timer) && ($timer['ownerPlayerId'] ?? null) === $oldId) {
                        $activity['actionTimers'][$index]['ownerPlayerId'] = $accountId;
                        $activity['actionTimers'][$index]['updatedAt'] = gmdate('c');
                        $activityChanged = true;
                    }
                }
                if ($activityChanged) {
                    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
                }
            }
            if ($rosterChanged) {
                $roster['players'] = $players;
                queueOnlineDomainUpsert($pending, $records, 'roster', $roster);
            }
        } elseif ($command === 'preferences.update') {
            $records = array_replace($records, applicationDomainRecords($connection, ['roster']));
            $roster = applicationDomainPayload($records, 'roster');
            $preferences = is_array($roster['playerPreferences'][$accountId] ?? null)
                ? $roster['playerPreferences'][$accountId]
                : [];
            foreach (['musicMuted', 'ambienceMuted'] as $key) {
                if (array_key_exists($key, $arguments) && is_bool($arguments[$key])) {
                    $preferences[$key] = $arguments[$key];
                }
            }
            if (array_key_exists('activePage', $arguments)) {
                $preferences['activePage'] = $arguments['activePage'] === 'characters' ? 'characters' : 'map';
            }
            if (array_key_exists('activeCharacterId', $arguments)) {
                $activeCharacterId = trim((string) ($arguments['activeCharacterId'] ?? ''));
                if ($activeCharacterId !== '') {
                    $characterKey = 'character:' . $activeCharacterId;
                    if (!validApplicationDomainKey($characterKey)) {
                        rejectOnlineCommand($connection, 400, 'Personnage actif invalide.', 'invalid_active_character');
                    }
                    $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
                    $activeCharacter = applicationDomainPayload($records, $characterKey);
                    if ($activeCharacter === [] || ($activeCharacter['ownerPlayerId'] ?? null) !== $accountId) {
                        rejectOnlineCommand($connection, 403, 'Ce personnage ne vous appartient pas.', 'character_forbidden');
                    }
                    $preferences['activeCharacterId'] = $activeCharacterId;
                } else {
                    $preferences['activeCharacterId'] = null;
                }
            }
            $preferences = [
                'musicMuted' => ($preferences['musicMuted'] ?? false) === true,
                'ambienceMuted' => ($preferences['ambienceMuted'] ?? false) === true,
                'activePage' => ($preferences['activePage'] ?? '') === 'characters' ? 'characters' : 'map',
                'activeCharacterId' => is_string($preferences['activeCharacterId'] ?? null)
                    ? (string) $preferences['activeCharacterId'] : null,
            ];
            $roster['playerPreferences'] = is_array($roster['playerPreferences'] ?? null) ? $roster['playerPreferences'] : [];
            $roster['playerPreferences'][$accountId] = $preferences;
            queueOnlineDomainUpsert($pending, $records, 'roster', $roster);
            $result['preferences'] = $preferences;
        } elseif ($command === 'character.create') {
            $requestId = trim((string) ($arguments['requestId'] ?? ''));
            if ($requestId !== '' && preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
                rejectOnlineCommand($connection, 400, 'Référence de création de fiche invalide.', 'invalid_character_create_request');
            }
            $requestSignature = $requestId !== '' ? onlineCharacterCreateRequestSignature($arguments) : '';
            $receiptContext = $requestId !== '' ? onlinePersistentCommandReceipt(
                $connection, $records, 'character-create', $requestId, $accountId, $requestSignature, 'character_create'
            ) : null;
            $receipt = is_array($receiptContext) ? $receiptContext['receipt'] : null;
            if (is_array($receipt)) {
                $characterId = trim((string) ($receipt['result']['characterId'] ?? ''));
                $characterKey = 'character:' . $characterId;
                if (!validApplicationDomainKey($characterKey)) {
                    rejectOnlineCommand($connection, 409, 'La fiche du reçu est introuvable.', 'character_create_receipt_stale');
                }
                $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
                $character = applicationDomainPayload($records, $characterKey);
                if ($character === [] || (string) ($character['ownerPlayerId'] ?? '') !== $accountId) {
                    rejectOnlineCommand($connection, 409, 'La fiche créée par cette requête n’existe plus.', 'character_create_receipt_stale');
                }
                $result['character'] = visibleCharacter($character);
                $result['deduplicated'] = true;
                $commandActionAlreadyLogged = true;
            } else {
                $character = cleanPlayerCharacter(is_array($arguments['character'] ?? null) ? $arguments['character'] : [], $accountId);
                $characterKey = 'character:' . (string) $character['id'];
                if (!validApplicationDomainKey($characterKey)) {
                    rejectOnlineCommand($connection, 400, 'Identifiant de fiche invalide.', 'invalid_character');
                }
                $records = array_replace($records, applicationDomainRecords($connection, ['roster', $characterKey]));
                $roster = applicationDomainPayload($records, 'roster');
                foreach (is_array($roster['characterTombstones'] ?? null) ? $roster['characterTombstones'] : [] as $entry) {
                    if (is_array($entry) && (string) ($entry['id'] ?? '') === (string) $character['id']) {
                        rejectOnlineCommand($connection, 409, 'Cette fiche a été supprimée par un administrateur et ne peut pas être recréée automatiquement.', 'character_deleted');
                    }
                }
                if (isset($records[$characterKey])) {
                    rejectOnlineCommand($connection, 409, 'Cette fiche existe déjà.', 'character_exists');
                }
                $order = is_array($roster['characterOrder'] ?? null) ? $roster['characterOrder'] : [];
                if (!in_array($character['id'], $order, true)) {
                    if (count($order) >= 1000) {
                        rejectOnlineCommand($connection, 409, 'Ce compte a atteint la limite de fiches de la table.', 'character_limit');
                    }
                    $order[] = $character['id'];
                }
                $roster['characterOrder'] = $order;
                queueOnlineDomainUpsert($pending, $records, 'roster', $roster);
                queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
                $result['character'] = visibleCharacter($character);
                if (is_array($receiptContext)) {
                    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
                        'kind' => 'character',
                        'characterName' => (string) ($character['name'] ?? ''),
                        'summary' => 'Crée une fiche',
                        'detail' => '',
                    ]);
                    onlineStorePersistentCommandReceipt(
                        $records, $pending, $receiptContext, 'character-create', $requestId, $accountId,
                        (string) ($action['id'] ?? ''), $characterKey, $requestSignature,
                        ['characterId' => (string) $character['id']]
                    );
                    $result['deduplicated'] = false;
                    $commandActionAlreadyLogged = true;
                }
            }
        } elseif ($command === 'character.recover-pdf') {
            $characterId = is_string($arguments['characterId'] ?? null) ? $arguments['characterId'] : '';
            $characterKey = 'character:' . $characterId;
            if (!validApplicationDomainKey($characterKey)) {
                rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
            }
            $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
            $character = applicationDomainPayload($records, $characterKey);
            if (empty($character['ownerPlayerId']) || ($character['sheetKind'] ?? '') === 'notes'
                || !$isGm && $character['ownerPlayerId'] !== $accountId) {
                rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
            }
            $recoveryScene = null;
            $activity = [];
            try {
                if (characterPdfRecoveryUsesScene($arguments['recovery'] ?? null)) {
                    $context = $arguments['recovery']['context'] ?? null;
                    $requested = $context['sceneId'] ?? '';
                    if (!is_string($requested) || !validApplicationDomainKey('scene:' . $requested)
                        || !is_string($context['combatId'] ?? null) || !$isGm && $requested !== $sceneId) {
                        rejectCharacterPdfRecovery(409, 'character_resources_changed');
                    }
                    $initiativeKey = 'initiative:' . $requested;
                    $records = array_replace($records, applicationDomainRecords($connection, ['scene:' . $requested, $initiativeKey, 'activity']));
                    if (!isset($records['scene:' . $requested])) rejectCharacterPdfRecovery(409, 'character_resources_changed');
                    $initiative = applicationDomainPayload($records, $initiativeKey);
                    $combatId = ($initiative['active'] ?? false) === true ? ($initiative['combatId'] ?? '') : '';
                    if ($context['combatId'] !== $combatId) rejectCharacterPdfRecovery(409, 'character_resources_changed');
                    $recoveryScene = ['id' => $requested, 'initiative' => $initiative];
                    $activity = applicationDomainPayload($records, 'activity');
                }
                $recovered = recoverApplicationCharacterFromPdf($character, $arguments, $recoveryScene, $activity['actionTimers'] ?? [], $isGm);
            } catch (CharacterResourceImportError $error) {
                rejectOnlineCommand($connection, $error->status, $error->getMessage(), $error->reason);
            }
            $timersChanged = $recoveryScene !== null && $recovered['timers'] !== ($activity['actionTimers'] ?? []);
            if ($timersChanged) {
                $activity['actionTimers'] = $recovered['timers'];
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            }
            if ($recovered['changed'] !== []) {
                $character = $recovered['character'];
                $character['_updatedAt'] = (int) floor(microtime(true) * 1000);
                if (isset($recovered['changed']['initiativeBonus'])) {
                    $modifier = -(int) $character['initiativeBonus'];
                    $formula = '1d100' . ($modifier > 0 ? '+' . $modifier : ($modifier < 0 ? (string) $modifier : ''));
                    foreach ($character['shortcuts'] ?? [] as $index => $shortcut) {
                        if (($shortcut['kind'] ?? '') === 'initiative') $character['shortcuts'][$index]['formula'] = $formula;
                    }
                }
                queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
                $tokenRecords = applicationCharacterTokenDomainRecords($connection, $characterId);
                $records = array_replace($records, $tokenRecords);
                $changedScenes = [];
                foreach ($tokenRecords as $tokenKey => $record) {
                    $token = synchronizeOnlineCharacterToken(applicationDomainPayload($records, $tokenKey), $character);
                    queueOnlineDomainUpsert($pending, $records, $tokenKey, $token);
                    $changedScenes[explode(':', $tokenKey, 3)[1]] = true;
                }
                if (isset($recovered['changed']['resources'])) {
                    foreach (array_keys($changedScenes) as $changedScene) onlineReconcileCarriedLightsForScene($connection, $records, $pending, $changedScene);
                }
            }
            if ($recovered['changed'] !== [] || $timersChanged) {
                onlineAppendPlayerAction($connection, $records, $pending, $identity, $recoveryScene['id'] ?? $sceneId, [
                    'kind' => 'character', 'characterName' => $character['name'], 'summary' => 'Reprend la fiche PDF',
                ]);
            }
            $result['character'] = visibleCharacter($character);
        } elseif ($command === 'character.patch' || $command === 'character.import-resources') {
            $resourceImport = $command === 'character.import-resources';
            $rawPatch = $arguments['patch'] ?? null;
            if (!$resourceImport && !$isGm && is_array($rawPatch) && array_key_exists('passiveAbilities', $rawPatch)) {
                rejectOnlineCommand($connection,403,'Seul le MJ ajoute les compétences passives.','passive_assignment_forbidden');
            }
            $characterId = trim((string) ($arguments['characterId'] ?? ''));
            $characterKey = 'character:' . $characterId;
            if (!validApplicationDomainKey($characterKey)) {
                rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
            }
            $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
            $character = applicationDomainPayload($records, $characterKey);
            if ($character === [] || ($character['ownerPlayerId'] ?? null) !== $accountId) {
                rejectOnlineCommand($connection, 403, 'Cette fiche ne vous appartient pas.', 'character_forbidden');
            }
            $patch = is_array($rawPatch) ? $rawPatch : [];
            if ($resourceImport) {
                try {
                    $changed = applicationCharacterResourceImport($character, $rawPatch, $arguments['expectedResources'] ?? null);
                } catch (CharacterResourceImportError $error) {
                    rejectOnlineCommand($connection, $error->status, $error->getMessage(), $error->reason);
                }
                if ($changed !== $character) {
                    $character = $changed;
                    $character['_updatedAt'] = (int) floor(microtime(true) * 1000);
                } else {
                    $patch = [];
                    $commandActionAlreadyLogged = true;
                }
                $command = 'character.patch';
            }
            if (array_key_exists('lore', $patch) && $patch['lore'] !== ($character['lore'] ?? '')) {
                rejectOnlineCommand($connection, 403, 'Le lore est en lecture seule.', 'readonly_character_lore');
            }
            foreach(['honorificTitles','fortune'] as $reserved)if(array_key_exists($reserved,$patch)&&canonicalApplicationDomainValue($patch[$reserved])!==canonicalApplicationDomainValue($character[$reserved]??null))rejectOnlineCommand($connection,403,'Seul le MJ peut modifier les titres honorifiques et la fortune.','gm_honors_required');
            $previousConditions = normalizeOnlineConditions($character['conditions'] ?? []);
            $legacyWholePatch = legacyWholePlayerCharacterPatch($patch);
            if ($legacyWholePatch && playerCharacterPatchChangesCurrent($character, $patch)) {
                rejectOnlineCommand(
                    $connection,
                    409,
                    'Une ancienne copie complète a été empêchée d’écraser la fiche en ligne. Modifiez puis enregistrez uniquement les champs voulus.',
                    'stale_full_character_patch'
                );
            }
            if (!$legacyWholePatch && !$resourceImport) {
                $statusToken=null;
                $statusTarget=null;
                $patch = mergeOnlineConditionPatch($connection,$character,$patch,static function(array $sheet,string $label)
                    use($connection,&$records,&$pending,$sceneId,$characterId,&$statusToken,&$statusTarget):bool {
                    if (applicationElementalSavingConditionLabel($label)===null) return false;
                    if ($statusTarget===null) {
                        $statusToken=onlineElementalConditionCharacterToken($connection,$records,$pending,$characterId,$sceneId);
                        if ($statusToken!==null && !isset($records['activity']) && !isset($pending['activity']))
                            $records=array_replace($records,applicationDomainRecords($connection,['activity']));
                        $statusTarget=$statusToken===null?$sheet:applicationElementalResistanceTarget($statusToken,
                            onlineAttackEnhancementState($connection,$records,$pending,$sceneId),$sceneId,$sheet);
                    }
                    return applicationElementalConditionSuppressed($statusTarget,$label)
                        || !empty(onlineElementalConditionApplication($connection,$records,$pending,$sceneId,$label,$statusTarget,$sheet,$statusToken)['success']);
                });
                $character = playerCharacterPatch($character, $patch);
            }
            if (!$resourceImport || $patch !== []) queueOnlineDomainUpsert($pending, $records, $characterKey, $character);
            $synchronizedFields = ['name', 'portrait', 'color', 'resources', 'conditions', 'armorCategory', 'armor', 'magicArmorCategory', 'magicArmor', 'elementalResistances', 'temporalPerception', 'visionDistance', 'darkVision', 'weaponText', 'weaponAttacks', 'stats', 'temporaryStats', 'fatigue', 'hitThreshold', 'abilities', 'initiativeBonus', 'linkedTokens', 'friendlyFire'];
            $synchronizedSceneIds = [];
            if (array_intersect(array_keys($patch), $synchronizedFields) !== []) {
                $tokenRecords = applicationCharacterTokenDomainRecords($connection, $characterId);
                $records = array_replace($records, $tokenRecords);
                foreach ($tokenRecords as $tokenKey => $record) {
                    $token = synchronizeOnlineCharacterToken(applicationDomainPayload($records, $tokenKey), $character);
                    queueOnlineDomainUpsert($pending, $records, $tokenKey, $token);
                    $segments = explode(':', (string) $tokenKey, 3);
                    if (count($segments) === 3) $synchronizedSceneIds[$segments[1]] = true;
                }
            }
            if (array_intersect(array_keys($patch), ['resources', 'healthOverride']) !== []) {
                foreach (array_keys($synchronizedSceneIds) as $synchronizedSceneId) {
                    onlineReconcileCarriedLightsForScene($connection, $records, $pending, (string) $synchronizedSceneId);
                }
            }
            if (array_key_exists('conditions', $patch)) {
                $nextConditions = normalizeOnlineConditions($character['conditions'] ?? []);
                foreach ([true => array_diff($nextConditions, $previousConditions), false => array_diff($previousConditions, $nextConditions)] as $added => $changedConditions) {
                    foreach ($changedConditions as $changedCondition) onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
                        'kind' => 'condition', 'characterName' => (string) ($character['name'] ?? 'Personnage'),
                        'summary' => ($added ? 'Ajoute l’effet ' : 'Retire l’effet ') . $changedCondition,
                        'detail' => (string) ($character['name'] ?? 'Personnage'),
                    ]);
                }
            }
            $result['character'] = visibleCharacter($character);
        } elseif (in_array($command, ['token.conditions.update', 'character.conditions.update'], true)) {
            if ($command === 'token.conditions.update' && !$isGm && ($table['tacticalSync']['paused'] ?? false) === true) rejectOnlineCommand($connection, 423, 'La table est temporairement verrouillée.', 'table_locked');
            $result = applyOnlineTokenConditionUpdate($connection, $records, $pending, $identity, $sceneId, $arguments, $isGm, $command === 'character.conditions.update');
        } elseif (in_array($command,['passage.create','passage.visibility','passage.edit','passage.link','passage.remove','passage.use'],true)) {
            $result=onlinePassageCommand($connection,$records,$pending,$identity,$command,$arguments);
            $commandActionAlreadyLogged=true;
        } elseif ($command === 'light.carry') {
            $result = applyOnlineLightCarryCommand($connection, $records, $pending, $table, $identity, $arguments, $isGm);
        } elseif ($command === 'token.mount') {
            $result = applyOnlineMountCommand($connection, $records, $pending, $table, $identity, $arguments, $isGm);
        } elseif ($command === 'door.interact') {
            try{$result=onlineInteractObstacleDoor($connection,$records,$pending,$table,$identity,$arguments,$isGm);}
            catch(RuntimeException $error){rejectOnlineCommand($connection,in_array($error->getCode(),[400,403,404,409,429],true)?$error->getCode():400,$error->getMessage(),'door_interaction_rejected');}
        } elseif ($command === 'rest.announce') {
            if (!$isGm) rejectOnlineCommand($connection, 403, 'Annonce de repos réservée au MJ.', 'gm_mode_required');
            $restSceneId = trim((string) ($arguments['sceneId'] ?? ''));
            $restId = trim((string) ($arguments['id'] ?? ''));
            $restTargets = $arguments['targets'] ?? null;
            if ($restSceneId === '' || $restSceneId !== $sceneId
                || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $restId) !== 1
                || !in_array($arguments['kind'] ?? null, ['short', 'long'], true)
                || !is_array($restTargets) || count($restTargets) < 1 || count($restTargets) > 40) {
                rejectOnlineCommand($connection, 400, 'Annonce de repos invalide.', 'invalid_rest_event');
            }
            $targets = [];
            foreach ($restTargets as $target) {
                if (!is_array($target) || !is_string($target['name'] ?? null)
                    || trim($target['name']) === '' || mb_strlen($target['name']) > 120
                    || !is_numeric($target['hp'] ?? null) || !is_numeric($target['mana'] ?? null)
                    || (float) $target['hp'] < 0 || (float) $target['mana'] < 0
                    || (float) $target['hp'] > 1000000000 || (float) $target['mana'] > 1000000000) {
                    rejectOnlineCommand($connection, 400, 'Récupérations de repos invalides.', 'invalid_rest_targets');
                }
                $targets[] = ['name' => trim($target['name']), 'hp' => (int) $target['hp'], 'mana' => (int) $target['mana']];
            }
            $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
            $activity = applicationDomainPayload($records, 'activity');
            $now = (int) floor(microtime(true) * 1000);
            $existing = array_values(array_filter(is_array($activity['restEvents'] ?? null) ? $activity['restEvents'] : [],
                static fn (mixed $entry): bool => is_array($entry) && (int) ($entry['expiresAt'] ?? 0) > $now));
            $prior = null;
            foreach ($existing as $entry) if (($entry['id'] ?? '') === $restId) { $prior = $entry; break; }
            $event = $prior ?? ['id' => $restId, 'sceneId' => $restSceneId, 'kind' => $arguments['kind'],
                'targets' => $targets, 'createdAt' => $now, 'expiresAt' => $now + 12000];
            if ($prior === null) {
                $activity['restEvents'] = array_slice([...$existing, $event], -10);
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            }
            $result['event'] = $event;
            $result['deduplicated'] = $prior !== null;
        } elseif ($command === 'tokens.layers') {
            $result = applyOnlineTokenLayersCommand($connection, $records, $pending, $arguments, $isGm);
            onlineReconcileCarriedLightsForScene($connection, $records, $pending, (string) ($result['sceneId'] ?? ''));
        } elseif ($command === 'tokens.transform') {
            $result = applyOnlineTokenGroupCommand($connection, $records, $pending, $arguments, $isGm);
            onlineReconcileCarriedLightsForScene($connection, $records, $pending, (string) ($result['sceneId'] ?? ''));
        } elseif ($command === 'token.reinforce') {
            $result = applyOnlineMonsterReinforcementCommand($connection, $records, $pending, $arguments, $identity, $isGm);
        } elseif ($command === 'token.clone') {
            if (!$isGm) {
                rejectOnlineCommand($connection, 403, 'La création de clones est réservée au MJ.', 'gm_mode_required');
            }
            $requestId = trim((string) ($arguments['requestId'] ?? ''));
            if ($requestId !== '' && preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
                rejectOnlineCommand($connection, 400, 'Référence de création de clone invalide.', 'invalid_token_clone_request');
            }
            $requestSignature = $requestId !== '' ? onlineTokenCloneRequestSignature($arguments) : '';
            $receiptContext = $requestId !== '' ? onlinePersistentCommandReceipt(
                $connection, $records, 'token-clone', $requestId, $accountId, $requestSignature, 'token_clone'
            ) : null;
            $receipt = is_array($receiptContext) ? $receiptContext['receipt'] : null;
            if (is_array($receipt)) {
                $cloneSceneId = trim((string) ($receipt['result']['sceneId'] ?? ''));
                $cloneId = trim((string) ($receipt['result']['tokenId'] ?? ''));
                $cloneKey = onlineTokenDomainKey($cloneSceneId, $cloneId);
                if ($cloneKey === '') {
                    rejectOnlineCommand($connection, 409, 'Le clone du reçu est introuvable.', 'token_clone_receipt_stale');
                }
                $records = array_replace($records, applicationDomainRecords($connection, [$cloneKey]));
                $clone = applicationDomainPayload($records, $cloneKey);
                if ($clone === []) {
                    rejectOnlineCommand($connection, 409, 'Le clone créé par cette requête n’existe plus.', 'token_clone_receipt_stale');
                }
                $result = [
                    'sceneId' => $cloneSceneId,
                    'token' => $clone,
                    'tokenDomain' => ['key' => $cloneKey, 'revision' => (int) ($records[$cloneKey]['revision'] ?? 0)],
                    'deduplicated' => true,
                ];
            } else {
                $result = applyOnlineTokenCloneCommand($connection, $records, $pending, $arguments, $isGm);
                if (is_array($receiptContext)) {
                    $clone = is_array($result['token'] ?? null) ? $result['token'] : [];
                    $cloneSceneId = (string) ($result['sceneId'] ?? '');
                    $cloneKey = onlineTokenDomainKey($cloneSceneId, $clone['id'] ?? '');
                    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $cloneSceneId, [
                        'kind' => 'token',
                        'characterName' => (string) ($clone['name'] ?? 'Pion'),
                        'summary' => 'Crée un clone',
                        'detail' => (string) ($clone['cloneSourceTokenId'] ?? ''),
                    ]);
                    onlineStorePersistentCommandReceipt(
                        $records, $pending, $receiptContext, 'token-clone', $requestId, $accountId,
                        (string) ($action['id'] ?? ''), $cloneKey, $requestSignature,
                        ['sceneId' => $cloneSceneId, 'tokenId' => (string) ($clone['id'] ?? '')]
                    );
                    $result['tokenDomain'] = [
                        'key' => $cloneKey,
                        'revision' => (int) ($records[$cloneKey]['revision'] ?? 0) + 1,
                    ];
                    $result['deduplicated'] = false;
                }
            }
            $commandActionAlreadyLogged = is_array($receiptContext);
        } elseif ($command === 'map.blood-tracking') {
            $result = onlineBloodTrackingCommand($connection, $records, $pending, $table, $identity, $arguments, $isGm);
            $commandActionAlreadyLogged = true;
        } elseif($command==='unit.friendly-fire') {
            $result=onlineSetFriendlyFire($connection,$records,$pending,$table,$identity,$arguments,$isGm);
        } elseif ($command === 'token.move') {
            if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true) {
                rejectOnlineCommand($connection, 423, 'La table est temporairement verrouillée.', 'table_locked');
            }
            $requestedSceneId = trim((string) ($arguments['sceneId'] ?? ''));
            if ($requestedSceneId === '' || (!$isGm && $requestedSceneId !== $sceneId)) {
                rejectOnlineCommand($connection, 409, 'La scène a changé avant la fin du déplacement.', 'stale_scene');
            }
            $moveSceneId = $requestedSceneId;
            if ($moveSceneId === '' || !validApplicationDomainKey('scene:' . $moveSceneId)) {
                rejectOnlineCommand($connection, 409, 'Aucune scène de combat active.', 'combat_required');
            }
            $tokenKey = onlineTokenDomainKey($moveSceneId, $arguments['tokenId'] ?? '');
            $initiativeKey = 'initiative:' . $moveSceneId;
            $mapKey = 'map:' . $moveSceneId;
            $indexKey = 'token-index:' . $moveSceneId;
            // The token, scene membership and current movement execution share this transaction.
            $records = array_replace($records, applicationDomainRecords($connection, [$tokenKey, $initiativeKey, $mapKey, $indexKey, 'activity']));
            $token = $tokenKey === '' ? [] : applicationDomainPayload($records, $tokenKey);
            $sceneOrder = applicationDomainPayload($records, $indexKey)['order'] ?? [];
            if ($token === [] || !is_array($sceneOrder) || !in_array($token['id'] ?? '', $sceneOrder, true)) {
                rejectOnlineCommand($connection, 403, 'Déplacement refusé.', 'token_forbidden');
            }
            $map = applicationDomainPayload($records, $mapKey);
            if (!$isGm && !onlineTokenOnActiveLayer($token, $map)) rejectOnlineCommand($connection, 409, 'Ce pion n’est plus sur le niveau actif.', 'stale_token_layer');
            if (!empty($arguments['layerId']) && $arguments['layerId'] !== onlineTokenLayerId($token, $map)) rejectOnlineCommand($connection, 409, 'Le pion a changé de niveau pendant le déplacement.', 'stale_token_layer');
            $sceneTokens = onlineSceneTokensForLights($connection, $records, $pending, $moveSceneId);
            $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
            $activeExecutions = $activity['abilityExecutions'] ?? [];
            $storedMovementToken = $token;
            $abilityMovementStep = applicationActiveAbilityMovementStep($activeExecutions,$moveSceneId,$token['id']);
            $mountedAbilityMovement=!empty($token['mountedOnTokenId'])&&$abilityMovementStep!==null;
            $movementBody=$mountedAbilityMovement?applicationAbilityMovementSource($token,['tokens'=>$sceneTokens],($abilityMovementStep['mountedMovement']??false)===true):$token;
            if($mountedAbilityMovement){$token=[...$token,'x'=>$movementBody['x'],'y'=>$movementBody['y'],'size'=>$movementBody['size']??40];unset($token['mountedOnTokenId'],$token['mountedAt']);}
            elseif(!empty($token['mountedOnTokenId']))rejectOnlineCommand($connection,409,'Descendez de la monture avant de déplacer le cavalier.','rider_mounted');
            $effectiveControllerId = onlineTokenControllerIdFromRecords($connection, $records, $mountedAbilityMovement&&($abilityMovementStep['mountedMovement']??false)===true?$movementBody:$token);
            $pilot = $effectiveControllerId === '' ? onlineMountPilot($sceneTokens, $mountedAbilityMovement&&($abilityMovementStep['mountedMovement']??false)===true?$movementBody:$token) : null;
            $movementControllerId = $pilot !== null ? onlineTokenControllerIdFromRecords($connection, $records, $pilot) : $effectiveControllerId;
            if (!$isGm && ($movementControllerId !== $accountId || ($token['hidden'] ?? false) === true)) {
                rejectOnlineCommand($connection, 403, 'Déplacement refusé.', 'token_forbidden');
            }
            $gmSilkWebPlacement = $isGm && empty($token['terrainBarrier']) && applicationIsSilkWeb($token);
            $abilityMoveLock=applicationAbilityMovementLock($activeExecutions,$moveSceneId,$token['id'],$sceneTokens,null,$activity['abilityMovementLeases']??[]);if($abilityMoveLock!==null)rejectOnlineCommand($connection,409,$abilityMoveLock['label'],'ability_movement_locked');
            if (!$gmSilkWebPlacement && (($token['immovable'] ?? false) === true||$mountedAbilityMovement&&($abilityMovementStep['mountedMovement']??false)===true&&($movementBody['immovable']??false)===true)) rejectOnlineCommand($connection, 409, 'Ce pion est inamovible.', 'token_immovable');
            if (!$isGm) {
                $records = array_replace($records, applicationDomainRecords($connection, ['devices']));
                $movingGroup = [$storedMovementToken];
                if ($mountedAbilityMovement && ($abilityMovementStep['mountedMovement'] ?? false) === true) {
                    $groupIds = array_fill_keys(applicationAbilityMovementTokenIds($storedMovementToken, ['tokens'=>$sceneTokens], true), true);
                    $movingGroup = array_filter($sceneTokens, static fn(array $mover): bool => isset($groupIds[$mover['id']]));
                }
                $resistanceState=null;
                foreach ($movingGroup as $mover) {
                    $resistanceTarget=null;
                    foreach (applicationDomainPayload($records, 'devices', dsEmpty())['timedConditions'] as $condition) {
                        if ($condition['sceneId'] !== $moveSceneId || empty($condition['blocksMovement']) || ($condition['remainingTurns'] ?? 0) <= 0
                            || ($condition['targetTokenId'] !== ($mover['id'] ?? '') && (!unitUsesCharacterSheet($mover) || ($condition['targetCharacterId'] ?? '') !== $mover['characterId']))) continue;
                        if (!applicationElementalConditionSuppressed($resistanceTarget??=applicationElementalResistanceTarget($mover,
                            $resistanceState??=onlineAttackEnhancementState($connection,$records,$pending,$moveSceneId),$moveSceneId), $condition['label'] ?? null))
                            rejectOnlineCommand($connection, 423, 'Ce pion est immobilisé jusqu’à la fin de son effet.', 'timed_immobilization');
                    }
                }
            }
            $initiative = applicationDomainPayload($records, $initiativeKey);
            if (!$isGm && ($initiative['active'] ?? false) === true) {
                $order = is_array($initiative['order'] ?? null) ? $initiative['order'] : [];
                $activeId = $order[(int) ($initiative['currentIndex'] ?? 0)] ?? null;
                $movementOverrides = is_array($initiative['movementOverrides'] ?? null) ? $initiative['movementOverrides'] : [];
                $movementOverride = ($movementOverrides[(string) ($token['id'] ?? '')] ?? false) === true;
                $pilotId = (string) ($pilot['id'] ?? '');
                if ($activeId !== ($token['id'] ?? null) && $activeId !== $pilotId && !$movementOverride
                    && ($pilotId === '' || ($movementOverrides[$pilotId] ?? false) !== true)) {
                    rejectOnlineCommand($connection, 403, 'Ce n’est pas le tour de ce token.', 'turn_required');
                }
            }
            $x = is_numeric($arguments['x'] ?? null) ? (float) $arguments['x'] : (float) ($token['x'] ?? 50);
            $y = is_numeric($arguments['y'] ?? null) ? (float) $arguments['y'] : (float) ($token['y'] ?? 50);
            $desired = [
                'x' => max(0.0, min(100.0, is_finite($x) ? $x : 50.0)),
                'y' => max(0.0, min(100.0, is_finite($y) ? $y : 50.0)),
            ];
            // MJ inspection can use a different floor without changing the broadcast.
            if ($isGm) {
                $moveLayerId = onlineTokenLayerId($token, $map);
                $map = array_replace($map, $map['layers'][$moveLayerId] ?? [], ['activeLayerId' => $moveLayerId]);
            }
            foreach($activeExecutions as $e)if(($e['status']??'')==='active'&&($e['sceneId']??'')===$moveSceneId&&($e['sourceTokenId']??'')===($token['id']??'')&&!empty($e['workflow']['steps'][$e['currentStepIndex']]['charge']))$arguments['assisted']=true;
            $freeObjectPlacement = $gmSilkWebPlacement || $isGm && applicationIsRectangularObstacle($token);
            $occlusion = $freeObjectPlacement ? null : applicationActiveMapOcclusionState($map, $sceneTokens);
            $resolved = $freeObjectPlacement ? [...$desired,'blocked'=>false] : ($isGm && ($arguments['assisted'] ?? false) !== true ? applicationResolveGmTokenPlacement(
                $occlusion['walls'],
                ['x' => (float) ($token['x'] ?? 50), 'y' => (float) ($token['y'] ?? 50)],
                $desired,
                $token['size'] ?? 40,
                $occlusion['naturalWidth'],
                $occlusion['naturalHeight']
            ) : null);
            // Player darkness checks cannot be disabled by omitting a hint.
            // Assisted MJ moves follow this token's POV; editor placement stays free.
            if (!$freeObjectPlacement && (!$isGm || ($arguments['assisted'] ?? false) === true)) {
                if ($isGm) {
                    $character = applicationDomainPayload($records, 'character:' . ($token['characterId'] ?? ''));
                    $character = $character !== [] ? $character : null;
                    $origins = [[
                        'x' => $token['x'] ?? 50,
                        'y' => $token['y'] ?? 50,
                        'visionDistance' => onlineTokenVisionDistance($token, $character),
                        'darkVision' => onlineTokenDarkVision($token, $character),
                        'source' => 'token',
                    ]];
                    $visible = onlineVisiblePathPointTester(applicationActiveMapFogState($map), applicationComputeVisionMask($occlusion, $origins, $map['gridSize'] ?? 50));
                } else $visible = onlineMapMovementVisibility($connection, $records, $map, $accountId, $moveSceneId, $sceneTokens);
                $resolved = findApplicationVisibleTokenPath($occlusion['walls'], ['x' => (float) ($token['x'] ?? 50), 'y' => (float) ($token['y'] ?? 50)], $desired,
                    (float) ($token['size'] ?? 40), (float) $occlusion['naturalWidth'], (float) $occlusion['naturalHeight'], $visible,65536,onlineVisiblePathPointTester(applicationActiveMapFogState($map),['enabled'=>false]));
                $result['path'] = $resolved['path'];
                $result['pathReason'] = $resolved['reason'] ?? null;
                $result['adjustedDestination'] = ($resolved['adjusted'] ?? false) === true;
            }
            if(!$freeObjectPlacement&&(!$isGm||($arguments['separate']??false)===true||($arguments['assisted']??false)===true)&&!($mountedAbilityMovement&&(float)$token['x']===(float)$resolved['x']&&(float)$token['y']===(float)$resolved['y'])){
                $resolved=separateOnlineTokenPosition($token,$resolved,$map,$sceneTokens,(!$isGm||($arguments['assisted']??false)===true)?$visible:null);
                if($resolved['separated']??false){$result['path']=$resolved['path']??null;$result['adjustedDestination']=true;}
            }
            $positionChanged = (float) ($token['x'] ?? 50) !== (float) $resolved['x']
                || (float) ($token['y'] ?? 50) !== (float) $resolved['y'];
            if ($positionChanged && $gmSilkWebPlacement) {
                $token = [...$token, 'x' => $resolved['x'], 'y' => $resolved['y'], '_movedAt' => (int) floor(microtime(true) * 1000)];
                $placement = prepareApplicationDomainUpsert($tokenKey, $token, $records[$tokenKey], allowSilkWebPlacement: true);
                if ($placement !== null) $pending[$tokenKey] = $placement;
            } elseif ($positionChanged) {
                try {
                    $executions = recordApplicationComplexAbilityMovement($activeExecutions, ['sceneId' => $moveSceneId, 'layerId' => onlineTokenLayerId($token, $map), 'source' => $token, 'destination' => $resolved, 'path' => $resolved['path'] ?? null, 'map' => $map, 'tokens'=>$sceneTokens, 'now' => (int) floor(microtime(true) * 1000)]);
                } catch (ApplicationComplexAbilityException $error) { rejectOnlineCommand($connection, $error->httpStatus, $error->getMessage(), $error->errorCode); }
                if ($executions !== $activeExecutions) { $activity['abilityExecutions'] = $executions; queueOnlineDomainUpsert($pending, $records, 'activity', $activity); }
                $mapWithTokens = [...$map,'tokens'=>$sceneTokens];
                $opportunities=applicationMovementAvoidsOpportunity($executions,$moveSceneId,$token['id'])?[]:onlineOpportunityRequests($connection,$records,$pending,$mapWithTokens,$token,$token,$resolved,$resolved['path']??null,$moveSceneId);
                if($opportunities!==[]){$deviceStore=$pending['devices']['payload']??applicationDomainPayload($records,'devices',dsEmpty());if(count($deviceStore['pendingRolls'])+count($opportunities)>1000)rejectOnlineCommand($connection,429,'Traitez les réactions en attente avant ce déplacement.','opportunity_queue_full');$deviceStore['pendingRolls']=[...$deviceStore['pendingRolls'],...$opportunities];queueOnlineDomainUpsert($pending,$records,'devices',$deviceStore);}
                $trapState=onlineDeviceSelectScene(onlineDeviceState($connection,$records,$pending),$moveSceneId);$trapState['map']=$mapWithTokens;
                if(queueItemTrapPassages($trapState,$token,$token,$resolved,$resolved['path']??null,static fn($prefix)=>$prefix.'-'.randomToken(16)))queueOnlineDomainUpsert($pending,$records,'items',$trapState['items']);
                $movingIds=$mountedAbilityMovement?applicationAbilityMovementTokenIds($storedMovementToken,$mapWithTokens,($abilityMovementStep['mountedMovement']??false)===true):[$token['id'],...array_column(onlineMountedRiders($sceneTokens,$token),'id')];
                $movedIds = array_fill_keys($movingIds, true);
                $contactStarts = [];
                foreach ($sceneTokens as $moved) {
                    $movedId = $moved['id'];
                    if (!isset($movedIds[$movedId])) continue;
                    $contactBody = applicationTokenSpatialFootprint($moved,$mapWithTokens);
                    $contactStarts[$movedId] = ['x'=>$contactBody['x'],'y'=>$contactBody['y']];
                    $moved['x']=$resolved['x'];$moved['y']=$resolved['y'];$moved['_movedAt']=(int)floor(microtime(true)*1000);
                    if($mountedAbilityMovement&&($abilityMovementStep['mountedMovement']??false)!==true&&$movedId===$storedMovementToken['id'])unset($moved['mountedOnTokenId'],$moved['mountedAt']);
                    queueOnlineDomainUpsert($pending,$records,onlineTokenDomainKey($moveSceneId,$movedId),$moved);
                    if($movedId===$storedMovementToken['id'])$token=$moved;
                }
            }
            if($positionChanged&&!$gmSilkWebPlacement)foreach($movingIds as$movedId){$moved=$pending[onlineTokenDomainKey($moveSceneId,$movedId)]['payload']??null;if($moved!==null)onlineContactZoneMovement($connection,$records,$pending,$identity,$moveSceneId,$moved,$contactStarts[$movedId],$resolved,$resolved['path']??[]);}
            $result['token'] = $pending[$tokenKey]['payload']??$token;
            $result['blockedByWall'] = $resolved['blocked'];
            $result['positionChanged'] = $positionChanged;
            $result['tokenDomain'] = [
                'key' => $tokenKey,
                'revision' => (int) ($records[$tokenKey]['revision'] ?? 0) + ($positionChanged ? 1 : 0),
            ];
        } elseif ($command === 'ability.cooldown.start') {
            $result = onlineStartAbilityCooldown($connection, $records, $pending, $identity, $arguments, $isGm);
        } elseif ($command === 'ability.resolve') {
            $result = onlineResolveAbilityCasting($connection, $records, $pending, $table, $identity, $arguments, $isGm);
        } elseif ($command === 'ability.mixture') {
            try { $result = onlineExperimentalMixture($connection, $records, $pending, $table, $identity, $arguments, $isGm); }
            catch (RuntimeException $error) {
                if (!in_array($error->getCode(), [400, 403, 404, 409, 423, 429], true)) throw $error;
                rejectOnlineCommand($connection, $error->getCode(), $error->getMessage(), 'experimental_mixture_rejected');
            }
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'ability.use') {
            $result = onlineUseAbility($connection, $records, $pending, $table, $identity, $arguments, $isGm);
        } elseif ($command === 'ability.check.respond') {
            $result = onlineRespondStatCheck($connection, $records, $pending, $table, $identity, $arguments, $isGm);
        } elseif ($command === 'stat.duel.start') {
            try { $result = onlineStartStatDuel($connection,$records,$pending,$table,$identity,$arguments,$isGm); }
            catch (RuntimeException $error) {
                if (!in_array($error->getCode(),[400,403,404,409,423,429],true)) throw $error;
                rejectOnlineCommand($connection,$error->getCode(),$error->getMessage(),'stat_duel_rejected');
            }
        } elseif ($plannedStrikes) {
            $result = onlineExecutePlannedStrikes($connection, $records, $pending, $table, $identity, $arguments, $isGm);
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'ability.complex') {
            $result = onlineUseComplexAbility($connection, $records, $pending, $table, $identity, $arguments, $isGm);
        } elseif ($command === 'token.resource.adjust') {
            $result = onlineAdjustTokenResource($connection, $records, $pending, $table, $identity, $arguments, $isGm, $sceneId);
        } elseif ($command === 'rest.recover') {
            $result = onlineRecoverRest($connection, $records, $pending, $table, $identity, $arguments);
        } elseif ($command === 'action.undo') {
            if (!$isGm) rejectOnlineCommand($connection, 403, 'L’annulation d’une action est réservée au MJ.', 'gm_required');
            $requestId = trim((string) ($arguments['requestId'] ?? ''));
            $actionId = trim((string) ($arguments['actionId'] ?? ''));
            if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1
                || preg_match('/^action-[A-Za-z0-9_-]{12,120}$/D', $actionId) !== 1) {
                rejectOnlineCommand($connection, 400, 'Référence d’annulation invalide.', 'invalid_action_undo');
            }
            $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
            $activity = applicationDomainPayload($records, 'activity');
            $actions = is_array($activity['playerActions'] ?? null) ? array_values($activity['playerActions']) : [];
            $actionIndex = findEntryIndex($actions, $actionId);
            if ($actionIndex < 0) {
                rejectOnlineCommand($connection, 404, 'Cette action n’est plus disponible dans l’historique.', 'action_missing');
            }
            $action = is_array($actions[$actionIndex] ?? null) ? $actions[$actionIndex] : [];
            if(!empty($action['combatActionId'])){try{$result=onlineUndoCombatAction($connection,$records,$pending,$identity,$arguments);}catch(RuntimeException $e){rejectOnlineCommand($connection,in_array($e->getCode(),[400,403,404,409],true)?$e->getCode():409,$e->getMessage(),'combat_undo_refused');}}
            elseif (is_array($action['undo'] ?? null)) {
                $undo = $action['undo'];
                if ((string) ($undo['requestId'] ?? '') !== $requestId || (string) ($undo['actorId'] ?? '') !== $accountId) {
                    rejectOnlineCommand($connection, 409, 'Cette action a déjà été annulée.', 'action_already_undone');
                }
                $result['action'] = $action;
                $result['appliedDelta'] = onlineResourceNumber($undo['appliedDelta'] ?? 0);
                $result['current'] = onlineResourceNumber($undo['current'] ?? 0);
                $result['maximum'] = onlineResourceNumber($undo['maximum'] ?? 0);
                $result['deduplicated'] = true;
            } else {
                $operation = is_array($action['operation'] ?? null) ? $action['operation'] : [];
                $originalDelta = onlineResourceNumber($operation['appliedDelta'] ?? 0);
                if (($operation['kind'] ?? '') !== 'resource-adjust' || $originalDelta == 0) {
                    rejectOnlineCommand($connection, 409, 'Cette action n’a pas d’effet de ressource annulable.', 'action_not_undoable');
                }
                $adjustment = applyOnlineTokenResourceAdjustment(
                    $connection,
                    $records,
                    $pending,
                    (string) ($operation['sceneId'] ?? ''),
                    $operation['tokenId'] ?? '',
                    (string) ($operation['resource'] ?? ''),
                    -$originalDelta,
                    $accountId,
                    true,
                    (string) ($operation['characterId'] ?? ''),
                    true
                );
                $undo = [
                    'requestId' => $requestId,
                    'actorId' => $accountId,
                    'actorName' => substr((string) ($identity['display_name'] ?? 'MJ'), 0, 120),
                    'requestedDelta' => -$originalDelta,
                    'appliedDelta' => onlineResourceNumber($adjustment['appliedDelta']),
                    'current' => onlineResourceNumber($adjustment['current']),
                    'maximum' => onlineResourceNumber($adjustment['maximum']),
                    'createdAt' => gmdate('c'),
                ];
                $action['undo'] = $undo;
                $actions[$actionIndex] = $action;
                $activity['playerActions'] = $actions;
                combatUndoRestoreManualImpactBleeding($activity, $operation);
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
                onlineAppendPlayerAction($connection, $records, $pending, $identity, (string) ($operation['sceneId'] ?? ''), [
                    'kind' => 'undo',
                    'targetName' => (string) ($action['targetName'] ?? ''),
                    'summary' => 'Annule : ' . (string) ($action['summary'] ?? 'Action de ressource'),
                    'detail' => (onlineResourceNumber($adjustment['appliedDelta']) > 0 ? '+' : '') . onlineResourceNumber($adjustment['appliedDelta']) . ' '
                        . (($operation['resource'] ?? '') === 'mana' ? 'mana' : 'PV') . ' · nouvelle valeur '
                        . onlineResourceNumber($adjustment['current']) . '/' . onlineResourceNumber($adjustment['maximum']),
                ]);
                $updatedActivity = is_array($pending['activity']['payload'] ?? null)
                    ? $pending['activity']['payload']
                    : $activity;
                $updatedActions = is_array($updatedActivity['playerActions'] ?? null)
                    ? array_values($updatedActivity['playerActions'])
                    : [];
                if (findEntryIndex($updatedActions, $actionId) < 0) {
                    if (count($updatedActions) >= XAR_PLAYER_ACTION_MAXIMUM) array_pop($updatedActions);
                    $updatedActions[] = $action;
                    $updatedActivity['playerActions'] = $updatedActions;
                    queueOnlineDomainUpsert($pending, $records, 'activity', $updatedActivity);
                }
                $result['action'] = $action;
                $result['appliedDelta'] = onlineResourceNumber($adjustment['appliedDelta']);
                $result['current'] = onlineResourceNumber($adjustment['current']);
                $result['maximum'] = onlineResourceNumber($adjustment['maximum']);
                $result['deduplicated'] = false;
            }
        } elseif ($command === 'token.attack') {
            $result = onlineDispatchTargetAttack($connection, $records, $pending, $table, $identity, $arguments, $isGm,
                ['sceneId'=>$sceneId,'mechanicsApplied'=>$mechanicsApplied,'mechanicsAbility'=>$mechanicsAbility,'mechanicsStrikePosition'=>$mechanicsStrikePosition]);
        } elseif ($command === 'token.attack.area.resolve') {
            try {
                $result = onlineResolveAreaCastGate($connection, $records, $pending, $identity, $arguments, $isGm);
            } catch (OnlineAreaGateMovementConflict $error) {
                rejectOnlineCommand($connection, 409, $error->getMessage(), 'area_gate_refused',
                    ['areaGateMovement'=>$error->movement]);
            } catch (RuntimeException $error) {
                rejectOnlineCommand($connection, in_array($error->getCode(), [400,403,404,409,429], true) ? $error->getCode() : 400,
                    $error->getMessage(), 'area_gate_refused');
            }
            if (onlineWantsTotalOpposition($result['attack']['areaGate'] ?? [])) {
                $result = onlineResolveTotalOppositionResults($connection, $records, $pending, $result, $isGm);
            }
        } elseif ($command === 'token.attack.oppose') {
            $result = onlinePerformAttackOpposition($connection, $records, $pending, $identity, $arguments, $isGm, $sceneId);
        } elseif ($command === 'token.attack.area.oppose') {
            $result = onlinePerformAreaOppositions($connection, $records, $pending, $identity, $arguments, $isGm, $sceneId);
        } elseif ($command === 'token.attack.series') {
            $result = onlinePerformAttackSeries($connection, $records, $pending, $identity, $arguments, $sceneId);
        } elseif ($command === 'token.attack.resolve') {
            if (!$isGm) rejectOnlineCommand($connection, 403, 'La validation des dégâts est réservée au MJ.', 'gm_required');
            $decision = $arguments['decision'] ?? null;
            if (!is_string($decision) || !in_array($decision, ['approve', 'reject'], true)) {
                rejectOnlineCommand($connection, 400, 'Décision d’attaque invalide.', 'invalid_attack_decision');
            }
            if ($decision === 'approve' && ($arguments['confirmed'] ?? false) !== true) {
                rejectOnlineCommand($connection, 400, 'Cochez explicitement la validation du résultat ou de la perte de PV.', 'attack_confirmation_required');
            }
            if (array_key_exists('attackIds', $arguments)) {
                $ids = $arguments['attackIds'];
                if ($decision !== 'approve' || array_key_exists('attackId', $arguments)
                    || !is_array($ids) || !array_is_list($ids) || count($ids) < 1 || count($ids) > 100
                    || count(array_filter($ids, static fn($id): bool => is_string($id) && preg_match('/^attack-[A-Za-z0-9_-]{12,80}$/D', $id) === 1)) !== count($ids)
                    || count(array_unique($ids)) !== count($ids)) {
                    rejectOnlineCommand($connection, 400, 'La liste des dégâts à confirmer est invalide.', 'invalid_attack_group');
                }
                $result = onlineResolveAutomaticAttackGroup($connection, $records, $pending, $identity, $ids);
            } else {
                $attackId = trim((string) ($arguments['attackId'] ?? ''));
                if (preg_match('/^attack-[A-Za-z0-9_-]{12,80}$/D', $attackId) !== 1) {
                    rejectOnlineCommand($connection, 400, 'Référence d’attaque invalide.', 'invalid_attack');
                }
                $result = onlineResolvePendingAttackDecision($connection, $records, $pending, $identity, $attackId, $decision);
            }
        } elseif ($command === 'ping') {
            $records = array_replace($records, applicationDomainRecords($connection, ['activity', 'map:' . $sceneId]));
            $activity = applicationDomainPayload($records, 'activity');
            $pingLayerId = onlineTokenLayerId([], applicationDomainPayload($records, 'map:' . $sceneId));
            if ((isset($arguments['sceneId']) && $arguments['sceneId'] !== $sceneId) || (isset($arguments['layerId']) && $arguments['layerId'] !== $pingLayerId)) rejectOnlineCommand($connection, 409, 'La scène ou le niveau du signal a changé.', 'stale_ping_context');
            $now = (int) floor(microtime(true) * 1000);
            $requestId = trim((string) ($arguments['requestId'] ?? ''));
            if ($requestId !== '' && preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
                rejectOnlineCommand($connection, 400, 'Référence de signal invalide.', 'invalid_ping_request');
            }
            $pingRequestSignature = onlinePingRequestSignature($sceneId, $pingLayerId, $arguments);
            $receipts = array_values(array_filter(
                is_array($activity['pingReceipts'] ?? null) ? $activity['pingReceipts'] : [],
                static fn (mixed $entry): bool => is_array($entry) && (int) ($entry['expiresAt'] ?? 0) > $now
            ));
            $receipt = null;
            if ($requestId !== '') {
                foreach ($receipts as $entry) {
                    if ((string) ($entry['requestId'] ?? '') === $requestId
                        && (string) ($entry['accountId'] ?? '') === $accountId
                        && is_array($entry['ping'] ?? null)) {
                        $storedSignature = (string) ($entry['requestSignature'] ?? '');
                        $legacySignature = onlinePingRequestSignature(
                            (string) ($entry['ping']['sceneId'] ?? ''),
                            (string) ($entry['ping']['layerId'] ?? ''),
                            $entry['ping']
                        );
                        if (!hash_equals($storedSignature !== '' ? $storedSignature : $legacySignature, $pingRequestSignature)) {
                            rejectOnlineCommand($connection, 409, 'Cette référence désigne un autre signal.', 'ping_request_mismatch');
                        }
                        $receipt = $entry;
                        break;
                    }
                }
            }
            $ping = is_array($receipt['ping'] ?? null) ? $receipt['ping'] : [
                'id' => 'ping-' . randomToken(9),
                'x' => max(0.0, min(100.0, (float) ($arguments['x'] ?? 50))),
                'y' => max(0.0, min(100.0, (float) ($arguments['y'] ?? 50))),
                'sceneId' => $sceneId !== '' ? $sceneId : null,
                'layerId' => onlineTokenLayerId([], applicationDomainPayload($records, 'map:' . $sceneId)),
                'createdAt' => $now,
                'expiresAt' => $now + 4200,
                'author' => $isGm ? 'MJ' : (string) $identity['display_name'],
                'color' => $isGm ? '#ffd782' : '#8d72cb',
                'requestId' => $requestId,
            ];
            $pings = array_values(array_filter(
                is_array($activity['mapPings'] ?? null) ? $activity['mapPings'] : [],
                static fn (mixed $entry): bool => is_array($entry) && (int) ($entry['expiresAt'] ?? 0) > $now
            ));
            if ($receipt === null) {
                $activity['mapPings'] = [...array_slice($pings, -19), $ping];
                if ($requestId !== '') {
                    $receipts[] = [
                        'requestId' => $requestId,
                        'accountId' => $accountId,
                        'requestSignature' => $pingRequestSignature,
                        'expiresAt' => $now + 30_000,
                        'ping' => $ping,
                    ];
                }
            } else {
                $activity['mapPings'] = $pings;
                $result['deduplicated'] = true;
            }
            $activity['pingReceipts'] = array_slice($receipts, -256);
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            $result['ping'] = $ping;
        } elseif ($command === 'token.initiative.batch') {
            $result = onlineGmInitiativeBatch($connection, $records, $pending, $table, $identity, $arguments);
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'token.roll' && (($arguments['frenzy'] ?? false) === true || applicationIsPerceptionRoll($arguments))) {
            $result = onlineGmTacticalRoll($connection, $records, $pending, $table, $identity, $arguments);
            $commandActionAlreadyLogged = true;
        } elseif ($command === 'token.roll' && ($arguments['kind'] ?? '') === 'ability') {
            $result = onlineSimpleAbilityRoll($connection, $records, $pending, $table, $identity, $arguments, $isGm);
        } elseif ($command === 'token.roll' && ($isGm || applicationRequestsSpecialSuccess($arguments) || in_array($arguments['kind'] ?? '', ['custom-stat', 'custom-damage'], true))) {
            if (!$isGm && in_array($arguments['kind']??'',['custom-stat','custom-damage'],true)) rejectOnlineCommand($connection, 403, 'Ces jets tactiques personnalisés sont réservés au MJ.', 'gm_required');
            $result = onlineGmTacticalRoll($connection, $records, $pending, $table, $identity, $arguments, true);
        } elseif ($command === 'token.roll') {
            $requestId = trim((string) ($arguments['requestId'] ?? ''));
            if ($requestId !== '' && preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
                rejectOnlineCommand($connection, 400, 'Référence de jet invalide.', 'invalid_token_roll_request');
            }
            $requestSignature = $requestId !== '' ? onlinePlayerTokenRollRequestSignature($sceneId, $arguments) : '';
            $receiptContext = $requestId !== '' ? onlinePersistentCommandReceipt(
                $connection, $records, 'token-roll', $requestId, $accountId, $requestSignature, 'token_roll'
            ) : null;
            $receipt = is_array($receiptContext) ? $receiptContext['receipt'] : null;
            if (is_array($receipt)) {
                $result = [...$receipt['result'], 'deduplicated' => true];
                $commandActionAlreadyLogged = true;
            } else {
            if (array_key_exists('sceneId', $arguments) && (string) ($arguments['sceneId'] ?? '') !== $sceneId) {
                rejectOnlineCommand($connection, 409, 'La scène a changé. Rouvrez le jet.', 'stale_scene');
            }
            if (array_key_exists('layerId', $arguments)) {
                $records = array_replace($records, applicationDomainRecords($connection, ['map:' . $sceneId]));
                if ($arguments['layerId'] !== onlineTokenLayerId([], applicationDomainPayload($records, 'map:' . $sceneId))) {
                    rejectOnlineCommand($connection, 409, 'Le niveau a changé. Rouvrez le jet.', 'stale_token_layer');
                }
            }
            $tokenId = trim((string) ($arguments['tokenId'] ?? ''));
            $characterId = trim((string) ($arguments['characterId'] ?? ''));
            $tokenKey = '';
            $initiativeKey = 'initiative:' . $sceneId;
            $indexKey = 'token-index:' . $sceneId;
            if ($tokenId !== '') {
                if ($sceneId === '') {
                    rejectOnlineCommand($connection, 409, 'Aucune scène de combat active.', 'combat_required');
                }
                $tokenKey = onlineTokenDomainKey($sceneId, $tokenId);
                $records = array_replace($records, applicationDomainRecords($connection, [$tokenKey, $initiativeKey, $indexKey, 'activity', 'map:' . $sceneId]));
                $token = $tokenKey === '' ? [] : applicationDomainPayload($records, $tokenKey);
                if ($token !== [] && !onlineTokenOnActiveLayer($token, applicationDomainPayload($records, 'map:' . $sceneId))) rejectOnlineCommand($connection, 409, 'Ce pion n’est plus sur le niveau actif.', 'stale_token_layer');
                $effectiveControllerId = $token === [] ? '' : onlineTokenControllerIdFromRecords($connection, $records, $token);
                if ($token === [] || $effectiveControllerId !== $accountId || ($token['hidden'] ?? false) === true) {
                    rejectOnlineCommand($connection, 403, 'Ce token ne vous appartient pas.', 'token_forbidden');
                }
                $owner = applicationAbilityCastingOwner($token);
                if ($owner['characterId'] !== '') {
                    $characterKey = 'character:' . $owner['characterId'];
                    if (!isset($records[$characterKey])) {
                        $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
                    }
                    $character = applicationDomainPayload($records, $characterKey);
                    if ($character !== []) $token = synchronizeOnlineCharacterToken($token, $character);
                }
            } else {
                $characterKey = 'character:' . $characterId;
                if ($characterId === '' || !validApplicationDomainKey($characterKey)) {
                    rejectOnlineCommand($connection, 403, 'Ce personnage ne vous appartient pas.', 'character_forbidden');
                }
                $records = array_replace($records, applicationDomainRecords($connection, [$characterKey, 'activity']));
                $character = applicationDomainPayload($records, $characterKey);
                if ($character === [] || ($character['ownerPlayerId'] ?? null) !== $accountId) {
                    rejectOnlineCommand($connection, 403, 'Ce personnage ne vous appartient pas.', 'character_forbidden');
                }
                $token = synchronizeOnlineCharacterToken(['characterId' => $characterId], $character);
                $token['controllerPlayerId'] = $accountId;
                $token['name'] = trim((string) ($character['name'] ?? '')) !== ''
                    ? (string) $character['name'] : 'Personnage';
                $token['damageDice'] = '';
            }
            $kind = in_array(($arguments['kind'] ?? ''), ['coin', 'luck', 'stat', 'hit', 'initiative', 'damage', 'ability', 'custom'], true)
                ? (string) $arguments['kind'] : 'custom';
            onlineAssertConcealmentRollSource($connection, $arguments, $token, $tokenKey,
                applicationDomainPayload($records, $indexKey));
            $label = 'Test personnalisé';
            $formula = '1d100';
            $threshold = null;
            $modifier = 0;
            $resultModifier = 0;
            $modifierMode = 'threshold';
            $rollMode = onlineRollModeForKind($arguments['rollMode'] ?? 'normal', $kind);
            if ($kind === 'coin') { $label = 'Pile ou face'; $formula = '1d2';
            } elseif ($kind === 'luck') {
                $label = 'Chance';
                $formula = '1d100';
                $threshold = onlineUnitLuckThreshold($connection, $records, $pending, $token);
            } elseif ($kind === 'stat') {
                $statId = (string) ($arguments['statId'] ?? '');
                $stats = onlineEnhancedStatRows($connection,$records,$pending,$token,$sceneId,statId:$statId);
                $statIndex = findEntryIndex($stats, $statId);
                if ($statIndex < 0 || !is_numeric($stats[$statIndex]['value'] ?? null)) {
                    rejectOnlineCommand($connection, 404, 'Cette statistique n’existe plus sur le token.', 'token_stat_missing');
                }
                $threshold = max(0, min(100, (int) $stats[$statIndex]['value']));
                $normalizedModifier = normalizeOnlineD100Modifier($arguments['modifier'] ?? 0);
                $modifierMode = ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold';
                $modifier = $modifierMode === 'threshold' ? $normalizedModifier : 0;
                $resultModifier = $modifierMode === 'result' ? $normalizedModifier : 0;
                $label = substr(trim((string) ($stats[$statIndex]['label'] ?? 'Statistique')), 0, 120);
                $formula = '1d100' . ($resultModifier !== 0 ? ($resultModifier > 0 ? '+' : '') . (string) $resultModifier : '');
            } elseif ($kind === 'hit') {
                $threshold = normalizeOnlineD100Difficulty($token['hitThreshold'] ?? null);
                if ($threshold === null) {
                    rejectOnlineCommand($connection, 400, 'La difficulté de Touché n’est pas renseignée sur ce personnage.', 'token_hit_missing');
                }
                $normalizedModifier = normalizeOnlineD100Modifier($arguments['modifier'] ?? 0);
                $modifierMode = ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold';
                $modifier = $modifierMode === 'threshold' ? $normalizedModifier : 0;
                $resultModifier = $modifierMode === 'result' ? $normalizedModifier : 0;
                $label = 'Touché';
                $blindAttackPenalty = applicationBlindAttackPenalty($token);
                $modifier -= $blindAttackPenalty;
                $resultModifier = normalizeOnlineD100Modifier($resultModifier + $blindAttackPenalty);
                $formula = '1d100' . ($resultModifier !== 0 ? ($resultModifier > 0 ? '+' : '') . (string) $resultModifier : '');
            } elseif ($kind === 'initiative') {
                $bonus=-applicationEffectiveInitiativeBonus($token,onlineAttackEnhancementState($connection,$records,$pending,$sceneId??onlineActiveSceneId($table)),$sceneId??onlineActiveSceneId($table));
                $label = 'Initiative';
                $formula = '1d100' . ($bonus >= 0 ? '+' : '') . $bonus;
            } elseif ($kind === 'damage') {
                $label = 'Dégâts';
                $formula = substr(str_replace(' ', '', (string) ($token['damageDice'] ?? '')), 0, 80);
                if ($formula === '') {
                    rejectOnlineCommand($connection, 400, 'Les dégâts de ce token ne sont pas renseignés.', 'token_damage_missing');
                }
            } elseif ($kind === 'ability') {
                $abilities = normalizeOnlineAbilities($token['abilities'] ?? []);
                $abilityIndex = findEntryIndex($abilities, (string) ($arguments['abilityId'] ?? ''));
                if ($abilityIndex < 0) {
                    rejectOnlineCommand($connection, 404, 'Cette capacité n’existe plus sur le token.', 'token_ability_missing');
                }
                $modifier = normalizeOnlineD100Modifier($arguments['modifier'] ?? 0);
                $label = (string) $abilities[$abilityIndex]['name'];
                $formula = (string) $abilities[$abilityIndex]['formula']
                    . ($modifier !== 0 ? ($modifier > 0 ? '+' : '') . (string) $modifier : '');
                if (strlen($formula) > 100) {
                    rejectOnlineCommand($connection, 400, 'La formule modifiée dépasse la limite autorisée.', 'invalid_roll');
                }
            } else {
                $label = substr(trim((string) ($arguments['label'] ?? 'Test personnalisé')), 0, 120);
                $formula = substr(str_replace(' ', '', (string) ($arguments['formula'] ?? '1d100')), 0, 80);
                if ($label === '') {
                    rejectOnlineCommand($connection, 400, 'Donnez un intitulé au jet.', 'invalid_roll_label');
                }
            }
            $passiveSource = $tokenKey === '' ? $character : $token;
            try{$passiveSpec=applicationApplyPassiveStatRoll(['kind'=>$kind,'statId'=>$arguments['statId']??'','label'=>$label,'formula'=>$formula,'modifier'=>$modifier,'resultModifier'=>$resultModifier,'modifierMode'=>$modifierMode,'rollMode'=>$rollMode],$passiveSource,$arguments,onlineAttackEnhancementState($connection,$records,$pending,$sceneId));}
            catch(RuntimeException $error){rejectOnlineCommand($connection,$error->getCode()?:400,$error->getMessage(),'passive_roll_option_refused');}
            $label=$passiveSpec['label'];$formula=$passiveSpec['formula'];$modifier=$passiveSpec['modifier'];$resultModifier=$passiveSpec['resultModifier'];$modifierMode=$passiveSpec['modifierMode'];$rollMode=applicationOverdriveRollMode($token,$pending['activity']['payload']??applicationDomainPayload($records,'activity'),$sceneId,(string)($arguments['statId']??''),$passiveSpec['rollMode']);
            $rollLayerId = $tokenKey !== ''
                ? onlineTokenLayerId($token, applicationDomainPayload($records, 'map:' . $sceneId))
                : '';
            $rollCharacterId = applicationAbilityCastingOwner($token)['characterId'];
            $authoritySignature = $requestId !== '' ? onlinePlayerTokenRollAuthoritySignature(
                $sceneId,
                $rollLayerId,
                $tokenId,
                $rollCharacterId,
                $kind,
                $label,
                $formula,
                $threshold,
                $modifier,
                $resultModifier,
                $modifierMode,
                $rollMode
            ) : '';
                try {
                    $eligibleD100 = in_array($kind, ['stat', 'luck'], true);
                    $rolled = onlineRollFormulaWithMode(
                        $formula,
                        $rollMode,
                        in_array($kind, ['stat', 'hit', 'luck'], true) ? $threshold : null,
                        in_array($kind, ['stat', 'hit'], true) ? $modifier : 0,
                        $eligibleD100
                    );
                } catch (InvalidArgumentException $error) {
                    rejectOnlineCommand($connection, 400, $error->getMessage(), 'invalid_roll');
                }
                $outcome = in_array($kind, ['stat', 'hit'], true)
                    ? classifyOnlineD100Outcome($rolled['rawD100'] ?? null, $threshold, $modifier, $resultModifier, $kind === 'stat', $kind === 'stat',applicationRollCriticalFailureProtected($token,$pending['activity']['payload']??applicationDomainPayload($records,'activity'),$sceneId))
                    : ($kind === 'luck' ? classifyOnlineD100Outcome($rolled['rawD100'] ?? null, $threshold,0,0,true,false,applicationRollCriticalFailureProtected($token,$pending['activity']['payload']??applicationDomainPayload($records,'activity'),$sceneId)) : null);
                if ($outcome !== null && in_array($kind, ['stat', 'hit'], true)) {
                    $outcome['resultCustomized'] = $modifierMode === 'result';
                }
                if ($outcome !== null && $kind === 'stat') {
                    $fatigue = onlineStatFatigueDetails($token, (string) ($arguments['statId'] ?? ''), $character ?? null, $stats[$statIndex]['timedBonus'] ?? 0);
                    if ($fatigue !== null) $outcome['fatigue'] = $fatigue;
                }
                applyOnlineD100ResultToRoll($rolled, $outcome);
                onlineRecordCharacterLuckD100($connection, $records, $pending, $identity, $rollCharacterId, $rolled, in_array($kind, ['damage', 'ability'], true));
                $roll = onlineRollEntry($identity, $rolled, $label, (string) ($token['name'] ?? 'Token'), $outcome);
                if ($kind === 'damage') $roll = onlineDamageRollPresentation([...$roll,'rollKind'=>'damage']);
                onlineAwardNaturalJoker($connection,$records,$pending,$token,$roll,$outcome,$sceneId);
                $roll['diceAppearance'] = onlineDiceAppearance($token, true, $character ?? null);
                if ($tokenKey !== '' && !in_array($kind, ['damage', 'ability'], true)) {
                    $roll['mapEvent'] = ['kind' => 'roll', 'sceneId' => $sceneId, 'layerId' => onlineTokenLayerId($token, applicationDomainPayload($records, 'map:' . $sceneId)),
                        'tokenId' => $tokenId, 'anchorTokenId' => $tokenId, 'value' => $outcome['result'] ?? $rolled['total'],
                        'label' => $label, 'diceAppearance' => $roll['diceAppearance'], 'tone' => $outcome['code'] ?? 'normal'];
                }
                $roll = onlineConcealmentRoll($records, $pending, $tokenKey, $arguments, $roll);
                $activity = applicationDomainPayload($records, 'activity');
                $rolls = is_array($activity['rolls'] ?? null) ? $activity['rolls'] : [];
                array_unshift($rolls, $roll);
                $activity['rolls'] = array_slice($rolls, 0, 100);
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
                $initiativeUpdated = false;
                if ($tokenKey !== '' && $kind === 'initiative' && ($table['tacticalSync']['paused'] ?? false) !== true) {
                    onlineRecordTokenInitiative($connection, $records, $pending, $sceneId, $token, $rolled['total']);
                    $initiativeUpdated = true;
                }
                $result['roll'] = $roll;
                $result['initiativeUpdated'] = $initiativeUpdated;
                if (is_array($receiptContext)) {
                    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
                        'kind' => 'roll', ...(($roll['rollOptionId'] ?? '') === 'concealment'
                            ? ['characterName'=>$roll['characterName'], 'summary'=>'Dissimulation'] : applicationRollActivityFields($roll)),
                    ]);
                    onlineStorePersistentCommandReceipt(
                        $records, $pending, $receiptContext, 'token-roll', $requestId, $accountId,
                        (string) ($action['id'] ?? ''), $tokenKey !== '' ? $tokenKey : $characterKey,
                        $requestSignature, ['roll' => $roll, 'initiativeUpdated' => $initiativeUpdated],
                        $authoritySignature
                    );
                    $result['deduplicated'] = false;
                    $commandActionAlreadyLogged = true;
                }
            }
        } elseif ($command === 'roll') {
            $requestId = trim((string) ($arguments['requestId'] ?? ''));
            if ($requestId !== '' && preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
                rejectOnlineCommand($connection, 400, 'Référence de raccourci invalide.', 'invalid_shortcut_roll_request');
            }
            $requestSignature = $requestId !== '' ? onlineShortcutRollRequestSignature($sceneId, $arguments) : '';
            $receiptContext = $requestId !== '' ? onlinePersistentCommandReceipt(
                $connection, $records, 'shortcut-roll', $requestId, $accountId, $requestSignature, 'shortcut_roll'
            ) : null;
            $receipt = is_array($receiptContext) ? $receiptContext['receipt'] : null;
            if (is_array($receipt)) {
                $result = [...$receipt['result'], 'deduplicated' => true];
                $commandActionAlreadyLogged = true;
            } else {
            if (array_key_exists('sceneId', $arguments) && (string) ($arguments['sceneId'] ?? '') !== $sceneId) {
                rejectOnlineCommand($connection, 409, 'La scène du raccourci a changé.', 'stale_scene');
            }
            $characterId = trim((string) ($arguments['characterId'] ?? ''));
            $characterKey = 'character:' . $characterId;
            if (!validApplicationDomainKey($characterKey)) {
                rejectOnlineCommand($connection, 403, 'Ce personnage ne vous appartient pas.', 'character_forbidden');
            }
            $records = array_replace($records, applicationDomainRecords($connection, [$characterKey, 'activity']));
            $character = applicationDomainPayload($records, $characterKey);
            if ($character === [] || ($character['ownerPlayerId'] ?? null) !== $accountId) {
                rejectOnlineCommand($connection, 403, 'Ce personnage ne vous appartient pas.', 'character_forbidden');
            }
            $shortcuts = is_array($character['shortcuts'] ?? null) ? $character['shortcuts'] : [];
            $shortcutIndex = findEntryIndex($shortcuts, (string) ($arguments['shortcutId'] ?? ''));
            if ($shortcutIndex < 0) {
                rejectOnlineCommand($connection, 404, 'Raccourci de jet introuvable.', 'shortcut_missing');
            }
            $shortcut = $shortcuts[$shortcutIndex];
            $kind = (string) ($shortcut['kind'] ?? 'roll');
            $formula = (string) ($shortcut['formula'] ?? '1d100');
            $rollMode = 'normal';
            if ($kind === 'initiative') {
                $modifier=-applicationEffectiveInitiativeBonus($character,onlineAttackEnhancementState($connection,$records,$pending,onlineActiveSceneId($table)),onlineActiveSceneId($table));
                $formula = '1d100' . ($modifier === 0 ? '' : ($modifier > 0 ? '+' : '') . $modifier);
            }
            $authoritySignature = $requestId !== '' ? onlineShortcutRollAuthoritySignature(
                $sceneId, $characterId, $shortcut, $formula, $rollMode
            ) : '';
                try {
                    $rolled = onlineRollFormulaWithMode($formula, $rollMode);
                } catch (InvalidArgumentException $error) {
                    rejectOnlineCommand($connection, 400, $error->getMessage(), 'invalid_roll');
                }
                $outcome = classifyOnlineD100Outcome($rolled['rawD100'] ?? null, null, 0, 0, false);
                onlineRecordCharacterLuckD100($connection, $records, $pending, $identity, $characterId, $rolled, $kind === 'damage');
                $roll = onlineRollEntry(
                    $identity,
                    $rolled,
                    (string) ($shortcut['label'] ?? 'Jet'),
                    (string) ($character['name'] ?? 'Personnage'),
                    $outcome
                );
                if ($kind === 'damage') $roll = onlineDamageRollPresentation([...$roll,'rollKind'=>'damage']);
                $activity = applicationDomainPayload($records, 'activity');
                $rolls = is_array($activity['rolls'] ?? null) ? $activity['rolls'] : [];
                array_unshift($rolls, $roll);
                $activity['rolls'] = array_slice($rolls, 0, 100);
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
                $initiativeUpdated = false;
                if ($kind === 'initiative' && $sceneId !== '' && ($table['tacticalSync']['paused'] ?? false) !== true) {
                    $initiativeKey = 'initiative:' . $sceneId;
                    $indexKey = 'token-index:' . $sceneId;
                    $records = array_replace($records, applicationDomainRecords($connection, [$initiativeKey, $indexKey]));
                    $records = onlineSceneTokenRecords($connection, $sceneId, $records);
                    $controlledTokenKey = '';
                    $controlledToken = [];
                    foreach ($records as $key => $record) {
                        if (!str_starts_with($key, 'token:' . $sceneId . ':')) {
                            continue;
                        }
                        $candidate = applicationDomainPayload($records, $key);
                        if (($candidate['characterId'] ?? null) === $characterId
                            && onlineEffectiveTokenControllerId($candidate, [$characterId => $accountId]) === $accountId
                            && ($candidate['hidden'] ?? false) !== true) {
                            $controlledTokenKey = $key;
                            $controlledToken = $candidate;
                            break;
                        }
                    }
                    if ($controlledTokenKey !== '') {
                        $controlledToken['initiative'] = $rolled['total'];
                        $controlledToken['_updatedAt'] = (int) floor(microtime(true) * 1000);
                        $recordsForSort = $records;
                        $recordsForSort[$controlledTokenKey] = [...$records[$controlledTokenKey], 'payload' => $controlledToken];
                        $initiative = applicationDomainPayload($records, $initiativeKey);
                        $order = is_array($initiative['order'] ?? null) ? $initiative['order'] : [];
                        $currentTokenId = ($initiative['active'] ?? false) === true
                            ? ($order[(int) ($initiative['currentIndex'] ?? 0)] ?? null) : null;
                        if (!in_array($controlledToken['id'], $order, true)) {
                            $order[] = $controlledToken['id'];
                        }
                        $prepared = sortedOnlineInitiativeOrder($order, $recordsForSort, $sceneId);
                        $initiative['order'] = $order;
                        $initiative = applicationSetPreparedInitiativeOrder($initiative, $prepared, $currentTokenId);
                        $initiative['_updatedAt'] = (int) floor(microtime(true) * 1000);
                        queueOnlineDomainUpsert($pending, $records, $controlledTokenKey, $controlledToken);
                        queueOnlineDomainUpsert($pending, $records, $initiativeKey, $initiative);
                        $initiativeUpdated = true;
                    }
                }
                $result['roll'] = $roll;
                $result['initiativeUpdated'] = $initiativeUpdated;
                if (is_array($receiptContext)) {
                    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, [
                        'kind' => 'roll', ...applicationRollActivityFields($roll),
                    ]);
                    onlineStorePersistentCommandReceipt(
                        $records, $pending, $receiptContext, 'shortcut-roll', $requestId, $accountId,
                        (string) ($action['id'] ?? ''), $characterKey, $requestSignature,
                        ['roll' => $roll, 'initiativeUpdated' => $initiativeUpdated], $authoritySignature
                    );
                    $result['deduplicated'] = false;
                    $commandActionAlreadyLogged = true;
                }
            }
        } elseif ($command === 'timer.create') {
            $requestId = trim((string) ($arguments['requestId'] ?? ''));
            if ($requestId !== '' && preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) {
                rejectOnlineCommand($connection, 400, 'Référence de création de minuteur invalide.', 'invalid_timer_create_request');
            }
            $timerSceneId = trim((string) ($arguments['sceneId'] ?? $sceneId));
            $requestSignature = $requestId !== '' ? onlineTimerCreateRequestSignature($timerSceneId, $arguments) : '';
            $receiptContext = $requestId !== '' ? onlinePersistentCommandReceipt(
                $connection, $records, 'timer-create', $requestId, $accountId, $requestSignature, 'timer_create'
            ) : null;
            $receipt = is_array($receiptContext) ? $receiptContext['receipt'] : null;
            if (is_array($receipt)) {
                $timerId = trim((string) ($receipt['result']['timerId'] ?? ''));
                $activity = $receiptContext['activity'];
                $timers = is_array($activity['actionTimers'] ?? null) ? array_values($activity['actionTimers']) : [];
                $timerIndex = findEntryIndex($timers, $timerId);
                if ($timerIndex < 0 || (string) ($timers[$timerIndex]['ownerPlayerId'] ?? '') !== $accountId) {
                    rejectOnlineCommand($connection, 409, 'Le minuteur créé par cette requête n’existe plus.', 'timer_create_receipt_stale');
                }
                $result['timer'] = $timers[$timerIndex] + ['ownedByYou' => true];
                $result['deduplicated'] = true;
                $commandActionAlreadyLogged = true;
            } else {
                if (($table['tacticalSync']['paused'] ?? false) === true) {
                    rejectOnlineCommand($connection, 423, 'Les minuteurs sont verrouillés pendant la préparation du MJ.', 'table_locked');
                }
                if ($timerSceneId === '' || $timerSceneId !== $sceneId) {
                    rejectOnlineCommand($connection, 409, 'Commencez un combat avant d’ajouter une recharge.', 'combat_required');
                }
                $characterId = trim((string) ($arguments['characterId'] ?? ''));
                $characterKey = 'character:' . $characterId;
                $initiativeKey = 'initiative:' . $timerSceneId;
                $records = array_replace($records, applicationDomainRecords($connection, [$characterKey, $initiativeKey, 'activity']));
                $initiative = applicationDomainPayload($records, $initiativeKey);
                if (($initiative['active'] ?? false) !== true) {
                    rejectOnlineCommand($connection, 409, 'Commencez un combat avant d’ajouter une recharge.', 'combat_required');
                }
                $character = validApplicationDomainKey($characterKey) ? applicationDomainPayload($records, $characterKey) : [];
                if ($character === [] || ($character['ownerPlayerId'] ?? null) !== $accountId) {
                    rejectOnlineCommand($connection, 403, 'Ce personnage ne vous appartient pas.', 'character_forbidden');
                }
                $label = substr(trim((string) ($arguments['label'] ?? '')), 0, 120);
                if ($label === '') {
                    rejectOnlineCommand($connection, 400, 'Donnez un nom à l’action.', 'invalid_timer');
                }
                $round = max(1, (int) ($initiative['round'] ?? 1));
                $cooldown = max(1, min(999, (int) ($arguments['cooldown'] ?? 1)));
                $timer = [
                    'id' => 'timer-' . randomToken(9), 'sceneId' => $timerSceneId, 'label' => $label,
                    'cooldown' => $cooldown, 'usedRound' => $round, 'readyRound' => $round + $cooldown,
                    'ownerPlayerId' => $accountId, 'characterId' => $character['id'],
                    'ownerLabel' => $character['name'] ?? (string) $identity['display_name'],
                    'visibility' => ($arguments['visibility'] ?? '') === 'public' ? 'public' : 'private',
                    'createdAt' => gmdate('c'), 'updatedAt' => gmdate('c'),
                ];
                $activity = applicationDomainPayload($records, 'activity');
                $timers = is_array($activity['actionTimers'] ?? null) ? $activity['actionTimers'] : [];
                if (count($timers) >= 300) {
                    rejectOnlineCommand($connection, 409, 'La table a atteint sa limite de minuteurs.', 'timer_limit');
                }
                array_unshift($timers, $timer);
                $activity['actionTimers'] = $timers;
                queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
                $result['timer'] = $timer + ['ownedByYou' => true];
                if (is_array($receiptContext)) {
                    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $timerSceneId, [
                        'kind' => 'timer',
                        'characterName' => (string) ($timer['ownerLabel'] ?? ''),
                        'summary' => 'Ajoute une action en recharge',
                        'detail' => (string) $timer['label'],
                    ]);
                    onlineStorePersistentCommandReceipt(
                        $records, $pending, $receiptContext, 'timer-create', $requestId, $accountId,
                        (string) ($action['id'] ?? ''), 'activity', $requestSignature,
                        ['timerId' => (string) $timer['id']]
                    );
                    $result['deduplicated'] = false;
                    $commandActionAlreadyLogged = true;
                }
            }
        } elseif ($command === 'timer.update' || $command === 'timer.delete') {
            if (($table['tacticalSync']['paused'] ?? false) === true) {
                rejectOnlineCommand($connection, 423, 'Les minuteurs sont verrouillés pendant la préparation du MJ.', 'table_locked');
            }
            $keys = ['activity'];
            if ($sceneId !== '') {
                $keys[] = 'initiative:' . $sceneId;
            }
            $records = array_replace($records, applicationDomainRecords($connection, $keys));
            $initiative = $sceneId === '' ? [] : applicationDomainPayload($records, 'initiative:' . $sceneId);
            if ($command === 'timer.update' && ($sceneId === '' || ($initiative['active'] ?? false) !== true)) {
                rejectOnlineCommand($connection, 409, 'Commencez un combat avant de réutiliser une recharge.', 'combat_required');
            }
            $activity = applicationDomainPayload($records, 'activity');
            $timers = is_array($activity['actionTimers'] ?? null) ? $activity['actionTimers'] : [];
            $index = findEntryIndex($timers, (string) ($arguments['timerId'] ?? ''));
            $weaponReset=$index>=0&&($timers[$index]['kind']??'')==='weapon-turn-limit'&&$isGm&&$command==='timer.delete';
            if ($index < 0 || !$weaponReset&&($isGm||($timers[$index]['ownerPlayerId'] ?? null) !== $accountId)
                || ($command === 'timer.update' && (string) ($timers[$index]['sceneId'] ?? '') !== $sceneId)) {
                rejectOnlineCommand($connection, 403, 'Ce rappel ne vous appartient pas.', 'timer_forbidden');
            }
            if (($timers[$index]['kind']??'')==='weapon-turn-limit'&&!$weaponReset)rejectOnlineCommand($connection,403,'Seul le MJ peut réinitialiser une limite d’arme.','weapon_timer_gm_required');
            if (!empty($timers[$index]['abilityId'])&&!$weaponReset) rejectOnlineCommand($connection, 403, 'La recharge de cette compétence est gérée par son lancement et les rounds.', 'ability_timer_managed');
            if ($command === 'timer.update') {
                $round = max(1, (int) ($initiative['round'] ?? 1));
                $readyRound = max(1, (int) ($timers[$index]['readyRound']
                    ?? ((int) ($timers[$index]['usedRound'] ?? $round) + max(1, (int) ($timers[$index]['cooldown'] ?? 1)))));
                if ($round < $readyRound) {
                    rejectOnlineCommand(
                        $connection,
                        409,
                        'Cette action reste en recharge jusqu’au round ' . $readyRound . '.',
                        'timer_not_ready'
                    );
                }
            }
            if ($command === 'timer.delete') {
                $deleted = $timers[$index];
                array_splice($timers, $index, 1);
                $result['timer'] = ['id' => $deleted['id']];
                $deletedTimerId = (string) ($deleted['id'] ?? '');
                $timerTombstones = array_values(array_filter(
                    is_array($activity['actionTimerTombstones'] ?? null) ? $activity['actionTimerTombstones'] : [],
                    static fn (mixed $entry): bool => !is_array($entry)
                        || (string) ($entry['id'] ?? '') !== $deletedTimerId
                ));
                if ($deletedTimerId !== '') {
                    $timerTombstones[] = ['id' => $deletedTimerId, 'deletedAt' => gmdate('c')];
                }
                $activity['actionTimerTombstones'] = array_slice($timerTombstones, -1000);
            } else {
                $timers[$index]['usedRound'] = $round;
                $timers[$index]['readyRound'] = $round + max(1, (int) ($timers[$index]['cooldown'] ?? 1));
                $timers[$index]['updatedAt'] = gmdate('c');
                $result['timer'] = $timers[$index] + ['ownedByYou' => true];
            }
            $activity['actionTimers'] = $timers;
            queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        } elseif (($command === 'character.delete' && !$isGm)
            || ($command === 'admin.character.delete' && $isGm && (bool) ($identity['can_administrate'] ?? false))) {
            $selfDelete = $command === 'character.delete';
            $characterId = trim((string) ($arguments['characterId'] ?? ''));
            $ownerPlayerId = $selfDelete
                ? $accountId
                : trim((string) ($arguments['ownerPlayerId'] ?? ''));
            $characterKey = 'character:' . $characterId;
            if (!validApplicationDomainKey($characterKey)
                || preg_match('/^[A-Za-z0-9_-]{8,128}$/D', $ownerPlayerId) !== 1) {
                rejectOnlineCommand($connection, 404, 'Fiche introuvable.', 'character_missing');
            }
            $records = array_replace($records, applicationDomainRecords($connection, ['roster', 'activity', 'detached-combat', $characterKey]));
            $character = applicationDomainPayload($records, $characterKey);
            if ($character === []) {
                rejectOnlineCommand($connection, 404, 'Fiche introuvable.', 'character_missing');
            }
            if ((string) ($character['ownerPlayerId'] ?? '') !== $ownerPlayerId) {
                rejectOnlineCommand($connection, 409, 'La fiche n’appartient plus au profil sélectionné.', 'character_owner_changed');
            }
            $characterTokenRecords = applicationCharacterTokenDomainRecords($connection, $characterId);
            $records = array_replace($records, $characterTokenRecords);
            $tokenIdsByScene = [];
            $removedTokenIds = [];
            foreach ($characterTokenRecords as $tokenKey => $tokenRecord) {
                $segments = explode(':', (string) $tokenKey, 3);
                if (count($segments) !== 3) {
                    continue;
                }
                $tokenIdsByScene[$segments[1]] ??= [];
                $tokenIdsByScene[$segments[1]][] = $segments[2];
                $removedTokenIds[$segments[2]] = true;
            }
            $combatKeys = [];
            foreach (array_keys($tokenIdsByScene) as $affectedSceneId) {
                $combatKeys[] = 'token-index:' . $affectedSceneId;
                $combatKeys[] = 'initiative:' . $affectedSceneId;
                $combatKeys[] = 'presentation:' . $affectedSceneId;
            }
            if ($combatKeys !== []) {
                $records = array_replace($records, applicationDomainRecords($connection, $combatKeys));
            }
            $roster = applicationDomainPayload($records, 'roster');
            $roster['characterOrder'] = array_values(array_filter(
                is_array($roster['characterOrder'] ?? null) ? $roster['characterOrder'] : [],
                static fn (mixed $id): bool => (string) $id !== $characterId
            ));
            $tombstones = array_values(array_filter(
                is_array($roster['characterTombstones'] ?? null) ? $roster['characterTombstones'] : [],
                static fn (mixed $entry): bool => !is_array($entry) || (string) ($entry['id'] ?? '') !== $characterId
            ));
            $deletedAt = gmdate('c');
            $tombstones[] = [
                'id' => $characterId,
                'ownerPlayerId' => (string) ($character['ownerPlayerId'] ?? ''),
                'deletedAt' => $deletedAt,
            ];
            $roster['characterTombstones'] = array_slice($tombstones, -2000);
            queueOnlineDomainUpsert($pending, $records, 'roster', $roster);
            $removedTokenCount = 0;
            foreach ($tokenIdsByScene as $affectedSceneId => $tokenIds) {
                $removedTokenCount += count($tokenIds);
                $indexKey = 'token-index:' . $affectedSceneId;
                if (isset($records[$indexKey])) {
                    $index = applicationDomainPayload($records, $indexKey, ['order' => []]);
                    $removedIds = array_fill_keys(array_map('strval', $tokenIds), true);
                    $index['order'] = array_values(array_filter(
                        is_array($index['order'] ?? null) ? $index['order'] : [],
                        static fn (mixed $id): bool => !isset($removedIds[(string) $id])
                    ));
                    queueOnlineDomainUpsert($pending, $records, $indexKey, $index);
                }
                $initiativeKey = 'initiative:' . $affectedSceneId;
                if (isset($records[$initiativeKey])) {
                    queueOnlineDomainUpsert(
                        $pending,
                        $records,
                        $initiativeKey,
                        removeOnlineTokenIdsFromInitiative(applicationDomainPayload($records, $initiativeKey), $tokenIds)
                    );
                }
                $presentationKey = 'presentation:' . $affectedSceneId;
                if (isset($records[$presentationKey])) {
                    queueOnlineDomainUpsert(
                        $pending,
                        $records,
                        $presentationKey,
                        removeOnlineCharacterFromCombat(applicationDomainPayload($records, $presentationKey), $characterId, $tokenIds)
                    );
                }
            }
            if (isset($records['detached-combat'])) {
                queueOnlineDomainUpsert(
                    $pending,
                    $records,
                    'detached-combat',
                    removeOnlineCharacterFromCombat(applicationDomainPayload($records, 'detached-combat'), $characterId)
                );
            }
            foreach (array_keys($characterTokenRecords) as $tokenKey) {
                queueOnlineDomainDelete($pending, $records, $tokenKey);
            }
            foreach ($tokenIdsByScene as $affectedSceneId => $tokenIds) {
                onlineReconcileCarriedLightsForScene($connection, $records, $pending, (string) $affectedSceneId, $tokenIds);
            }
            $removedTimerCount = 0;
            if (isset($records['activity'])) {
                $activity = applicationDomainPayload($records, 'activity');
                $activityChanged = false;
                $removedAttackRequestIds = [];
                $pendingAttacks = is_array($activity['pendingAttacks'] ?? null) ? array_values($activity['pendingAttacks']) : [];
                $retainedPendingAttacks = array_values(array_filter(
                    $pendingAttacks,
                    static function (mixed $attack) use ($removedTokenIds, &$removedAttackRequestIds): bool {
                        if (!is_array($attack)) return true;
                        $removed = isset($removedTokenIds[(string) ($attack['sourceTokenId'] ?? '')])
                            || isset($removedTokenIds[(string) ($attack['targetTokenId'] ?? '')]);
                        if ($removed && trim((string) ($attack['requestId'] ?? '')) !== '') {
                            $removedAttackRequestIds[(string) $attack['requestId']] = true;
                        }
                        return !$removed;
                    }
                ));
                if (count($retainedPendingAttacks) !== count($pendingAttacks)) {
                    $activity['pendingAttacks'] = $retainedPendingAttacks;
                    $activityChanged = true;
                }
                $attackReceipts = is_array($activity['attackReceipts'] ?? null) ? array_values($activity['attackReceipts']) : [];
                $retainedAttackReceipts = array_values(array_filter(
                    $attackReceipts,
                    static function (mixed $receipt) use ($removedTokenIds, $removedAttackRequestIds): bool {
                        if (!is_array($receipt)) return true;
                        $attack = is_array($receipt['attack'] ?? null) ? $receipt['attack'] : [];
                        return !isset($removedAttackRequestIds[(string) ($receipt['requestId'] ?? '')])
                            && !isset($removedTokenIds[(string) ($attack['sourceTokenId'] ?? '')])
                            && !isset($removedTokenIds[(string) ($attack['targetTokenId'] ?? '')]);
                    }
                ));
                if (count($retainedAttackReceipts) !== count($attackReceipts)) {
                    $activity['attackReceipts'] = $retainedAttackReceipts;
                    $activityChanged = true;
                }
                $timerCountBefore = count($activity['actionTimers'] ?? []);
                $removedByScene = array_map(static fn(array $ids): array => array_fill_keys($ids, true), $tokenIdsByScene);
                $activity = applicationPruneRemovedTokenAbilityTimers($activity, $removedByScene, $deletedAt);
                $timers = is_array($activity['actionTimers'] ?? null) ? $activity['actionTimers'] : [];
                $removedTimerCount = $timerCountBefore - count($timers);
                $activityChanged = $activityChanged || $removedTimerCount > 0;
                $removedTimers = array_values(array_filter(
                    $timers,
                    static fn (mixed $timer): bool => is_array($timer) && (string) ($timer['characterId'] ?? '') === $characterId
                ));
                if ($removedTimers !== []) {
                    $removedTimerCount += count($removedTimers);
                    $removedTimerIds = array_fill_keys(array_map(
                        static fn (array $timer): string => (string) ($timer['id'] ?? ''),
                        $removedTimers
                    ), true);
                    unset($removedTimerIds['']);
                    $activity['actionTimers'] = array_values(array_filter(
                        $timers,
                        static fn (mixed $timer): bool => !is_array($timer)
                            || (string) ($timer['characterId'] ?? '') !== $characterId
                    ));
                    $timerTombstones = array_values(array_filter(
                        is_array($activity['actionTimerTombstones'] ?? null) ? $activity['actionTimerTombstones'] : [],
                        static fn (mixed $entry): bool => !is_array($entry)
                            || !isset($removedTimerIds[(string) ($entry['id'] ?? '')])
                    ));
                    foreach (array_keys($removedTimerIds) as $timerId) {
                        $timerTombstones[] = ['id' => $timerId, 'deletedAt' => $deletedAt];
                    }
                    $activity['actionTimerTombstones'] = array_slice($timerTombstones, -1000);
                    $activityChanged = true;
                }
                if ($activityChanged) queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
            }
            onlineDeleteCharacterLuck($connection, $records, $pending, $characterId);
            queueOnlineDomainDelete($pending, $records, $characterKey);
            $result['character'] = [
                'id' => $characterId,
                'name' => $character['name'] ?? 'Fiche supprimée',
                'ownerPlayerId' => $ownerPlayerId,
                'deletedAt' => $deletedAt,
                'removedTokens' => $removedTokenCount,
                'removedTimers' => $removedTimerCount,
            ];
        } else {
            rejectOnlineCommand($connection, 400, 'Commande d’état inconnue ou refusée.', 'command_rejected');
        }

        if (!$commandActionAlreadyLogged && !$isGm && !in_array($command, ['ensure-player', 'preferences.update', 'token.conditions.update', 'character.conditions.update', 'light.carry', 'token.mount', 'token.resource.adjust', 'token.attack', 'token.attack.oppose'], true)) {
            $loggedAction = null;
            $abilityRollAlreadyLogged = $command === 'token.roll' && ($arguments['kind'] ?? '') === 'ability';
            if (!$abilityRollAlreadyLogged && in_array($command, ['roll', 'token.roll'], true) && ($result['deduplicated'] ?? false) !== true && is_array($result['roll'] ?? null) && (($result['roll']['visibility'] ?? '') === 'public' || ($result['roll']['revealed'] ?? false) === true)) {
                $loggedRoll = $result['roll'];
                $loggedAction = ['kind' => 'roll', ...applicationRollActivityFields($loggedRoll)];
            } elseif (in_array($command, ['timer.create', 'timer.update', 'timer.delete'], true) && is_array($result['timer'] ?? null)) {
                $loggedAction = [
                    'kind' => 'timer',
                    'characterName' => (string) ($result['timer']['ownerLabel'] ?? ''),
                    'summary' => $command === 'timer.create' ? 'Ajoute une action en recharge' : ($command === 'timer.update' ? 'Réutilise une action en recharge' : 'Supprime une action en recharge'),
                    'detail' => (string) ($result['timer']['label'] ?? $result['timer']['id'] ?? ''),
                ];
            } elseif (in_array($command, ['character.create', 'character.patch', 'character.delete'], true) && is_array($result['character'] ?? null)) {
                $otherFields = array_values(array_diff(array_keys(is_array($arguments['patch'] ?? null) ? $arguments['patch'] : []), ['conditions', 'conditionsBase', 'healthOverride']));
                if ($command !== 'character.patch' || $otherFields !== []) $loggedAction = [
                    'kind' => 'character',
                    'characterName' => (string) ($result['character']['name'] ?? ''),
                    'summary' => $command === 'character.create' ? 'Crée une fiche' : ($command === 'character.delete' ? 'Supprime une fiche' : 'Met à jour sa fiche'),
                    'detail' => $command === 'character.patch' ? implode(', ', array_slice($otherFields, 0, 12)) : '',
                ];
            } elseif ($command === 'ping' && ($result['deduplicated'] ?? false) !== true) {
                $loggedAction = ['kind' => 'ping', 'summary' => 'Signale une position sur la carte', 'detail' => 'Signal public temporaire'];
            }
            if (is_array($loggedAction)) onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, $loggedAction);
        }

        if ($mechanicsArguments !== null) {
            $result = [...$mechanicsApplied['result'], ...$result];
            onlineDeviceRememberResult($records, $pending, $mechanicsArguments['arguments']['requestId'], $result);
        }
        $compactComplex = false;
        $complexExecutionId = $automaticRevealBatch || (($command === 'token.attack.series' || $plannedStrikes) && !empty($result['deduplicated']))
            ? '' : trim((string) ($arguments['complexExecutionId'] ?? $arguments['executionId'] ?? $result['execution']['id'] ?? ''));
        if ($complexExecutionId === '' && in_array($command, ['token.attack.oppose', 'token.attack.resolve'], true)) {
            $resolvedAttackId = (string) ($arguments['attackId'] ?? $result['attack']['id'] ?? '');
            $activityForLookup = is_array($pending['activity']['payload'] ?? null)
                ? $pending['activity']['payload'] : applicationDomainPayload($records, 'activity');
            $complexExecutionId = (string) ($result['attack']['complexExecutionId'] ?? '');
            foreach ($complexExecutionId === '' ? ($activityForLookup['attackReceipts'] ?? []) : [] as $receipt) if (($receipt['attack']['id'] ?? '') === $resolvedAttackId) {
                $complexExecutionId = (string) ($receipt['attack']['complexExecutionId'] ?? '');
                break;
            }
        }
        if ($complexExecutionId !== '') {
            $activityForReport = is_array($pending['activity']['payload'] ?? null)
                ? $pending['activity']['payload'] : applicationDomainPayload($records, 'activity');
            foreach ($activityForReport['abilityExecutions'] ?? [] as $index => $execution) {
                if (($execution['id'] ?? '') !== $complexExecutionId) continue;
                $compactComplex = count(array_filter($execution['workflow']['steps'] ?? [],
                    static fn(mixed $step): bool => in_array($step['type'] ?? '', ['allocated-attacks', 'attack-chain'], true))) > 0;
                if ($compactComplex) {
                    unset($result['discordContent']);
                    if (($execution['compactDiscordSent'] ?? false) !== true) {
                        $reportReceipts = $activityForReport['attackReceipts'] ?? [];
                        $report = onlineCompactComplexResult($execution, $reportReceipts);
                        if ($report === null && ($execution['status'] ?? '') === 'completed'
                            && applicationGroupedAttackLedgerEnabled($connection)) {
                            $archived = applicationSelectArchivedAttackReceipts($connection, 'complex_execution_id',
                                [$complexExecutionId], applicationResourceReceiptClock());
                            if ($archived !== []) $report = onlineCompactComplexResult($execution, [...$archived, ...$reportReceipts]);
                        }
                        if ($report !== null) {
                            $activityForReport['abilityExecutions'][$index]['compactDiscordSent'] = true;
                            queueOnlineDomainUpsert($pending, $records, 'activity', $activityForReport);
                            if ($report !== '' && ($execution['sceneId'] ?? '') === onlineActiveSceneId($table)) {
                                $result['discordContent'] = $report;
                            }
                        }
                    }
                }
                break;
            }
        }

        if (empty($result['prayerDismissed']) && !in_array($command, ['ability.cooldown.start', 'map.blood-tracking'], true)
            && ($command !== 'ability.mixture' || ($arguments['action'] ?? null) !== 'discard')) {
            applicationDeferNewFatigue($connection,$pending,$records);
            applicationSettleOverdriveDebts($connection,$pending,$records);
            $targetScenes = [];
            foreach ($pending as $key => $_entry) {
                if (!str_starts_with((string) $key, 'token:')) continue;
                $segments = explode(':', (string) $key, 3);
                if (count($segments) === 3) $targetScenes[$segments[1]] = true;
            }
            foreach (array_keys($targetScenes) as $targetSceneId) {
                onlineReconcileTokenTargetsForScene($connection, $records, $pending, (string) $targetSceneId);
            }
            reconcileApplicationMountedTokenDomains($connection, $records, $pending, array_keys($targetScenes));
            $endedByDeath = onlinePruneDeadInitiative($connection, $records, $pending);
            onlineFinishPrunedCombat($connection, $records, $pending, $identity, $endedByDeath);

            if (combatUndoCommandEligible($command, $arguments, $result)) {
                $undoBefore = [];
                foreach ($records as $key => $record) {
                    $undoBefore[$key] = applicationDomainPayload($records, $key);
                }
                $undoAfter = $undoBefore;
                foreach ($pending as $key => $change) {
                    if (($change['operation'] ?? 'upsert') === 'delete') {
                        unset($undoAfter[$key]);
                    } else {
                        $undoAfter[$key] = $change['payload'];
                    }
                }
                $contactExclusions = $GLOBALS['onlineContactUndoExclusions'][spl_object_id($connection)] ?? ['patches' => [], 'attackIds' => []];
                $actualUndoActivity = $undoAfter['activity'] ?? [];
                if ($contactExclusions['patches'] !== []) {
                    $undoAfter = applicationExcludeContactUndoEffects(
                        $undoAfter, $contactExclusions['patches'], $contactExclusions['attackIds'], $contactExclusions['playerActionIds'] ?? []
                    );
                }
                if (combatUndoRecord($undoBefore, $undoAfter, $command, $arguments, $result) !== null) {
                    $actualUndoActivity['combatActions'] = $undoAfter['activity']['combatActions'];
                    $marked = array_column($undoAfter['activity']['playerActions'] ?? [], null, 'id');
                    foreach ($actualUndoActivity['playerActions'] ?? [] as $index => $entry) {
                        if (isset($marked[$entry['id']]['combatActionId'])) {
                            $actualUndoActivity['playerActions'][$index]['combatActionId'] = $marked[$entry['id']]['combatActionId'];
                        }
                    }
                    queueOnlineDomainUpsert($pending, $records, 'activity', $actualUndoActivity);
                }
            }
        }

        $revision = $pending === []
            ? (int) $clock['globalRevision']
            : persistDomainChangesInTransaction($connection, $identity, $clock,
                applicationCancelAttacksForDeletedTokens($connection, array_values($pending)));
        $connection->commit();
        cleanupApplicationDomainHistory($connection);
        if ($command === 'token.move' && !$isGm) {
            $projectionRecord = playerApplicationStateRecord($connection);
            $projectionState = is_array($projectionRecord['state'] ?? null) ? $projectionRecord['state'] : [];
            if ($projectionState !== []) {
                $projectionState['revision'] = (int) ($projectionRecord['revision'] ?? -1);
                $visibleProjection = publicPlayerState($projectionState, $identity, []);
                $mapProjection = applicationPlayerMoveMapProjection(
                    $visibleProjection, $moveSceneId, onlineTokenLayerId($result['token'], $map), $revision
                );
                if ($mapProjection !== null) $result['mapProjection'] = $mapProjection;
            }
        }
        $publicResultRolls = applicationPublicResultRolls($result);
        $canDeferDiscord = function_exists('fastcgi_finish_request');
        $notifyDiscordFailure = ($body['diceDeliveryNotices'] ?? null) === true;
        $deferredDiscord = [];
        if (!$automaticRevealBatch && !$plannedStrikes && !$compactComplex && in_array($command, ['roll', 'token.roll', 'roll.reveal', 'combat.dot.resolve', 'token.resource.adjust', 'ability.use', 'ability.complex', 'ability.resolve', 'ability.check.respond','stat.duel.start'], true) && !in_array($result['check']['status']??'', ['awaiting-validation','awaiting-source-validation'], true) && ($result['pendingValidation'] ?? false) !== true && ($result['deduplicated'] ?? false) !== true && $publicResultRolls !== []) {
            $content = onlineDiscordResultRollContent($result);
            if ($canDeferDiscord && $notifyDiscordFailure) {
                $deferredDiscord[] = [$content, 'dice_roll_discord_failed'];
            } else {
                $discord = tryPostOnlineDiscordText($connection, $configuration, 'dice', $content);
                $result['discordPosted'] = $discord['posted'];
                $result['discordError'] = $discord['error'];
            }
        }
        if (is_string($result['discordContent'] ?? null) && $result['discordContent'] !== '') {
            $content = $result['discordContent'];
            unset($result['discordContent']);
            $groupedDiscord = onlineGroupedDiceDiscord($command, $arguments, $result, $compactComplex);
            $replaying = ($result['deduplicated'] ?? false) === true;
            if (!$replaying && $canDeferDiscord && ($groupedDiscord || $notifyDiscordFailure)) {
                $diagnosticCode = match ($command) {
                    'roll.reveal' => 'roll_reveal_discord_failed',
                    'rest.recover' => 'rest_recover_discord_failed',
                    default => $groupedDiscord ? 'grouped_attack_discord_failed' : 'attack_discord_failed',
                };
                $deferredDiscord[] = [$content, $diagnosticCode];
            } elseif (!$replaying) {
                $discord = tryPostOnlineDiscordText($connection, $configuration, 'dice', $content);
                $result['discordPosted'] = $discord['posted'];
                $result['discordError'] = $discord['error'];
            }
        }
        if (!$isGm) {
            $result = onlinePublicEnvironmentalResult($connection, $identity, $result);
            $result = applicationWithoutBloodTrackingSource($result);
        }
        $result = onlineWithoutStationCredit($result);
        if ($deferredDiscord !== []) {
            deferOnlineDiceDiscord($connection, $configuration, $identity, $deferredDiscord, $notifyDiscordFailure);
        }
        sendJson(($result['pendingValidation'] ?? false) === true ? 202 : 200, ['ok' => true, 'revision' => $revision, ...$result]);
    } catch (Throwable $error) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $error;
    }
}

function onlineWithoutStationCredit(array $result): array
{
    unset($result['manaceptionCredit']);
    foreach (['attack','roll','damageRoll','operation','adjustment'] as $key)
        if (is_array($result[$key] ?? null)) $result[$key] = onlineWithoutStationCredit($result[$key]);
    foreach (['attacks','areaAttacks','rolls'] as $key)
        foreach ($result[$key] ?? [] as $index => $entry)
            if (is_array($entry)) $result[$key][$index] = onlineWithoutStationCredit($entry);
    return $result;
}

function onlinePublicEnvironmentalResult(PDO $connection,array $identity,array $result):array {
    $isEnvironmental=static fn($attack)=>is_array($attack)&&(!empty($attack['deviceOrigin'])||!empty($attack['contactZoneId']));$needs=false;
    if($isEnvironmental($result['attack']??null))$needs=true;foreach(['attacks','areaAttacks']as$field)foreach($result[$field]??[]as$attack)if($isEnvironmental($attack))$needs=true;if(!$needs)return $result;
    $record=playerApplicationStateRecord($connection);$state=$record['state']??[];$projection=publicPlayerState($state,$identity,[]);$ids=[];
    foreach($projection['map']['tokens']??[]as$token)if(empty($token['dimSilhouette']))$ids[$token['id']]=true;
    foreach($projection['devices']['devices']??[]as$device)if(empty($device['controlOnly'])&&!in_array($device['status']??'',['inventory','awaiting-launch'],true))$ids[$device['id']]=true;
    $project=static function($attack)use($ids,$isEnvironmental){if(!$isEnvironmental($attack))return $attack;if(($attack['visibility']??'public')==='gm'||!isset($ids[$attack['targetTokenId']??''])||!isset($ids[$attack['sourceTokenId']??'']))return null;return publicOnlineAttackResult($attack);};
    if(isset($result['attack'])){$visible=$project($result['attack']);if($visible===null)unset($result['attack']);else $result['attack']=$visible;}
    foreach(['attacks','areaAttacks']as$field)if(isset($result[$field]))$result[$field]=array_values(array_filter(array_map($project,$result[$field]),static fn($attack)=>$attack!==null));
    return $result;
}

function openOnlineConnection(PDO $connection): never
{
    requireMethod(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'POST')), ['POST']);
    $identity = requireIdentity($connection);
    $token = requestSessionToken();
    $rawId = random_bytes(16);
    $connectionId = rtrim(strtr(base64_encode($rawId), '+/', '-_'), '=');
    $statement = $connection->prepare(
        'INSERT INTO live_connections (connection_id, session_token_hash, expires_at) '
        . 'VALUES (:connection_id, :token_hash, :expires_at)'
    );
    $statement->bindValue(':connection_id', $rawId, PDO::PARAM_LOB);
    $statement->bindValue(':token_hash', tokenHash($token), PDO::PARAM_LOB);
    $statement->bindValue(':expires_at', utcAfter(XAR_CONNECTION_SECONDS));
    $statement->execute();
    sendJson(201, [
        'ok' => true,
        'connectionId' => $connectionId,
        'mode' => (string) $identity['effective_mode'],
        'heartbeatAfterSeconds' => 15,
    ]);
}

function connectionRawId(string $encoded): string
{
    if (preg_match('/^[A-Za-z0-9_-]{22}$/', $encoded) !== 1) {
        sendError(400, 'Connexion invalide.', 'invalid_connection');
    }
    $decoded = base64_decode(strtr($encoded . '==', '-_', '+/'), true);
    if (!is_string($decoded) || strlen($decoded) !== 16) {
        sendError(400, 'Connexion invalide.', 'invalid_connection');
    }
    return $decoded;
}

function touchOnlineConnection(PDO $connection, bool $delete = false): never
{
    requireIdentity($connection);
    $payload = readJsonBody(4096);
    $rawId = connectionRawId(trim((string) ($payload['connectionId'] ?? '')));
    $tokenHash = tokenHash(requestSessionToken());
    if ($delete) {
        $statement = $connection->prepare(
            'DELETE FROM live_connections WHERE connection_id = :connection_id AND session_token_hash = :token_hash'
        );
        $statement->bindValue(':connection_id', $rawId, PDO::PARAM_LOB);
        $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_LOB);
        $statement->execute();
    } elseif (!refreshOnlineConnectionRecord($connection, $rawId, $tokenHash)) {
        sendError(404, 'Connexion expirée.', 'connection_expired');
    }
    sendJson(200, ['ok' => true]);
}

function onlineEvents(PDO $connection, bool $headOnly = false): never
{
    $identity = requireIdentity($connection);
    $revision = ensureDomainStoreInitialized($connection);
    $takeoverAt = dateTimestamp($identity['takeover_requested_at'] ?? null);
    $backendHandoff = backendSessionNeedsHandoff($identity);
    $includePresence = (string) ($_GET['presence'] ?? '1') !== '0';
    sendJson(200, [
        'ok' => true,
        'revision' => $revision,
        ...($includePresence ? ['presence' => liveOnlinePresence($connection)] : []),
        'takeoverRequested' => $backendHandoff || $takeoverAt >= time() - 30,
        ...($backendHandoff ? ['takeoverReason' => 'backend-update'] : []),
    ], $headOnly);
}

function onlineEventPollDelayMicroseconds(int $idleChecks): int
{
    if ($idleChecks <= 1) {
        return XAR_SSE_MINIMUM_POLL_MICROSECONDS;
    }
    if ($idleChecks <= 4) {
        return 500000;
    }
    return XAR_SSE_MAXIMUM_POLL_MICROSECONDS;
}

function onlineEventReconnectDelayMilliseconds(string $connectionId): int
{
    $bytes = unpack('Nvalue', substr(hash('sha256', $connectionId, true), 0, 4));
    $value = is_array($bytes) ? (int) ($bytes['value'] ?? 0) : 0;
    return 250 + ($value % 651);
}

function writeOnlineEvent(string $event, array $payload, ?int $id = null, bool $flush = true): void
{
    if ($id !== null) {
        echo 'id: ' . max(0, $id) . "\n";
    }
    echo 'event: ' . $event . "\n";
    echo 'data: ' . json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n\n";
    if (!$flush) return;
    // Certains relais FastCGI ignorent flush() tant que leur tampon n'est pas
    // rempli. Le commentaire SSE fait franchir le tampon de 8 Kio au lot initial
    // et aux événements qui arrivent séparément pendant le bail.
    echo ':' . str_repeat(' ', XAR_SSE_FLUSH_PADDING_BYTES) . "\n\n";
    if (ob_get_level() > 0) {
        @ob_flush();
    }
    @flush();
}

function refreshOnlineConnectionRecord(PDO $connection, string $rawId, string $tokenHash): bool
{
    $statement = $connection->prepare(
        'UPDATE live_connections SET last_seen_at = UTC_TIMESTAMP(3), expires_at = :expires_at '
        . 'WHERE connection_id = :connection_id AND session_token_hash = :token_hash'
    );
    $statement->bindValue(':expires_at', utcAfter(XAR_CONNECTION_SECONDS));
    $statement->bindValue(':connection_id', $rawId, PDO::PARAM_LOB);
    $statement->bindValue(':token_hash', $tokenHash, PDO::PARAM_LOB);
    $statement->execute();
    if ($statement->rowCount() === 1) {
        return true;
    }
    // MySQL peut annoncer zéro ligne modifiée lorsque deux touches tombent dans
    // la même milliseconde. Vérifier alors l’existence évite un faux 404 au
    // moment où le client ouvre immédiatement son flux après la connexion.
    $exists = $connection->prepare(
        'SELECT 1 FROM live_connections WHERE connection_id = :connection_id '
        . 'AND session_token_hash = :token_hash LIMIT 1'
    );
    $exists->bindValue(':connection_id', $rawId, PDO::PARAM_LOB);
    $exists->bindValue(':token_hash', $tokenHash, PDO::PARAM_LOB);
    $exists->execute();
    return $exists->fetchColumn() !== false;
}

function streamOnlineEvents(PDO $connection): never
{
    requireMethod(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET']);
    $token = requestSessionToken();
    $identity = resolveSession($connection, $token);
    if (!is_array($identity)) {
        sendError(401, 'Connexion requise.', 'authentication_required');
    }
    $connectionId = trim((string) ($_GET['connectionId'] ?? ''));
    $rawId = connectionRawId($connectionId);
    $tokenHash = tokenHash($token);
    if (!refreshOnlineConnectionRecord($connection, $rawId, $tokenHash)) {
        sendError(404, 'Connexion expirée.', 'connection_expired');
    }
    $revisionHint = $_GET['revision'] ?? $_SERVER['HTTP_LAST_EVENT_ID'] ?? 0;
    $knownRevision = max(0, is_numeric($revisionHint) ? (int) $revisionHint : 0);
    $currentRevision = ensureDomainStoreInitialized($connection);
    $presence = liveOnlinePresence($connection);
    $presenceFingerprint = hash('sha256', json_encode($presence, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    @ini_set('output_buffering', '0');
    @ini_set('implicit_flush', '1');
    @ini_set('zlib.output_compression', '0');
    @set_time_limit(30);
    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    @ob_implicit_flush(true);
    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, no-transform');
    header('Connection: keep-alive');
    header('X-Accel-Buffering: no');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    if ($currentRevision !== $knownRevision) {
        writeOnlineEvent('revision', ['revision' => $currentRevision], $currentRevision, flush: false);
    }
    $diagnosticCollection = diagnosticCollectionSignal($identity);
    writeOnlineEvent('presence', [
        'presence' => $presence,
        ...($diagnosticCollection === null ? [] : ['diagnosticCollection' => $diagnosticCollection]),
    ], flush: false);
    $takeoverAt = dateTimestamp($identity['takeover_requested_at'] ?? null);
    if (backendSessionNeedsHandoff($identity)) {
        writeOnlineEvent('session-takeover', ['reason' => 'backend-update'], flush: false);
    } elseif ($takeoverAt >= time() - 30) {
        writeOnlineEvent('session-takeover', ['reason' => 'new-login'], flush: false);
    }
    writeOnlineEvent('heartbeat', ['at' => (int) floor(microtime(true) * 1000)]);
    $knownRevision = $currentRevision;

    $startedAt = microtime(true);
    $nextPresenceAt = $startedAt + 6.0;
    $nextIdentityAt = $startedAt + 6.0;
    $nextConnectionTouchAt = $startedAt + 12.0;
    $nextHeartbeatAt = $startedAt + 10.0;
    $idleChecks = 0;
    // Release the shared FastCGI worker between short upstream leases. The Node
    // relay keeps its downstream SSE open and resumes from the last revision.
    $streamLifetime = XAR_SSE_STREAM_LIFETIME_SECONDS;
    $revisionStatement = $connection->prepare('SELECT global_revision FROM application_domain_clock WHERE singleton_id = 1');
    while (!connection_aborted() && microtime(true) - $startedAt < $streamLifetime) {
        $remainingMicroseconds = (int) floor(($startedAt + $streamLifetime - microtime(true)) * 1000000);
        if ($remainingMicroseconds <= 0) break;
        usleep(min(onlineEventPollDelayMicroseconds($idleChecks), $remainingMicroseconds));
        $now = microtime(true);
        $revisionStatement->execute();
        $nextRevision = (int) ($revisionStatement->fetchColumn() ?: 0);
        if ($nextRevision !== $knownRevision) {
            $knownRevision = $nextRevision;
            $idleChecks = 0;
            writeOnlineEvent('revision', ['revision' => $knownRevision], $knownRevision);
        } else {
            $idleChecks++;
        }
        if ($now >= $nextPresenceAt) {
            $nextPresenceAt = $now + 6.0;
            $nextPresence = liveOnlinePresence($connection);
            $nextFingerprint = hash('sha256', json_encode($nextPresence, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            if (!hash_equals($presenceFingerprint, $nextFingerprint)) {
                $presenceFingerprint = $nextFingerprint;
                writeOnlineEvent('presence', ['presence' => $nextPresence]);
            }
        }
        if ($now >= $nextIdentityAt) {
            $nextIdentityAt = $now + 6.0;
            $identity = resolveSession($connection, $token, false);
            if (!is_array($identity)) {
                writeOnlineEvent('session-replaced', ['reason' => 'session-revoked']);
                break;
            }
            $takeoverAt = dateTimestamp($identity['takeover_requested_at'] ?? null);
            if (backendSessionNeedsHandoff($identity)) {
                writeOnlineEvent('session-takeover', ['reason' => 'backend-update']);
                break;
            }
            if ($takeoverAt >= time() - 30) {
                writeOnlineEvent('session-takeover', ['reason' => 'new-login']);
                break;
            }
        }
        if ($now >= $nextConnectionTouchAt) {
            $nextConnectionTouchAt = $now + 12.0;
            if (!refreshOnlineConnectionRecord($connection, $rawId, $tokenHash)) {
                writeOnlineEvent('session-replaced', ['reason' => 'connection-expired']);
                break;
            }
        }
        if ($now >= $nextHeartbeatAt) {
            $nextHeartbeatAt = $now + 10.0;
            writeOnlineEvent('heartbeat', ['at' => (int) floor($now * 1000)]);
        }
    }
    // FastCGI flushes the last frame when the request closes. Padding is only
    // needed for events that must arrive while the stream remains open.
    writeOnlineEvent('reconnect', ['afterMilliseconds' => onlineEventReconnectDelayMilliseconds($connectionId)], flush: false);
    exit;
}

function privateMediaDirectory(): string
{
    $configPath = privateConfigPath();
    if (!is_string($configPath) || $configPath === '') {
        throw new RuntimeException('media_directory_unavailable');
    }
    $directory = dirname($configPath) . DIRECTORY_SEPARATOR . 'media';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('media_directory_unavailable');
    }
    return $directory;
}

function cleanMediaFilename(string $value): string
{
    $value = trim(basename(str_replace('\\', '/', $value)));
    $value = preg_replace('/[^\p{L}\p{N}._ -]+/u', '-', $value) ?? '';
    $value = $value !== '' ? $value : 'media.bin';
    return function_exists('mb_substr') ? mb_substr($value, 0, 180, 'UTF-8') : substr($value, 0, 180);
}

function mediaExtension(string $contentType): string
{
    return match ($contentType) {
        'audio/mpeg' => '.mp3',
        'audio/ogg' => '.ogg',
        'audio/wav', 'audio/x-wav' => '.wav',
        'audio/mp4', 'audio/x-m4a' => '.m4a',
        'audio/aac' => '.aac',
        'audio/flac' => '.flac',
        'image/png' => '.png',
        'image/jpeg' => '.jpg',
        'image/webp' => '.webp',
        'image/gif' => '.gif',
        default => '',
    };
}

function storedAudioMatchesContentType(string $path, string $contentType): bool
{
    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return false;
    }
    $prefix = fread($handle, 16);
    fclose($handle);
    if (!is_string($prefix)) {
        return false;
    }
    $length = strlen($prefix);
    $mpegFrame = $length >= 2
        && ord($prefix[0]) === 0xff
        && (ord($prefix[1]) & 0xe0) === 0xe0
        && (ord($prefix[1]) & 0x06) !== 0;
    $aacFrame = $length >= 2
        && ord($prefix[0]) === 0xff
        && (ord($prefix[1]) & 0xf6) === 0xf0;
    return match ($contentType) {
        'audio/mpeg' => str_starts_with($prefix, 'ID3') || $mpegFrame,
        'audio/ogg' => str_starts_with($prefix, 'OggS'),
        'audio/wav', 'audio/x-wav' => str_starts_with($prefix, 'RIFF') && substr($prefix, 8, 4) === 'WAVE',
        'audio/mp4', 'audio/x-m4a' => substr($prefix, 4, 4) === 'ftyp',
        'audio/aac' => str_starts_with($prefix, 'ADIF') || $aacFrame,
        'audio/flac' => str_starts_with($prefix, 'fLaC'),
        default => false,
    };
}

function storedMediaMatchesContentType(string $path, string $contentType): bool
{
    if (str_starts_with($contentType, 'audio/')) {
        return storedAudioMatchesContentType($path, $contentType);
    }
    if (!str_starts_with($contentType, 'image/')) {
        return false;
    }
    $image = @getimagesize($path);
    if (!is_array($image)) {
        return false;
    }
    $width = (int) ($image[0] ?? 0);
    $height = (int) ($image[1] ?? 0);
    $detectedType = strtolower((string) ($image['mime'] ?? ''));
    return $detectedType === $contentType
        && $width > 0
        && $height > 0
        && $width <= 32768
        && $height <= 32768
        && $width * $height <= 120000000;
}

function canonicalAbilitySoundContentType(string $value): string
{
    $value = strtolower(trim(explode(';', $value)[0]));
    if (in_array($value, ['audio/mpeg', 'audio/mp3'], true)) return 'audio/mpeg';
    if (in_array($value, ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'], true)) return 'audio/wav';
    return '';
}

function abilitySoundLittleEndianUInt32(string $bytes, int $offset): ?int
{
    if ($offset < 0 || $offset + 4 > strlen($bytes)) return null;
    $value = unpack('Vvalue', substr($bytes, $offset, 4));
    return is_array($value) ? (int) $value['value'] : null;
}

function abilitySoundLittleEndianUInt16(string $bytes, int $offset): ?int
{
    if ($offset < 0 || $offset + 2 > strlen($bytes)) return null;
    $value = unpack('vvalue', substr($bytes, $offset, 2));
    return is_array($value) ? (int) $value['value'] : null;
}

function validWavAbilitySoundByteRate(string $bytes, int $dataOffset, int $chunkSize): int
{
    if ($chunkSize < 16) return 0;
    $format = abilitySoundLittleEndianUInt16($bytes, $dataOffset) ?? 0;
    $channels = abilitySoundLittleEndianUInt16($bytes, $dataOffset + 2) ?? 0;
    $sampleRate = abilitySoundLittleEndianUInt32($bytes, $dataOffset + 4) ?? 0;
    $byteRate = abilitySoundLittleEndianUInt32($bytes, $dataOffset + 8) ?? 0;
    $blockAlign = abilitySoundLittleEndianUInt16($bytes, $dataOffset + 12) ?? 0;
    $bitsPerSample = abilitySoundLittleEndianUInt16($bytes, $dataOffset + 14) ?? 0;
    if ($format === 0xfffe) {
        $extensionSize = abilitySoundLittleEndianUInt16($bytes, $dataOffset + 16) ?? 0;
        if ($chunkSize < 40 || $extensionSize < 22) return 0;
        $format = abilitySoundLittleEndianUInt32($bytes, $dataOffset + 24) ?? 0;
    }
    $supportedBits = $format === 1
        ? in_array($bitsPerSample, [8, 16, 24, 32], true)
        : ($format === 3 && in_array($bitsPerSample, [32, 64], true));
    $expectedBlockAlign = $channels * $bitsPerSample;
    if (!in_array($format, [1, 3], true) || !$supportedBits || $channels < 1 || $channels > 8
        || $sampleRate < 8000 || $sampleRate > 192000 || $expectedBlockAlign % 8 !== 0
        || $blockAlign !== intdiv($expectedBlockAlign, 8) || $byteRate !== $sampleRate * $blockAlign) return 0;
    return $byteRate;
}

function wavAbilitySoundDurationMilliseconds(string $bytes): int
{
    $length = strlen($bytes);
    if ($length < 44 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WAVE') return 0;
    $byteRate = 0;
    $dataBytes = 0;
    for ($offset = 12; $offset + 8 <= $length;) {
        $chunkSize = abilitySoundLittleEndianUInt32($bytes, $offset + 4);
        if (!is_int($chunkSize)) return 0;
        $dataOffset = $offset + 8;
        if ($chunkSize > $length - $dataOffset) return 0;
        $chunkId = substr($bytes, $offset, 4);
        if ($chunkId === 'fmt ') $byteRate = validWavAbilitySoundByteRate($bytes, $dataOffset, $chunkSize);
        if ($chunkId === 'data') $dataBytes += $chunkSize;
        $offset = $dataOffset + $chunkSize + ($chunkSize % 2);
    }
    return $byteRate > 0 && $dataBytes > 0 ? (int) ceil($dataBytes * 1000 / $byteRate) : 0;
}

function mp3AbilitySoundFrame(string $bytes, int $offset): ?array
{
    if ($offset + 4 > strlen($bytes)) return null;
    $b0 = ord($bytes[$offset]);
    $b1 = ord($bytes[$offset + 1]);
    $b2 = ord($bytes[$offset + 2]);
    if ($b0 !== 0xff || ($b1 & 0xe0) !== 0xe0) return null;
    $versionBits = ($b1 >> 3) & 0x03;
    $layerBits = ($b1 >> 1) & 0x03;
    $bitrateIndex = ($b2 >> 4) & 0x0f;
    $sampleRateIndex = ($b2 >> 2) & 0x03;
    if ($versionBits === 1 || $layerBits !== 1 || $bitrateIndex < 1 || $bitrateIndex > 14 || $sampleRateIndex > 2) return null;
    $mpeg1 = $versionBits === 3;
    $bitrates = $mpeg1
        ? [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320]
        : [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160];
    $sampleRates = [44100, 48000, 32000];
    $bitrate = $bitrates[$bitrateIndex] * 1000;
    $sampleRate = intdiv($sampleRates[$sampleRateIndex], $versionBits === 2 ? 2 : ($versionBits === 0 ? 4 : 1));
    $padding = ($b2 >> 1) & 0x01;
    $frameLength = (int) floor(($mpeg1 ? 144 : 72) * $bitrate / $sampleRate) + $padding;
    if ($frameLength < 24 || $offset + $frameLength > strlen($bytes)) return null;
    return ['length' => $frameLength, 'duration' => ($mpeg1 ? 1152 : 576) * 1000 / $sampleRate];
}

function mp3AbilitySoundDurationMilliseconds(string $bytes): int
{
    $length = strlen($bytes);
    $offset = 0;
    if ($length >= 10 && substr($bytes, 0, 3) === 'ID3') {
        $size = 0;
        for ($index = 6; $index < 10; $index += 1) {
            $part = ord($bytes[$index]);
            if ($part > 0x7f) return 0;
            $size = ($size << 7) | $part;
        }
        $offset = 10 + $size + ((ord($bytes[5]) & 0x10) !== 0 ? 10 : 0);
    }
    $duration = 0.0;
    $frames = 0;
    while ($offset + 4 <= $length) {
        $frame = mp3AbilitySoundFrame($bytes, $offset);
        if (!is_array($frame)) break;
        $duration += (float) $frame['duration'];
        $frames += 1;
        $offset += (int) $frame['length'];
    }
    return $frames > 0 ? (int) ceil($duration) : 0;
}

function storedAbilitySoundDurationMilliseconds(string $path, string $contentType): int
{
    $bytes = @file_get_contents($path);
    if (!is_string($bytes) || $bytes === '' || strlen($bytes) > XAR_ABILITY_SOUND_MAXIMUM_UPLOAD_BYTES) return 0;
    return $contentType === 'audio/wav'
        ? wavAbilitySoundDurationMilliseconds($bytes)
        : ($contentType === 'audio/mpeg' ? mp3AbilitySoundDurationMilliseconds($bytes) : 0);
}

function mediaStorageLimits(array $configuration): array
{
    $gibibyte = 1024 * 1024 * 1024;
    $maximum = 200 * $gibibyte;
    $active = (int) ($configuration['media']['maximumTotalBytes'] ?? 20 * $gibibyte);
    $active = max($gibibyte, min($maximum, $active));
    $retainedDefault = min($maximum, $active + max(2 * $gibibyte, (int) floor($active / 4)));
    $retained = (int) ($configuration['media']['maximumRetainedBytes'] ?? $retainedDefault);
    return ['active' => $active, 'retained' => max($active, min($maximum, $retained))];
}

function mediaStorageUsage(PDO $connection): array
{
    $statement = $connection->query(
        'SELECT COALESCE(SUM(CASE WHEN pending_delete_at IS NULL THEN byte_size ELSE 0 END), 0) AS active_bytes, '
        . 'COALESCE(SUM(byte_size), 0) AS retained_bytes FROM media_objects'
    );
    $usage = $statement === false ? false : $statement->fetch();
    return [
        'active' => is_array($usage) ? (int) $usage['active_bytes'] : 0,
        'retained' => is_array($usage) ? (int) $usage['retained_bytes'] : 0,
    ];
}

function mediaQuotaViolation(array $usage, array $limits, int $additionalBytes): ?array
{
    if ((int) $usage['active'] + $additionalBytes > (int) $limits['active']) {
        return [
            'code' => 'media_storage_quota',
            'message' => 'L’espace média actif de la Régie est plein. Retirez les médias inutilisés avant de réessayer.',
        ];
    }
    if ((int) $usage['retained'] + $additionalBytes > (int) $limits['retained']) {
        return [
            'code' => 'media_retention_quota',
            'message' => 'Le plafond physique incluant la rétention de sécurité est atteint. Attendez la purge ou augmentez ce plafond privé.',
        ];
    }
    return null;
}

function onlineMediaStorageName(string $id, string $extension, array $identity): string
{
    return $id . (onlineIdentityIsGm($identity) ? '' : '.player') . $extension;
}

function onlineMediaIsQuestImage(array $record): bool
{
    $id = (string) ($record['id'] ?? '');
    return preg_match('/^[A-Za-z0-9_-]{24}$/D', $id) === 1
        && in_array((string) ($record['stored_name'] ?? ''), [$id . '.quest.jpg', $id . '.quest.png', $id . '.quest.webp'], true);
}

function uploadOnlineMedia(PDO $connection, array $configuration, bool $abilitySound = false, bool $questImage = false): never
{
    $identity = requireIdentity($connection);
    if ($questImage) {
        try {
            questBookAuthorizeImageUpload($connection, $identity, $_GET['questId'] ?? null, $_GET['blockId'] ?? null);
        } catch (QuestBookError $error) {
            sendError($error->status, $error->getMessage(), $error->reason);
        }
    }
    if(!$questImage&&str_starts_with(cleanMediaFilename((string)($_SERVER['HTTP_X_XAR_FILENAME']??'')),'item-docx-')
        &&((string)$identity['effective_mode']!=='gm'||(string)$identity['permanent_role']!=='gm'))sendError(403,'Les illustrations de documents sont réservées au MJ.','gm_required');
    @set_time_limit(900);
    $rawContentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? 'application/octet-stream'))[0]));
    $contentType = $abilitySound ? canonicalAbilitySoundContentType($rawContentType) : $rawContentType;
    if ($questImage && !in_array($contentType, XAR_QUEST_IMAGE_TYPES, true)) {
        sendError(415, 'Choisis une image JPEG, PNG ou WebP.', 'quest_book_image_type');
    }
    $extension = mediaExtension($contentType);
    if ($extension === '' || ($abilitySound
        ? !in_array($contentType, ['audio/mpeg', 'audio/wav'], true)
        : (!str_starts_with($contentType, 'audio/') && !str_starts_with($contentType, 'image/')))) {
        sendError(415, $abilitySound ? 'Choisissez un fichier MP3 ou WAV.' : 'Type de média refusé.', $abilitySound ? 'ability_sound_type_rejected' : 'media_type_rejected');
    }
    if (!$abilitySound && str_starts_with($contentType, 'audio/')
        && ((string) $identity['effective_mode'] !== 'gm' || (string) $identity['permanent_role'] !== 'gm')) {
        sendError(403, 'L’import audio est réservé à une session MJ.', 'gm_required');
    }
    $maximumBytes = match (true) {
        $questImage => XAR_QUEST_IMAGE_MAXIMUM_BYTES,
        $abilitySound => XAR_ABILITY_SOUND_MAXIMUM_UPLOAD_BYTES,
        default => XAR_MEDIA_MAXIMUM_BYTES,
    };
    $sizeMessage = match (true) {
        $questImage => 'L’image est vide ou dépasse 5 Mo.',
        $abilitySound => 'Le son doit peser au maximum 500 Ko.',
        default => 'Le média est vide ou dépasse 300 Mo.',
    };
    $sizeError = $abilitySound ? 'ability_sound_too_large' : 'media_too_large';
    $declared = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($declared <= 0 || $declared > $maximumBytes) {
        sendError(413, $sizeMessage, $sizeError);
    }
    $limits = mediaStorageLimits($configuration);
    $violation = mediaQuotaViolation(mediaStorageUsage($connection), $limits, $declared);
    if ($violation !== null) {
        sendError(507, $violation['message'], $violation['code']);
    }
    $directory = privateMediaDirectory();
    $id = randomToken(18);
    // This server-assigned marker preserves the effective upload mode without
    // changing the media ID or schema. A Player can preview their new upload
    // before its character patch is committed, including after a retry.
    $storedName = $questImage ? $id . '.quest' . $extension : onlineMediaStorageName($id, $extension, $identity);
    $temporary = $directory . DIRECTORY_SEPARATOR . $storedName . '.partial';
    $destination = $directory . DIRECTORY_SEPARATOR . $storedName;
    $input = fopen('php://input', 'rb');
    $output = fopen($temporary, 'xb');
    if ($input === false || $output === false) {
        if (is_resource($input)) {
            fclose($input);
        }
        if (is_resource($output)) {
            fclose($output);
        }
        @unlink($temporary);
        sendError(503, 'Stockage média indisponible.', 'media_unavailable');
    }
    $hash = hash_init('sha256');
    $size = 0;
    try {
        while (!feof($input)) {
            $chunk = fread($input, 1024 * 1024);
            if (!is_string($chunk) || $chunk === '') {
                break;
            }
            $size += strlen($chunk);
            if ($size > $maximumBytes) {
                throw new LengthException('media_too_large');
            }
            hash_update($hash, $chunk);
            if (fwrite($output, $chunk) !== strlen($chunk)) {
                throw new RuntimeException('media_write_failed');
            }
        }
    } catch (Throwable $error) {
        fclose($input);
        fclose($output);
        @unlink($temporary);
        if ($error instanceof LengthException) {
            sendError(413, $questImage || $abilitySound ? $sizeMessage : 'Le média dépasse 300 Mo.', $sizeError);
        }
        throw $error;
    }
    fclose($input);
    fclose($output);
    if ($size <= 0 || $size !== $declared) {
        @unlink($temporary);
        sendError(400, 'Le média reçu est incomplet.', 'media_upload_incomplete');
    }
    if (!rename($temporary, $destination)) {
        @unlink($temporary);
        sendError(503, 'Enregistrement du média impossible.', 'media_unavailable');
    }
    @chmod($destination, 0600);
    if (!storedMediaMatchesContentType($destination, $contentType)) {
        @unlink($destination);
        sendError(415, 'Le contenu du média ne correspond pas au format annoncé.', 'media_signature_mismatch');
    }
    $durationMs = $abilitySound ? storedAbilitySoundDurationMilliseconds($destination, $contentType) : 0;
    if ($abilitySound && $durationMs <= 0) {
        @unlink($destination);
        sendError(415, 'Le contenu du son ne correspond pas à un fichier MP3 ou WAV lisible.', 'ability_sound_unreadable');
    }
    if ($abilitySound && $durationMs > XAR_ABILITY_SOUND_MAXIMUM_UPLOAD_DURATION_MILLISECONDS) {
        @unlink($destination);
        sendError(413, 'Le son doit durer au maximum 5 secondes.', 'ability_sound_too_long');
    }
    $originalName = cleanMediaFilename((string) ($_SERVER['HTTP_X_XAR_FILENAME'] ?? ($abilitySound ? 'son-de-fin' : 'media') . $extension));
    $quotaLocked = false;
    $finalViolation = null;
    $uploadError = null;
    try {
        $lock = $connection->prepare("SELECT GET_LOCK('xar-regie-media-quota', 12)");
        $lock->execute();
        $quotaLocked = (int) $lock->fetchColumn() === 1;
        if (!$quotaLocked) {
            throw new RuntimeException('media_quota_lock_unavailable');
        }
        $finalViolation = mediaQuotaViolation(mediaStorageUsage($connection), $limits, $size);
        if ($finalViolation === null) {
            $connection->beginTransaction();
            try {
                $insert = $connection->prepare(
                    'INSERT INTO media_objects '
                    . '(id, stored_name, original_name, content_type, byte_size, sha256, uploaded_by_account_id) '
                    . 'VALUES (:id, :stored_name, :original_name, :content_type, :byte_size, :sha256, :uploaded_by)'
                );
                $insert->bindValue(':id', $id);
                $insert->bindValue(':stored_name', $storedName);
                $insert->bindValue(':original_name', $originalName);
                $insert->bindValue(':content_type', $contentType);
                $insert->bindValue(':byte_size', $size, PDO::PARAM_INT);
                $insert->bindValue(':sha256', hash_final($hash, true), PDO::PARAM_LOB);
                $insert->bindValue(':uploaded_by', (string) $identity['id']);
                $insert->execute();
                if ($abilitySound) {
                    $asset = $connection->prepare(
                        'INSERT INTO ability_sound_assets (media_id, duration_ms) VALUES (:media_id, :duration_ms)'
                    );
                    $asset->execute([':media_id' => $id, ':duration_ms' => $durationMs]);
                }
                $connection->commit();
            } catch (Throwable $error) {
                if ($connection->inTransaction()) $connection->rollBack();
                throw $error;
            }
        }
    } catch (Throwable $error) {
        $uploadError = $error;
    } finally {
        if ($quotaLocked) {
            try {
                $connection->query("SELECT RELEASE_LOCK('xar-regie-media-quota')");
            } catch (Throwable) {
            }
        }
    }
    if ($finalViolation !== null) {
        @unlink($destination);
        sendError(507, $finalViolation['message'], $finalViolation['code']);
    }
    if ($uploadError !== null) {
        @unlink($destination);
        throw $uploadError;
    }
    sendJson(201, [
        'ok' => true, 'mediaId' => $id, ...($questImage ? [] : ['url' => '/media/' . $id]),
        'name' => $originalName, 'contentType' => $contentType, 'size' => $size,
        ...($abilitySound ? ['durationMs' => $durationMs] : []),
    ]);
}

function mediaRecord(PDO $connection, string $id, bool $forUpdate = false, bool $includeQuestImage = false): ?array
{
    if (preg_match('/^[A-Za-z0-9_-]{24}$/', $id) !== 1) {
        return null;
    }
    $statement = $connection->prepare(
        'SELECT id, stored_name, original_name, content_type, byte_size, public_slug, published_at, pending_delete_at, uploaded_by_account_id '
        . 'FROM media_objects WHERE id = :id LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '')
    );
    $statement->execute([':id' => $id]);
    $record = $statement->fetch();
    return is_array($record) && ($includeQuestImage || !onlineMediaIsQuestImage($record)) ? $record : null;
}

function mediaDomainReferenceCount(PDO $connection, string $id, bool $includeHistory = false, bool $questImage = false): int
{
    if ($questImage) {
        $quests = $connection->prepare('SELECT COUNT(*) FROM quest_book_media_refs WHERE media_id = :media_id');
        $quests->execute([':media_id' => $id]);
        return (int) $quests->fetchColumn();
    }
    $reference = '%/media/' . $id . '%';
    $current = $connection->prepare(
        'SELECT COUNT(*) FROM application_domains WHERE CAST(payload AS CHAR) LIKE :reference'
    );
    $current->execute([':reference' => $reference]);
    $count = (int) $current->fetchColumn();
    $studio = $connection->prepare(
        'SELECT COUNT(*) FROM image_studio_messages '
        . 'WHERE media_id = :media_id'
    );
    $studio->execute([':media_id' => $id]);
    $count += (int) $studio->fetchColumn();
    $studioReference = $connection->prepare(
        'SELECT COUNT(*) FROM image_studio_messages '
        . "WHERE JSON_CONTAINS(references_json, JSON_OBJECT('mediaId', :reference_media_id), '$') = 1"
    );
    $studioReference->execute([':reference_media_id' => $id]);
    $count += (int) $studioReference->fetchColumn();
    $catalog = $connection->prepare(
        'SELECT COUNT(*) FROM image_reference_catalog WHERE media_id = :media_id AND active = 1'
    );
    $catalog->execute([':media_id' => $id]);
    $count += (int) $catalog->fetchColumn();
    if (!$includeHistory) {
        return $count;
    }
    $history = $connection->prepare(
        'SELECT COUNT(*) FROM application_domain_history WHERE payload IS NOT NULL '
        . 'AND CAST(payload AS CHAR) LIKE :reference'
    );
    $history->execute([':reference' => $reference]);
    return $count + (int) $history->fetchColumn();
}

function onlineMediaRetentionPage(PDO $connection, bool $expired, mixed $cursor): array
{
    $column = $expired ? 'pending_delete_at' : 'created_at';
    $eligible = $expired ? 'pending_delete_at < DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 30 DAY)'
        : 'pending_delete_at IS NULL AND created_at < DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 1 DAY)';
    $order = ' ORDER BY ' . $column . ', id LIMIT ' . XAR_MEDIA_MAINTENANCE_CANDIDATES;
    $select = 'SELECT id, stored_name, ' . $column . ' AS sweep_at FROM media_objects WHERE public_slug IS NULL AND ' . $eligible;
    if (is_array($cursor) && is_string($cursor['at'] ?? null) && is_string($cursor['id'] ?? null)
        && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D',$cursor['at']) === 1
        && preg_match('/^[A-Za-z0-9_-]{24}$/D',$cursor['id']) === 1) {
        $after = $connection->prepare($select . ' AND (' . $column . ' > ? OR (' . $column . ' = ? AND id > ?))' . $order);
        $after->execute([$cursor['at'], $cursor['at'], $cursor['id']]);
        $rows = $after->fetchAll();
        if ($rows !== []) return $rows;
    }
    return $connection->query($select . $order)->fetchAll();
}

function cleanupExpiredMediaRetention(PDO $connection): void
{
    // The maintenance lock surrounds this routine. A private bounded cursor
    // makes each bounded sweep progress past old media still in use.
    $configurationPath = privateConfigPath();
    $cursorPath = is_string($configurationPath) && $configurationPath !== ''
        ? dirname($configurationPath) . DIRECTORY_SEPARATOR . '.media-retention-cursors-v1.json' : '';
    $raw = $cursorPath !== '' && !is_link($cursorPath) && is_file($cursorPath)
        ? @file_get_contents($cursorPath, false, null, 0, 1024) : false;
    $cursors = is_string($raw) ? json_decode($raw, true) : [];
    $orphanCandidates = onlineMediaRetentionPage($connection, false, $cursors['unused'] ?? null);
    $expiredCandidates = onlineMediaRetentionPage($connection, true, $cursors['expired'] ?? null);
    if ($cursorPath !== '' && !is_link($cursorPath)) {
        $last = static fn(array $rows): ?array => $rows === [] ? null
            : ['id'=>$rows[array_key_last($rows)]['id'],'at'=>$rows[array_key_last($rows)]['sweep_at']];
        $next = json_encode(['unused'=>$last($orphanCandidates),'expired'=>$last($expiredCandidates)], JSON_THROW_ON_ERROR);
        $temporary = @tempnam(dirname($cursorPath), '.media-retention-');
        if (is_string($temporary)) {
            if (@file_put_contents($temporary,$next) !== strlen($next) || !@rename($temporary,$cursorPath)) @unlink($temporary);
        }
    }
    foreach ($orphanCandidates as $candidate) {
        $candidateId = (string) ($candidate['id'] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]{24}$/D', $candidateId) !== 1) continue;
        scheduleUnusedOnlineMediaDeletion($connection, $candidateId);
    }
    foreach ($expiredCandidates as $record) {
        $id = (string) ($record['id'] ?? '');
        if (preg_match('/^[A-Za-z0-9_-]{24}$/D', $id) !== 1) continue;
        $deleted = false;
        $connection->beginTransaction();
        try {
            domainClockRecord($connection, true);
            $current = mediaRecord($connection, $id, true, includeQuestImage: true);
            if (is_array($current) && $current['pending_delete_at'] !== null && $current['public_slug'] === null
                && mediaDomainReferenceCount($connection, $id, true, onlineMediaIsQuestImage($current)) === 0) {
                $delete = $connection->prepare(
                    'DELETE FROM media_objects WHERE id = :id AND pending_delete_at IS NOT NULL '
                    . 'AND pending_delete_at < DATE_SUB(UTC_TIMESTAMP(3), INTERVAL 30 DAY) AND public_slug IS NULL'
                );
                $delete->execute([':id' => $id]);
                $deleted = $delete->rowCount() === 1;
            }
            $connection->commit();
        } catch (Throwable $error) {
            if ($connection->inTransaction()) $connection->rollBack();
            throw $error;
        }
        if ($deleted) {
            @unlink(privateMediaDirectory() . DIRECTORY_SEPARATOR . basename((string) ($record['stored_name'] ?? '')));
        }
    }
}

function scheduleUnusedOnlineMediaDeletion(PDO $connection, string $id, bool $allowPublished = false, ?array $identity = null): string
{
    ensureDomainStoreInitialized($connection);
    $connection->beginTransaction();
    try {
        // Domain writes lock this clock before reactivating their media. Taking
        // the same lock makes the usage check and retirement one atomic decision.
        domainClockRecord($connection, true);
        $record = mediaRecord($connection, $id, true, includeQuestImage: $identity === null);
        $status = 'missing';
        if (is_array($record)) {
            $owner = $identity === null ? null : imageStudioMediaOwner($connection, $id);
            if ($record['public_slug'] !== null && !$allowPublished) {
                $status = 'published';
            } elseif (is_array($owner) && (string) $owner['author_account_id'] !== (string) $identity['id']
                && !(onlineIdentityIsGm($identity) && (bool) ($identity['can_administrate'] ?? false))) {
                $status = 'forbidden';
            } elseif (mediaDomainReferenceCount($connection, $id, questImage: onlineMediaIsQuestImage($record)) > 0) {
                $status = 'referenced';
            } elseif ($record['pending_delete_at'] !== null && $record['public_slug'] === null) {
                $status = 'retained';
            } else {
                $mark = $connection->prepare(
                    'UPDATE media_objects SET pending_delete_at = UTC_TIMESTAMP(3), public_slug = NULL, published_at = NULL WHERE id = :id'
                );
                $mark->execute([':id' => $id]);
                $status = 'scheduled';
            }
        }
        $connection->commit();
        return $status;
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function onlineMediaVisibleInPlayerState(array $state, array $identity, string $id): bool
{
    return in_array($id, domainReferencedMediaIds(publicPlayerState($state, $identity, [], false, true)), true);
}

function requireOnlinePlayerMediaAccess(PDO $connection, array $identity, string $id): void
{
    $media = mediaRecord($connection, $id);
    if (is_array($media) && onlineMediaIsPlayerUpload($media, $identity)) return;
    $record = playerApplicationStateRecord($connection);
    if (!onlineMediaVisibleInPlayerState($record['state'], $identity, $id)) {
        sendError(404, 'Média introuvable.', 'media_missing');
    }
}

function onlineMediaIsPlayerUpload(array $media, array $identity): bool
{
    $id = (string) ($media['id'] ?? '');
    return preg_match('/^[A-Za-z0-9_-]{24}$/D', $id) === 1
        && (string) ($media['uploaded_by_account_id'] ?? '') === (string) ($identity['id'] ?? '')
        && (string) ($identity['id'] ?? '') !== ''
        && preg_match('/^' . preg_quote($id, '/') . '\\.player\\.[a-z0-9]+$/D', (string) ($media['stored_name'] ?? '')) === 1;
}

function streamOnlineMedia(PDO $connection, string $id, bool $headOnly = false): never
{
    $identity = requireIdentity($connection);
    $record = mediaRecord($connection, $id);
    if ($record === null || $record['pending_delete_at'] !== null) {
        sendError(404, 'Média introuvable.', 'media_missing');
    }
    if (!onlineIdentityIsGm($identity)) {
        requireOnlinePlayerMediaAccess($connection, $identity, $id);
    } else {
        $studioOwner = imageStudioMediaOwner($connection, $id);
        if (is_array($studioOwner)) {
            assertImageStudioMediaAccess($connection, $identity, $id);
        }
    }
    $path = privateMediaDirectory() . DIRECTORY_SEPARATOR . basename((string) $record['stored_name']);
    if (!is_file($path)) {
        sendError(404, 'Média introuvable.', 'media_missing');
    }
    $size = (int) $record['byte_size'];
    $start = 0;
    $end = $size - 1;
    $status = 200;
    $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
    if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $match) === 1) {
        if ($match[1] === '' && $match[2] !== '') {
            $suffix = (int) $match[2];
            $start = max(0, $size - $suffix);
        } else {
            $start = $match[1] !== '' ? (int) $match[1] : 0;
            $end = $match[2] !== '' ? min((int) $match[2], $size - 1) : $size - 1;
        }
        if ($start < 0 || $end < $start || $start >= $size) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        $status = 206;
    }
    http_response_code($status);
    header('Content-Type: ' . (string) $record['content_type']);
    header('Content-Length: ' . ($end - $start + 1));
    header('Accept-Ranges: bytes');
    header(str_starts_with((string) ($record['original_name'] ?? ''), 'item-docx-') ? 'Cache-Control: no-store' : 'Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    if ($status === 206) {
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    if ($headOnly) {
        exit;
    }
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        exit;
    }
    fseek($handle, $start);
    $remaining = $end - $start + 1;
    while ($remaining > 0 && !feof($handle)) {
        $chunk = fread($handle, min(1024 * 1024, $remaining));
        if (!is_string($chunk) || $chunk === '') {
            break;
        }
        echo $chunk;
        $remaining -= strlen($chunk);
        flush();
    }
    fclose($handle);
    exit;
}

function deleteOnlineMedia(PDO $connection, string $id): never
{
    $identity = requireGmIdentity($connection);
    $result = scheduleUnusedOnlineMediaDeletion($connection, $id, (bool) ($identity['can_administrate'] ?? false), $identity);
    if ($result === 'published') {
        sendError(403, 'Seul un administrateur peut supprimer une image publiée sur le web.', 'administrator_required');
    }
    if ($result === 'forbidden') {
        sendError(403, 'Cette image appartient à un autre MJ.', 'media_forbidden');
    }
    if ($result === 'referenced') {
        sendError(
            409,
            'Ce média est encore utilisé par la table. Retirez d’abord sa référence.',
            'media_still_referenced'
        );
    }
    sendJson(200, ['ok' => true, 'retainedUntil' => gmdate('c', time() + 30 * 86400)]);
}

function publishOnlineMedia(PDO $connection, string $id): never
{
    $identity = requireGmIdentity($connection);
    $record = mediaRecord($connection, $id);
    if (!is_array($record) || !str_starts_with((string) $record['content_type'], 'image/')) {
        sendError(404, 'Image introuvable.', 'media_missing');
    }
    $studioOwner = imageStudioMediaOwner($connection, $id);
    if (is_array($studioOwner)
        && (string) $studioOwner['author_account_id'] !== (string) $identity['id']
        && !(bool) ($identity['can_administrate'] ?? false)) {
        sendError(403, 'Cette image appartient à un autre MJ.', 'media_forbidden');
    }
    $slug = (string) ($record['public_slug'] ?? '');
    if ($slug === '') {
        for ($attempt = 0; $attempt < 4; $attempt += 1) {
            $slug = randomToken(16);
            try {
                $statement = $connection->prepare(
                    'UPDATE media_objects SET public_slug = :public_slug, published_at = UTC_TIMESTAMP(3), pending_delete_at = NULL '
                    . 'WHERE id = :id AND public_slug IS NULL'
                );
                $statement->execute([':public_slug' => $slug, ':id' => $id]);
                if ($statement->rowCount() === 1) {
                    break;
                }
                $record = mediaRecord($connection, $id);
                $slug = (string) ($record['public_slug'] ?? '');
                if ($slug !== '') {
                    break;
                }
            } catch (PDOException $error) {
                if ((string) $error->getCode() !== '23000' || $attempt === 3) {
                    throw $error;
                }
            }
        }
    }
    if (preg_match('/^[A-Za-z0-9_-]{22}$/', $slug) !== 1) {
        throw new RuntimeException('public_share_creation_failed');
    }
    sendJson(200, [
        'ok' => true,
        'mediaId' => $id,
        'shareUrl' => 'https://regie-xar-tsaroth.fr/share/' . $slug,
    ]);
}

function listPublishedMedia(PDO $connection, bool $headOnly = false): never
{
    requireAdministratorIdentity($connection);
    $statement = $connection->query(
        "SELECT id, original_name, content_type, byte_size, public_slug, published_at "
        . "FROM media_objects WHERE public_slug IS NOT NULL AND content_type LIKE 'image/%' "
        . 'ORDER BY published_at DESC, created_at DESC LIMIT 1000'
    );
    $rows = $statement === false ? [] : $statement->fetchAll();
    $media = array_map(static fn (array $row): array => [
        'mediaId' => (string) $row['id'],
        'originalName' => (string) $row['original_name'],
        'contentType' => (string) $row['content_type'],
        'size' => (int) $row['byte_size'],
        'publishedAt' => (string) $row['published_at'],
        'shareUrl' => 'https://regie-xar-tsaroth.fr/share/' . (string) $row['public_slug'],
    ], $rows);
    sendJson(200, ['ok' => true, 'media' => $media], $headOnly);
}

function publicMediaBySlug(PDO $connection, string $slug): ?array
{
    if (preg_match('/^[A-Za-z0-9_-]{22}$/', $slug) !== 1) {
        return null;
    }
    $statement = $connection->prepare(
        "SELECT id, stored_name, original_name, content_type, byte_size, public_slug, published_at "
        . "FROM media_objects WHERE public_slug = :public_slug AND content_type LIKE 'image/%' LIMIT 1"
    );
    $statement->execute([':public_slug' => $slug]);
    $record = $statement->fetch();
    return is_array($record) ? $record : null;
}

function streamPublicMedia(PDO $connection, string $slug, bool $headOnly): never
{
    $record = publicMediaBySlug($connection, $slug);
    $path = is_array($record) ? privateMediaDirectory() . DIRECTORY_SEPARATOR . basename((string) $record['stored_name']) : '';
    if (!is_array($record) || !is_file($path)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $headOnly ? '' : 'Image introuvable';
        exit;
    }
    header('Content-Type: ' . (string) $record['content_type']);
    header('Content-Length: ' . (string) $record['byte_size']);
    header('Cache-Control: public, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    header('Content-Security-Policy: default-src \'none\'');
    if (!$headOnly) {
        readfile($path);
    }
    exit;
}

function renderPublicMediaPage(PDO $connection, string $slug, bool $headOnly): never
{
    $record = publicMediaBySlug($connection, $slug);
    if (!is_array($record)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo $headOnly ? '' : 'Image introuvable';
        exit;
    }
    $title = htmlspecialchars((string) $record['original_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $imageUrl = '/share/' . rawurlencode($slug) . '/image';
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");
    if ($headOnly) {
        exit;
    }
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . $title . ' — Xar Tsaroth</title>'
        . '<style>:root{color-scheme:dark;font-family:system-ui,sans-serif;background:#090812;color:#eee8da}*{box-sizing:border-box}'
        . 'body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(circle at top,#2a1637,#090812 62%)}'
        . 'main{width:min(1200px,100%);text-align:center}h1{font:600 clamp(1.2rem,3vw,2rem) Georgia,serif;color:#e0b961}'
        . 'img{display:block;max-width:100%;max-height:78vh;margin:20px auto;border-radius:10px;box-shadow:0 20px 70px #000b}'
        . 'a{display:inline-block;padding:11px 16px;border:1px solid #a78043;border-radius:8px;color:#f0d79d;text-decoration:none}</style>'
        . '</head><body><main><h1>' . $title . '</h1><img src="' . $imageUrl . '" alt="' . $title . '">'
        . '<a href="' . $imageUrl . '">Ouvrir l’image seule</a></main></body></html>';
    exit;
}

function postOnlineDiscord(PDO $connection, array $configuration): never
{
    requireGmIdentity($connection);
    $payload = readJsonBody(40 * 1024 * 1024);
    $target = in_array(($payload['target'] ?? ''), ['images', 'dice', 'journal'], true)
        ? (string) $payload['target']
        : 'images';
    $record = settingsRecord($connection);
    $secrets = decryptSettingsSecrets($configuration, $record);
    $webhook = trim((string) ($secrets['discord'][$target] ?? ''));
    $public = jsonColumn($record['public_payload'] ?? null);
    if (($public['discord'][$target]['enabled'] ?? false) !== true || !validDiscordWebhook($webhook)) {
        sendError(409, 'Ce webhook Discord n’est pas configuré ou activé.', 'discord_not_configured');
    }
    if (!function_exists('curl_init')) {
        sendError(503, 'L’extension HTTPS requise pour Discord est indisponible.', 'discord_unavailable');
    }
    $content = substr(trim((string) ($payload['content'] ?? '')), 0, 1900);
    $imageDataUrl = (string) ($payload['imageDataUrl'] ?? '');
    $mediaId = trim((string) ($payload['mediaId'] ?? ''));
    $temporary = null;
    $attachmentPath = null;
    $attachmentType = '';
    $deleteAttachment = false;
    $headers = [];
    if ($mediaId !== '') {
        $media = mediaRecord($connection, $mediaId);
        $attachmentPath = is_array($media)
            ? privateMediaDirectory() . DIRECTORY_SEPARATOR . basename((string) $media['stored_name'])
            : null;
        $attachmentType = is_array($media) ? (string) $media['content_type'] : '';
        if (!is_array($media) || $media['pending_delete_at'] !== null
            || !str_starts_with($attachmentType, 'image/') || !is_file((string) $attachmentPath)) {
            sendError(404, 'L’image Discord est introuvable.', 'media_missing');
        }
        if ((int) $media['byte_size'] <= 0 || (int) $media['byte_size'] > 24 * 1024 * 1024) {
            sendError(413, 'L’image Discord est vide ou dépasse 24 Mo.', 'discord_image_too_large');
        }
    } elseif ($imageDataUrl !== '') {
        if (preg_match('#^data:(image/(?:png|jpeg|webp|gif));base64,([A-Za-z0-9+/=]+)$#s', $imageDataUrl, $match) !== 1) {
            sendError(400, 'L’image Discord est invalide.', 'invalid_discord_image');
        }
        $bytes = base64_decode($match[2], true);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > 24 * 1024 * 1024) {
            sendError(413, 'L’image Discord est vide ou dépasse 24 Mo.', 'discord_image_too_large');
        }
        $temporary = tempnam(sys_get_temp_dir(), 'xar-discord-');
        if (!is_string($temporary) || file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes)) {
            if (is_string($temporary)) {
                @unlink($temporary);
            }
            sendError(503, 'Préparation de l’image Discord impossible.', 'discord_unavailable');
        }
        $attachmentPath = $temporary;
        $attachmentType = $match[1];
        $deleteAttachment = true;
    }
    if (is_string($attachmentPath)) {
        $postFields = [
            'payload_json' => json_encode(['content' => $content, 'allowed_mentions' => ['parse' => []]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'files[0]' => new CURLFile($attachmentPath, $attachmentType, cleanMediaFilename((string) ($payload['filename'] ?? 'xar-tsaroth.png'))),
        ];
    } else {
        if ($content === '') {
            sendError(400, 'Le message Discord est vide.', 'invalid_discord_message');
        }
        $postFields = json_encode(['content' => $content, 'allowed_mentions' => ['parse' => []]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
    }
    $request = curl_init($webhook . (str_contains($webhook, '?') ? '&' : '?') . 'wait=true');
    if ($request === false) {
        if ($deleteAttachment && is_string($temporary)) {
            @unlink($temporary);
        }
        sendError(503, 'Connexion Discord indisponible.', 'discord_unavailable');
    }
    $options = [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_MAXREDIRS => 0,
        CURLOPT_HTTPHEADER => $headers,
    ];
    if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
        $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
    }
    curl_setopt_array($request, $options);
    $response = curl_exec($request);
    $status = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    $failed = $response === false;
    unset($request);
    if ($deleteAttachment && is_string($temporary)) {
        @unlink($temporary);
    }
    if ($failed || $status < 200 || $status >= 300) {
        sendError(502, 'Discord a refusé ou interrompu l’envoi.', 'discord_rejected');
    }
    $message = null;
    if (is_string($response) && $response !== '') {
        try {
            $decoded = json_decode($response, true, 32, JSON_THROW_ON_ERROR);
            $message = is_array($decoded) ? $decoded : null;
        } catch (JsonException) {
            $message = null;
        }
    }
    sendJson(200, ['ok' => true, 'message' => $message]);
}

function handleOnlineRoute(PDO $connection, array $configuration, string $route, string $method, bool $headOnly): bool
{
    if (handleAbilityAssistantRoute($connection, $route, $method, $headOnly)) {
        return true;
    }
    if (handleHealthOverlayManagementRoute($connection, $route, $method, $headOnly)) {
        return true;
    }
    if (handleImageStudioRoute($connection, $route, $method, $headOnly)) {
        return true;
    }
    if (handleDomainRoute($connection, $route, $method, $headOnly)) {
        return true;
    }
    if ($route === '/api/v1/settings') {
        if ($method === 'GET' || $method === 'HEAD') {
            requireAdministratorIdentity($connection);
            sendJson(200, ['ok' => true, 'settings' => readOnlineSettings($connection, $configuration)], $headOnly);
        }
        if ($method === 'PUT') {
            updateOnlineSettings($connection, $configuration);
        }
        requireMethod($method, ['GET', 'HEAD', 'PUT']);
    }
    if ($route === '/api/v1/bridge-settings') {
        if ($method === 'GET' || $method === 'HEAD') {
            $identity = requireGmIdentity($connection);
            sendJson(200, ['ok' => true, 'bridge' => readBridgeSettings($connection, $configuration, $identity)], $headOnly);
        }
        if ($method === 'PUT') {
            updateBridgeSettings($connection, $configuration);
        }
        requireMethod($method, ['GET', 'HEAD', 'PUT']);
    }
    if ($route === '/api/v1/integrations/discord') {
        if ($method === 'GET' || $method === 'HEAD') {
            readOnlineDiscordStatus($connection, $configuration, $headOnly);
        }
        if ($method === 'POST') {
            postOnlineDiscord($connection, $configuration);
        }
        requireMethod($method, ['GET', 'HEAD', 'POST']);
    }
    if ($route === '/api/v1/state') {
        if ($method === 'GET' || $method === 'HEAD') {
            readOnlineState($connection, $headOnly);
        }
        if ($method === 'PUT') {
            rejectLegacyOnlineState($connection);
        }
        requireMethod($method, ['GET', 'HEAD', 'PUT']);
    }
    if ($route === '/api/v1/map-animation/recipes') {
        require_once __DIR__.'/map-animation-recipes.php';
        serveMapAnimationRecipes($connection, $method, $headOnly);
    }
    if ($route === '/api/v1/state/command') {
        requireMethod($method, ['POST']);
        commandOnlineState($connection, $configuration);
    }
    if ($route === '/api/v1/connections') {
        if ($method === 'POST') {
            openOnlineConnection($connection);
        }
        if ($method === 'PATCH') {
            touchOnlineConnection($connection, false);
        }
        if ($method === 'DELETE') {
            touchOnlineConnection($connection, true);
        }
        requireMethod($method, ['POST', 'PATCH', 'DELETE']);
    }
    if ($route === '/api/v1/events') {
        requireMethod($method, ['GET', 'HEAD']);
        onlineEvents($connection, $headOnly);
    }
    if ($route === '/api/v1/events/stream') {
        streamOnlineEvents($connection);
    }
    if ($route === '/api/v1/media') {
        if ($method === 'POST') {
            uploadOnlineMedia($connection, $configuration);
        }
        requireMethod($method, ['POST']);
    }
    if ($route === '/api/v1/ability-sounds') {
        if ($method === 'POST') {
            uploadOnlineMedia($connection, $configuration, true);
        }
        requireMethod($method, ['POST']);
    }
    if ($route === '/api/v1/shared-media') {
        requireMethod($method, ['GET', 'HEAD']);
        listPublishedMedia($connection, $headOnly);
    }
    if (preg_match('#^/api/v1/media/([A-Za-z0-9_-]{24})/publish$#', $route, $match) === 1) {
        requireMethod($method, ['POST']);
        publishOnlineMedia($connection, $match[1]);
    }
    if (preg_match('#^/api/v1/media/([A-Za-z0-9_-]{24})$#', $route, $match) === 1) {
        if ($method === 'GET' || $method === 'HEAD') {
            streamOnlineMedia($connection, $match[1], $headOnly);
        }
        if ($method === 'DELETE') {
            deleteOnlineMedia($connection, $match[1]);
        }
        requireMethod($method, ['GET', 'HEAD', 'DELETE']);
    }
    if (preg_match('#^/share/([A-Za-z0-9_-]{22})/image$#', $route, $match) === 1) {
        requireMethod($method, ['GET', 'HEAD']);
        streamPublicMedia($connection, $match[1], $headOnly);
    }
    if (preg_match('#^/share/([A-Za-z0-9_-]{22})$#', $route, $match) === 1) {
        requireMethod($method, ['GET', 'HEAD']);
        renderPublicMediaPage($connection, $match[1], $headOnly);
    }
    return false;
}
