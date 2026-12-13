<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY',true);
require __DIR__.'/tactical-lifecycle.php';

$db=fixture();
$mj=['id'=>'account-gm','display_name'=>'MJ fictif','effective_mode'=>'gm','permanent_role'=>'gm'];
$player=['id'=>'account-player','display_name'=>'Joueur fictif','effective_mode'=>'player','permanent_role'=>'player'];
$initialRevision=$db->revision;
recordOnlineDiceDiscordFailure($db,$mj);
$mjNotice=$db->payload('activity')['discordDiceFailures'][$mj['id']]['id'];
requireTactical($db->revision===$initialRevision+1&&is_string($mjNotice)&&$mjNotice!=='',
    'A failed delivery records one bounded notification in its own committed revision.');
$activity=$db->payload('activity');
recordOnlineDiceDiscordFailure($db,$mj);
requireTactical($db->revision===$initialRevision+1&&$db->payload('activity')===$activity&&!$db->inTransaction(),
    'A repeated decision during the cooldown does not write or replace the failure notice.');
recordOnlineDiceDiscordFailure($db,$player);
$playerNotice=$db->payload('activity')['discordDiceFailures'][$player['id']]['id'];
requireTactical($db->revision===$initialRevision+2&&$playerNotice!==$mjNotice,
    'A separate account receives a separate notification.');

$full=domainsToApplicationState($db->domains,$db->revision);
$outsider=['id'=>'account-other','display_name'=>'Autre compte','effective_mode'=>'player'];
requireTactical(publicPlayerState($full,$player,[])['discordDiceFailureId']===$playerNotice
    && !isset(publicPlayerState($full,$outsider,[])['discordDiceFailureId'])
    && !isset(publicPlayerState($full,$player,[],true)['discordDiceFailureId']),
    'The player gets only their own identifier and the Stream never receives it.');
$ownGm=applicationDomainReadResponse($db,0,'',$mj['id']);
$otherGm=applicationDomainReadResponse($db,0,'','account-different-mj');
$activityFrom=static fn(array $response):array=>array_column($response['domains'],'payload','key')['activity'];
requireTactical($ownGm['discordDiceFailureId']===$mjNotice&&!isset($otherGm['discordDiceFailureId'])
    && !isset($activityFrom($ownGm)['discordDiceFailures']) && !isset($activityFrom($otherGm)['discordDiceFailures']),
    'The MJ feed sends only an account-scoped identifier and strips the stored mapping.');

$old=$db->payload('activity');
$old['discordDiceFailures'][$player['id']]['at']-=120001;
$db->put('activity',$old);
$full=domainsToApplicationState($db->domains,$db->revision);
requireTactical(!isset(publicPlayerState($full,$player,[])['discordDiceFailureId'])
    && applicationDiscordDiceFailureId($old,$mj['id'])===$mjNotice,
    'An expired notice is ignored without altering another account’s live notice.');
echo json_encode(['ok'=>true,'checks'=>$GLOBALS['checks'],'productionAccess'=>false],JSON_THROW_ON_ERROR),"\n";
