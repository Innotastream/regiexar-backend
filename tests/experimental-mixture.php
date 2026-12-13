<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__.'/tactical-lifecycle.php';
$checks = 0;

const MIXTURE_TEST_MANIA = 'character-amxWfdDZFvFZjLzT';
function requireGmIdentity(PDO $connection): array
{
    $identity = $GLOBALS['testIdentity'];
    if (($identity['effective_mode'] ?? '') !== 'gm') sendError(403, 'MJ requis');
    return $identity;
}

function mixtureNativePatch(MemoryConnection $db, array $changes): TestResponse
{
    $GLOBALS['testIdentity'] = ['id'=>'account-gm','display_name'=>'MJ','effective_mode'=>'gm','permanent_role'=>'gm'];
    $prepared = [];
    foreach ($changes as $key=>$patch) {
        $prepared[] = ['key'=>$key,'operation'=>'upsert','expectedRevision'=>$db->domains[$key]['revision'],
            'payload'=>[...$db->payload($key),...$patch]];
    }
    $GLOBALS['testBody'] = ['stateSchemaVersion'=>XAR_SESSION_SCHEMA_VERSION,'domainSchemaVersion'=>XAR_DOMAIN_SCHEMA_VERSION,'changes'=>$prepared];
    try { patchApplicationDomains($db); } catch (TestResponse $reply) { return $reply; }
    throw new RuntimeException('No domain response');
}

function mixtureFixture(int $mana = 60): MemoryConnection
{
    $db = fixture();
    $sheet = $db->payload('character:character-player');
    $sheet['id'] = MIXTURE_TEST_MANIA;
    $sheet['name'] = 'Mania';
    $sheet['fatigue'] = ['current'=>0,'max'=>150];
    $sheet['resources']['mana'] = $mana;
    $sheet['resources']['maxMana'] = 60;
    $sheet['abilities'] = [['id'=>XAR_EXPERIMENTAL_MIXTURE_ID,'name'=>'Mixture expérimentale','effect'=>'movement','formula'=>'0'],
        ['id'=>'mixture-test-healing','name'=>'Soin magique','effect'=>'healing','formula'=>'12','healingFormula'=>'12','manaCost'=>3,'rangeCells'=>8]];
    $db->put('character:'.MIXTURE_TEST_MANIA, $sheet);
    $db->put('roster', ['characterOrder'=>[MIXTURE_TEST_MANIA,'character-gohachu'],'players'=>[]]);
    $source = [...$db->payload('token:scene-one:token-player'),'characterId'=>MIXTURE_TEST_MANIA];
    $db->put('token:scene-one:token-player', synchronizeOnlineCharacterToken($source, $sheet));
    $gohachu = [...$sheet,'id'=>'character-gohachu','name'=>'Gohachu','ownerPlayerId'=>'account-ally','abilities'=>[]];
    $db->put('character:character-gohachu', $gohachu);
    $ally = synchronizeOnlineCharacterToken(['id'=>'token-gohachu','characterId'=>'character-gohachu','x'=>24,'y'=>48,'layerId'=>'ground'], $gohachu);
    $db->put('token:scene-one:token-gohachu', $ally);
    $tokens = $db->payload('token-index:scene-one');
    $tokens['order'][] = $ally['id'];
    $db->put('token-index:scene-one', $tokens);
    $db->put('initiative:scene-one', ['active'=>false,'round'=>1,'turnSerial'=>0,'order'=>[],'currentIndex'=>0]);
    $capsule = ['id'=>XAR_EXPERIMENTAL_MIXTURE_CAPSULE,'kind'=>'object','name'=>'Capsule de réactif'];
    $potion = ['id'=>'mixture-test-potion','kind'=>'potion','name'=>'Potion de test','potion'=>['hp'=>12,'mana'=>0,'fatigue'=>0]];
    $items = normalizeItemStore(['version'=>1,'templates'=>[$capsule,$potion],'instances'=>[
        ['id'=>'capsule-one','templateId'=>$capsule['id'],'revision'=>1,'location'=>['kind'=>'inventory','characterId'=>MIXTURE_TEST_MANIA]],
        ['id'=>'potion-one','templateId'=>$potion['id'],'revision'=>1,'location'=>['kind'=>'inventory','characterId'=>MIXTURE_TEST_MANIA]],
        ['id'=>'potion-spare','templateId'=>$potion['id'],'revision'=>1,'location'=>['kind'=>'inventory','characterId'=>MIXTURE_TEST_MANIA]],
    ]]);
    $db->put('items', $items);
    return $db;
}

function mixtureCommand(MemoryConnection $db, array $extra, bool $gm = false, string $account = 'account-player'): TestResponse
{
    return runCommand($db,'ability.mixture',['requestId'=>'mixture-test-'.randomToken(20),'sceneId'=>'scene-one','layerId'=>'ground',
        'sourceTokenId'=>'token-player','abilityId'=>XAR_EXPERIMENTAL_MIXTURE_ID,...$extra],$gm,$account);
}

$legacyClient = mixtureFixture();
$legacyBefore = [$legacyClient->domains, $legacyClient->revision];
$_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = '4.4.5';
$legacyAttempt = mixtureCommand($legacyClient, ['action'=>'prepare','polarity'=>'positive','potionItemId'=>'potion-one']);
requireTactical($legacyAttempt->status === 409 && $legacyAttempt->body['code'] === 'experimental_mixture_client_update'
    && [$legacyClient->domains, $legacyClient->revision] === $legacyBefore, 'The old client cannot spend mana or components on Mixture.');
$legacyGeneric = runCommand($legacyClient,'ability.use',['requestId'=>'mixture-old-client-generic','sceneId'=>'scene-one',
    'sourceTokenId'=>'token-player','abilityId'=>XAR_EXPERIMENTAL_MIXTURE_ID]);
requireTactical($legacyGeneric->status === 409 && $legacyGeneric->body['code'] === 'experimental_mixture_client_update'
    && [$legacyClient->domains, $legacyClient->revision] === $legacyBefore, 'The legacy ability button returns the Store instruction, without writes.');
unset($_SERVER['HTTP_X_XAR_CLIENT_VERSION']);

function mixtureSeedPending(MemoryConnection $db, string $outcome, string $accountId = 'account-player', bool $legacy = false): string
{
    // The application has already drawn a uniform outcome. Exercise every
    // resolution deterministically without retrying or making randomness flaky.
    $token = $db->payload('token:scene-one:token-player');
    $charge = ['id'=>'mixture-'.randomToken(16),'accountId'=>$accountId,'outcomeId'=>$outcome,'potionLabel'=>'Potion de test'];
    if ($legacy) $token['experimentalMixture'] = $charge;
    else $token['experimentalMixtureCharges'][] = $charge;
    $db->put('token:scene-one:token-player', $token);
    return $charge['id'];
}

$mixtureDefaults = json_decode(file_get_contents(__DIR__.'/../api/v1/active-ability-defaults.json'),true,512,JSON_THROW_ON_ERROR)[MIXTURE_TEST_MANIA];
$mixtureDefinition = $mixtureDefaults['abilities'][0];
requireTactical(count($mixtureDefaults['previousDescriptions'])===6
    && str_contains($mixtureDefinition['description'],'Aveugle tous les camps')
    && str_contains($mixtureDefinition['description'],'Purge poisons et saignements dans la zone, tous camps')
    && str_contains($mixtureDefinition['description'],'fin du prochain tour de Mania')
    && str_contains($mixtureDefinition['description'],'effets négatifs et les bloque 5 tours')
    && str_contains($mixtureDefinition['description'],'Son aura la suit (rayon 3 cases)'),
    'The official description lists both serum durations and the three-cell irradiation radius');
foreach ($mixtureDefaults['previousDescriptions'] as $formerMixtureDescription) {
    $previousSheet = ['id'=>MIXTURE_TEST_MANIA,'activeAbilityDefaults'=>[$mixtureDefaults['revision']],
        'abilities'=>[[...$mixtureDefinition,'description'=>$formerMixtureDescription]]];
    requireTactical(applicationActiveAbilityDefaults($previousSheet)['abilities'][0]['description'] === $mixtureDefinition['description'],
        'Each previous official text migrates to the current serum durations and irradiation radius');
}
$previousSheet['abilities'][0]['description'] = 'Note de campagne personnalisée';
requireTactical(applicationActiveAbilityDefaults($previousSheet)['abilities'][0]['description'] === 'Note de campagne personnalisée',
    'The area update preserves campaign descriptions');

$db = mixtureFixture();
$recipe = ['action'=>'prepare','polarity'=>'positive','potionItemId'=>'potion-one','requestId'=>'mixture-prepare-receipt'];
$hidden = mixtureFixture();
$secret = $hidden->payload('token:scene-one:token-monster');
$hidden->put('token:scene-one:token-monster', [...$secret, 'hidden'=>true]);
$secretCharge = mixtureSeedPending($hidden, 'corrosive-catalyst');
$secretAim = ['action'=>'resolve','mixtureId'=>$secretCharge,'targetTokenId'=>$secret['id']];
$playerAim = mixtureCommand($hidden, $secretAim);
requireTactical($playerAim->status === 409 && count($hidden->payload('token:scene-one:token-player')['experimentalMixtureCharges']) === 1,
    'Players cannot select a hidden target and retain the charge');
$gmAim = mixtureCommand($hidden, $secretAim, true, 'account-gm');
requireTactical($gmAim->status === 409 && count($hidden->payload('token:scene-one:token-player')['experimentalMixtureCharges']) === 1,
    'Normal GM targeting also rejects a hidden enemy and preserves the stored charge: '.json_encode($gmAim->body, JSON_UNESCAPED_UNICODE));
requireTactical(empty($hidden->payload('activity')['abilityCueEvents']), 'A rejected Acid target does not play an impact');

$hiddenArea = mixtureFixture();
$hiddenArea->put('token:scene-one:token-monster', [...$secret, 'hidden'=>true]);
$areaCharge = mixtureSeedPending($hiddenArea, 'caustic-reaction');
$areaAim = mixtureCommand($hiddenArea, ['action'=>'resolve','mixtureId'=>$areaCharge,'targetPoint'=>['x'=>$secret['x'],'y'=>$secret['y']]], true, 'account-gm');
requireTactical($areaAim->status === 200 && !in_array('Aveuglé',$hiddenArea->payload('token:scene-one:token-monster')['conditions'] ?? [],true),
    'Normal GM area targeting uses the caster sight for the hidden enemy');

foreach ([false,true] as $gm) {
    $wallTest=mixtureFixture();
    $account=$gm?'account-gm':'account-player';
    $map=$wallTest->payload('map:scene-one');
    $walls=str_repeat("\0",32768);
    for($row=0;$row<512;$row++) applicationSetMaskBit($walls,$row*512+128,true);
    $wallTest->put('map:scene-one',[...$map,'vision'=>['enabled'=>true,'shared'=>true,'distance'=>12],
        'walls'=>['version'=>1,'width'=>512,'height'=>512,'mask'=>rtrim(strtr(base64_encode($walls),'+/','-_'),'=')]]);
    $behind=$wallTest->payload('token:scene-one:token-monster');
    $visibleAlly=$wallTest->payload('token:scene-one:token-gohachu');
    $wallTest->put('token:scene-one:token-monster',[...$behind,'x'=>26,'y'=>50]);
    $wallTest->put('token:scene-one:token-gohachu',[...$visibleAlly,'x'=>22,'y'=>50]);
    $fire=mixtureSeedPending($wallTest,'alchemical-blast');
    $before=$wallTest->domains;
    $hiddenPoint=mixtureCommand($wallTest,['action'=>'resolve','mixtureId'=>$fire,'targetPoint'=>['x'=>26,'y'=>50]],$gm,$account);
    requireTactical($hiddenPoint->status===409&&($hiddenPoint->body['code']??'')==='experimental_mixture_aim_invalid'
        &&$wallTest->domains===$before,'The same hidden centre is refused and the charge retained in both views: '.json_encode($hiddenPoint->body));

    $lightning=mixtureSeedPending($wallTest,'caustic-reaction');
    $aim=['targetPoint'=>['x'=>22,'y'=>50]];
    $applied=mixtureCommand($wallTest,['action'=>'resolve','mixtureId'=>$lightning,...$aim],$gm,$account);
    requireTactical($applied->status===200
        && in_array('Aveuglé',$wallTest->payload('token:scene-one:token-gohachu')['conditions']??[],true)
        && !in_array('Aveuglé',$wallTest->payload('token:scene-one:token-monster')['conditions']??[],true),
        'A visible centre keeps the visible ally but excludes the enemy behind the wall for both callers');

    $priorHp=$wallTest->payload('token:scene-one:token-monster')['hp'];
    $field=mixtureCommand($wallTest,['action'=>'resolve','mixtureId'=>$fire,...$aim],$gm,$account);
    requireTactical($field->status===200&&isset($field->body['fieldId'])
        &&$wallTest->payload('token:scene-one:token-monster')['hp']<$priorHp,
        'The persistent fire still affects its physical occupants after placing it at the visible centre');
}

$paused = mixtureFixture();
$paused->put('table', [...$paused->payload('table'),'tacticalSync'=>['paused'=>true]]);
$privateCaster=$paused->payload('token:scene-one:token-player');
$paused->put('token:scene-one:token-player',[...$privateCaster,'hidden'=>true]);
$lockedCharge = mixtureSeedPending($paused, 'corrosive-catalyst');
$lockedAim = ['action'=>'resolve','mixtureId'=>$lockedCharge,'targetTokenId'=>$secret['id']];
requireTactical(mixtureCommand($paused, $recipe)->status === 423 && mixtureCommand($paused, $lockedAim)->status === 423,
    'Players cannot prepare or resolve a Mixture while the table is locked');
$gmPaused = mixtureCommand($paused, $lockedAim, true, 'account-gm');
$secretRolls=$paused->payload('activity')['rolls'];
requireTactical($gmPaused->status === 200 && $gmPaused->body['damage'] > 0
     && ($secretRolls[array_key_last($secretRolls)]['visibility'] ?? '') === 'gm',
    'The GM can resolve a Mixture from a hidden caster during preparation and the journal stays private');
$privateAcid = $paused->payload('activity')['abilityCueEvents'][0] ?? [];
requireTactical(($privateAcid['id'] ?? '') === 'mixture-impact-'.$lockedCharge && ($privateAcid['visibility'] ?? '') === 'gm',
    'Acid from a hidden caster plays only for the GM');
requireTactical(mixtureCommand($paused, $recipe, true, 'account-gm')->status === 200
    && $paused->payload('character:'.MIXTURE_TEST_MANIA)['resources']['mana'] === 30,
    'The GM can prepare a Mixture during secret preparation');
requireTactical($paused->payload('activity')['abilityCueEvents'][0]['visibility'] === 'gm',
    'The cinematic stays in the GM view when prepared during a pause');
$rangedFire = mixtureFixture();
$map = $rangedFire->payload('map:scene-one');
$casterKey = 'token:scene-one:token-player';
$caster = $rangedFire->payload($casterKey);
$maxX = $caster['x'] + (8*$map['gridSize']+($caster['size'] ?? 40)/2)*100/$map['naturalWidth'];
$fireCharge = mixtureSeedPending($rangedFire, 'alchemical-blast');
$request = ['action'=>'resolve','mixtureId'=>$fireCharge];
$outOfRange = mixtureCommand($rangedFire, [...$request,'targetPoint'=>['x'=>$maxX+.01,'y'=>$caster['y']]]);
requireTactical($outOfRange->status === 409 && ($outOfRange->body['code'] ?? '') === 'experimental_mixture_aim_invalid'
    && empty($rangedFire->payload('activity')['abilityCueEvents']) && empty($rangedFire->payload('devices')['spellFields'])
    && count($rangedFire->payload($casterKey)['experimentalMixtureCharges'] ?? []) === 1,
    'A throw beyond eight cells produces neither fire nor impact and preserves the charge');
$rangedFire->put($casterKey,[...$rangedFire->payload($casterKey),'hidden'=>true]);
$rangeAim = ['x'=>$maxX,'y'=>$caster['y']];
$atLimit = mixtureCommand($rangedFire,[...$request,'targetPoint'=>$rangeAim],true,'account-gm');
$field = $rangedFire->payload('devices')['spellFields'][0] ?? [];
$cue = $rangedFire->payload('activity')['abilityCueEvents'][0] ?? [];
requireTactical($atLimit->status === 200 && ($cue['visibility'] ?? '') === 'gm' && ($field['x'] ?? null) === $maxX
    && ($cue['completionCue']['spell']['fieldId'] ?? '') === $field['id'],
    'A throw at the exact limit works and its private cue uses the real field ID: '.json_encode($atLimit->body));
$rangedFireSnapshot = domainsToApplicationState($rangedFire->domains, $rangedFire->revision);
foreach ([false, true] as $stream) {
    $view = publicPlayerState($rangedFireSnapshot, ['id'=>'account-ally','display_name'=>'Joueur'], [], $stream);
    requireTactical($view['abilityCueEvents'] === [] && array_column($view['devices']['spellFields'],'id') === [$field['id']]
        && !isset($view['devices']['spellFields'][0]['castId']), 'Player and Stream still see the fire field when the flask throw is private');
}

$strictFlaskRange = mixtureFixture();
$rangeSource = $strictFlaskRange->payload($casterKey);
$rangeTargetKey = 'token:scene-one:token-monster';
$rangeTarget = $strictFlaskRange->payload($rangeTargetKey);
$flaskLimitX = $rangeSource['x'] + (8*$map['gridSize']+(($rangeSource['size'] ?? 40)+($rangeTarget['size'] ?? 40))/2)*100/$map['naturalWidth'];
$rangeTarget = [...$rangeTarget,'x'=>$flaskLimitX+.01,'y'=>$rangeSource['y'],'conditions'=>['Cible'],'hp'=>200,'maxHp'=>200];
$strictFlaskRange->put($rangeTargetKey,$rangeTarget);
$strictFlaskCharge = mixtureSeedPending($strictFlaskRange,'corrosive-catalyst');
$strictFlaskAim = ['action'=>'resolve','mixtureId'=>$strictFlaskCharge,'targetTokenId'=>$rangeTarget['id']];
$beforeStrictFlask = $strictFlaskRange->domains;
$distantFlask = mixtureCommand($strictFlaskRange,$strictFlaskAim);
requireTactical($distantFlask->status === 409 && ($distantFlask->body['code'] ?? '') === 'experimental_mixture_aim_invalid'
    && $strictFlaskRange->domains === $beforeStrictFlask,
    'The Cible condition cannot bypass the eight-cell range for a targeted Mixture flask: '.json_encode($distantFlask->body));
$strictFlaskRange->put($rangeTargetKey,[...$rangeTarget,'x'=>$flaskLimitX]);
$inRangeFlask = mixtureCommand($strictFlaskRange,$strictFlaskAim);
requireTactical($inRangeFlask->status === 200
    && empty($strictFlaskRange->payload($casterKey)['experimentalMixtureCharges']),
    'A targeted Mixture flask reaches and spends its charge at exactly eight cells');
$flaskAction = $strictFlaskRange->payload('activity')['combatActions'][0];
$flaskRefund = runCommand($strictFlaskRange,'action.undo',[
    'requestId'=>'mixture-acid-target-undo','actionId'=>$flaskAction['actionIds'][0],'scope'=>'target-damage','tokenId'=>$rangeTarget['id'],
],true,'account-gm');
requireTactical($flaskRefund->status === 200
    && (int) $strictFlaskRange->payload($rangeTargetKey)['hp'] === 200
    && empty($strictFlaskRange->payload($casterKey)['experimentalMixtureCharges']),
    'The GM can refund molecular acid damage without restoring a spent charge: '.json_encode($flaskRefund->body));

$koFlask = mixtureFixture();
$koCasterSheet = 'character:'.MIXTURE_TEST_MANIA;
$koFlask->put($koCasterSheet,[...$koFlask->payload($koCasterSheet),'friendlyFire'=>true]);
$koAllyKey = 'character:character-gohachu';
$koAlly = $koFlask->payload($koAllyKey);
$koFlask->put($koAllyKey,[...$koAlly,'resources'=>[...$koAlly['resources'],'hp'=>0,'maxHp'=>1000]]);
$koCharge = mixtureSeedPending($koFlask,'corrosive-catalyst');
$koCast = mixtureCommand($koFlask,['action'=>'resolve','mixtureId'=>$koCharge,'targetTokenId'=>'token-gohachu']);
$acidHp = $koFlask->payload($koAllyKey)['resources']['hp'];
requireTactical($koCast->status === 200 && $acidHp < 0 && $acidHp >= -250
    && in_array(XAR_MIXTURE_ACID_ID,array_column($koFlask->payload('activity')['attackEnhancements'],'abilityId'),true),
    'Acid damages and applies its modifier to a controlled KO who remains alive after impact: '.json_encode([$koCast->body,$acidHp]));

$privateRestoration = mixtureFixture();
$casterKey = 'token:scene-one:token-player';
$privateRestoration->put($casterKey, [...$privateRestoration->payload($casterKey),'hidden'=>true]);
$restorationCharge = mixtureSeedPending($privateRestoration, 'restoration-field');
$hiddenHeal = mixtureCommand($privateRestoration, [
    'action'=>'resolve','mixtureId'=>$restorationCharge,'targetPoint'=>['x'=>25,'y'=>50],
],true,'account-gm');
$hiddenCue = $privateRestoration->payload('activity')['abilityCueEvents'][0] ?? [];
requireTactical($hiddenHeal->status === 200 && ($hiddenCue['id'] ?? '') === 'mixture-impact-'.$restorationCharge
    && ($hiddenCue['visibility'] ?? '') === 'gm' && $hiddenCue['completionCue']['spell']['fieldId'] === $hiddenHeal->body['fieldId'],
    'A GM can throw the restorative flask from a hidden token and retain a private impact');
$restorationSnapshot = domainsToApplicationState($privateRestoration->domains, $privateRestoration->revision);
foreach ([false, true] as $stream) {
    $view = publicPlayerState($restorationSnapshot, ['id'=>'account-ally','display_name'=>'Joueur'], [], $stream);
    requireTactical($view['abilityCueEvents'] === [] && array_column($view['devices']['spellFields'],'id') === [$hiddenHeal->body['fieldId']],
        'Player and Stream still see the restorative field when the flask cue is hidden');
}

$pausedImpact = mixtureFixture();
$pausedImpact->put('table', [...$pausedImpact->payload('table'),'tacticalSync'=>['paused'=>true]]);
$pausedImpact->put('token:scene-one:token-player',[...$pausedImpact->payload('token:scene-one:token-player'),'hidden'=>true]);
$privateVital = mixtureSeedPending($pausedImpact, 'vital-concentrate');
$privateVitalResult = mixtureCommand($pausedImpact, ['action'=>'resolve','mixtureId'=>$privateVital,'targetPoint'=>['x'=>26,'y'=>50]], true, 'account-gm');
$privateVitalCues = array_column($pausedImpact->payload('activity')['abilityCueEvents'], null, 'id');
requireTactical($privateVitalResult->status === 200 && ($privateVitalCues['mixture-impact-'.$privateVital]['visibility'] ?? '') === 'gm',
    'The impact of a vital concentrate spent from a hidden caster stays private during a pause');

foreach ([false, true] as $private) {
    $emptyArea = mixtureFixture();
    $emptyArea->put('token-index:scene-one', ['order'=>['token-player']]);
    if ($private) {
        $emptyArea->put('table', [...$emptyArea->payload('table'),'tacticalSync'=>['paused'=>true]]);
        $emptyArea->put('token:scene-one:token-player',[...$emptyArea->payload('token:scene-one:token-player'),'hidden'=>true]);
    }
    $lightning = mixtureSeedPending($emptyArea, 'caustic-reaction');
    $aim = ['x'=>35,'y'=>50];
    $result = mixtureCommand($emptyArea, ['action'=>'resolve','mixtureId'=>$lightning,'targetPoint'=>$aim], $private,
        $private ? 'account-gm' : 'account-player');
    $cues = array_column($emptyArea->payload('activity')['abilityCueEvents'] ?? [], null, 'id');
    $impact = $cues['mixture-impact-'.$lightning] ?? [];
    requireTactical($result->status === 200 && count($cues) === 1
        && ($impact['visibility'] ?? '') === ($private ? 'gm' : 'public')
        && ($impact['completionCue']['spell']['targetPoint'] ?? []) === $aim
        && empty($emptyArea->payload('devices')['timedConditions']) && empty($emptyArea->payload('activity')['attackEnhancements']),
        'Spending Foudre on an empty area still plays once and the source sets visibility: '.json_encode($result->body));
    if ($private) {
        $snapshot = domainsToApplicationState($emptyArea->domains, $emptyArea->revision);
        foreach ([false, true] as $stream) {
            $view = publicPlayerState($snapshot, ['id'=>'account-player','display_name'=>'Joueur'], [], $stream);
            requireTactical($view['abilityCueEvents'] === [], 'The private impact is not sent to Player or Stream');
        }
    }
}

$blindAttack = mixtureFixture();
$blindCharge = mixtureSeedPending($blindAttack, 'caustic-reaction');
$blinded = mixtureCommand($blindAttack, ['action'=>'resolve','mixtureId'=>$blindCharge,'targetPoint'=>['x'=>25,'y'=>50]]);
requireTactical($blinded->status === 200, 'Foudre creates the normal blindness status in this combat test');
$sheetKey = 'character:'.MIXTURE_TEST_MANIA;
$sheet = $blindAttack->payload($sheetKey);
$sheet['hitThreshold'] = 80;
$sheet['weaponText'] = '1d6';
$sheet['weaponAttacks'] = [['id'=>'weapon-1','formula'=>'1d6','damageType'=>'physical']];
$blindAttack->put($sheetKey, $sheet);
$basic = ['sceneId'=>'scene-one','layerId'=>'ground','attackKind'=>'weapon','opposed'=>false];
foreach ([
    [false,'account-player','token-player','token-gohachu','weapon-1','character-stat-force',50],
    [true,'account-gm','token-monster','token-monster-two','monster-claw','monster-force',70],
] as [$gm,$account,$source,$target,$weapon,$stat,$base]) {
    $attack = runCommand($blindAttack, 'token.attack', [...$basic,'sourceTokenId'=>$source,'targetTokenId'=>$target,
        'attackId'=>$weapon,'statId'=>$stat,'requestId'=>'blind-regular-attack-'.$source], $gm, $account);
    $outcome = $attack->body['attack']['hit']['outcome'] ?? [];
    requireTactical($attack->status === 200 && ($outcome['baseThreshold'] ?? null) === $base
        && ($outcome['threshold'] ?? null) === $base - 25 && ($outcome['resultModifier'] ?? null) === 25,
        'The standard Aveuglé status applies both attack modifiers for the player and creature: '.json_encode($attack->body));
}
$rollRequest = ['sceneId'=>'scene-one','layerId'=>'ground','tokenId'=>'token-player'];
$plain = runCommand($blindAttack, 'token.roll', [...$rollRequest,'kind'=>'stat','statId'=>'character-stat-force','requestId'=>'blind-normal-stat-01']);
$manual = runCommand($blindAttack, 'token.roll', [...$rollRequest,'kind'=>'hit','requestId'=>'blind-manual-attack-01']);
requireTactical($plain->status === 200 && ($plain->body['roll']['outcome']['modifier'] ?? null) === 0
    && ($plain->body['roll']['outcome']['resultModifier'] ?? 0) === 0
    && $manual->status === 200 && ($manual->body['roll']['outcome']['threshold'] ?? null) === 55
    && ($manual->body['roll']['outcome']['resultModifier'] ?? null) === 25,
    'A simple Force check stays unchanged while the explicit Touché roll carries both modifiers');
$blindPenalty = applicationBlindAttackPenalty(['conditions'=>['Aveuglé','blinded','Aveuglée']]);
$attackOutcome = classifyOnlineD100Outcome(27, 80, -$blindPenalty, $blindPenalty);
$defenseOutcome = classifyOnlineD100Outcome(45, 80);
$critical = classifyOnlineD100Outcome(11, 80, -$blindPenalty, $blindPenalty);
requireTactical($attackOutcome['result'] === 52 && onlineDefenderWinsOpposition($attackOutcome, $defenseOutcome)
    && $critical['code'] === 'critical-success' && $critical['result'] === 11
    && applicationBlindAttackPenalty(['condition'=>'Aveuglé']) === 25
    && applicationBlindAttackPenalty(['conditions'=>[],'condition'=>'Aveuglé']) === 0,
    'Opposition uses the adjusted score, natural criticals stay natural, and aliases count as one status');
$chainDice = [27, 48];
$chainStep = ['id'=>'blind-chain','title'=>'Série','statId'=>'character-stat-force','count'=>2,'penaltyPerSuccess'=>10,
    'criticalSuccessCompletesChain'=>true,'stopOnFailure'=>true];
$chainState = ['rolls'=>[]];
$chainExecution = ['workflow'=>['steps'=>[$chainStep]],'currentStepIndex'=>0,'events'=>[]];
$chainCaster = ['id'=>'token-player','conditions'=>['Aveuglé'],'stats'=>[['id'=>'character-stat-force','value'=>80]]];
applicationComplexAbilityPrepareChainBatch($chainExecution, $chainStep, $chainState, $chainCaster, 'account-player', 'Mania',
    static function (string $formula) use (&$chainDice): array {
        $raw = array_shift($chainDice);
        return ['formula'=>$formula,'rawD100'=>$raw,'total'=>$raw + 25];
    }, 'normal', 0);
$firstGate = $chainState['rolls'][0];
$secondGate = $chainState['rolls'][1];
requireTactical($firstGate['threshold'] === 55 && $firstGate['total'] === 52
    && applicationComplexAbilityGateRoll($firstGate)['rawD100'] === 27
    && $secondGate['threshold'] === 45 && $secondGate['success'] === false && $chainState['queuedAttackCount'] === 1,
    'A blind attack chain applies both modifiers to each raw gate and retains the true die when consumed');
for ($turn = 1; $turn <= 2; $turn++) {
    $advance = runCommand($blindAttack, 'mechanics.command', ['sceneId'=>'scene-one','command'=>'scene.advance',
        'arguments'=>['requestId'=>'blind-off-turn-expires-'.$turn]], true);
    requireTactical($advance->status === 200, 'A free turn advances the actual blindness clock');
}
$clear = runCommand($blindAttack, 'token.roll', [...$rollRequest,'kind'=>'hit','requestId'=>'blind-manual-attack-clear']);
requireTactical($clear->status === 200 && ($clear->body['roll']['outcome']['threshold'] ?? null) === 80
    && ($clear->body['roll']['outcome']['resultModifier'] ?? 0) === 0, 'Expiring blindness clears both attack modifiers');

$blindArea = mixtureFixture();
$areaSheet = $blindArea->payload($sheetKey);
$areaSheet['conditions'] = ['Aveuglé'];
$areaSheet['abilities'][] = ['id'=>'blind-area-fixture','name'=>'Explosion de test','effect'=>'damage','formula'=>'2','damageType'=>'ignore',
    'castingStatId'=>'character-stat-force','damageTargeting'=>['mode'=>'area','origin'=>'caster','radiusCells'=>4,
        'affectCaster'=>false,'affectAllies'=>true,'affectEnemies'=>true]];
$blindArea->put($sheetKey, $areaSheet);
$prepared = runCommand($blindArea, 'token.attack', ['sceneId'=>'scene-one','sourceTokenId'=>'token-player',
    'targetTokenId'=>'token-player','attackKind'=>'ability','attackId'=>'blind-area-fixture','statId'=>'character-stat-force',
    'opposed'=>false,'requestId'=>'blind-area-prepare']);
$pendingArea = $blindArea->payload('activity')['pendingAttacks'][0] ?? [];
$preparedHit = $pendingArea['areaGate']['preparedHit'] ?? [];
requireTactical($prepared->status === 200 && ($preparedHit['blindAttackPenalty'] ?? null) === 25
    && ($preparedHit['hit']['outcome']['threshold'] ?? null) === 25,
    'A prepared area records the blinded dice once: '.json_encode($prepared->body));
$blindArea->put($sheetKey, [...$areaSheet,'conditions'=>[]]);
$decision = ['requestId'=>'blind-area-approve','attackId'=>$pendingArea['id'],'confirmed'=>true,'decision'=>'approve','defenseTokenIds'=>[]];
$approved = runCommand($blindArea, 'token.attack.area.resolve', $decision, true);
requireTactical($approved->status === 200, 'Removing blindness between the attack roll and the GM decision does not invalidate the attack: '
    .json_encode($approved->body));

$serumDb = mixtureFixture();
$serumId = mixtureSeedPending($serumDb, 'regenerative-serum');
requireTactical(mixtureCommand($serumDb, ['action'=>'resolve','mixtureId'=>$serumId,'targetTokenId'=>'token-gohachu'])->status === 200,
    'La dose de sérum est administrée avant le test de zone.');
foreach ([0,0,80,80,80,110] as $turn=>$expected) {
    if ($turn > 0) requireTactical(runCommand($serumDb,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance',
        'arguments'=>['requestId'=>'serum-zone-turn-'.$turn]],true)->status === 200, 'Le compteur du sérum avance.');
    $victim = [...$serumDb->payload('token:scene-one:token-gohachu'), 'armor'=>20, 'armorCategory'=>'percent'];
    $context = ['activeSceneId'=>'scene-one','map'=>[...$serumDb->payload('map:scene-one'),'tokens'=>[$victim]],
        'attackEnhancements'=>$serumDb->payload('activity')['attackEnhancements']];
    $zone = applicationArmorReductionDefinition(['kind'=>'armor-reduction','physical'=>30,'turns'=>5,'scope'=>'zone']);
    applicationAppendArmorReductionZone($context, ['id'=>'vial','name'=>'Fiole','active'=>['targeting'=>['radiusCells'=>2]]],
        $zone, 0, ['x'=>$victim['x'],'y'=>$victim['y'],'layerId'=>'ground'], 'token-player', ['id'=>static fn()=> 'test-zone']);
    $damage = onlineRollAttackDamage(['sceneId'=>'scene-one','damageFormula'=>'100','damageType'=>'physical'],$victim,null,$context);
    requireTactical($damage['damage']['finalDamage'] === $expected, 'La zone pénalise uniquement après l’expiration du sérum, tour '.$turn);
}
$oddMax = mixtureFixture();
$maniaKey = 'character:'.MIXTURE_TEST_MANIA;
$oddSheet = $oddMax->payload($maniaKey);
$oddSheet['resources']['maxHp'] = 201;
$oddMax->put($maniaKey, $oddSheet);
$oddTarget = $oddMax->payload('token:scene-one:token-player');
$oddRecords = applicationDomainRecords($oddMax);
$oddPending = [];
$oddHeal = onlineExperimentalInvincibility($oddMax, $oddRecords, $oddPending, $oddMax->payload('table'),
    ['id'=>'account-player','display_name'=>'Mania'], $oddTarget, $oddTarget, 'scene-one', 'ground',
    [...applicationExperimentalMixtureOutcomes()['regenerative-serum'],'formula'=>'50']);
requireTactical($oddHeal === ['appliedDelta'=>151,'shieldApplied'=>true] && $oddPending[$maniaKey]['payload']['resources']['hp'] === 161,
    'Invincibility rounds the 50% heal once before adding 50 points at an odd max HP');

foreach (['vital-concentrate','regenerative-serum'] as $purgingOutcome) {
    $linkedCampaign = mixtureFixture();
    $connectedPawn = [...$linkedCampaign->payload('token:scene-one:token-player'),'id'=>'token-linked-mania',
        'conditions'=>['Empoisonné','Aveuglé'],'conditionsBase'=>['Empoisonné','Aveuglé']];
    $independentPawn = [...$connectedPawn,'id'=>'token-independent-mania','followCharacter'=>false];
    $linkedCampaign->put('token:scene-two:token-linked-mania',$connectedPawn);
    $linkedCampaign->put('token:scene-two:token-independent-mania',$independentPawn);
    $linkedIndex = ['order'=>['token-linked-mania','token-independent-mania']];
    $linkedCampaign->put('token-index:scene-two',$linkedIndex);
    $linkedActivity = $linkedCampaign->payload('activity');
    $poison = ['id'=>'mixture-linked-poison','sceneId'=>'scene-two','targetTokenId'=>'token-linked-mania','label'=>'Poison',
        'formula'=>'1d4','damageType'=>'poison','remainingTurns'=>3];
    $linkedActivity['damageOverTime'] = [$poison,[...$poison,'id'=>'mixture-independent-poison','targetTokenId'=>'token-independent-mania']];
    $linkedCampaign->put('activity',$linkedActivity);
    $purgingCharge = mixtureSeedPending($linkedCampaign,$purgingOutcome);
    $aim = $purgingOutcome === 'vital-concentrate' ? ['targetPoint'=>['x'=>26,'y'=>50]] : ['targetTokenId'=>'token-player'];
    $purge = mixtureCommand($linkedCampaign,['action'=>'resolve','mixtureId'=>$purgingCharge,...$aim]);
    $kept = $purgingOutcome === 'vital-concentrate' ? ['Aveuglé'] : [];
    requireTactical($purge->status === 200 && $linkedCampaign->payload('token:scene-two:token-linked-mania')['conditions'] === $kept
        && $linkedCampaign->payload('token:scene-two:token-independent-mania')['conditions'] === $independentPawn['conditions']
        && $linkedCampaign->payload('token-index:scene-two') === $linkedIndex
        && array_column($linkedCampaign->payload('activity')['damageOverTime'],'id') === ['mixture-independent-poison'],
        'A scoped purge follows the linked sheet into the other scene, keeping its independent pawn, poison and full token index: '.$purgingOutcome);
}

$insufficient = mixtureFixture(29);
$unpaid = mixtureCommand($insufficient,$recipe);
requireTactical($unpaid->status===409 && $unpaid->body['code']==='ability_mana_insufficient'
    && $insufficient->payload('character:'.MIXTURE_TEST_MANIA)['resources']['mana']===29
    && $insufficient->payload('items')['instances'][0]['location']['kind']==='inventory', 'An unpaid mixture cannot consume resources or draw a charge');
$legacyChargeId = mixtureSeedPending($db,'vital-concentrate',legacy:true);
$stock = $db->payload('items');
requireTactical(mixtureCommand($db,$recipe,false,'another-player')->status===403, 'A player cannot prepare somebody else’s potion');
requireTactical(mixtureCommand($db,[...$recipe,'potionItemId'=>'capsule-one'])->status===409&&$db->payload('items')===$stock, 'Capsules cannot satisfy both ingredients');
$offTurn = ['active'=>true,'turnsStarted'=>true,'order'=>['token-monster','token-player'],'currentIndex'=>0,'round'=>1,'combatId'=>'combat-mixture','turnSerial'=>1];
$db->put('initiative:scene-one',$offTurn);
requireTactical(mixtureCommand($db,$recipe)->status===403&&$db->payload('items')===$stock, 'Out-of-turn preparation does not debit components');
$db->put('initiative:scene-one',['active'=>false,'round'=>1,'turnSerial'=>0,'order'=>[],'currentIndex'=>0]);
$prepared = mixtureCommand($db,$recipe);
requireTactical($prepared->status===200, 'An owned Mania can prepare the mixture: '.json_encode($prepared->body));
$mix = $prepared->body['mixture'];
requireTactical(in_array($mix['outcomeId'], applicationExperimentalMixturePool('positive'), true)&&!isset($mix['accountId']), 'Preparation reveals one candidate outcome with a private receipt');
$events = $db->payload('activity')['abilityCueEvents'];
$event = $events[0];
$preset = 'mania-mixture-cinematic-'.$mix['outcomeId'];
requireTactical($event['id'] === 'mixture-cinematic-'.$mix['id'] && $event['sceneId'] === 'scene-one'
    && $event['sourceTokenId'] === 'token-player' && $event['visibility'] === 'public'
    && $event['expiresAt'] - $event['createdAt'] === 13800
    && ($event['completionCue']['spell']['presetId'] ?? '') === $preset
    && ($event['completionCue']['spell']['followSource'] ?? false) === true,
    'The successful transaction emits its one authoritative cinematic cue on the actual pawn');
requireTactical(count($events)===($mix['outcomeId']==='mixture-explosion' ? 2 : 1)
    && ($mix['outcomeId']!=='mixture-explosion' || (($events[1]['id'] ?? '')==='mixture-impact-'.$mix['id']
        && ($events[1]['completionCue']['spell']['presetId'] ?? '')==='mania-mixture-petrification')),
    'Only petrification adds the distinct pawn impact to the preparation cinematic');
requireTactical(count(applicationMixtureCinematicDurations()) === 8 && array_diff(array_keys(applicationMixtureCinematicDurations()), array_map(
    static fn(string $id): string => 'mania-mixture-cinematic-'.$id,
    array_keys(applicationExperimentalMixtureOutcomes())
)) === [], 'All eight outcomes are accepted by the audiovisual catalogue');
$spell = $event['completionCue']['spell'];
requireTactical(applicationSpellVisual([...$spell,'followSource'=>false]) === null
    && applicationSpellVisual([...$spell,'sourceTokenId'=>'bogus id']) === null
    && applicationSpellVisual([...$spell,'placement'=>'target','targetPoint'=>['x'=>25,'y'=>50]]) === null,
    'The cinematic schema rejects a floating or targeted cue');
requireTactical(applicationExperimentalMixturePool('positive')===['restoration-field','vital-concentrate','regenerative-serum','mixture-explosion']
    && applicationExperimentalMixturePool('negative')===['alchemical-blast','caustic-reaction','corrosive-catalyst','mixture-irradiation'],
    'Each uniform pool has a distinct failure as its fourth result');
$items = array_column($db->payload('items')['instances'], null, 'id');
requireTactical($items['capsule-one']['location']['kind']==='consumed'&&$items['potion-one']['location']['kind']==='consumed'
    && $items['potion-spare']['location']['kind']==='inventory', 'Exactly the capsule and selected potion are consumed');
requireTactical($db->payload('character:'.MIXTURE_TEST_MANIA)['fatigue']['current']===1
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['mana']===30, 'Preparing takes exactly 30 mana and the only fatigue comes from Hyperactive');
$replay = mixtureCommand($db,$recipe);
requireTactical($replay->status===200&&$replay->body['deduplicated']&&$replay->body['mixture']===$mix
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['mana']===30, 'Retry preserves the draw and does not pay again');
requireTactical($db->payload('activity')['abilityCueEvents'] === $events, 'A request replay never starts the video or the impact again');
requireTactical(mixtureCommand($db,[...$recipe,'polarity'=>'negative'])->status===409, 'Reusing a receipt for different arguments fails');
$bankToken = $db->payload('token:scene-one:token-player');
$charges = $bankToken['experimentalMixtureCharges'];
requireTactical(!isset($bankToken['experimentalMixture']) && array_column($charges,'id')===($mix['outcomeId']==='mixture-explosion'
        ? [$legacyChargeId] : [$legacyChargeId,$mix['id']]), 'Preparing migrates and preserves the old charge, and only a storable draw adds a new charge');
if ($mix['outcomeId']==='mixture-explosion') requireTactical(!$prepared->body['prepared'] && $prepared->body['resolved'],
    'An explosion resolves the paid preparation immediately');
foreach (['ability.use','ability.complex','token.roll','token.attack'] as $route) {
    $attempt = runCommand($db,$route,['sceneId'=>'scene-one','layerId'=>'ground','sourceTokenId'=>'token-player',
        'abilityId'=>XAR_EXPERIMENTAL_MIXTURE_ID,'attackId'=>XAR_EXPERIMENTAL_MIXTURE_ID,'attackKind'=>'ability','kind'=>'ability','action'=>'start'],true);
    requireTactical($attempt->status===400&&$attempt->body['code']==='experimental_mixture_required', 'Alternative launch route is rejected: '.$route);
}
$token = $db->payload('token:scene-one:token-player');
$forged = preserveApplicationTokenPrivateState([...$token,'experimentalMixture'=>['id'=>'fake'],'experimentalMixtureCharges'=>[]],$token);
requireTactical(!isset($forged['experimentalMixture']) && $forged['experimentalMixtureCharges']===$charges, 'Generic writes cannot forge or erase server-owned charges');
mixtureSeedPending($db,'regenerative-serum','account-previous-owner');
$snapshot = domainsToApplicationState(applicationDomainRecords($db), $db->revision);
$own = publicPlayerState($snapshot, ['id'=>'account-player'], []);
$other = publicPlayerState($snapshot, ['id'=>'account-ally'], []);
$stream = publicPlayerState($snapshot, ['id'=>'account-player'], [], true);
requireTactical((array_column($own['map']['tokens'],null,'id')['token-player']['experimentalMixtureCharges']??null)===array_map('applicationPublicExperimentalMixture',$charges)
    && !isset(array_column($other['map']['tokens'],null,'id')['token-player']['experimentalMixtureCharges'])
    && !isset(array_column($stream['map']['tokens'],null,'id')['token-player']['experimentalMixtureCharges']), 'Only the owner sees their own charge DTOs, with no account identifiers');

$db = mixtureFixture(0);
$legacy = mixtureSeedPending($db,'vital-concentrate',legacy:true);
$first = mixtureSeedPending($db,'vital-concentrate');
$second = mixtureSeedPending($db,'restoration-field');
$foreign = mixtureSeedPending($db,'vital-concentrate','account-previous-owner');
$aim = ['action'=>'resolve','mixtureId'=>$first,'targetPoint'=>['x'=>26,'y'=>50]];
requireTactical(mixtureCommand($db,[...$aim,'mixtureId'=>$foreign])->status===409, 'A new controller cannot spend a previous controller charge');
$result = mixtureCommand($db,$aim);
requireTactical($result->status===200 && array_column($db->payload('token:scene-one:token-player')['experimentalMixtureCharges'],'id')===[$second,$foreign,$legacy]
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['mana']===0
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['fatigue']['current']===0
    && $db->payload('items')['instances'][0]['location']['kind']==='inventory',
    'Spending one of two equal results preserves the other charges and costs no mana, fatigue or stock');
$gmResult = mixtureCommand($db,[...$aim,'mixtureId'=>$foreign],true,'account-gm');
requireTactical($gmResult->status===200 && array_column($db->payload('token:scene-one:token-player')['experimentalMixtureCharges'],'id')===[$second,$legacy],
    'A GM may manage a charge from a prior controller without using the others');

$discardDb = mixtureFixture(0);
$discardKey = 'token:scene-one:token-player';
$discardLegacy = mixtureSeedPending($discardDb, 'restoration-field', 'account-previous-owner', true);
$discardChosen = mixtureSeedPending($discardDb, 'vital-concentrate');
$discardRetained = mixtureSeedPending($discardDb, 'vital-concentrate');
$discardArgs = ['action'=>'discard','mixtureId'=>$discardChosen,'requestId'=>'mixture-discard-receipt'];
$discardBefore = [$discardDb->domains, $discardDb->revision];
$discardForbidden = mixtureCommand($discardDb, $discardArgs);
requireTactical($discardForbidden->status === 403 && $discardForbidden->body['code'] === 'experimental_mixture_discard_forbidden'
    && [$discardDb->domains, $discardDb->revision] === $discardBefore, 'A player cannot discard even their own charge');
$discardWrongLayer = mixtureCommand($discardDb, [...$discardArgs, 'layerId'=>'upper'], true, 'account-gm');
requireTactical($discardWrongLayer->status === 403 && [$discardDb->domains, $discardDb->revision] === $discardBefore,
    'A stale layer cannot discard the preparation');
$discardJournal = $discardDb->payload('activity');
$discarded = mixtureCommand($discardDb, $discardArgs, true, 'account-gm');
$discardToken = $discardDb->payload($discardKey);
requireTactical($discarded->status === 200 && $discarded->body['discarded'] === true
    && $discarded->body['mixture'] === ['id'=>$discardChosen,'outcomeId'=>'vital-concentrate','potionLabel'=>'Potion de test']
    && array_column($discardToken['experimentalMixtureCharges'], 'id') === [$discardRetained, $discardLegacy]
    && !isset($discardToken['experimentalMixture']), 'Discard selects one exact charge, preserving same-outcome and legacy preparations');
$discardJournalAfter = $discardDb->payload('activity');
requireTactical($discardDb->payload('character:'.MIXTURE_TEST_MANIA) === $discardBefore[0]['character:'.MIXTURE_TEST_MANIA]['payload']
    && $discardDb->payload('items') === $discardBefore[0]['items']['payload']
    && ($discardJournalAfter['abilityCueEvents'] ?? []) === ($discardJournal['abilityCueEvents'] ?? [])
    && ($discardJournalAfter['combatActions'] ?? []) === ($discardJournal['combatActions'] ?? [])
    && str_contains($discardJournalAfter['playerActions'][0]['summary'], 'préparation retirée par le MJ'),
    'Discard has no costs, refunds, cues or combat undo and leaves a clear journal entry');
$discardAfter = [$discardDb->domains, $discardDb->revision];
$discardReplay = mixtureCommand($discardDb, $discardArgs, true, 'account-gm');
requireTactical($discardReplay->status === 200 && $discardReplay->body['deduplicated'] === true
    && $discardReplay->body['mixture'] === $discarded->body['mixture'] && [$discardDb->domains, $discardDb->revision] === $discardAfter,
    'Retrying the same discard returns the original receipt without a new action');
$discardReplayPlayer = mixtureCommand($discardDb, $discardArgs, false, 'account-gm');
requireTactical($discardReplayPlayer->status === 403 && $discardReplayPlayer->body['code'] === 'experimental_mixture_discard_forbidden',
    'The issuing account entering in player mode cannot replay its GM receipt');
$discardReuse = mixtureCommand($discardDb, [...$discardArgs, 'mixtureId'=>$discardRetained], true, 'account-gm');
requireTactical($discardReuse->status === 409 && $discardReuse->body['code'] === 'experimental_mixture_request_mismatch'
    && [$discardDb->domains, $discardDb->revision] === $discardAfter, 'A receipt cannot be reused for a different charge');
$discardLateUse = mixtureCommand($discardDb, ['action'=>'resolve','mixtureId'=>$discardChosen,'targetPoint'=>['x'=>26,'y'=>50]]);
requireTactical($discardLateUse->status === 409 && $discardLateUse->body['code'] === 'experimental_mixture_not_pending'
    && [$discardDb->domains, $discardDb->revision] === $discardAfter, 'A player aiming a discarded charge cannot resolve it');
$discardLateRemoval = mixtureCommand($discardDb, [...$discardArgs, 'requestId'=>'mixture-discard-another-request'], true, 'account-gm');
requireTactical($discardLateRemoval->status === 409 && $discardLateRemoval->body['code'] === 'experimental_mixture_not_pending'
    && [$discardDb->domains, $discardDb->revision] === $discardAfter, 'A fresh request cannot delete an already-removed charge');
$discardSheet = $discardDb->payload('character:'.MIXTURE_TEST_MANIA);
$discardSheet['abilities'] = [];
$discardSheet['resources']['hp'] = 0;
$discardDb->put('character:'.MIXTURE_TEST_MANIA, $discardSheet);
$discardDb->put($discardKey, synchronizeOnlineCharacterToken($discardToken, $discardSheet));
$discardInitiative = ['active'=>true,'round'=>1,'turnSerial'=>1,'order'=>['token-monster','token-player'],'currentIndex'=>0];
$discardDb->put('initiative:scene-one', $discardInitiative);
$discardOld = mixtureCommand($discardDb, ['action'=>'discard','mixtureId'=>$discardLegacy], true, 'account-gm');
requireTactical($discardOld->status === 200 && $discardOld->body['discarded'] === true
    && $discardDb->payload('initiative:scene-one') === $discardInitiative
    && array_column($discardDb->payload($discardKey)['experimentalMixtureCharges'], 'id') === [$discardRetained],
    'A GM can clear a former controller charge on a defeated source with no ability, without advancing combat');

foreach (['alchemical-blast', 'restoration-field'] as $outcomeId) {
    $db = mixtureFixture();
    $map = $db->payload('map:scene-one');
    $center = ['x'=>25,'y'=>50];
    $size = 80;
    $edgeX = $center['x'] + (4 * $map['gridSize'] + $size / 2) * 100 / $map['naturalWidth'];
    $edgeKey = 'token:scene-one:token-monster';
    $outsideKey = 'token:scene-one:token-monster-two';
    foreach ([$edgeKey=>$edgeX, $outsideKey=>$edgeX + 0.01] as $key=>$x) {
        $db->put($key, [...$db->payload($key),'x'=>$x,'y'=>$center['y'],'size'=>$size,'hp'=>100,'maxHp'=>200]);
    }

    $resolve = mixtureCommand($db, ['action'=>'resolve','mixtureId'=>mixtureSeedPending($db, $outcomeId),'targetPoint'=>$center]);
    $hpAtImpact = $db->payload($edgeKey)['hp'];
    $isFire = $outcomeId === 'alchemical-blast';
    requireTactical($resolve->status === 200 && ($isFire ? $hpAtImpact < 100 : $hpAtImpact === 100)
        && $db->payload($outsideKey)['hp'] === 100, 'Fire hits the contact edge at impact, restoration waits, and the next pawn stays outside');

    $advance = runCommand($db, 'mechanics.command', ['sceneId'=>'scene-one','command'=>'scene.advance',
        'arguments'=>['requestId'=>'mixture-field-footprint-'.$outcomeId]], true);
    $hpAfterTurn = $db->payload($edgeKey)['hp'];
    requireTactical($advance->status === 200 && ($isFire ? $hpAfterTurn < $hpAtImpact : $hpAfterTurn > $hpAtImpact)
        && $db->payload($outsideKey)['hp'] === 100, 'A field also uses the visible pawn edge on subsequent turns');
}

foreach (array_diff(array_keys(applicationExperimentalMixtureOutcomes()), ['mixture-explosion','mixture-irradiation']) as $outcomeId) {
    $db = mixtureFixture();
    $mixtureId = mixtureSeedPending($db, $outcomeId);
    $args = ['action'=>'resolve','mixtureId'=>$mixtureId,'requestId'=>'mixture-resolve-receipt'];
    $badAim = mixtureCommand($db,[...$args,'targetPoint'=>['x'=>99,'y'=>99]]);
    requireTactical($badAim->status===409&&isset($db->payload('token:scene-one:token-player')['experimentalMixtureCharges']), "$outcomeId refuses bad range without losing the charge");
    $outcome = applicationExperimentalMixtureOutcomes()[$outcomeId];
    if ($outcome['radius']>0) $args['targetPoint'] = ['x'=>26,'y'=>50];
    else $args['targetTokenId'] = $outcome['polarity']==='positive' ? 'token-player' : 'token-monster';
    if (in_array($outcomeId, ['vital-concentrate','caustic-reaction'], true)) {
        $neutral = $db->payload('token:scene-one:token-monster-two');
        $neutral['bestiaryRole'] = 'neutral';
        $db->put('token:scene-one:token-monster-two', $neutral);
        $list = $db->payload('token-index:scene-one');
        foreach ([
            'token-mixture-dead'=>['hp'=>0,'healthOverride'=>'dead'],
            'token-mixture-hidden'=>['hidden'=>true],
            'token-mixture-far'=>['x'=>80],
        ] as $id=>$change) {
            $db->put('token:scene-one:'.$id,[...$neutral,'id'=>$id,...$change]);
            $list['order'][] = $id;
        }
        $db->put('token-index:scene-one', $list);
    }
    if ($outcomeId==='alchemical-blast') {
        $enemy = $db->payload('token:scene-one:token-monster');
        $enemy['elementalResistances'] = ['fire'=>100];
        $db->put('token:scene-one:token-monster', $enemy);
        foreach ([MIXTURE_TEST_MANIA,'character-gohachu'] as $holder) {
            $sheet = $db->payload('character:'.$holder);
            $sheet['resources']['hp'] = 100;
            $db->put('character:'.$holder,$sheet);
        }
        $hidden = $db->payload('token:scene-one:token-monster-two');
        $hidden['hidden'] = true;
        $hidden['hp'] = $hidden['maxHp'] = 150;
        $db->put('token:scene-one:token-monster-two',$hidden);
        $tokenIndex = $db->payload('token-index:scene-one');
        foreach (['token-fire-ko'=>null,'token-fire-dead'=>'dead'] as $id=>$healthOverride) {
            $db->put('token:scene-one:'.$id,[...$hidden,'id'=>$id,'name'=>$id,'hidden'=>false,'hp'=>0,'healthOverride'=>$healthOverride]);
            $tokenIndex['order'][] = $id;
        }
        $db->put('token-index:scene-one',$tokenIndex);
        $fireIngredients = array_column($db->domains,'payload','domain_key');
    }
    if ($outcomeId==='vital-concentrate') {
        $source = $db->payload('token:scene-one:token-player');
        $source['conditions'] = $source['conditionsBase'] = ['Empoisonné','Saignement','Aveuglé'];
        $db->put('token:scene-one:token-player', $source);
        $sheet = $db->payload('character:'.MIXTURE_TEST_MANIA);
        $sheet['conditions'] = $source['conditions'];
        $db->put('character:'.MIXTURE_TEST_MANIA, $sheet);
        $activity = $db->payload('activity');
        $dot = ['id'=>'mixture-poison-dot','sceneId'=>'scene-one','targetTokenId'=>'token-player','label'=>'Poison',
            'formula'=>'1d4','damageType'=>'poison','remainingTurns'=>3];
        $activity['damageOverTime'] = [$dot,
            [...$dot,'id'=>'mixture-bleeding-dot','label'=>'Saignement','damageType'=>'bleeding'],
            [...$dot,'id'=>'mixture-enemy-dot','targetTokenId'=>'token-monster'],
            [...$dot,'id'=>'mixture-outside-dot','targetTokenId'=>'token-mixture-far']];
        $activity['attackEnhancements'] = [[
            'id'=>'mixture-beneficial-coating','abilityId'=>'ability-weapon-coating','holder'=>'character:'.MIXTURE_TEST_MANIA,
            'targetTokenId'=>'token-player','sceneId'=>'scene-one','mode'=>'on-attack-dot','label'=>'Enduit de poison',
            'turns'=>5,'remainingTurns'=>5,'dot'=>['label'=>'Poison','formula'=>'1d4','damageType'=>'poison','turns'=>2],
        ]];
        $db->put('activity', $activity);
    }
    if ($outcomeId==='caustic-reaction') {
        $neutral = $db->payload('token:scene-one:token-monster-two');
        $immune = [...$neutral,'id'=>'token-lightning-immune','bestiaryRole'=>'enemy'];
        $db->put('token:scene-one:token-lightning-immune', $immune);
        $list = $db->payload('token-index:scene-one');
        $list['order'][] = $immune['id'];
        $db->put('token-index:scene-one', $list);
        $activity = $db->payload('activity');
        applicationActivateAttackEnhancement($activity,
            ['id'=>XAR_MIXTURE_INVINCIBILITY_ID,'name'=>'Protection','attackEnhancement'=>['mode'=>'immunity','family'=>'all-harm','turns'=>5]],
            $immune,'scene-one',[],'lightning-fixture-protection',$immune);
        $db->put('activity', $activity);
    }
    if ($outcomeId==='corrosive-catalyst') {
        $armored = $db->payload('token:scene-one:token-monster');
        $armored['hp'] = $armored['maxHp'] = 200;
        $armored['armorCategory'] = 'medium';
        $armored['armor'] = $armored['magicArmor'] = 20;
        $db->put('token:scene-one:token-monster', $armored);
        $activity = $db->payload('activity');
        $activity['nextAttackGuards'] = [['id'=>'mixture-test-guard','sceneId'=>'scene-one','targetTokenId'=>'token-monster',
            'percent'=>50,'lifecycle'=>'status','trigger'=>'damage','armorStacking'=>'after','damageTypes'=>['physical']]];
        $db->put('activity',$activity);
    }
    $resolved = mixtureCommand($db,$args);
    requireTactical($resolved->status===200&&$resolved->body['resolved']&&!isset($db->payload('token:scene-one:token-player')['experimentalMixtureCharges']), "$outcomeId resolves once: ".json_encode($resolved->body));
    requireTactical(array_filter($db->payload('activity')['abilityCueEvents'] ?? [], static fn(array $cue): bool =>
        str_starts_with($cue['completionCue']['spell']['presetId'] ?? '', 'mania-mixture-cinematic-')) === [], 'Spending a saved charge does not replay the preparation cinematic');
    requireTactical(mixtureCommand($db,$args)->body['deduplicated']??false, "$outcomeId resolution is safe to retry");
    requireTactical(mixtureCommand($db,[...$args,'requestId'=>'mixture-new-resolve-replay'])->status===409, "$outcomeId cannot replay by changing the request ID");
    if ($outcomeId==='corrosive-catalyst') {
        $roll = $db->payload('activity')['rolls'][0];
        $raw = $roll['total'];
        $guard = (int)round(round($raw*.8)/2);
        $applied = $resolved->body['damage'];
        requireTactical(($roll['damageMitigation']['guardPreventedDamage'] ?? null)===$guard
            && ($roll['damageMitigation']['finalDamage'] ?? null)===$applied && ($roll['mapEvent']['value'] ?? null)===$applied,
            'The acid journal details the spent guard and the actual HP loss');
    }
    if ($outcomeId!=='alchemical-blast') requireTactical($db->payload('character:character-gohachu')['resources']['hp']===10, "$outcomeId never heals Gohachu");
    if ($outcomeId==='restoration-field') {
        $field = $db->payload('devices')['spellFields'][0];
        requireTactical($field['kind']==='restoration'&&$field['remainingTurns']===5&&$field['radiusCells']===4, 'Restoration is a five-turn physical field');
        $restorationCues = $db->payload('activity')['abilityCueEvents'] ?? [];
        $impact = $restorationCues[0] ?? [];
        $spell = $impact['completionCue']['spell'] ?? [];
        $casterPawn = $db->payload('token:scene-one:token-player');
        requireTactical(count($restorationCues) === 1 && ($impact['id'] ?? '') === 'mixture-impact-'.$mixtureId
            && ($impact['sourceTokenId'] ?? '') === 'token-player' && ($spell['presetId'] ?? '') === 'mania-restoration-field'
            && $spell['placement'] === 'area' && $spell['radiusCells'] === 4 && $spell['fieldId'] === $field['id']
            && $spell['source'] === ['x'=>$casterPawn['x'],'y'=>$casterPawn['y'],'size'=>$casterPawn['size'] ?? 40]
            && $spell['targetPoint'] === $args['targetPoint'] && $impact['expiresAt'] - $impact['createdAt'] === 4040,
            'Resolving restoration emits the one impact linked to its correctly aimed field even after a request retry');
        requireTactical(applicationSpellVisual([...$spell,'fieldId'=>'']) === null
            && applicationSpellVisual([...$spell,'radiusCells'=>8]) === null
            && applicationSpellVisual([...$spell,'excludeSource'=>true]) === null, 'A restoration impact cannot change the projected field footprint');
        $restorationSnapshot = domainsToApplicationState($db->domains, $db->revision);
        foreach ([false, true] as $stream) {
            $view = publicPlayerState($restorationSnapshot, ['id'=>'account-ally','display_name'=>'Joueur'], [], $stream);
            requireTactical(array_column($view['abilityCueEvents'],'id') === [$impact['id']]
                && array_column($view['devices']['spellFields'],'id') === [$field['id']],
                'Player and Stream receive the same restorative flask impact and visible field');
        }
        $t = $db->payload('token:scene-one:token-monster');$t['hp'] = 15;
        $db->put('token:scene-one:token-monster',$t);
        $db->put('token:scene-one:token-ko',[...$t,'id'=>'token-ko','hp'=>0]);
        $db->put('token:scene-one:token-dead',[...$t,'id'=>'token-dead','hp'=>0,'healthOverride'=>'dead']);
        $tokenIndex = $db->payload('token-index:scene-one');
        $tokenIndex['order'] = [...$tokenIndex['order'],'token-ko','token-dead'];
        $db->put('token-index:scene-one', $tokenIndex);
        $before = $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp'];
        for ($turn=1;$turn<=5;$turn++) {
            $advance = runCommand($db,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance','arguments'=>['requestId'=>'mixture-manual-turn-0'.$turn]],true);
            requireTactical($advance->status===200&&$db->payload('devices')['spellFields'][0]['remainingTurns']===5-$turn, 'Manual field advancement consumes one turn: '.json_encode($advance->body));
        }
        requireTactical($db->payload('token:scene-one:token-ko')['hp']>0 && $db->payload('token:scene-one:token-dead')['hp']===0,
            'The restoration field helps a living KO unit and leaves a corpse at 0 HP');
        requireTactical($db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp']>$before
            && $db->payload('token:scene-one:token-monster')['hp']>15
            && $db->payload('character:character-gohachu')['resources']['hp']===10, 'All living teams within the field heal on manual turns, except Gohachu');
    } elseif ($outcomeId==='alchemical-blast') {
        $fire = $db->payload('devices')['spellFields'][0];
        requireTactical($fire['kind']==='alchemical-fire'&&$fire['remainingTurns']===5&&$fire['radiusCells']===4
            && !isset($resolved->body['damage'],$resolved->body['effects']), 'Fire is a five-turn field and its private targets are not echoed');
        $fireCues = $db->payload('activity')['abilityCueEvents'] ?? [];
        $impact = $fireCues[0] ?? [];
        $spell = $impact['completionCue']['spell'] ?? [];
        $casterPawn = $db->payload('token:scene-one:token-player');
        requireTactical(count($fireCues) === 1 && ($impact['id'] ?? '') === 'mixture-impact-'.$mixtureId
            && ($impact['sourceTokenId'] ?? '') === $casterPawn['id'] && ($spell['presetId'] ?? '') === 'mania-alchemical-fire'
            && $spell['placement'] === 'area' && $spell['radiusCells'] === 4 && $spell['fieldId'] === $fire['id']
            && $spell['source'] === ['x'=>$casterPawn['x'],'y'=>$casterPawn['y'],'size'=>$casterPawn['size'] ?? 40]
            && $spell['targetPoint'] === $args['targetPoint'] && $impact['expiresAt'] - $impact['createdAt'] === 3700,
            'Resolving Fire emits one exact impact paired to the born field, even after retries');
        requireTactical(applicationSpellVisual([...$spell,'fieldId'=>'']) === null
            && applicationSpellVisual([...$spell,'areaShape'=>'square']) === null
            && applicationSpellVisual([...$spell,'radiusCells'=>8]) === null,
            'The Fire cue has a valid field ID and uses precisely the four-cell radius');
        $fireSnapshot = domainsToApplicationState($db->domains, $db->revision);
        foreach ([false, true] as $stream) {
            $view = publicPlayerState($fireSnapshot, ['id'=>'account-ally','display_name'=>'Joueur'], [], $stream);
            requireTactical(array_column($view['abilityCueEvents'],'id') === [$impact['id']]
                && array_column($view['devices']['spellFields'],'id') === [$fire['id']],
                'Player and Stream receive the same Fire cue and public geometry when visible');
        }
        requireTactical($db->payload('token:scene-one:token-monster')['hp']===40, 'Fire immunity prevents the initial heat');
        $hiddenHp = $db->payload('token:scene-one:token-monster-two')['hp'];
        $casterHp = $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp'];
        $allyHp = $db->payload('character:character-gohachu')['resources']['hp'];
        requireTactical($hiddenHp>=120&&$hiddenHp<=144&&$casterHp>=70&&$casterHp<=94&&$allyHp>=70&&$allyHp<=94,
            'The initial ring damages hidden enemies, allies and the caster within range');
        $initialLosses = ['token-player'=>100-$casterHp,'token-gohachu'=>100-$allyHp,'token-monster'=>0,
            'token-monster-two'=>150-$hiddenHp,'token-fire-ko'=>-(int) $db->payload('token:scene-one:token-fire-ko')['hp']];
        $initialRolls = [];
        foreach ($db->payload('activity')['rolls'] as $roll) $initialRolls[$roll['mapEvent']['targetTokenId']] = $roll;
        requireTactical(count($initialRolls)===count($initialLosses) && $initialLosses['token-fire-ko']>=6
            && (int) $db->payload('token:scene-one:token-fire-dead')['hp']===0,
            'The initial Fire hits a living KO and skips a corpse even at equal HP');
        foreach ($initialLosses as $id=>$loss) {
            $roll = $initialRolls[$id];
            requireTactical($roll['formula']==='1d25+5' && $roll['total']>=6 && $roll['total']<=30
                && $roll['mapEvent']['value']===$loss && $roll['damageMitigation']['finalDamage']===$loss
                && $roll['mapEvent']['applied']===($loss>0), 'The initial Fire records the actual roll and mitigation for '.$id);
        }
        $varies = count(array_unique(array_column($initialRolls,'total')))>1;
        for ($attempt=0; !$varies && $attempt<5; $attempt++) {
            $sample = new MemoryConnection($fireIngredients);
            requireTactical(mixtureCommand($sample,$args)->status===200,'An independent Fire sample resolves');
            $varies = count(array_unique(array_column($sample->payload('activity')['rolls'],'total')))>1;
        }
        requireTactical($varies,'Multiple occupants get independent rolls within the same Fire cast');
        requireTactical($initialRolls['token-monster-two']['visibility']==='gm','A roll on a hidden enemy remains private');
        $immune = $db->payload('token:scene-one:token-monster');
        $db->put('token:scene-one:token-monster',[...$immune,'hp'=>0,'elementalResistances'=>['fire'=>50]]);
        $advanceRequest = ['sceneId'=>'scene-one','command'=>'scene.advance','arguments'=>['requestId'=>'mixture-fire-manual-turn-01']];
        $advance = runCommand($db,'mechanics.command',$advanceRequest,true);
        requireTactical($advance->status===200&&$db->payload('devices')['spellFields'][0]['remainingTurns']===4
            && $db->payload('token:scene-one:token-monster-two')['hp']<$hiddenHp, 'A manual turn damages the field occupants again');
        $afterFireTicks = $db->payload('activity')['rolls'];
        $newFireTicks = array_filter($afterFireTicks, static fn(array $roll): bool=>$roll['label']==='Feu grégeois'
            && !in_array($roll['id'],array_column($initialRolls,'id'),true));
        $tick = array_column(array_column($newFireTicks,'mapEvent'),'targetTokenId');
        sort($tick);
        requireTactical($tick===['token-gohachu','token-monster','token-monster-two','token-player'],
            'One roll is logged per periodic Fire victim, excluding both corpses: '.json_encode($tick));
        foreach ($newFireTicks as $roll) {
            $id = $roll['mapEvent']['targetTokenId'];
            requireTactical($roll['formula']==='1d25+5' && !isset($roll['mapEvent']['sourceTokenId'])
                && is_numeric($roll['damageMitigation']['finalDamage'])
                && ($id!=='token-monster' || $roll['damageMitigation']['elementalResistancePercent']===50
                    && $roll['mapEvent']['value']===-(int) $db->payload('token:scene-one:token-monster')['hp'])
                && ($id!=='token-monster-two' || $roll['visibility']==='gm'),
                'Periodic Fire records applied mitigation, stays private for a hidden victim and needs no caster');
        }
        requireTactical((runCommand($db,'mechanics.command',$advanceRequest,true)->body['deduplicated']??false)
            && $afterFireTicks === $db->payload('activity')['rolls'], 'Retrying the same turn appends no duplicate Fire rolls');
        $fireTickSnapshot = domainsToApplicationState(applicationDomainRecords($db),$db->revision);
        foreach ([false,true] as $streamPov) {
            $viewer = publicPlayerState($fireTickSnapshot,['id'=>'account-ally'],[],$streamPov);
            $viewerRollIds = array_column($viewer['rolls'],'id');
            foreach ($newFireTicks as $roll) {
                requireTactical(in_array($roll['id'],$viewerRollIds,true)===($roll['visibility']==='public'),
                    'Player and Stream receive only the public periodic Fire rolls');
            }
        }
        for ($step = 2; $step <= 6; $step++) {
            $oldHp = $db->payload('token:scene-one:token-monster-two')['hp'];
            $advance = runCommand($db,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance',
                'arguments'=>['requestId'=>'mixture-fire-manual-turn-0'.$step]],true);
            $advancedField = $db->payload('devices')['spellFields'][0];
            requireTactical($advance->status === 200 && $advancedField['remainingTurns'] === max(0,5-$step)
                && ($step < 6 || $db->payload('token:scene-one:token-monster-two')['hp'] === $oldHp),
                'Only five free turns tick the Fire field');
        }
        $endedFire = domainsToApplicationState($db->domains,$db->revision);
        foreach ([false, true] as $stream) {
            $view = publicPlayerState($endedFire,['id'=>'account-ally','display_name'=>'Joueur'],[],$stream);
            $ending = $view['devices']['spellFields'][0] ?? [];
            requireTactical(($ending['status'] ?? '') === 'ending' && $ending['remainingTurns'] === 0
                && $ending['endedAt'] >= $ending['createdAt'], 'Player and Stream keep a valid timestamp for the extinguishing animation');
        }
    } elseif ($outcomeId==='vital-concentrate') {
        $activity = $db->payload('activity');
        $impact = $activity['abilityCueEvents'][0] ?? [];
        $spell = $impact['completionCue']['spell'] ?? [];
        requireTactical(count($activity['abilityCueEvents'] ?? [])===1 && ($impact['id'] ?? '')==='mixture-impact-'.$mixtureId
            && ($impact['sourceTokenId'] ?? '')==='token-player' && ($spell['presetId'] ?? '')==='mania-vital-concentrate'
            && $spell['placement']==='area' && $spell['radiusCells']===2 && $spell['targetPoint']===$args['targetPoint'],
            'Spending the vital concentrate emits its single impact at the selected four-cell-wide area');
        $casterPawn = $db->payload('token:scene-one:token-player');
        requireTactical($spell['source']===['x'=>$casterPawn['x'],'y'=>$casterPawn['y'],'size'=>$casterPawn['size'] ?? 40],
            'The effect originates at the position and size of the real caster pawn');
        requireTactical($impact['expiresAt']-$impact['createdAt']===6200
            && applicationSpellVisual([...$spell,'placement'=>'target'])===null
            && applicationSpellVisual([...$spell,'radiusCells'=>4])===null,
            'The impact has the shared delivery window and a fixed two-cell-radius area');
        $buffs = array_values(array_filter($activity['attackEnhancements'],static fn(array $effect):bool=>$effect['abilityId']===XAR_EXPERIMENTAL_MIXTURE_ID));
        $affected = ['token-player','token-gohachu','token-monster','token-monster-two'];
        requireTactical(count($buffs)===4 && array_diff($affected,array_column($buffs,'targetTokenId'))===[]
            && $buffs[0]['remainingTurns']===5
            && $buffs[0]['bonuses']===['fireResistance'=>50,'iceResistance'=>50,'poisonResistance'=>50,'bleedingResistance'=>50,
                'physicalResistance'=>10,'magicalResistance'=>10] && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp']===10,
            'The vital concentrate grants timed protection to the caster, ally, enemy and neutral inside the radius without healing');
        $viewState = domainsToApplicationState($db->domains, $db->revision);
        $player = ['id'=>'account-player','display_name'=>'Joueur'];
        $vitalVisuals = static function (array $snapshot, bool $stream) use ($player): array {
            $visuals = [];
            foreach (publicPlayerState($snapshot, $player, [], $stream)['map']['tokens'] as $pawn) {
                foreach ($pawn['buffVisuals'] ?? [] as $buff) {
                    if (($buff['skin'] ?? '') === 'vital-concentrate') $visuals[$pawn['id']][] = $buff['remainingTurns'];
                }
            }
            return $visuals;
        };
        $expectedVisuals = array_fill_keys($affected, [5]);
        foreach ([false, true] as $stream) {
            $visuals = $vitalVisuals($viewState, $stream);
            requireTactical($visuals == $expectedVisuals, 'Only actual protected units receive the visual in Player and Stream');
        }
        $hiddenView = $viewState;
        foreach ($hiddenView['map']['tokens'] as &$pawn) {
            if ($pawn['id'] === 'token-monster') $pawn['hidden'] = true;
        }
        unset($pawn);
        requireTactical(!isset($vitalVisuals($hiddenView, false)['token-monster']) && !isset($vitalVisuals($hiddenView, true)['token-monster']),
            'Neither Player nor Stream exposes the aura of a hidden protected enemy');
        $finishedView = $viewState;
        $freeTurn = ['active'=>false];
        for ($turn = 0; $turn < 5; $turn++) {
            $finishedView['attackEnhancements'] = applicationAdvanceAttackEnhancements(
                $finishedView['attackEnhancements'], 'scene-one', $freeTurn, $freeTurn, true);
        }
        requireTactical($vitalVisuals($finishedView, false) === [] && $vitalVisuals($finishedView, true) === [],
            'Player and Stream remove the visual on the actual protection expiration');
        requireTactical(applicationEnhancementVisualSkin(['abilityId'=>XAR_EXPERIMENTAL_MIXTURE_ID,'mode'=>'immunity']) === []
            && applicationEnhancementVisualSkin(['abilityId'=>XAR_MIXTURE_LIGHTNING_ID,'mode'=>'stats']) === ['skin'=>'mixture-lightning'],
            'Other mixture outcomes cannot use the vital concentrate skin');
        requireTactical(array_column($activity['damageOverTime'],'id')===['mixture-outside-dot']
            && in_array('mixture-beneficial-coating',array_column($activity['attackEnhancements'],'id'),true), 'The cleanse removes hostile and friendly poisons inside the radius while keeping a beneficial coating and out-of-range effects');
        $token = $db->payload('token:scene-one:token-player');
        requireTactical($token['conditions']===['Aveuglé']&&$token['conditionsBase']===['Aveuglé']
            && $db->payload('character:'.MIXTURE_TEST_MANIA)['conditions']===['Aveuglé'], 'The status clears from physical token, base conditions, and linked sheet');
        $pausedBuffs = applicationAdvanceAttackEnhancements($buffs,'scene-one',[...$offTurn,'round'=>2],['active'=>false]);
        requireTactical(count($pausedBuffs)===4&&$pausedBuffs[0]['remainingTurns']===5
            && applicationAdvanceAttackEnhancements($pausedBuffs,'scene-one',['active'=>false],['active'=>false],true)[0]['remainingTurns']===4,
            'Stopping combat retains remaining vital protection and free turns advance its clock');
    } elseif ($outcomeId==='caustic-reaction') {
        $effects = $db->payload('activity');
        $impact = $effects['abilityCueEvents'][0] ?? [];
        $spell = $impact['completionCue']['spell'] ?? [];
        requireTactical(count($effects['abilityCueEvents'] ?? []) === 1 && ($impact['id'] ?? '') === 'mixture-impact-'.$mixtureId
            && ($impact['sourceTokenId'] ?? '') === 'token-player' && ($spell['presetId'] ?? '') === 'mania-blinding-lightning'
            && $spell['placement'] === 'area' && $spell['radiusCells'] === 2 && $spell['targetPoint'] === $args['targetPoint'],
            'Foudre emits one four-cell impact at the chosen point after the saved charge is spent');
        $casterPawn = $db->payload('token:scene-one:token-player');
        requireTactical($spell['source'] === ['x'=>$casterPawn['x'],'y'=>$casterPawn['y'],'size'=>$casterPawn['size'] ?? 40]
            && $impact['expiresAt'] - $impact['createdAt'] === 5300
            && applicationSpellVisual([...$spell,'radiusCells'=>4]) === null
            && applicationSpellVisual([...$spell,'followSource'=>true]) === null,
            'Foudre uses the actual source and a fixed two-cell radius with the shared delivery window');
        $blindness = array_values(array_filter($db->payload('devices')['timedConditions'],static fn(array $entry): bool =>
            ($entry['sourceAbilityId'] ?? '') === XAR_MIXTURE_LIGHTNING_ID));
        $susceptibility = array_values(array_filter($effects['attackEnhancements'],static fn(array $entry): bool =>
            ($entry['abilityId'] ?? '') === XAR_MIXTURE_LIGHTNING_ID));
        $affected = ['token-player','token-gohachu','token-monster','token-monster-two'];
        requireTactical(count($blindness)===4 && array_diff($affected,array_column($blindness,'targetTokenId'))===[]
            && str_starts_with($blindness[0]['id'],'mixture-blindness-') && $blindness[0]['label']==='Aveuglé'
            && $blindness[0]['remainingTurns']===2, 'Foudre blinds the caster, ally, enemy and neutral inside the radius even with friendly fire disabled, while invincibility protects');
        requireTactical(count($susceptibility)===4 && array_diff($affected,array_column($susceptibility,'targetTokenId'))===[]
            && $susceptibility[0]['remainingTurns']===5 && $susceptibility[0]['bonuses']===[
                'fireResistance'=>-50,'iceResistance'=>-50,'poisonResistance'=>-50,'bleedingResistance'=>-50,
            ], 'Elemental vulnerability reaches the same four units and lasts five turns');
        $lightningVisuals = static function (MemoryConnection $store, bool $stream): array {
            $snapshot = domainsToApplicationState($store->domains, $store->revision);
            $view = publicPlayerState($snapshot, ['id'=>'account-player','display_name'=>'Joueur'], [], $stream);
            $visuals = [];
            foreach ($view['map']['tokens'] as $pawn) {
                foreach ($pawn['buffVisuals'] ?? [] as $buff) {
                    if (($buff['skin'] ?? '') === 'mixture-lightning') $visuals[$pawn['id']][] = $buff['remainingTurns'];
                }
            }
            return [$visuals, array_column($view['abilityCueEvents'], null, 'id')];
        };
        foreach ([false, true] as $stream) {
            [$visuals, $cues] = $lightningVisuals($db, $stream);
            requireTactical($visuals == array_fill_keys($affected, [5]) && isset($cues[$impact['id']]),
                'Only units with the actual vulnerability get its buff visual and both views get the impact');
        }
        requireTactical(applicationEnhancementVisualSkin(['abilityId'=>XAR_MIXTURE_LIGHTNING_ID,'mode'=>'immunity']) === []
            && applicationEnhancementVisualSkin(['abilityId'=>XAR_MIXTURE_LIGHTNING_ID.'-local','mode'=>'stats']) === [],
            'Unrelated buffs do not get the Foudre skin');
        $target = $db->payload('token:scene-one:token-monster');
        requireTactical(!isset($resolved->body['damage']) && $target['hp']===40
            && in_array('Aveuglé',$target['conditions'],true) && empty($db->payload('devices')['spellFields']), 'Foudre applies instant penalties, without direct damage or a persistent area');
        $armored = [...$target,'armorCategory'=>'medium','armor'=>20,'magicArmor'=>20];
        $enhancedTarget = applicationEnhancedResistanceTarget($armored,$effects,'scene-one');
        requireTactical(onlineTypedDamageSummary(100,$enhancedTarget,'physical')['finalDamage']===88
            && onlineTypedDamageSummary(100,$enhancedTarget,'magical')['finalDamage']===88
            && onlineTypedDamageSummary(100,$enhancedTarget,'ignore')['finalDamage']===100, 'Lightning amplifies remaining physical and magical damage only');
        requireTactical(onlineTypedDamageSummary(100,$enhancedTarget,'fire')['finalDamage']===120,
            'Fire receives the elemental penalty without a second +10% amplifier');
        $arvin = ['percent'=>50,'armorStacking'=>'add','damageTypes'=>['physical']];
        $strikes = onlineRollAttackDamage(['damageFormula'=>'100','damageType'=>'physical','damageRepetitions'=>2,'sceneId'=>'scene-one'],$armored,null,$effects);
        requireTactical(applicationMitigateGuardedDamage(176,[$arvin],[...$strikes['damage'],'damageType'=>'physical'])['damage']===66,
            'Arvin absorbs each strike, then lightning amplifies its remaining damage');
        $pausedBuffs = applicationAdvanceAttackEnhancements($susceptibility,'scene-one',$offTurn,['active'=>false]);
        requireTactical(count($pausedBuffs)===4 && $pausedBuffs[0]['remainingTurns']===5, 'Lightning keeps its remaining duration when combat ends');
        for ($turn=1;$turn<=2;$turn++) {
            $advance = runCommand($db,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance',
                'arguments'=>['requestId'=>'lightning-manual-turn-'.$turn.'-test']],true);
            requireTactical($advance->status===200, 'A free turn advances both Lightning axes: '.json_encode($advance->body));
        }
        $target = $db->payload('token:scene-one:token-monster');
        requireTactical(!in_array('Aveuglé',$target['conditions'],true)
            && applicationHasMixtureLightning($target,$db->payload('activity'),'scene-one'), 'Blindness expires before the remaining vulnerability');
        foreach ([false, true] as $stream) {
            [$visuals] = $lightningVisuals($db, $stream);
            requireTactical($visuals == array_fill_keys($affected, [3]),
                'Foudre keeps its vulnerability visual after the standard blindness status expires');
        }
    } elseif ($outcomeId==='corrosive-catalyst') {
        $target = $db->payload('token:scene-one:token-monster');
        $state = $db->payload('activity');
        $impact = $state['abilityCueEvents'][0] ?? [];
        $spell = $impact['completionCue']['spell'] ?? [];
        requireTactical(count($state['abilityCueEvents'] ?? []) === 1 && ($impact['id'] ?? '') === 'mixture-impact-'.$mixtureId
            && ($impact['sourceTokenId'] ?? '') === 'token-player' && ($spell['presetId'] ?? '') === 'mania-molecular-acid'
            && $spell['placement'] === 'target' && $spell['radiusCells'] === 1 && $spell['followAnchor'] === true
            && $spell['anchorTokenId'] === $target['id'] && $spell['targetPoint'] === ['x'=>$target['x'],'y'=>$target['y']]
            && $impact['expiresAt'] - $impact['createdAt'] === 5700,
            'Acid administration emits only one visual impact at the original target snapshot');
        requireTactical(applicationSpellVisual([...$spell,'anchorTokenId'=>'']) === null
            && applicationSpellVisual([...$spell,'followAnchor'=>false]) === null
            && applicationSpellVisual([...$spell,'radiusCells'=>2]) === null,
            'Acid rejects free positions and guarantees its intended target attachment');
        $visibleAcid = domainsToApplicationState($db->domains, $db->revision);
        $removedAcid = $visibleAcid;
        $removedAcid['map']['tokens'] = array_values(array_filter($removedAcid['map']['tokens'],
            static fn(array $token): bool => $token['id'] !== $target['id']));
        $visualActors = static function (array $view): array {
            $tokens = [];
            foreach ($view['map']['tokens'] as $token) foreach ($token['buffVisuals'] ?? [] as $buff) {
                if (($buff['skin'] ?? '') === 'mixture-molecular-acid') $tokens[] = $token['id'];
            }
            return $tokens;
        };
        foreach ([false, true] as $stream) {
            $viewer = ['id'=>'account-player','display_name'=>'Joueur'];
            $visible = publicPlayerState($visibleAcid,$viewer,[],$stream);
            requireTactical(array_column($visible['abilityCueEvents'],'id') === [$impact['id']] && $visualActors($visible) === [$target['id']],
                'Player and Stream see the Acid impact and only the debuffed pawn');
            $removed = publicPlayerState($removedAcid,$viewer,[],$stream);
            requireTactical($removed['abilityCueEvents'] === [] && $visualActors($removed) === [],
                'Removing the target drops the temporary impact and its armor marker from Player and Stream');
        }
        requireTactical(applicationEnhancementVisualSkin(['abilityId'=>'other-acid','mode'=>'molecular-acid']) === []
            && applicationEnhancementVisualSkin(['abilityId'=>XAR_MIXTURE_ACID_ID,'mode'=>'stats']) === [],
            'Only canonical molecular acid gets the persistent visual');
        $roll = $state['rolls'][0];
        $afterArmor = (int)round($roll['total']*.8);
        $firstDamage = $afterArmor - (int)round($afterArmor/2);
        requireTactical($roll['formula']==='10d10+25'&&$roll['damageDiceCount']===10&&$roll['summedDamageDice']===true
            &&$resolved->body['damage']===$firstDamage&&$target['hp']===200-$firstDamage,
            'Molecular acid hits with the original physical armor and guard before acid removes the armor');
        $acid = array_values(array_filter($state['attackEnhancements'],static fn(array $effect):bool=>($effect['mode']??'')==='molecular-acid'));
        requireTactical(count($acid)===1&&applicationHasMolecularAcid($target,$state,'scene-one')
            && applicationAdvanceAttackEnhancements($acid,'scene-one',[],[],true)===$acid
            && applicationAdvanceAttackEnhancements($acid,'scene-one',$offTurn,['active'=>false])===[],
            'The molecular debuff persists through free turns and ends with combat');
        $previous = [...$offTurn,'order'=>['token-monster','token-player']];
        $advancing = $acid;
        for ($round=2;$round<=7;$round++) {
            $current = [...$previous,'round'=>$round,'turnSerial'=>$round*2,'currentIndex'=>0];
            $advancing = applicationAdvanceAttackEnhancements($advancing,'scene-one',$previous,$current);
            $previous = $current;
        }
        requireTactical($advancing===$acid, 'Six real target turns do not expire molecular acid in active combat');
        $armorless = applicationEnhancedResistanceTarget($target,$state,'scene-one');
        requireTactical(onlineTypedDamageSummary(100,$armorless,'physical')['finalDamage']===100
            && onlineTypedDamageSummary(100,$armorless,'magical')['finalDamage']===80
            && onlineTypedDamageSummary(100,[...$armorless,'resistanceBonuses'=>['physical'=>-40]],'physical')['finalDamage']===120,
            'The strip caps positive physical resistance at zero and keeps other or negative resistance');
        $mixed = onlineRollAttackDamage(['sceneId'=>'scene-one','damageComponents'=>[
            ['type'=>'physical','formula'=>'100'],['type'=>'magical','formula'=>'100'],['type'=>'fire','formula'=>'100'],
        ]],[],null,$state,$target);
        requireTactical(array_column($mixed['damage']['components'],'rawDamage')===[80,100,100],
            'The weakened effective attacker loses twenty percent on its physical component only');
    } elseif ($outcome['polarity']==='positive') {
        requireTactical(($resolved->body['healing']??0)>0&&$db->payload('token:scene-one:token-monster')['hp']===40, 'Instant healing applies only to allies');
    } else {
        requireTactical(($resolved->body['damage']??0)>0&&$db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp']===10, 'Destructive results damage enemies without damaging allies or self');
    }
}

$db = mixtureFixture(5);
$heal = runCommand($db,'ability.use',['requestId'=>'mixture-immune-spell-test','sceneId'=>'scene-one','layerId'=>'ground',
    'sourceTokenId'=>'token-player','targetTokenId'=>'token-gohachu','abilityId'=>'mixture-test-healing']);
requireTactical($heal->status===409&&$heal->body['code']==='traditional_healing_only'
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['mana']===5, 'Ordinary magical healing rejects the immune target without paying');
$stockBefore = $db->payload('items');
$legacyPotion = runCommand($db,'item.consume',['sceneId'=>'scene-one','tokenId'=>'token-player','targetTokenId'=>'token-gohachu',
    'characterId'=>MIXTURE_TEST_MANIA,'itemId'=>'potion-spare','requestId'=>'mixture-immune-potion-test','expectedItemRevision'=>1],true);
requireTactical($legacyPotion->status===409 && str_contains($legacyPotion->getMessage(), 'Circuit magique détruit')
    && $db->payload('character:character-gohachu')['resources']['hp']===10 && $db->payload('items')===$stockBefore,
    'Pure healing cannot restore Gohachu’s HP or consume Mania’s potion: '.json_encode($legacyPotion->body));
$manual = runCommand($db,'token.resource.adjust',['requestId'=>'mixture-immune-manual-test','sceneId'=>'scene-one','tokenId'=>'token-gohachu',
    'resource'=>'hp','delta'=>8],true);
requireTactical($manual->status===200&&$db->payload('character:character-gohachu')['resources']['hp']===18, 'Traditional/manual healing remains available to Gohachu: '.json_encode($manual->body));

$identity = ['role'=>'gm'];
$activeEffect = ['version'=>1,'effects'=>[['kind'=>'heal-max-die','percent'=>20]]];
$state = ['activeSceneId'=>'scene-one','characters'=>[]];
$recipient = $db->payload('character:character-gohachu');
$result = applicationApplyActiveItem($state,['id'=>'potion','kind'=>'potion','name'=>'Potion forte','active'=>$activeEffect],$recipient,null,$identity,[
    'rollDie'=>static function (): never { throw new RuntimeException('Potion healing is blocked before rolling'); },
]);
requireTactical($result['healing']===0&&$recipient['resources']['hp']===18, 'Configured healing potion respects Gohachu’s restriction');
$result = applicationApplyActiveItem($state,['id'=>'bandage','kind'=>'object','name'=>'Bandage','active'=>$activeEffect],$recipient,null,$identity,[
    'rollDie'=>static fn(): array=>['total'=>6],
]);
requireTactical($result['healing']===6&&$recipient['resources']['hp']===24, 'Medical items remain eligible to heal Gohachu');

$db = mixtureFixture();
$mixtureId = mixtureSeedPending($db,'regenerative-serum');
$source = $db->payload('token:scene-one:token-gohachu');
$source['conditions'] = $source['conditionsBase'] = ['Empoisonné','Motivé','Invisible','Pétrifié'];
$db->put('token:scene-one:token-gohachu',$source);
$gohachu = $db->payload('character:character-gohachu');
$gohachu['conditions'] = $source['conditions'];
$db->put('character:character-gohachu',$gohachu);
$dose = ['action'=>'resolve','mixtureId'=>$mixtureId,'targetTokenId'=>'token-gohachu','requestId'=>'mixture-serum-gohachu-dose'];
$resolve = mixtureCommand($db,$dose);
$state = $db->payload('activity');
$target = $db->payload('token:scene-one:token-gohachu');
requireTactical($resolve->status===200&&$resolve->body['healing']===0
    && $target['conditions']===['Motivé','Invisible']&&applicationHasAllHarmImmunity($target,$state,'scene-one'),
    'Gohachu receives purge and protection while keeping positive conditions and current HP');
$serumImpact = $state['abilityCueEvents'][0] ?? [];
$serumSpell = $serumImpact['completionCue']['spell'] ?? [];
requireTactical(count($state['abilityCueEvents'] ?? []) === 1 && ($serumImpact['id'] ?? '') === 'mixture-impact-'.$mixtureId
    && ($serumImpact['sourceTokenId'] ?? '') === 'token-player' && ($serumSpell['presetId'] ?? '') === 'mania-invincibility-shell'
    && $serumSpell['placement'] === 'target' && $serumSpell['radiusCells'] === 1 && $serumSpell['followAnchor'] === true
    && $serumSpell['anchorTokenId'] === $target['id'] && $serumSpell['targetPoint'] === ['x'=>$target['x'],'y'=>$target['y']]
    && $serumImpact['expiresAt'] - $serumImpact['createdAt'] === 5300,
    'Invincibility emits its targeted impact at administration even with the Gohachu healing restriction');
requireTactical(applicationSpellVisual([...$serumSpell,'anchorTokenId'=>'']) === null
    && applicationSpellVisual([...$serumSpell,'followAnchor'=>false]) === null
    && applicationSpellVisual([...$serumSpell,'radiusCells'=>2]) === null,
    'The invincibility cue requires a real target anchor at the prescribed radius');
requireTactical((mixtureCommand($db,$dose)->body['deduplicated'] ?? false)
    && $db->payload('activity')['abilityCueEvents'] === $state['abilityCueEvents'], 'Retrying a dose does not emit a second impact');
foreach (['physical','magical','fire','poison','ignore'] as $damageType) {
    $damage = onlineRollAttackDamage(['damageFormula'=>'80','damageType'=>$damageType,'sceneId'=>'scene-one'],$target,null,$state);
    requireTactical($damage['damage']['finalDamage']===0, 'Invincibility blocks '.$damageType.' damage');
}
$impact = runCommand($db,'token.resource.adjust',['requestId'=>'mixture-immune-impact-test','sceneId'=>'scene-one','tokenId'=>'token-gohachu',
    'resource'=>'hp','delta'=>-8,'impactDamage'=>true],true);
requireTactical($impact->status===200&&$db->payload('character:character-gohachu')['resources']['hp']===10, 'Damage-type adjustments respect invincibility');
$correction = runCommand($db,'token.resource.adjust',['requestId'=>'mixture-manual-correction','sceneId'=>'scene-one','tokenId'=>'token-gohachu',
    'resource'=>'hp','delta'=>-1],true);
requireTactical($correction->status===200&&$db->payload('character:character-gohachu')['resources']['hp']===9, 'Explicit GM correction is available during invincibility');

$protected = static function (MemoryConnection $db): array {
    $target = $db->payload('token:scene-one:token-gohachu');
    $activity = $db->payload('activity');
    $rules = applicationElementalResistanceTarget($target, $activity, 'scene-one');
    return [applicationHasMixtureDamageImmunity($target, $activity, 'scene-one'),
        applicationElementalConditionSuppressed($rules, 'Paralysé'),
        onlineRollAttackDamage(['damageFormula'=>'4','damageType'=>'ignore','sceneId'=>'scene-one'], $target, null, $activity)['damage']['finalDamage']];
};
for ($turn = 1; $turn <= 5; $turn++) {
    $free = runCommand($db,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance',
        'arguments'=>['requestId'=>'mixture-serum-free-'.$turn]],true);
    requireTactical($free->status===200&&$protected($db)===[$turn<2,$turn<5,$turn<2?0:4],
        'Free turns expire the damage and condition immunities independently: '.json_encode($free->body));
}

$combatDb = mixtureFixture();
$serumClock = ['active'=>true,'turnsStarted'=>true,'combatId'=>'combat-serum','round'=>1,'turnSerial'=>1,
    'order'=>['token-player','token-gohachu','token-monster'],'currentIndex'=>0];
$combatDb->put('initiative:scene-one', $serumClock);
$serum = mixtureSeedPending($combatDb, 'regenerative-serum');
$given = mixtureCommand($combatDb, ['action'=>'resolve','mixtureId'=>$serum,'targetTokenId'=>'token-gohachu']);
requireTactical($given->status===200&&$protected($combatDb)===[true,true,0],
    'The caster can protect a different initiative participant: '.json_encode($given->body));
foreach ([[1,1,2],[1,2,3],[2,0,4],[2,1,5]] as [$round,$index,$serial]) {
    $next = [...$serumClock,'currentIndex'=>$index,'round'=>$round,'turnSerial'=>$serial];
    $advanced = mixtureNativePatch($combatDb, ['initiative:scene-one'=>$next]);
    requireTactical($advanced->status===200&&$protected($combatDb)===[$serial<5,true,$serial<5?0:4],
        'Damage reopens exactly after the caster’s next turn, not after the target’s: '.json_encode($advanced->body));
}
$afterDamage = runCommand($combatDb,'token.resource.adjust',['requestId'=>'mixture-serum-damage-after-window','sceneId'=>'scene-one',
    'tokenId'=>'token-gohachu','resource'=>'hp','delta'=>-2,'impactDamage'=>true],true);
requireTactical($afterDamage->status===200&&$combatDb->payload('character:character-gohachu')['resources']['hp']===8,
    'A real damage adjustment applies after the damage guard, with the status guard still active');
$item = ['id'=>'mixture-serum-test-adverse-item','name'=>'Fiole de contrôle','kind'=>'object',
    'active'=>['version'=>1,'targeting'=>['mode'=>'single','rangeCells'=>8],'effects'=>[
        ['kind'=>'damage','components'=>[['type'=>'ignore','formula'=>'3']]],
        ['kind'=>'dot','label'=>'Poison lent','formula'=>'2','family'=>'poison','damageType'=>'ignore','turns'=>3],
        ['kind'=>'condition','rider'=>['label'=>'Paralysé','turns'=>2,'blocksActions'=>true]],
    ]]];
$createdItem = runCommand($combatDb,'item.template.create',['requestId'=>'mixture-serum-test-model','template'=>$item],true);
requireTactical($createdItem->status===200, 'Native mixed item model: '.json_encode($createdItem->body));
$spawnedItem = runCommand($combatDb,'item.spawn',['requestId'=>'mixture-serum-test-spawn','templateId'=>$item['id'],'itemId'=>'mixture-serum-item-copy',
    'location'=>['kind'=>'inventory','characterId'=>MIXTURE_TEST_MANIA]],true);
requireTactical($spawnedItem->status===200, 'Native mixed item spawn: '.json_encode($spawnedItem->body));
$itemHit = runCommand($combatDb,'item.activate',['sceneId'=>'scene-one','itemId'=>'mixture-serum-item-copy','expectedItemRevision'=>1,
    'tokenId'=>'token-player','characterId'=>MIXTURE_TEST_MANIA,'targetTokenId'=>'token-gohachu','opposed'=>false,'requestId'=>'mixture-serum-item-test-hit'],true);
requireTactical($createdItem->status===200 && $spawnedItem->status===200 && $itemHit->status===200
    && $combatDb->payload('character:character-gohachu')['resources']['hp']===5
    && ($combatDb->payload('activity')['damageOverTime'] ?? [])===[] && ($combatDb->payload('devices')['timedConditions'] ?? [])===[],
    'A mixed item applies its direct damage but cannot apply poison or paralysis: '.json_encode($itemHit->body));
$largeImpact = runCommand($combatDb,'token.resource.adjust',['requestId'=>'mixture-serum-large-impact','sceneId'=>'scene-one',
    'tokenId'=>'token-gohachu','resource'=>'hp','delta'=>-50,'impactDamage'=>true],true);
requireTactical($largeImpact->status===200 && $combatDb->payload('character:character-gohachu')['resources']['hp']===-45
    && array_filter($combatDb->payload('activity')['damageOverTime'] ?? [], 'applicationIsImpactBleeding')===[],
    'A large hit can do damage without applying the protected target’s impact bleeding');

$offTurnDb = mixtureFixture();
$offTurnClock = [...$serumClock,'currentIndex'=>2];
$offTurnDb->put('initiative:scene-one', $offTurnClock);
$offTurnCharge = mixtureSeedPending($offTurnDb, 'regenerative-serum');
$offTurnDose = mixtureCommand($offTurnDb, ['action'=>'resolve','mixtureId'=>$offTurnCharge,'targetTokenId'=>'token-gohachu'],true,'account-gm');
requireTactical($offTurnDose->status===200&&$protected($offTurnDb)===[true,true,0],
    'An off-turn administration begins shielding immediately: '.json_encode($offTurnDose->body));
$plans = $offTurnDb->payload('activity')['attackEnhancements'];
$short = array_values(array_filter($plans, 'applicationIsMixtureDamageProtection'))[0];
requireTactical($short['remainingTurns']===1&&$short['lastTargetRound']===0
    && $short['casterTokenId']==='token-player'&&$short['targetTokenId']==='token-gohachu',
    'The short protection persists one upcoming caster turn and keeps the recipient separate');
requireTactical($protected($offTurnDb)===[true,true,0], 'Re-reading the stored guard does not advance it');
$nextOwn = [...$serumClock,'round'=>2,'turnSerial'=>2];
$nextTarget = [...$nextOwn,'currentIndex'=>1,'turnSerial'=>3];
$entered = applicationAdvanceAttackEnhancements($plans,'scene-one',$offTurnClock,$nextOwn);
requireTactical($entered===$plans, 'The guard remains active across the entire next turn');
$rewound = applicationAdvanceAttackEnhancements($entered,'scene-one',$nextOwn,[...$nextTarget,'rewoundTurnSerial'=>3]);
requireTactical($rewound===$entered, 'Rewound clocks cannot consume the caster’s shield');
$delay = applicationAdvanceAttackEnhancements($entered,'scene-one',[...$nextOwn,'currentIndex'=>-1],$nextTarget);
requireTactical(applicationHasMixtureDamageImmunity($offTurnDb->payload('token:scene-one:token-gohachu'),
    ['attackEnhancements'=>$delay],'scene-one'), 'Delaying does not complete the shielded caster’s turn');
$lostCaster = applicationAdvanceAttackEnhancements([$short],'scene-one',
    [...$serumClock,'order'=>['token-monster'],'currentIndex'=>0],
    [...$serumClock,'order'=>['token-monster'],'currentIndex'=>0,'round'=>2,'turnSerial'=>2]);
requireTactical($lostCaster===[], 'A caster missing from initiative cannot leave a permanent shield');
$shared = [...$short,'holder'=>'character:shared','targetTokenId'=>'recipient'];
$sameSheetAlias = ['id'=>'other-copy','characterId'=>'shared'];
requireTactical(applicationTransferAttackEnhancements([$shared],$sameSheetAlias,'scene-one','scene-two',[])===[$shared],
    'A different copy of the recipient sheet cannot remove the linked shield');
requireTactical(applicationTransferAttackEnhancements([$shared],[...$sameSheetAlias,'id'=>'recipient'],'scene-one','scene-two',[])===[],
    'Moving the protected token to another scene ends its caster-bound shield');
$paused = applicationAdvanceAttackEnhancements($plans,'scene-one',$offTurnClock,['active'=>false]);
requireTactical(count($paused)===2 && array_column($paused,'combatId')===['',''],
    'The remaining protections can continue on the free turn clock after combat');
$longOnly = array_values(array_filter($plans, static fn($effect): bool => !applicationIsMixtureDamageProtection($effect)));
$oldActivity = [...$offTurnDb->payload('activity'),'attackEnhancements'=>$longOnly];
$offTurnDb->put('activity', $oldActivity);
requireTactical($protected($offTurnDb)===[false,true,4], 'A legacy protection keeps status immunity without reviving a damage duration');
$poisonProbe = onlineRollAttackDamage(['damageFormula'=>'4','damageType'=>'poison','sceneId'=>'scene-one'],
    $offTurnDb->payload('token:scene-one:token-gohachu'), null, $oldActivity);
requireTactical($poisonProbe['damage']['finalDamage']===4
    && $poisonProbe['damage']['elementalResistancePercent']===0,
    'Negative effect immunity does not invent damage resistance to direct poison');

$knockoutAcid = mixtureFixture();
$targetKey = 'character:character-gohachu';
$targetSheet = $knockoutAcid->payload($targetKey);
$targetSheet['resources']['hp'] = 1;
$targetSheet['resources']['maxHp'] = 2000;
$knockoutAcid->put($targetKey, $targetSheet);
$actorKey = 'character:'.MIXTURE_TEST_MANIA;
$knockoutAcid->put($actorKey,[...$knockoutAcid->payload($actorKey),'friendlyFire'=>true]);
$targetKey = 'token:scene-one:token-gohachu';
$knockoutAcid->put($targetKey,synchronizeOnlineCharacterToken($knockoutAcid->payload($targetKey),$targetSheet));
$koMixture = mixtureSeedPending($knockoutAcid,'corrosive-catalyst');
$koResult = mixtureCommand($knockoutAcid,['action'=>'resolve','mixtureId'=>$koMixture,'targetTokenId'=>'token-gohachu']);
$koTarget = $knockoutAcid->payload($targetKey);
$koCue = $knockoutAcid->payload('activity')['abilityCueEvents'][0] ?? [];
requireTactical($koResult->status === 200 && $koTarget['hp'] <= 0 && !onlineTokenIsDead($koTarget,true)
    && ($koCue['id'] ?? '') === 'mixture-impact-'.$koMixture
    && ($koCue['completionCue']['spell']['anchorTokenId'] ?? '') === $koTarget['id'],
    'An Acid hit that knocks the victim out still has its one-shot anchored to the victim: '.json_encode($koResult->body));

$fullSerum = mixtureFixture();
$targetKey = 'character:character-gohachu';
$targetSheet = $fullSerum->payload($targetKey);
$targetSheet['resources']['hp'] = $targetSheet['resources']['maxHp'];
$fullSerum->put($targetKey, $targetSheet);
$hiddenPawn = $fullSerum->payload('token:scene-one:token-gohachu');
$fullSerum->put('token:scene-one:token-gohachu',[...$hiddenPawn,'hidden'=>true]);
$serumCharge = mixtureSeedPending($fullSerum,'regenerative-serum');
$serumRequest = ['action'=>'resolve','mixtureId'=>$serumCharge,'targetTokenId'=>'token-gohachu'];
$hiddenDose = mixtureCommand($fullSerum,$serumRequest,true,'account-gm');
requireTactical($hiddenDose->status === 409 && empty($fullSerum->payload('activity')['abilityCueEvents']),
    'A truly hidden target is invalid even for the GM from the caster view');
$fullSerum->put('token:scene-one:token-gohachu',$hiddenPawn);
$targetNormal = $fullSerum->payload('token:scene-one:token-player');
$ownerKey = 'character:'.MIXTURE_TEST_MANIA;
$ownerSheet = $fullSerum->payload($ownerKey);
$ownerSheet['resources']['hp'] = $ownerSheet['resources']['maxHp'];
$fullSerum->put($ownerKey, $ownerSheet);
$fullDose = mixtureCommand($fullSerum,[...$serumRequest,'targetTokenId'=>$targetNormal['id']]);
requireTactical($fullDose->status === 200 && $fullDose->body['healing'] === 0, 'A valid dose is applied at maximum HP');
$serumViewState = domainsToApplicationState($fullSerum->domains, $fullSerum->revision);
$serumCues = array_column($serumViewState['abilityCueEvents'], null, 'id');
$id = 'mixture-impact-'.$serumCharge;
$hiddenSerumView = $serumViewState;
foreach ($hiddenSerumView['map']['tokens'] as &$pawn) if ($pawn['id'] === $targetNormal['id']) $pawn['hidden'] = true;
unset($pawn);
$getSerumSkins = static function (array $view): array {
    $skins = [];
    foreach ($view['map']['tokens'] as $token) foreach ($token['buffVisuals'] ?? [] as $buff) {
        if (in_array($buff['skin'] ?? '', ['mixture-invincibility','mixture-invincibility-damage'],true))
            $skins[$token['id']][$buff['skin']] = $buff['remainingTurns'];
    }
    return $skins;
};
foreach ([false, true] as $stream) {
    $viewer = ['id'=>'account-ally','display_name'=>'Observateur'];
    $view = publicPlayerState($serumViewState, $viewer, [], $stream);
    requireTactical(array_column($view['abilityCueEvents'], null, 'id') === $serumCues && isset($serumCues[$id])
        && $getSerumSkins($view) === [$targetNormal['id']=>['mixture-invincibility'=>5,'mixture-invincibility-damage'=>2]],
        'Player and Stream expose both serum buffs on the correct target and its impact');
    $hiddenView = publicPlayerState($hiddenSerumView, $viewer, [], $stream);
    requireTactical($hiddenView['abilityCueEvents'] === [] && $getSerumSkins($hiddenView) === [],
        'Hiding the anchor removes its impact and status visual for Player and Stream');
}
requireTactical(applicationEnhancementVisualSkin(['abilityId'=>XAR_MIXTURE_INVINCIBILITY_ID,'mode'=>'immunity','family'=>'poison']) === []
    && applicationEnhancementVisualSkin(['abilityId'=>'other-immunity','mode'=>'immunity','family'=>'all-harm']) === [],
    'Ordinary immunities do not get the potion armor');

$db = mixtureFixture();
$records = applicationDomainRecords($db);
$pending = [];
$source = $db->payload('token:scene-one:token-player');
$petrified = onlineExperimentalMixtureExplosion($db,$records,$pending,'scene-one','ground',$source);
$timer = $pending['devices']['payload']['timedConditions'][0];
$source = $pending['token:scene-one:token-player']['payload'];
requireTactical($petrified&&$timer['label']==='Pétrifié'&&$timer['remainingTurns']===3&&$timer['blocksActions']&&$timer['blocksMovement']
    && str_starts_with($timer['id'],'mixture-petrification-'), 'An unstable mixture petrifies its caster for three turns and prevents actions and movement');
$animation = ['id'=>'mixture-petrification-recette','outcomeId'=>'mixture-explosion'];
$map = [...$db->payload('map:scene-one'),'tokens'=>[$source]];
$animated = [];
appendApplicationMixturePreparationCues($animated,$animation,$source,$map,'scene-one','ground','public',$petrified);
appendApplicationMixturePreparationCues($animated,$animation,$source,$map,'scene-one','ground','public',$petrified);
$impact = $animated['abilityCueEvents'][1] ?? [];
$spell = $impact['completionCue']['spell'] ?? [];
requireTactical(count($animated['abilityCueEvents'] ?? [])===2 && ($impact['id'] ?? '')==='mixture-impact-'.$animation['id']
    && ($spell['presetId'] ?? '')==='mania-mixture-petrification' && $spell['placement']==='source'
    && $spell['radiusCells']===1 && $spell['followSource']===true && $spell['sourceTokenId']===$source['id']
    && $spell['source']===['x'=>$source['x'],'y'=>$source['y'],'size'=>$source['size'] ?? 40]
    && $impact['expiresAt']-$impact['createdAt']===5000
    && applicationSpellVisual([...$spell,'followSource'=>false])===null,
    'The successful petrification has a single canonical five-second delivery cue on its caster');
$projectionRecords = array_replace($records, $pending);
$projectionRecords['activity']['payload'] = [...$projectionRecords['activity']['payload'], ...$animated];
$petrifiedSnapshot=domainsToApplicationState($projectionRecords,$db->revision);
foreach ([false,true] as $streamPov) {
    $view = publicPlayerState($petrifiedSnapshot,['id'=>'account-ally'],[],$streamPov);
    $viewCues = array_column($view['abilityCueEvents'],null,'id');
    $viewSource = array_column($view['map']['tokens'],null,'id')[$source['id']] ?? [];
    requireTactical(($viewCues[$impact['id']]['completionCue']['spell'] ?? null)===$spell
        && in_array('Pétrifié',$viewSource['conditions'] ?? [],true), 'The real condition and pawn impact project in the public view');
}
$immuneVisual=[];
appendApplicationMixturePreparationCues($immuneVisual,$animation,$source,$map,'scene-one','ground','public',false);
requireTactical(count($immuneVisual['abilityCueEvents'] ?? [])===1, 'No petrification impact is emitted when the condition was blocked');
$state = onlineAttackEnhancementState($db,$records,$pending,'scene-one');
$armored = [...$source,'armorCategory'=>'medium','armor'=>20];
$effective = applicationEnhancedResistanceTarget($armored,$state,'scene-one');
$physical = onlineRollAttackDamage(['damageFormula'=>'100','damageType'=>'physical','sceneId'=>'scene-one'],$armored,null,$state);
$magic = onlineRollAttackDamage(['damageFormula'=>'100','damageType'=>'magical','sceneId'=>'scene-one'],$source,null,$state);
requireTactical($physical['damage']['armorPercent']===75&&$physical['damage']['finalDamage']===25&&$magic['damage']['finalDamage']===100,
    'Petrification sets physical armor to 75 percent without changing magical damage');
requireTactical(onlineTypedDamageSummary(100,[...$effective,'mixtureAcid'=>true],'physical')['finalDamage']===25
    && onlineTypedDamageSummary(100,$effective,'physical',null,true)['finalDamage']===100
    && onlineTypedDamageSummary(100,$effective,'ignore')['finalDamage']===100,
    'Petrification overrides molecular acid armor but retains explicit armor bypass');
$arvin = ['percent'=>10,'armorStacking'=>'add','damageTypes'=>['physical']];
requireTactical(applicationMitigateGuardedDamage(25,[$arvin],[...$physical['damage'],'damageType'=>'physical'])['damage']===15,
    'Arvin additive mitigation stacks on the fixed 75 percent physical armor');
$lightningTarget = [...$effective,'mixtureLightning'=>true];
$lightning = onlineTypedDamageSummary(100,$lightningTarget,'physical');
requireTactical($lightning['finalDamage']===28
    && applicationMitigateGuardedDamage(28,[$arvin],[...$lightning,'damageType'=>'physical'])['damage']===17,
    'Blinding lightning still amplifies actual physical damage after fixed armor and Arvin guard');
$reflected = applicationReflectedDamageBasis($physical['damage'],'physical',100,$lightningTarget);
requireTactical($reflected['finalDamage']===110,
    'Reflected damage bypasses the fixed physical armor and recalculates lightning vulnerability');
$strikes = onlineRollAttackDamage(['damageFormula'=>'3','damageType'=>'physical','damageRepetitions'=>2,'sceneId'=>'scene-one'],$armored,null,$state);
requireTactical($strikes['damage']['finalDamage']===2&&count($strikes['damage']['components'])===2
    &&applicationMitigateGuardedDamage(2,[[...$arvin,'percent'=>20]],[...$strikes['damage'],'damageType'=>'physical'])['damage']===0,
    'Repeated physical hits keep their fixed armor for per-strike guard and rounding');

$db = mixtureFixture();
$fieldState = domainsToApplicationState(applicationDomainRecords($db), $db->revision);
$source = $db->payload('token:scene-one:token-player');
$clock = ['active'=>true,'turnsStarted'=>true,'combatId'=>'combat-mixture-field','round'=>1,'turnSerial'=>1,
    'currentIndex'=>0,'order'=>['token-player','token-monster']];
$fieldDevices = dsEmpty();
$field = applicationCreateMixtureField($fieldDevices,'scene-one','ground',$source,['x'=>26,'y'=>50],$clock,'mixture-clock-proof','Feu grégeois','alchemical-fire');
$enemyIndex = findEntryIndex($fieldState['map']['tokens'],'token-monster');
$fieldState['map']['tokens'][$enemyIndex]['x'] = 95;
$fieldEffects = [];
$second = [...$clock,'currentIndex'=>1,'turnSerial'=>2];
$field = applicationAdvanceMixtureField($field,$fieldState,$clock,$second,[],$fieldEffects);
$fieldState['map']['tokens'][$enemyIndex]['x'] = 26;
$again = [...$second,'turnSerial'=>4];
$field = applicationAdvanceMixtureField($field,$fieldState,$second,$again,[],$fieldEffects);
requireTactical($fieldEffects===[]&&in_array('unit_token-monster',$field['healedUnitIds'],true), 'Starting outside the field and replaying that turn inside does not give a late tick');
$nextRound = [...$again,'round'=>2,'turnSerial'=>6];
applicationAdvanceMixtureField($field,$fieldState,$again,$nextRound,[],$fieldEffects);
requireTactical(count($fieldEffects)===1&&$fieldEffects[0]['targetTokenId']==='token-monster', 'Starting the next round inside the field gives a single tick');

$db = mixtureFixture();
$stock = $db->payload('items');
$unrelatedCharge = mixtureSeedPending($db,'vital-concentrate');
$negativeRecipe=['action'=>'prepare','polarity'=>'negative','potionItemId'=>'potion-one','requestId'=>'mixture-negative-effect-recipe'];
$prepare = mixtureCommand($db,$negativeRecipe);
requireTactical($prepare->status===200,'The negative mixture can be prepared: '.json_encode($prepare->body));
$mix = $prepare->body['mixture'];
$negativeCues = $db->payload('activity')['abilityCueEvents'];
requireTactical(count($negativeCues)===($mix['outcomeId']==='mixture-irradiation'?2:1)
    && ($mix['outcomeId']!=='mixture-irradiation' || ($negativeCues[1]['id']==='mixture-impact-'.$mix['id']
        && ($negativeCues[1]['completionCue']['spell']['presetId'] ?? '')==='mania-irradiation-exposure'))
    && (mixtureCommand($db,$negativeRecipe)->body['deduplicated'] ?? false)
    && $db->payload('activity')['abilityCueEvents']===$negativeCues,
    'Only irradiation adds exposure to the preparation and the same request never re-emits it');
$laterCharge = mixtureSeedPending($db,'caustic-reaction');
if ($mix['outcomeId']!=='mixture-irradiation') {
    $resolve = mixtureCommand($db,['action'=>'resolve','mixtureId'=>$mix['id'],...($mix['outcomeId']==='corrosive-catalyst'
        ? ['targetTokenId'=>'token-monster'] : ['targetPoint'=>['x'=>26,'y'=>50]])]);
    requireTactical($resolve->status===200,'The actual negative outcome resolves: '.json_encode($resolve->body));
} else {
    requireTactical($prepare->body['resolved']===true&&$prepare->body['prepared']===false
        && array_column($db->payload('token:scene-one:token-player')['experimentalMixtureCharges'],'id')===[$unrelatedCharge,$laterCharge], 'Offensive failure resolves without a target prompt and preserves other charges');
}
$trace = $db->payload('activity')['combatActions'];
requireTactical(count($trace)===1&&in_array('mixture:'.$mix['id'],$trace[0]['aliases'],true), 'Preparation and completion share exactly one undo history entry');
$undone = runCommand($db,'action.undo',['requestId'=>'mixture-complete-undo-test','actionId'=>$trace[0]['actionIds'][0]],true,'account-gm');
requireTactical($undone->status===200&&$db->payload('character:'.MIXTURE_TEST_MANIA)['fatigue']['current']===0
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['mana']===60
    && $db->payload('token:scene-one:token-monster')['hp']===40
    && array_column($db->payload('token:scene-one:token-player')['experimentalMixtureCharges'],'id')===[$unrelatedCharge,$laterCharge]
    && array_column(array_column($db->payload('items')['instances'],'location'),'kind')===array_column(array_column($stock['instances'],'location'),'kind'),
    'Undo restores both ingredients and the complete effect without rearming the mixture: '.json_encode($undone->body));

$db = mixtureFixture();
$source = $db->payload('token:scene-one:token-player');
$sheet = $db->payload('character:'.MIXTURE_TEST_MANIA);
$sheet['abilities'][] = ['id'=>'mixture-acid-physical-ability','name'=>'Coup de recette','effect'=>'damage','formula'=>'100',
    'damageType'=>'physical','castingStatId'=>'','rangeCells'=>8];
$db->put('character:'.MIXTURE_TEST_MANIA,$sheet);
$target = $db->payload('token:scene-one:token-monster');
$target['hp'] = $target['maxHp'] = 250;
$db->put('token:scene-one:token-monster',$target);
$clock = [...$offTurn,'order'=>['token-player','token-monster']];
$db->put('initiative:scene-one',$clock);
$activity = $db->payload('activity');
applicationActivateAttackEnhancement($activity, ['id'=>XAR_MIXTURE_ACID_ID,'name'=>'Acide moléculaire',
    'attackEnhancement'=>['mode'=>'molecular-acid','turns'=>1]],$target,'scene-one',$clock,'mixture-acid-attacker-proof',$source);
$db->put('activity',$activity);
$attacked = runCommand($db,'token.attack',['requestId'=>'mixture-acid-ordinary-attack-test','sceneId'=>'scene-one',
    'sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','attackKind'=>'ability','attackId'=>'mixture-acid-physical-ability','opposed'=>false]);
requireTactical($attacked->status===200&&$attacked->body['attack']['appliedDamage']===80
    && $db->payload('token:scene-one:token-monster')['hp']===170, 'A real native physical ability is reduced by the acid effect on its caster: '.json_encode($attacked->body));

$irradiation = applicationExperimentalMixtureOutcomes()['mixture-irradiation'];
$identity = ['id'=>'account-player','display_name'=>'Mania','effective_mode'=>'player','permanent_role'=>'player'];
foreach ([[40,7,4],[300,7,30],[300,42,126],[101,50,51]] as [$maximum,$face,$damage]) {
    $example = mixtureFixture();
    $sheetKey = 'character:'.MIXTURE_TEST_MANIA;
    $sheet = $example->payload($sheetKey);
    $sheet['resources']['maxHp'] = $maximum;
    $sheet['resources']['hp'] = $maximum-10;
    $example->put($sheetKey,$sheet);
    $records = applicationDomainRecords($example);
    $pending = [];
    $source = $example->payload('token:scene-one:token-player');
    $actual = onlineExperimentalMixtureIrradiation($example,$records,$pending,$example->payload('table'),$identity,'scene-one',
        'ground',$source,[...$irradiation,'formula'=>(string)$face]);
    $roll = $pending['activity']['payload']['rolls'][0];
    $resources = $pending[$sheetKey]['payload']['resources'];
    requireTactical($roll['total']===$face
        && str_contains($roll['breakdown'],max(10,$face).' % des PV max · '.$damage.' dégâts appliqués')
        && $actual['damage']===$damage && $resources['hp']===$maximum-10-$damage && $resources['maxHp']===$maximum,
        'Irradiation applies the journaled percentage to linked max HP with a 10 percent floor');
}
requireTactical($irradiation['pulseFormula']==='1d10', 'Pulses roll an independent d10 percentage of each target maximum');
$exposureVisual=[];
$visualSource=['id'=>'token-player','layerId'=>'ground','x'=>18,'y'=>50,'size'=>45];
appendApplicationMixturePreparationCues($exposureVisual,['id'=>'mixture-exposure-recette','outcomeId'=>'mixture-irradiation'],
    $visualSource,['tokens'=>[$visualSource]],'scene-one','ground','public',false);
$exposureCue=$exposureVisual['abilityCueEvents'][1];
$exposureSpell=$exposureCue['completionCue']['spell'];
requireTactical($exposureSpell['presetId']==='mania-irradiation-exposure' && $exposureSpell['placement']==='source'
    && $exposureSpell['radiusCells']===1 && $exposureSpell['followSource']===true && $exposureSpell['sourceTokenId']==='token-player'
    && $exposureCue['expiresAt']-$exposureCue['createdAt']===4800
    && applicationSpellVisual([...$exposureSpell,'followSource'=>false])===null,
    'The exposure cue follows the actual caster with the shared 4.8-second delivery window');
foreach ([[40,1,0],[300,1,3],[305,10,31]] as [$maximum,$face,$damage]) {
    $example = mixtureFixture();
    $sheetKey = 'character:character-gohachu';
    $sheet = $example->payload($sheetKey);
    $sheet['resources']['maxHp'] = $sheet['resources']['hp'] = $maximum;
    $example->put($sheetKey,$sheet);
    $records = applicationDomainRecords($example);
    $pending = [];
    $target = $example->payload('token:scene-one:token-gohachu');
    $applied = onlineApplyMixtureDamage($example,$records,$pending,'scene-one',$target,'ignore',$face,[],true,minimumHpPercent:0);
    $resources = $pending[$sheetKey]['payload']['resources'] ?? $sheet['resources'];
    requireTactical(($applied['appliedDamage'] ?? 0)===$damage && $resources['hp']===$maximum-$damage,
        'A pulse uses its own target maximum with normal rounding and no self-exposure floor');
}

$db = mixtureFixture();
$enemyMaximum = 1000;
$allyMaximum = 400;
foreach ([MIXTURE_TEST_MANIA,'character-gohachu'] as $holder) {
    $sheet = $db->payload('character:'.$holder);
    $sheet['resources']['hp'] = $sheet['resources']['maxHp'] = $holder === MIXTURE_TEST_MANIA ? 100 : $allyMaximum;
    $db->put('character:'.$holder,$sheet);
}
foreach (['token-monster','token-monster-two'] as $id) {
    $target = $db->payload('token:scene-one:'.$id);
    $target['hp'] = $target['maxHp'] = $id === 'token-monster' ? $enemyMaximum : 500;
    $target['armorCategory'] = $target['magicArmorCategory'] = 'special';
    $target['armor'] = $target['magicArmor'] = 100;
    $db->put('token:scene-one:'.$id,$target);
}
$source = $db->payload('token:scene-one:token-player');
$db->put('token:scene-one:token-mania-copy',[...$source,'id'=>'token-mania-copy']);
$ally = $db->payload('token:scene-one:token-gohachu');
$db->put('token:scene-one:token-gohachu-copy',[...$ally,'id'=>'token-gohachu-copy']);
$list = $db->payload('token-index:scene-one');
$list['order'] = [...$list['order'],'token-mania-copy','token-gohachu-copy'];
$db->put('token-index:scene-one',$list);
$records = applicationDomainRecords($db);
$pending = [];
$exposure = onlineExperimentalMixtureIrradiation($db,$records,$pending,$db->payload('table'),$identity,'scene-one','ground',$source,$irradiation);
foreach ($pending as $key=>$write) $db->put($key,$write['payload']);
$exposureRoll = $db->payload('activity')['rolls'][0];
requireTactical($exposureRoll['total']>=1 && $exposureRoll['total']<=50 && $exposure['damage']===max(10,$exposureRoll['total'])
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp']===100-$exposure['damage']
    && $exposureRoll['formula']==='1d50'
    && empty($db->payload('activity')['damageOverTime'])
    && $db->payload('token:scene-one:token-monster')['hp']===$enemyMaximum, 'Irradiation applies one raw exposure only to Mania on activation');
$stored = $db->payload('activity')['attackEnhancements'][0];
requireTactical($stored['remainingTurns']===5 && $stored['mode']==='mixture-irradiation', 'A living exposed Mania gets five turns of carried irradiation');
$otherPawn = $db->payload('token:scene-one:token-mania-copy');
requireTactical(applicationTransferAttackEnhancements([$stored], $otherPawn, 'scene-one', 'scene-empty', []) === [$stored],
    'Another linked pawn cannot take the irradiation along a passage');
$movedIrradiation = applicationTransferAttackEnhancements([$stored], $source, 'scene-one', 'scene-empty', [])[0];
requireTactical($movedIrradiation['sceneId'] === 'scene-empty' && $movedIrradiation['targetTokenId'] === $source['id']
    && $movedIrradiation['remainingTurns'] === 5,
    'The actual exposed pawn carries the remaining pulses through a passage');
$state = domainsToApplicationState(applicationDomainRecords($db), $db->revision);
foreach ([false,true] as $streamPov) {
    $view = array_column(publicPlayerState($state,['id'=>'account-ally'],[],$streamPov)['map']['tokens'],null,'id');
    requireTactical(in_array('mixture-irradiation',array_column($view['token-player']['buffVisuals'] ?? [],'skin'),true)
        && !in_array('mixture-irradiation',array_column($view['token-mania-copy']['buffVisuals'] ?? [],'skin'),true),
        'The real pawn retains the visible irradiation in player and stream projections, never its linked copy');
}
requireTactical(applicationEnhancementVisualSkin([...$stored,'abilityId'=>'my-other-mixture'])===[]
    && applicationEnhancementVisualSkin([...$stored,'mode'=>'stats'])===[], 'The persistent irradiation skin requires the exact mode and ability ID');
$events = [];
$own = ['active'=>true,'turnsStarted'=>true,'order'=>['token-player','token-monster'],'currentIndex'=>0,'round'=>1,'combatId'=>'combat-mixture','turnSerial'=>1];
$other = [...$own,'currentIndex'=>1,'turnSerial'=>2];
applicationAdvanceMixtureIrradiation($state,$own,$other,[],$events);
$hitIds = $events[0]['targetTokenIds'];
requireTactical(count($events)===1 && $state['attackEnhancements'][0]['remainingTurns']===4
    && in_array('token-monster',$hitIds,true) && in_array('token-gohachu',$hitIds,true)
    && !in_array('token-gohachu-copy',$hitIds,true) && !in_array('token-mania-copy',$hitIds,true), 'First genuine turn end hits allies and enemies once per sheet and spares all Mania occurrences');
$rewoundExit = [...$other,'turnSerial'=>4,'rewoundTurnSerial'=>4];
applicationAdvanceMixtureIrradiation($state,$own,$rewoundExit,[],$events);
applicationAdvanceMixtureIrradiation($state,$own,[...$other,'turnSerial'=>5],[],$events);
requireTactical(count($events)===1 && $state['attackEnhancements'][0]['remainingTurns']===4, 'Rewinding and replaying the same turn does not pulse twice');
$finished = applicationAdvanceAttackEnhancements($state['attackEnhancements'],'scene-one',$other,['active'=>false]);
requireTactical($finished===$state['attackEnhancements'], 'Ending combat preserves the remaining aura turns');
$state = domainsToApplicationState(applicationDomainRecords($db), $db->revision);
$delayed = [...$own,'order'=>['token-monster','token-player'],'delayedTurnIds'=>['token-player'],'turnSerial'=>2];
[$from,$to] = applicationInitiativeEffectClocks($own,$delayed);
$events = [];
applicationAdvanceMixtureIrradiation($state,$from,$to,[],$events);
requireTactical($events===[] && $state['attackEnhancements'][0]['remainingTurns']===5, 'Deferring Mania does not end her turn');
$resumed = [...$delayed,'currentIndex'=>1,'turnSerial'=>3];
$nextRound = [...$own,'round'=>2,'turnSerial'=>4];
[$from,$to] = applicationInitiativeEffectClocks($resumed,$nextRound);
applicationAdvanceMixtureIrradiation($state,$from,$to,[],$events);
requireTactical(count($events)===1 && $state['attackEnhancements'][0]['remainingTurns']===4, 'The actual end of a resumed delayed turn ticks');
$missingAnchor = $state;
$missingAnchor['map']['tokens'] = array_values(array_filter($missingAnchor['map']['tokens'], static fn(array $token): bool => $token['id'] !== 'token-player'));
$noPulse = [];
applicationAdvanceMixtureIrradiation($missingAnchor,[],[],['manual'=>true],$noPulse);
requireTactical($noPulse===[] && $missingAnchor['attackEnhancements']===[],
    'Removing the exact aura anchor retires it without transferring it to another depiction');
$combatDb = new MemoryConnection(array_column($db->domains,'payload','domain_key'));
$endingDb = new MemoryConnection(array_column($db->domains,'payload','domain_key'));
$endingDb->put('initiative:scene-one',$own);
$endingState = domainsToApplicationState(applicationDomainRecords($endingDb), $endingDb->revision);
$zone = applicationArmorReductionDefinition(['kind'=>'armor-reduction','physical'=>30,'turns'=>5,'scope'=>'zone']);
applicationAppendArmorReductionZone($endingState, ['id'=>'vial','name'=>'Fiole','active'=>['targeting'=>['radiusCells'=>2]]],
    $zone, 0, ['x'=>$ally['x'],'y'=>$ally['y'],'layerId'=>'ground'], 'token-player', ['id'=>static fn()=> 'test-zone']);
$endingDb->put('activity',[...$endingDb->payload('activity'),'attackEnhancements'=>$endingState['attackEnhancements']]);
$durations = static fn()=>array_column($endingDb->payload('activity')['attackEnhancements'],'remainingTurns','abilityId');
$ended = mixtureNativePatch($endingDb, ['initiative:scene-one'=>['active'=>false,'order'=>[],'currentIndex'=>0,'combatId'=>'','turnSerial'=>2]]);
requireTactical($ended->status===200 && $durations()===[XAR_MIXTURE_IRRADIATION_ID=>5,'item-vial'=>5],
    'La clôture du combat conserve les cinq tours de l’irradiation et de la zone fixe.');
$free = runCommand($endingDb,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance',
    'arguments'=>['requestId'=>'irradiation-first-free-turn']],true);
requireTactical($free->status===200 && $durations()===[XAR_MIXTURE_IRRADIATION_ID=>4,'item-vial'=>4],
    'Le premier tour libre consomme un seul tour de chaque effet.');
$combatDb->put('initiative:scene-one',$own);
$pulseIndex = $combatDb->payload('token-index:scene-one');
$pulseTarget = $combatDb->payload('token:scene-one:token-monster');
$pulseCaster = $combatDb->payload('token:scene-one:token-player');
$pulseMap = $combatDb->payload('map:scene-one');
$boundaryX = $pulseCaster['x'] + (3 * $pulseMap['gridSize'] + ($pulseTarget['size'] ?? 40) / 2) * 100 / $pulseMap['naturalWidth'];
$boundaryKey = 'token:scene-one:token-monster-two';
$combatDb->put($boundaryKey,[...$combatDb->payload($boundaryKey),'x'=>$boundaryX,'y'=>$pulseCaster['y'],'size'=>$pulseTarget['size'] ?? 40]);
$outsideId = 'token-irradiation-outside';
$combatDb->put('token:scene-one:'.$outsideId,[...$pulseTarget,'id'=>$outsideId,'x'=>$boundaryX+0.01,'y'=>$pulseCaster['y']]);
$pulseIndex['order'][] = $outsideId;
foreach (['token-irradiation-ko'=>null,'token-irradiation-dead'=>'dead'] as $id=>$healthOverride) {
    $combatDb->put('token:scene-one:'.$id,[...$pulseTarget,'id'=>$id,'name'=>$id,'hp'=>0,'maxHp'=>400,
        'hidden'=>true,'healthOverride'=>$healthOverride]);
    $pulseIndex['order'][] = $id;
}
$combatDb->put('token-index:scene-one',$pulseIndex);
$historyBeforePulse = array_column($combatDb->payload('activity')['rolls'],'id');
$reply = mixtureNativePatch($combatDb,['initiative:scene-one'=>$other]);
$enemyAfterFirstEnd = $combatDb->payload('token:scene-one:token-monster')['hp'];
$enemyLoss = $enemyMaximum-$enemyAfterFirstEnd;
$allyLoss = $allyMaximum-$combatDb->payload('character:character-gohachu')['resources']['hp'];
requireTactical($reply->status===200 && $enemyLoss>=10 && $enemyLoss<=100 && $enemyLoss%10===0
    && $allyLoss>=4 && $allyLoss<=40 && $allyLoss%4===0
    && $combatDb->payload('activity')['attackEnhancements'][0]['remainingTurns']===4,
    'The normal initiative endpoint commits one irradiation pulse on Mania’s turn end: '.json_encode($reply->body));
$historyAfterPulse = $combatDb->payload('activity')['rolls'];
$pulseRolls = [];
foreach ($historyAfterPulse as $roll) {
    if ($roll['label']==='Irradiation de la mixture' && !in_array($roll['id'],$historyBeforePulse,true)) {
        $pulseRolls[$roll['mapEvent']['targetTokenId']] = $roll;
    }
}
$pulseLosses = ['token-monster'=>[$enemyMaximum,$enemyLoss],'token-gohachu'=>[$allyMaximum,$allyLoss],
    'token-monster-two'=>[500,500-$combatDb->payload('token:scene-one:token-monster-two')['hp']],
    'token-irradiation-ko'=>[400,-(int) $combatDb->payload('token:scene-one:token-irradiation-ko')['hp']]];
requireTactical(count($pulseRolls)===count($pulseLosses) && $pulseLosses['token-irradiation-ko'][1]>=4
    && (int) $combatDb->payload('token:scene-one:token-irradiation-dead')['hp']===0,
    'Irradiation logs a hidden living KO and does not touch a corpse with the same HP: '.json_encode(array_keys($pulseRolls)));
foreach ($pulseLosses as $id=>[$maxHp,$loss]) {
    $roll = $pulseRolls[$id];
    requireTactical($roll['formula']==='1d10' && $roll['total']>=1 && $roll['total']<=10
        && $roll['mapEvent']['sourceTokenId']==='token-player' && $roll['mapEvent']['value']===$loss
        && $roll['damageMitigation']['finalDamage']===$loss && $loss===(int) round($maxHp*$roll['total']/100),
        'The irradiation pulse journal gives the separate percentage, anchor and actual damage for '.$id);
}
requireTactical($pulseLosses['token-monster-two'][1]>0 && !isset($pulseRolls[$outsideId])
    && $combatDb->payload('token:scene-one:'.$outsideId)['hp']===$enemyMaximum,
    'The pulse hits a pawn whose edge just touches the three-cell circle and spares the pawn just outside');
requireTactical($pulseRolls['token-irradiation-ko']['visibility']==='gm', 'The hidden irradiation victim cannot leak to players');
$replayPulse = mixtureNativePatch($combatDb,['initiative:scene-one'=>$other]);
requireTactical($replayPulse->status===200 && $combatDb->payload('activity')['rolls']===$historyAfterPulse,
    'Replaying the initiative transition produces no duplicate irradiation rolls');
$firstPulse = $combatDb->payload('activity')['abilityCueEvents'][0];
$firstSpell = $firstPulse['completionCue']['spell'];
$firstPawn = $combatDb->payload('token:scene-one:token-player');
requireTactical(count($combatDb->payload('activity')['abilityCueEvents'])===1 && $firstSpell['presetId']==='mania-irradiation-pulse'
    && $firstSpell['placement']==='area' && $firstSpell['radiusCells']===3 && !isset($firstSpell['followSource'])
    && $firstSpell['source']===['x'=>$firstPawn['x'],'y'=>$firstPawn['y'],'size'=>$firstPawn['size'] ?? 40]
    && $firstSpell['targetPoint']===['x'=>$firstPawn['x'],'y'=>$firstPawn['y']]
    && $firstPulse['expiresAt']-$firstPulse['createdAt']===5100
    && applicationSpellVisual([...$firstSpell,'targetPoint'=>['x'=>73,'y'=>50]])===null
    && applicationSpellVisual([...$firstSpell,'radiusCells'=>4])===null,
    'The authoritative turn-end cue has a fixed center on the pawn, a six-cell diameter and shared duration');
$pulseSnapshot = domainsToApplicationState(applicationDomainRecords($combatDb),$combatDb->revision);
foreach ([false,true] as $streamPov) {
    $view = publicPlayerState($pulseSnapshot,['id'=>'account-ally'],[],$streamPov);
    $cues = array_column($view['abilityCueEvents'],null,'id');
    requireTactical(($cues[$firstPulse['id']]['completionCue']['spell'] ?? null)===$firstSpell,
        'The real pulse is projected at the original point in both public views');
    $rollIds = array_column($view['rolls'],'id');
    foreach ($pulseRolls as $roll) {
        requireTactical(in_array($roll['id'],$rollIds,true)===($roll['visibility']==='public'),
            'Player and Stream receive only the public irradiation rolls');
    }
}
$hiddenPulseDb = new MemoryConnection(array_column($db->domains,'payload','domain_key'));
$hiddenPulseDb->put('initiative:scene-one',$own);
$anchorKey = 'token:scene-one:token-player';
$hiddenPulseDb->put($anchorKey,[...$hiddenPulseDb->payload($anchorKey),'hidden'=>true]);
$privatePulse = mixtureNativePatch($hiddenPulseDb,['initiative:scene-one'=>$other]);
$privateHistory = array_values(array_filter($hiddenPulseDb->payload('activity')['rolls'],static fn(array $roll): bool=>$roll['formula']==='1d10'));
requireTactical($privatePulse->status===200 && count($privateHistory)>0
    && array_unique(array_column($privateHistory,'visibility'))===['gm'],
    'Every irradiation roll is private when the emitting pawn is hidden');
$reply = mixtureNativePatch($combatDb, [
    'token:scene-one:token-player'=>['x'=>72,'y'=>50], 'token:scene-one:token-monster-two'=>['x'=>74,'y'=>50],
]);
requireTactical($reply->status===200,'The native map move commits while the aura is active: '.json_encode($reply->body));
$reply = mixtureNativePatch($combatDb,['initiative:scene-one'=>[...$own,'round'=>2,'turnSerial'=>3]]);
requireTactical($reply->status===200 && $combatDb->payload('activity')['attackEnhancements'][0]['remainingTurns']===4,
    'Starting Mania’s next turn does not advance her aura');
$reply = mixtureNativePatch($combatDb,['initiative:scene-one'=>[...$other,'round'=>2,'turnSerial'=>4]]);
requireTactical($reply->status===200 && $combatDb->payload('activity')['attackEnhancements'][0]['remainingTurns']===3
    && $combatDb->payload('token:scene-one:token-monster')['hp']===$enemyAfterFirstEnd
    && $combatDb->payload('token:scene-one:token-monster-two')['hp']<500, 'The next end pulse follows Mania’s new position: '.json_encode($reply->body));
$newPulses = $combatDb->payload('activity')['abilityCueEvents'];
requireTactical(count($newPulses)===2 && $newPulses[0]===$firstPulse
    && $newPulses[1]['completionCue']['spell']['targetPoint']===['x'=>72,'y'=>50],
    'Moving Mania does not drag the first pulse, and the next pulse uses the new position');
$orderedDb = new MemoryConnection(array_column($db->domains,'payload','domain_key'));
$orderedDb->put('initiative:scene-one',$own);
$reply = runCommand($orderedDb,'combat.effect.periodic-hp',['requestId'=>'irradiation-order-heal-proof','sceneId'=>'scene-one','layerId'=>'ground',
    'tokenId'=>'token-monster','direction'=>1,'formula'=>'100','turns'=>1,'label'=>'Régénération de recette'],true);
requireTactical($reply->status===200,'The next unit has a start-of-turn heal: '.json_encode($reply->body));
$reply = mixtureNativePatch($orderedDb,['initiative:scene-one'=>$other]);
requireTactical($reply->status===200 && $orderedDb->payload('token:scene-one:token-monster')['hp']===$enemyMaximum
    && $orderedDb->payload('activity')['attackEnhancements'][0]['remainingTurns']===4, 'The closing irradiation pulse precedes the next turn’s heal');
for ($turn=1;$turn<=5;$turn++) {
    $reply = runCommand($db,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance',
        'arguments'=>['requestId'=>'irradiation-manual-proof-'.$turn]],true);
    requireTactical($reply->status===200, 'Free-play irradiation advances through the native command: '.json_encode($reply->body));
}
$remaining = $db->payload('activity')['attackEnhancements'];
$allyHp = $db->payload('character:character-gohachu')['resources']['hp'];
$enemyHp = $db->payload('token:scene-one:token-monster')['hp'];
requireTactical($remaining===[] && $allyHp>=200&&$allyHp<=380 && $enemyHp>=500&&$enemyHp<=950
    && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp']===100-$exposure['damage'],
    'Five manual ticks consume the aura, bypass armor and never hit Mania again');
requireTactical(count($db->payload('activity')['abilityCueEvents'])===5, 'Five free-play manual ticks publish five visual pulses');
$solo = new MemoryConnection(array_column($db->domains,'payload','domain_key'));
$solo->put('token-index:scene-one',['order'=>['token-player']]);
$solo->put('activity',[...$solo->payload('activity'),'abilityCueEvents'=>[],'attackEnhancements'=>[$stored]]);
$soloRequest=['sceneId'=>'scene-one','command'=>'scene.advance','arguments'=>['requestId'=>'irradiation-no-victim-visual-proof']];
$soloHp = $solo->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp'];
$soloReply = runCommand($solo,'mechanics.command',$soloRequest,true);
$soloPulses = $solo->payload('activity')['abilityCueEvents'];
requireTactical($soloReply->status===200 && count($soloPulses)===1
    && $soloPulses[0]['completionCue']['spell']['presetId']==='mania-irradiation-pulse'
    && $solo->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp']===$soloHp
    && (runCommand($solo,'mechanics.command',$soloRequest,true)->body['deduplicated'] ?? false)
    && $solo->payload('activity')['abilityCueEvents']===$soloPulses,
    'A true pulse still publishes once if no other unit is present, and replay produces no damage or cue');

$varskaFixture = static function (int $hp = 160, int $magicArmor = 25): MemoryConnection {
    $db = mixtureFixture();
    $varskaId = 'character-X4kmpvnbF9rQgNGc';
    $varska = [...$db->payload('character:character-gohachu'),'id'=>$varskaId,'name'=>'Varska','magicArmor'=>$magicArmor];
    $varska['resources'] = [...$varska['resources'],'hp'=>$hp,'maxHp'=>160];
    $db->put('character:'.$varskaId, $varska);
    $db->put('roster', ['characterOrder'=>[MIXTURE_TEST_MANIA,'character-gohachu',$varskaId],'players'=>[]]);
    $target = ['id'=>'token-varska','characterId'=>$varskaId,'layerId'=>'ground','x'=>25,'y'=>50];
    $db->put('token:scene-one:token-varska', synchronizeOnlineCharacterToken($target, $varska));
    $index = $db->payload('token-index:scene-one');
    $db->put('token-index:scene-one', ['order'=>[...$index['order'],'token-varska']]);
    return $db;
};
$varskaKey = 'character:character-X4kmpvnbF9rQgNGc';
$varskaTokenKey = 'token:scene-one:token-varska';
$healArgs = ['sceneId'=>'scene-one','layerId'=>'ground','sourceTokenId'=>'token-player',
    'targetTokenId'=>'token-varska','abilityId'=>'mixture-test-healing'];
$db = $varskaFixture();
$reply = runCommand($db,'ability.use',['requestId'=>'varska-inverted-direct',...$healArgs]);
$roll = $reply->body['effectRoll'] ?? [];
requireTactical($reply->status===200 && ($reply->body['healingInverted']??false) && ($reply->body['appliedDelta']??0)===-9
    && $db->payload($varskaKey)['resources']['hp']===151 && $db->payload($varskaTokenKey)['resourcePulse']['delta']===-9,
    'Magical healing hurts full-health Varska through ordinary magical resistance and updates the linked token: '.json_encode($reply->body));
requireTactical(($roll['damageMitigation']['rawDamage']??null)===12 && $roll['damageMitigation']['armorPercent']===25
    && $roll['damageMitigation']['finalDamage']===9 && $roll['mapEvent']['kind']==='damage' && $roll['mapEvent']['value']===9,
    'The direct heal receipt and roll label describe damage and itemize resistance: '.json_encode($roll));
$revision = $db->revision;
$replayed = runCommand($db,'ability.use',['requestId'=>'varska-inverted-direct',...$healArgs]);
requireTactical($replayed->status===200 && ($replayed->body['healingInverted']??false) && $db->revision===$revision,
    'Retry returns the original inverted adjustment without damaging Varska twice');
$manual = runCommand($db,'token.resource.adjust',['requestId'=>'varska-normal-medical-care','sceneId'=>'scene-one',
    'tokenId'=>'token-varska','resource'=>'hp','delta'=>4],true);
requireTactical($manual->status===200 && $db->payload($varskaKey)['resources']['hp']===155,
    'Direct healing by the GM still restores Varska’s HP');

$db = $varskaFixture(160,0);
$casterKey = 'character:'.MIXTURE_TEST_MANIA;
$caster = $db->payload($casterKey);
$caster['abilities'][1]['formula'] = $caster['abilities'][1]['healingFormula'] = '60';
$db->put($casterKey, $caster);
$heavyHeal = runCommand($db,'ability.use',['requestId'=>'varska-inverted-heavy-hit',...$healArgs]);
$action = $db->payload('activity')['combatActions'][0] ?? [];
requireTactical($heavyHeal->status===200 && $db->payload($varskaKey)['resources']['hp']===100
    && $db->payload($varskaTokenKey)['resourcePulse']['impactBleed']===true
    && (float) ($action['damage'][0]['amount']??0)===60.0,
    'A heavy inverted spell deals ordinary impact damage and can be reimbursed independently: '.json_encode([$heavyHeal->body,$action['damage']??[]]));
$refund = runCommand($db,'action.undo',['requestId'=>'varska-inverted-damage-refund','actionId'=>$action['actionIds'][0],
    'scope'=>'target-damage','tokenId'=>'token-varska'],true,'account-gm');
requireTactical($refund->status===200 && $db->payload($varskaKey)['resources']['hp']===160
    && $db->payload($casterKey)['resources']['mana']===57
    && count(array_filter($db->payload('activity')['damageOverTime'] ?? [],'applicationIsImpactBleeding'))===0,
    'Refunding just the inverted spell damage removes its bleeding and leaves the casting cost: '.json_encode($refund->body));

$db = $varskaFixture(160,100);
$reply = runCommand($db,'ability.use',['requestId'=>'varska-inverted-fully-resisted',...$healArgs],true);
requireTactical($reply->status===200 && ($reply->body['healingInverted']??false) && ($reply->body['appliedDelta']??null)===0
    && ($reply->body['effectRoll']['damageMitigation']['finalDamage']??null)===0
    && $db->payload($varskaKey)['resources']['hp']===160, 'Magical immunity absorbs the entire inverted heal without reporting a positive heal');

$db = $varskaFixture();
$charge = mixtureSeedPending($db, 'restoration-field');
$field = mixtureCommand($db, ['action'=>'resolve','mixtureId'=>$charge,'targetPoint'=>['x'=>25,'y'=>50]]);
requireTactical($field->status===200 && $db->payload($varskaKey)['resources']['hp']===160, 'The field waits until a turn starts');
$advance = runCommand($db,'mechanics.command',['sceneId'=>'scene-one','command'=>'scene.advance',
    'arguments'=>['requestId'=>'varska-inverted-field']],true);
$damage = 160 - $db->payload($varskaKey)['resources']['hp'];
$roll = $db->payload('activity')['rolls'][0] ?? [];
requireTactical($advance->status===200 && $damage>=1 && $damage<=15
    && $db->payload($varskaTokenKey)['resourcePulse']['delta']===-$damage && ($roll['mapEvent']['value']??null)===$damage
    && ($roll['label']??null)==='Brume réparatrice · Soin inversé'
    && ($roll['damageMitigation']['armorPercent']??null)===25 && $db->payload('character:'.MIXTURE_TEST_MANIA)['resources']['hp']>10,
    'The same field damages full-health Varska and heals wounded allies on a manual turn: '.json_encode($advance->body));

$db = $varskaFixture();
$charge = mixtureSeedPending($db,'regenerative-serum');
$serumArgs = ['action'=>'resolve','targetTokenId'=>'token-varska'];
$serum = mixtureCommand($db, [...$serumArgs,'mixtureId'=>$charge]);
$damage = 160 - $db->payload($varskaKey)['resources']['hp'];
$target = $db->payload($varskaTokenKey);
$activity = $db->payload('activity');
requireTactical($serum->status===200 && $damage>=38 && $damage<=98
    && ($serum->body['healing']??null)===0 && ($serum->body['damage']??null)===$damage
    && applicationHasAllHarmImmunity($target,$activity,'scene-one') && applicationHasMixtureDamageImmunity($target,$activity,'scene-one'),
    'Varska takes the inverted dose before her new protections start: '.json_encode($serum->body));
$reply = runCommand($db,'ability.use',['requestId'=>'varska-inverted-shielded-direct',...$healArgs]);
$resisted = mixtureCommand($db, [...$serumArgs,'mixtureId'=>mixtureSeedPending($db,'regenerative-serum')]);
requireTactical($reply->status===200 && ($reply->body['healingInverted']??false) && ($reply->body['appliedDelta']??null)===0
    && $resisted->status===200 && ($resisted->body['damage']??0)===0 && $db->payload($varskaKey)['resources']['hp']===160-$damage,
    'A preexisting serum damage shield applies both to healing spells and the inverted heal of the next dose');

$db = $varskaFixture(1,0);
$varska = $db->payload($varskaKey);
$varska['ownerPlayerId'] = null;
$db->put($varskaKey, $varska);
$target = synchronizeOnlineCharacterToken($db->payload($varskaTokenKey), $varska);
$db->put($varskaTokenKey,[...$target,'allied'=>true]);
$fatal = mixtureCommand($db,[...$serumArgs,'mixtureId'=>mixtureSeedPending($db,'regenerative-serum')]);
$target = $db->payload($varskaTokenKey);
$activity = $db->payload('activity');
requireTactical($fatal->status===200 && onlineTokenIsDead($target,false) && !applicationHasAllHarmImmunity($target,$activity,'scene-one')
    && !applicationHasMixtureDamageImmunity($target,$activity,'scene-one') && empty($activity['abilityCueEvents']),
    'A lethal inverted serum applies no new protections and shows no shield: '.json_encode($fatal->body));

$originalClientVersion = $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] ?? null;
$_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = '4.4.8';
$db = $varskaFixture();
$inversion = array_values(array_filter(applicationConfiguredPassiveAbilities($db->payload($varskaKey)),
    static fn (array $passive): bool => $passive['kind'] === 'magic-healing-damage'))[0];
$known = applicationPassiveAbilities([['version'=>1,'id'=>'legacy-note','kind'=>'manual','name'=>'Note de table','enabled'=>true]])[0];
$custom = [...$inversion,'enabled'=>false];
$saved = mixtureNativePatch($db, [$varskaKey=>['passiveAbilities'=>[$known,$custom]],
    $varskaTokenKey=>['passiveAbilities'=>[$known,$custom]]]);
requireTactical($saved->status===200 && !applicationLegacyMagicHealingClient()
    && $db->payload($varskaKey)['passiveAbilities']===[$known,$custom]
    && $db->payload($varskaTokenKey)['passiveAbilities']===[$known,$custom],
    'The current client can explicitly configure the new passive on a sheet or pawn: '
    .json_encode([$saved->body,$db->payload($varskaKey)['passiveAbilities']??[],$db->payload($varskaTokenKey)['passiveAbilities']??[]]));

$sheet = $db->payload($varskaKey);
$token = $db->payload($varskaTokenKey);
$snapshot = ['state'=>['characters'=>[$sheet],'myCharacters'=>[$sheet],'map'=>['tokens'=>[$token]],
    'scenes'=>[['combat'=>['map'=>['tokens'=>[$token]]]]],
    'tokenLibrary'=>[$token]],'character'=>$sheet,'token'=>$token,'mapProjection'=>['tokens'=>[$token]],
    'domains'=>[['key'=>$varskaKey,'payload'=>$sheet],['key'=>$varskaTokenKey,'payload'=>$token]],
    'history'=>[['payload'=>$sheet]]];
foreach (['4.4.5','4.4.6','4.4.7'] as $version) {
    $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
    $view = applicationProjectLegacyMagicHealing($snapshot);
    requireTactical(applicationLegacyMagicHealingClient()
        && !str_contains(json_encode($view, JSON_THROW_ON_ERROR),'magic-healing-damage')
        && $view['state']['characters'][0]['passiveAbilities']===[$known]
        && $view['domains'][1]['payload']['passiveAbilities']===[$known]
        && $view['character']['name']===$snapshot['character']['name'],
        'Legacy '.$version.' can hydrate all views and commands with known passives');
    $resave = mixtureNativePatch($db, [
        $varskaKey=>['publicNotes'=>'Fiche enregistrée depuis '.$version,'passiveAbilities'=>$view['domains'][0]['payload']['passiveAbilities']],
        $varskaTokenKey=>['notes'=>'Pion enregistré depuis '.$version,'passiveAbilities'=>$view['domains'][1]['payload']['passiveAbilities']],
    ]);
    requireTactical($resave->status===200 && $db->payload($varskaKey)['publicNotes']==='Fiche enregistrée depuis '.$version
        && $db->payload($varskaKey)['passiveAbilities']===[$known,$custom]
        && $db->payload($varskaTokenKey)['passiveAbilities']===[$known,$custom],
        'Legacy '.$version.' can save a projected sheet and pawn without turning the hidden passive back on or clearing it');
}

$_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = '4.4.8';
$enabled = mixtureNativePatch($db, [$varskaKey=>['passiveAbilities'=>[$known,$inversion]]]);
$reply = runCommand($db, 'ability.use', ['requestId'=>'varska-passive-after-mixed-version-saves',...$healArgs]);
requireTactical($enabled->status===200 && $reply->status===200 && ($reply->body['healingInverted']??false)
    && $db->payload($varskaKey)['resources']['hp']===151,
    'The current client can alter the mechanical passive after mixed-version saves and the server enforces it');
if ($originalClientVersion !== null) $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $originalClientVersion;
else unset($_SERVER['HTTP_X_XAR_CLIENT_VERSION']);

echo json_encode(['ok'=>true,'checks'=>$checks,'productionAccess'=>false],JSON_THROW_ON_ERROR).PHP_EOL;
