<?php
declare(strict_types=1);

// Keep the existing cue stream and its revision. A prayer is read until the GM
// dismisses that specific event, independently of the cast and its stored result.
const XAR_PRAYER_READING_EXPIRY = 253402300799999;
const XAR_VARSKA_PRAYER_ID = 'ability-2cd21fa7-4e03-4167-b6e0-ccd87c3f4f43';

function applicationPrayerStorable(int $rank): bool {
    return $rank >= 2 && $rank <= 74;
}

// Ranks 75–95 may still exist in a reserve saved before they became immediate.
// Only an existing server-owned charge can produce a release, never a client-supplied rank.
function applicationPrayerReleasable(int $rank): bool {
    return $rank >= 2 && $rank <= 95;
}

// An imposed effect must never discard the roll because it would exceed the fatigue cap.
function applicationPrayerDrawFatigue(int $rank, int|float $current, int|float $reserved): int {
    return applicationPrayerStorable($rank) ? 0 : (int) max(0, min(5, 150 - $current - $reserved));
}

// A long rest resets both the allowance and the reserve, independently of HP recovery.
// Linked tokens share the sheet across scenes. An independent token is scoped to its own scene.
function applicationResetRestPrayers(array &$state, array $units): void {
    $owners = [];
    foreach ($units as $unit) {
        $key = ($unit['unitKind'] ?? '') === 'token'
            ? 'token:' . $unit['unitSceneId'] . ':' . $unit['unitTokenId'] : 'character:' . $unit['id'];
        $owners[$key] = [XAR_VARSKA_PRAYER_ID=>true];
        foreach ($unit['abilities'] ?? [] as $ability) {
            if (!empty($ability['visualD75']) && isset($ability['id'])) $owners[$key][$ability['id']] = true;
        }
    }
    $now = (int) floor(microtime(true) * 1000);
    $clear = static function (array &$entity, string $key) use ($owners, $now): void {
        if (empty($entity['prayerCharges']) || !isset($owners[$key])) return;
        $entity['prayerCharges'] = [];
        $entity['_updatedAt'] = max($now, (int) ($entity['_updatedAt'] ?? 0));
    };
    foreach ($state['characters'] ?? [] as $i => $sheet) {
        if (!empty($sheet['prayerCharges'])) $clear($state['characters'][$i], 'character:' . $sheet['id']);
    }
    $clearMap = static function (array &$map, string $sceneId) use ($clear): void {
        foreach ($map['tokens'] ?? [] as $i => $token) {
            if (empty($token['prayerCharges'])) continue;
            $clear($map['tokens'][$i], unitUsesCharacterSheet($token)
                ? 'character:' . $token['characterId'] : 'token:' . $sceneId . ':' . $token['id']);
        }
    };
    if (isset($state['map'])) $clearMap($state['map'], $state['activeSceneId'] ?? '');
    foreach ($state['scenes'] ?? [] as $i => $scene) {
        if (isset($scene['combat']['map'])) $clearMap($state['scenes'][$i]['combat']['map'], $scene['id']);
    }
    $deleted = [];
    foreach ($state['actionTimers'] ?? [] as $i => $timer) {
        if (!in_array($timer['restRecharge'] ?? '', ['short','long'], true)) continue;
        $key = ($timer['characterId'] ?? '') !== '' ? 'character:' . $timer['characterId']
            : 'token:' . ($timer['sceneId'] ?? '') . ':' . ($timer['tokenId'] ?? '');
        if (!isset($owners[$key][$timer['abilityId'] ?? ''])) continue;
        $deleted[$timer['id']] = ['id'=>$timer['id'], 'deletedAt'=>gmdate('c')];
        unset($state['actionTimers'][$i]);
    }
    // An immediate prayer has no stock delta. Match the actual fatigue holder or
    // the cleared timer (even at the fatigue cap), preserving everyone else's undo.
    foreach ($state['combatActions'] ?? [] as $i => $action) {
        if (!empty($action['cancelled']) || !empty($action['undoUnavailable'])) continue;
        $stock = $draw = $settled = false;
        foreach ($action['patches'] ?? [] as $patch) {
            $domain = $patch['domain'] ?? '';
            $field = $patch['path'][0] ?? '';
            if ($domain === 'activity') {
                if ($field === 'abilityCueEvents' && !empty($patch['after']['prayerReading'])
                    && ($patch['after']['completionCue']['visual']['theme'] ?? null) === 'prayer-d100') $draw = true;
                if ($field === 'actionTimers' && isset($deleted[$patch['path'][1]['id'] ?? ''])) $settled = true;
            } elseif (isset($owners[$domain])) {
                if ($field === 'prayerCharges') $stock = true;
                if ($field === 'fatigue') $settled = true;
            }
        }
        if ($stock || ($draw && $settled)) $state['combatActions'][$i] = combatUndoCompactRecord($action);
    }
    if (!$deleted) return;
    $state['actionTimers'] = array_values($state['actionTimers']);
    $existing = array_column($state['actionTimerTombstones'] ?? [], null, 'id');
    $state['actionTimerTombstones'] = array_slice(array_values(array_replace($existing, $deleted)), -1000);
}

function applicationPrayerTheme(mixed $theme): bool {
    return $theme === 'prayer-d100' || $theme === 'prayer-release';
}

function applicationPrayerD100Cue(int $rank, bool $released = false): array {
    return ['version'=>1, 'trigger'=>'completed', 'sound'=>null, 'visual'=>applicationAbilityMessage([
        'version'=>1, 'kind'=>'message', 'theme'=>$released ? 'prayer-release' : 'prayer-d100',
        'text'=>(string) $rank, 'durationMs'=>$released ? 4500 : 8200,
    ])];
}

function applicationLimitAbilityCueEvents(array $events): array {
    $discard = count($events) - 40;
    if ($discard <= 0) return $events;
    foreach ($events as $index => $event) {
        if (!empty($event['prayerReading'])) continue;
        unset($events[$index]);
        if (--$discard === 0) break;
    }
    return array_values($events);
}

function applicationLegacyPrayerClient(): bool {
    $version = trim((string) ($_SERVER['HTTP_X_XAR_CLIENT_VERSION'] ?? ''));
    return $version !== '' && version_compare($version, '4.6.1', '<');
}

function onlineAssertPrayerClient(PDO $connection): void {
    if (applicationLegacyPrayerClient()) {
        rejectOnlineCommand($connection, 409, 'Mettez la Régie à jour pour utiliser la Prière au d100.', 'prayer_client_update');
    }
}

// Older renderers reject unknown message themes. Never alter the persisted cues,
// receipts or undo history when projecting an older client's snapshot.
function applicationCompatiblePrayerActivity(array $activity): array {
    if (!applicationLegacyPrayerClient()) return $activity;
    if (isset($activity['abilityCueEvents'])) {
        $activity['abilityCueEvents'] = array_values(array_filter($activity['abilityCueEvents'],
            static fn(array $event): bool => empty($event['prayerReading'])));
    }
    foreach ($activity['resourceReceipts'] ?? [] as $i => $receipt) {
        if (!isset($receipt['result']['prayerRank'])) continue;
        unset($activity['resourceReceipts'][$i]['result']['cast']['completionCue'],
            $activity['resourceReceipts'][$i]['result']['cast']['completionCueEventId']);
    }
    foreach ($activity['combatActions'] ?? [] as $i => $action) {
        foreach ($action['patches'] ?? [] as $j => $patch) {
            if (($patch['path'][0] ?? '') !== 'abilityCueEvents') continue;
            foreach (['before', 'after'] as $side) {
                if (!empty($patch[$side]['prayerReading'])) {
                    unset($activity['combatActions'][$i]['patches'][$j][$side]['completionCue']);
                }
            }
        }
    }
    return $activity;
}

function validApplicationPrayerCharges(mixed $charges): bool {
    if (!is_array($charges) || !array_is_list($charges)) return false;
    $ids = [];
    foreach ($charges as $charge) {
        if (!is_array($charge) || count($charge) !== 3 || !validApplicationDomainIdentifier($charge['id'] ?? null, 120)
            || isset($ids[$charge['id']]) || !validApplicationDomainIdentifier($charge['abilityId'] ?? null, 120)
            || !is_int($charge['rank'] ?? null) || !applicationPrayerReleasable($charge['rank'])) return false;
        $ids[$charge['id']] = true;
    }
    return true;
}

function preserveApplicationPrayerCharges(array $entity, array $original): array {
    unset($entity['prayerCharges']);
    if (!empty($original['prayerCharges'])) $entity['prayerCharges'] = $original['prayerCharges'];
    return $entity;
}

// The sheet owns linked reserves across scenes. Clones and autonomous tokens
// own only the charges rolled by that token. Always retain pending cost writes.
function onlineWritePrayerCharges(array &$records, array &$pending, array $source, string $sceneId, array $charges): void {
    $keys = [];
    if (unitUsesCharacterSheet($source)) {
        $keys[] = 'character:' . $source['characterId'];
        foreach ($records as $key => $record) {
            if (!str_starts_with($key, 'token:')) continue;
            $token = $pending[$key]['payload'] ?? $record['payload'] ?? [];
            if (($token['characterId'] ?? '') === $source['characterId'] && unitUsesCharacterSheet($token)) $keys[] = $key;
        }
    } else {
        $keys[] = onlineTokenDomainKey($sceneId, $source['id']);
    }
    $now = (int) floor(microtime(true) * 1000);
    foreach ($keys as $key) {
        $entity = $pending[$key]['payload'] ?? applicationDomainPayload($records, $key);
        $entity['prayerCharges'] = $charges;
        $entity['_updatedAt'] = max($now, (int) ($entity['_updatedAt'] ?? 0));
        queueOnlineDomainUpsert($pending, $records, $key, $entity);
    }
}

function onlineDismissPrayer(PDO $connection, array &$records, array &$pending, array $arguments, bool $isGm): array {
    if (!$isGm) rejectOnlineCommand($connection, 403, 'Seul le MJ peut clore cette lecture.', 'prayer_dismiss_forbidden');
    onlineAssertPrayerClient($connection);
    $id = $arguments['prayerDismissId'];
    $sceneId = $arguments['sceneId'] ?? null;
    if (!validApplicationDomainIdentifier($id, 80) || !validApplicationDomainIdentifier($sceneId, 80)
        || !is_string($arguments['requestId'] ?? null) || !preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $arguments['requestId'])
        || array_key_exists('prayerChargeId', $arguments)) {
        rejectOnlineCommand($connection, 400, 'Identifiant de lecture invalide.', 'prayer_dismiss_invalid');
    }
    if (!isset($records['activity'])) $records += applicationDomainRecords($connection, ['activity']);
    $activity = applicationDomainPayload($records, 'activity');
    $result = ['prayerDismissed'=>true, 'prayerDismissId'=>$id];
    foreach ($activity['abilityCueEvents'] ?? [] as $index => $event) {
        if ($event['id'] !== $id) continue;
        if ($event['sceneId'] !== $sceneId || empty($event['prayerReading'])) {
            rejectOnlineCommand($connection, 409, 'Cette lecture ne correspond pas à la scène.', 'prayer_dismiss_stale');
        }
        array_splice($activity['abilityCueEvents'], $index, 1);
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        return [...$result, 'deduplicated'=>false];
    }
    return [...$result, 'deduplicated'=>true];
}

function onlineUsePrayer(PDO $connection, array &$records, array &$pending, array $identity, array $arguments,
    array $source, array $character, ?array $ability, array $initiative, array $map, array $table, bool $isGm): array {
    onlineAssertPrayerClient($connection);
    $sceneId = $arguments['sceneId'];
    $released = array_key_exists('prayerChargeId', $arguments);
    if (empty($ability['visualD75']) || ($ability['effect'] ?? '') !== 'movement'
        || (unitUsesCharacterSheet($source) && !$character)
        || !in_array($arguments['targetTokenId'] ?? '', ['', $source['id']], true)
        || !empty($arguments['returnForm'])
        || !empty($arguments['infusionMana'])) {
        rejectOnlineCommand($connection, 400, 'Utilisez la Prière sur son lanceur, sans Joker ni infusion.', 'prayer_invalid');
    }
    if (!$released && !empty($initiative['active'])) {
        rejectOnlineCommand($connection, 409, 'En combat, seules les prières en réserve peuvent être libérées.', 'prayer_in_combat');
    }
    if (applicationRequestsSpecialSuccess($arguments)) {
        rejectOnlineCommand($connection, 409, 'Le Joker ne remplace pas une Prière.', 'prayer_joker_forbidden');
    }
    if (applicationAbilitySourceDefeated($source) || applicationIsNonCombatant($source)) {
        rejectOnlineCommand($connection, 409, 'Ce pion ne peut pas utiliser de compétence.', 'ability_source_defeated');
    }
    $activity = applicationDomainPayload($records, 'activity');
    onlineAssertAbilityOwnerValidationAvailable($connection, $activity, $ability, applicationAbilityCastingOwner($source), $sceneId);
    if (count(array_filter($activity['abilityCueEvents'] ?? [], static fn(array $e): bool => !empty($e['prayerReading']))) >= 39) {
        rejectOnlineCommand($connection, 409, 'Le MJ doit clore une lecture de Prière avant de continuer.', 'prayer_reading_limit');
    }
    $mechanics = ['map'=>$map, 'devices'=>dsStore(applicationDomainPayload($records, 'devices', dsEmpty()))];
    $layerId = onlineTokenLayerId($source, $map);
    $source['layerId'] = $layerId;
    $public = !$isGm || ($sceneId === onlineActiveSceneId($table) && empty($source['hidden'])
        && onlineGmTokenVisibleToPlayers($connection, $records, $table, $source, $sceneId));
    $charges = $source['prayerCharges'] ?? [];
    if ($released) {
        $id = $arguments['prayerChargeId'];
        if (!validApplicationDomainIdentifier($id, 120)) rejectOnlineCommand($connection, 400, 'Choisissez une prière.', 'prayer_charge_invalid');
        $index = findEntryIndex($charges, $id);
        if ($index < 0 || $charges[$index]['abilityId'] !== $ability['id']
            || !is_int($charges[$index]['rank'] ?? null) || !applicationPrayerReleasable($charges[$index]['rank'])) {
            rejectOnlineCommand($connection, 409, 'Cette prière n’est plus en réserve.', 'prayer_charge_unavailable');
        }
        // Only fatigue is due now. The draw already spent an allowance and any other costs.
        $release = ['id'=>$ability['id'], 'name'=>$ability['name'], 'effect'=>'movement', 'castingStatId'=>'',
            'visualD75'=>true, 'restRecharge'=>'none', 'fatigueCost'=>$ability['fatigueCost'] ?? 5,
            'fatigueCostIncludesPassive'=>$ability['fatigueCostIncludesPassive'] ?? false];
        $plan = onlinePrepareAbilityCasting($connection, $release, $source, $sceneId, $initiative,
            [...$activity, 'actionTimers'=>[]], mechanicsState:$mechanics);
        $rank = $charges[$index]['rank'];
        array_splice($charges, $index, 1);
        $cast = ['visualD75'=>true, 'prayerRank'=>$rank, 'prayerReleased'=>true, 'success'=>null, 'statId'=>'',
            'statLabel'=>'', 'outcome'=>null, 'roll'=>null,
            ...(!$public ? ['prayerPrivate'=>true] : [])];
    } else {
        $draw = [...$ability, 'fatigueCost'=>0, 'fatigueCostIncludesPassive'=>true];
        $plan = onlinePrepareAbilityCasting($connection, $draw, $source, $sceneId, $initiative, $activity, mechanicsState:$mechanics);
        $cast = onlineAbilityCastingRoll($plan, $source, $identity, $arguments, $layerId, $character ?: null, $public, $source['id']);
        $rank = $cast['prayerRank'];
        $plan['fatigueCost'] = $plan['fatigueGained'] = applicationPrayerDrawFatigue($rank,
            normalizeApplicationFatigue($source['fatigue'] ?? null)['current'], applicationReservedOverdriveFatigue($source, $activity, $sceneId));
        if (applicationPrayerStorable($rank)) $charges[] = ['id'=>'prayer-' . randomToken(16), 'abilityId'=>$ability['id'], 'rank'=>$rank];
    }
    $cast = onlineCommitAbilityCasting($connection, $records, $pending, $plan, $cast, $source, $identity, recordRoll:!$released);
    if ($released || applicationPrayerStorable($rank)) onlineWritePrayerCharges($records, $pending, $source, $sceneId, $charges);
    $bundle = onlineAbilityRollBundle($cast);
    $summary = match (true) {
        $released => 'libération',
        applicationPrayerStorable($rank) => 'en réserve',
        $rank >= 75 && $rank <= 95 => 'contrecoup',
        default => 'effet immédiat',
    };
    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, ['kind'=>'ability',
        'characterName'=>$source['name'] ?? 'Personnage', 'summary'=>'Prière · ' . $summary,
        'detail'=>$public ? sprintf('Prière n° %02d', $rank) : '']);
    onlineAppendAbilityRollActions($connection, $records, $pending, $identity, $sceneId, $bundle['rolls']);
    return onlineStoreAbilityReceipt($records, $pending, $arguments['requestId'], $identity['id'],
        applicationAbilityRequestSignature('ability.use', $sceneId, $arguments, false),
        [...$bundle, 'cast'=>$cast, 'prayerReleased'=>$released, 'prayerRank'=>$rank, 'effect'=>'movement',
            'castSucceeded'=>null, 'appliedDelta'=>0], $action['id']);
}
