<?php
declare(strict_types=1);
// Continuation of mysql-wallet-theft.php, inside its disposable schema and local opt-in.
if (!isset($db, $schema, $gm, $alice, $bob) || !preg_match('/^regie_theft_[a-f0-9]{16}$/D', $schema)) exit(0);
$db->exec('ALTER TABLE application_domains ADD schema_version INT DEFAULT 1, ADD revision INT DEFAULT 1,
    ADD updated_at DATETIME DEFAULT CURRENT_TIMESTAMP, ADD updated_by_account_id VARCHAR(128) NULL');
$save = static fn(string $key, array $value) => upsertApplicationDomain($db, $key, $value, 2, 'first', false);
$ground = ['activeLayerId'=>'ground','naturalWidth'=>1600,'naturalHeight'=>900,'gridSize'=>50];
$hero = ['id'=>'hero','name'=>'A','characterId'=>'a','x'=>50,'y'=>50,'layerId'=>'ground','hp'=>60,'maxHp'=>60,'size'=>40];
$friend = [...$hero,'id'=>'friend','name'=>'B','x'=>51,'characterId'=>'b'];
$guard = ['id'=>'g1','name'=>'Garde','x'=>52,'y'=>50,'size'=>40,'layerId'=>'ground','hp'=>50,'maxHp'=>50,
    'stats'=>[['id'=>'dex','label'=>'Dextérité','value'=>'75'],['id'=>'sense','label'=>'Instinct','value'=>'60']]];
$reinforcement = [...$guard,'id'=>'g2','x'=>53];
$table = ['activeSceneId'=>'ruins_1'];
$save('table', $table);
$order = ['hero','friend','g1','g2','test'];
foreach (['ruins_1','ruins_2'] as $scene) {
    $save('map:'.$scene, $ground);
    $save('token-index:'.$scene, ['order'=>$order]);
    foreach ([$hero,$friend,$guard,$reinforcement] as $token) $save('token:'.$scene.':'.$token['id'], $token);
}
$zero = walletZeroCoins();
$ask = static fn(string $id='g1',string $scene='ruins_1'): array =>
    privateRequest('creature-read',['sceneId'=>$scene,'creatureTokenId'=>$id]);
$purse = static fn(string $id='g1',string $scene='ruins_1'): array => walletCommand($db,$gm,$ask($id,$scene))['wallet'];
$configure = static fn(string $id,array $amount,array $fakes,array $before=[]): array => privateRequest('creature-set',[
    'sceneId'=>'ruins_1','creatureTokenId'=>$id,'coins'=>$amount,'counterfeit'=>$fakes,
    'expectedActual'=>$before['actual'] ?? $zero, 'expectedCounterfeit'=>$before['counterfeit'] ?? $zero]);
$empty = ['actual'=>$zero,'counterfeit'=>$zero];
assertPrivate($purse() === $empty && !(int)$db->query("SELECT COUNT(*) FROM character_wallets WHERE character_key LIKE 'token:%'")->fetchColumn(),
    'Reading an unconfigured creature does not materialize a balance.');
$set = $configure('g1', walletCoinsForValue(10), walletCoinsForValue(4));
foreach ([$set,$ask()] as $request) refusesPrivate(fn()=>walletCommand($db,$alice,$request),403,'wallet_mj_only');
foreach ([['coins'=>[]],['coins'=>['gold'=>1]],['expectedCounterfeit'=>null],['coins'=>[...$zero,'gold'=>101]],
    ['coins'=>[...$zero,'silver'=>1]],['counterfeit'=>walletCoinsForValue(11)]] as $invalid) {
    refusesPrivate(fn()=>walletCommand($db,$gm,[...$set,...$invalid]),422,'invalid_wallet_request');
}
$initial = walletCommand($db,$gm,$set)['wallet'];
assertPrivate($initial === $purse() && $initial === walletCommand($db,$gm,$set)['wallet'] && $purse('g2') === $empty,
    'Identical reinforcements have separate purses. An identical set retry is harmless.');
refusesPrivate(fn()=>walletCommand($db,$gm,[...$set,'counterfeit'=>$zero]),409,'wallet_request_conflict');
refusesPrivate(fn()=>walletCommand($db,$other,$configure('g1',$zero,$zero)),409,'wallet_balance_changed');
refusesPrivate(fn()=>walletCommand($db,$other,$configure('g1',$zero,$zero,[...$initial,'counterfeit'=>$zero])),409,'wallet_balance_changed');
foreach (['characterId'=>'a','linkedTokenId'=>'echo','independentClone'=>true,'cloneSourceTokenId'=>'g1','deviceId'=>'one',
    'controllerPlayerId'=>'bob','kind'=>'item','terrainBarrier'=>true,'nonCombatant'=>true] as $key=>$value) {
    $save('token:ruins_1:test', [...$guard,'id'=>'test',$key=>$value]);
    refusesPrivate(fn()=>$purse('test'),404,'wallet_not_found');
}
$save('token:ruins_1:test',[...$guard,'id'=>'test','bestiaryRole'=>'peaceful','nonCombatant'=>true]);
assertPrivate($purse('test') === $empty, 'A peaceful NPC may carry money.');
$save('token:ruins_1:g1', [...$guard,'x'=>54,'layerId'=>'upper']);
$save('map:ruins_1', [...$ground,'activeLayerId'=>'upper']);
assertPrivate($purse() === $initial, 'A real domain upsert, movement and floor change keep the purse.');
$save('table', ['activeSceneId'=>'ruins_2']);
assertPrivate($purse('g1','ruins_2') === $empty, 'A second scene with the same token id starts empty.');
refusesPrivate(fn()=>$purse(),404,'wallet_not_found');
$save('table',$table);
$save('map:ruins_1',$ground);
$save('token:ruins_1:g1',$guard);
$convert = $configure('g2', [...$zero,'copper'=>100], walletCoinsForValue(50));
$converted = walletCommand($db,$gm,$convert)['wallet'];
assertPrivate($converted === ['actual'=>[...$zero,'copper'=>100],'counterfeit'=>walletCoinsForValue(50)]
    && walletCommand($db,$gm,$configure('g2',[...$zero,'copper'=>200],walletCoinsForValue(50),$converted))['wallet']['actual'] === [...$zero,'silver'=>1,'copper'=>100],
    'Creature configuration converts true and false currency separately, even on a second update.');
walletCommand($db,$gm,$configure('g2',$zero,$zero,$purse('g2')));
$attempt = static fn(array $fields=[]): array => privateRequest('pickpocket', [
    'sceneId'=>'ruins_1','characterId'=>'a','targetTokenId'=>'g1','size'=>'small',...$fields]);
$animal = static fn(array $fields=[]): array => privateRequest('pickpocket', [
    'sceneId'=>'ruins_1','sourceTokenId'=>'g2','targetId'=>'b','size'=>'small',...$fields]);
$gmSteals = static fn(array $body, int ...$values): array => walletPickpocket($db, $gm, '', $body['requestId'], $body, privateDraws(...$values));
refusesPrivate(fn()=>walletCommand($db,$alice,$animal()),404,'wallet_not_found');
refusesPrivate(fn()=>walletCommand($db,$alice,$attempt(['sourceTokenId'=>'g2'])),422,'invalid_wallet_request');
refusesPrivate(fn()=>walletCommand($db,$alice,$attempt(['targetId'=>'b'])),422,'invalid_wallet_request');
refusesPrivate(fn()=>walletCommand($db,$alice,$attempt(['sceneId'=>''])),422,'invalid_wallet_request');
refusesPrivate(fn()=>walletCommand($db,$gm,$animal(['size'=>'all'])),422,'invalid_wallet_request');
refusesPrivate(fn()=>walletCommand($db,$bob,$attempt()),404,'wallet_not_found');
foreach ([['hidden'=>true],['layerId'=>'upper']] as $changed) {
    $save('token:ruins_1:g1',[...$guard,...$changed]);
    refusesPrivate(fn()=>$steal($attempt()),403,'wallet_target_unavailable');
}
$save('token:ruins_1:g1',[...$guard,'dimSilhouette'=>true]);
refusesPrivate(fn()=>$steal($attempt()),404,'wallet_not_found');
$save('token:ruins_1:g1',$guard);
$raster = applicationRasterDimensions(1600,900);
$fog = ['version'=>XAR_FOG_MASK_VERSION,'enabled'=>true,...$raster,
    'mask'=>rtrim(strtr(base64_encode(str_repeat(chr(255),intdiv($raster['width']*$raster['height']+7,8))),'+/','-_'),'=')];
assertPrivate(validApplicationFogState($fog), 'The complete obscuring fog is in production mask format.');
$save('map:ruins_1',[...$ground,'fog'=>$fog]);
refusesPrivate(fn()=>$steal($attempt()),403,'wallet_target_unavailable');
refusesPrivate(fn()=>$steal($claim(['sceneId'=>'ruins_1','size'=>'all'])),403,'wallet_target_unavailable');
$save('map:ruins_1',$ground);
$save('token:ruins_1:hero',[...$hero,'linkedTokenId'=>'secondary']);
refusesPrivate(fn()=>$steal($attempt()),403,'wallet_target_unavailable');
$save('token:ruins_1:hero',$hero);
$save('token:ruins_1:hero',[...$hero,'cloneSourceCharacterId'=>'a']);
refusesPrivate(fn()=>$steal($attempt()),403,'wallet_target_unavailable');
$save('token:ruins_1:hero',$hero);
$save('token:ruins_1:friend',[...$friend,'layerId'=>'upper']);
refusesPrivate(fn()=>$gmSteals($animal()),409,'wallet_target_unavailable');
$save('token:ruins_1:friend',$friend);
$save('table',[...$table,'tacticalSync'=>['paused'=>true]]);
refusesPrivate(fn()=>$steal($attempt()),423,'tactical_sync_paused');
$save('table',$table);
$save('token:ruins_1:g2',[...$reinforcement,'conditions'=>['Endormi']]);
refusesPrivate(fn()=>$gmSteals($animal()),409,'wallet_actor_unavailable');
$save('token:ruins_1:g2',$reinforcement);
assertPrivate($purse() === $initial && $purse('g2') === $empty, 'All invalid attempts left funds intact.');
$gmStart = $cursor('first')['privateCursor'] ?? 0;
$secondStart = (int)$db->query("SELECT last_id FROM private_table_heads WHERE account_id='second' AND role_key='g'")->fetchColumn();
$playerStart = [$read($alice), $read($bob)];
$failed = $attempt();
$failure = $steal($failed,45,30);
assertPrivate(!$failure['theft']['success'] && $purse() === $initial && $failure === $steal($failed)
    && count($read($gm,$gmStart)) === 1 && count($read($other,$secondStart)) === 1 && [$read($alice),$read($bob)] === $playerStart,
    'A failed player theft moves nothing and alerts each MJ once, privately, including on retry.');
$save('token:ruins_1:g1',[...$guard,'conditions'=>['Endormie']]);
$won = $attempt();
$before = $view($gm,'a');
$result = $steal($won,36,31,2,75,0,76,0);
assertPrivate($result['theft'] === ['success'=>true,'coins'=>walletCoinsForValue(2)] && !isset($result['wallet']['actual'])
    && $purse() === ['actual'=>walletCoinsForValue(8),'counterfeit'=>walletCoinsForValue(2)]
    && walletCoinValue($view($gm,'a')['counterfeit']) === walletCoinValue($before['counterfeit']) + 2
    && count($read($gm,$gmStart)) === 1, 'Sleeping defense penalty, forged currency transfer and no new alert on success.');
$save('token:ruins_1:g1',[...$guard,'hidden'=>true]);
assertPrivate($result === $steal($won) && walletCoinValue($purse()['actual']) === 8, 'A receipt prevents replay after a visibility change.');
$save('token:ruins_1:g1',$guard);
refusesPrivate(fn()=>walletCommand($db,$gm,$configure('g1',$zero,$zero,$initial)),409,'wallet_balance_changed');
$save('token:ruins_1:g2',[...$reinforcement,'hidden'=>true]);
$bobStart = $cursor('bob')['privateCursor'];
$attemptFromGuard = $animal();
assertPrivate(!$gmSteals($attemptFromGuard,76,95)['theft']['success'] && !$gmSteals($attemptFromGuard)['theft']['success']
    && count($read($bob,$bobStart)) === 1 && str_starts_with($read($bob,$bobStart)[0]['text'],'Une créature'),
    'Only the victim sees a failed hidden creature attempt. The hidden name stays secret.');
$save('token:ruins_1:g2',$reinforcement);
$save('devices',['timedConditions'=>[['targetTokenId'=>'friend','label'=>'Pétrifié','sceneId'=>'ruins_1','remainingTurns'=>2]]]);
$ownerBefore = $view($bob,'b');
assertPrivate($gmSteals($animal(),75,2,1,0,1,0)['wallet'] === ['actual'=>walletCoinsForValue(2),'counterfeit'=>$zero]
    && $ownerBefore === $view($bob,'b'), 'Creature DEX against a timed petrification. No defense roll, balance remains uncounted.');
assertPrivate(!$steal($claim(),61)['theft']['success'] && $steal($claim(),60,2,1,0,1,0)['theft']['success'],
    'The same timed effect is applied on legacy player theft, with no free success for a failed attempt.');
$save('devices',[]);
$save('token:ruins_1:g1',[...$guard,'hp'=>0]);
refusesPrivate(fn()=>$steal($attempt(['size'=>'all'])),409,'wallet_target_alive');
$save('token:ruins_1:g1',$guard);
$save('token:ruins_1:g2',$reinforcement);
$save('character:b',['id'=>'b','name'=>'B','ownerPlayerId'=>'bob','stats'=>['dexterity'=>60,'instinct'=>60],
    'resources'=>['hp'=>-25,'maxHp'=>100]]);
refusesPrivate(fn()=>$steal($claim(['sceneId'=>'ruins_1','size'=>'all'])),409,'wallet_target_alive');
refusesPrivate(fn()=>walletCommand($db,$bob,privateRequest('pickpocket',['characterId'=>'b','targetId'=>'a','size'=>'small'])),409,'wallet_actor_unavailable');
$race = static function(string $mode,array $participants,string $lock) use ($db,$schema): array {
    $db->beginTransaction();
    $db->prepare('SELECT domain_key FROM application_domains WHERE domain_key=? FOR UPDATE')->execute([$lock]);
    $workers = [];
    foreach ($participants as $arguments) {
        $worker = proc_open([PHP_BINARY,dirname(__DIR__).'/mysql-wallet-theft.php','parallel',$schema,$mode,...$arguments],
            [1=>['pipe','w'],2=>['pipe','w']], $pipes);
        if (!is_resource($worker)) throw new RuntimeException('Worker unavailable');
        $workers[] = [$worker,$pipes];
    }
    $db->commit();
    $amounts = [];
    foreach ($workers as [$worker,$pipes]) {
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($worker) !== 0 || !ctype_digit($out) || $err !== '') throw new RuntimeException($out . $err);
        $amounts[] = (int)$out;
    }
    sort($amounts);
    return $amounts;
};
$same = bin2hex(random_bytes(16));
assertPrivate($race('creature',[[$same],[$same]],'token:ruins_1:g1') === [2,2]
    && $purse('g1')['actual'] === walletCoinsForValue(6) && $purse('g2')['actual'] === walletCoinsForValue(4),
    'Concurrent GM creature-to-creature attempts with one request id transfer once.');
$save('character:b',['id'=>'b','name'=>'B','ownerPlayerId'=>'bob','stats'=>['dexterity'=>60,'instinct'=>60],
    'resources'=>['hp'=>100,'maxHp'=>100]]);
$save('token:ruins_1:g1',[...$guard,'hp'=>-1]);
$beforeLoot = [$read($gm),$read($alice),$read($bob)];
$beforeTotal = walletCoinValue($view($gm,'a')['actual']) + walletCoinValue($view($gm,'b')['actual']);
$pair = [[bin2hex(random_bytes(16)),'alice','a'],[bin2hex(random_bytes(16)),'bob','b']];
assertPrivate($race('loot',$pair,'token:ruins_1:g1') === [0,6] && $purse() === $empty
    && walletCoinValue($view($gm,'a')['actual']) + walletCoinValue($view($gm,'b')['actual']) === $beforeTotal+6
    && [$read($gm),$read($alice),$read($bob)] === $beforeLoot,
    'Two players loot a dead guard simultaneously, no dice, no duplication and no conversation.');
$save('character:b',['id'=>'b','name'=>'B','ownerPlayerId'=>'bob','stats'=>['dexterity'=>60,'instinct'=>60],
    'resources'=>['hp'=>-26,'maxHp'=>100]]);
$nearCapacity = [...walletInitialState(),'actual'=>walletCoinsForValue(994990),'coins'=>walletCoinsForValue(994990)];
$body = [...walletInitialState(),'actual'=>walletCoinsForValue(10),'coins'=>walletCoinsForValue(10),
    'counterfeit'=>walletCoinsForValue(2),'observedMintValue'=>2,'pouch'=>walletCoinsForValue(20101),
    'knownPouch'=>walletCoinsForValue(20101),'pouchMint'=>['copper'=>1,'silver'=>10,'gold'=>10000]];
walletWriteState($db,'character:a',$nearCapacity);
walletWriteState($db,'character:b',$body);
$observed = $view($bob,'b');
$sameLoot = [bin2hex(random_bytes(16)),'alice','a'];
$amounts = $race('loot-player',[$sameLoot,$sameLoot],'character:b');
$remains = walletReadState($db,'character:b');
assertPrivate($amounts === [5010,5010] && $view($gm,'a')['actual'] === ['copper'=>100,'silver'=>99,'gold'=>99]
    && $view($gm,'a')['counterfeit'] === walletCoinsForValue(5002)
    && $remains['actual'] === walletCoinsForValue(5000) && $remains['counterfeit'] === walletCoinsForValue(5000)
    && $remains['pouch'] === walletCoinsForValue(10101) && $remains['pouchMint'] === ['copper'=>1,'silver'=>10,'gold'=>0]
    && $observed === $view($bob,'b') && [$read($gm),$read($alice),$read($bob)] === $beforeLoot,
    'Player body loot: a concurrent retry gives one exact transfer, preserves hidden balances and makes counterfeit change.');
$discard = privateRequest('discard-pouch',['characterId'=>'b','expectedPouch'=>$observed['pouch']]);
foreach ([$gm,$alice] as $wrong) refusesPrivate(fn()=>walletCommand($db,$wrong,$discard),404,'wallet_not_found');
refusesPrivate(fn()=>walletCommand($db,$bob,[...$discard,'expectedPouch'=>null]),422,'invalid_wallet_request');
refusesPrivate(fn()=>walletCommand($db,$bob,[...$discard,'expectedPouch'=>$remains['pouch']]),409,'wallet_balance_changed');
$afterDiscard = walletCommand($db,$bob,$discard)['wallet'];
$cleared = walletReadState($db,'character:b');
unset($observed['pouch']);
assertPrivate($afterDiscard === $observed && $cleared === [...$remains,'knownPouch'=>$zero,'pouch'=>$zero,'pouchMint'=>$zero],
    'Discard uses the known pocket even after hidden loot, clears its mint and leaves the main balance untouched.');
walletWriteState($db,'character:b',$body);
assertPrivate(walletCommand($db,$bob,$discard)['wallet']['pouch'] === $body['pouch'],
    'Retrying discard after new coins were isolated does not discard them again.');
$save('character:b',['id'=>'b','name'=>'B','ownerPlayerId'=>'bob','resources'=>['hp'=>80,'maxHp'=>100],'healthOverride'=>'dead']);
walletWriteState($db,'character:a',walletInitialState());
assertPrivate($steal($claim(['sceneId'=>'ruins_1','size'=>'all']))['theft']['coins'] === ['copper'=>111,'silver'=>0,'gold'=>2]
    && $view($gm,'a')['counterfeit'] === walletCoinsForValue(10013),
    'An explicit manual death overrides positive HP, ordinary and suspicious coins are all transferred.');
$save('token:ruins_1:g1',$guard);
walletCommand($db,$gm,$configure('g1',walletCoinsForValue(17),$zero));
$db->exec("DELETE FROM application_domains WHERE domain_key='token:ruins_1:g1'");
$save('token:ruins_1:g1',$guard);
assertPrivate($purse() === $empty && $purse('g2')['actual'] === walletCoinsForValue(4)
    && !(int)$db->query("SELECT COUNT(*) FROM character_wallet_receipts WHERE character_key='token:ruins_1:g1'")->fetchColumn(),
    'A removed token cannot donate its purse or receipts to a replacement, preserving the reinforcement.');
assertPrivate(!str_contains(json_encode(walletEmergencyBalances($db,$gm),JSON_THROW_ON_ERROR),'g2'),
    'Emergency sheets never include creature balances.');

// Use the production private cursor and a real character luck row, with no roll history or public table write.
$db->exec('CREATE TABLE live_connections(session_token_hash BINARY(32),opened_at DATETIME(3),expires_at DATETIME(3))');
$db->exec("INSERT INTO live_connections
    SELECT token_hash, UTC_TIMESTAMP(3), DATE_ADD(UTC_TIMESTAMP(3),INTERVAL 1 MINUTE) FROM auth_sessions
    WHERE account_id IN ('alice','bob','first','gone')");
$bill = static function(int $price) use ($db,$alice): array {
    $request = privateRequest('request-payment',['characterId'=>'a','coins'=>walletCoinsForValue($price)]);
    $pending = walletCommand($db,$alice,$request)['wallet']['pendingPayment'];
    return privateRequest('approve-payment',['characterId'=>'a','paymentRequestId'=>$pending['id']]);
};
$charge = static fn(array $request,int ...$draws): array => walletCommand($db,$gm,$request,privateDraws(...$draws))['wallet'];
$fund = static function(int $total, int $fake) use ($db): void {
    walletWriteState($db,'character:a',[...walletInitialState(),'actual'=>walletCoinsForValue($total),'coins'=>walletCoinsForValue($total),
        'counterfeit'=>walletCoinsForValue($fake),'observedMintValue'=>$fake]);
};
$fund(10003,3);
$paid = $charge($bill(1023));
assertPrivate($paid['lastPayment']['status'] === 'approved' && !isset($paid['lastPayment']['chance'])
    && $paid['actual'] === walletCoinsForValue(8980) && $paid['counterfeit'] === walletCoinsForValue(3),
    'The merchant takes only the genuine gold and returns 89 silver 77 copper, no chance test.');
$fund(10000,10000);
$goldPaid = $charge($bill(1),30);
assertPrivate($goldPaid['lastPayment']['chance'] === ['raw'=>30,'modifier'=>-20,'threshold'=>30,'success'=>true]
    && $goldPaid['lastPayment']['status'] === 'approved' && $goldPaid['actual'] === walletCoinsForValue(9999)
    && $goldPaid['counterfeit'] === walletZeroCoins() && !isset($view($alice,'a')['coinFaces']),
    'One counterfeit gold used for a one-copper price uses default Luck and returns entirely genuine change.');
$save('luck',['characters'=>['a'=>['rollCount'=>2,'rawTotal'=>150,'updatedAt'=>'2026-12-15T13:00:00Z']]]);
$fund(200,100);
$plain = $charge($bill(1),1);
assertPrivate(!isset($plain['lastPayment']['chance']) && $plain['counterfeit'] === walletCoinsForValue(100),
    'A genuine silver drawn from a mixed stack requires no Luck roll.');
$fund(200,100);
$silverPaid = $charge($bill(1),0,65);
assertPrivate($silverPaid['lastPayment']['chance'] === ['raw'=>65,'modifier'=>-10,'threshold'=>65,'success'=>true]
    && $silverPaid['counterfeit'] === walletZeroCoins(), 'A counterfeit silver uses dynamic character Luck, minus ten.');
$fund(10101,10101);
$failedPayment = $bill(10101);
$heads = static fn(): array => $db->query('SELECT account_id,role_key,last_id FROM private_table_heads ORDER BY account_id,role_key')->fetchAll(PDO::FETCH_ASSOC);
$beforeHeads = $heads();
$public = static fn(): array => $db->query('SELECT domain_key,payload FROM application_domains ORDER BY domain_key')->fetchAll(PDO::FETCH_ASSOC);
$beforePublic = $public();
$denied = $charge($failedPayment,96);
assertPrivate($denied['lastPayment']['chance'] === ['raw'=>96,'modifier'=>-20,'threshold'=>55,'success'=>false]
    && $denied['lastPayment']['status'] === 'infraction' && $denied['actual'] === walletCoinsForValue(10101)
    && $denied['counterfeit'] === walletCoinsForValue(10101) && !isset($denied['pendingPayment'])
    && $charge($failedPayment) === $denied && $public() === $beforePublic,
    'A failed Luck test cancels every coin. A lost acknowledgement does not replay Luck or change a public domain.');
$expectedHeads = $beforeHeads;
foreach ($expectedHeads as &$head) {
    if (!in_array($head['account_id'],['alice','bob','first'],true)) continue;
    $inbox = $read($identities[$head['account_id']],(int)$head['last_id']);
    assertPrivate(count($inbox) === 1 && $inbox[0]['kind'] === 'infraction' && $inbox[0]['peerName'] === 'Infraction'
        && $inbox[0]['text'] === 'A a commis une infraction. Paiement annulé.',
        'Only the public incident text reaches ' . $head['account_id'] . ' once.');
    ++$head['last_id'];
}
unset($head);
assertPrivate($heads() === $expectedHeads, 'No infraction alert for absent or revoked accounts.');
$fund(1,1);
$copperPaid = $charge($bill(1),75);
assertPrivate($copperPaid['lastPayment']['chance'] === ['raw'=>75,'modifier'=>0,'threshold'=>75,'success'=>true]
    && $copperPaid['actual'] === walletZeroCoins(), 'Counterfeit copper uses Luck without a penalty.');
$db->exec("UPDATE live_connections SET expires_at=UTC_TIMESTAMP(3)");
$beforeApprover = $cursor('first')['privateCursor'];
$db->beginTransaction();
privatePaymentInfraction($db,['name'=>'B','ownerPlayerId'=>'first'],'first',(int)floor(microtime(true)*1000));
$db->commit();
assertPrivate(count($read($gm,$beforeApprover)) === 1 && count($read([...$gm,'effective_mode'=>'player'])) === 1,
    'A player who also approved as MJ receives one alert per role, including after disconnection.');
