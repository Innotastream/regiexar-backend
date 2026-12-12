<?php
declare(strict_types=1);
require_once __DIR__ . '/ability-stat-check.php';

function onlineStatCheckUnitKey(array $token): string {
    $owner=applicationAbilityCastingOwner($token);
    return $owner['characterId']!==''?'character-'.$owner['characterId']:'token-'.$owner['tokenId'];
}
function onlineAppendStatCheck(array &$records,array &$pending,array $check): void {
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    $values=applicationTrimStatChecks($activity['statChecks']??[],(int)floor(microtime(true)*1000));
    if(count(array_filter($values,'applicationStatCheckPending'))>=XAR_STAT_CHECK_MAXIMUM)throw new RuntimeException('Le MJ doit terminer les duels en attente.',429);
    $activity['statChecks']=applicationTrimStatChecks([...$values,$check],(int)floor(microtime(true)*1000));
    queueOnlineDomainUpsert($pending,$records,'activity',$activity);
}
function onlineStatCheckScope(PDO $connection,array &$records,array &$pending,array $table,array $identity,array $check,bool $isGm,string $action): array {
    $sceneId=$check['sceneId'];$accountId=(string)$identity['id'];
    if((!$isGm||($check['generic']??false)===true&&$action!=='cancel')&&$sceneId!==onlineActiveSceneId($table))
        rejectOnlineCommand($connection,409,'La scène du duel a changé.','stat_check_scene_changed');
    if(($table['tacticalSync']['paused']??false)&&!($isGm&&$action==='cancel'))rejectOnlineCommand($connection,423,'La table est verrouillée.','table_locked');
    $mapKey='map:'.$sceneId;
    $indexKey='token-index:'.$sceneId;
    $sourceKey=onlineTokenDomainKey($sceneId,$check['sourceTokenId']);
    $targetKey=onlineTokenDomainKey($sceneId,$check['targetTokenId']);
    $keys=[$mapKey,$indexKey,$sourceKey,$targetKey];
    if($action==='defend')$keys[]='initiative:'.$sceneId;
    $records=array_replace($records,applicationDomainRecords($connection,array_values(array_filter($keys))));
    $map=onlineLightPendingDomainPayload($records,$pending,$mapKey);
    $source=onlineLightPendingDomainPayload($records,$pending,$sourceKey);
    $target=onlineLightPendingDomainPayload($records,$pending,$targetKey);
    $sourceOwned=$source!==[]&&onlineTokenControllerIdFromRecords($connection,$records,$source)===$accountId;
    $targetOwned=$target!==[]&&onlineTokenControllerIdFromRecords($connection,$records,$target)===$accountId;
    if($isGm&&$action==='cancel')return compact('source','target','map','sourceOwned','targetOwned');
    $allowed=match($action){
        'start','choose-opposition'=>$isGm||$sourceOwned,'defend'=>$isGm||$targetOwned,
        'set-context','validate','cancel'=>$isGm,default=>false};
    if(!$allowed)rejectOnlineCommand($connection,403,'Cette étape appartient à un autre participant.','stat_check_actor_forbidden');
    $order=onlineLightPendingDomainPayload($records,$pending,$indexKey)['order']??null;
    $visible=null;
    $sceneTokens=null;
    $scope=compact('source','target','map','sourceOwned','targetOwned');
    foreach(['source'=>$source,'target'=>$target] as $side=>$token){
        $id=$check[$side.'TokenId'];
        $key=$check[$side.'UnitKey']??null;
        $changed=$map===[]||($token['id']??null)!==$id||is_array($order)&&!in_array($id,$order,true)
            ||$key!==null&&onlineStatCheckUnitKey($token)!==$key||applicationIsNonCombatant($token)
            ||onlineTokenLayerId($token,$map)!==$check['layerId']||!onlineTokenOnActiveLayer($token,$map);
        if(!$changed&&!$isGm){
            $sceneTokens??=onlineSceneTokensForLights($connection,$records,$pending,$sceneId);
            $visible??=onlineMapDirectAttackVisibility($connection,$records,$map,$accountId,$sceneId,$sceneTokens);
            $changed=!$visible($token);
        }
        if($changed)
            rejectOnlineCommand($connection,409,'Une unité du duel a changé ou n’est plus visible.','stat_check_unit_changed');
        $owner=applicationAbilityCastingOwner($token);
        $sheet=$owner['characterId']!==''?onlineLightPendingDomainPayload($records,$pending,'character:'.$owner['characterId']):[];
        $rules=$sheet!==[]?synchronizeOnlineCharacterToken($token,$sheet):$token;
        $rules['controllerPlayerId']=onlineTokenControllerIdFromRecords($connection,$records,$token);
        $defeated=($check['generic']??false)===true
            ? onlineManualDeath($rules)||($rules['maxHp']??0)>0&&is_numeric($rules['hp']??null)&&$rules['hp']<=0
            : applicationAbilitySourceDefeated($rules);
        if($defeated)rejectOnlineCommand($connection,409,'Une unité du duel est KO ou morte.','stat_check_unit_defeated');
        $scope[$side.'Rules']=$rules;
        $scope[$side.'Character']=$sheet;
    }
    if (!$isGm&&$action==='start') {
        $fromSource=onlineAbilitySourceVisibility([...$map,'tokens'=>$sceneTokens],$source,$scope['sourceCharacter']?:null,$sceneId)['token'];
        if (!$fromSource($target))
            rejectOnlineCommand($connection,409,'La cible n’est pas visible depuis le pion qui lance le duel.','stat_check_unit_changed');
    }
    return $scope;
}

function applicationStatDuelNeedsContext(string $statId, array $opponent): bool
{
    return $statId === 'character-stat-spiritSocial'
        && applicationEnabledPassives($opponent, [], 'social-duel-disadvantage') !== [];
}

function applicationStatDuelContextSides(array $check, array $scope): array
{
    return [
        ...(applicationStatDuelNeedsContext($check['sourceStatId'],$scope['targetRules']) ? ['source'] : []),
        ...(applicationStatDuelNeedsContext($check['definition']['defenseStatId'],$scope['sourceRules']) ? ['target'] : []),
    ];
}

function applicationStatDuelContext(array $arguments, array $sides, array $initial = []): array
{
    $context=[];
    foreach (['source','target'] as $side) {
        $field=$side.'IsMan';
        if (array_key_exists($field,$arguments) && (!is_bool($arguments[$field])||!in_array($side,$sides,true)))
            throw new RuntimeException('Précisez le contexte du jet de Social concerné.',400);
        $value=$arguments[$field]??$initial[$field]??null;
        if (in_array($side,$sides,true)&&is_bool($value)) $context[$field]=$value;
    }
    return $context;
}

function onlineGenericStatDuelRoll(PDO $connection, array &$records, array &$pending, array $table, array $identity,
    array $check, array $scope, string $side, array $arguments): array
{
    $sceneId = $check['sceneId'];
    $source = $scope[$side.'Rules'];
    $sheet = $scope[$side.'Character'];
    $opposition = $side === 'target';
    $statId = $opposition ? $check['definition']['defenseStatId'] : $check['sourceStatId'];
    $stat = applicationAbilityCastingStat(onlineEnhancedStatRows($connection,$records,$pending,$source,$sceneId),$statId);
    if ($stat === null) rejectOnlineCommand($connection, 409, 'La caractéristique choisie a disparu.', 'stat_duel_stat_missing');
    $activity = $pending['activity']['payload'] ?? applicationDomainPayload($records, 'activity');
    $forced = ($check['context'][$side.'IsMan'] ?? false) === true
        && applicationStatDuelNeedsContext($statId,$scope[($opposition?'source':'target').'Rules']);
    $plan = ['sceneId'=>$sceneId,'label'=>'Duel de statistiques','statId'=>$statId,'statLabel'=>$stat['label'],
        'threshold'=>max(0,min(100,(int)$stat['value'])),
        'criticalFailureAsFailure'=>applicationRollCriticalFailureProtected($source,
            onlineAttackEnhancementState($connection,$records,$pending,$sceneId,$activity),$sceneId)];
    $rollArguments = array_intersect_key($arguments, array_fill_keys(['rollMode','modifier','modifierMode','useJoker'],true));
    if ($forced) $rollArguments['rollMode'] = 'disadvantage';
    if (applicationRequestsSpecialSuccess($rollArguments))
        onlineConsumeSpecialSuccess($connection,$records,$pending,$scope[$side],$sceneId);
    $public = onlineGmTokenVisibleToPlayers($connection,$records,$table,$scope['source'],$sceneId)
        && onlineGmTokenVisibleToPlayers($connection,$records,$table,$scope['target'],$sceneId);
    $cast = onlineAbilityCastingRoll($plan,$source,$identity,$rollArguments,$check['layerId'],$sheet,$public,$source['id']);
    $roll = $cast['roll'];
    $roll['label'] = 'Duel de statistiques · '.($opposition?'Opposition · ':'').$cast['statLabel'];
    $roll['mapEvent']['label'] = $opposition ? 'Opposition' : 'Duel de statistiques';
    $roll['mapEvent']['sourceTokenId'] = $source['id'];
    $roll['mapEvent']['targetTokenId'] = $scope[$opposition?'source':'target']['id'];
    $roll['mapEvent']['diceAppearance'] = onlineDiceAppearance($source,$source['controllerPlayerId']!=='');
    if (!$public) { $roll['visibility']='gm'; $roll['revealed']=false; }
    onlineAwardNaturalJoker($connection,$records,$pending,$source,$roll,$cast['outcome'],$sceneId);
    onlineAppendAbilityEffectRoll($records,$pending,$roll);
    if (($roll['outcome']['raw'] ?? null) !== null)
        onlineRecordCharacterLuckD100($connection,$records,$pending,$identity,$sheet['id']??'',[
            'formula'=>'1d100','rawD100'=>$roll['outcome']['raw'],'total'=>$roll['total']]);
    return $roll;
}

function onlineStartStatDuel(PDO $connection, array &$records, array &$pending, array $table, array $identity, array $arguments, bool $isGm): array
{
    $requestId = $arguments['requestId'] ?? null;
    if (!is_string($requestId) || !preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$requestId))
        rejectOnlineCommand($connection,400,'Référence de duel invalide.','stat_check_request_invalid');
    $check=['generic'=>true];
    foreach (['sceneId','layerId','sourceTokenId','targetTokenId'] as $field) {
        if (!validApplicationDomainIdentifier($arguments[$field]??null,80))
            rejectOnlineCommand($connection,400,'La scène ou les pions du duel sont invalides.','stat_duel_parties_invalid');
        $check[$field]=$arguments[$field];
    }
    $sourceStatId=$arguments['sourceStatId']??'';
    $defenseStatId=$arguments['defenseStatId']??'';
    if (!in_array($sourceStatId,applicationStatIds(),true)||!in_array($defenseStatId,applicationStatIds(),true))
        rejectOnlineCommand($connection,400,'Choisissez les deux caractéristiques du duel.','stat_duel_stats_invalid');
    $declared=[];
    foreach (['sourceIsMan','targetIsMan'] as $field) if (array_key_exists($field,$arguments)) {
        if (!$isGm) rejectOnlineCommand($connection,403,'Le MJ renseigne le contexte du duel.','stat_duel_context_forbidden');
        if (!is_bool($arguments[$field])) rejectOnlineCommand($connection,400,'Le contexte du duel est invalide.','stat_duel_context_invalid');
        $declared[$field]=$arguments[$field];
    }
    $signature=onlineCommandRequestSignature('stat.duel.start',[...$check,'sourceStatId'=>$sourceStatId,'defenseStatId'=>$defenseStatId,...$declared]);
    $accountId=(string)$identity['id'];
    $receipt=onlinePersistentCommandReceipt($connection,$records,'ability-check',$requestId,$accountId,$signature,'stat_check');
    $scope=onlineStatCheckScope($connection,$records,$pending,$table,$identity,$check,$isGm,'start');
    if ($receipt['receipt']!==null) {
        if (($receipt['receipt']['authoritySignature']??'')==='gm'&&!$isGm)
            rejectOnlineCommand($connection,403,'Ce reçu est réservé au mode MJ.','stat_check_receipt_gm');
        return [...$receipt['receipt']['result'],'deduplicated'=>true];
    }
    $sourceUnitKey=onlineStatCheckUnitKey($scope['source']);
    $targetUnitKey=onlineStatCheckUnitKey($scope['target']);
    if ($sourceUnitKey===$targetUnitKey)
        rejectOnlineCommand($connection,400,'Le duel demande deux unités différentes.','stat_duel_same_unit');
    $now=$receipt['now'];
    foreach (['source'=>$sourceStatId,'target'=>$defenseStatId] as $side=>$statId) {
        $stats=applicationUnitStatRows($scope[$side.'Rules']['stats']??[]);
        if (applicationAbilityCastingStat($stats,$statId)===null)
            rejectOnlineCommand($connection,409,'Une caractéristique choisie est absente de la fiche.','stat_duel_stat_missing');
    }
    $check=[...$check,'version'=>1,'id'=>'check-'.randomToken(16),'generic'=>true,'sourceStatId'=>$sourceStatId,
        'sourceUnitKey'=>$sourceUnitKey,'targetUnitKey'=>$targetUnitKey,
        'sourceName'=>$scope['sourceRules']['name']??'Unité','targetName'=>$scope['targetRules']['name']??'Cible',
        'abilityId'=>'stat-duel','abilityName'=>'Duel de statistiques','definition'=>[
            'version'=>1,'defenseStatId'=>$defenseStatId,'oppositionMode'=>'required','resultModifier'=>0,
        ],'status'=>'awaiting-context',
        'revision'=>1,'createdAt'=>$now,'updatedAt'=>$now];
    $sides=applicationStatDuelContextSides($check,$scope);
    $check['context']=applicationStatDuelContext($declared,$sides);
    $check['contextSides']=array_values(array_filter($sides,static fn(string $side):bool=>!isset($check['context'][$side.'IsMan'])));
    $roll=null;
    if ($check['contextSides']===[]) {
        $roll=onlineGenericStatDuelRoll($connection,$records,$pending,$table,$identity,$check,$scope,'source',[]);
        $check=applicationResolveGenericStatCheckSource($check,$roll,$now);
        onlineAppendAbilityRollActions($connection,$records,$pending,$identity,$check['sceneId'],[$roll]);
    }
    onlineAppendStatCheck($records,$pending,$check);
    $logged=onlineAppendPlayerAction($connection,$records,$pending,$identity,$check['sceneId'],[
        'kind'=>'ability','characterName'=>$check['sourceName'],'targetName'=>$check['targetName'],
        'summary'=>$roll!==null?'Duel de statistiques ouvert':'Duel de statistiques · contexte à préciser par le MJ']);
    $result=['check'=>publicApplicationStatCheck($check,$isGm,$scope['sourceOwned'],$scope['targetOwned'],false),
        'rolls'=>$roll!==null?[publicOnlineAttackRoll($roll,false,'roll')]:[],'deduplicated'=>false];
    onlineStorePersistentCommandReceipt($records,$pending,$receipt,'ability-check',$requestId,$accountId,
        (string)($logged['id']??$check['id']),$check['id'],$signature,$result,$isGm?'gm':'player');
    return $result;
}

function onlineRespondStatCheck(PDO $connection,array &$records,array &$pending,array $table,array $identity,array $arguments,bool $isGm): array {
    $requestId=(string)($arguments['requestId']??'');$accountId=(string)$identity['id'];
    if(!preg_match('/^[A-Za-z0-9_-]{16,80}$/D',$requestId))rejectOnlineCommand($connection,400,'Référence de duel invalide.','stat_check_request_invalid');
    $signature=applicationStatCheckRequestSignature($arguments);
    $context=onlinePersistentCommandReceipt($connection,$records,'ability-check',$requestId,$accountId,$signature,'stat_check');
    $checks=$context['activity']['statChecks']??[];
    $index=findEntryIndex($checks,(string)($arguments['checkId']??''));
    if($index<0)rejectOnlineCommand($connection,404,'Ce duel n’est plus disponible.','stat_check_missing');
    $check=$checks[$index];$action=(string)($arguments['action']??'');
    $scope=onlineStatCheckScope($connection,$records,$pending,$table,$identity,$check,$isGm,$action);
    if($context['receipt']!==null){
        if(($context['receipt']['authoritySignature']??'')==='gm'&&!$isGm)rejectOnlineCommand($connection,403,'Ce reçu est réservé au mode MJ.','stat_check_receipt_gm');
        return [...$context['receipt']['result'],'deduplicated'=>true];
    }
    // Validate the stage before rolling or consuming a Joker.
    if(!applicationStatCheckPending($check)||($arguments['expectedRevision']??null)!==$check['revision'])
        rejectOnlineCommand($connection,409,'Le duel a changé. Actualisez son résultat.','stat_check_revision_changed');
    $roll=null;
    $defenseRoll = $action === 'defend' || $action === 'validate' && $check['status'] === 'awaiting-validation';
    if($action==='defend'){
        if($check['status']!=='awaiting-opposition')rejectOnlineCommand($connection,409,'Aucune opposition n’est attendue.','stat_check_stage_changed');
        if (($check['generic']??false)===true) {
            $roll=onlineGenericStatDuelRoll($connection,$records,$pending,$table,$identity,$check,$scope,'target',$arguments);
        } else {
        $target=$scope['target'];$owner=applicationAbilityCastingOwner($target);
        $character=$owner['characterId']!==''?onlineLightPendingDomainPayload($records,$pending,'character:'.$owner['characterId']):[];
        $rules=$character!==[]?synchronizeOnlineCharacterToken($target,$character):$target;
        $rules['controllerPlayerId']=onlineTokenControllerIdFromRecords($connection,$records,$target);
        $ability=['id'=>'duel-'.$check['id'],'name'=>$check['abilityName'],'effect'=>'movement',
            'castingStatId'=>$check['definition']['defenseStatId'],'manaCost'=>0,'fatigueCost'=>0,'hpCost'=>0,'cooldownRounds'=>0];
        $plan=onlinePrepareAbilityCasting($connection,$ability,$rules,$check['sceneId'],onlineLightPendingDomainPayload($records,$pending,'initiative:'.$check['sceneId']),$context['activity']);
        if(applicationRequestsSpecialSuccess($arguments))onlineConsumeSpecialSuccess($connection,$records,$pending,$target,$check['sceneId']);
        $cast=onlineAbilityCastingRoll($plan,$rules,$identity,$arguments,$check['layerId'],$character,
            $isGm&&onlineGmTokenVisibleToPlayers($connection,$records,$table,$target,$check['sceneId']),$target['id']);
        $roll=$cast['roll'];$roll['label']=$check['abilityName'].' · Opposition · '.$cast['statLabel'];
        $roll['mapEvent']['label']='Opposition';
        onlineAppendAbilityEffectRoll($records,$pending,$roll);
        if(($roll['outcome']['raw']??null)!==null)onlineRecordCharacterLuckD100($connection,$records,$pending,$identity,$owner['characterId']?:($target['characterId']??''),[
            'formula'=>'1d100','rawD100'=>$roll['outcome']['raw'],'total'=>$roll['total']]);
        }
    } elseif ($action==='set-context') {
        if (($check['generic']??false)!==true || $check['status']!=='awaiting-context')
            rejectOnlineCommand($connection,409,'Ce duel n’attend plus son contexte.','stat_check_stage_changed');
        $sides=applicationStatDuelContextSides($check,$scope);
        try { $check['context']=applicationStatDuelContext($arguments,$sides,$check['context']??[]); }
        catch (RuntimeException $error) { rejectOnlineCommand($connection,400,$error->getMessage(),'stat_duel_context_invalid'); }
        if (count($check['context'])!==count($sides))
            rejectOnlineCommand($connection,400,'Renseignez le contexte de chacun des participants indiqués.','stat_duel_context_invalid');
        $check['contextSides']=[];
        $roll=onlineGenericStatDuelRoll($connection,$records,$pending,$table,$identity,$check,$scope,'source',[]);
    }
    try{$next=applicationAdvanceStatCheck($check,$arguments,$roll,$context['now']);}
    catch(RuntimeException $error){rejectOnlineCommand($connection,$error->getCode()?:409,$error->getMessage(),'stat_check_conflict');}
    if($action==='validate'){$roll=$next[$defenseRoll?'defenseRoll':'sourceRoll'];onlineAppendAbilityEffectRoll($records,$pending,$roll);}
    if($roll!==null&&($action!=='validate'||($check['generic']??false)!==true))
        onlineAppendAbilityRollActions($connection,$records,$pending,$identity,$check['sceneId'],[$roll]);
    $activity=$pending['activity']['payload']??applicationDomainPayload($records,'activity');
    $checks=$activity['statChecks']??[];$index=findEntryIndex($checks,$check['id']);$checks[$index]=$next;
    $activity['statChecks']=applicationTrimStatChecks($checks,$context['now']);queueOnlineDomainUpsert($pending,$records,'activity',$activity);
    $label=match($next['status']){
        'completed'=>($next['sourceWon']??false)?'Duel réussi · suite à arbitrer par le MJ':'La cible résiste',
        'cancelled'=>'Duel annulé','awaiting-validation'=>'Opposition remarquable à valider',
        'awaiting-source-validation'=>'Jet remarquable à valider',default=>'Opposition attendue',
    };
    $logged=onlineAppendPlayerAction($connection,$records,$pending,$identity,$check['sceneId'],[
        'kind'=>'ability','characterName'=>$check['sourceName'],'targetName'=>$check['targetName'],'summary'=>$check['abilityName'].' · '.$label]);
    $result=['check'=>publicApplicationStatCheck($next,$isGm,$scope['sourceOwned'],$scope['targetOwned'],false),
        'rolls'=>$roll!==null?[publicOnlineAttackRoll($roll,false,$defenseRoll?'opposition':'roll')]:[],'deduplicated'=>false];
    onlineStorePersistentCommandReceipt($records,$pending,$context,'ability-check',$requestId,$accountId,(string)($logged['id']??('duel-'.$check['id'])),$check['id'],$signature,$result,$isGm?'gm':'player');
    return $result;
}
