<?php

declare(strict_types=1);

final class RestPresetsError extends RuntimeException
{
    public function __construct(public readonly int $status, public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}

function migrateRestPresets(PDO $connection): void
{
    $connection->exec(
        'CREATE TABLE IF NOT EXISTS application_rest_presets ('
        . 'account_id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY, '
        . 'revision BIGINT UNSIGNED NOT NULL, payload JSON NOT NULL'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $connection->prepare('INSERT IGNORE INTO schema_migrations (version,name,checksum) VALUES (33,:name,:checksum)')
        ->execute([':name' => 'account_rest_presets', ':checksum' => hash('sha256', 'application_rest_presets:v1')]);
}

function restPresetsInvalid(string $message): never
{
    throw new RestPresetsError(422, 'rest_presets_invalid', $message);
}

function normalizeRestPresetDice(string $value): string
{
    if ($value === '') return '';
    $formula = strtolower(str_replace(' ', '', $value));
    if (strlen($formula) > 90 || preg_match('/^(?:[0-9]*)d[0-9]+(?:\+(?:[0-9]*)d[0-9]+)*$/D', $formula) !== 1) {
        restPresetsInvalid('Indiquez uniquement des dés positifs, par exemple 2d6 ou 2d6+1d4.');
    }
    $total = 0;
    foreach (explode('+', $formula) as $term) {
        [$count, $faces] = explode('d', $term);
        $count = $count === '' ? 1 : (int) $count;
        if ($count < 1 || (int) $faces < 2 || (int) $faces > 1000) {
            restPresetsInvalid('Les dés de repos sont limités à 100 dés de 2 à 1000 faces.');
        }
        if ($count > 100 || ($total += $count) > 100) {
            restPresetsInvalid('Les dés de repos sont limités à 100 dés au total.');
        }
    }
    return $formula;
}

function normalizeRestPreset(mixed $preset): array
{
    $id = $preset['id'] ?? null;
    $kind = $preset['kind'] ?? null;
    if (!is_string($id) || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $id) !== 1 || !in_array($kind, ['short', 'long'], true)) {
        restPresetsInvalid('Identifiant ou type de préréglage invalide.');
    }
    $name = $preset['name'] ?? null;
    $name = is_string($name) ? preg_replace('/^\s+|\s+$/u', '', $name) : null;
    if ($name === null || preg_match('/^[^\x00-\x1f\x7f]{1,80}$/uD', $name) !== 1) {
        restPresetsInvalid('Indiquez un nom de préréglage de 1 à 80 caractères.');
    }
    $resources = [];
    foreach (['hp', 'mana'] as $resource) {
        $values = $preset['resources'][$resource] ?? null;
        $fixed = $values['fixed'] ?? null;
        $percent = $values['percent'] ?? null;
        $dice = $values['dice'] ?? null;
        if (!is_int($fixed) || !is_int($percent) || !is_string($dice)) {
            restPresetsInvalid('Récupération du préréglage invalide.');
        }
        if ($fixed < 0 || $fixed > 1000000000) {
            restPresetsInvalid('La récupération fixe doit être un entier compris entre 0 et 1 000 000 000.');
        }
        if ($percent < 0 || $percent > 100) {
            restPresetsInvalid('Le pourcentage doit être un entier compris entre 0 et 100.');
        }
        $resources[$resource] = ['fixed' => $fixed, 'percent' => $percent, 'dice' => normalizeRestPresetDice($dice)];
    }
    $result = ['id' => $id, 'kind' => $kind, 'name' => $name, 'resources' => $resources];
    $targets = $preset['targetCharacterIds'] ?? null;
    if ($targets === null) return $result;
    if (!validApplicationDomainIdentifierList($targets, 40, 180)) {
        restPresetsInvalid('La sélection mémorisée doit contenir au plus 40 fiches distinctes.');
    }
    return [...$result, 'targetCharacterIds' => $targets];
}

function restPresetsRecord(PDO $connection, string $accountId, bool $lock = false): array
{
    $statement = $connection->prepare(
        'SELECT revision,payload FROM application_rest_presets WHERE account_id = :account_id'
        . ($lock ? ' FOR UPDATE' : '')
    );
    $statement->execute([':account_id' => $accountId]);
    $record = $statement->fetch(PDO::FETCH_ASSOC);
    if ($record === false) return ['ok' => true, 'revision' => 0, 'presets' => []];
    return [
        'ok' => true,
        'revision' => (int) $record['revision'],
        'presets' => json_decode($record['payload'], true, 512, JSON_THROW_ON_ERROR),
    ];
}

function restPresetsCommand(PDO $connection, array $identity, ?array $body): array
{
    if (!onlineIdentityIsGm($identity)) {
        throw new RestPresetsError(403, 'rest_presets_forbidden', 'Les préréglages de repos sont réservés au MJ.');
    }
    $accountId = (string) $identity['id'];
    if ($body === null) return restPresetsRecord($connection, $accountId);
    $action = $body['action'] ?? null;
    $expectedRevision = $body['expectedRevision'] ?? null;
    if (!is_int($expectedRevision) || $expectedRevision < 0 || !in_array($action, ['save', 'delete'], true)) {
        restPresetsInvalid('Commande de préréglage invalide.');
    }
    $connection->beginTransaction();
    try {
        $connection->prepare(
            "INSERT INTO application_rest_presets (account_id,revision,payload) VALUES (:account_id,0,'[]') "
            . 'ON DUPLICATE KEY UPDATE account_id = account_id'
        )->execute([':account_id' => $accountId]);
        $record = restPresetsRecord($connection, $accountId, true);
        if ($expectedRevision !== $record['revision']) {
            throw new RestPresetsError(409, 'rest_presets_conflict', 'Les préréglages ont changé sur un autre poste.');
        }
        $presets = array_column($record['presets'], null, 'id');
        if ($action === 'save') {
            $preset = normalizeRestPreset($body['preset'] ?? null);
            $existing = $presets[$preset['id']] ?? null;
            if ($existing !== null && $existing['kind'] !== $preset['kind']) {
                restPresetsInvalid('Le type d’un préréglage ne peut pas être modifié.');
            }
            $presets[$preset['id']] = $preset;
        } else {
            $id = $body['id'] ?? null;
            if (!is_string($id) || !isset($presets[$id])) {
                throw new RestPresetsError(404, 'rest_presets_missing', 'Ce préréglage n’existe plus.');
            }
            unset($presets[$id]);
        }
        $revision = $record['revision'] + 1;
        $presets = array_values($presets);
        $connection->prepare(
            'UPDATE application_rest_presets SET revision = :revision, payload = :payload WHERE account_id = :account_id'
        )->execute([
            ':revision' => $revision,
            ':payload' => json_encode($presets, JSON_THROW_ON_ERROR),
            ':account_id' => $accountId,
        ]);
        $connection->commit();
        return ['ok' => true, 'revision' => $revision, 'presets' => $presets];
    } catch (Throwable $error) {
        if ($connection->inTransaction()) $connection->rollBack();
        throw $error;
    }
}

function serveRestPresets(PDO $connection, string $method, bool $headOnly): never
{
    requireMethod($method, ['GET', 'HEAD', 'POST']);
    $identity = requireIdentity($connection);
    if (!onlineIdentityIsGm($identity)) sendError(403, 'Les préréglages de repos sont réservés au MJ.', 'rest_presets_forbidden');
    try {
        $body = $method === 'POST' ? readJsonBody(16 * 1024) : null;
        sendJson(200, restPresetsCommand($connection, $identity, $body), $headOnly);
    } catch (RestPresetsError $error) {
        sendError($error->status, $error->getMessage(), $error->reason);
    }
}
