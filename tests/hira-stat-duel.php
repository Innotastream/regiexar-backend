<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY',true);
require __DIR__.'/tactical-lifecycle.php';

const HIRA_DUEL_SHEET='character-hira-59789447';
const SOCIAL_DUEL_STAT='character-stat-spiritSocial';

function hiraDuelFixture(): MemoryConnection
{
    $db=fixture();
    $sheet=$db->payload('character:character-player');
    $sheet['name']='Participant';
    $sheet['pronouns']='il';
    $sheet['stats']=['force'=>60,'intelligence'=>60,'spiritSocial'=>70];
    $sheet['fatigue']=['current'=>150,'max'=>150];
    $sheet['resources']['hp']=100;
    $db->put('character:character-player',$sheet);
    $db->put('token:scene-one:token-player',synchronizeOnlineCharacterToken($db->payload('token:scene-one:token-player'),$sheet));
    $hira=[...$sheet,'id'=>HIRA_DUEL_SHEET,'name'=>'Hira','ownerPlayerId'=>'account-hira','pronouns'=>'elle','fatigue'=>['current'=>0,'max'=>150]];
    $db->put('character:'.HIRA_DUEL_SHEET,$hira);
    $db->put('roster',['characterOrder'=>['character-player',HIRA_DUEL_SHEET],'players'=>[]]);
    $db->put('token:scene-one:token-monster',synchronizeOnlineCharacterToken([
        ...$db->payload('token:scene-one:token-monster'),'characterId'=>HIRA_DUEL_SHEET,'layerId'=>'ground',
    ],$hira));
    $db->put('initiative:scene-one',['active'=>false,'round'=>1,'turnSerial'=>0,'order'=>[],'currentIndex'=>0]);
    $db->put('map:scene-one',['activeLayerId'=>'ground','gridSize'=>50,'naturalWidth'=>1000,'naturalHeight'=>1000]);
    return $db;
}

$base=['requestId'=>'hira-stat-duel-start-0001','sceneId'=>'scene-one','layerId'=>'ground',
    'sourceTokenId'=>'token-player','targetTokenId'=>'token-monster',
    'sourceStatId'=>SOCIAL_DUEL_STAT,'defenseStatId'=>SOCIAL_DUEL_STAT];
$db=hiraDuelFixture();
$before=$db->domains;
$forged=runCommand($db,'stat.duel.start',[...$base,'sourceIsMan'=>false]);
requireTactical($forged->status===403&&$db->domains===$before,'The player cannot supply or suppress the gender context.');
$start=runCommand($db,'stat.duel.start',$base);
$check=$start->body['check']??[];
requireTactical($start->status===200&&($check['status']??'')==='awaiting-context'&&($check['generic']??false)===true
    &&array_intersect_key($check,array_flip(['sourceRoll','canSetContext','contextSides']))===[]&&($start->body['rolls']??null)===[],
    'Opening the player duel waits for the MJ despite a masculine pronoun in the sheet: '.json_encode($start->body));
$gmView=publicApplicationStatCheck($db->payload('activity')['statChecks'][0],true);
requireTactical($gmView['canSetContext']&&$gmView['contextSides']===['source']&&!isset($gmView['sourceRoll']),
    'The MJ sees exactly which participant needs context.');
$again=runCommand($db,'stat.duel.start',$base);
requireTactical(!empty($again->body['deduplicated'])&&$again->body['check']['id']===$check['id']
    &&count($db->payload('activity')['statChecks'])===1,'The same opening request creates one unrolled duel.');
$context=['requestId'=>'hira-stat-context-0001','checkId'=>$check['id'],'expectedRevision'=>1,'action'=>'set-context','sourceIsMan'=>true];
$before=$db->domains;
requireTactical(runCommand($db,'ability.check.respond',$context)->status===403&&$db->domains===$before,
    'Only the MJ can provide the contextual choice.');
$r=runCommand($db,'ability.check.respond',$context,true,'account-gm');
$sourceRoll=$db->payload('activity')['statChecks'][0]['sourceRoll']??[];
requireTactical($r->status===200&&($sourceRoll['rollMode']??'')==='disadvantage'
    &&count($sourceRoll['attempts']??[])===2&&$sourceRoll['outcome']['raw']===max(array_column($sourceRoll['attempts'],'rawD100')),
    'The male participant facing Hira keeps the worse of two actual Social dice: '.json_encode($r->body));
requireTactical(array_intersect_key($r->body['check'],array_flip(['sourceIsMan','targetIsMan']))===[]
    &&$db->payload('character:character-player')['fatigue']['current']===150,
    'Context remains private and a generic test creates no fatigue cost.');
$again=runCommand($db,'ability.check.respond',$context,true,'account-gm');
requireTactical(!empty($again->body['deduplicated'])&&$db->payload('activity')['statChecks'][0]['sourceRoll']===$sourceRoll,
    'Replaying the MJ decision creates no second roll.');
requireTactical(runCommand($db,'ability.check.respond',[...$context,'sourceIsMan'=>false],true,'account-gm')->status===409,
    'A reused receipt cannot change the prior context.');

$db=hiraDuelFixture();
$r=runCommand($db,'stat.duel.start',[...$base,'sourceIsMan'=>false],true,'account-gm');
requireTactical($r->status===200&&($db->payload('activity')['statChecks'][0]['sourceRoll']['rollMode']??'')==='normal',
    'The MJ can begin the duel immediately, with a single die for a different participant.');
$db=hiraDuelFixture();
$force=[...$base,'sourceStatId'=>'character-stat-force'];
$r=runCommand($db,'stat.duel.start',[...$force,'sourceIsMan'=>true],true,'account-gm');
requireTactical($r->status===400&&empty($db->payload('activity')['statChecks']),'An unrelated roll cannot receive a gender context.');
$r=runCommand($db,'stat.duel.start',$force,true,'account-gm');
requireTactical($r->status===200&&($db->payload('activity')['statChecks'][0]['sourceRoll']['rollMode']??'')==='normal',
    'Force against Hira never uses the Social penalty.');

$db=hiraDuelFixture();
$reverse=[...$base,'sourceTokenId'=>'token-monster','targetTokenId'=>'token-player','targetIsMan'=>true];
$r=runCommand($db,'stat.duel.start',$reverse,true,'account-gm');
$activity=$db->payload('activity');
$working=$activity['statChecks'][0]??[];
requireTactical($r->status===200&&($working['sourceRoll']['rollMode']??'')==='normal',
    'Hira is never the recipient of the passive on her own Social roll.');
// Fix only the archived source outcome for the defense test. The next two dice
// still come from the real command.
$sourceRoll=[...$working['sourceRoll'],'total'=>27,'outcome'=>classifyOnlineD100Outcome(27,70,0,0,true,true)];
$working=applicationResolveGenericStatCheckSource($working,$sourceRoll,$working['createdAt']);
unset($working['sourceWon'],$working['resolvedAt']);
$activity['statChecks'][0]=$working;
$db->put('activity',$activity);
$defend=['requestId'=>'hira-stat-defense-0001','checkId'=>$working['id'],'expectedRevision'=>1,'action'=>'defend','rollMode'=>'advantage'];
$r=runCommand($db,'ability.check.respond',$defend,false,'account-player');
$defense=$db->payload('activity')['statChecks'][0]['defenseRoll']??[];
requireTactical($r->status===200&&($defense['rollMode']??'')==='disadvantage'
    &&$defense['outcome']['raw']===max(array_column($defense['attempts'],'rawD100')),
    'The passive also applies when the male participant is defending, and cannot be changed to advantage.');

foreach ([19=>'awaiting-opposition',90=>'awaiting-opposition',1=>'awaiting-source-validation',100=>'awaiting-source-validation'] as $raw=>$expected) {
    $roll=[...$sourceRoll,'total'=>$raw,'outcome'=>classifyOnlineD100Outcome($raw,70,0,0,true,true)];
    $next=applicationResolveGenericStatCheckSource($working,$roll,1000);
    requireTactical($next['status']===$expected,'A source roll follows its ordinary/remarkable validation stage.');
    if ($expected==='awaiting-source-validation') {
        $validated=applicationAdvanceStatCheck($next,['action'=>'validate','expectedRevision'=>1,'confirmed'=>true],null,2000);
        requireTactical($validated['status']==='completed'&&$validated['sourceWon']===($raw===1)&&!isset($validated['defenseRoll']),
            'Source criticals settle only after explicit validation.');
    }
}
$tie=applicationAdvanceStatCheck($working,['action'=>'defend','expectedRevision'=>1],$sourceRoll,3000);
requireTactical($tie['status']==='completed'&&$tie['sourceWon']===true,'An exact tie keeps the initiating result.');

$db=hiraDuelFixture();
$r=runCommand($db,'stat.duel.start',$force,true,'account-gm');
$activity=$db->payload('activity');
$working=$activity['statChecks'][0];
$validationRoll=[...$working['sourceRoll'],'total'=>100,'outcome'=>classifyOnlineD100Outcome(100,50,0,0,true,true)];
$activity['statChecks'][0]=applicationResolveGenericStatCheckSource($working,$validationRoll,$working['createdAt']);
unset($activity['statChecks'][0]['sourceWon'],$activity['statChecks'][0]['resolvedAt']);
$db->put('activity',$activity);
$rollCount=static fn(array $activity):int=>count(array_filter($activity['playerActions']??[],
    static fn(array $action):bool=>($action['kind']??'')==='roll'));
$beforeRollCount=$rollCount($activity);
$r=runCommand($db,'ability.check.respond',['requestId'=>'hira-stat-validation-001','checkId'=>$working['id'],'expectedRevision'=>1,
    'action'=>'validate','confirmed'=>true],true,'account-gm');
requireTactical($r->status===200&&$r->body['check']['status']==='completed'&&$r->body['check']['sourceWon']===false
    &&$rollCount($db->payload('activity'))===$beforeRollCount,'Validating a remarkable roll does not duplicate its roll journal entry.');

$db=hiraDuelFixture();
$hira=$db->payload('character:'.HIRA_DUEL_SHEET);
$missingStat=runCommand($db,'stat.duel.start',[...$base,'defenseStatId'=>'character-stat-agility']);
requireTactical($missingStat->status===409&&empty($db->payload('activity')['statChecks']),'Missing defender statistic prevents opening a stale duel.');
$db->put('character:'.HIRA_DUEL_SHEET,[...$hira,'resources'=>[...$hira['resources'],'hp'=>0,'maxHp'=>0]]);
$noHealth=runCommand($db,'stat.duel.start',$base);
requireTactical($noHealth->status===200&&$noHealth->body['check']['status']==='awaiting-context',
    'A stat-equipped participant without a tracked HP reserve can enter a duel.');
$db=hiraDuelFixture();
$db->put('character:'.HIRA_DUEL_SHEET,[...$hira,'resources'=>[...$hira['resources'],'hp'=>0,'maxHp'=>100]]);
$defeated=runCommand($db,'stat.duel.start',$base);
requireTactical($defeated->status===409&&($defeated->body['code']??'')==='stat_check_unit_defeated',
    'A known KO prevents a new duel.');
$db=hiraDuelFixture();
$clone=$db->payload('token:scene-one:token-monster');
$db->put('token:scene-one:token-monster',[...$clone,'followCharacter'=>false,'cloneSourceCharacterId'=>HIRA_DUEL_SHEET,'passiveAbilities'=>[]]);
$cloneCheck=runCommand($db,'stat.duel.start',$base);
requireTactical($cloneCheck->status===200&&$cloneCheck->body['check']['status']!=='awaiting-context'
    &&$db->payload('activity')['statChecks'][0]['sourceRoll']['rollMode']==='normal',
    'A legacy independent clone keeps its own configuration and does not inherit Hira’s passive.');

$db=hiraDuelFixture();
$r=runCommand($db,'stat.duel.start',[...$base,'sourceTokenId'=>'token-monster','targetTokenId'=>'token-player']);
requireTactical($r->status===403&&empty($db->payload('activity')['statChecks']),'The opponent cannot initiate with Hira from another account.');
$db=hiraDuelFixture();
$r=runCommand($db,'stat.duel.start',$base);
$hidden=$db->payload('token:scene-one:token-monster');
$db->put('token:scene-one:token-monster',[...$hidden,'followCharacter'=>false]);
$context['checkId']=$r->body['check']['id'];
$r=runCommand($db,'ability.check.respond',$context,true,'account-gm');
requireTactical($r->status===409&&($r->body['code']??'')==='stat_check_unit_changed','An effective-unit change invalidates the paused duel.');
$r=runCommand($db,'ability.check.respond',[...$context,'action'=>'cancel','requestId'=>'cancel-context-hira-duel'],true,'account-gm');
requireTactical($r->status===200&&$r->body['check']['status']==='cancelled'&&!isset($r->body['check']['sourceRoll']),
    'The MJ can cancel a context-pending duel without a fabricated die.');

$db=hiraDuelFixture();
$sheet=$db->payload('character:character-player');
$sheet['stats']['instinct']=70;
$sheet['conditions']=['Endormie'];
$sheet['fatigue']['current']=0;
$db->put('character:character-player',$sheet);
$test=['requestId'=>'perception-sleeping-player','sceneId'=>'scene-one','layerId'=>'ground','kind'=>'stat',
    'statId'=>'character-stat-instinct','rollOptionId'=>'perception','tokenId'=>'token-player'];
$r=runCommand($db,'token.roll',$test);
$outcome=$db->payload('activity')['rolls'][0]['outcome']??[];
requireTactical($r->status===200 && $outcome['threshold']===40 && $outcome['resultModifier']===10,
    'Le jet de Perception tient compte de la fiche du personnage endormi. '.json_encode($r->body));
$db->put('devices',['timedConditions'=>[['sceneId'=>'scene-one','targetCharacterId'=>'character-player',
    'remainingTurns'=>2,'label'=>'Pétrifié','id'=>'mixture-petrification-fixture']]]);
$r=runCommand($db,'token.roll',[...$test,'requestId'=>'perception-mixture-player']);
requireTactical($r->status===200 && !empty($db->payload('activity')['rolls'][0]['outcome']['automatic']),
    'La pétrification temporaire de la Mixture affecte le pion même si elle ne figure pas sur la fiche.');
$db->put('devices',['timedConditions'=>[]]);
$sheet['conditions']=['Endormie','Pétrifiée'];
$db->put('character:character-player',$sheet);
$r=runCommand($db,'token.roll',[...$test,'requestId'=>'perception-petrified-player']);
$roll=$db->payload('activity')['rolls'][0];
requireTactical($r->status===200 && $roll['outcome']['automatic'] && !$roll['outcome']['success']
    && $roll['outcome']['raw']===null && !isset($roll['mapEvent']) && applicationRollActivityFields($roll)['detail']==='ÉCHEC AUTOMATIQUE',
    'La pétrification l’emporte sur le sommeil sans lancer de dé fictif.');
$actor=['id'=>'independent','characterId'=>'character-player','independentClone'=>true];
$state=['characters'=>[$sheet],'activeSceneId'=>'scene-one','devices'=>['timedConditions'=>[
    ['sceneId'=>'scene-one','targetCharacterId'=>'character-player','remainingTurns'=>2,'label'=>'Pétrifié'],
    ['sceneId'=>'scene-one','targetTokenId'=>'independent','remainingTurns'=>2,'label'=>'Sommeil']]]];
requireTactical(perceptionConditionModifiers($actor,$state)===['modifier'=>-30,'resultModifier'=>10,'automaticFailure'=>false],
    'Le clone ne subit que ses effets. Le sommeil temporaire est pris en compte.');
$state['devices']['timedConditions'][1]['remainingTurns']=0;
requireTactical(perceptionConditionModifiers($actor,$state)===['modifier'=>0,'resultModifier'=>0,'automaticFailure'=>false],
    'Le sommeil expiré ne laisse pas de malus.');
foreach (['Sonné','Assommée','Inconscient','Étourdi','Pétrifié'] as $label) {
    requireTactical(perceptionConditionModifiers([...$actor,'condition'=>$label],$state)['automaticFailure'],'Échec automatique pour '.$label);
}
echo (int)($GLOBALS['checks']??0)." contrôles PHP de duel générique et d’Attirance fatale réussis.\n";
