<?php

declare(strict_types=1);
require_once __DIR__ . '/../api/v1/domains.php';
require_once __DIR__ . '/../api/v1/online.php';
require_once __DIR__ . '/../api/v1/wallet.php';

function checkTheft(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    ++$checks;
}

function theftDraws(int ...$values): Closure
{
    return static function (int $low, int $high) use (&$values): int {
        $next = array_shift($values);
        if ($next === null || $next < $low || $next > $high) throw new RuntimeException("Unexpected draw $low..$high");
        return $next;
    };
}

$checks = 0;
$sheet = ['stats'=>['dexterity'=>60,'instinct'=>60], 'ownerPlayerId'=>'fiction'];
$effective = [...$sheet, 'temporaryStats'=>['dexterity'=>80], 'fatigue'=>['current'=>65],
    'honorificTitles'=>['version'=>1,'displayedId'=>'','entries'=>[['id'=>'title','name'=>'Éclaireur','bonuses'=>['dexterity'=>5]]]]];
checkTheft(walletTheftThreshold($effective, 'dexterity') === 70 && walletTheftThreshold($effective, 'instinct') === 45,
    'The effective score includes fatigue, title and temporary corrections.');
foreach ([
    [0, [60, 60], true], [0, [60, 59], false], [0, [61, 90], false], [0, [64, 100], false],
    [10, [50, 60], true], [10, [50, 59], false], [10, [51, 100], false],
    [20, [40, 60], true], [20, [40, 59], false], [20, [41, 100], false],
    [20, [44, 1], true], [20, [55, 1], true], [20, [66, 100], false], [20, [1, 1], true],
    [20, [5, 1], false], [20, [5, 55], false], [20, [5, 66], true],
] as [$penalty, $draws, $won]) {
    checkTheft(walletWinsTheft($sheet, $sheet, $penalty, theftDraws(...$draws)) === $won,
        'Opposition with penalty '.$penalty.' and d100 '.implode(', ', $draws));
}
$at75 = [...$sheet, 'stats'=>['dexterity'=>75, 'instinct'=>75]];
foreach ([
    [0,74,90,true], [10,74,90,false], [20,74,90,false],
    [0,75,90,true], [10,75,90,false], [20,75,90,false],
    [0,64,70,true], [10,64,70,false], [10,64,74,true], [10,64,90,true],
    [10,65,75,true], [20,64,90,false], [20,54,70,false], [20,54,74,true],
] as [$penalty, $raw, $defense, $won]) {
    checkTheft(walletWinsTheft($at75, $at75, $penalty, theftDraws($raw, $defense)) === $won,
        "DEX 75, penalty $penalty, raw $raw vs $defense, adjust only after passing the threshold.");
}
checkTheft(XAR_THEFT_SIZES === ['small'=>[0,2,5],'medium'=>[10,6,11],'large'=>[20,12,25]], 'All three inclusive ranges');
$guard = ['id'=>'guard','maxHp'=>90,'hp'=>90,'fatigue'=>['current'=>65],
    'stats'=>[['id'=>'dex','label'=>'Dextérité','value'=>'75'],['id'=>'sense','label'=>'Instinct / Perception','value'=>'75']]];
checkTheft(walletTheftThreshold($guard,'dexterity',true) === 60 && walletTheftThreshold($guard,'instinct',true) === 60,
    'A creature uses the matching token statistics and fatigue once.');
foreach (['characterId'=>'hero','linkedTokenId'=>'unit','independentClone'=>true,'cloneSourceTokenId'=>'original',
    'cloneSourceCharacterId'=>'id','controllerPlayerId'=>'alice','playerControlled'=>true,'controlEffect'=>['controllerId'=>'alice'],
    'kind'=>'item','deviceId'=>'one','artworkOnly'=>true,'terrainBarrier'=>true,'fixedStructure'=>true,'nonCombatant'=>true,'maxHp'=>0] as $key=>$value) {
    checkTheft(!walletCreatureEligible([...$guard, $key=>$value]), 'Ineligible creature field ' . $key);
}
$peaceful = [...$guard,'bestiaryRole'=>'peaceful','nonCombatant'=>true];
checkTheft(walletCreatureEligible($peaceful) && walletCreatureMarker($peaceful, false) === ['bestiaryRole'=>'peaceful']
    && walletCreatureMarker($guard, false) === [] && walletCreatureMarker([...$guard,'cloneSourceTokenId'=>'x'],false) === ['walletExcluded'=>true]
    && walletCreatureMarker([...$guard,'characterId'=>'x'],true) === [], 'Minimum projection for an ambiguous token and a peaceful NPC.');
foreach ([[26,20],[36,31]] as [$attack,$defense]) {
    checkTheft(!walletWinsTheft($sheet,$guard,0,theftDraws($attack,$defense),[],false,true)
        && walletWinsTheft($sheet,[...$guard,'condition'=>'Endormie'],0,theftDraws($attack,$defense),[],false,true),
        'Sleep affects both the opposing score and the adjusted defense.');
}
foreach (['Assommé','Inconsciente','Pétrifié'] as $label) {
    $knockedOut = [...$guard, 'conditions'=>[$label]];
    checkTheft(walletWinsTheft($guard,$knockedOut,0,theftDraws(60),[],true,true)
        && !walletWinsTheft($guard,$knockedOut,0,theftDraws(61),[],true,true),
        'No defense draw and no free success for a failed attempt against ' . $label);
}
$coins = static fn(int $gold, int $silver = 0, int $copper = 0): array =>
    ['copper'=>$copper,'silver'=>$silver,'gold'=>$gold];
$tender = static function(array $actual, array $forged, int $price, int ...$values): array {
    return walletPaymentTender(['actual'=>$actual, 'coins'=>$actual, 'counterfeit'=>$forged],$price,theftDraws(...$values));
};
checkTheft($tender($coins(1,0,3),$coins(0,0,3),1023) === ['handed'=>$coins(1),'forged'=>0,'modifier'=>0],
    'No false copper is handed over when one genuine gold covers the bill with change.');
checkTheft($tender($coins(1,1,3),$coins(0,1,3),25) === ['handed'=>$coins(0,1),'forged'=>100,'modifier'=>-10],
    'If exact change is impossible, take a silver before a gold and no extra copper.');
checkTheft($tender($coins(1,2,3),$coins(1,2,3),10101) === ['handed'=>$coins(1,1,1),'forged'=>10101,'modifier'=>-20],
    'The highest forged denomination determines one penalty across multiple denominations.');
checkTheft($tender($coins(0,0,4),$coins(0,0,2),3,3,2)['forged'] === 1
    && $tender($coins(0,0,4),$coins(0,0,2),3,0,0)['forged'] === 2,
    'Mixed stacks are sampled without replacement, with no draws once every remaining coin matches.');
foreach ([[5,4],[4,5]] as [$real,$known]) {
    try {
        walletPaymentTender(['actual'=>walletCoinsForValue($real),'coins'=>walletCoinsForValue($known),'counterfeit'=>walletCoinsForValue(1)],5,theftDraws());
        throw new RuntimeException('Unexpected payment');
    } catch (WalletError $error) {
        checkTheft($error->reason === 'wallet_insufficient', 'Check both balances before drawing the first coin.');
    }
}
foreach ([2, 1, 0] as $physical) {
    $snapshot = [...walletInitialState(), 'pouch'=>$coins($physical), 'knownPouch'=>$coins(2)];
    $ownerView = walletProjection('target', $sheet, $snapshot, false);
    $gmView = walletProjection('target', $sheet, $snapshot, true);
    checkTheft($ownerView['pouch'] === $coins(2) && !array_key_exists('knownPouch', $ownerView)
        && ($gmView['pouch'] ?? $coins(0)) === $coins($physical)
        && array_key_exists('knownPouch', $gmView) === ($physical !== 2)
        && ($gmView['knownPouch'] ?? $gmView['pouch'] ?? null) === $coins(2)
        && walletVisibleCapacity($snapshot) === 980000,
        "Recovery reserves both known gold coins with $physical actually in the pocket.");
}
$victim = [...walletInitialState(), 'coins'=>$coins(1,1,1), 'actual'=>$coins(1,1,1),
    'counterfeit'=>$coins(0,1,1), 'observedMintValue'=>101, 'pouch'=>$coins(1,1,1),
    'knownPouch'=>$coins(1,1,1), 'pouchMint'=>$coins(10000,0,1)];
$visible = walletProjection('target', $sheet, $victim, false);
foreach ([1, 25, 50, 74, 75, 76, 80, 100] as $choice) {
    $target = $victim;
    $actor = walletInitialState();
    $stolen = walletTransferTheft($actor, $target, 1, theftDraws($choice, 2));
    checkTheft($stolen === $coins(1) && $actor['actual'] === $coins(1) && $actor['coins'] === $coins(1)
        && $target['pouch']['gold'] === ($choice <= 75 ? 0 : 1)
        && $actor['counterfeit']['gold'] === ($choice <= 75 ? 1 : 0)
        && $actor['observedMintValue'] === ($choice <= 75 ? 10000 : 0)
        && walletProjection('target', $sheet, $target, false) === $visible, 'Pocket branch at '.$choice);
}
$target = $victim;
$actor = walletInitialState();
$taken = walletTransferTheft($actor, $target, 25, theftDraws(1,2, 1,1, 1,0, 1,2, 1,1, 1,0, 1));
checkTheft($taken === $coins(2,2,2) && $actor['actual'] === $taken && $actor['counterfeit'] === $coins(1,1,2)
    && $actor['observedMintValue'] === 10102 && $target['pouch'] === $target['actual'] && $target['actual'] === $coins(0)
    && $target['pouchMint'] === $coins(0) && $target['counterfeit'] === $coins(0),
    'Exhaustion switches compartments and preserves exact forged value.');
checkTheft(walletProjection('target', $sheet, $target, false) === $visible, 'The victim sees neither theft nor missing pocket coins.');
walletApplyAction($target, 'request-count', [], null, $sheet, 1);
walletApplyAction($target, 'reject-count', [], $target['pendingCount']['id'], $sheet, 2);
checkTheft(walletProjection('target', $sheet, $target, false) === $visible, 'A refused count does not disclose the theft.');
walletApplyAction($target, 'refill', [], null, [...$sheet,'fortune'=>5], 3);
checkTheft($target['actual'] === $coins(100) && $target['coins'] === $coins(98,98,99) && $target['knownPouch'] === $coins(1,1,1),
    'A refill uses the real limit but never exposes the missing pocket through the apparent limit.');
walletApplyAction($target, 'request-count', [], null, $sheet, 4);
walletApplyAction($target, 'approve-count', [], $target['pendingCount']['id'], $sheet, 5);
checkTheft($target['coins'] === $coins(100) && $target['knownPouch'] === $coins(0)
    && !isset(walletProjection('target', $sheet, $target, false)['pouch']), 'An approved count reconciles both compartments.');

$actor = [...walletInitialState(), 'actual'=>$coins(98,99,99),'coins'=>$coins(98,99,99),'pouch'=>$coins(1),'knownPouch'=>$coins(1)];
$target = [...$victim, 'pouch'=>$coins(1),'knownPouch'=>$coins(1),'pouchMint'=>$coins(10000)];
checkTheft(walletTransferTheft($actor, $target, 12, theftDraws(75,0)) === $coins(0,0,1)
    && $actor['actual'] === $coins(99) && $actor['counterfeit'] === $coins(0,0,1)
    && $target['pouch'] === $coins(1) && $target['actual'] === $coins(1,1),
    'A pocket gold coin cannot fit, fallback takes the only fitting copper and stops exactly at capacity.');
$actor = [...walletInitialState(), 'actual'=>$coins(99,99,99), 'coins'=>$coins(99,99,99)];
$before = $target;
checkTheft(walletTransferTheft($actor, $target, 5, theftDraws(76)) === $coins(0) && $target === $before,
    'No fitting denomination cannot consume any coin.');
$actor = walletInitialState();
$target = [...walletInitialState(), 'actual'=>$coins(1), 'coins'=>$coins(1), 'counterfeit'=>$coins(0,0,1), 'observedMintValue'=>1];
checkTheft(walletTransferTheft($actor, $target, 2, theftDraws(76,0,1,0)) === $coins(0,0,2) && $actor['counterfeit'] === $coins(0,0,1)
    && $target['counterfeit'] === $coins(0) && $target['actual'] === $coins(0,99,98),
    'A legacy gold balance with one counterfeit copper contains no physical gold, and two draws take two copper.');
echo json_encode(['ok'=>true,'checks'=>$checks], JSON_THROW_ON_ERROR)."\n";
