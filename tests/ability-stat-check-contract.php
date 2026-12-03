<?php
declare(strict_types=1);
require_once __DIR__.'/../api/v1/domains.php';
require_once __DIR__.'/../api/v1/online.php';
require_once __DIR__.'/../api/v1/ability-assistant.php';
function checkDuel(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);$GLOBALS['checks']++;}
function rejectDuel(callable $fn,int $code):void{try{$fn();}catch(RuntimeException $e){checkDuel($e->getCode()===$code,$e->getMessage());return;}throw new RuntimeException('Rejet manquant');}
$checks=0;$social='character-stat-spiritSocial';
$ability=['id'=>'social-duel','name'=>'Duel social','effect'=>'check','formula'=>'0','fatigueCost'=>5,'manaCost'=>0,'hpCost'=>0,'cooldownRounds'=>3,'reducedFailureCooldown'=>true,
    'castingStatId'=>$social,'image'=>'/media/abcdefghijklmnopqrstuvwx',
    'statCheck'=>['version'=>1,'defenseStatId'=>$social,'oppositionMode'=>'optional','resultModifier'=>-25]];
checkDuel(validApplicationAbilityEffects($ability),'Primitive check acceptée');
foreach([
    ['statCheck'=>[...$ability['statCheck'],'version'=>2]],['statCheck'=>[...$ability['statCheck'],'resultModifier'=>-101]],
    ['castingStatId'=>''],['castingStatId'=>'Endurance'],['statCheck'=>[...$ability['statCheck'],'defenseStatId'=>'Endurance']],
    ['tacticalEffect'=>['kind'=>'control']],['manualD100'=>true],['useWeaponDamage'=>true],['damageOverTime'=>['formula'=>'5']],
    ['completionCue'=>['version'=>1,'trigger'=>'completed','sound'=>null,'visual'=>['version'=>1,'kind'=>'none'],'icon'=>['url'=>'file:///private.png']]]
] as $patch)checkDuel(!validApplicationAbilityEffects([...$ability,...$patch]),'Configuration invalide rejetée');
$source=['id'=>'source','name'=>'Lanceur','characterId'=>'source-sheet','hp'=>100,'maxHp'=>100,'mana'=>50,'maxMana'=>50,'fatigue'=>['current'=>0],
    'stats'=>[['id'=>$social,'label'=>'Social','value'=>80]]];
$target=['id'=>'target','name'=>'Cible','hp'=>100,'maxHp'=>100,'followCharacter'=>false];
$plan=applicationAbilityCastingPlan($ability,$source,'scene',['active'=>true,'round'=>1],[]);
checkDuel($plan['fixedResultModifier']===-25&&$plan['threshold']===80,'Le bonus vise le résultat, pas le seuil');
checkDuel($plan['completionCue']['icon']['url']===$ability['image'],'Icône automatique sans son');
$roll=['id'=>'source-roll','total'=>35,'outcome'=>classifyOnlineD100Outcome(60,80,0,-25,true,true,false)];
$cast=['success'=>true,'roll'=>$roll,'outcome'=>$roll['outcome']];
$check=applicationCreateStatCheck('check-one','scene','ground',$source,$target,onlineStatCheckUnitKey($source),onlineStatCheckUnitKey($target),$ability,$cast,1000);
checkDuel($check['status']==='choosing-opposition'&&$check['sourceRoll']['outcome']['result']===35,'Choix après le jet');
checkDuel(validApplicationStatChecks([$check]),'Duel persistant valide');
$public=publicApplicationStatCheck($check);
checkDuel(!isset($public['definition'],$public['sourceUnitKey'],$public['sourceRoll']['outcome']['threshold']),'Aucun seuil ni règle privée publique');
$owned=publicApplicationStatCheck($check,false,true,false);
checkDuel($owned['canChooseOpposition']&&!$owned['canDefend']&&$owned['sourceRoll']['outcome']['threshold']===80,'Droits du lanceur courant');
$chosen=applicationAdvanceStatCheck($check,['action'=>'choose-opposition','expectedRevision'=>1,'opposed'=>true],null,2000);
checkDuel($chosen['status']==='awaiting-opposition'&&$chosen['revision']===2,'Opposition attendue');
rejectDuel(fn()=>applicationAdvanceStatCheck($chosen,['action'=>'defend','expectedRevision'=>1],null,3000),409);
foreach([10=>false,35=>true,50=>true,90=>true] as $raw=>$sourceWon){
    $defense=['id'=>'defense-'.$raw,'total'=>$raw,'outcome'=>classifyOnlineD100Outcome($raw,80,0,0,true,true,false)];
    $next=applicationAdvanceStatCheck($chosen,['action'=>'defend','expectedRevision'=>2],$defense,3000);
    checkDuel($next['status']==='completed'&&$next['sourceWon']===$sourceWon,'Comparaison degré/résultat, égalité au lanceur');
    checkDuel(validApplicationStatChecks([$next]),'Duel terminé valide');
    rejectDuel(fn()=>applicationAdvanceStatCheck($next,['action'=>'defend','expectedRevision'=>3],$defense,4000),409);
}
foreach([1,11,22,33,44,55,66,77,88,99,100] as $raw){
    $defense=['id'=>'remarkable-'.$raw,'total'=>$raw,'outcome'=>classifyOnlineD100Outcome($raw,80,0,0,true,true,false)];
    $next=applicationAdvanceStatCheck($chosen,['action'=>'defend','expectedRevision'=>2],$defense,3000);
    checkDuel($next['status']==='awaiting-validation','Remarquable attend le MJ');
    rejectDuel(fn()=>applicationAdvanceStatCheck($next,['action'=>'validate','expectedRevision'=>3,'confirmed'=>false],null,4000),400);
    $next=applicationAdvanceStatCheck($next,['action'=>'validate','expectedRevision'=>3,'confirmed'=>true],null,4000);
    checkDuel($next['status']==='completed','Résolution après validation explicite');
}
$none=applicationAdvanceStatCheck($check,['action'=>'choose-opposition','expectedRevision'=>1,'opposed'=>false],null,2000);
checkDuel($none['status']==='completed'&&$none['sourceWon'],'Sans opposition');
$cancel=applicationAdvanceStatCheck($chosen,['action'=>'cancel','expectedRevision'=>2],null,2000);
checkDuel($cancel['status']==='cancelled','Annulation ne crée aucun effet');
$failed=classifyOnlineD100Outcome(90,80,0,-25,true,true,false);
checkDuel(!$failed['success']&&$failed['result']===90&&!$failed['resultModifierApplied'],'Un échec brut reste un échec');
$normal=normalizeApplicationAbilityCompletionCue(null);
checkDuel(applicationAbilityCompletionCueFor(['name'=>'Sans image'])===$normal,'Aucun artwork générique fabriqué');
$previous=['statChecks'=>[$chosen]];$incoming=preserveApplicationPendingAbilityValidation(['statChecks'=>[]],$previous);
checkDuel($incoming['statChecks']===[$chosen],'Ancien instantané sans autorité de suppression');

define('XAR_TACTICAL_FIXTURE_ONLY',true);
require __DIR__.'/tactical-lifecycle.php';

$db = fixture();
$inho = $db->payload('character:character-player');
$inho['name'] = 'Inho';
$inho['resources'] = ['hp'=>70,'maxHp'=>70,'mana'=>10,'maxMana'=>10];
$inho['stats']['spiritSocial'] = 80;
$inho['specialSuccessStock'] = 1;
$inho['abilities'] = [[...$ability,'id'=>'ability-6136fa6c-d93d-49ba-a396-2c374b535306','name'=>'Paroles Hypnotiques','image'=>null]];
$db->put('character:character-player',$inho);
$mania = ['id'=>'character-mania','ownerPlayerId'=>'account-mania','name'=>'Mania','resources'=>['hp'=>91,'maxHp'=>91,'mana'=>0,'maxMana'=>0],
    'stats'=>['spiritSocial'=>70],'specialSuccessStock'=>1];
$db->put('character:character-mania',$mania);
$db->put('token:scene-one:token-player',[...$db->payload('token:scene-one:token-player'),'x'=>20,'y'=>50,'layerId'=>'ground']);
$db->put('token:scene-one:token-monster',[...$db->payload('token:scene-one:token-monster'),'characterId'=>$mania['id'],
    'name'=>'Mania','controllerPlayerId'=>'stale-controller','x'=>40,'y'=>50,'layerId'=>'ground']);
$db->put('initiative:scene-one',['active'=>false,'round'=>1]);
$map = ['activeLayerId'=>'ground','gridSize'=>50,'naturalWidth'=>1000,'naturalHeight'=>1000];
$db->put('map:scene-one',$map);

$castRequest = ['requestId'=>'hypnotic-choice-cast-001','sceneId'=>'scene-one','layerId'=>'ground',
    'sourceTokenId'=>'token-player','targetTokenId'=>'token-monster','abilityId'=>$inho['abilities'][0]['id'],'useJoker'=>true];
$launch = runCommand($db,'ability.use',$castRequest);
checkDuel($launch->status===200&&($launch->body['check']['status']??'')==='choosing-opposition'
    && ($launch->body['check']['targetName']??'')==='Mania','Le lancement réel de Paroles Hypnotiques ouvre le duel : '.json_encode($launch->body));
$checkId = $launch->body['check']['id'];
$beforeChoice = array_map(static fn(array $record): array=>$record['payload'],$db->domains);
$choice = ['requestId'=>'hypnotic-choice-step-001','checkId'=>$checkId,'expectedRevision'=>1,'action'=>'choose-opposition','opposed'=>true];
$chosen = runCommand($db,'ability.check.respond',$choice,true,'account-gm');
checkDuel($chosen->status===200&&($chosen->body['check']['status']??'')==='awaiting-opposition',
    'Le MJ peut ouvrir l’opposition avec les domaines de la requête réelle : '.json_encode($chosen->body));
$repeat = runCommand($db,'ability.check.respond',$choice,true,'account-gm');
checkDuel($repeat->status===200&&($repeat->body['deduplicated']??false)===true,
    'Le reçu persiste et le MJ peut rejouer la même décision.');
$defense = ['requestId'=>'hypnotic-defense-step-001','checkId'=>$checkId,'expectedRevision'=>2,'action'=>'defend','useJoker'=>true];
$beforeDefense = $db->domains;
$wrongPlayer = runCommand($db,'ability.check.respond',$defense,false,'account-player');
$wrongRevision = runCommand($db,'ability.check.respond',[...$defense,'expectedRevision'=>1],false,'account-mania');
checkDuel($wrongPlayer->status===403&&($wrongPlayer->body['code']??'')==='stat_check_actor_forbidden'
    && $wrongRevision->status===409&&($wrongRevision->body['code']??'')==='stat_check_revision_changed'
    && $db->domains===$beforeDefense,'Le défenseur courant et la révision sont vérifiés avant tout jet ou dépense.');
$resolved = runCommand($db,'ability.check.respond',$defense,false,'account-mania');
$duel = $resolved->body['check']??[];
checkDuel($resolved->status===200&&($duel['status']??'')==='completed'&&count($resolved->body['rolls']??[])===1
    && $db->payload('character:character-mania')['specialSuccessStock']===0
    && $db->payload('character:character-mania')['resources']===$mania['resources'],
    'Mania peut défendre depuis son compte courant, sans altération de ses ressources hors Joker.');
checkDuel(!array_intersect_key($duel,array_fill_keys(['sourceUnitKey','targetUnitKey','definition','hp','maxHp'],true))
    && !array_intersect_key($duel['sourceRoll']['outcome'],array_fill_keys(['baseThreshold','threshold'],true)),
    'La réponse ne divulgue ni les clés internes, ni les PV, ni le seuil adverse.');

$mist = new MemoryConnection($beforeChoice);
$mist->put('map:scene-one',[...$map,'vision'=>['version'=>1,'enabled'=>true,'distance'=>8,'shared'=>false,'isolatedPlayerIds'=>[]],
    'visionZones'=>[applicationCreateVisionZone(['id'=>'hypnotic-mist','sceneId'=>'scene-one','layerId'=>'ground',
        'sourceTokenId'=>'token-player','targetPoint'=>['x'=>50,'y'=>50]])]]);
$mistSnapshot = $mist->domains;
$nowHidden = runCommand($mist,'ability.check.respond',$choice,false,'account-player');
checkDuel($nowHidden->status===409&&($nowHidden->body['code']??'')==='stat_check_unit_changed'&&$mist->domains===$mistSnapshot,
    'Un participant réduit à une silhouette refuse une décision Joueur sans muter le duel.');

$replaced = new MemoryConnection($beforeChoice);
$replaced->put('token:scene-one:token-monster',[...$replaced->payload('token:scene-one:token-monster'),'followCharacter'=>false]);
$unitChanged = runCommand($replaced,'ability.check.respond',$choice,true,'account-gm');
checkDuel($unitChanged->status===409&&($unitChanged->body['code']??'')==='stat_check_unit_changed',
    'Une unité remplacée sous le même pion exige toujours une nouvelle tentative, y compris pour le MJ.');
unset($replaced->domains['token:scene-one:token-monster']);
$cancelled = runCommand($replaced,'ability.check.respond',[...$choice,'action'=>'cancel'],true,'account-gm');
checkDuel($cancelled->status===200&&($cancelled->body['check']['status']??'')==='cancelled','Le MJ peut annuler le duel si la cible a disparu.');
echo json_encode(['checks'=>$checks,'status'=>'ok','scope'=>'PHP stat-check primitives, command routing and icon contracts; no real data'])."\n";
