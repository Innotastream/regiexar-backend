<?php

declare(strict_types=1);

const XAR_CHRONO_DEFAULT_SECONDS = 30;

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
        || $value['startedAt'] < 0) {
        return null;
    }
    $durationMs = $value['durationSeconds'] * 1000;
    $pausedDurationMs = array_key_exists('pausedDurationMs', $value) ? $value['pausedDurationMs'] : 0;
    if (!is_int($pausedDurationMs) || $pausedDurationMs < 0
        || $pausedDurationMs > 9007199254740991 - $value['startedAt'] - $durationMs
        || ($value['endsAt'] ?? null) !== $value['startedAt'] + $durationMs + $pausedDurationMs) {
        return null;
    }
    $chrono = [
        'id' => $value['id'],
        'durationSeconds' => $value['durationSeconds'],
        'startedAt' => $value['startedAt'],
        'endsAt' => $value['endsAt'],
    ];
    if ($pausedDurationMs > 0) {
        $chrono['pausedDurationMs'] = $pausedDurationMs;
    }
    if (array_key_exists('pausedAt', $value) || array_key_exists('remainingMs', $value)) {
        $pausedAt = $value['pausedAt'] ?? null;
        if (array_key_exists('cancelledAt', $value) || !is_int($pausedAt)
            || $pausedAt < $chrono['startedAt'] + $pausedDurationMs || $pausedAt >= $chrono['endsAt']
            || ($value['remainingMs'] ?? null) !== $chrono['endsAt'] - $pausedAt) return null;
        $chrono['pausedAt'] = $pausedAt;
        $chrono['remainingMs'] = $chrono['endsAt'] - $pausedAt;
    }
    if (array_key_exists('cancelledAt', $value)) {
        $cancelledAt = $value['cancelledAt'];
        if (!is_int($cancelledAt) || $cancelledAt < $chrono['startedAt'] || $cancelledAt > $chrono['endsAt']) return null;
        $chrono['cancelledAt'] = $cancelledAt;
    }
    return $chrono;
}

function applicationChronoActive(?array $chrono, int $now): bool
{
    return $chrono !== null && !isset($chrono['cancelledAt']) && (isset($chrono['pausedAt']) || $now < $chrono['endsAt']);
}

function applicationChronoClosePause(array $chrono, int $now): array
{
    $pausedMs = max(0, $now - $chrono['pausedAt']);
    $pausedDuration = ($chrono['pausedDurationMs'] ?? 0) + $pausedMs;
    $chrono['endsAt'] += $pausedMs;
    if ($pausedDuration > 0) {
        $chrono['pausedDurationMs'] = $pausedDuration;
    }
    unset($chrono['pausedAt'], $chrono['remainingMs']);
    return $chrono;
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
    $duration = array_key_exists('durationSeconds', $arguments) ? $arguments['durationSeconds'] : XAR_CHRONO_DEFAULT_SECONDS;
    $id = $arguments['id'] ?? null;
    if (!in_array($action, ['start', 'cancel', 'pause', 'resume', 'restart'], true) || !applicationChronoIdIsValid($requestId)
        || ($action === 'start' && !applicationChronoDurationIsValid($duration))
        || ($action !== 'start' && !($action === 'restart' && !array_key_exists('id', $arguments))
            && !applicationChronoIdIsValid($id))) {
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

    $previous = $chrono;
    $active = applicationChronoActive($chrono, $now);
    $paused = isset($chrono['pausedAt']);
    if ($action === 'start' && $active) {
        rejectOnlineCommand($connection, 409, 'Un Chrono est déjà en cours.', 'chrono_active');
    }
    if ($action !== 'start' && (($chrono['id'] ?? null) !== $id || (!$active && in_array($action, ['pause', 'resume'], true)))) {
        rejectOnlineCommand($connection, 409, 'Ce Chrono est terminé ou a été remplacé.', 'chrono_stale');
    }
    if ($action === 'start' || $action === 'restart') {
        if ($action === 'restart') {
            $duration = $chrono['durationSeconds'] ?? XAR_CHRONO_DEFAULT_SECONDS;
        }
        $chrono = ['id' => $requestId, 'durationSeconds' => $duration, 'startedAt' => $now, 'endsAt' => $now + $duration * 1000];
    } elseif ($action === 'cancel' && $active) {
        $cancelledAt = max($chrono['pausedAt'] ?? $chrono['startedAt'], $now);
        if ($paused) {
            $chrono = applicationChronoClosePause($chrono, $now);
        }
        $chrono['cancelledAt'] = $cancelledAt;
    } elseif ($action === 'pause' && !$paused) {
        $chrono['pausedAt'] = max($chrono['startedAt'] + ($chrono['pausedDurationMs'] ?? 0), $now);
        $chrono['remainingMs'] = $chrono['endsAt'] - $chrono['pausedAt'];
    } elseif ($action === 'resume' && $paused) {
        $chrono = applicationChronoClosePause($chrono, $now);
    }
    if ($chrono !== $previous) {
        $table['chrono'] = $chrono;
        queueOnlineDomainUpsert($pending, $records, 'table', $table);
    }

    $receipt = [
        'kind' => 'chrono', 'requestId' => $requestId, 'accountId' => $identity['id'], 'actionId' => '', 'sourceKey' => 'table',
        'requestSignature' => $signature, 'expiresAt' => $now + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS, 'result' => [],
    ];
    // Completing a no-op only records the request, without publishing a table revision.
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
