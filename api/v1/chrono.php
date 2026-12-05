<?php

declare(strict_types=1);

function applicationChronoDurationIsValid(mixed $duration): bool
{
    return is_int($duration) && $duration >= 1 && $duration <= 3600;
}

function applicationChronoIdIsValid(mixed $value): bool
{
    return is_string($value) && preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $value) === 1;
}

function normalizeApplicationChrono(mixed $value): ?array
{
    if (!is_array($value)
        || !applicationChronoIdIsValid($value['id'] ?? null)
        || !applicationChronoDurationIsValid($value['durationSeconds'] ?? null)
        || !is_int($value['startedAt'] ?? null)
        || $value['startedAt'] < 0
        || $value['startedAt'] > 9007199254740991 - $value['durationSeconds'] * 1000
        || ($value['endsAt'] ?? null) !== $value['startedAt'] + $value['durationSeconds'] * 1000) {
        return null;
    }
    $chrono = [
        'id' => $value['id'],
        'durationSeconds' => $value['durationSeconds'],
        'startedAt' => $value['startedAt'],
        'endsAt' => $value['endsAt'],
    ];
    if (array_key_exists('cancelledAt', $value)) {
        $cancelledAt = $value['cancelledAt'];
        if (!is_int($cancelledAt) || $cancelledAt < $chrono['startedAt'] || $cancelledAt > $chrono['endsAt']) return null;
        $chrono['cancelledAt'] = $cancelledAt;
    }
    return $chrono;
}

function applicationChronoActive(?array $chrono, int $now): bool
{
    return $chrono !== null && !isset($chrono['cancelledAt']) && $now < $chrono['endsAt'];
}

function applicationChronoProjection(mixed $value): ?array
{
    $chrono = normalizeApplicationChrono($value);
    return $chrono === null ? null : [...$chrono, 'serverNow' => applicationResourceReceiptClock()];
}

function onlineChronoCommand(PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments): array
{
    if (!onlineIdentityIsGm($identity)) {
        rejectOnlineCommand($connection, 403, 'Seul le MJ peut gérer le Chrono.', 'gm_required');
    }

    $action = $arguments['action'] ?? null;
    $requestId = $arguments['requestId'] ?? null;
    $duration = $arguments['durationSeconds'] ?? null;
    $id = $arguments['id'] ?? null;
    if (!in_array($action, ['start', 'cancel'], true) || !applicationChronoIdIsValid($requestId)
        || ($action === 'start' && !applicationChronoDurationIsValid($duration))
        || ($action === 'cancel' && !applicationChronoIdIsValid($id))) {
        rejectOnlineCommand($connection, 400, 'Commande de Chrono invalide.', 'chrono_invalid');
    }

    $now = applicationResourceReceiptClock();
    $chrono = normalizeApplicationChrono($table['chrono'] ?? null);
    $signature = onlineCommandRequestSignature('chrono', $action === 'start'
        ? ['action' => $action, 'durationSeconds' => $duration] : ['action' => $action, 'id' => $id]);
    $records = array_replace($records, applicationDomainRecords($connection, ['activity']));
    $activity = applicationDomainPayload($records, 'activity');
    $receipts = array_values(array_filter($activity['resourceReceipts'] ?? [],
        static fn(mixed $receipt): bool => is_array($receipt) && ($receipt['expiresAt'] ?? 0) > $now));
    $receipt = applicationFindResourceReceipt($connection, $receipts, $requestId, $now);
    if ($receipt !== null) {
        if (($receipt['accountId'] ?? null) !== $identity['id']) {
            rejectOnlineCommand($connection, 403, 'Ce reçu appartient à un autre compte.', 'receipt_forbidden');
        }
        if (($receipt['kind'] ?? null) !== 'chrono' || ($receipt['requestSignature'] ?? null) !== $signature) {
            rejectOnlineCommand($connection, 409, 'Cette référence correspond à une autre action.', 'request_mismatch');
        }
        return ['chrono' => $chrono, 'serverNow' => $now, 'deduplicated' => true];
    }

    $active = applicationChronoActive($chrono, $now);
    if ($action === 'start') {
        if ($active) rejectOnlineCommand($connection, 409, 'Un Chrono est déjà en cours.', 'chrono_active');
        $chrono = ['id' => $requestId, 'durationSeconds' => $duration, 'startedAt' => $now, 'endsAt' => $now + $duration * 1000];
    } elseif ($chrono === null || $chrono['id'] !== $id) {
        rejectOnlineCommand($connection, 409, 'Ce Chrono est terminé ou a été remplacé.', 'chrono_stale');
    } elseif ($active) {
        $chrono['cancelledAt'] = max($chrono['startedAt'], $now);
    }
    if ($action === 'start' || $active) {
        $table['chrono'] = $chrono;
        queueOnlineDomainUpsert($pending, $records, 'table', $table);
    }

    $receipt = [
        'kind' => 'chrono', 'requestId' => $requestId, 'accountId' => $identity['id'], 'actionId' => '', 'sourceKey' => 'table',
        'requestSignature' => $signature, 'expiresAt' => $now + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS, 'result' => [],
    ];
    // Completing a no-op cancellation only records the request, without publishing a revision.
    if (applicationResourceReceiptLedgerEnabled($connection)) {
        applicationWriteResourceReceiptLedger($connection, [$receipt]);
    } else {
        if (count($receipts) >= XAR_RESOURCE_RECEIPT_MAXIMUM) {
            rejectOnlineCommand($connection, 429, 'Le journal de sécurité est plein.', 'receipt_capacity');
        }
        $receipts[] = $receipt;
        $activity['resourceReceipts'] = $receipts;
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    }
    return ['chrono' => $chrono, 'serverNow' => $now, 'deduplicated' => false];
}
