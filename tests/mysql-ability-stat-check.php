<?php
declare(strict_types=1);
if(getenv('XAR_TEST_MYSQL_ALLOW_LOCAL')!=='1'){echo "MySQL stat-check test requires explicit local opt-in.\n";exit(0);}
$dsn=(string)getenv('XAR_TEST_MYSQL_DSN');
if(!preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{3,4});charset=utf8mb4$/D',$dsn,$port)||(int)$port[1]>65535)throw new RuntimeException('Loopback DSN required.');
require_once __DIR__.'/../api/v1/domains.php';require_once __DIR__.'/../api/v1/online.php';
function randomToken(int $bytes=32):string{return bin2hex(random_bytes($bytes));}
function sendError(int $status,string $message,string $code=''):never{throw new RuntimeException($code?:$message,$status);}
function duelDb(?string $schema=null):PDO{
    $db=new PDO((string)getenv('XAR_TEST_MYSQL_DSN'),(string)getenv('XAR_TEST_MYSQL_USER'),(string)getenv('XAR_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $db->exec("SET time_zone='+00:00'");
    if($schema!==null){if(!preg_match('/^regie_duel_[a-f0-9]{16}$/D',$schema))throw new RuntimeException('Disposable schema only');$db->exec('USE `'.$schema.'`');}return $db;
}
function duelAssert(bool $condition,string $label):void{if(!$condition)throw new RuntimeException($label);echo "PASS ".$label."\n";}
function duelCommand(PDO $db,array $actor,array $args):array{
    $db->beginTransaction();
    try{$clock=domainClockRecord($db,true);$records=applicationDomainRecords($db,['table']);$pending=[];$table=applicationDomainPayload($records,'table');
        $isGm=$actor['effective_mode']==='gm';
        $result=match($args['action']??''){
            'cast'=>onlineUseAbility($db,$records,$pending,$table,$actor,$args,$isGm),
            'start'=>onlineStartStatDuel($db,$records,$pending,$table,$actor,$args,$isGm),
            'token-roll'=>onlineGmTacticalRoll($db,$records,$pending,$table,$actor,$args),
            default=>onlineRespondStatCheck($db,$records,$pending,$table,$actor,$args,$isGm),
        };
        if($pending!==[])persistDomainChangesInTransaction($db,$actor,$clock,array_values($pending));$db->commit();return $result;
    }catch(Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
}

if (($argv[1]??'')==='context-worker') {
    $worker=duelDb((string)($argv[2]??''));
    $worker->exec('SET SESSION innodb_lock_wait_timeout=8');
    echo "READY\n"; flush();
    $command=json_decode((string)fgets(STDIN),true,512,JSON_THROW_ON_ERROR);
    $gm=['id'=>'duel-gm','display_name'=>'MJ fictif','permanent_role'=>'gm','effective_mode'=>'gm'];
    try { $reply=['status'=>200,'data'=>duelCommand($worker,$gm,$command)]; }
    catch (RuntimeException $error) { $reply=['status'=>$error->getCode(),'error'=>$error->getMessage()]; }
    echo json_encode($reply,JSON_THROW_ON_ERROR)."\n";
    exit;
}

$admin=duelDb();$schema='regie_duel_'.bin2hex(random_bytes(8));$db=null;$workers=[];
try{
    $admin->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4');$db=duelDb($schema);
    $db->exec('CREATE TABLE application_domain_clock (singleton_id INT PRIMARY KEY,global_revision BIGINT,state_schema_version INT,domain_schema_version INT,legacy_revision BIGINT NULL,initialized_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domains (domain_key VARCHAR(200) PRIMARY KEY,schema_version INT,revision BIGINT,payload JSON,updated_by_account_id VARCHAR(128) NULL,updated_at DATETIME(3)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domain_history (history_id BIGINT AUTO_INCREMENT PRIMARY KEY,domain_key VARCHAR(200),domain_revision BIGINT,global_revision BIGINT,operation VARCHAR(10),payload JSON,changed_by_account_id VARCHAR(128) NULL,created_at DATETIME(3) DEFAULT CURRENT_TIMESTAMP(3)) ENGINE=InnoDB');
    $db->exec('CREATE TABLE application_domain_changes (global_revision BIGINT,domain_key VARCHAR(200),domain_revision BIGINT,operation VARCHAR(10),PRIMARY KEY(global_revision,domain_key)) ENGINE=InnoDB');
    $db->exec('INSERT INTO application_domain_clock VALUES(1,1,22,1,NULL,UTC_TIMESTAMP(3))');
    $owner=['id'=>'duel-owner','display_name'=>'Joueur fictif','permanent_role'=>'player','effective_mode'=>'player'];
    $other=[...$owner,'id'=>'duel-other'];$gm=[...$owner,'id'=>'duel-gm','permanent_role'=>'gm','effective_mode'=>'gm'];
    $social='character-stat-spiritSocial';
    $ability=['id'=>'duel-ability','name'=>'Duel social SQL','effect'=>'check','formula'=>'0','manaCost'=>0,'hpCost'=>0,'fatigueCost'=>5,'cooldownRounds'=>3,'castingStatId'=>$social,'reducedFailureCooldown'=>true,
        'statCheck'=>['version'=>1,'defenseStatId'=>$social,'oppositionMode'=>'optional','resultModifier'=>-25]];
    $source=['id'=>'duel-source','name'=>'Source fictive','followCharacter'=>false,'controllerPlayerId'=>$owner['id'],'hp'=>100,'maxHp'=>100,'mana'=>0,'maxMana'=>0,'fatigue'=>['current'=>0],
        'x'=>30,'y'=>50,'size'=>40,'layerId'=>'ground','stats'=>[['id'=>$social,'label'=>'Social','value'=>100]],'abilities'=>[$ability]];
    $target=[...$source,'id'=>'duel-target','name'=>'Cible fictive','controllerPlayerId'=>$other['id'],'x'=>40,'abilities'=>[]];
    foreach(['table'=>['activeSceneId'=>'duel-scene','tacticalSync'=>['paused'=>false]],'map:duel-scene'=>['activeLayerId'=>'ground','grid'=>['size'=>50],'naturalWidth'=>1600,'naturalHeight'=>900,'occlusion'=>['vision'=>['enabled'=>false]],'tokens'=>[$source,$target]],
        'token-index:duel-scene'=>['tokenIds'=>[$source['id'],$target['id']]],'token:duel-scene:duel-source'=>$source,'token:duel-scene:duel-target'=>$target,
        'initiative:duel-scene'=>['active'=>true,'round'=>1,'order'=>[$source['id'],$target['id']]],
        'activity'=>['actionTimers'=>[],'actionTimerTombstones'=>[],'mapPings'=>[],'shortcuts'=>[],'rolls'=>[],'playerActions'=>[],'resourceReceipts'=>[]]] as $key=>$value)upsertApplicationDomain($db,$key,$value,1,null);
    // A prevalidated ordinary cast avoids random outcome assumptions; costs are checked separately in Node and pure PHP.
    $cast=['success'=>true,'roll'=>['id'=>'initial-roll','total'=>35,'outcome'=>classifyOnlineD100Outcome(60,80,0,-25,true,true,false)],'outcome'=>classifyOnlineD100Outcome(60,80,0,-25,true,true,false)];
    $check=applicationCreateStatCheck('sql-check','duel-scene','ground',$source,$target,onlineStatCheckUnitKey($source),onlineStatCheckUnitKey($target),$ability,$cast,(int)floor(microtime(true)*1000));
    $activity=applicationDomainPayload(applicationDomainRecords($db),'activity');$activity['statChecks']=[$check];upsertApplicationDomain($db,'activity',$activity,2,null);
    $args=['requestId'=>'duel-choice-request-0001','checkId'=>$check['id'],'expectedRevision'=>1,'action'=>'choose-opposition','opposed'=>true];
    $chosen=duelCommand($db,$owner,$args);duelAssert($chosen['check']['status']==='awaiting-opposition','SQL stage transition persisted');
    $before=$db->query('SELECT global_revision FROM application_domain_clock')->fetchColumn();
    $replay=duelCommand(duelDb($schema),$owner,$args);
    duelAssert($replay['deduplicated']===true&&$db->query('SELECT global_revision FROM application_domain_clock')->fetchColumn()===$before,'New SQL connection replays the durable receipt without mutation');
    $status=0;try{duelCommand($db,$owner,['requestId'=>'duel-defense-forbidden-0001','checkId'=>$check['id'],'expectedRevision'=>2,'action'=>'defend']);}catch(Throwable $e){$status=$e->getCode();}
    duelAssert($status===403,'Target owner rights checked before rolling');
    $sourceAfter=applicationDomainPayload(applicationDomainRecords($db),'token:duel-scene:duel-source');
    $defense=duelCommand($db,$other,['requestId'=>'duel-defense-request-0001','checkId'=>$check['id'],'expectedRevision'=>2,'action'=>'defend']);
    duelAssert(in_array($defense['check']['status'],['completed','awaiting-validation'],true)&&count($defense['rolls'])===1,'Native PHP defense uses current Social and a single roll');
    $records=applicationDomainRecords($db);$activity=applicationDomainPayload($records,'activity');
    duelAssert(validApplicationStatChecks($activity['statChecks'])&&count($activity['statChecks'])===1,'Persisted SQL duel remains valid');
    duelAssert(applicationDomainPayload($records,'token:duel-scene:duel-source')===$sourceAfter,'Defense cannot repay, heal, damage or overwrite the source');
    if($defense['check']['status']==='awaiting-validation'){
        $validated=duelCommand($db,$gm,['requestId'=>'duel-validation-request-0001','checkId'=>$check['id'],'expectedRevision'=>3,'action'=>'validate','confirmed'=>true]);
        duelAssert($validated['check']['status']==='completed','Remarkable defense requires MJ confirmation');
    }
    $activity=applicationDomainPayload(applicationDomainRecords($db),'activity');
    $receipt=array_values(array_filter($activity['resourceReceipts'],static fn($value)=>$value['kind']==='ability-check'));
    duelAssert(count($receipt)>=2&&isset($receipt[0]['actionId']),'Stage receipts survive independent transactions');

    $attraction=['version'=>1,'id'=>'fixture-attraction','kind'=>'social-duel-disadvantage','enabled'=>true];
    upsertApplicationDomain($db,'token:duel-scene:duel-target',[...$target,'passiveAbilities'=>[$attraction]],3,null);
    $request=['requestId'=>'sql-generic-duel-request-001','action'=>'start','sceneId'=>'duel-scene','layerId'=>'ground',
        'sourceTokenId'=>$source['id'],'targetTokenId'=>$target['id'],'sourceStatId'=>$social,'defenseStatId'=>$social];
    $opened=duelCommand($db,$owner,$request);
    $reopened=duelCommand(duelDb($schema),$owner,$request);
    duelAssert($opened['check']['status']==='awaiting-context'&&($opened['rolls']??null)===[]
        &&$reopened['deduplicated']&&$reopened['check']['id']===$opened['check']['id'],
        'The standalone duel waits for verified context and can be reopened through a durable SQL receipt');

    $db->beginTransaction();
    $before=domainClockRecord($db,true)['globalRevision'];
    $requests=[];
    foreach ([true,false] as $i=>$male) {
        $process=proc_open([PHP_BINARY,__FILE__,'context-worker',$schema],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,getenv());
        if (!is_resource($process)) throw new RuntimeException('Unable to start a local SQL worker.');
        $workers[]=[$process,$pipes];
        stream_set_timeout($pipes[1],12);
        duelAssert(trim((string)fgets($pipes[1]))==='READY','SQL context worker reaches the InnoDB barrier');
        $requests[$i]=['action'=>'set-context','checkId'=>$opened['check']['id'],'expectedRevision'=>1,
            'requestId'=>'sql-generic-context-'.$i.'-0001','sourceIsMan'=>$male];
        fwrite($pipes[0],json_encode($requests[$i],JSON_THROW_ON_ERROR)."\n"); fflush($pipes[0]);
    }
    duelAssert((int)$db->query('SELECT global_revision FROM application_domain_clock')->fetchColumn()===$before,
        'Neither context can write before release of the real InnoDB lock');
    $db->commit();
    $replies=[];
    foreach ($workers as [$process,$pipes]) {
        $replies[]=json_decode((string)fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);
        $stderr=stream_get_contents($pipes[2]);
        foreach($pipes as $pipe)fclose($pipe);
        duelAssert(proc_close($process)===0&&$stderr==='','SQL context worker completes independently');
    }
    $workers=[];
    $accepted=array_keys(array_filter($replies,static fn(array $reply):bool=>$reply['status']===200));
    $rejected=array_filter($replies,static fn(array $reply):bool=>$reply['status']===409);
    duelAssert(count($accepted)===1&&count($rejected)===1,'Only one concurrent context decision can launch the initiating roll');
    $fresh=duelDb($schema);
    $activity=applicationDomainPayload(applicationDomainRecords($fresh),'activity');
    $newCheck=current(array_filter($activity['statChecks'],static fn(array $value):bool=>$value['id']===$opened['check']['id']));
    $winner=$accepted[0];$appliedContext=$requests[$winner]['sourceIsMan'];
    $roll=$newCheck['sourceRoll'];
    duelAssert($newCheck['revision']===2&&$newCheck['context']['sourceIsMan']===$appliedContext
        &&$roll['rollMode']===($appliedContext?'disadvantage':'normal')
        &&count(array_filter($activity['rolls'],static fn(array $entry):bool=>$entry['id']===$roll['id']))===1,
        'The persisted roll agrees with the sole applied MJ context and appears once');
    $repeat=duelCommand($fresh,$gm,$requests[$winner]);
    duelAssert($repeat['deduplicated']&&$repeat['rolls'][0]['id']===$roll['id'],
        'The winning simultaneous command can be replayed after reconnecting');

    $instinct='character-stat-instinct';
    $perception=['version'=>1,'id'=>'fixture-sensation-flou','kind'=>'perception-target-penalty','enabled'=>true,'thresholdPenalty'=>20];
    $source['stats'][]=['id'=>$instinct,'label'=>'Instinct','value'=>70];
    $target['stats'][]=['id'=>$instinct,'label'=>'Instinct','value'=>70];
    $target['passiveAbilities']=[$attraction,$perception];
    upsertApplicationDomain($db,'scene:duel-scene',['name'=>'Palais fictif'],4,null);
    upsertApplicationDomain($db,'token-index:duel-scene',['order'=>[$source['id'],$target['id']]],4,null);
    upsertApplicationDomain($db,'token:duel-scene:duel-source',$source,4,null);
    upsertApplicationDomain($db,'token:duel-scene:duel-target',$target,4,null);
    $direct=['action'=>'token-roll','requestId'=>'sql-instinct-perception-plain','kind'=>'stat','statId'=>$instinct,
        'sceneId'=>'duel-scene','layerId'=>'ground','tokenId'=>$source['id']];
    $normal=duelCommand($db,$gm,$direct);
    duelAssert($normal['roll']['label']==='Instinct'&&$normal['roll']['outcome']['threshold']===70,'Un jet ordinaire garde Instinct à 70');
    $aimed=[...$direct,'requestId'=>'sql-instinct-perception-target','rollOptionId'=>'targeted-perception','targetTokenId'=>$target['id']];
    $observed=duelCommand($db,$owner,$aimed);
    duelAssert($observed['roll']['label']==='Perception'&&$observed['roll']['outcome']['threshold']===50,'La commande Joueur de Perception applique le malus du pion observé');
    $replayed=duelCommand($db,$owner,$aimed);
    duelAssert(($replayed['deduplicated']??false)===true,'Recharger le reçu Perception ne lance aucun nouveau dé');
    $status=0;try{duelCommand($db,$owner,[...$aimed,'targetTokenId'=>$source['id']]);}catch(RuntimeException $e){$status=$e->getCode();}
    duelAssert($status===409,'Choisir un autre pion invalide la réutilisation de la référence Perception');

    $ordinaryDuel=[...$request,'requestId'=>'sql-ordinary-instinct-duel','sourceStatId'=>$instinct,'defenseStatId'=>$instinct];
    $judged=duelCommand($db,$gm,$ordinaryDuel);
    $observing=duelCommand($db,$gm,[...$ordinaryDuel,'requestId'=>'sql-perception-instinct-duel','sourcePerception'=>true]);
    $duelRolls=array_column(applicationDomainPayload(applicationDomainRecords($db),'activity')['rolls'],null,'id');
    duelAssert($duelRolls[$judged['rolls'][0]['id']]['outcome']['threshold']===70
        &&$duelRolls[$observing['rolls'][0]['id']]['outcome']['threshold']===50,
        'En duel, seul le choix explicite de la Perception applique le malus');
    $perceptionSource='token:duel-scene:duel-source';
    upsertApplicationDomain($db,$perceptionSource,[...$source,'conditions'=>['Endormi']],5,null);
    $sleepDirect=duelCommand($db,$owner,[...$direct,'requestId'=>'sql-sleeping-direct-0001','rollOptionId'=>'perception']);
    $sleepAimed=duelCommand($db,$owner,[...$aimed,'requestId'=>'sql-sleeping-aimed-0001']);
    $sleepPlain=duelCommand($db,$gm,[...$direct,'requestId'=>'sql-sleeping-plain-0001']);
    duelAssert($sleepDirect['roll']['outcome']['threshold']===40 && $sleepDirect['roll']['outcome']['resultModifier']===10
        && $sleepAimed['roll']['outcome']['threshold']===20 && $sleepAimed['roll']['outcome']['resultModifier']===10
        && $sleepPlain['roll']['outcome']['threshold']===70, 'Sommeil et flou de Hira se cumulent uniquement en Perception');
    $sleepDuel=duelCommand($db,$owner,[...$ordinaryDuel,'requestId'=>'sql-sleeping-duel-0001','sourcePerception'=>true]);
    $duelRolls=array_column(applicationDomainPayload(applicationDomainRecords($db),'activity')['rolls'],null,'id');
    $outcome=$duelRolls[$sleepDuel['rolls'][0]['id']]['outcome'];
    duelAssert($outcome['threshold']===20 && $outcome['resultModifier']===10, 'Le même malus est appliqué en duel');
    upsertApplicationDomain($db,$perceptionSource,[...$source,'conditions'=>['Endormi','Assommé']],6,null);
    $automatic=duelCommand($db,$owner,[...$aimed,'requestId'=>'sql-stunned-aimed-0001']);
    $lostDuel=duelCommand($db,$owner,[...$ordinaryDuel,'requestId'=>'sql-stunned-duel-0001','sourcePerception'=>true,'useJoker'=>true]);
    duelAssert($automatic['roll']['outcome']['automatic'] && $automatic['roll']['outcome']['raw']===null && !isset($automatic['roll']['mapEvent'])
        && $lostDuel['check']['status']==='completed' && !$lostDuel['check']['sourceWon'],
        'Assommé, échec sans dé ni consommation de Joker, sans ouvrir de demande de défense');
    upsertApplicationDomain($db,$perceptionSource,$source,7,null);
    upsertApplicationDomain($db,'token:duel-scene:duel-target',[...$target,'hidden'=>true],5,null);
    $status=0;try{duelCommand($db,$owner,[...$aimed,'requestId'=>'sql-instinct-perception-hidden']);}catch(RuntimeException $e){$status=$e->getCode();}
    duelAssert($status===403,'Le Joueur ne dispose pas de la Perception ciblée sur un pion masqué');

    $spirit='character-stat-spirit';
    $provocation=[...$request,'requestId'=>'sql-provocation-init-0001','sourceProvocation'=>true,'defenseStatId'=>$spirit];
    $status=0;try{duelCommand($db,$owner,[...$provocation,'defenseStatId'=>$social]);}catch(RuntimeException $e){$status=$e->getCode();}
    duelAssert($status===400,'Une provocation requiert Social contre Esprit');
    $status=0;try{duelCommand($db,$owner,[...$provocation,'defensePerception'=>true]);}catch(RuntimeException $e){$status=$e->getCode();}
    duelAssert($status===400,'Une provocation refuse la combinaison avec Perception');

    $targetKey='token:duel-scene:duel-target';
    $setupProvocation=static function(string $suffix,int $baseSpirit,array $options=[])use($db,$owner,$provocation,$targetKey,$target,$spirit):array {
        $rows=applicationDomainRecords($db,['activity',$targetKey]);
        $member=[...$target,'condition'=>'','conditions'=>[],'fatigue'=>['current'=>149,'max'=>150],
            'stats'=>[...$target['stats'],['id'=>$spirit,'label'=>'Esprit','value'=>$baseSpirit]],'passiveAbilities'=>[],...$options];
        $member['stats']=array_map(static fn(array $stat):array=>[...$stat,'value'=>(string)$stat['value']],$member['stats']);
        upsertApplicationDomain($db,$targetKey,$member,$rows[$targetKey]['revision']+1,null);
        $request=[...$provocation,'requestId'=>'sql-provocation-init-'.$suffix];
        $opened=duelCommand($db,$owner,$request);
        duelAssert($opened['check']['sourceProvocation']===true&&$opened['check']['abilityName']==='Provocation',
            'La commande Joueur ouvre et publie le type Provocation ('.$suffix.')');
        $rows=applicationDomainRecords($db,['activity']);
        $activity=applicationDomainPayload($rows,'activity');
        $index=findEntryIndex($activity['statChecks'],$opened['check']['id']);
        $check=$activity['statChecks'][$index];
        $roll=$check['sourceRoll'];
        // Fix only the archived source result for deterministic combinations of Esprit and Calme.
        $failed=applicationResolveGenericStatCheckSource($check,[...$roll,'outcome'=>classifyOnlineD100Outcome(60,40,0,0,false)],1000);
        duelAssert($failed['status']==='completed'&&$failed['provocationResult']==='source-failed'&&!$failed['sourceWon']&&!isset($failed['defenseRoll']),
            'L’échec du Social clôt la provocation sans lancer de résistance ('.$suffix.')');
        $critical=applicationResolveGenericStatCheckSource($check,[...$roll,'outcome'=>classifyOnlineD100Outcome(11,40)],1000);
        $validated=applicationAdvanceStatCheck($critical,['action'=>'validate','expectedRevision'=>$critical['revision'],'confirmed'=>true],null,2000);
        duelAssert($critical['status']==='awaiting-source-validation'&&$validated['status']==='awaiting-opposition',
            'La réussite remarquable validée attend quand même l’Esprit ('.$suffix.')');
        unset($check['resolvedAt'],$check['sourceWon'],$check['provocationResult']);
        $activity['statChecks'][$index]=applicationResolveGenericStatCheckSource($check,[...$roll,'total'=>48,
            'outcome'=>classifyOnlineD100Outcome(48,100,0,0,false)],$check['createdAt']);
        upsertApplicationDomain($db,'activity',$activity,$rows['activity']['revision']+1,null);
        return ['requestId'=>'sql-provocation-defend-'.$suffix,'action'=>'defend','checkId'=>$check['id'],'expectedRevision'=>$check['revision']];
    };

    $defend=$setupProvocation('esprit',100);
    $status=0;try{duelCommand($db,$owner,$defend);}catch(RuntimeException $e){$status=$e->getCode();}
    duelAssert($status===403,'Le lanceur ne peut pas lancer l’Esprit de sa cible');
    foreach(['modifier'=>-70,'rollMode'=>'disadvantage','useJoker'=>true] as $option=>$value) {
        $status=0;try{duelCommand($db,$other,[...$defend,$option=>$value]);}catch(RuntimeException $e){$status=$e->getCode();}
        duelAssert($status===400,'Une option de dé interdite est refusée avant le jet ('.$option.')');
    }
    $saved=duelCommand($db,$other,$defend);
    $rows=applicationDomainRecords($db,['activity',$targetKey]);
    $result=applicationDomainPayload($rows,'activity')['statChecks'];
    $result=$result[findEntryIndex($result,$defend['checkId'])];
    duelAssert($saved['check']['provocationResult']==='spirit-resisted'&&count($saved['rolls'])===1
        &&$result['defenseRoll']['label']==='Résistance · Esprit · Provocation'&&$result['defenseRoll']['outcome']['threshold']===100
        &&$result['defenseRoll']['rollMode']==='normal'&&applicationDomainPayload($rows,$targetKey)['conditions']===[],
        'Base Esprit seule, pas de fatigue, désavantage, Joker ni état si elle suffit');

    $defend=$setupProvocation('manuel',0);
    $beforeSource=applicationDomainPayload(applicationDomainRecords($db,['token:duel-scene:duel-source']),'token:duel-scene:duel-source');
    $applied=duelCommand($db,$other,$defend);
    $rows=applicationDomainRecords($db,['activity','devices','token:duel-scene:duel-source',$targetKey]);
    duelAssert($applied['check']['provocationResult']==='applied'&&$applied['check']['sourceWon']===true&&count($applied['rolls'])===1
        &&in_array('Provocation',applicationDomainPayload($rows,$targetKey)['conditions'],true)
        &&empty(applicationDomainPayload($rows,'devices')['timedConditions'])
        &&applicationDomainPayload($rows,'token:duel-scene:duel-source')===$beforeSource,
        'Une cible ordinaire qui échoue reçoit un état manuel, le lanceur reste intact');
    $revision=domainClockRecord($db)['globalRevision'];
    $replayed=duelCommand(duelDb($schema),$other,$defend);
    duelAssert($replayed['deduplicated']===true&&$replayed['rolls']===$applied['rolls']&&domainClockRecord($db)['globalRevision']===$revision,
        'Le reçu de Provocation persiste et ne répète ni jet ni application');

    $calm=['version'=>1,'id'=>'fixture-calm','kind'=>'agitation-resistance','enabled'=>true,'percent'=>50];
    $defend=$setupProvocation('calme',0,['passiveAbilities'=>[$calm]]);
    $saved=duelCommand($db,$other,$defend);
    $rows=applicationDomainRecords($db,['activity',$targetKey]);
    $journal=array_column(applicationDomainPayload($rows,'activity')['rolls'],null,'id');
    $calmRoll=$journal[$saved['rolls'][1]['id']];
    $resisted=$calmRoll['outcome']['raw']<=50;
    duelAssert(count($saved['rolls'])===2&&$calmRoll['label']==='Résistance · Calme imperturbable · Provocation'
        &&$calmRoll['outcome']['threshold']===50&&$saved['check']['provocationResult']===($resisted?'calm-resisted':'applied')
        &&in_array('Provocation',applicationDomainPayload($rows,$targetKey)['conditions'],true)===!$resisted,
        'Après échec Esprit un seul jet Calme à 50 décide du statut');

    $defend=$setupProvocation('immune',0,['conditionImmunities'=>['Provocation'],'passiveAbilities'=>[$calm]]);
    $immune=duelCommand($db,$other,$defend);
    duelAssert($immune['check']['provocationResult']==='immune'&&count($immune['rolls'])===1&&!$immune['check']['sourceWon'],
        'Une immunité explicite protège sans jet Calme supplémentaire');

    $defend=$setupProvocation('persistance',0,['condition'=>'Provocation, Doute','conditions'=>['Provocation','Doute']]);
    $timers=dsEmpty();
    $timers['timedConditions']=[
        ['id'=>'sql-provocation-existing','sceneId'=>'duel-scene','targetTokenId'=>$target['id'],'label'=>'Provocation','remainingTurns'=>2,'introduced'=>true],
        ['id'=>'sql-doubt-existing','sceneId'=>'duel-scene','targetTokenId'=>$target['id'],'label'=>'Doute','remainingTurns'=>2,'introduced'=>true],
    ];
    upsertApplicationDomain($db,'devices',$timers,1,null);
    $applied=duelCommand($db,$other,$defend);
    $rows=applicationDomainRecords($db,['devices',$targetKey]);
    $after=array_column(applicationDomainPayload($rows,'devices')['timedConditions'],null,'id');
    duelAssert($applied['check']['provocationResult']==='applied'&&$after['sql-provocation-existing']['remainingTurns']===2
        &&$after['sql-provocation-existing']['introduced']===false&&$after['sql-doubt-existing']['introduced']===true
        &&applicationDomainPayload($rows,$targetKey)['conditions']===['Provocation','Doute'],
        'Le compteur précédemment introduit ne retirera pas la provocation manuelle et les autres états sont intacts');
    // The GM and the player can both see a stored prayer. Two open windows
    // must not spend that charge twice, even if they submit different IDs.
    $prayerId = 'ability-2cd21fa7-4e03-4167-b6e0-ccd87c3f4f43';
    $prayer = ['id'=>$prayerId,'name'=>'Prière SQL','effect'=>'movement','formula'=>'0','manualD100'=>true,
        'fatigueCost'=>5,'cooldownRounds'=>0,'restRecharge'=>'short','usesPerRest'=>2,'castingStatId'=>''];
    $sourceKey = 'token:duel-scene:duel-source';
    $charge = ['id'=>'sql-stored-55','abilityId'=>$prayerId,'rank'=>55];
    upsertApplicationDomain($db,$sourceKey,[...$source,'stats'=>[],'abilities'=>[$prayer],'prayerCharges'=>[$charge]],50,null);
    upsertApplicationDomain($db,'initiative:duel-scene',['active'=>false,'round'=>1,'order'=>[]],50,null);
    $args = ['action'=>'cast','sceneId'=>'duel-scene','sourceTokenId'=>'duel-source','targetTokenId'=>'duel-source',
        'abilityId'=>$prayerId,'requestId'=>'sql-prayer-initial-0001'];
    $before = domainClockRecord($db)['globalRevision'];
    $result = duelCommand($db,$owner,$args);
    $new = applicationDomainReadResponse(duelDb($schema),$before,'',$gm['id']);
    $keys = array_column($new['domains'],'key');
    sort($keys);
    $eventId = $result['cast']['completionCueEventId'];
    duelAssert(!$new['reset'] && $keys === ['activity',$sourceKey] && $new['revision'] === $before + 1
        && str_contains(json_encode($new),'prayer-d100') && str_contains(json_encode($new),$eventId),
        'SQL prayer emits just one revision, source and activity, including the reading');
    $_SERVER['HTTP_X_XAR_CLIENT_VERSION']='4.6.0';
    $legacy = applicationDomainReadResponse(duelDb($schema),$before,'',$gm['id']);
    duelAssert(!str_contains(json_encode($legacy),'prayer-d100'), 'Older GM delta omits the unsupported theme');
    unset($_SERVER['HTTP_X_XAR_CLIENT_VERSION']);
    $retry = duelCommand(duelDb($schema),$owner,$args);
    duelAssert($retry['deduplicated'] && $retry['prayerRank'] === $result['prayerRank']
        && domainClockRecord($db)['globalRevision'] === $new['revision'], 'A different SQL connection reuses the draw and cannot roll again');
    $db->beginTransaction();
    $before = domainClockRecord($db,true)['globalRevision'];
    foreach ([1,2] as $i) {
        $process = proc_open([PHP_BINARY,__FILE__,'context-worker',$schema],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,getenv());
        if (!is_resource($process)) throw new RuntimeException('Unable to start a local SQL worker.');
        $workers[] = [$process,$pipes];
        stream_set_timeout($pipes[1],12);
        duelAssert(trim((string)fgets($pipes[1])) === 'READY','Prayer SQL worker waiting on the shared transaction lock');
        fwrite($pipes[0],json_encode([...$args,'prayerChargeId'=>$charge['id'],'requestId'=>'sql-prayer-release-000'.$i],JSON_THROW_ON_ERROR)."\n");
        fflush($pipes[0]);
    }
    $db->commit();
    $replies = [];
    foreach ($workers as [$process,$pipes]) {
        $replies[] = json_decode((string)fgets($pipes[1]),true,512,JSON_THROW_ON_ERROR);
        $stderr = stream_get_contents($pipes[2]);
        foreach ($pipes as $pipe) fclose($pipe);
        duelAssert(proc_close($process) === 0 && $stderr === '', 'Prayer SQL worker terminates cleanly');
    }
    $workers = [];
    $statuses = array_column($replies,'status');
    sort($statuses);
    $rows = applicationDomainRecords($db,['activity',$sourceKey]);
    $remaining = applicationDomainPayload($rows,$sourceKey);
    $readings = applicationDomainPayload($rows,'activity')['abilityCueEvents'];
    duelAssert($statuses === [200,409] && domainClockRecord($db)['globalRevision'] === $before + 1
        && !in_array($charge['id'],array_column($remaining['prayerCharges'],'id'),true)
        && (float)$remaining['fatigue']['current'] === ($result['prayerRank'] >= 2 && $result['prayerRank'] <= 74 ? 5.0 : 10.0)
        && count(array_filter($readings,static fn(array $e):bool=>!empty($e['prayerReading']))) === 2,
        'Only one concurrent release succeeds, costs fatigue and adds an animation');
    $dismiss = ['action'=>'cast','sceneId'=>'duel-scene','prayerDismissId'=>$eventId,'requestId'=>'sql-prayer-dismiss-001'];
    $before = domainClockRecord($db)['globalRevision'];
    $ended = duelCommand($db,$gm,$dismiss);
    $retry = duelCommand(duelDb($schema),$gm,$dismiss);
    $delta = applicationDomainReadResponse(duelDb($schema),$before,'',$gm['id']);
    duelAssert($ended['prayerDismissed'] && $retry['deduplicated'] && $delta['revision'] === $before + 1
        && array_column($delta['domains'],'key') === ['activity']
        && !in_array($eventId,array_column($delta['domains'][0]['payload']['abilityCueEvents'],'id'),true),
        'Dismissing a reading publishes activity alone, with no second write or reset on a second PC');
    echo "Local MySQL stat check integration passed.\n";
}finally{
    if($db?->inTransaction())$db->rollBack();
    foreach ($workers as [$process,$pipes]) {
        if (is_resource($process)) proc_terminate($process);
        foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
        if (is_resource($process)) proc_close($process);
    }
    if(!preg_match('/^regie_duel_[a-f0-9]{16}$/D',$schema))throw new RuntimeException('Unsafe fixture cleanup');
    $admin->exec('DROP DATABASE IF EXISTS `'.$schema.'`');
}
