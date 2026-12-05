<?php

declare(strict_types=1);
require __DIR__ . '/tactical-lifecycle.php';

$db = fixture();
applicationResourceReceiptLedgerEnabled($db, true);
$initialChecks = $GLOBALS['checks'] ?? 0;
$gm = 'chrono-test-mj';
$start = ['requestId' => 'chrono-test-first-0001', 'action' => 'start', 'durationSeconds' => 42];
$ret = runCommand($db, 'chrono', $start, false);
requireTactical($ret->status === 403 && $ret->body['code'] === 'gm_required', 'A Player cannot start the Chrono');
foreach ([0, -1, 3601, 1.5, '42', null] as $duration) {
    $ret = runCommand($db, 'chrono', [...$start, 'durationSeconds' => $duration], true, $gm);
    requireTactical($ret->status === 400 && $ret->body['code'] === 'chrono_invalid', 'Reject a duration outside the integer contract');
}
$pointStrat = $db->payload('table')['strategyBreak'] ?? null;
$init = $db->payload('initiative:scene-one');
$activity = $db->payload('activity');
$before = applicationResourceReceiptClock();
$ret = runCommand($db, 'chrono', [...$start, 'startedAt' => 10, 'endsAt' => 11], true, $gm);
requireTactical($ret->status === 200, 'Effective MJ starts Chrono: ' . $ret->getMessage());
$chrono = $ret->body['chrono'];
requireTactical($chrono['id'] === $start['requestId'] && $chrono['durationSeconds'] === 42
    && $chrono['startedAt'] >= $before && $chrono['startedAt'] === $ret->body['serverNow']
    && $chrono['endsAt'] - $chrono['startedAt'] === 42000, 'Duration is exact and client times are ignored');
requireTactical($db->payload('initiative:scene-one') === $init && $db->payload('activity') === $activity
    && ($db->payload('table')['strategyBreak'] ?? null) === $pointStrat, 'Chrono changes only the table field and its private receipt');
$roll = runCommand($db, 'token.roll', ['requestId' => 'chrono-player-roll-01', 'sceneId' => 'scene-one',
    'layerId' => 'ground', 'tokenId' => 'token-player', 'kind' => 'stat', 'statId' => 'character-stat-force']);
requireTactical($roll->status === 200, 'The Chrono never blocks player actions');

$revision = $db->revision;
$retry = runCommand($db, 'chrono', $start, true, $gm);
requireTactical($retry->status === 200 && $retry->body['deduplicated'] && $retry->body['chrono'] === $chrono
    && $retry->body['serverNow'] >= $before && $db->revision === $revision, 'A start retry never publishes twice');
$occupied = runCommand($db, 'chrono', [...$start, 'requestId' => 'chrono-other-mj-0001'], true, 'another-mj');
requireTactical($occupied->status === 409 && $occupied->body['code'] === 'chrono_active'
    && $db->revision === $revision, 'A second MJ cannot overwrite a running Chrono');
$changed = runCommand($db, 'chrono', [...$start, 'durationSeconds' => 41], true, $gm);
requireTactical($changed->status === 409 && $changed->body['code'] === 'request_mismatch', 'A mutated retry is rejected');
$forged = runCommand($db, 'chrono', $start, true, 'another-mj');
requireTactical($forged->status === 403 && $forged->body['code'] === 'receipt_forbidden', 'A receipt cannot be claimed by another MJ');

$records = applicationDomainRecords($db);
$full = domainsToApplicationState($records, $db->revision);
requireTactical($full['chrono'] === $chrono, 'The MJ session resumes the existing Chrono');
$identity = ['id' => 'account-player', 'display_name' => 'Joueur', 'effective_mode' => 'player', 'permanent_role' => 'player'];
foreach ([false, true] as $stream) {
    $visible = publicPlayerState($full, $identity, [], $stream);
    $projected = $visible['chrono'];
    requireTactical($projected['serverNow'] >= $before && normalizeApplicationChrono($projected) === $chrono,
        $stream ? 'Stream sees the same Chrono with server time' : 'Player sees the same Chrono with server time');
}
$current = $records['table'];
$stale = prepareApplicationDomainUpsert('table', [...$current['payload'], 'activeSceneId' => 'scene-two', 'chrono' => null], $current, true);
requireTactical($stale['payload']['chrono'] === $chrono, 'Changing scene via stale table snapshot cannot cancel Chrono');
try {
    prepareApplicationDomainDelete('table', $current);
    requireTactical(false, 'Chrono must be terminated with its command before deleting its table');
} catch (TestResponse $response) {
    requireTactical($response->status === 409 && $response->body['code'] === 'chrono_active', 'A generic deletion cannot bypass targeted cancellation');
}
$strategy = runCommand($db, 'strategy-break', ['requestId' => 'chrono-other-pause-0001', 'action' => 'start'], true, $gm);
requireTactical($strategy->status === 200 && $db->payload('table')['chrono'] === $chrono, 'Point Strat continues without replacing the Chrono');
$cancel = ['requestId' => 'chrono-cancel-first-01', 'id' => $chrono['id'], 'action' => 'cancel'];
$refused = runCommand($db, 'chrono', $cancel);
requireTactical($refused->status === 403 && $refused->body['code'] === 'gm_required', 'Only an MJ can cancel, including while Point Strat is on');
$revision = $db->revision;
$ret = runCommand($db, 'chrono', $cancel, true, $gm);
requireTactical($ret->status === 200 && $ret->body['chrono']['cancelledAt'] >= $chrono['startedAt']
    && $db->revision === $revision + 1 && $db->payload('table')['strategyBreak'] === $strategy->body['strategyBreak'],
    'Cancelling the active ID works once and leaves Point Strat unchanged');
$repeat = runCommand($db, 'chrono', $cancel, true, $gm);
requireTactical($repeat->body['deduplicated'] && $repeat->body['chrono'] === $ret->body['chrono']
    && $db->revision === $revision + 1, 'Repeating cancellation does not mutate table');
$noOp = runCommand($db, 'chrono', [...$cancel, 'requestId' => 'chrono-cancel-again-01'], true, $gm);
requireTactical($noOp->status === 200 && !$noOp->body['deduplicated'] && $db->revision === $revision + 1,
    'Cancelling an already cancelled ID stores a receipt without publishing an update');

$next = runCommand($db, 'chrono', [...$start, 'requestId' => 'chrono-test-second-001'], true, $gm);
requireTactical($next->status === 200 && $next->body['chrono']['id'] !== $chrono['id'], 'A new Chrono can start during Point Strat');
$late = runCommand($db, 'chrono', $start, true, $gm);
requireTactical($late->body['deduplicated'] && $late->body['chrono'] === $next->body['chrono'], 'A stale successful retry returns current state');
$staleCancel = runCommand($db, 'chrono', [...$cancel, 'requestId' => 'chrono-stale-cancel-01'], true, $gm);
requireTactical($staleCancel->status === 409 && $staleCancel->body['code'] === 'chrono_stale', 'An old cancellation cannot stop the replacement');

$expired = ['id' => 'chrono-test-expired-01', 'durationSeconds' => 1,
    'startedAt' => $before - 2000, 'endsAt' => $before - 1000];
$db->put('table', [...$db->payload('table'), 'chrono' => $expired]);
$revision = $db->revision;
requireTactical(applicationChronoActive($expired, $expired['endsAt'] - 1)
    && !applicationChronoActive($expired, $expired['endsAt'])
    && $db->revision === $revision, 'Expiry is exact at zero without client commands or writes');
$afterEnd = runCommand($db, 'chrono', ['action' => 'cancel', 'id' => $expired['id'], 'requestId' => 'chrono-expired-cancel'],
    true, $gm);
requireTactical($afterEnd->status === 200 && $afterEnd->body['chrono'] === $expired
    && $db->revision === $revision, 'A cancellation after expiry cannot mark the existing Chrono cancelled');
$reset = runCommand($db, 'chrono', [...$start, 'requestId' => 'chrono-after-end-0001', 'durationSeconds' => 3600], true, $gm);
requireTactical($reset->status === 200 && $reset->body['chrono']['durationSeconds'] === 3600, 'A valid one-hour Chrono can start after expiry');
requireTactical(normalizeApplicationChrono([...$expired, 'endsAt' => $expired['endsAt'] + 10]) === null,
    'An inconsistent time record never reaches the read projection');
requireTactical(normalizeApplicationChrono([...$expired, 'cancelledAt' => null]) === null,
    'An explicit invalid cancellation is not restored as active');
requireTactical(normalizeApplicationChrono([...$expired, 'cancelledAt' => $expired['endsAt']])['cancelledAt'] === $expired['endsAt'],
    'A legacy cancellation recorded at the deadline remains cancelled');
echo 'chrono-contract: ' . ($GLOBALS['checks'] - $initialChecks) . " checks passed\n";
