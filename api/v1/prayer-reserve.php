<?php
declare(strict_types=1);

// Keep the existing cue stream and its revision. A prayer is read until the GM
// dismisses that specific event, independently of the cast and its stored result.
const XAR_PRAYER_READING_EXPIRY = 253402300799999;

function applicationPrayerStorable(int $rank): bool {
    return $rank >= 2 && $rank <= 95;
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
            || !is_int($charge['rank'] ?? null) || !applicationPrayerStorable($charge['rank'])) return false;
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
        if ($index < 0 || $charges[$index]['abilityId'] !== $ability['id']) {
            rejectOnlineCommand($connection, 409, 'Cette prière n’est plus en réserve.', 'prayer_charge_unavailable');
        }
        try { dsAssertActions($mechanics, $source, $sceneId); }
        catch (RuntimeException $error) { rejectOnlineCommand($connection, $error->getCode() ?: 409, $error->getMessage(), 'timed_action_block'); }
        $rank = $charges[$index]['rank'];
        array_splice($charges, $index, 1);
        $cue = applicationPrayerD100Cue($rank, true);
        $eventId = appendApplicationAbilityCueEvent($activity, $cue, $sceneId, $layerId, $source['id'], $public ? 'public' : 'gm');
        queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
        $cast = ['visualD75'=>true, 'prayerRank'=>$rank, 'prayerReleased'=>true, 'success'=>null, 'statId'=>'',
            'statLabel'=>'', 'outcome'=>null, 'roll'=>null, 'manaSpent'=>0, 'hpSpent'=>0, 'fatigueGained'=>0,
            'cooldownRounds'=>0, 'remainingRounds'=>0, 'completionCue'=>$cue, 'completionCueEventId'=>$eventId,
            ...(!$public ? ['prayerPrivate'=>true] : [])];
    } else {
        $plan = onlinePrepareAbilityCasting($connection, $ability, $source, $sceneId, $initiative, $activity, mechanicsState:$mechanics);
        $cast = onlineAbilityCastingRoll($plan, $source, $identity, $arguments, $layerId, $character ?: null, $public, $source['id']);
        $cast = onlineCommitAbilityCasting($connection, $records, $pending, $plan, $cast, $source, $identity);
        $rank = $cast['prayerRank'];
        if (applicationPrayerStorable($rank)) $charges[] = ['id'=>'prayer-' . randomToken(16), 'abilityId'=>$ability['id'], 'rank'=>$rank];
    }
    if ($released || applicationPrayerStorable($rank)) onlineWritePrayerCharges($records, $pending, $source, $sceneId, $charges);
    $bundle = onlineAbilityRollBundle($cast);
    $summary = $released ? 'libération' : (applicationPrayerStorable($rank) ? 'en réserve' : 'effet immédiat');
    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId, ['kind'=>'ability',
        'characterName'=>$source['name'] ?? 'Personnage', 'summary'=>'Prière · ' . $summary,
        'detail'=>$public ? sprintf('Prière n° %02d', $rank) : '']);
    onlineAppendAbilityRollActions($connection, $records, $pending, $identity, $sceneId, $bundle['rolls']);
    return onlineStoreAbilityReceipt($records, $pending, $arguments['requestId'], $identity['id'],
        applicationAbilityRequestSignature('ability.use', $sceneId, $arguments, false),
        [...$bundle, 'cast'=>$cast, 'prayerReleased'=>$released, 'prayerRank'=>$rank, 'effect'=>'movement',
            'castSucceeded'=>null, 'appliedDelta'=>0], $action['id']);
}
