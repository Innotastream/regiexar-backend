<?php
declare(strict_types=1);

final class OnlineAreaGateMovementConflict extends RuntimeException
{
    public function __construct(string $message, public readonly array $movement)
    {
        $first = $movement[0]['message'] ?? '';
        $more = count($movement) > 1 ? ' Consultez les autres pions indiqués.' : '';
        parent::__construct(trim($message . ' ' . $first . $more), 409);
    }
}

function onlineAreaGatePosition(mixed $value): ?array
{
    if (!is_array($value)) return null;
    foreach (['x', 'y'] as $axis) {
        $number = $value[$axis] ?? null;
        if ((!is_int($number) && !is_float($number)) || !is_finite((float) $number)
            || $number < 0 || $number > 100) return null;
    }
    return ['x'=>(float) $value['x'], 'y'=>(float) $value['y']];
}

function onlineAreaGatePreparedParty(array $attack, string $id): array
{
    $gate = $attack['areaGate'];
    if ($id === ($attack['sourceTokenId'] ?? '') && ($gate['kind'] ?? '') !== 'device-damage') {
        return $gate['sourceParty'] ?? [];
    }
    $finalId = onlineBodyChargeGateFinalId($gate);
    $eligible = $finalId === null ? ($gate['targetTokenIds'] ?? []) : [$finalId];
    return in_array($id, $eligible, true) ? ($gate['targetParties'][$id] ?? []) : [];
}

function onlineAreaGateTokenName(array $attack, string $id, ?array $token): string
{
    $preparedName = $id === ($attack['sourceTokenId'] ?? '')
        ? ($attack['sourceName'] ?? '') : ($attack['areaGate']['targetNames'][$id] ?? '');
    return trim((string) ($token['name'] ?? $preparedName)) ?: 'Pion retiré';
}

function onlineAreaGateSceneMap(PDO $db, array &$records, array $pending, string $sceneId): array
{
    $mapKey = 'map:' . $sceneId;
    if (!isset($records[$mapKey]) && !isset($pending[$mapKey])) {
        $records = array_replace($records, applicationDomainRecords($db, [$mapKey]));
    }
    $map = onlineLightPendingDomainPayload($records, $pending, $mapKey);
    if ($map === []) return [];
    $tokens = onlineSceneTokensForLights($db, $records, $pending, $sceneId);
    $order = onlineLightPendingDomainPayload($records, $pending, 'token-index:' . $sceneId)['order'] ?? [];
    $ids = array_fill_keys($order, true);
    $map['tokens'] = array_values(array_filter($tokens, static fn(array $token): bool => isset($ids[$token['id']])));
    return $map;
}

function onlineAreaGateCanAffectHidden(array $attack, string $id): bool
{
    $gate = $attack['areaGate'];
    if (($gate['kind'] ?? '') === 'device-damage') {
        return (applicationEffectiveBeamDefinition($gate['deviceDamage']['device'] ?? [])['affectUnseen'] ?? false) === true;
    }
    return $id === $attack['sourceTokenId'] && ($attack['attackerRole'] ?? '') === 'gm'
        && in_array($gate['kind'] ?? '', ['chance','complex-start'], true);
}

function onlineAreaGatePartyBlock(PDO $db, array &$records, array $pending, array $attack,
    array $map, ?array $token, array $expected): ?string
{
    if ($token === null) return 'a été retiré de la scène';
    if (onlineAreaGatePosition($expected) === null) return 'n’avait pas de position enregistrée pour cette action';
    if (unitUsesCharacterSheet($token)) {
        $key = 'character:' . $token['characterId'];
        if (!isset($records[$key]) && !isset($pending[$key])) {
            $records = array_replace($records, applicationDomainRecords($db, [$key]));
        }
        $token = synchronizeOnlineCharacterToken($token, onlineLightPendingDomainPayload($records, $pending, $key));
    }
    $party = onlineDefenseParty($db, $records, $token, $map);
    if (onlineTokenIsDead($token, $party['controllerId'] !== '')
        || ($token['id'] === $attack['sourceTokenId'] && (float) ($token['hp'] ?? 0) <= 0)) return 'ne peut plus participer à cette action';
    if (!empty($token['hidden']) && !onlineAreaGateCanAffectHidden($attack, $token['id'])) return 'est désormais masqué';
    if ($party['unitId'] !== ($expected['unitId'] ?? null)
        || $party['controllerId'] !== ($expected['controllerId'] ?? null)) return 'a changé d’identité ou de contrôleur';
    if ($party['layerId'] !== ($expected['layerId'] ?? null)) return 'a changé de niveau';
    if ((float) ($party['size'] ?? 0) !== (float) ($expected['size'] ?? 0)) return 'a changé de taille';
    return null;
}

function onlineAreaGatePlacementBlock(array $records, array $pending, array $attack, array $map,
    array $token, array $destination): ?string
{
    if (!empty($token['immovable']) || !empty($token['deviceId']) || applicationIsNonCombatant($token)) return 'est un élément fixe';
    if (!empty($token['mountedOnTokenId'])) return 'est monté';
    foreach ($map['tokens'] as $entry) {
        if (($entry['mountedOnTokenId'] ?? '') === $token['id']) return 'porte un cavalier';
    }
    $activity = onlineLightPendingDomainPayload($records, $pending, 'activity');
    $lock = applicationAbilityMovementLock($activity['abilityExecutions'] ?? [], $attack['sceneId'], $token['id'],
        $map['tokens'], null, $activity['abilityMovementLeases'] ?? []);
    if ($lock !== null || applicationActiveAbilityMovementStep($activity['abilityExecutions'] ?? [],
        $attack['sceneId'], $token['id']) !== null) return 'est en déplacement de compétence';
    $occlusion = applicationActiveMapOcclusionState([...$map, 'activeLayerId'=>onlineTokenLayerId($token, $map)]);
    if (applicationResolveGmTokenPlacement($occlusion['walls'], $token, $destination, $token['size'] ?? 40,
        $occlusion['naturalWidth'], $occlusion['naturalHeight'])['blocked']) return 'a un obstacle à son emplacement de préparation';
    return null;
}

function onlineAreaGateMovementDetail(PDO $db, array &$records, array $pending, array $attack,
    array $map, string $id, ?array $token, string $reason): array
{
    $name = onlineAreaGateTokenName($attack, $id, $token);
    $expected = onlineAreaGatePreparedParty($attack, $id);
    $position = $token === null ? null : onlineAreaGatePosition(applicationTokenSpatialFootprint($token, $map));
    $prepared = onlineAreaGatePosition($expected);
    $moved = $position !== null && $prepared !== null && $position !== $prepared;
    $block = $token !== null && $prepared !== null
        ? onlineAreaGatePartyBlock($db, $records, $pending, $attack, $map, $token, $expected) : null;
    if ($moved && $block === null) $block = onlineAreaGatePlacementBlock($records, $pending, $attack, $map, $token, $prepared);
    if ($moved && str_starts_with($reason, 'a changé depuis')) {
        $reason = 'a bougé depuis' . substr($reason, strlen('a changé depuis'));
    }
    return [
        'tokenId'=>$id,
        'tokenName'=>$name,
        'position'=>$position ?? $prepared,
        'canRestore'=>$moved && $block === null,
        'message'=>$name . ' ' . ($block ?? $reason) . '.',
    ];
}

function onlineAreaGateTargetChanges(PDO $db, array &$records, array $pending, array $attack, array $map,
    array $currentIds): array
{
    $expected = $attack['areaGate']['targetTokenIds'];
    $tokens = array_column($map['tokens'], null, 'id');
    $issues = [];
    foreach (array_diff($expected, $currentIds) as $id) {
        $token = $tokens[$id] ?? null;
        $issues[] = onlineAreaGateMovementDetail($db, $records, $pending, $attack, $map, $id, $token,
            $token === null ? 'n’est plus sur la scène' : 'n’est plus une cible de la zone visée');
    }
    foreach (array_diff($currentIds, $expected) as $id) {
        $issues[] = onlineAreaGateMovementDetail($db, $records, $pending, $attack, $map, $id, $tokens[$id] ?? null,
            'est désormais dans la zone visée. Refusez et visez à nouveau pour l’inclure');
    }
    return $issues;
}

function onlineRestoreAreaGatePosition(PDO $db, array &$records, array &$pending, array $activity, array $arguments): array
{
    $id = $arguments['tokenId'] ?? null;
    $observed = onlineAreaGatePosition($arguments['expectedPosition'] ?? null);
    if (!is_string($id) || $observed === null || array_key_exists('oppositionMode', $arguments)) {
        throw new RuntimeException('La position constatée du pion est requise.', 400);
    }
    $attack = null;
    foreach ($activity['pendingAttacks'] ?? [] as $entry) {
        if (($entry['id'] ?? null) === ($arguments['attackId'] ?? null)
            && ($entry['status'] ?? null) === 'pending' && is_array($entry['areaGate'] ?? null)
            && !isset($entry['areaGate']['resolutionSignature']) && empty($entry['areaGate']['resolving'])) {
            $attack = $entry;
            break;
        }
    }
    if ($attack === null) throw new RuntimeException('Cette attaque n’attend plus de décision.', 409);
    $expected = onlineAreaGatePreparedParty($attack, $id);
    $destination = onlineAreaGatePosition($expected);
    if ($destination === null) throw new RuntimeException('Ce pion n’avait pas de position de préparation pour cette attaque.', 409);
    $sceneId = $attack['sceneId'];
    $key = onlineTokenDomainKey($sceneId, $id);
    $map = onlineAreaGateSceneMap($db, $records, $pending, $sceneId);
    $token = array_column($map['tokens'] ?? [], null, 'id')[$id] ?? null;
    $name = onlineAreaGateTokenName($attack, $id, $token);
    $position = $token === null ? null : onlineAreaGatePosition(applicationTokenSpatialFootprint($token, $map));
    $block = onlineAreaGatePartyBlock($db, $records, $pending, $attack, $map, $token, $expected);
    if ($block !== null || $key === '' || $position === null) {
        throw new RuntimeException('Impossible de replacer « ' . $name . ' » : ce pion ' . ($block ?? 'n’a plus de position') . '.', 409);
    }
    $unchanged = $position === $destination;
    if (!$unchanged) {
        if ($position !== $observed) {
            throw new RuntimeException('« ' . $name . ' » a de nouveau bougé. Réessayez la validation pour actualiser le diagnostic.', 409);
        }
        $block = onlineAreaGatePlacementBlock($records, $pending, $attack, $map, $token, $destination);
        if ($block !== null) {
            throw new RuntimeException('Impossible de replacer « ' . $name . ' » : ce pion ' . $block . '.', 409);
        }
        $now = applicationResourceReceiptClock();
        $token = [...$token, ...$destination, '_movedAt'=>$now, '_updatedAt'=>$now];
        unset($token['doorPeek']);
        queueOnlineDomainUpsert($pending, $records, $key, $token);
        onlineReconcileCarriedLightsForScene($db, $records, $pending, $sceneId);
    }
    return ['tokenId'=>$id, 'tokenName'=>$name, 'deduplicated'=>$unchanged];
}
