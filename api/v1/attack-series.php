<?php

declare(strict_types=1);

function onlineAttackReadyForSeriesApproval(array $attack): bool
{
    $damage = $attack['finalDamage'] ?? null;
    $kind = $attack['validationKind'] ?? '';
    return ($attack['status'] ?? '') === 'pending'
        && (is_int($damage) || is_float($damage)) && is_finite((float) $damage) && $damage >= 0
        && !in_array($kind, ['area-gate', 'reaction'], true)
        && empty($attack['areaGate']) && empty($attack['projectileGate']['pending'])
        && empty($attack['deferredAbilityCast']) && empty($attack['oppositionAbility'])
        && !($kind === 'outcome' && ($attack['attackKind'] ?? '') === 'ability'
            && ($attack['attackId'] ?? '') === XAR_PRECISION_SERPENTAIRE_ID && !empty($attack['weaponAttackParentId']))
        && ($kind === 'outcome'
            ? in_array($attack['provisionalStatus'] ?? '', ['applied', 'blocked', 'missed', 'defended'], true)
            : $damage > 0);
}

function onlineAttackSeriesParties(
    PDO $connection, array &$records, array $pending, array $attack, string $decision, ?string &$errorCode
): array {
    $parties = onlinePendingAttackParties($connection, $records, $attack, true, $pending, errorCode: $errorCode);
    $approval = $decision === 'approve';
    $damage = $attack['finalDamage'] ?? 0;
    $appliesDamage = $approval && (($attack['validationKind'] ?? '') !== 'outcome'
        || (($attack['provisionalStatus'] ?? '') === 'applied' && $damage > 0));
    // The usual single handlers detect these states during damage or opposition.
    // Recognizing them before the next write lets a series preserve its confirmed prefix.
    if (!$approval || $appliesDamage) {
        $target = $parties['target'];
        if (!is_numeric($target['maxHp'] ?? null) || (float) $target['maxHp'] <= 0) {
            $errorCode = 'target_health_missing';
            throw new RuntimeException('Cette cible ne possède pas de points de vie.', 409);
        }
        if (onlineTokenIsDead($target, $parties['targetController'] !== '')) {
            $errorCode = 'target_already_defeated';
            throw new RuntimeException('Cette cible est déjà morte.', 409);
        }
    }
    return $parties;
}

function onlinePerformAttackSeries(
    PDO $connection, array &$records, array &$pending, array $identity, array $arguments, string $activeSceneId
): array {
    if (!onlineIdentityIsGm($identity)) {
        rejectOnlineCommand($connection, 403, 'Les décisions de série sont réservées au MJ.', 'gm_required');
    }
    $requestId = $arguments['requestId'] ?? null;
    $executionId = $arguments['executionId'] ?? null;
    $sceneId = $arguments['sceneId'] ?? null;
    $layerId = $arguments['layerId'] ?? null;
    $ids = $arguments['attackIds'] ?? null;
    $decision = $arguments['decision'] ?? null;
    $statId = $arguments['statId'] ?? '';
    $jokerCount = $arguments['jokerCount'] ?? 0;
    $rollMode = $arguments['rollMode'] ?? 'normal';
    $validMode = in_array($rollMode, ['normal', 'advantage', 'disadvantage'], true);
    $validChoice = $decision === 'roll'
        ? is_string($statId) && $statId !== '' && strlen($statId) <= 160 && is_int($jokerCount) && $jokerCount >= 0 && $validMode
        : $statId === '' && $jokerCount === 0 && $rollMode === 'normal';
    if (($arguments['confirmed'] ?? null) !== true || !is_string($requestId)
        || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1
        || !is_string($executionId) || preg_match('/^execution-[A-Za-z0-9_-]{12,120}$/D', $executionId) !== 1
        || !is_string($sceneId) || $sceneId === '' || strlen($sceneId) > 180
        || !in_array($layerId, ['basement', 'ground', 'upper'], true)
        || !in_array($decision, ['approve', 'roll', 'skip'], true) || !$validChoice
        || !is_array($ids) || !array_is_list($ids) || count($ids) < 2 || count($ids) > XAR_PENDING_ATTACK_MAXIMUM
        || $jokerCount > count($ids)
        || count(array_filter($ids, static fn(mixed $id): bool => is_string($id)
            && preg_match('/^attack-[A-Za-z0-9_-]{12,80}$/D', $id) === 1)) !== count($ids)
        || count(array_unique($ids)) !== count($ids)
        || array_key_exists('abilityId', $arguments) || array_key_exists('optionId', $arguments)) {
        rejectOnlineCommand($connection, 400, 'Confirmez une liste valide de frappes pour cette série.', 'invalid_attack_series');
    }
    $signature = hash('sha256', onlineCommandRequestSignature('token.attack.series',
        [$executionId, $sceneId, $layerId, $ids, $decision, $statId, $jokerCount, $rollMode]));
    $receipt = onlinePersistentCommandReceipt($connection, $records, 'attack-series', $requestId,
        $identity['id'], $signature, 'attack_series');
    if ($receipt['receipt'] !== null) return [...$receipt['receipt']['result'], 'deduplicated'=>true];

    $activity = $receipt['activity'];
    $queued = array_column($activity['pendingAttacks'] ?? [], null, 'id');
    $first = $queued[$ids[0]] ?? [];
    $targetId = $first['targetTokenId'] ?? null;
    $status = $decision === 'approve' ? 'pending' : 'awaiting-opposition';
    $group = array_filter($queued, static fn(array $attack): bool => ($attack['status'] ?? '') === $status
        && empty($attack['areaGate']) && ($attack['validationKind'] ?? '') !== 'area-gate'
        && ($attack['complexExecutionId'] ?? '') === $executionId && ($attack['targetTokenId'] ?? null) === $targetId
        && ($attack['sceneId'] ?? '') === $sceneId && onlinePersistedLayerId($attack) === $layerId);
    $execution = null;
    foreach ($activity['abilityExecutions'] ?? [] as $candidate) {
        if (($candidate['id'] ?? '') === $executionId) {
            $execution = $candidate;
            break;
        }
    }
    if ($targetId === null || array_keys($group) !== $ids || ($execution['status'] ?? '') !== 'completed') {
        rejectOnlineCommand($connection, 409, 'La série a changé. Examinez la liste actualisée.', 'stale_attack_series');
    }
    if ($decision === 'approve') {
        foreach ($group as $attack) {
            if (!onlineAttackReadyForSeriesApproval($attack)) {
                rejectOnlineCommand($connection, 409, 'Une frappe de cette série doit être validée individuellement.', 'attack_series_individual_approval_required');
            }
        }
    }

    $pending['activity']['payload'] = $activity;
    $pending['activity']['deferActivityUpsert'] = true;
    $result = ['attacks'=>[]];
    $notifications = [];
    $defeated = false;
    foreach ($group as $attack) {
        $id = $attack['id'];
        $parties = null;
        if (!$defeated) {
            $errorCode = null;
            try {
                $parties = onlineAttackSeriesParties($connection, $records, $pending, $attack, $decision, $errorCode);
            } catch (RuntimeException $error) {
                if ($errorCode === null || !in_array($error->getCode(), [404, 409], true)) throw $error;
                if ($result['attacks'] === []) rejectOnlineCommand($connection, $error->getCode(), $error->getMessage(), $errorCode);
                $result['stopped'] = ['attackId'=>$id, 'message'=>$error->getMessage()];
                break;
            }
            if ($decision !== 'approve' && $parties['targetController'] !== '') {
                rejectOnlineCommand($connection, 403, 'Ces défenses appartiennent au contrôleur de la cible.', 'attack_series_defender_forbidden');
            }
        }
        if ($decision === 'approve') {
            $resolution = onlineResolvePendingAttackDecision($connection, $records, $pending, $identity, $id, 'approve', validatedParties: $parties);
        } else {
            $useJoker = !$defeated && $jokerCount > 0;
            $resolution = onlinePerformAttackOpposition($connection, $records, $pending, $identity, [
                'requestId'=>'series-opp-' . hash('sha256', $requestId . ':' . $id),
                'attackId'=>$id, 'decision'=>$defeated ? 'cancel' : $decision, 'statId'=>$statId,
                'rollMode'=>$rollMode, ...($useJoker ? ['useJoker'=>true] : []),
            ], true, $activeSceneId, validatedParties: $parties);
            if ($useJoker) $jokerCount--;
        }
        $settled = $resolution['attack'];
        $entry = ['id'=>$id, 'status'=>$settled['status']];
        $opposition = $settled['opposition'] ?? [];
        if (is_array($opposition['attempts'] ?? null)) {
            $attempts = array_map(static fn(array $attempt): array =>
                array_intersect_key($attempt, ['rawD100'=>true, 'total'=>true]), $opposition['attempts']);
            $entry['opposition'] = ['rollMode'=>$opposition['rollMode'], 'attempts'=>$attempts];
            if (empty($attack['defenseStatId']) && $rollMode !== 'normal' && $rollMode === $opposition['rollMode']
                && count($attempts) === 2 && count(array_filter($attempts, static fn(array $attempt): bool =>
                    is_numeric($attempt['rawD100'] ?? $attempt['total'] ?? null))) === 2) {
                $rollMode = 'normal';
            }
        }
        $result['attacks'][] = $entry;
        if (!empty($resolution['discordContent'])) $notifications[] = $resolution['discordContent'];
        if ($decision !== 'approve' && ($settled['currentHp'] ?? 0) < 0) $defeated = true;
    }

    $receipt['receipts'] = array_values(array_filter($pending['activity']['payload']['resourceReceipts'] ?? [],
        static fn(array $entry): bool => (int) ($entry['expiresAt'] ?? 0) > $receipt['now']));
    onlineStorePersistentCommandReceipt($records, $pending, $receipt, 'attack-series', $requestId,
        $identity['id'], 'combat-' . $requestId, $executionId, $signature, $result);
    $stagedActivity = $pending['activity'];
    unset($pending['activity']);
    if (isset($stagedActivity['settledOverdriveDebtIds'])) {
        $pending['activity']['settledOverdriveDebtIds'] = $stagedActivity['settledOverdriveDebtIds'];
    }
    queueOnlineDomainUpsert($pending, $records, 'activity', $stagedActivity['payload']);
    return [...$result, 'deduplicated'=>false, 'discordContent'=>onlineUtf8ByteSlice(implode("\n\n", $notifications), 1900)];
}
