<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-lifecycle.php';

$db = fixture();
$character = $db->payload('character:character-player');
$character['specialSuccessStock'] = 2;
$db->put('character:character-player', $character);
$result = runCommand($db, 'token.roll', ['requestId'=>'stream-joker-regression-01', 'sceneId'=>'scene-one',
    'layerId'=>'ground', 'tokenId'=>'token-player', 'kind'=>'joker']);
requireTactical($result->status === 200, 'The authoritative Joker command succeeds.');
$state = domainsToApplicationState(applicationDomainRecords($db), $db->revision);
$healthProjection = $state;
foreach ($healthProjection['map']['tokens'] as &$unit) {
    if ($unit['id'] === 'token-monster') { $unit['hp'] = 0; $unit['maxHp'] = '50'; }
    if ($unit['id'] === 'token-monster-two') { $unit['hp'] = 0; $unit['maxHp'] = 0; }
}
unset($unit);
foreach ([false, true] as $streamPov) {
    $healthView = publicPlayerState($healthProjection, ['id'=>'account-player'], [], $streamPov);
    $tokensById = array_column($healthView['map']['tokens'], null, 'id');
    $knockedOut = $tokensById['token-monster'];
    $decoration = $tokensById['token-monster-two'];
    requireTactical($knockedOut['hasHealth'] === true && $knockedOut['publicHealth'] === 'down'
        && $decoration['hasHealth'] === false && $decoration['publicHealth'] === 'down',
        'Player and Stream distinguish a knocked-out unit with a legacy string maximum from scenery with no health pool.');
    foreach ([$knockedOut, $decoration] as $projectedToken) {
        requireTactical(!array_key_exists('hp', $projectedToken) && !array_key_exists('maxHp', $projectedToken),
            'Health pool availability exposes no private health numbers.');
    }
}
$jokerId = $result->body['roll']['id'];
$views = [];
foreach ([false, true] as $streamPov) {
    $view = publicPlayerState($state, ['id'=>'account-player','display_name'=>'Joueur fictif'], [], $streamPov);
    $joker = array_values(array_filter($view['rolls'], static fn($roll)=>$roll['id'] === $jokerId))[0] ?? null;
    requireTactical($joker !== null && ($joker['outcome']['joker']??false) && ($joker['outcome']['effect']??false),
        'The persisted Joker survives the complete Player/Stream projection, including its animation.');
    requireTactical(!array_key_exists('sourceTokenId',$joker)
        && !array_key_exists('tokenId',$joker['mapEvent']??[])
        && !array_key_exists('sceneId',$joker['mapEvent']??[]),
        'A globally revealed Joker keeps no private token or scene identifiers.');
    $views[$streamPov?'stream':'player'] = $view;
}
$natural = ['id'=>'natural-special-55', 'formula'=>'1d100', 'total'=>55, 'visibility'=>'public',
    'createdAt'=>date(DATE_ATOM), 'outcome'=>['raw'=>55,'result'=>55,'code'=>'special-success','label'=>'RÉUSSITE SPÉCIALE','success'=>true,'effect'=>true],
    'mapEvent'=>['kind'=>'roll','sceneId'=>'scene-one','layerId'=>'ground','tokenId'=>'token-player']];
foreach ([false,true] as $streamPov) {
    $sample = $state; $sample['rolls'] = [$natural];
    $project = static fn($value)=>publicPlayerState($value,['id'=>'account-player','display_name'=>'Joueur fictif'],[],$streamPov);
    requireTactical(count($project($sample)['rolls'])===1, 'A visible natural 55 keeps its animation.');
    $sample['rolls'][0]['visibility']='gm';
    requireTactical($project($sample)['rolls']===[], 'A private natural 55 stays private.');
    $sample['rolls'][0]=$natural; $sample['rolls'][0]['mapEvent']['sceneId']='scene-two';
    requireTactical($project($sample)['rolls']===[], 'An ordinary event on another scene is absent.');
    $sample['rolls'][0]=$natural; $sample['rolls'][0]['mapEvent']['layerId']='upper';
    requireTactical($project($sample)['rolls']===[], 'An ordinary event on another floor is absent.');
    $sample['rolls'][0]=$natural; $sample['rolls'][0]['mapEvent']['tokenId']='private-unrendered-token';
    requireTactical($project($sample)['rolls']===[], 'An unseen ordinary actor is not revealed.');
    $sample['rolls'][0]=$natural; $sample['rollRevelations']=[['rollId'=>$natural['id'],'revealedAt'=>date(DATE_ATOM)]];
    requireTactical(count($project($sample)['rolls'])===1, 'An explicitly revealed natural 55 survives anonymization.');
    $sample['rolls'][0]['mapEvent']['sceneId']='scene-two';
    requireTactical($project($sample)['rolls']===[], 'Explicit revelation does not leak another scene.');
}

$attackFaceOutcome = classifyOnlineD100Outcome(35, 40, 0, -10);
$defenseFaceOutcome = classifyOnlineD100Outcome(70, 75, 0, -50);
$duelAttack = [
    'id'=>'duel-regression', 'status'=>'defended', 'resolvedAt'=>1796300000000,
    'hit'=>['outcome'=>$attackFaceOutcome], 'opposition'=>['outcome'=>$defenseFaceOutcome],
    'oppositionRoll'=>[
        'id'=>'duel-regression-defense', 'visibility'=>'public', 'revealed'=>true, 'rollerRole'=>'gm',
        'outcome'=>$defenseFaceOutcome, 'mapEvent'=>[
            'attackId'=>'duel-regression', 'kind'=>'roll', 'label'=>'Jet OPP', 'sceneId'=>'scene-one', 'layerId'=>'ground',
            'sourceTokenId'=>'token-monster', 'targetTokenId'=>'token-player', 'tokenId'=>'token-monster',
        ],
    ],
];
$duelRoll = onlineAttackRollBundle($duelAttack)['oppositionRoll'];
$expectedDuel = ['attackFace'=>35,'defenseFace'=>70,'result'=>'defended','resolvedAt'=>1796300000000,'attackResult'=>25,'defenseResult'=>20];
requireTactical($duelRoll['mapEvent']['duel']===$expectedDuel, 'The opposed duel keeps both raw faces and yields the adjusted 35 → 25 and 70 → 20.');
$publicDuel = onlineAttackResponseRollFields($duelAttack,false)['oppositionRoll'];
requireTactical($publicDuel['mapEvent']['duel']===$expectedDuel&&!array_key_exists('threshold',$publicDuel['outcome']),
    'The public command response includes the resolved duel without the threshold.');
foreach ([false,true] as $streamPov) {
    $duelState = $state;
    $duelState['rolls'] = [$duelRoll];
    $identity = ['id'=>'account-player','display_name'=>'Joueur fictif'];
    $visibleDuel = publicPlayerState($duelState,$identity,[],$streamPov)['rolls'][0]['mapEvent']['duel']??null;
    requireTactical($visibleDuel===$expectedDuel,'Player and Stream receive the same resolved dice values.');
    $duelState['rolls'][0] = [...$duelRoll,'visibility'=>'gm','revealed'=>false];
    requireTactical(publicPlayerState($duelState,$identity,[],$streamPov)['rolls']===[],'Unrevealed private dice keep both faces and results private.');
    $duelState['rolls'][0] = $duelRoll;
    foreach ($duelState['map']['tokens'] as &$unit) if ($unit['id'] === 'token-monster') $unit['hidden'] = true;
    unset($unit);
    requireTactical(!isset(publicPlayerState($duelState,$identity,[],$streamPov)['rolls'][0]['mapEvent']['duel']),
        'Hiding a unit removes the entire paired dice display in Player and Stream.');
}
$legacyDuel = array_diff_key($expectedDuel,['attackResult'=>true,'defenseResult'=>true]);
requireTactical(onlineNormalizeAttackDuel($legacyDuel)===$legacyDuel,'Earlier histories keep the same duel fields.');
requireTactical(onlineNormalizeAttackDuel([...$legacyDuel,'attackFace'=>1,'defenseFace'=>100,'attackResult'=>-99,'defenseResult'=>200])
    ===[...$legacyDuel,'attackFace'=>1,'defenseFace'=>100,'attackResult'=>-99,'defenseResult'=>200], 'Extreme permitted offsets are preserved.');
requireTactical(onlineNormalizeAttackDuel([...$legacyDuel,'attackResult'=>136,'defenseResult'=>'20','threshold'=>40])===$legacyDuel,
    'A string, an offset beyond one hundred, and an extraneous threshold are discarded.');
requireTactical(onlineNormalizeAttackDuel([...$legacyDuel,'attackFace'=>'Auto','defenseFace'=>'Joker','attackResult'=>1,'defenseResult'=>1])
    ===[...$legacyDuel,'attackFace'=>'Auto','defenseFace'=>'Joker'], 'Automatic hits and Jokers have no displayed numeric adjustment.');
requireTactical(onlineAppliedAttackD100Result(['raw'=>35,'result'=>25,'modifier'=>-10])===null
    && onlineAppliedAttackD100Result(['raw'=>35,'result'=>25,'resultCustomized'=>true,'resultModifierApplied'=>false])===null
    && onlineAppliedAttackD100Result(['raw'=>35,'result'=>35,'resultCustomized'=>true])===null
    && onlineAppliedAttackD100Result(['raw'=>35,'result'=>25,'resultCustomized'=>true])===25,
    'Only an applied or custom result with a different value can accompany the raw face.');

$batchDb = fixture();
$batchTable = $batchDb->payload('table');
$activity = $batchDb->payload('activity');
$first = [
    'id'=>'batch-first','label'=>'Agilité','characterName'=>'Premier jet de recette','formula'=>'1d100','total'=>26,'breakdown'=>'[26]',
    'visibility'=>'gm','revealed'=>false,'createdAt'=>gmdate('c'),'sourceTokenId'=>'unseen-actor','sourceSceneId'=>'scene-one',
    'outcome'=>classifyOnlineD100Outcome(26,35),'mapEvent'=>['kind'=>'roll','sceneId'=>'scene-one','layerId'=>'ground','tokenId'=>'unseen-actor',
        'targetName'=>'Cible privée', 'duel'=>[...$expectedDuel,'defenseFace'=>26,'defenseResult'=>26]]
];
$old = [...$first, 'id'=>'batch-old','characterName'=>'Déjà publié','revealed'=>true,'gmRevealed'=>true,'revealedAt'=>'2026-09-07T10:00:00+00:00'];
$activity['rolls'] = [
    $first, $old,
    [...$first,'id'=>'batch-second','characterName'=>'Deuxième jet de recette','visibility'=>'queued'],
    [...$first,'id'=>'batch-other-scene','mapEvent'=>[...$first['mapEvent'],'sceneId'=>'scene-private']],
    [...$first,'id'=>'batch-unapplied','mapEvent'=>[...$first['mapEvent'],'kind'=>'damage','applied'=>false]],
    [...array_diff_key($first,['mapEvent'=>true,'outcome'=>true]),'id'=>'batch-legacy-damage','label'=>'Dégâts anciens'],
    [...$first,'id'=>'batch-public','visibility'=>'public','revealed'=>true],
    [...$first,'id'=>'batch-manual','characterName'=>'Jet manuel conservé'],
];
$activity['rollRevelations']=[['rollId'=>'batch-old','sceneId'=>'scene-one','revealedAt'=>$old['revealedAt']]];
$batchDb->put('activity',$activity);
$batch=['sceneId'=>'scene-one','rollIds'=>['batch-second','batch-missing','batch-other-scene','batch-unapplied','batch-old','batch-first','batch-first','batch-legacy-damage','batch-public']];
$actor=['id'=>'account-gm','display_name'=>'MJ fictif','effective_mode'=>'gm','permanent_role'=>'gm'];
$records=applicationDomainRecords($batchDb);$pending=[];
$prepared=onlineGmRevealRoll($batchDb,$records,$pending,$batchTable,$actor,$batch);
requireTactical(str_contains($prepared['discordContent'],'**2 jets révélés**')
    && str_contains($prepared['discordContent'],'Premier jet de recette')
    && str_contains($prepared['discordContent'],'Deuxième jet de recette')
    && !str_contains($prepared['discordContent'],'Déjà publié')
    && !str_contains($prepared['discordContent'],'unseen-actor'),'One compact Discord payload contains only newly revealed projections.');
$beforeRevision=$batchDb->revision;
$post=runCommand($batchDb,'roll.reveal',$batch,true,'account-gm');
$rolls=$post->body['rolls']??[];
requireTactical($post->status===200 && $post->body['revision']===$beforeRevision+1 && !$post->body['deduplicated']
    && array_column($rolls,'id')===['batch-second','batch-old','batch-first'] && !isset($post->body['discordContent']),
    'The batch commits once, honors input order and skips ineligible IDs.');
requireTactical($rolls[1]['revealedAt']===$old['revealedAt'] && $rolls[0]['revealedAt']===$rolls[2]['revealedAt']
    && !isset($rolls[2]['sourceTokenId'])&&!isset($rolls[2]['mapEvent']['tokenId'])&&!isset($rolls[2]['outcome']['threshold']),
    'Previously revealed rows keep their timestamp and the response removes private source and threshold.');
requireTactical($rolls[2]['total']===26 && !array_key_exists('duel', $rolls[2]['mapEvent']) && !array_key_exists('targetName', $rolls[2]['mapEvent']),
    'Revealing one die of a private duel does not publish the companion result or target name.');
$history=$batchDb->payload('activity');
requireTactical(count($history['rollRevelations'])===3
    && count(array_filter($history['playerActions'],static fn($action)=>$action['kind']==='roll-reveal'))===1,
    'One grouped activity action accompanies the two newly revealed rolls.');
$after=$batchDb->domains;
$retry=runCommand($batchDb,'roll.reveal',$batch,true,'account-gm');
requireTactical($retry->status===200 && $retry->body['deduplicated'] && $retry->body['rolls']===$rolls
    && $retry->body['revision']===$post->body['revision'] && $batchDb->domains===$after && !isset($retry->body['discordPosted']),
    'An identical retry returns the accepted projections without persistence or Discord.');
$projection=domainsToApplicationState(applicationDomainRecords($batchDb),$batchDb->revision);
foreach([false,true] as $stream){
    $projected=publicPlayerState($projection,['id'=>'account-player','display_name'=>'Joueur fictif'],[],$stream);
    $projectedIds=array_column($projected['rolls'],'id');
    requireTactical(in_array('batch-first',$projectedIds,true)&&!in_array('batch-other-scene',$projectedIds,true)
        && !in_array('batch-unapplied',$projectedIds,true),'Player and Stream see only the authorized sanitized revelation.');
    $item = array_column($projected['rolls'], null, 'id')['batch-first'];
    requireTactical($item['total']===26 && !array_key_exists('duel',$item['mapEvent']) && !array_key_exists('targetName',$item['mapEvent']),
        'Player and Stream expose only the selected result of an explicitly revealed die.');
}
foreach([[],array_fill(0,101,'batch-first'),[12],[str_repeat('a',181)]] as $invalid){
    $rejected=runCommand($batchDb,'roll.reveal',[...$batch,'rollIds'=>$invalid],true,'account-gm');
    requireTactical($rejected->status===400&&$rejected->body['code']==='invalid_roll_reveal_batch','Reject invalid batch sizes and types before writing.');
}
$unauthorized=runCommand($batchDb,'roll.reveal',$batch);
requireTactical($unauthorized->status===403,'Only a permanent and effective GM can authorize a batch.');
foreach(['scene-obsolete',null] as $scene){
    $stale=runCommand($batchDb,'roll.reveal',[...$batch,'sceneId'=>$scene],true,'account-gm');
    requireTactical($stale->status===409&&$stale->body['code']==='roll_reveal_scene_changed','A stale or absent published scene never mutates a batch.');
}
$batchDb->put('table',[...$batchTable,'tacticalSync'=>['paused'=>true]]);
$batchDb->put('presentation:scene-one',['activeScene'=>['id'=>'scene-paused']]);
$paused=runCommand($batchDb,'roll.reveal',$batch,true,'account-gm');
requireTactical($paused->status===409&&$paused->body['code']==='roll_reveal_scene_changed','A paused presentation for another scene closes the batch.');
$batchDb->put('table',$batchTable);
$manual=runCommand($batchDb,'roll.reveal',['rollId'=>'batch-manual'],true,'account-gm');
requireTactical($manual->status===200 && $manual->body['roll']['id']==='batch-manual' && !isset($manual->body['rolls']),'The manual command keeps its legacy shape.');
$manualRetry=runCommand($batchDb,'roll.reveal',['rollId'=>'batch-manual'],true,'account-gm');
requireTactical($manualRetry->status===200&&$manualRetry->body['deduplicated']&&!isset($manualRetry->body['roll'])&&!isset($manualRetry->body['rolls']),'The manual replay keeps its legacy receipt.');
$empty=runCommand($batchDb,'roll.reveal',['rollIds'=>['batch-missing'],'sceneId'=>'scene-one'],true,'account-gm');
requireTactical($empty->status===200&&$empty->body['rolls']===[]&&$empty->body['deduplicated'],'A well-formed batch with no eligible row is acknowledged.');
$maximum=runCommand($batchDb,'roll.reveal',['rollIds'=>array_map(static fn($n)=>'absent-'.$n,range(1,100)),'sceneId'=>'scene-one'],true,'account-gm');
requireTactical($maximum->status===200 && $maximum->body['rolls']===[],'The journal limit of 100 distinct references is accepted.');
$rich=onlineDiscordRevealedRollsContent(array_fill(0,100,[...$first,'characterName'=>'A'.str_repeat('É',90)]));
requireTactical(strlen($rich)<=1900 && preg_match('//u',$rich)===1 && str_contains($rich,'**100 jets révélés**')
    && str_contains($rich,'autre(s) jet(s) dans le journal'),'A capped Discord message remains valid UTF-8 and accounts for omitted lines.');

foreach ([
    ['roll.reveal',['rollIds'=>['r']],[],false],
    ['token.attack.area.oppose',[],[],false],
    ['token.attack.area.resolve',[],[],false],
    ['token.attack.resolve',['attackIds'=>['a','b']],[],false],
    ['token.attack',[],['areaAttacks'=>[[],[]]],false],
    ['ability.complex',[],[],true],
    ['token.attack.oppose',[],[],true],
] as $grouped) {
    requireTactical(onlineGroupedDiceDiscord(...$grouped),'Grouped public results may announce after responding.');
}
foreach ([
    ['roll.reveal',['rollId'=>'r'],[],false],
    ['token.roll',[],[],false],
    ['token.attack.resolve',['attackId'=>'a'],[],false],
    ['token.attack.oppose',[],[],false],
    ['token.attack',[],['areaAttacks'=>[[],['areaAnchorOnly'=>true]]],false],
] as $manual) {
    requireTactical(!onlineGroupedDiceDiscord(...$manual),'Manual results preserve synchronous Discord feedback.');
}

echo json_encode(['ok'=>true,'checks'=>$GLOBALS['checks'],'views'=>$views], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), "\n";
