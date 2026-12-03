<?php

declare(strict_types=1);

final class OnlinePlannedStrikeRejection extends RuntimeException
{
    public function __construct(int $status, string $message, public readonly string $errorCode, public readonly array $details)
    {
        parent::__construct($message, $status);
    }
}

function onlineStagingPlannedStrike(PDO $connection, ?bool $stage = null): bool
{
    static $connections;
    $connections ??= new WeakMap();
    if ($stage === true) $connections[$connection] = true;
    if ($stage === false) unset($connections[$connection]);
    return isset($connections[$connection]);
}

function onlinePlannedStrikeExecution(array $records, array $pending, string $id): ?array
{
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    foreach ($activity['abilityExecutions'] ?? [] as $execution) {
        if (($execution['id'] ?? '') === $id) return $execution;
    }
    return null;
}

function onlinePlannedStrikeNext(array $execution, int $minimum = 1): ?array
{
    $step = $execution['workflow']['steps'][$execution['currentStepIndex']] ?? [];
    $state = $execution['stepStates'][$step['id'] ?? ''] ?? [];
    if (($execution['status'] ?? '') !== 'active' || !empty($execution['castingDeferred'])
        || ($execution['defenseGate']['status'] ?? '') === 'pending' || !empty($state['attackRequestId'])) return null;
    foreach ($execution['workflow']['steps'] as $entry) {
        if (!empty($entry['charge']['staged']) || !empty($entry['pathStrike']['staged'])) return null;
    }

    if (($step['type'] ?? '') === 'attack-chain') {
        if (($step['targetMode'] ?? '') !== 'once' || ($step['resolutionMode'] ?? '') !== 'batch'
            || empty($state['awaitingAttack']) || !is_array($state['plan'] ?? null)
            || ($state['queuedAttackCount'] ?? 0) - count($state['attacks'] ?? []) < $minimum
            || applicationChainAttackGate($step, $state) === null) return null;
        $opposed = applicationChainAttackOpposed($step, $state);
        return ['plan'=>$state['plan'], 'prepare'=>false, 'opposed'=>$opposed, 'usesRollMode'=>false,
            'total'=>$opposed && ($execution['openingOppositionMode'] ?? '') === 'total' && empty($state['attacks'])];
    }
    if (($step['type'] ?? '') !== 'allocated-attacks' || ($step['awarenessMode'] ?? 'none') === 'required') return null;
    $plan = $execution['stepStates'][$step['sourceStepId']]['attackPlan'] ?? null;
    if (!is_array($plan) || count($plan) > XAR_PENDING_ATTACK_MAXIMUM) return null;
    $completed = 0;
    $byId = [];
    foreach ($state['targets'] ?? [] as $target) {
        $completed += count($target['attacks'] ?? []);
        $byId[$target['tokenId']] = $target;
    }
    if (count($plan) - $completed < $minimum) return null;
    $strike = $plan[$completed];
    $targetId = $strike['tokenId'];
    $prepared = ($state['pendingTargetTokenId'] ?? '') === $targetId && !empty($state['awaitingAttack']);
    if ((!$prepared && !empty($state['pendingTargetTokenId'])) || !empty($state['awaitingAwareness'])) return null;
    $target = $byId[$targetId] ?? [];
    if (($step['awarenessMode'] ?? 'none') !== 'none' && empty($target['awarenessRolled'])) return null;
    $defense = applicationComplexAbilityDefenseAllowed($execution, $targetId, $step['id']);
    if ($defense === null) return null;
    return ['plan'=>[...$strike, 'targetTokenId'=>$targetId], 'prepare'=>!$prepared, 'total'=>false,
        'opposed'=>$defense && (($step['awarenessMode'] ?? 'none') === 'none' || !empty($target['aware'])),
        'usesRollMode'=>($step['damageMode'] ?? '') === 'weapon'];
}

function onlineExecutePlannedStrikes(
    PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments, bool $isGm
): array {
    $requestId = $arguments['requestId'] ?? null;
    $executionId = $arguments['executionId'] ?? null;
    $revision = $arguments['expectedRevision'] ?? null;
    $mode = $arguments['rollMode'] ?? 'normal';
    if (!is_string($requestId) || preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1
        || !is_string($executionId) || preg_match('/^execution-[A-Za-z0-9_-]{12,120}$/D', $executionId) !== 1 || !is_int($revision) || $revision < 1
        || !in_array($mode, ['normal', 'advantage', 'disadvantage'], true)) {
        rejectOnlineCommand($connection, 400, 'La demande de frappes planifiées est invalide.', 'complex_planned_strikes_invalid');
    }
    $accountId = (string) $identity['id'];
    $signature = onlineCommandRequestSignature('planned-strikes', [$executionId, $revision, $mode, $isGm]);
    $receipt = onlinePersistentCommandReceipt($connection, $records, 'planned-strikes', $requestId, $accountId, $signature, 'planned_strikes');
    $records = array_replace($records, applicationDomainRecords($connection));
    $execution = onlinePlannedStrikeExecution($records, $pending, $executionId);
    if ($receipt['receipt'] !== null) {
        if ($execution === null) rejectOnlineCommand($connection, 404, 'Cette série n’est plus disponible.', 'complex_ability_missing');
        $stored = $receipt['receipt']['result'];
        $projected = onlineComplexAbilityReceiptResult($connection, $records, $table, $accountId, [], ['execution'=>$execution], $isGm,
            (string) ($receipt['receipt']['authoritySignature'] ?? ''));
        return [
            ...onlinePlannedStrikeResponse($connection, $receipt['activity'], $projected['execution'], $stored, $accountId, $isGm),
            'deduplicated'=>true,
        ];
    }
    if ($execution === null) rejectOnlineCommand($connection, 404, 'Cette compétence complexe n’existe plus.', 'complex_ability_missing');
    if (($execution['revision'] ?? null) !== $revision) {
        rejectOnlineCommand($connection, 409, 'La compétence a changé. Actualisez son déroulé.', 'complex_ability_revision_conflict');
    }
    if (!$isGm && ($execution['controllerAccountId'] ?? null) !== $accountId) {
        rejectOnlineCommand($connection, 403, 'Cette compétence ne vous est plus accessible.', 'complex_ability_forbidden');
    }
    if (onlinePlannedStrikeNext($execution, 2) === null) {
        rejectOnlineCommand($connection, 409, 'Cette série attend une décision ou ne contient plus assez de frappes prêtes.', 'complex_planned_strikes_not_ready');
    }

    $pending['activity']['payload'] = $receipt['activity'];
    $pending['activity']['deferActivityUpsert'] = true;
    $startStep = $execution['currentStepIndex'];
    $attacks = [];
    $rolls = [];
    $notifications = [];
    $stored = ['requests'=>[]];
    $projected = null;
    for ($index = 0; $index < XAR_PENDING_ATTACK_MAXIMUM && $execution['currentStepIndex'] === $startStep; $index++) {
        $next = onlinePlannedStrikeNext($execution);
        if ($next === null) break;
        $baseRecords = $records;
        $basePending = $pending;
        $key = spl_object_id($connection);
        $contactExclusions = $GLOBALS['onlineContactUndoExclusions'][$key] ?? null;
        $connection->exec('SAVEPOINT planned_strike');
        onlineStagingPlannedStrike($connection, true);
        $reference = static fn(string $phase): string => 'planned-' . hash('sha256', $requestId . ':' . $index . ':' . $phase);
        $plan = $next['plan'];
        $targetId = $plan['targetTokenId'];
        $weapon = ($execution['workflow']['steps'][$startStep]['damageMode'] ?? '') !== 'configured';
        $expected = $execution['revision'];
        $child = static function (string $phase, array $command) use ($connection, &$records, &$pending, $table, $identity,
            $executionId, $isGm, $reference, &$expected): array {
            $result = onlineUseComplexAbility($connection, $records, $pending, $table, $identity, [
                'action'=>'command', 'executionId'=>$executionId, 'requestId'=>$reference($phase),
                'expectedRevision'=>$expected, 'command'=>$command,
            ], $isGm, authority: ['plannedStrikeChild'=>true]);
            $expected = $result['execution']['revision'];
            return $result;
        };
        try {
            if ($next['prepare']) $child('prepare-target', ['action'=>'prepare-target', 'targetTokenId'=>$targetId]);
            $attackRequestId = $reference('attack');
            $attack = onlineDispatchTargetAttack($connection, $records, $pending, $table, $identity, [
                'requestId'=>$attackRequestId, 'sceneId'=>$execution['sceneId'], 'layerId'=>$execution['layerId'],
                'sourceTokenId'=>$execution['sourceTokenId'], 'targetTokenId'=>$targetId, 'complexExecutionId'=>$executionId,
                'attackKind'=>$weapon ? 'weapon' : 'ability', 'attackId'=>$plan['attackId'],
                'statId'=>$plan['statId'] ?? '', 'opposed'=>$next['opposed'], 'rollMode'=>$next['usesRollMode'] ? $mode : 'normal',
                ...$next['total'] ? ['oppositionMode'=>'total'] : [],
            ], $isGm, ['sceneId'=>$execution['sceneId']]);
            if (empty($attack['attack']['id']) || !empty($attack['pendingAreaGate']) || !empty($attack['pendingValidation'])) {
                rejectOnlineCommand($connection, 409, 'Cette frappe nécessite une décision avant de poursuivre.', 'planned_strike_requires_input');
            }
            $expected = onlinePlannedStrikeExecution($records, $pending, $executionId)['revision'];
            $confirmed = $child('confirm-attack', ['action'=>'confirm-attack', 'attackRequestId'=>$attackRequestId]);
            $projected = $confirmed['execution'];
            $execution = onlinePlannedStrikeExecution($records, $pending, $executionId);
            $connection->exec('RELEASE SAVEPOINT planned_strike');
        } catch (OnlinePlannedStrikeRejection $error) {
            $connection->exec('ROLLBACK TO SAVEPOINT planned_strike');
            $connection->exec('RELEASE SAVEPOINT planned_strike');
            $records = $baseRecords;
            $pending = $basePending;
            if ($contactExclusions === null) unset($GLOBALS['onlineContactUndoExclusions'][$key]);
            else $GLOBALS['onlineContactUndoExclusions'][$key] = $contactExclusions;
            onlineStagingPlannedStrike($connection, false);
            if ($stored['requests'] === [] || !in_array($error->getCode(), [400,403,404,409,423,429], true)) {
                rejectOnlineCommand($connection, $error->getCode(), $error->getMessage(), $error->errorCode, $error->details);
            }
            $stored['stopped'] = ['message'=>$error->getMessage(), 'code'=>$error->errorCode];
            break;
        } finally {
            onlineStagingPlannedStrike($connection, false);
        }
        $attacks = [...$attacks, $attack['attack'], ...($attack['areaAttacks'] ?? [])];
        $rolls = [...$rolls, ...($attack['rolls'] ?? []), ...($confirmed['rolls'] ?? [])];
        $stored['requests'][] = $attackRequestId;
        if (!empty($attack['discordContent'])) $notifications[] = $attack['discordContent'];
        $hit = $attack['attack']['hit'] ?? [];
        if ($next['usesRollMode'] && $mode !== 'normal' && ($hit['rollMode'] ?? '') === $mode && count($hit['attempts'] ?? []) === 2) {
            $stored['rollModeResult'] = ['rollMode'=>$mode, 'attempts'=>array_map(static fn(array $attempt): array =>
                array_intersect_key($attempt, ['rawD100'=>true, 'total'=>true]), $hit['attempts'])];
            $mode = 'normal';
        }
    }

    if ($stored['requests'] === []) {
        rejectOnlineCommand($connection, 409, 'La prochaine frappe de cette série attend une décision.', 'complex_planned_strikes_not_ready');
    }
    $receipt['receipts'] = array_values(array_filter($pending['activity']['payload']['resourceReceipts'] ?? [],
        static fn(mixed $row): bool => is_array($row) && (int) ($row['expiresAt'] ?? 0) > $receipt['now']));
    onlineStorePersistentCommandReceipt($records, $pending, $receipt, 'planned-strikes', $requestId, $accountId,
        'combat-' . $requestId, $executionId, $signature, $stored, $isGm ? 'gm' : 'player');
    $stagedActivity = $pending['activity'];
    unset($pending['activity']);
    if (isset($stagedActivity['settledOverdriveDebtIds'])) {
        $pending['activity']['settledOverdriveDebtIds'] = $stagedActivity['settledOverdriveDebtIds'];
    }
    queueOnlineDomainUpsert($pending, $records, 'activity', $stagedActivity['payload']);
    return ['execution'=>$projected, 'attacks'=>$attacks, 'rolls'=>applicationUniqueRolls($rolls), 'deduplicated'=>false,
        ...array_intersect_key($stored, ['rollModeResult'=>true,'stopped'=>true]),
        'discordContent'=>onlineUtf8ByteSlice(implode("\n\n", $notifications), 1900)];
}

function onlinePlannedStrikeResponse(
    PDO $connection, array $activity, array $execution, array $stored, string $accountId, bool $isGm
): array {
    $attacks = [];
    $rolls = [];
    foreach ($stored['requests'] ?? [] as $requestId) {
        $receipt = applicationAttackReceiptByRequest($connection, $activity, $requestId, applicationResourceReceiptClock());
        $attack = $receipt['attack'] ?? null;
        if (!is_array($attack) || ($receipt['accountId'] ?? '') !== $accountId
            || ($attack['complexExecutionId'] ?? '') !== $execution['id'] || (!$isGm && ($attack['visibility'] ?? '') === 'gm')) continue;
        $attacks[] = $isGm ? $attack : publicOnlineAttackResult($attack, true, false);
        $rolls = [...$rolls, ...onlineAttackResponseRollFields($attack, $isGm, true, false)['rolls']];
    }
    return ['execution'=>$execution, 'attacks'=>$attacks, 'rolls'=>applicationUniqueRolls($rolls),
        ...array_intersect_key($stored, ['rollModeResult'=>true,'stopped'=>true,'actionUndone'=>true])];
}
