<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-lifecycle.php';

const LEIHR_SHEET = 'character-NsfJkXJmCDX6lzMg';
const LEIHR_TOKEN = 'token:scene-one:token-player';

function manaceptionFixture(): MemoryConnection
{
    $db = fixture();
    $sheet = [
        ...$db->payload('character:character-player'), 'id'=>LEIHR_SHEET, 'name'=>'Leihr', 'magicArmor'=>10,
        'resources'=>['hp'=>500,'maxHp'=>500,'mana'=>45,'maxMana'=>70],
        'abilities'=>[['id'=>'test-station','name'=>'Station tellurique','effect'=>'device','formula'=>'0','castingStatId'=>'',
            'manaCost'=>0,'fatigueCost'=>0,'cooldownRounds'=>0,'device'=>dsDefinition(['kind'=>'battery'])]],
    ];
    $db->put('character:'.LEIHR_SHEET, $sheet);
    $db->put(LEIHR_TOKEN, synchronizeOnlineCharacterToken([...$db->payload(LEIHR_TOKEN),'characterId'=>LEIHR_SHEET], $sheet));
    $db->put('roster', ['characterOrder'=>[LEIHR_SHEET],'players'=>[]]);
    $db->put('initiative:scene-one', ['active'=>false,'round'=>1,'turnSerial'=>0,'order'=>[],'currentIndex'=>0]);
    return $db;
}

function manaceptionDot(MemoryConnection $db, string $suffix, string $type = 'magical', string $formula = '100'): array
{
    $dot = ['id'=>'dot-manaception-'.$suffix,'sceneId'=>'scene-one','targetTokenId'=>'token-player',
        'label'=>'Impact de recette','formula'=>$formula,'damageType'=>$type,'remainingTurns'=>1];
    $records = applicationDomainRecords($db);
    $pending = [];
    $activity = $db->payload('activity');
    $activity['damageOverTime'] = [$dot];
    onlineCaptureEndedDots($db, $records, $pending, $activity, ['scene-one'=>true]);
    $activity['damageOverTime'] = [];
    $db->put('activity', $activity);
    $args = ['effectId'=>$dot['id'],'decision'=>'roll','requestId'=>'manaception-dot-'.$suffix.'-000001'];
    $response = runCommand($db,'combat.dot.resolve',$args,true,'account-gm');
    requireTactical($response->status === 200, 'Periodic hit applied: '.json_encode($response->body));
    return [$response, $args];
}

function manaceptionDevice(MemoryConnection $db, string $command, array $extras = []): TestResponse
{
    return runCommand($db,'mechanics.command',['command'=>$command,'arguments'=>[
        'requestId'=>'manaception-device-'.str_replace('.','-',$command),
        'sceneId'=>'scene-one','characterId'=>LEIHR_SHEET,'sourceTokenId'=>'token-player',
        'abilityId'=>'test-station',...$extras,
    ]], true, 'account-gm');
}

$db = manaceptionFixture();
[$first, $firstArgs] = manaceptionDot($db, 'first');
$resolved = $db->payload('character:'.LEIHR_SHEET);
requireTactical($first->body['appliedDamage'] === 90 && $resolved['resources']['hp'] === 410
    && $resolved['resources']['mana'] === 45 && $db->payload('devices')['pendingStationMana'][LEIHR_SHEET] === 10,
    'Exactly 10 is absorbed at standard armor, before the station exists, without personal mana.');
requireTactical(!isset($first->body['roll']['manaceptionCredit']), 'The private rollback credit stays out of command responses.');
$retry = runCommand($db,'combat.dot.resolve',$firstArgs,true,'account-gm');
requireTactical(!empty($retry->body['deduplicated']) && $db->payload('devices')['pendingStationMana'][LEIHR_SHEET] === 10,
    'Replaying the same damage receipt does not generate another charge.');
$deployment = manaceptionDevice($db, 'device.deploy');
requireTactical($deployment->status === 200 && isset($deployment->body['deviceId']), 'Station deployment succeeds.');
$stationId = $deployment->body['deviceId'];
$station = static function (MemoryConnection $db) use ($stationId): array {
    $store = $db->payload('devices');
    return $store['devices'][dsDevice($store, $stationId, false)];
};
requireTactical($station($db)['mana'] === 10 && empty($db->payload('devices')['pendingStationMana']),
    'The first deployment transfers the bank exactly once.');
[$second, $secondArgs] = manaceptionDot($db, 'active');
requireTactical($second->body['appliedDamage'] === 90 && $station($db)['mana'] === 20, 'Placed battery receives 10 mana.');
$packed = manaceptionDevice($db, 'device.pack', ['deviceId'=>$stationId,'expectedRevision'=>$station($db)['revision']]);
requireTactical($packed->status === 200 && $station($db)['status'] === 'inventory', 'The same battery is folded into inventory.');
[$third] = manaceptionDot($db, 'packed');
requireTactical($third->body['appliedDamage'] === 90 && $station($db)['mana'] === 30, 'The same inventory battery receives 10 mana.');
[$physical] = manaceptionDot($db, 'physical', 'physical', '20');
requireTactical($physical->body['appliedDamage'] === 20 && $station($db)['mana'] === 30, 'Physical damage never credits the battery.');

$action = current(array_filter($db->payload('activity')['combatActions'],
    static fn (array $candidate): bool => in_array('request:'.$secondArgs['requestId'], $candidate['aliases'], true)));
$undo = ['actionId'=>$action['actionIds'][0],'scope'=>'target-damage','tokenId'=>'token-player','requestId'=>'undo-manaception-target-1'];
$targetUndo = runCommand($db,'action.undo',$undo,true,'account-gm');
requireTactical($targetUndo->status === 200 && $station($db)['mana'] == 20
    && $db->payload('character:'.LEIHR_SHEET)['resources']['hp'] == 300,
    'Target undo restores HP and removes only its original battery gain: '.json_encode([
        $targetUndo->body, $station($db)['mana'], $db->payload('character:'.LEIHR_SHEET)['resources']['hp'], $action['damage'],
    ]));
$fullUndo = runCommand($db,'action.undo',[...$undo,'scope'=>'action','requestId'=>'undo-manaception-full-1'],true,'account-gm');
requireTactical($fullUndo->status === 200 && $station($db)['mana'] == 20
    && $db->payload('character:'.LEIHR_SHEET)['resources']['hp'] == 300, 'Whole-action undo after target undo does not remove a second charge.');

$db = manaceptionFixture();
[, $firstArgs] = manaceptionDot($db, 'before-deploy');
$deployed = manaceptionDevice($db, 'device.deploy');
$actions = $db->payload('activity')['combatActions'];
$firstAction = current(array_filter($actions, static fn(array $action): bool =>
    in_array('request:'.$firstArgs['requestId'], $action['aliases'], true)));
$deployAction = current(array_filter($actions, static fn(array $action): bool =>
    in_array('request:manaception-device-device-deploy', $action['aliases'], true)));
requireTactical($deployed->status === 200 && $firstAction !== false && $deployAction !== false, 'Both origin actions have a real undo ledger.');
$void = runCommand($db,'action.undo',['actionId'=>$firstAction['actionIds'][0],'requestId'=>'undo-predeployment-impact-1'],true,'account-gm');
requireTactical($void->status === 200 && $db->payload('devices')['devices'][0]['mana'] == 0,
    'Undoing the earlier impact removes the absorbed mana even after transfer to the battery.');
$domains = array_map(static fn(array $record): array => $record['payload'], $db->domains);
combatUndoApply($domains, ['actionId'=>$deployAction['id'],'requestId'=>'undo-deployment-transfer-1','actorId'=>'account-gm']);
requireTactical($domains['devices']['devices'] === [] && empty($domains['devices']['pendingStationMana']),
    'Undoing deployment cannot resurrect already reversed mana.');

$db = manaceptionFixture();
$records = applicationDomainRecords($db);
$pending = [];
$target = $db->payload(LEIHR_TOKEN);
$fullGuard = ['targetTokenId'=>'token-player','sceneId'=>'scene-one','lifecycle'=>'status','trigger'=>'damage','percent'=>100,'damageTypes'=>['magical']];
$activity = $db->payload('activity');
queueOnlineDomainUpsert($pending,$records,'activity',[...$activity,'nextAttackGuards'=>[$fullGuard]]);
$summary = onlineTypedDamageSummary(100,$target,'magical');
$impact = applyOnlineAttackDamage($db,$records,$pending,LEIHR_TOKEN,$target,$summary['finalDamage'],true,[...$summary,'damageType'=>'magical']);
requireTactical($impact['appliedDamage'] === 0 && !isset($pending['devices']), 'A full guard blocks the hit without providing mana.');
queueOnlineDomainUpsert($pending,$records,'activity',[...$activity,'nextAttackGuards'=>[[...$fullGuard,'percent'=>50]]]);
$impact = applyOnlineAttackDamage($db,$records,$pending,LEIHR_TOKEN,$target,$summary['finalDamage'],true,[...$summary,'damageType'=>'magical']);
requireTactical($impact['appliedDamage'] === 45 && $pending['devices']['payload']['pendingStationMana'][LEIHR_SHEET] === 5,
    'A partial guard leaves only five points of absorption attributable to Manaception.');

$mixed = onlineRollAttackDamage(['damageComponents'=>[
    ['type'=>'magical','formula'=>'100','element'=>'fire'], ['type'=>'physical','formula'=>'20'],
    ['type'=>'magical','formula'=>'15','ignoreArmor'=>true],
]], [...$target,'elementalResistances'=>['fire'=>50]]);
$basis = $mixed['damage'];
$alternative = applicationManaceptionDamageCounterfactual($basis['finalDamage'], $basis);
requireTactical($basis['finalDamage'] === 80 && $alternative['finalDamage'] === 85, 'Only the protected magical component contributes in a mixed elemental hit.');
requireTactical(applicationManaceptionDamageCounterfactual(100,[
    ...onlineTypedDamageSummary(100,$target,'magical',null,true),'damageType'=>'magical',
]) === null, 'Magic that bypasses armor does not charge the station.');

$store = dsEmpty();
$clone = ['id'=>'independent-leihr','characterId'=>LEIHR_SHEET,'followCharacter'=>false];
requireTactical(onlineAttackArmorPercent($clone,'magical') === 0, 'An existing independent clone does not inherit the passive.');
$cloneInstalled = [...$clone,'passiveAbilities'=>applicationConfiguredPassiveAbilities(['id'=>LEIHR_SHEET])];
requireTactical(onlineAttackArmorPercent($cloneInstalled,'magical') === 10
    && applicationManaceptionCredit($store,$cloneInstalled,7)['unitId'] === 'unit_independent-leihr'
    && $store['pendingStationMana'] === ['unit_independent-leihr'=>7], 'An eligible independent clone owns a separate reserve.');
$projected = publicDeviceStore($store, ['id'=>'account-player'], [], ['paused'=>true,'sceneId'=>'scene-one','layerId'=>'ground'], static fn(): bool => true);
requireTactical(!isset($projected['pendingStationMana']), 'The undeployed reserve is absent from the player projection.');

$db = manaceptionFixture();
$itemState = domainsToApplicationState(applicationDomainRecords($db), 0);
$unit = unitById($itemState, LEIHR_SHEET);
$itemResult = ['rolls'=>[]];
applicationItemPayload($itemState,['id'=>'test-coffin','name'=>'Fixture magique','kind'=>'object'],$unit,
    $db->payload(LEIHR_TOKEN),['kind'=>'damage','components'=>[['type'=>'magical','formula'=>'100']]],0,[
        'id'=>static fn(string $kind): string => $kind.'-manaception-item-1',
        'rollFormula'=>static fn(string $formula): array => evaluateEffectFormula($formula),
    ],$itemResult);
requireTactical($itemResult['damage'] === 90 && $itemState['devices']['pendingStationMana'][LEIHR_SHEET] === 10,
    'Immediate item damage also credits the undeployed reserve exactly once.');

$store = [...dsEmpty(),'devices'=>[
    ['id'=>'other-station','status'=>'active','creatorCharacterId'=>'other-owner','mana'=>0,'revision'=>1,'definition'=>['kind'=>'battery']],
    ['id'=>'real-station','status'=>'active','creatorCharacterId'=>LEIHR_SHEET,'sceneId'=>'scene-two','mana'=>XAR_STATION_MANA_MAX-3,'revision'=>1,'definition'=>['kind'=>'battery']],
]];
$credit = applicationManaceptionCredit($store, $db->payload(LEIHR_TOKEN), 10);
requireTactical($credit['deviceId'] === 'real-station' && $credit['amount'] === 3 && $store['devices'][0]['mana'] === 0
    && $store['devices'][1]['mana'] === XAR_STATION_MANA_MAX && $store['devices'][1]['revision'] === 2,
    'Directly credit the correct station even in another scene, capped at its valid maximum.');

echo (int)($GLOBALS['checks'] ?? 0)." contrôles Manaception réussis.\n";
