<?php
declare(strict_types=1);
require_once __DIR__.'/ability-rule-presets.php';

function applicationCancelAttacksForDeletedTokens(PDO $connection, array $changes): array
{
    $removed = [];
    $removedScenes = [];
    $arrivals = [];
    $activityIndex = null;
    foreach ($changes as $index => $change) {
        $key = $change['key'];
        if ($key === 'activity') $activityIndex = $index;
        if ($change['operation'] === 'delete' && str_starts_with($key, 'scene:')) {
            $removedScenes[substr($key, 6)] = true;
        }
        if (str_starts_with($key, 'token:')) {
            [, $sceneId, $tokenId] = explode(':', $key, 3);
            if ($change['operation'] === 'delete') $removed[$sceneId][$tokenId] = true;
            elseif ($change['operation'] === 'upsert' && !isset($change['current'])) $arrivals[$tokenId] = true;
        }
    }
    if ($removed === [] && $removedScenes === []) return $changes;

    $records = applicationDomainRecords($connection, ['activity']);
    $stored = applicationDomainPayload($records, 'activity');
    $activity = $activityIndex === null ? $stored : ($changes[$activityIndex]['payload'] ?? $stored);
    $reconciled = applicationCancelPendingAttacksForRemovedTokens(
        $activity, $removed, (int) floor(microtime(true) * 1000), $stored, $removedScenes, $arrivals
    );
    if ($reconciled === $activity) return $changes;

    $prepared = prepareApplicationDomainUpsert('activity', $reconciled, $records['activity'] ?? null);
    if ($prepared === null) {
        if ($activityIndex !== null) unset($changes[$activityIndex]);
        return array_values($changes);
    }
    if ($activityIndex === null) $changes[] = $prepared;
    else $changes[$activityIndex] = $prepared;
    return $changes;
}

function applicationPrunePreparedAreaTargets(array $attack, array $removed): ?array
{
    $gate = $attack['areaGate'] ?? null;
    if (($attack['status'] ?? '') !== 'pending' || ($gate['version'] ?? null) !== 1
        || !in_array($gate['kind'] ?? '', ['defense-selection','chance','device-damage','complex-start'], true)
        || !is_array($gate['targetTokenIds'] ?? null) || isset($gate['resolutionSignature'])
        || !empty($gate['resolving']) || isset($removed[$attack['sourceTokenId'] ?? ''])) {
        return null;
    }

    $request = $gate['requestBody'] ?? [];
    $definition = $gate['definition'] ?? [];
    $targeting = $definition['damageTargeting'] ?? [];
    $requestTarget = $request['targetTokenId'] ?? '';
    $area = ($targeting['mode'] ?? '') === 'area' && ($request['targetingMode'] ?? '') !== 'single';
    $anchor = $area && ($targeting['origin'] ?? 'target') === 'target' ? $requestTarget : '';
    $finalChargeTarget = $gate['kind'] === 'complex-start' && applicationIsBodyCharge($definition)
        ? ($request['initialSelection']['allocations'][0]['tokenId'] ?? $request['chargeSelection']['allocations'][0]['tokenId'] ?? '')
        : '';
    if (isset($removed[$anchor]) || isset($removed[$finalChargeTarget])) return null;

    $missingIds = array_values(array_intersect($gate['targetTokenIds'], array_keys($removed)));
    if ($missingIds === [] && !isset($removed[$requestTarget]) && !isset($removed[$attack['targetTokenId'] ?? ''])) {
        return $attack;
    }
    $survivingIds = array_values(array_diff($gate['targetTokenIds'], $missingIds));
    $keepEmpty = ($definition['terrainBarrier']['shape'] ?? '') === 'thorn-wall'
        || ($gate['kind'] === 'device-damage' && ($gate['deviceDamage']['effectType'] ?? '') === 'beam'
            && function_exists('applicationIsTrassBeam') && applicationIsTrassBeam($gate['deviceDamage']['device'] ?? []));
    if ($survivingIds === [] && !$keepEmpty) return null;
    if (isset($removed[$requestTarget])) {
        if (is_array($request['targetTokenIds'] ?? null)) {
            $request['targetTokenId'] = $survivingIds[0];
        } elseif ($area && in_array($targeting['origin'] ?? '', ['point','caster'], true)) {
            $request['targetTokenId'] = $attack['sourceTokenId'];
        } else return null;
    }
    if (isset($removed[$attack['targetTokenId'] ?? ''])) {
        // An older record may name the placeholder at its top level as well.
        if (!$area && !is_array($request['targetTokenIds'] ?? null)) return null;
        $attack['targetTokenId'] = $request['targetTokenId'];
    }
    $ids = array_fill_keys($survivingIds, true);
    $keepIds = static fn(array $values): array => array_values(array_filter($values, static fn($id): bool => isset($ids[$id])));
    $keepRows = static fn(array $values): array => array_values(array_filter($values,
        static fn(mixed $row): bool => is_array($row) && isset($ids[$row['tokenId'] ?? ''])));
    $gate['targetTokenIds'] = $survivingIds;
    $gate['removedTargetTokenIds'] = array_values(array_unique([...($gate['removedTargetTokenIds'] ?? []), ...$missingIds]));
    foreach (['defenseEligibleTokenIds', 'defenseTokenIds'] as $field) {
        if (is_array($gate[$field] ?? null)) $gate[$field] = $keepIds($gate[$field]);
    }
    foreach (['targetParties', 'targetUnitIds', 'targetNames'] as $field) {
        if (is_array($gate[$field] ?? null)) $gate[$field] = array_intersect_key($gate[$field], $ids);
    }
    if (is_array($gate['preparedHit']['outcomes'] ?? null)) {
        $gate['preparedHit']['outcomes'] = array_intersect_key($gate['preparedHit']['outcomes'], $ids);
    }
    if (is_array($gate['deviceDamage']['targets'] ?? null)) {
        $gate['deviceDamage']['targets'] = $keepRows($gate['deviceDamage']['targets']);
    }
    if (is_array($request['targetTokenIds'] ?? null)) $request['targetTokenIds'] = $keepIds($request['targetTokenIds']);
    foreach (['initialSelection', 'chargeSelection'] as $selection) {
        foreach (['allocations', 'attackPlan'] as $field) {
            if (is_array($request[$selection][$field] ?? null)) {
                $request[$selection][$field] = $keepRows($request[$selection][$field]);
            }
        }
        if (is_array($request[$selection]['pathTargetTokenIds'] ?? null)) {
            $request[$selection]['pathTargetTokenIds'] = $keepIds($request[$selection]['pathTargetTokenIds']);
        }
    }
    if (is_array($gate['requestBody'] ?? null)) $gate['requestBody'] = $request;
    $attack['areaGate'] = $gate;
    return $attack;
}

function applicationPruneActiveAllocatedStrikes(array $activity, array $removed, array $arrivals, int $now): array
{
    if (empty($activity['abilityExecutions'])) return $activity;
    $receiptsByRequest = array_column($activity['attackReceipts'] ?? [], 'attack', 'requestId');
    foreach ($activity['abilityExecutions'] as &$execution) {
        $deleted = array_diff_key($removed[$execution['sceneId'] ?? ''] ?? [], $arrivals);
        if ($deleted === [] || ($execution['status'] ?? '') !== 'active'
            || ($execution['defenseGate']['status'] ?? '') === 'pending') continue;

        $steps = $execution['workflow']['steps'] ?? [];
        $step = $steps[$execution['currentStepIndex'] ?? -1] ?? [];
        if (($step['type'] ?? '') !== 'allocated-attacks') continue;
        $sourceStep = array_column($steps, null, 'id')[$step['sourceStepId']] ?? [];
        if (($sourceStep['type'] ?? '') !== 'targets' || !empty($sourceStep['sourceMovementStepId'])) continue;

        $selection = $execution['stepStates'][$sourceStep['id']] ?? [];
        $state = $execution['stepStates'][$step['id']] ?? applicationComplexAbilityInitialStepState($step);
        $previousSelection = $selection;
        $previousState = $state;
        $targetIds = [...array_column($selection['allocations'] ?? [], 'tokenId'),
            ...array_column($state['targets'] ?? [], 'tokenId'), $state['pendingTargetTokenId'] ?? ''];
        if (array_intersect($targetIds, array_keys($deleted)) === []) continue;

        applicationComplexAbilityInitializeAllocatedTargets($execution, $step, $state, []);
        $pendingId = $state['pendingTargetTokenId'] ?? '';
        $requestId = $state['attackRequestId'] ?? '';
        if (isset($deleted[$pendingId])) {
            $attack = $receiptsByRequest[$requestId] ?? [];
            if ($requestId !== '' && ($attack['complexExecutionId'] ?? '') === $execution['id']
                && ($attack['sourceTokenId'] ?? '') === $execution['sourceTokenId']
                && ($attack['sceneId'] ?? '') === $execution['sceneId'] && ($attack['targetTokenId'] ?? '') === $pendingId
                && !in_array($attack['status'] ?? '', ['', 'pending', 'awaiting-opposition'], true)) {
                foreach ($state['targets'] as &$target) {
                    if ($target['tokenId'] !== $pendingId || in_array($requestId, array_column($target['attacks'], 'requestId'), true)) continue;
                    $target['attacks'][] = applicationComplexAbilityAttackResult($attack);
                    break;
                }
                unset($target);
            }
            $state['pendingTargetTokenId'] = '';
            $state['awaitingAttack'] = false;
            $state['awaitingAwareness'] = false;
            $state['attackRequestId'] = '';
        }

        $remainingTargets = [];
        $historicalCounts = [];
        $done = 0;
        foreach ($state['targets'] as $target) {
            $count = count($target['attacks'] ?? []);
            $done += $count;
            if (isset($deleted[$target['tokenId']])) {
                if ($count === 0) continue;
                $historicalCounts[$target['tokenId']] = $count;
                $target['attackCount'] = $count;
            }
            $remainingTargets[] = $target;
        }
        $state['targets'] = $remainingTargets;

        $allocations = [];
        foreach ($selection['allocations'] ?? [] as $entry) {
            $id = $entry['tokenId'];
            if (isset($deleted[$id])) {
                if (!isset($historicalCounts[$id])) continue;
                $entry['count'] = $historicalCounts[$id];
            }
            $allocations[] = $entry;
        }
        $selection['allocations'] = $allocations;
        if (is_array($selection['defenseTokenIds'] ?? null)) {
            $selection['defenseTokenIds'] = array_values(array_diff($selection['defenseTokenIds'], array_keys($deleted)));
        }
        if (is_array($selection['attackPlan'] ?? null)) {
            $plan = $selection['attackPlan'];
            $selection['attackPlan'] = [...array_slice($plan, 0, $done),
                ...array_values(array_filter(array_slice($plan, $done), static fn(array $strike): bool => !isset($deleted[$strike['tokenId']])))];
        }
        if ($selection === $previousSelection && $state === $previousState) continue;
        $execution['stepStates'][$sourceStep['id']] = $selection;
        $execution['stepStates'][$step['id']] = $state;
        if (!array_filter($state['targets'], static fn(array $target): bool => count($target['attacks']) < $target['attackCount'])) {
            applicationComplexAbilityFinishStep($execution, $execution['stepStates'][$step['id']], $now);
        }
        $execution['revision']++;
        $execution['updatedAt'] = $now;
    }
    unset($execution);
    return $activity;
}

function applicationPruneRemovedTokenAbilityTimers(
    array $activity, array $removed, string $deletedAt, array $stored = [], array $removedScenes = [], array $arrivals = []
): array {
    $timers = array_column([...($stored['actionTimers'] ?? []), ...($activity['actionTimers'] ?? [])], null, 'id');
    $removedTimers = [];
    foreach ($timers as $id => $timer) {
        $tokenId = (string) ($timer['tokenId'] ?? '');
        if ($id === '' || $tokenId === '' || ($timer['characterId'] ?? '') !== ''
            || ($timer['abilityId'] ?? '') === '' || ($timer['kind'] ?? '') === 'weapon-turn-limit') continue;
        $sceneId = (string) ($timer['sceneId'] ?? '');
        if (isset($removedScenes[$sceneId]) || (isset($removed[$sceneId][$tokenId]) && !isset($arrivals[$tokenId]))) {
            $removedTimers[$id] = true;
        }
    }
    if ($removedTimers !== []) {
        $activity['actionTimers'] = array_values(array_filter($activity['actionTimers'] ?? [],
            static fn(mixed $timer): bool => !isset($removedTimers[$timer['id'] ?? ''])));
        $tombstones = array_column($activity['actionTimerTombstones'] ?? [], null, 'id');
        foreach (array_keys($removedTimers) as $id) {
            unset($tombstones[$id]);
            $tombstones[$id] = ['id' => $id, 'deletedAt' => $deletedAt];
        }
        $activity['actionTimerTombstones'] = array_slice(array_values($tombstones), -1000);
    }
    return $activity;
}

function applicationCancelPendingAttacksForRemovedTokens(
    array $activity, array $removed, int $now, ?array $stored = null, array $removedScenes = [], array $arrivals = []
): array
{
    if ($removed === [] && $removedScenes === []) return $activity;
    $stored ??= $activity;
    $activity = applicationPruneRemovedTokenAbilityTimers($activity, $removed, gmdate('c', intdiv($now, 1000)), $stored, $removedScenes, $arrivals);
    foreach ($activity['abilityExecutions'] ?? [] as $index => $execution) {
        if (($execution['status'] ?? '') !== 'active' || !applicationIsBodyCharge($execution)) continue;
        $sceneId = $execution['sceneId'];
        $sourceId = $execution['sourceTokenId'];
        $sourceDeleted = isset($removed[$sceneId][$sourceId]) && !isset($arrivals[$sourceId]);
        if (!$sourceDeleted && !isset($removedScenes[$sceneId])) continue;
        $activity['abilityExecutions'][$index] = applyApplicationComplexAbilityCommand(
            $execution,
            ['action' => 'cancel', 'expectedRevision' => $execution['revision']],
            ['actor' => ['id' => 'system', 'role' => 'gm', 'name' => 'Système'], 'now' => $now]
        );
    }
    foreach (['damageOverTime', 'pendingDotResolutions'] as $field) {
        if (!is_array($activity[$field] ?? null)) continue;
        $activity[$field] = array_values(array_filter($activity[$field], static function (mixed $effect) use ($removed, $removedScenes, $arrivals): bool {
            if (!is_array($effect)) return true;
            $sceneId = $effect['sceneId'] ?? '';
            $targetId = $effect['targetTokenId'] ?? '';
            return !is_string($sceneId) || (!isset($removedScenes[$sceneId])
                && (!is_string($targetId) || !isset($removed[$sceneId][$targetId]) || isset($arrivals[$targetId])));
        }));
    }
    $removedIds = [];
    foreach ($removed as $tokens) $removedIds += $tokens;
    $attackParties = static fn(array $attack): array => [$attack['sourceTokenId'] ?? '', $attack['targetTokenId'] ?? '',
        $attack['areaGate']['requestBody']['targetTokenId'] ?? '',
        ...(is_array($attack['areaGate']['targetTokenIds'] ?? null) ? $attack['areaGate']['targetTokenIds'] : [])];
    $wasOmittedByClient = static function (mixed $attack) use ($removedIds, $attackParties): bool {
        if (!is_array($attack)) return false;
        foreach ($attackParties($attack) as $id) if (is_string($id) && isset($removedIds[$id])) return true;
        return false;
    };
    $involvesRemovedParty = static function (mixed $attack) use ($removed, $removedScenes, $attackParties): bool {
        if (!is_array($attack) || !is_string($attack['sceneId'] ?? null)) return false;
        if (isset($removedScenes[$attack['sceneId']])) return true;
        $removedOnScene = $removed[$attack['sceneId']] ?? [];
        if ($removedOnScene === []) return false;
        foreach ($attackParties($attack) as $id) if (is_string($id) && isset($removedOnScene[$id])) return true;
        return false;
    };

    $active = static fn(mixed $attack): bool => is_array($attack)
        && is_string($attack['id'] ?? null)
        && in_array($attack['status'] ?? null, ['pending', 'awaiting-opposition'], true);
    $precisionOutcome = static fn(mixed $attack): bool => $active($attack)
        && ($attack['validationKind'] ?? null) === 'outcome' && ($attack['attackKind'] ?? null) === 'ability'
        && ($attack['attackId'] ?? null) === XAR_PRECISION_SERPENTAIRE_ID;
    $previousAndCurrent = [];
    foreach ([$stored, $activity] as $state) {
        foreach ($state['pendingAttacks'] ?? [] as $attack) {
            if ($active($attack)) $previousAndCurrent[$attack['id']] = $attack;
        }
    }
    $survivingChildren = [];
    foreach ($previousAndCurrent as $attack) {
        if ($precisionOutcome($attack) && !empty($attack['weaponAttackParentId']) && !$involvesRemovedParty($attack)) {
            $survivingChildren[$attack['weaponAttackParentId']] = true;
        }
    }
    $keepPrecisionAnchor = static fn(mixed $attack): bool => $precisionOutcome($attack)
        && !empty($attack['deferredAbilityCast']) && isset($survivingChildren[$attack['id']])
        && !isset($removedScenes[$attack['sceneId']]) && !isset($removed[$attack['sceneId']][$attack['sourceTokenId']]);
    $prunedAreas = [];
    foreach ([$activity, $stored] as $state) {
        foreach ($state['pendingAttacks'] ?? [] as $attack) {
            if (!$active($attack) || !$involvesRemovedParty($attack) || isset($removedScenes[$attack['sceneId']])) continue;
            $deleted = array_diff_key($removed[$attack['sceneId']] ?? [], $arrivals);
            $pruned = applicationPrunePreparedAreaTargets($attack, $deleted);
            if ($pruned !== null && $pruned !== $attack) $prunedAreas[$attack['id']] = $pruned;
        }
    }
    $shouldRetire = static fn(array $attack): bool => ($involvesRemovedParty($attack) || !empty($attack['precisionPrimaryRemoved']))
        && !isset($prunedAreas[$attack['id']]) && !$keepPrecisionAnchor($attack);
    $retired = array_filter($previousAndCurrent, $shouldRetire);
    $pending = $activity['pendingAttacks'] ?? [];
    $pendingIds = array_fill_keys(array_column($pending, 'id'), true);
    foreach ($stored['pendingAttacks'] ?? [] as $attack) {
        // Older clients filter by token ID alone when sending their snapshot.
        if (!$active($attack) || !$wasOmittedByClient($attack) || $shouldRetire($attack)
            || isset($pendingIds[$attack['id']])) continue;
        $pending[] = $attack;
        $pendingIds[$attack['id']] = true;
    }
    foreach ($pending as $index => $attack) {
        if (isset($prunedAreas[$attack['id']]) && $active($attack)) {
            $pending[$index] = $prunedAreas[$attack['id']];
        } elseif ($keepPrecisionAnchor($attack) && $involvesRemovedParty($attack)) {
            $pending[$index]['precisionPrimaryRemoved'] = true;
        }
    }
    $receipts = [];
    foreach ($activity['attackReceipts'] ?? [] as $receipt) {
        if (is_string($receipt['requestId'] ?? null)) $receipts[$receipt['requestId']] = $receipt;
    }
    foreach ($stored['attackReceipts'] ?? [] as $receipt) {
        // An older MJ client may send the deletion with those receipts already
        // omitted. The deletion is no reason to discard replay protection.
        $attack = $receipt['attack'] ?? null;
        if ((!$involvesRemovedParty($attack) && !isset($retired[$attack['id'] ?? '']) && !$wasOmittedByClient($attack))
            || !is_string($receipt['requestId'] ?? null)) continue;
        $current = $receipts[$receipt['requestId']] ?? null;
        if ($current === null || (!$active($attack) && $active($current['attack'] ?? null))) {
            $receipts[$receipt['requestId']] = $receipt;
        }
    }
    if ($retired === [] && $prunedAreas === [] && array_values($receipts) === ($activity['attackReceipts'] ?? [])
        && $pending === ($activity['pendingAttacks'] ?? [])) {
        return applicationPruneActiveAllocatedStrikes($activity, $removed, $arrivals, $now);
    }

    foreach ($receipts as &$receipt) {
        $attack = $receipt['attack'] ?? null;
        if (!$active($attack)) continue;
        if (isset($prunedAreas[$attack['id']])) {
            $receipt['attack'] = $prunedAreas[$attack['id']];
            continue;
        }
        if (!isset($retired[$attack['id']])) continue;
        $attack['status'] = 'cancelled';
        $deleted = array_diff_key($removed[$attack['sceneId']] ?? [], $arrivals);
        if (isset($removedScenes[$attack['sceneId']]) || array_intersect($attackParties($attack), array_keys($deleted)) !== []) {
            $attack['removedParty'] = true;
        }
        $attack['resolvedAt'] = $now;
        unset($attack['deferredAbilityCast'], $attack['oppositionAbility'], $attack['cast']['pendingValidation']);
        if (is_array($attack['areaGate'] ?? null)) {
            // This attack cannot be released after an essential participant disappears.
            $attack['areaGate']['resolutionSignature'] = json_encode(['reject', []], JSON_THROW_ON_ERROR);
            $attack['areaGate']['defenseTokenIds'] = [];
            unset($attack['areaGate']['resolving']);
        }
        $receipt['attack'] = $attack;
        $receipt['expiresAt'] = $now + XAR_ATTACK_RECEIPT_TTL_MILLISECONDS;
    }
    unset($receipt);

    $activity['attackReceipts'] = array_values($receipts);
    $activity['pendingAttacks'] = array_values(array_filter($pending,
        static fn(mixed $attack): bool => !$active($attack) || !isset($retired[$attack['id']])));
    return applicationPruneActiveAllocatedStrikes($activity, $removed, $arrivals, $now);
}
