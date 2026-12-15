<?php
declare(strict_types=1);
define('XAR_SPECIAL_FIXTURE_ONLY',true);require __DIR__.'/tactical-special-effects.php';$specialChecks=0;
foreach(['critical-success'=>'divine','success'=>'verdant-metal','critical-failure'=>'infernal','failure'=>null] as $code=>$theme){
 $db=specialFixture();$c=$db->payload('character:character-player');$c['abilities']=[['id'=>'message-test','name'=>'Appel fictif','effect'=>'movement','formula'=>'0','castingStatId'=>'','manualD100'=>true,'fatigueCost'=>5,'manaCost'=>0,'cooldownRounds'=>0,'restRecharge'=>'short','usesPerRest'=>2,'outcomeMessages'=>['version'=>1,'entries'=>['success'=>['kind'=>'message','text'=>'Réussite de recette','theme'=>'verdant-metal','durationMs'=>5000],'critical-success'=>['kind'=>'message','text'=>'Autre réussite critique','theme'=>'divine','durationMs'=>5000],'critical-failure'=>['kind'=>'message','text'=>'Autre échec critique','theme'=>'infernal','durationMs'=>5000]]]]];$db->put('character:character-player',$c);
 $r=specialUse($db,'message-test','token-player',['modifier'=>99,'modifierMode'=>'result','rollMode'=>'advantage']);specialCheck($r->status===202&&!empty($r->body['pendingValidation']),'Native d100 pending for '.$code.': '.json_encode($r->body));$entry=$db->payload('activity')['pendingAbilityCasts'][0];specialCheck($entry['cast']['roll']['formula']==='1d100'&&$entry['cast']['outcome']['code']==='pending','Unmodified raw d100, no automatic verdict');specialCheck($db->payload('character:character-player')['fatigue']['current']===5,'Attempt costs five fatigue');specialCheck(empty($db->payload('activity')['abilityCueEvents']),'No message before MJ arbitration');
 $args=['requestId'=>'decision-'.randomToken(18),'validationId'=>$entry['id'],'decision'=>'approve','confirmed'=>true,'outcomeCode'=>$code];$r=runCommand($db,'ability.resolve',$args,false);specialCheck($r->status===403,'Player cannot arbitrate');$r=runCommand($db,'ability.resolve',$args,true);specialCheck($r->status===200,'Native decision: '.json_encode($r->body));specialCheck($r->body['cast']['outcome']['raw']===$entry['cast']['outcome']['raw']&&$r->body['cast']['outcome']['code']===$code,'Raw dice conserved with MJ outcome');$events=$db->payload('activity')['abilityCueEvents']??[];specialCheck(count($events)===($theme?1:0),'Selected message only');if($theme){specialCheck($events[0]['completionCue']['visual']['theme']===$theme&&$events[0]['expiresAt']-$events[0]['createdAt']===5000,'Configured theme and five-second lifetime');}
 specialCheck($db->payload('activity')['actionTimers'][0]['restUseCount']===1,'Every adjudicated outcome consumes one use');$again=runCommand($db,'ability.resolve',$args,true);specialCheck($again->status===200&&!empty($again->body['deduplicated']),'Receipt replay idempotent');specialCheck($db->payload('character:character-player')['fatigue']['current']===5,'No duplicate cost');
 $r=specialUse($db,'message-test','token-player');$entry=$db->payload('activity')['pendingAbilityCasts'][0];$r=runCommand($db,'ability.resolve',['requestId'=>'second-'.randomToken(18),'validationId'=>$entry['id'],'decision'=>'approve','confirmed'=>true,'outcomeCode'=>'failure'],true);specialCheck($r->status===200&&$db->payload('activity')['actionTimers'][0]['restUseCount']===2,'Second failure also consumes use');specialCheck(specialUse($db,'message-test','token-player')->status===409,'Third native attempt refused');
}
$prayerId = 'ability-2cd21fa7-4e03-4167-b6e0-ccd87c3f4f43';
$prayer = ['id' => $prayerId, 'name' => 'Prière de Varska', 'effect' => 'movement', 'formula' => '0',
    'castingStatId' => '', 'manualD100' => true, 'fatigueCost' => 5, 'manaCost' => 0,
    'cooldownRounds' => 0, 'restRecharge' => 'short', 'usesPerRest' => 2,
    'outcomeMessages' => ['version' => 1, 'entries' => ['success' =>
        ['kind' => 'message', 'text' => 'Effet propre à la table', 'theme' => 'verdant-metal', 'durationMs' => 7500]]]];
$setupPrayer = static function (array $ability) : MemoryConnection {
    $db = specialFixture();
    $character = $db->payload('character:character-player');
    $character['abilities'] = [$ability];
    $db->put('character:character-player', $character);
    $db->put('initiative:scene-one',[...$db->payload('initiative:scene-one'),'active'=>false]);
    return $db;
};
$player = ['id'=>'account-player', 'effective_mode'=>'player', 'permanent_role'=>'player'];
$other = [...$player, 'id'=>'account-other'];
$knownCharge = ['id'=>'prayer-test-known-55','abilityId'=>$prayerId,'rank'=>55];
$withCharge = static function (MemoryConnection $db, array $charge) : void {
    $character = $db->payload('character:character-player');
    $character['prayerCharges'][] = $charge;
    $db->put('character:character-player',$character);
    foreach (['token:scene-one:token-player','token:scene-two:token-copy'] as $key) {
        $db->put($key,synchronizeOnlineCharacterToken($db->payload($key),$character));
    }
};
$undo = static fn(MemoryConnection $db,string $id) => runCommand($db,'action.undo',[
    'actionId'=>$id,'requestId'=>'prayer-undo-'.randomToken(16)],true);

$storable = [];
foreach (range(1,100) as $rank) {
    $reading = [];
    $cue = applicationPrayerD100Cue($rank);
    appendApplicationAbilityCueEvent($reading,$cue,'scene-one','ground','token-player');
    $stored = $rank >= 2 && $rank <= 74;
    specialCheck(validApplicationAbilityCueEvents($reading['abilityCueEvents'])
        && $cue['visual']['text'] === (string) $rank
        && applicationPrayerDrawFatigue($rank, 0, 0) === ($stored ? 0 : 5)
        && applicationPrayerDrawFatigue($rank, 144, 4) === ($stored ? 0 : 2)
        && applicationPrayerDrawFatigue($rank, 150, 0) === 0
        && applicationPrayerStorable($rank) === $stored
        && validApplicationPrayerCharges([[...$knownCharge,'rank'=>$rank]]) === ($rank >= 2 && $rank <= 95),
        "Prayer #$rank has distinct draw and saved-reserve rules");
    if ($stored) $storable[] = $rank;
}
specialCheck(count($storable) === 73 && !validApplicationPrayerCharges([$knownCharge,$knownCharge])
    && !validApplicationPrayerCharges([[...$knownCharge,'rank'=>'55']]), 'Only 73 storable ranks, with distinct IDs and numeric ranks');
foreach ([['prayer-d100','0'],['prayer-d100','101'],['prayer-d100','05'],['prayer-release','1'],['prayer-release','96']] as [$theme,$text]) {
    specialCheck(!validApplicationAbilityCompletionCue([...$cue,'visual'=>[...$cue['visual'],'text'=>$text,'theme'=>$theme]]), 'Invalid prayer cue refused');
}
$db = $setupPrayer($prayer);
$before = [$db->domains,$db->revision];
foreach (['4.4.5','4.5.8','4.5.9','4.6.0'] as $version) {
    $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
    $blocked = specialUse($db,$prayerId,'token-player');
    specialCheck($blocked->status === 409 && $blocked->body['code'] === 'prayer_client_update' && [$db->domains,$db->revision] === $before,
        "An old client ($version) never pays or creates a new prayer");
}
$_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = '4.6.1';
$clock = $db->payload('initiative:scene-one');
$db->put('initiative:scene-one',[...$clock,'active'=>true]);
specialCheck(specialUse($db,$prayerId,'token-player')->status === 409 && empty($db->payload('activity')['rolls']), 'Combat blocks new prayers');
$db->put('initiative:scene-one',$clock);
specialCheck(specialUse($db,$prayerId,'token-player',['useJoker'=>true])->status === 409, 'A Joker cannot replace the draw');
specialCheck(specialUse($db,$prayerId,'token-monster')->status === 400, 'A prayer cannot target someone else');
specialCheck(specialUse($db,$prayerId,'token-player',['prayerChargeId'=>null])->status === 400, 'Invalid release cannot silently cast');
$withCharge($db,$knownCharge);
$args = ['requestId'=>'prayer-test-'.randomToken(18),'modifier'=>99,'modifierMode'=>'result',
    'rollMode'=>'advantage','visualChoice'=>'bad','prayerRank'=>1,'result'=>999];
$played = specialUse($db,$prayerId,'token-player',$args);
specialCheck($played->status === 200 && !isset($played->body['pendingValidation']) && $played->body['prayerReleased'] === false,
    'No manual adjudication: ' . json_encode($played->body));
$cast = $played->body['cast'];
$roll = $cast['roll'];
$rank = $played->body['prayerRank'];
$drawCost = in_array($rank, $storable, true) ? 0 : 5;
specialCheck($cast['visualD75'] === true && $cast['outcome'] === null && $cast['success'] === null
    && !isset($roll['rawD100']) && !isset($roll['mapEvent']) && !isset($roll['outcome']) && $roll['rollMode'] === 'normal'
    && $roll['label'] === $prayer['name'] && $roll['formula'] === '1d100' && $roll['total'] === $rank && $roll['prayerRank'] === $rank
    && $rank >= 1 && $rank <= 100 && $roll['sourceTokenId'] === 'token-player' && $roll['sourceSceneId'] === 'scene-one',
    'The raw d100 ignores all injected rolls, modifiers, advantage and old manual verdicts');
$activity = $db->payload('activity');
$event = $activity['abilityCueEvents'][0];
$castAction = $activity['combatActions'][0]['actionIds'][0];
$journal = array_column($activity['playerActions'], 'summary', 'kind');
$summary = $rank >= 75 && $rank <= 95 ? 'contrecoup' : ($drawCost ? 'effet immédiat' : 'en réserve');
specialCheck(($journal['ability'] ?? '') === 'Prière · ' . $summary, 'The journal distinguishes backlash from immediate effects and stored prayers');
$charges = $db->payload('character:character-player')['prayerCharges'];
specialCheck(count($charges) === (in_array($rank,$storable,true) ? 2 : 1)
    && $charges === $db->payload('token:scene-one:token-player')['prayerCharges']
    && $charges === $db->payload('token:scene-two:token-copy')['prayerCharges']
    && ($charges[1]['rank'] ?? $rank) === $rank, 'One authoritative reserve for the sheet and both scenes');
specialCheck($activity['rolls'] === [$roll] && count($activity['abilityCueEvents']) === 1 && empty($activity['pendingAbilityCasts'])
    && $event['id'] === $cast['completionCueEventId'] && $event['visibility'] === 'public' && $event['prayerReading'] === true
    && $event['expiresAt'] === 253402300799999 && $event['completionCue']['sound'] === null
    && $event['completionCue']['visual'] === ['version'=>1,'kind'=>'message','text'=>(string)$rank,'theme'=>'prayer-d100','durationMs'=>8200],
    'Exactly one persistent silent parchment for a single roll');
specialCheck(empty($db->payload('luck')['characters']) && $activity['actionTimers'][0]['restUseCount'] === 1
    && $activity['actionTimers'][0]['restRecharge'] === 'long' && $activity['actionTimers'][0]['restUseLimit'] === 2
    && $cast['fatigueGained'] === $drawCost && ($db->payload('character:character-player')['fatigue']['current'] ?? 0) === $drawCost
    && $db->payload('character:character-player')['resources']['hp'] === 100,
    'Only immediate prayers pay five fatigue on draw, no effect on HP or luck statistics');
$before = [$db->domains,$db->revision];
$retry = specialUse($db,$prayerId,'token-player',$args);
specialCheck($retry->status === 200 && $retry->body['deduplicated'] && $retry->body['cast'] === $cast && [$db->domains,$db->revision] === $before,
    'Network retry never charges, rolls or broadcasts twice');
specialCheck(specialUse($db,$prayerId,'token-player',[...$args,'prayerChargeId'=>$knownCharge['id']])->status === 409,
    'A launch ID cannot be reused for a release');
$fullState = domainsToApplicationState($db->domains,$db->revision);
foreach ([[$player,false,true],[$other,false,false],[$player,true,false]] as [$identity,$stream,$owner]) {
    $state = publicPlayerState($fullState,$identity,[],$stream);
    specialCheck($state['abilityCueEvents'][0] === $event && $state['rolls'][0]['prayerRank'] === $rank
        && str_contains(json_encode($state),$knownCharge['id']) === $owner, 'Player, witness and Stream see the cue but only the owner receives the charge');
}
specialCheck(publicOnlineAttackRoll($roll,false,'roll')['prayerRank'] === $rank,'A redacted public GM roll still suppresses the generic die');
$_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = '4.6.0';
$projected = applicationCompatiblePrayerActivity($activity);
specialCheck(!str_contains(json_encode($projected),'prayer-d100') && empty(publicPlayerState($fullState,$player,[])['abilityCueEvents'])
    && empty(publicPlayerState($fullState,$player,[],true)['abilityCueEvents']) && $activity === $db->payload('activity'),
    'Older clients never receive the unknown themes, and reading as an older client leaves persisted cues intact');
specialCheck(specialUse($db,$prayerId,'token-player',$args)->status === 409, 'An older client cannot replay the new cue from a receipt');
unset($_SERVER['HTTP_X_XAR_CLIENT_VERSION']);

$chargeId = $knownCharge['id'];
$forged = [[...$knownCharge,'id'=>'forged','rank'=>5]];
foreach (['character:character-player','token:scene-one:token-player'] as $key) {
    $original = $db->payload($key);
    $input = [...$original,'prayerCharges'=>$forged];
    specialCheck(protectApplicationDomainAgainstStaleEntityWrite($key,$input,['payload'=>$original])['prayerCharges'] === $charges
        && empty(protectApplicationDomainAgainstStaleEntityWrite($key,$input,null)['prayerCharges']), 'A sheet or token save cannot forge a reserve');
    unset($input['prayerCharges']);
    specialCheck(protectApplicationDomainAgainstStaleEntityWrite($key,$input,['payload'=>$original])['prayerCharges'] === $charges,
        'An older editor cannot erase saved prayers');
}
$clone = runCommand($db,'token.clone',['sceneId'=>'scene-one','tokenId'=>'token-player','requestId'=>'clone-prayer-001'],true,'account-gm');
$cloneId = $clone->body['token']['id'] ?? '';
specialCheck($clone->status === 200 && $cloneId !== '' && empty($db->payload("token:scene-one:$cloneId")['prayerCharges']),
    'Creating an independent clone never duplicates the reserve');
$cloneSource = $db->payload("token:scene-one:$cloneId");
$cloneSource['characterId'] = 'character-player';
$cloneSource['controllerPlayerId'] = 'account-player';
$cloneSource['abilities'] = [$prayer];
$db->put("token:scene-one:$cloneId",$cloneSource);
specialCheck(specialUse($db,$prayerId,$cloneId,['sourceTokenId'=>$cloneId,'prayerChargeId'=>$chargeId])->status === 409,
    'An old independent clone with a sheet reference cannot use a charge belonging to the original');
$cloneSource['prayerCharges'] = [[...$knownCharge,'id'=>'clone-prayer-one','rank'=>3]];
$db->put("token:scene-one:$cloneId",$cloneSource);
$cloneRelease = specialUse($db,$prayerId,$cloneId,['sourceTokenId'=>$cloneId,'prayerChargeId'=>'clone-prayer-one']);
specialCheck($cloneRelease->status === 200 && $cloneRelease->body['prayerRank'] === 3
    && $db->payload("token:scene-one:$cloneId")['fatigue']['current'] === ($cloneSource['fatigue']['current'] ?? 0) + 5
    && ($db->payload('character:character-player')['fatigue']['current'] ?? 0) === $drawCost
    && $db->payload('character:character-player')['prayerCharges'] === $charges, 'A clone uses only its own reserve');
specialCheck(specialUse($db,$prayerId,'token-player')->status === 200 && specialUse($db,$prayerId,'token-player')->status === 409,
    'Second prayer accepted, third refused until rest');
$db->put('initiative:scene-one',[...$clock,'active'=>true]);
$before = $db->payload('activity');
$releaseArgs = ['requestId'=>'prayer-release-'.randomToken(16),'prayerChargeId'=>$chargeId];
$releaseFatigue = ($db->payload('character:character-player')['fatigue']['current'] ?? 0) + 5;
$wrongOwner = runCommand($db,'ability.use',[...$releaseArgs,'sceneId'=>'scene-one','sourceTokenId'=>'token-player','abilityId'=>$prayerId],false,'account-other');
specialCheck($wrongOwner->status === 403, 'A different player cannot release a known charge');
$release = specialUse($db,$prayerId,'token-player',$releaseArgs);
$after = $db->payload('activity');
$releaseAction = $after['combatActions'][0]['actionIds'][0];
$releasedEvent = end($after['abilityCueEvents']);
specialCheck($release->status === 200 && $release->body['prayerRank'] === 55 && $release->body['prayerReleased'] === true
    && $release->body['rolls'] === [] && $after['rolls'] === $before['rolls'] && $after['actionTimers'] === $before['actionTimers']
    && $db->payload('character:character-player')['fatigue']['current'] === $releaseFatigue
    && $release->body['cast']['fatigueGained'] === 5
    && !in_array($chargeId,array_column($db->payload('token:scene-two:token-copy')['prayerCharges'],'id'),true)
    && count($after['abilityCueEvents']) === count($before['abilityCueEvents'])+1 && $releasedEvent['prayerReading'] === true
    && $releasedEvent['completionCue'] === applicationPrayerD100Cue(55,true),
    '55 releases in combat despite cooldown. Five fatigue but no extra use, reroll or Joker');
$again = specialUse($db,$prayerId,'token-player',$releaseArgs);
specialCheck($again->status === 200 && $again->body['deduplicated'] && $db->payload('activity') === $after
    && $db->payload('character:character-player')['fatigue']['current'] === $releaseFatigue
    && specialUse($db,$prayerId,'token-player',['prayerChargeId'=>$chargeId])->status === 409
    && specialUse($db,$prayerId,'token-player',[...$releaseArgs,'prayerChargeId'=>'other-charge'])->status === 409,
    'Duplicate release, stale button and ID reuse cannot consume another result');
$dismiss = ['sceneId'=>'scene-one','prayerDismissId'=>$releasedEvent['id'],'requestId'=>'prayer-dismiss-'.randomToken(16)];
specialCheck(runCommand($db,'ability.use',$dismiss,false)->status === 403
    && runCommand($db,'ability.use',[...$dismiss,'sceneId'=>'scene-two'],true)->status === 409, 'Only the GM for that scene can end a reading');
$closed = runCommand($db,'ability.use',$dismiss,true);
$again = runCommand($db,'ability.use',$dismiss,true);
specialCheck($closed->status === 200 && $closed->body['prayerDismissed'] && $again->body['deduplicated'] && $closed->body['revision'] === $again->body['revision']
    && $db->payload('activity')['abilityCueEvents'] === $before['abilityCueEvents'] && $db->payload('activity')['combatActions'] === $after['combatActions']
    && !isset(specialUse($db,$prayerId,'token-player',$releaseArgs)->body['cast']['completionCue']),
    'GM dismissal ends exactly one reading, retries are silent and there is no undo for dismissal');
specialCheck($undo($db,$releaseAction)->status === 200 && in_array($chargeId,array_column($db->payload('character:character-player')['prayerCharges'],'id'),true),
    'Undoing the release restores the original charge even after dismissal');

// A standalone launch can be undone after its reading disappears. If consumed,
// the dependent release must be undone first.
$db = $setupPrayer($prayer);
$played = specialUse($db,$prayerId,'token-player',$args);
$castAction = $db->payload('activity')['combatActions'][0]['actionIds'][0];
if ($stored = $db->payload('character:character-player')['prayerCharges'][0] ?? null) {
    $released = specialUse($db,$prayerId,'token-player',['prayerChargeId'=>$stored['id']]);
    $releaseAction = $db->payload('activity')['combatActions'][0]['actionIds'][0];
    specialCheck($released->status === 200 && $undo($db,$castAction)->status === 409 && $undo($db,$releaseAction)->status === 200,
        'A released result depends on its launch');
} else {
    specialCheck($played->body['prayerRank'] === 1 || $played->body['prayerRank'] >= 75, 'An immediate result creates no charge to undo');
}
$undone = $undo($db,$castAction);
$retry = specialUse($db,$prayerId,'token-player',$args);
specialCheck($undone->status === 200 && ($db->payload('character:character-player')['fatigue']['current'] ?? 0) === 0
    && empty($db->payload('token:scene-two:token-copy')['prayerCharges']) && empty($db->payload('activity')['abilityCueEvents'])
    && empty($db->payload('activity')['actionTimers']) && $retry->body['actionUndone'] === true && !isset($retry->body['cast']['completionCue'])
    && $retry->body['cast']['roll'] === $played->body['cast']['roll'], 'Undo restores costs and charges. Receipt retries retain history without reopening a dismissed result');

$db = $setupPrayer($prayer);
$activity = $db->payload('activity');
$ordinaryCue = applicationPrayerRollCue(42);
foreach (range(1,39) as $i) appendApplicationAbilityCueEvent($activity,applicationPrayerD100Cue($i),'scene-one','ground','token-player');
foreach (range(1,50) as $i) $last = appendApplicationAbilityCueEvent($activity,$ordinaryCue,'scene-one','ground','token-monster');
specialCheck(validApplicationAbilityCueEvents($activity['abilityCueEvents']) && count($activity['abilityCueEvents']) === 40
    && count(array_column($activity['abilityCueEvents'],'prayerReading')) === 39 && $activity['abilityCueEvents'][39]['id'] === $last,
    'Busy rounds retain unread prayers while the latest ordinary animation remains visible');
$db->put('activity',$activity);
specialCheck(specialUse($db,$prayerId,'token-player')->status === 409 && empty($db->payload('activity')['rolls'])
    && $db->payload('character:character-player')['fatigue']['current'] === 0, 'Reading capacity checked before any charge, draw or action');
$notPrayer = runCommand($db,'ability.use',[...$dismiss,'prayerDismissId'=>$last],true);
specialCheck($notPrayer->status === 409,'A dismissal cannot remove unrelated effects');
$token = $db->payload('token:scene-one:token-player');
$db->put('token:scene-one:token-player',[...$token,'layerId'=>'upper','hp'=>0]);
$next = runCommand($db,'ability.use',[...$dismiss,'prayerDismissId'=>$activity['abilityCueEvents'][0]['id']],true);
specialCheck($next->status === 200 && count($db->payload('activity')['abilityCueEvents']) === 39,'Reading can end even if the source moved or fell unconscious');

// Old official sheets are migrated, without overwriting custom prayers or other manual d100 rules.
$oldVisual = [...$prayer, 'manualD100'=>false, 'visualD75'=>true, 'usesPerRest'=>1];
unset($oldVisual['fatigueCost']);
$official = normalizeOnlineAbilities([$oldVisual])[0];
$custom = normalizeOnlineAbilities([[...$oldVisual, 'id'=>'custom-prayer']])[0];
specialCheck($official['restRecharge'] === 'long' && $official['usesPerRest'] === 2 && $official['fatigueCost'] === 5
    && $custom['restRecharge'] === 'short' && $custom['usesPerRest'] === 1,
    'Only the official prayer receives two draws per long rest and a default release price');
$db = $setupPrayer([...$prayer, 'fatigueCost'=>7]);
$withCharge($db, $knownCharge);
$sheet = $db->payload('character:character-player');
$sheet['fatigue']['current'] = 144;
$db->put('character:character-player', $sheet);
$blocked = specialUse($db, $prayerId, 'token-player', ['prayerChargeId'=>$knownCharge['id']]);
specialCheck($blocked->status === 409 && $blocked->body['code'] === 'ability_fatigue_insufficient'
    && $db->payload('character:character-player')['prayerCharges'] === [$knownCharge]
    && empty($db->payload('activity')['abilityCueEvents']), 'Insufficient fatigue room preserves the reserve, without animation');
$sheet['fatigue']['current'] = 143;
$db->put('character:character-player', $sheet);
$release = specialUse($db, $prayerId, 'token-player', ['prayerChargeId'=>$knownCharge['id']]);
specialCheck($release->status === 200 && (float)$release->body['cast']['fatigueGained'] === 7.0
    && $db->payload('character:character-player')['fatigue']['current'] === 150
    && empty($db->payload('activity')['actionTimers']), 'Releasing at the exact limit pays the configured cost');
$draw = specialUse($db, $prayerId, 'token-player');
specialCheck($draw->status === 200 && $draw->body['cast']['fatigueGained'] === 0
    && $db->payload('character:character-player')['fatigue']['current'] === 150
    && $db->payload('activity')['actionTimers'][0]['restUseCount'] === 1, 'At maximum fatigue even an imposed draw is final');

$db = $setupPrayer($prayer);
$db->put('scene-index',['order'=>['scene-one','scene-two']]);
$db->put('token-index:scene-two',['order'=>['token-copy']]);
$db->put('initiative:scene-two',['active'=>false,'order'=>['token-copy'],'currentIndex'=>0]);
$withCharge($db, $knownCharge);
$clone = runCommand($db,'token.clone',['sceneId'=>'scene-one','tokenId'=>'token-player','requestId'=>'clone-prayer-002'],true,'account-gm');
$cloneId = $clone->body['token']['id'];
$cloneKey = "token:scene-one:$cloneId";
$db->put($cloneKey, [...$db->payload($cloneKey), 'characterId'=>'character-player', 'abilities'=>[$prayer],
    'prayerCharges'=>[[...$knownCharge, 'id'=>'stored-clone']]]);
$otherKey = 'token:scene-one:token-monster';
$db->put($otherKey, [...$db->payload($otherKey), 'prayerCharges'=>[[...$knownCharge, 'id'=>'stored-monster']]]);
$first = specialUse($db, $prayerId, 'token-player');
$second = specialUse($db, $prayerId, 'token-player');
$charges = $db->payload('character:character-player')['prayerCharges'];
$activity = $db->payload('activity');
$timer = $activity['actionTimers'][0];
$activity['actionTimers'] = [[...$timer, 'restRecharge'=>'short'],
    [...$timer,'id'=>'timer-for-clone','characterId'=>'','tokenId'=>$cloneId],
    [...$timer,'id'=>'timer-another-ability','abilityId'=>'another-ability']];
$db->put('activity',$activity);
$rest = ['sceneId'=>'scene-one','unitIds'=>['character-player'],'kind'=>'long','requestId'=>'full-prayer-rest-0001'];
$short = runCommand($db, 'item.effects.rest', [...$rest, 'kind'=>'short','requestId'=>'short-prayer-rest-001'], true, 'account-gm');
specialCheck($first->status === 200 && $second->status === 200 && $short->status === 200
    && $db->payload('character:character-player')['prayerCharges'] === $charges
    && specialUse($db,$prayerId,'token-player')->status === 409,
    'A short rest preserves both reserves and used allowances, including a legacy short timer');
$long = runCommand($db, 'item.effects.rest', $rest, true, 'account-gm');
$after = $db->payload('activity');
specialCheck($long->status === 200 && empty($db->payload('character:character-player')['prayerCharges'])
    && empty($db->payload('token:scene-one:token-player')['prayerCharges'])
    && empty($db->payload('token:scene-two:token-copy')['prayerCharges'])
    && $db->payload($cloneKey)['prayerCharges'][0]['id'] === 'stored-clone'
    && $db->payload($otherKey)['prayerCharges'][0]['id'] === 'stored-monster'
    && array_column($after['actionTimers'],'id') === ['timer-for-clone','timer-another-ability']
    && in_array($timer['id'],array_column($after['actionTimerTombstones'],'id'),true)
    && $activity['abilityCueEvents'] === $after['abilityCueEvents'] && $activity['rolls'] === $after['rolls'],
    'Long rest at full health resets the sheet across scenes and preserves the clone, readings and unrelated timers');
specialCheck(specialUse($db,$prayerId,'token-player')->status === 200, 'The first draw is available again');
$beforeRetry = $db->domains;
$retry = runCommand($db,'item.effects.rest',$rest,true,'account-gm');
specialCheck($retry->status === 200 && $retry->body['deduplicated'] && $db->domains === $beforeRetry
    && specialUse($db,$prayerId,'token-player')->status === 200 && specialUse($db,$prayerId,'token-player')->status === 409,
    'Retrying a long rest never clears a new draw or grants a third one');
$charges = $db->payload('character:character-player')['prayerCharges'];
$cloneRest = runCommand($db,'item.effects.rest',[...$rest,'unitIds'=>['unit_'.$cloneId,'unit_token-monster'],
    'requestId'=>'clone-prayer-rest-0001'],true,'account-gm');
specialCheck($cloneRest->status === 200 && empty($db->payload($cloneKey)['prayerCharges'])
    && empty($db->payload($otherKey)['prayerCharges']) && $db->payload('character:character-player')['prayerCharges'] === $charges
    && !in_array('timer-for-clone',array_column($db->payload('activity')['actionTimers'],'id'),true),
    'A selected clone and a creature with no timer also reset, independently of the original sheet');

// Previously issued 75–95 results use the stored rank, never one supplied in a request.
foreach (range(75, 95) as $rank) {
    $db = $setupPrayer($prayer);
    $legacyCharge = [...$knownCharge, 'rank'=>$rank, 'id'=>'old-prayer-'.$rank];
    $args = ['prayerChargeId'=>$legacyCharge['id'], 'prayerRank'=>2, 'prayerCharges'=>[$legacyCharge]];
    $missing = specialUse($db, $prayerId, 'token-player', $args);
    specialCheck($missing->status === 409 && $missing->body['code'] === 'prayer_charge_unavailable'
        && empty($db->payload('activity')['abilityCueEvents']) && empty($db->payload('character:character-player')['prayerCharges']),
        "A client cannot inject a legacy charge for rank $rank");
    $withCharge($db, $legacyCharge);
    $release = specialUse($db, $prayerId, 'token-player', $args);
    $event = $db->payload('activity')['abilityCueEvents'][0];
    specialCheck($release->status === 200 && $release->body['prayerReleased'] && $release->body['prayerRank'] === $rank
        && array_column($db->payload('activity')['playerActions'],'summary','kind')['ability'] === 'Prière · libération'
        && $release->body['rolls'] === [] && $event['prayerReading'] && $event['completionCue'] === applicationPrayerD100Cue($rank,true)
        && empty($db->payload('character:character-player')['prayerCharges'])
        && $db->payload('character:character-player')['fatigue']['current'] === 5
        && specialUse($db,$prayerId,'token-player',$args)->status === 409, "Existing legacy rank $rank releases exactly once");
}
$db = $setupPrayer($prayer);
$withCharge($db, $legacyCharge);
$expiredRest = runCommand($db,'item.effects.rest',$rest,true,'account-gm');
specialCheck($expiredRest->status === 200 && empty($db->payload('character:character-player')['prayerCharges'])
    && specialUse($db,$prayerId,'token-player',$args)->status === 409, 'The next long rest also expires an unused legacy reserve');

// A release can be undone after a short rest or someone else's long rest, never after its own long rest.
$db = $setupPrayer($prayer);
$withCharge($db, $knownCharge);
$release = specialUse($db, $prayerId, 'token-player', ['prayerChargeId'=>$knownCharge['id']]);
$action = $db->payload('activity')['combatActions'][0];
$history = $db->payload('activity')['playerActions'];
foreach ([['short','character-player'],['long','unit_token-monster'],['long','character-player']] as [$kind,$owner]) {
    $probe = new MemoryConnection(array_map(static fn(array $record): array => $record['payload'], $db->domains));
    $result = runCommand($probe,'item.effects.rest',[...$rest,'kind'=>$kind,'unitIds'=>[$owner]],true,'account-gm');
    $shouldExpire = $kind === 'long' && $owner === 'character-player';
    $undoResult = $undo($probe,$action['actionIds'][0]);
    specialCheck($result->status === 200 && $undoResult->status === ($shouldExpire ? 409 : 200)
        && $probe->payload('character:character-player')['prayerCharges'] === ($shouldExpire ? [] : [$knownCharge])
        && $probe->payload('character:character-player')['fatigue']['current'] === ($shouldExpire ? 5 : 0)
        && (!$shouldExpire || $probe->payload('activity')['playerActions'] === $history),
        "A $kind rest for $owner only closes the expired reversal while preserving its historical entry");
}

// Fixed draws with no reserve. Record real undo patches rather than
// depending on the random d100 to generate these exact outcomes.
foreach ([[75,80],[1,150],[100,147]] as [$rank,$startFatigue]) {
    $db = $setupPrayer($prayer);
    $sheetKey = 'character:character-player';
    $beforeDraw = array_map(static fn(array $record): array => $record['payload'], $db->domains);
    $beforeDraw[$sheetKey]['fatigue']['current'] = $startFatigue;
    $afterDraw = $beforeDraw;
    $paid = applicationPrayerDrawFatigue($rank, $startFatigue, 0);
    $afterDraw[$sheetKey]['fatigue']['current'] += $paid;
    $afterDraw['activity']['actionTimers'][] = [...$timer,'restUseCount'=>1,'restRecharge'=>'long'];
    $afterDraw['activity']['playerActions'][] = ['id'=>'action-immediate-prayer','kind'=>'ability',
        'summary'=>$rank === 75 ? 'Prière · contrecoup' : 'Prière · effet immédiat'];
    appendApplicationAbilityCueEvent($afterDraw['activity'], applicationPrayerD100Cue($rank), 'scene-one', 'ground', 'token-player');
    $instant = combatUndoRecord($beforeDraw,$afterDraw,'ability.use',[
        'requestId'=>'instant-prayer-fixture','sceneId'=>'scene-one','sourceTokenId'=>'token-player','abilityId'=>$prayerId
    ],['prayerRank'=>$rank, 'prayerReleased'=>false]);
    $afterDraw['activity']['abilityCueEvents'] = []; // The GM has closed the parchment.
    if ($rank === 100) $afterDraw['activity']['actionTimers'] = []; // Reminder already removed by the GM.
    foreach ([['short','character-player'],['long','unit_token-monster'],['long','character-player']] as [$kind,$owner]) {
        $probe = new MemoryConnection($afterDraw);
        $result = runCommand($probe,'item.effects.rest',[...$rest,'kind'=>$kind,'unitIds'=>[$owner]],true,'account-gm');
        $expired = $kind === 'long' && $owner === 'character-player';
        $reversal = $undo($probe, $instant['actionIds'][0]);
        specialCheck($result->status === 200 && $reversal->status === ($expired ? 409 : 200)
            && $probe->payload($sheetKey)['fatigue']['current'] === $startFatigue + ($expired ? $paid : 0)
            && empty($probe->payload($sheetKey)['prayerCharges']),
            "Unstored prayer $rank can be undone only before the beneficiary's own long rest ($kind, $owner)");
    }
}

// A pending pre-update d75 has already consumed fatigue. It must still be
// possible to finish or decline it after updating, without reinterpreting it.
$prayer['description'] = "Un 1d75 brut défile sur un parchemin. Le MJ lit le nombre dans son tableau, arbitre les conséquences et choisit la manifestation visuelle Fantastique, Bon ou Mauvais. Le jet se fait sans statistique ni modificateur et le choix du visuel ne change pas le nombre.";
$db = $setupPrayer($prayer);
$legacy = normalizeOnlineAbilities([$prayer])[0];
$legacy['restRecharge'] = 'short';
$legacy['description']=$prayer['description'];
$player['display_name'] = 'Joueur fictif';
$records = $db->domains;
$pending = [];
$sheet = $db->payload('character:character-player');
$source = synchronizeOnlineCharacterToken($db->payload('token:scene-one:token-player'),$sheet);
$plan = onlinePrepareAbilityCasting($db,$legacy,$source,'scene-one',$db->payload('initiative:scene-one'),$db->payload('activity'));
$body = ['requestId'=>'legacy-prayer-'.randomToken(16),'sceneId'=>'scene-one','sourceTokenId'=>'token-player',
    'targetTokenId'=>'token-player','abilityId'=>$prayerId];
$raw = onlineRollEntry($player,onlineRollFormulaWithMode('1d75','normal'),$legacy['name'],$source['name']);
$legacyCast = ['visualD75'=>true,'success'=>null,'statId'=>'','statLabel'=>'','outcome'=>null,'roll'=>$raw];
$old = onlineDeferAbilityCasting($db,$records,$pending,'ability.use',$player,$body,false,$legacy,$source,$plan,
    $legacyCast,applicationAbilityRequestSignature('ability.use','scene-one',$body,false));
foreach ($pending as $key=>$change) $db->put($key,$change['payload']);
$choice = ['validationId'=>$old['validation']['id'],'requestId'=>'legacy-decision-'.randomToken(16),
    'decision'=>'approve','confirmed'=>true,'visualChoice'=>'good'];
specialCheck(specialUse($db,$prayerId,'token-player')->status === 409, 'An already paid legacy roll blocks another draw by that caster');
$snapshot = array_map(static fn(array $record): array => $record['payload'], $db->domains);
$decline = new MemoryConnection($snapshot);
$refund = runCommand($decline,'ability.resolve',[...$choice,'decision'=>'reject'],true);
specialCheck($refund->status === 200 && $refund->body['validationRejected'] && $decline->payload('character:character-player')['fatigue']['current'] == 0,
    'Refusing a pre-update pending d75 still refunds the old reservation');
$edited = new MemoryConnection($snapshot);
$sheet['abilities'][0]['fatigueCost'] = 7;
$edited->put('character:character-player',$sheet);
specialCheck(runCommand($edited,'ability.resolve',$choice,true)->status === 409, 'A real change of old casting rules still blocks approval');
$resolved = runCommand($db,'ability.resolve',$choice,true);
specialCheck($resolved->status === 200 && $resolved->body['cast']['roll'] === $raw && !isset($resolved->body['prayerRank'])
    && (float)$db->payload('character:character-player')['fatigue']['current'] === 5.0 && empty($db->payload('character:character-player')['prayerCharges'])
    && $resolved->body['cast']['completionCue']['visual']['text'] === 'Effet propre à la table'
    && $resolved->body['cast']['completionCue']['visual']['afterPrayerRollId'] === $old['cast']['completionCueEventId'],
    'An official description migration preserves the previous d75, its cost and its original visual without creating a stored result');

$historical = $prayer['outcomeMessages'];
$historical['entries']['success']['text'] = 'Magie sauvage';
$recovered = preserveApplicationAbilityRows([array_diff_key($prayer, array_flip(['manualD100', 'outcomeMessages']))],
    [[...$prayer, 'outcomeMessages' => $historical]])[0];
specialCheck(($recovered['visualD75'] ?? false) === true && $recovered['outcomeMessages'] === $historical, 'An editing client omitting the newer rules keeps the prayer and its configured messages');
$cue = applicationOutcomeCompletionCue(['outcomeMessages' => $historical], ['visualD75' => true, 'visualChoice' => 'good']);
specialCheck($cue['visual']['theme'] === 'prayer-serene' && $cue['visual']['durationMs'] === 7500, 'The historical visual gains its dedicated aura while keeping the configured time');
$db = $setupPrayer($prayer);
$source = $db->payload('token:scene-one:token-player');
$source['hidden'] = true;
$db->put('token:scene-one:token-player', $source);
$secret = runCommand($db, 'ability.use', ['requestId'=>'private-prayer-' . randomToken(16),
    'sceneId'=>'scene-one', 'sourceTokenId'=>'token-player', 'abilityId'=>$prayerId], true);
$privateEvent = $db->payload('activity')['abilityCueEvents'][0];
$fullState = domainsToApplicationState($db->domains, $db->revision);
specialCheck($secret->status === 200 && $secret->body['cast']['roll']['visibility'] === 'gm'
    && $privateEvent['visibility'] === 'gm' && publicPlayerState($fullState, $player, [])['abilityCueEvents'] === []
    && publicPlayerState($fullState, $player, [], true)['abilityCueEvents'] === [], 'A hidden GM prayer is not exposed to Player or Stream');

$v=applicationOutcomeMessages(['version'=>1,'entries'=>['success'=>['kind'=>'message','text'=>'<script>Texte libre</script>','theme'=>'neutral','durationMs'=>7000]]]);specialCheck($v['entries']['success']['durationMs']===7000,'Other skills may configure text and duration');
fwrite(STDOUT,json_encode(['ok'=>true,'checks'=>$specialChecks],JSON_UNESCAPED_UNICODE)."\n");
