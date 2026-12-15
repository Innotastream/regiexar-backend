<?php
declare(strict_types=1);
require_once __DIR__ . '/perception-conditions.php';

function applicationRollModeLabel(mixed $mode): string {
    return normalizeOnlineRollMode($mode) === 'advantage' ? 'Avantage'
        : (normalizeOnlineRollMode($mode) === 'disadvantage' ? 'Désavantage' : 'Jet normal');
}

function applicationRollUppercase(string $value): string {
    return strtr(strtoupper($value), [
        'à' => 'À', 'â' => 'Â', 'ä' => 'Ä', 'ç' => 'Ç', 'é' => 'É', 'è' => 'È', 'ê' => 'Ê', 'ë' => 'Ë',
        'î' => 'Î', 'ï' => 'Ï', 'ô' => 'Ô', 'ö' => 'Ö', 'ù' => 'Ù', 'û' => 'Û', 'ü' => 'Ü', 'ÿ' => 'Ÿ', 'œ' => 'Œ',
    ]);
}

function onlineStatFatigueDetails(array $source, string $statId, ?array $character = null, mixed $timedBonus = 0): ?array {
    $fatigue = normalizeApplicationFatigue($source['fatigue'] ?? null);
    $current = $fatigue['current'];
    $maximum = $fatigue['max'];
    $penalty = max(0, (int) floor($current - 50));
    if ($penalty === 0) return null;
    $index = findEntryIndex(is_array($source['stats'] ?? null) ? $source['stats'] : [], $statId);
    if ($index < 0 || !is_numeric($source['stats'][$index]['value'] ?? null)) return null;
    $effective = max(1, min(100, (int) $source['stats'][$index]['value']));
    $before = !unitUsesCharacterSheet($source) ? max(0,min(100,(int)$source['stats'][$index]['value'])) : ($effective > 0 ? min(100, $effective + $penalty) : null);
    $key = preg_replace('/^character-stat-/', '', $statId);
    if (is_array($character) && $character !== []) {
        $original = $key === 'mentalResistance'
            ? ($character['resources']['mentalResistance'] ?? $character['secret']['mentalResistance'] ?? null)
            : applicationCharacterStatTotal($character,$key);
        if (is_numeric($original)) $before = max(-1000000000,min(1000000000,(int)$original));
    }
    return ['current' => $current, 'max' => $maximum, 'penalty' => $penalty, 'before' => $before,
        ...(is_int($timedBonus) && $timedBonus !== 0 ? ['timedBonus' => $timedBonus] : [])];
}

function applicationD100Comparison(array $outcome): string {
    if(($outcome['joker']??false)===true)return 'Joker · réussite simple de valeur fixe 1';
    if (!is_numeric($outcome['raw'] ?? null) || !is_numeric($outcome['threshold'] ?? null)) return '';
    $raw = (int) $outcome['raw'];
    $resultModifier = (int) ($outcome['resultModifier'] ?? 0);
    $modifier = (int) ($outcome['modifier'] ?? 0);
    $threshold = (int) $outcome['threshold'];
    $signed = static fn(int $value): string => ($value > 0 ? '+' : '−') . abs($value);
    $gatedAdjustment = is_bool($outcome['resultModifierApplied'] ?? null);
    $parts = ['dé brut ' . $raw . ($resultModifier !== 0 && !$gatedAdjustment
        ? ' ' . $signed($resultModifier) . ' = ' . (int) ($outcome['result'] ?? $raw + $resultModifier) : '')];
    $fatigue = is_array($outcome['fatigue'] ?? null) ? $outcome['fatigue'] : [];
    if (is_numeric($fatigue['penalty'] ?? null) && (int) $fatigue['penalty'] > 0) {
        $penalty = (int) $fatigue['penalty'];
        $before = is_numeric($fatigue['before'] ?? null) ? (int) $fatigue['before'] : null;
        $level = (0 + ($fatigue['current'] ?? 0)) . '/' . (0 + ($fatigue['max'] ?? 150));
        $bonus = (int) ($fatigue['timedBonus'] ?? 0);
        $base = (int) ($outcome['baseThreshold'] ?? $threshold);
        $computed = $before === null ? null : $before + $bonus - $penalty;
        // An older receipt may lack the temporary effects. Never infer them from a capped score.
        if ($computed === null || max(1, min(100, $computed)) !== $base) {
            $detail = 'fatigue ' . $level . ' : −' . $penalty . ' · seuil après fatigue ' . $base;
        } else {
            $detail = 'seuil ' . $before . ($bonus ? ' ' . $signed($bonus) . ' (effets)' : '') . ' −' . $penalty . ' (fatigue ' . $level . ')';
            if ($computed !== $base && $modifier) $detail .= $base === 1 ? ' → 1 (minimum 1)' : ' → 100 (maximum 100)';
        }
        $uncapped = !$modifier && $computed !== null ? $computed : $base + $modifier;
        $parts[] = $detail . ($modifier ? ' ' . $signed($modifier) : '') . ' = ' . $threshold
            . ($uncapped < 1 && $threshold === 1 ? ' (minimum 1)' : ($uncapped > 100 && $threshold === 100 ? ' (maximum 100)' : ''));
    } else {
        $parts[] = $modifier !== 0
            ? 'seuil ' . (int) ($outcome['baseThreshold'] ?? 0) . ' ' . $signed($modifier) . ' = ' . $threshold
            : 'seuil ' . $threshold;
    }
    if ($resultModifier !== 0 && $gatedAdjustment) $parts[] = $outcome['resultModifierApplied']
        ? 'résultat ' . $raw . ' ' . $signed($resultModifier) . ' = ' . (int) $outcome['result']
        : 'ajustement ' . $signed($resultModifier) . ' non appliqué';
    return implode(' · ', $parts);
}

function applicationRollPresentation(array $roll): array {
    $mode = normalizeOnlineRollMode($roll['rollMode'] ?? 'normal');
    $formula = trim((string) ($roll['formula'] ?? 'Jet')) ?: 'Jet';
    $character = trim((string) ($roll['characterName'] ?? ''));
    if ($character === '') $character = trim((string) ($roll['rollerName'] ?? ''));
    if ($character === '') $character = 'MJ';
    $storedAttempts = array_values(array_filter(
        is_array($roll['attempts'] ?? null) ? array_slice($roll['attempts'], 0, 2) : [],
        static fn (mixed $attempt): bool => is_array($attempt)
    ));
    $attempts = $mode !== 'normal' && count($storedAttempts) > 1
        ? $storedAttempts
        : [['total' => $roll['total'] ?? 0]];
    $selectedIndex = count($attempts) > 1 ? max(0, min(count($attempts) - 1, (int) ($roll['selectedIndex'] ?? 0))) : 0;
    $calculations = [];
    if (!empty($roll['outcome']['automatic']) && ($roll['outcome']['success'] ?? null) === false) $attempts = [];
    foreach ($attempts as $index => $attempt) {
        $value = $attempt['total'] ?? $roll['total'] ?? 0;
        $total = is_numeric($value) ? (string) (0 + $value) : '0';
        $calculations[] = [
            'formula' => ($roll['outcome']['joker']??false)===true?'Joker':$formula,
            'total' => ($roll['outcome']['joker']??false)===true?'réussite simple':$total,
            'ignored' => count($attempts) > 1 && $index !== $selectedIndex,
        ];
    }
    $label = trim((string) ($roll['label'] ?? 'Jet')) ?: 'Jet';
    $outcome = trim((string) ($roll['outcome']['label'] ?? ''));
    $comparison = applicationD100Comparison(is_array($roll['outcome'] ?? null) ? $roll['outcome'] : []);
    return [
        'character' => $character,
        'type' => $label . ($mode === 'normal' ? '' : ' (' . applicationRollModeLabel($mode) . ')'),
        'calculations' => $calculations,
        'comparison' => $comparison,
        'outcome' => $outcome === '' ? '' : applicationRollUppercase($outcome),
    ];
}

function applicationRollActivityFields(array $roll): array {
    $roll=applicationForcePublicJoker($roll);
    $presentation = applicationRollPresentation($roll);
    $lines = [];
    foreach ($presentation['calculations'] as $calculation) {
        $lines[] = $calculation['formula'] . ' : ' . $calculation['total'] . ($calculation['ignored'] ? ' (jet ignoré)' : '');
    }
    if ($presentation['comparison'] !== '') $lines[] = $presentation['comparison'];
    if ($presentation['outcome'] !== '') $lines[] = $presentation['outcome'];
    return [
        'characterName' => $presentation['character'],
        'summary' => $presentation['type'],
        'detail' => implode("\n", $lines),
    ];
}

function applicationUniqueRolls(array $candidates): array {
    $rolls = [];
    $seen = [];
    foreach ($candidates as $candidate) {
        if (!is_array($candidate)) continue;
        $id = trim((string) ($candidate['id'] ?? ''));
        $fingerprint = $id !== ''
            ? 'id:' . $id
            : 'value:' . hash('sha256', serialize($candidate));
        if (isset($seen[$fingerprint])) continue;
        $seen[$fingerprint] = true;
        $rolls[] = applicationForcePublicJoker($candidate);
    }
    return $rolls;
}

function applicationResultRolls(array $result): array {
    if (is_array($result['rolls'] ?? null)) return applicationUniqueRolls($result['rolls']);
    return applicationUniqueRolls([$result['roll'] ?? null]);
}

function applicationPublicResultRolls(array $result): array {
    return array_values(array_filter(
        applicationResultRolls($result),
        static fn (array $roll): bool => ($roll['visibility'] ?? '') === 'public' || ($roll['revealed'] ?? false) === true
    ));
}

function applicationTacticalRollSignature(string $sceneId, array $arguments): string {
    $kind = is_string($arguments['kind'] ?? null) ? $arguments['kind'] : '';
    $formula = is_string($arguments['formula'] ?? null)
        ? strtolower(preg_replace('/\s+/', '', $arguments['formula']) ?? '')
        : '';
    return json_encode([
        'token.roll',
        trim($sceneId),
        trim((string) ($arguments['tokenId'] ?? '')),
        trim((string) ($arguments['characterId'] ?? '')),
        $kind,
        trim((string) ($arguments['statId'] ?? '')),
        trim((string) ($arguments['weaponId'] ?? '')),
        is_string($arguments['label'] ?? null) ? trim($arguments['label']) : '',
        $formula,
        $arguments['threshold'] ?? null,
        normalizeOnlineD100Modifier($arguments['modifier'] ?? 0),
        ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold',
        onlineRollModeForKind($arguments['rollMode'] ?? 'normal', $kind),
        is_string($arguments['visibility'] ?? null) ? $arguments['visibility'] : 'public',
        ...(applicationRequestsSpecialSuccess($arguments)?['joker']:[]),
        ...(isset($arguments['rollOptionId'])&&$arguments['rollOptionId']!==''?['passive-option',$arguments['rollOptionId']]:[]),
        ...(applicationIsTargetedPerception($arguments) ? [$arguments['targetTokenId'] ?? null] : []),
        ...(($arguments['frenzy'] ?? false) === true ? ['frenzy'] : []),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function applicationTacticalRollSpecification(array $source, array $arguments): array {
    $kind = $arguments['kind'] ?? '';
    if (!is_string($kind) || !in_array($kind, ['joker', 'coin', 'stat', 'hit', 'luck', 'initiative', 'damage', 'custom', 'custom-stat', 'custom-damage'], true)) throw new RuntimeException('invalid_tactical_roll_kind');
    if(applicationRequestsSpecialSuccess($arguments)&&!in_array($kind,['joker','stat','hit','luck','custom-stat'],true))throw new RuntimeException('invalid_joker_roll_kind');
    if (array_key_exists('label', $arguments) && !validApplicationDomainText($arguments['label'], 120)) throw new RuntimeException('invalid_tactical_roll_label');
    if (array_key_exists('visibility', $arguments) && !in_array($arguments['visibility'], ['public', 'gm', 'queued'], true)) throw new RuntimeException('invalid_tactical_roll_visibility');
    $label = trim((string) ($arguments['label'] ?? ''));
    $formula = '1d100'; $threshold = null; $modifier = 0; $resultModifier = 0;
    $mode = onlineRollModeForKind($arguments['rollMode'] ?? 'normal', $kind);
    if($kind==='joker'){$label='Réussite spéciale · Joker';$formula='1';}
    elseif ($kind === 'stat') {
        $stat = applicationAbilityCastingStat($source['stats'] ?? [], (string) ($arguments['statId'] ?? ''));
        if (!is_array($stat) || !is_numeric($stat['value'] ?? null)) throw new RuntimeException('token_stat_missing');
        $threshold = max(0, min(100, (int) $stat['value']));
        $label = (string) ($stat['label'] ?? 'Statistique');
    } elseif ($kind === 'hit') {
        $threshold = normalizeOnlineD100Difficulty($source['hitThreshold'] ?? null);
        if ($threshold === null) throw new RuntimeException('token_hit_missing');
        $label = 'Touché';
    } elseif ($kind === 'custom-stat') {
        if (!is_int($arguments['threshold'] ?? null) || !validApplicationDomainNumber($arguments['threshold'], 0, 100)) throw new RuntimeException('invalid_tactical_roll_threshold');
        $threshold = (int) $arguments['threshold'];
        if ($label === '') $label = 'Statistique personnalisée';
    } elseif ($kind === 'coin') {
        $label = 'Pile ou face'; $formula = '1d2';
    } elseif ($kind === 'luck') {
        $label = 'Chance';
    } elseif ($kind === 'initiative') {
        $modifier = -(int) ($source['initiativeBonus'] ?? 0);
        $formula = '1d100' . ($modifier === 0 ? '' : ($modifier > 0 ? '+' : '') . $modifier);
        $modifier = 0;
        $label = 'Initiative';
    } elseif ($kind === 'damage') {
        $weaponId = (string) ($arguments['weaponId'] ?? '');
        $weapons = normalizeOnlineWeaponAttacks($source['weaponAttacks'] ?? [], extractOnlineDamageFormulas($source['weaponText'] ?? ''));
        if ($weaponId !== '') {
            $index = findEntryIndex($weapons, $weaponId);
            if ($index < 0) throw new RuntimeException('attack_weapon_missing');
            $formula = (string) $weapons[$index]['formula'];
        } else {
            $formula = (string) ($weapons[0]['formula'] ?? $source['damageDice'] ?? '');
        }
        $label = 'Dégâts';
    } else {
        if (!validApplicationDomainText($arguments['formula'] ?? null, 100, false)) throw new RuntimeException('invalid_tactical_roll_formula');
        $formula = $arguments['formula'];
        if ($label === '') $label = $kind === 'custom-damage' ? 'Dégâts personnalisés' : 'Test personnalisé';
    }
    $formula = strtolower(preg_replace('/\s+/', '', $formula));
    if ($threshold !== null) {
        $value = normalizeOnlineD100Modifier($arguments['modifier'] ?? 0);
        $customResult = ($arguments['modifierMode'] ?? '') === 'result';
        $modifier = $customResult ? 0 : $value;
        $resultModifier = $customResult ? $value : 0;
        if ($kind === 'hit') {
            $blindAttackPenalty = applicationBlindAttackPenalty($source);
            $modifier -= $blindAttackPenalty;
            $resultModifier = normalizeOnlineD100Modifier($resultModifier + $blindAttackPenalty);
        }
        $formula .= $resultModifier !== 0 ? ($resultModifier > 0 ? '+' : '') . $resultModifier : '';
    } elseif ($kind === 'damage') {
        $value = normalizeOnlineD100Modifier($arguments['modifier'] ?? 0);
        $formula .= $value !== 0 ? ($value > 0 ? '+' : '') . $value : '';
    }
    if (strlen($formula) > 100 || !validOnlineRollFormula($formula)) throw new RuntimeException('invalid_tactical_roll_formula');
    return applicationApplyPassiveStatRoll(['kind' => $kind, 'label' => onlineUtf8ByteSlice($label, 120), 'formula' => $formula, 'threshold' => $threshold, 'modifier' => $modifier,
        'resultModifier' => $resultModifier, 'modifierMode' => ($arguments['modifierMode'] ?? '') === 'result' ? 'result' : 'threshold',
        'rollMode' => $mode, 'd100RollUnder' => in_array($kind, ['stat', 'luck', 'custom-stat'], true), 'visibility' => $arguments['visibility'] ?? 'public'],$source,$arguments);
}

function applicationTacticalRollVisibility(array $roll, array $source, string $kind, string $requestedVisibility = 'public', bool $sourceVisibleToPlayers = false): array {
    $private = ($source['hidden'] ?? false) === true || !$sourceVisibleToPlayers || in_array($kind, ['damage', 'custom-damage'], true);
    $canonicalVisibility = in_array($requestedVisibility, ['public', 'gm', 'queued'], true) ? $requestedVisibility : 'gm';
    $roll['rollerRole'] = 'gm'; $roll['visibility'] = $private ? 'gm' : $canonicalVisibility; $roll['revealed'] = $roll['visibility'] === 'public';
    if (in_array($kind, ['damage', 'custom-damage'], true)) unset($roll['mapEvent']);
    return $roll;
}

function onlineConcealmentRoll(array $records, array &$pending, string $tokenKey, array $arguments, array $roll): array
{
    $option = $arguments['rollOptionId'] ?? '';
    if (!in_array($option, ['concealment', 'inho-stealth-advantage'], true)) return $roll;
    if ($option === 'concealment') {
        $roll['rollOptionId'] = 'concealment';
        $roll['visibility'] = 'gm';
        $roll['revealed'] = false;
        unset($roll['gmRevealed'], $roll['revealedAt']);
    }
    $outcome = $roll['outcome'] ?? [];
    $result = $outcome['result'] ?? $roll['total'] ?? null;
    if ($tokenKey === '' || ($outcome['success'] ?? false) !== true || !is_int($result)) return $roll;
    $token = $pending[$tokenKey]['payload'] ?? applicationDomainPayload($records, $tokenKey);
    if ($token === [] || applicationIsNonCombatant($token) || $result >= ($token['concealment']['result'] ?? PHP_INT_MAX)) return $roll;
    $token['concealment'] = ['result'=>$result];
    queueOnlineDomainUpsert($pending, $records, $tokenKey, $token);
    return $roll;
}

function onlineAssertConcealmentRollSource(PDO $connection, array $arguments, array $source, string $tokenKey, array $index): void
{
    if (($arguments['rollOptionId'] ?? '') !== 'concealment') return;
    if ($tokenKey === '' || (isset($index['order']) && !in_array($source['id'] ?? null, $index['order'], true))) {
        rejectOnlineCommand($connection, 409, 'Placez ou sélectionnez le pion pour faire un test de Dissimulation.', 'concealment_token_required');
    }
    if (applicationIsNonCombatant($source)) {
        rejectOnlineCommand($connection, 403, 'Cet élément fixe ne peut pas se dissimuler.', 'fixed_structure_cannot_act');
    }
}

function applicationTacticalRollReceipt(array $activity, string $requestId, string $accountId, string $signature, int $now, ?PDO $connection = null): ?array {
    if (preg_match('/^[A-Za-z0-9_-]{16,80}$/D', $requestId) !== 1) throw new RuntimeException('invalid_tactical_roll_request');
    $count = 0;
    $receipts = $activity['resourceReceipts'] ?? [];
    $private = $connection === null ? null : applicationReadResourceReceiptLedger($connection, $requestId, $now);
    if ($private !== null) $receipts[] = $private;
    foreach ($receipts as $receipt) {
        if (!is_array($receipt) || ($receipt['expiresAt'] ?? 0) <= $now) continue;
        $count += 1;
        if (($receipt['requestId'] ?? '') !== $requestId) continue;
        if (($receipt['accountId'] ?? '') !== $accountId) throw new RuntimeException('tactical_roll_receipt_forbidden');
        if (($receipt['kind'] ?? '') !== 'token-roll' || ($receipt['requestSignature'] ?? '') !== $signature || !is_array($receipt['result'] ?? null)) throw new RuntimeException('tactical_roll_request_mismatch');
        return [...$receipt['result'], 'deduplicated' => true];
    }
    if ($count >= XAR_RESOURCE_RECEIPT_MAXIMUM) throw new RuntimeException('tactical_roll_receipt_capacity');
    return null;
}

function onlineApplyFrenzyCoinOutcome(PDO $connection, array &$records, array &$pending, array $table,
    array $identity, string $sceneId, string $tokenId, bool $isGm, int $face): bool
{
    if ($face !== 2) return false;
    applyOnlineTokenConditionUpdate($connection, $records, $pending, $identity, onlineActiveSceneId($table),
        ['sceneId'=>$sceneId, 'tokenId'=>$tokenId, 'condition'=>'Frénésie', 'active'=>true], $isGm, logAction:false);
    return true;
}

function applicationIsTargetedPerception(array $arguments): bool {
    return ($arguments['rollOptionId'] ?? '') === 'targeted-perception';
}

function applicationIsPerceptionRoll(array $arguments): bool {
    return ($arguments['rollOptionId'] ?? '') === 'perception' || applicationIsTargetedPerception($arguments);
}

function onlinePerceptionTarget(PDO $connection, array &$records, array &$pending, array $table, array $source,
    ?array $character, array $map, string $sceneId, string $targetId, string $accountId, bool $isGm): array
{
    $targetKey = onlineTokenDomainKey($sceneId, $targetId);
    $records = array_replace($records, applicationDomainRecords($connection, [$targetKey]));
    $target = applicationDomainPayload($records, $targetKey);
    $order = applicationDomainPayload($records, 'token-index:' . $sceneId)['order'] ?? [];
    if ($target === [] || !in_array($targetId, $order, true) || !in_array($source['id'], $order, true)
        || onlineStatCheckUnitKey($source) === onlineStatCheckUnitKey($target)
        || applicationIsNonCombatant($target) || !empty($target['artworkOnly']) || !onlineTokenOnActiveLayer($target, $map)) {
        rejectOnlineCommand($connection, 409, 'La cible de Perception n’est plus disponible sur ce niveau.', 'perception_target_unavailable');
    }
    if (!$isGm) {
        if (($table['tacticalSync']['paused'] ?? false) === true)
            rejectOnlineCommand($connection, 423, 'La table est verrouillée.', 'table_locked');
        $tokens = onlineSceneTokensForLights($connection, $records, $pending, $sceneId);
        if (!onlineMapDirectAttackVisibility($connection, $records, $map, $accountId, $sceneId, $tokens)($target)
            || !onlineAbilitySourceVisibility([...$map, 'tokens'=>$tokens], $source, $character, $sceneId)['token']($target)) {
            rejectOnlineCommand($connection, 403, 'La cible de Perception n’est plus visible.', 'perception_target_hidden');
        }
    }
    $holder = applicationAbilityCastingOwner($target)['characterId'];
    if ($holder !== '') {
        $characterKey = 'character:' . $holder;
        $records = array_replace($records, applicationDomainRecords($connection, [$characterKey]));
        $sheet = applicationDomainPayload($records, $characterKey);
        if ($sheet !== []) $target = synchronizeOnlineCharacterToken($target, $sheet);
    }
    return $target;
}

function onlineGmTacticalRoll(PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments, bool $allowPlayerJoker=false): array {
    $isGm=($identity['effective_mode']??'')==='gm'&&($identity['permanent_role']??'')==='gm';
    $frenzy = ($arguments['frenzy'] ?? false) === true;
    $perception = applicationIsPerceptionRoll($arguments);
    $targeted = applicationIsTargetedPerception($arguments);
    if(!$isGm&&!$frenzy&&!$perception&&(!$allowPlayerJoker||!applicationRequestsSpecialSuccess($arguments)))rejectOnlineCommand($connection,403,'Ces jets tactiques sont réservés au MJ.','gm_required');
    $tokenId = (string) ($arguments['tokenId'] ?? ''); $characterId = (string) ($arguments['characterId'] ?? '');
    if ($frenzy && (($arguments['kind'] ?? '') !== 'coin' || applicationRequestsSpecialSuccess($arguments)
        || !empty($arguments['rollOptionId']) || $tokenId === '')) {
        rejectOnlineCommand($connection, 400, 'Lancez une pièce depuis le pion d’Arvin pour vérifier Frénésie.', 'invalid_frenzy_roll');
    }
    if ($perception && (($arguments['kind'] ?? '') !== 'stat'
        || ($targeted ? $tokenId === '' || !validApplicationDomainIdentifier($arguments['targetTokenId'] ?? null, 80) : !empty($arguments['targetTokenId']))
        || applicationRequestsSpecialSuccess($arguments) || normalizeOnlineD100Modifier($arguments['modifier'] ?? 0) !== 0)) {
        rejectOnlineCommand($connection, 400, 'Choisissez une cible pour la Perception avec la caractéristique Instinct.', 'invalid_perception_target');
    }
    $sceneId = (string) ($arguments['sceneId'] ?? '');
    if ($tokenId !== '' && $sceneId === '') rejectOnlineCommand($connection, 409, 'La scène du jet est absente ; rouvrez la fiche.', 'tactical_roll_scene_required');
    if (($tokenId !== '' && !validApplicationDomainIdentifier($arguments['sceneId'] ?? null, 80)) || ($sceneId !== '' && !validApplicationDomainIdentifier($sceneId, 80))) rejectOnlineCommand($connection, 409, 'La scène du jet a changé ; rouvrez la fiche.', 'tactical_roll_scene_required');
    if ($tokenId !== '' && !in_array($arguments['layerId'] ?? null, ['basement', 'ground', 'upper'], true)) rejectOnlineCommand($connection, 409, 'Le niveau du jet est absent ou invalide ; rouvrez la fiche.', 'stale_token_layer');
    $sourceKey = $tokenId !== '' ? onlineTokenDomainKey($sceneId, $tokenId) : 'character:' . $characterId;
    if (!validApplicationDomainKey($sourceKey)) rejectOnlineCommand($connection, 400, 'La source du jet est invalide.', 'invalid_tactical_roll_source');
    $keys = [$sourceKey, 'activity'];
    if ($sceneId !== '') $keys = [...$keys, 'map:' . $sceneId, 'scene:' . $sceneId];
    if ($tokenId !== '' && ($frenzy || $perception || ($arguments['rollOptionId'] ?? '') === 'concealment')) $keys[] = 'token-index:' . $sceneId;
    $records = array_replace($records, applicationDomainRecords($connection, $keys));
    $activity = applicationDomainPayload($records, 'activity');
    $requestId = (string) ($arguments['requestId'] ?? ''); $accountId = (string) $identity['id'];
    $signature = applicationTacticalRollSignature($sceneId, $arguments);
    $now = (int) floor(microtime(true) * 1000);
    try { $receipt = applicationTacticalRollReceipt($activity, $requestId, $accountId, $signature, $now, $connection); }
    catch (RuntimeException $error) {
        $code = $error->getMessage(); $status = $code === 'tactical_roll_receipt_forbidden' ? 403 : ($code === 'tactical_roll_receipt_capacity' ? 429 : ($code === 'invalid_tactical_roll_request' ? 400 : 409));
        rejectOnlineCommand($connection, $status, 'Le jet ne peut pas être repris avec cette référence ; actualisez la fiche.', $code);
    }
    if ($receipt !== null) return $receipt;
    if ($sceneId !== '' && applicationDomainPayload($records, 'scene:' . $sceneId) === []) rejectOnlineCommand($connection, 409, 'Cette scène n’existe plus.', 'stale_scene');
    $source = applicationDomainPayload($records, $sourceKey);
    if ($source === []) rejectOnlineCommand($connection, 404, 'La source du jet n’existe plus.', 'tactical_roll_source_missing');
    if(applicationIsNonCombatant($source))rejectOnlineCommand($connection,403,'Cet élément fixe ne peut pas agir.','fixed_structure_cannot_act');
    onlineAssertConcealmentRollSource($connection, $arguments, $source, $tokenId !== '' ? $sourceKey : '',
        applicationDomainPayload($records, 'token-index:' . $sceneId));
    if(!$isGm){
        if($sceneId!==onlineActiveSceneId($table))rejectOnlineCommand($connection,409,'La scène a changé. Rouvrez le jet.','stale_scene');
        if($tokenId!==''?(onlineTokenControllerIdFromRecords($connection,$records,$source)!==$accountId||!empty($source['hidden'])):($source['ownerPlayerId']??'')!==$accountId)
            rejectOnlineCommand($connection,403,'Cette unité ne vous appartient pas.','joker_source_forbidden');
    }
    if ($tokenId !== '') {
        $map = applicationDomainPayload($records, 'map:' . $sceneId);
        if (!onlineTokenOnActiveLayer($source, $map) || $arguments['layerId'] !== onlineTokenLayerId($source, $map)) rejectOnlineCommand($connection, 409, 'Ce pion a changé de niveau.', 'stale_token_layer');
        $owner = applicationAbilityCastingOwner($source);
        if ($owner['characterId'] !== '') {
            $records = array_replace($records, applicationDomainRecords($connection, ['character:' . $owner['characterId']]));
            $character = applicationDomainPayload($records, 'character:' . $owner['characterId']);
            if ($character !== []) $source = synchronizeOnlineCharacterToken($source, $character);
        }
        $source['controllerPlayerId'] = onlineTokenControllerIdFromRecords($connection, $records, $source);
    } else {
        $character = $source;
        $source = synchronizeOnlineCharacterToken(['characterId' => $characterId], $character);
    }
    if ($frenzy && (!unitUsesCharacterSheet($source) || ($character['id'] ?? '') !== 'character-_YwcFjUB3yk_59Y7'
        || !in_array($tokenId, applicationDomainPayload($records, 'token-index:' . $sceneId)['order'] ?? [], true)
        || (!$isGm && ($character['ownerPlayerId'] ?? null) !== $accountId)
        || !applicationHasPassive($character ?? [], 'frenzy-coin'))) {
        rejectOnlineCommand($connection, 403, 'Frénésie est réservée au pion d’Arvin.', 'frenzy_source_forbidden');
    }
    $stats = ($arguments['kind'] ?? '') === 'stat' ? onlineEnhancedStatRows($connection, $records, $pending,
        $source, $sceneId, statId:(string) ($arguments['statId'] ?? '')) : [];
    $specArguments = $arguments;
    if ($perception) {
        $stat = applicationAbilityCastingStat($stats, (string) ($arguments['statId'] ?? ''));
        if ($stat === null || applicationStatKey($stat) !== 'instinct')
            rejectOnlineCommand($connection, 400, 'La Perception utilise la caractéristique Instinct.', 'perception_stat_invalid');
        unset($specArguments['rollOptionId']);
        if (!$isGm && ($table['tacticalSync']['paused'] ?? false) === true)
            rejectOnlineCommand($connection, 423, 'La table est verrouillée.', 'table_locked');
        if (!$targeted && $tokenId !== '' && !in_array($tokenId, applicationDomainPayload($records, 'token-index:' . $sceneId)['order'] ?? [], true))
            rejectOnlineCommand($connection, 409, 'L’observateur n’est plus sur la carte.', 'perception_source_unavailable');
        if ($targeted) $perceptionTarget = onlinePerceptionTarget($connection, $records, $pending, $table, $source, $character ?? null,
            $map, $sceneId, $arguments['targetTokenId'], $accountId, $isGm);
    }
    try { $spec = applicationTacticalRollSpecification([...$source,'initiativeBonus'=>applicationEffectiveInitiativeBonus($source,onlineAttackEnhancementState($connection,$records,$pending,$sceneId,$activity),$sceneId),'stats'=>$stats], $specArguments); }
    catch (RuntimeException $error) { rejectOnlineCommand($connection, in_array($error->getCode(),[400,403],true)?$error->getCode():400, $error->getCode()?$error->getMessage():'Vérifiez la statistique, le nom et la formule du jet.', $error->getMessage()); }
    $spec['rollMode'] = $frenzy ? 'normal'
        : applicationOverdriveRollMode($source, $activity, $sceneId, (string) ($arguments['statId'] ?? ''), $spec['rollMode']);
    $failure = null;
    if ($perception) {
        $conditions = perceptionConditionModifiers($source, ['activeSceneId'=>$sceneId,
            'devices'=>$pending['devices']['payload'] ?? applicationDomainPayload($records, 'devices')]);
        $spec = [...$spec, 'label'=>'Perception', 'modifierMode'=>'threshold',
            'modifier'=>$conditions['modifier'] - ($targeted ? applicationPerceptionTargetPenalty($perceptionTarget) : 0),
            'resultModifier'=>$conditions['resultModifier'], 'formula'=>$conditions['resultModifier'] ? '1d100+10' : '1d100'];
        if ($conditions['automaticFailure']) $failure = applicationAutomaticPerceptionFailure();
    }
    if ($spec['kind'] === 'luck') $spec['threshold'] = onlineUnitLuckThreshold($connection, $records, $pending, $source);
    $joker=applicationRequestsSpecialSuccess($arguments);
    $rolled = $failure['rolled'] ?? ($joker?onlineConsumeSpecialSuccess($connection,$records,$pending,$source,$sceneId):onlineRollFormulaWithMode($spec['formula'], $spec['rollMode'], $spec['threshold'], $spec['modifier'], $spec['d100RollUnder']));
    $outcome = $failure['outcome'] ?? ($joker?applicationSpecialSuccessOutcome($spec['threshold']):($spec['threshold'] !== null || $spec['kind'] === 'luck'
        ? classifyOnlineD100Outcome($rolled['rawD100'] ?? null, $spec['threshold'], $spec['modifier'], $spec['resultModifier'], $spec['kind'] !== 'hit', $spec['kind'] === 'stat' && ($arguments['kind'] ?? '') !== 'custom-stat', applicationRollCriticalFailureProtected($source,$activity,$sceneId))
        : null));
    applyOnlineD100ResultToRoll($rolled, $outcome);
    if ($outcome !== null && $spec['threshold'] !== null && $spec['kind'] !== 'luck') $outcome['resultCustomized'] = $spec['modifierMode'] === 'result';
    if ($outcome !== null && $spec['kind'] === 'stat') {
        $row = applicationAbilityCastingStat($stats, (string) ($arguments['statId'] ?? ''));
        $fatigue = onlineStatFatigueDetails($source, (string) ($row['id'] ?? ''), $character ?? null, $row['timedBonus'] ?? 0);
        if ($fatigue !== null) $outcome['fatigue'] = $fatigue;
    }
    $roll = onlineRollEntry($identity, $rolled, $spec['label'], (string) ($source['name'] ?? 'Personnage'), $outcome);
    if ($frenzy) {
        $coinRevealAt = applicationResourceReceiptClock() + 1800;
        $conditions = normalizeOnlineConditions($character['conditions'] ?? [], $character['condition'] ?? '');
        $frenzyStarted = (int) $rolled['total'] === 2 && !in_array('frenesie', onlineConditionKeys($conditions), true);
        $roll['frenzy'] = true;
        $roll['frenzyStarted'] = $frenzyStarted;
        $roll['sourceTokenId'] = $tokenId;
        $roll['coinRevealAt'] = gmdate('Y-m-d\TH:i:s', intdiv($coinRevealAt, 1000)) . sprintf('.%03dZ', $coinRevealAt % 1000);
        if ($frenzyStarted) onlineApplyFrenzyCoinOutcome($connection, $records, $pending, $table, $identity, $sceneId, $tokenId, $isGm, 2);
        $frenzyApplied = (int) $rolled['total'] === 2;
        $activity = $pending['activity']['payload'] ?? $activity;
    }
    onlineAwardNaturalJoker($connection,$records,$pending,$source,$roll,$outcome,$sceneId);
    $roll['rollKind'] = $spec['kind'];
    if (in_array($spec['kind'], ['damage','custom-damage'], true)) $roll = onlineDamageRollPresentation($roll);
    if ($sceneId !== '') $roll['sourceSceneId'] = $sceneId;
    $roll['diceAppearance'] = onlineDiceAppearance($source, !empty($source['controllerPlayerId']), $character ?? null);
    if (!$failure && $tokenId !== '' && !in_array($spec['kind'], ['damage', 'custom-damage'], true)) $roll['mapEvent'] = ['kind' => 'roll', 'sceneId' => $sceneId, 'layerId' => onlineTokenLayerId($source, $map), 'anchorTokenId' => $tokenId, 'tokenId' => $tokenId, 'value' => $outcome['result'] ?? $rolled['total'], 'label' => $spec['label'], 'tone' => $outcome['code'] ?? 'normal', 'diceAppearance' => $roll['diceAppearance']];
    $sourceVisibleToPlayers = $tokenId !== '' && onlineGmTokenVisibleToPlayers($connection, $records, $table, $source, $sceneId);
    if ($isGm && $targeted && $sourceVisibleToPlayers) $sourceVisibleToPlayers = onlineGmTokenVisibleToPlayers($connection, $records, $table, $perceptionTarget, $sceneId);
    $roll = applicationTacticalRollVisibility($roll, $source, $spec['kind'], $spec['visibility'], $sourceVisibleToPlayers);
    if(!$isGm){$roll['rollerRole']='player';$roll['visibility']='public';$roll['revealed']=true;}
    if ($sceneId !== '' && $sceneId !== onlineActiveSceneId($table)) {
        $roll['visibility'] = 'gm';
        $roll['revealed'] = false;
    }
    $roll=applicationForcePublicJoker($roll);
    $roll = onlineConcealmentRoll($records, $pending, $tokenId !== '' ? $sourceKey : '', $arguments, $roll);
    $activity['rolls'] = array_slice([$roll, ...($activity['rolls'] ?? [])], 0, 100);
    queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    $action = onlineAppendPlayerAction($connection, $records, $pending, $identity, $sceneId,
        ['kind' => 'roll', ...(($roll['rollOptionId'] ?? '') === 'concealment'
            ? ['characterName'=>$roll['characterName'], 'summary'=>'Dissimulation'] : applicationRollActivityFields($roll))]);
    $activity = $pending['activity']['payload'] ?? $activity;
    $receipts = array_values(array_filter($activity['resourceReceipts'] ?? [], static fn($entry): bool => is_array($entry) && ($entry['expiresAt'] ?? 0) > $now));
    $initiativeUpdated = $tokenId !== '' && $spec['kind'] === 'initiative';
    if ($initiativeUpdated) onlineRecordTokenInitiative($connection, $records, $pending, $sceneId, $source, $rolled['total']);
    $result = ['roll' => $roll, 'initiativeUpdated' => $initiativeUpdated, ...($frenzy ? ['frenzyApplied'=>$frenzyApplied] : [])];
    $receipts[] = ['kind' => 'token-roll', 'requestId' => $requestId, 'accountId' => $accountId, 'actionId' => $action['id'], 'sourceKey' => $tokenId !== '' ? $tokenId : $characterId, 'requestSignature' => $signature, 'expiresAt' => $now + XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS, 'result' => $result];
    $activity['resourceReceipts'] = $receipts; queueOnlineDomainUpsert($pending, $records, 'activity', $activity);
    return [...$result, 'deduplicated' => false];
}
