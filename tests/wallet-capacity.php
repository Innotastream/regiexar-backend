<?php

declare(strict_types=1);

require_once __DIR__ . '/../api/v1/character-statistics.php';
require_once __DIR__ . '/../api/v1/wallet.php';

function checkWalletCapacity(bool $pass, string $label): void
{
    global $checks;
    if (!$pass) throw new RuntimeException($label);
    ++$checks;
}

$checks = 0;
$character = ['ownerPlayerId'=>'owner', 'fortune'=>5];
$state = walletInitialState();
$coins = static fn(int $gold, int $silver = 0, int $copper = 0): array =>
    ['copper'=>$copper, 'silver'=>$silver, 'gold'=>$gold];
$act = static function (string $action, array $amount = [], ?string $decision = null) use (&$state, $character): void {
    walletApplyAction($state, $action, $amount, $decision, $character, 1234);
};
$act('credit', $coins(99, 99, 99));
$act('set-counterfeit', $coins(1));
$before = walletProjection('hero', $character, $state, false);
$act('steal', $coins(8));
checkWalletCapacity(walletProjection('hero', $character, $state, false) === $before, 'Theft remains private');
$act('credit', $coins(2, 0, 1));
checkWalletCapacity($state['actual'] === $coins(94) && $state['coins'] === $coins(100), 'Credit up to the visible limit');
$act('request-deposit', $coins(3));
$depositId = $state['pendingDeposit']['id'];
$act('approve-deposit', [], $depositId);
$known = walletProjection('hero', $character, $state, false);
checkWalletCapacity($state['actual'] === $coins(97) && $state['coins'] === $coins(100), 'Deposit credits the physical amount once');
checkWalletCapacity($known['coins'] === $known['capacity'] && $known['lastDeposit']['coins'] === $coins(3)
    && $known['countedAt'] === null && !array_key_exists('actual', $known) && !array_key_exists('counterfeit', $known),
    'No count or private fields in the player projection');
foreach ([['approve-deposit', [], $depositId, 'wallet_deposit_unavailable'],
          ['credit', $coins(3, 0, 1), null, 'wallet_capacity_exceeded']] as [$action, $amount, $decision, $reason]) {
    $snapshot = $state;
    try {
        $act($action, $amount, $decision);
        throw new RuntimeException('Unexpected acceptance of '.$action);
    } catch (WalletError $error) {
        checkWalletCapacity($error->status === 409 && $error->reason === $reason && $snapshot === $state, $reason);
    }
}
$act('request-count');
$act('approve-count', [], $state['pendingCount']['id']);
$counted = walletProjection('hero', $character, $state, false);
checkWalletCapacity($counted['coins'] === $coins(97) && $counted['countedAt'] === 1234
    && $state['counterfeit'] === $coins(1), 'Only an approved count reveals the true total');
$legacy = [...$state, 'coins'=>$coins(108)];
$known = walletProjection('hero', $character, $legacy, false);
checkWalletCapacity($known['coins'] === $coins(100) && $legacy['coins'] === $coins(108), 'Legacy read is bounded and non-mutating');
$state = walletCanonicalState($legacy);
$act('withdraw', $coins(0, 0, 1));
checkWalletCapacity($state['coins'] === $coins(99, 99, 99) && $state['actual'] === $coins(96, 99, 99)
    && $state['counterfeit'] === $coins(1) && $state['countedAt'] === 1234, 'Withdraw from the last visible balance');
$act('refill');
checkWalletCapacity($state['coins'] === $coins(100) && $state['actual'] === $coins(100), 'Refill still respects both limits');
$act('steal', $coins(4));
$act('request-count');
$act('request-deposit', $coins(1));
$pending = $state;
$act('set-balance', $coins(0, 0, 125));
checkWalletCapacity($state['actual'] === $coins(0, 1, 25) && $state['coins'] === $coins(4, 1, 25)
    && $state['counterfeit'] === $coins(0, 1, 25), 'Setting the physical balance changes only the visible delta and bounds the fakes');
$act('set-balance', $coins(2));
checkWalletCapacity($state['actual'] === $coins(2) && $state['coins'] === $coins(6)
    && $state['counterfeit'] === $coins(0, 1, 25), 'Raising the balance does not count the wallet or create counterfeit coins');
$act('set-balance', $coins(0));
checkWalletCapacity($state['actual'] === $coins(0) && $state['coins'] === $coins(4)
    && $state['counterfeit'] === $coins(0) && $state['pendingCount'] === $pending['pendingCount']
    && $state['pendingDeposit'] === $pending['pendingDeposit'] && $state['countedAt'] === 1234,
    'An empty physical wallet preserves the secret discrepancy and both pending requests');

// Each string was built by marking the known positions, gold first, low bit first.
foreach ([
    [$coins(2, 3, 4), $coins(1, 2, 3), '7QA='],
    [$coins(3, 4, 5), $coins(0, 2, 2), 'mAE='],
    [$coins(10, 11, 12), $coins(8, 7, 6), '//zhBwA='],
    [$coins(1, 7, 50), $coins(1, 2, 50), 'B////////wM='],
    [$coins(0, 0, 100), $coins(0, 0, 1), 'AQAAAAAAAAAAAAAAAA=='],
    [$coins(0, 99, 100), $coins(0, 0, 1), 'AAAAAAAAAAAAAAAACAAAAAAAAAAAAAAAAA=='],
    [$coins(1, 101, 101), $coins(0, 3, 40), 'DgAAAAAAAAAAAAAAwP////8/AAAAAAAAAAA='],
    [$coins(98,198,198), $coins(0,99,99), 'AAAAAAAAAAAAAAAA/P//////////////HwAAAAAAAAAAAAAAAP///////////////wcAAAAAAAAAAAAAAAA='],
    [$coins(100), $coins(100), '////////////////Dw=='],
    [$coins(99, 99, 99), $coins(99, 99, 99), str_repeat('/', 49).'wE='],
] as [$held, $fakes, $faces]) {
    $state = walletInitialState();
    $act('credit', $held);
    $act('set-counterfeit', $fakes);
    $gm = walletProjection('hero', $character, $state, true);
    $player = walletProjection('hero', $character, $state, false);
    checkWalletCapacity(($player['coinFaces'] ?? null) === $faces && $gm['coinFaces'] === $faces
        && $gm['actual'] === $held && $gm['counterfeit'] === $fakes && $player['coins'] === $held
        && !array_intersect(['actual', 'counterfeit', 'observedMintValue'], array_keys($player))
        && !array_key_exists('observedMintValue', $gm), 'Coin faces for '.json_encode([$held, $fakes]));
}
$state = [...walletInitialState(), 'actual'=>$coins(10), 'coins'=>$coins(10), 'counterfeit'=>$coins(6)];
unset($state['observedMintValue']);
$before = walletProjection('hero', $character, $state, false);
$act('steal', $coins(8));
checkWalletCapacity(walletProjection('hero', $character, $state, false) === $before && $before['coinFaces'] === 'PwA='
    && $state['counterfeit'] === $coins(2) && $state['observedMintValue'] === 60000,
    'Legacy observation is captured before a theft removes counterfeits');
$act('request-count');
$act('reject-count', [], $state['pendingCount']['id']);
checkWalletCapacity(walletProjection('hero', $character, $state, false) === $before, 'Refusal preserves the known faces');
$act('request-count');
$act('approve-count', [], $state['pendingCount']['id']);
checkWalletCapacity(walletProjection('hero', $character, $state, false)['coinFaces'] === 'Aw=='
    && $state['observedMintValue'] === 20000, 'Approval refreshes the known faces');
$act('withdraw', $coins(1));
$act('credit', $coins(2));
checkWalletCapacity($state['observedMintValue'] === 10000 && walletProjection('hero', $character, $state, false)['coinFaces'] === 'AQ==',
    'Withdrawal bounds the observation permanently before the next credit');
$act('set-balance', $coins(0));
$act('refill');
checkWalletCapacity($state['observedMintValue'] === 0 && !array_key_exists('coinFaces', walletProjection('hero', $character, $state, true)),
    'An empty wallet has no lingering marks after refill');
$act('set-counterfeit', $coins(2));
$act('set-counterfeit', $coins(0));
checkWalletCapacity(!array_key_exists('coinFaces', walletProjection('hero', $character, $state, false)),
    'A GM clearing counterfeit value removes the mask entirely');

// Genuine and forged denominations are independent, including for previously merged balances.
$take = static function (string $metal, int $ordinal, string $action = 'isolate-coin') use (&$state): void {
    $known = walletObservedCoins($state);
    walletTakeCoin($state, $action, [$metal, $ordinal, $known, walletCoinFaces($known, $state['observedMintValue'])]);
};
foreach ([
    [$coins(2, 3, 4), $coins(1, 2, 3), 'gold', 1, 0],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'gold', 0, 10000],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'silver', 1, 100],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'copper', 3, 0],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'copper', 2, 1],
    [$coins(0, 0, 100), $coins(0, 0, 1), 'copper', 0, 1],
    [$coins(2, 2, 100), $coins(0, 0, 135), 'silver', 1, 0],
    [$coins(0, 99, 100), $coins(0, 0, 1), 'copper', 0, 1],
    [$coins(1, 101, 101), $coins(0, 3, 40), 'silver', 2, 100],
    [$coins(1, 100, 101), $coins(1, 1, 99), 'gold', 0, 10000],
    [$coins(100), $coins(100), 'gold', 99, 10000],
] as [$held, $fakes, $metal, $ordinal, $share]) {
    $state = walletInitialState();
    $act('credit', $held);
    $act('set-counterfeit', $fakes);
    $selection = [$metal, $ordinal, $held, walletCoinFaces($held, $state['observedMintValue'])];
    checkWalletCapacity(walletSelectedCoinShare($state, $selection) === $share,
        'Inspection matches the exact counterfeit share in '.$metal.' #'.$ordinal);
    if ($share === 0) {
        $before = $state;
        try {
            $take($metal, $ordinal);
            throw new RuntimeException('An authentic coin must stay in the purse');
        } catch (WalletError $error) {
            checkWalletCapacity($error->status === 409 && $error->reason === 'wallet_coin_genuine' && $state === $before,
                'Do not isolate genuine '.$metal.' #'.$ordinal);
        }
        continue;
    }
    $take($metal, $ordinal);
    --$held[$metal];
    $one = walletCoinsForValue($share);
    $known = walletProjection('hero', $character, $state, false);
    $gm = walletProjection('hero', $character, $state, true);
    checkWalletCapacity($known['pouch'] === $one && $gm['pouch'] === $one && $known['coins'] === $held && $gm['actual'] === $held
        && !array_intersect(['pouchMint', 'pouchCounterfeit', 'counterfeit', 'actual'], array_keys($known))
        && walletCoinValue($gm['pouchCounterfeit']) === $share && array_sum($state['pouchMint']) === $share
        && walletCoinValue($state['counterfeit']) === walletCoinValue($fakes) - $share
        && $state['observedMintValue'] === walletCoinValue($fakes) - $share, 'Conserve the selected strike in '.$metal.' #'.$ordinal);
}
$state = walletInitialState();
$act('credit', $coins(1));
$act('set-counterfeit', $coins(0, 0, 1));
$take('copper', 0);
checkWalletCapacity($state['coins'] === $coins(0, 99, 99) && $state['actual'] === $coins(0, 99, 99)
    && $state['pouch'] === $coins(0, 0, 1) && $state['pouchMint'] === $coins(0, 0, 1),
    'Isolating a forged copper from a legacy balance worth a gold piece leaves 99 genuine silver and 99 genuine copper.');
$state = walletInitialState();
$act('credit', $coins(98, 198, 198));
$act('set-counterfeit', $coins(0, 99, 99));
$maximum = walletProjection('hero',$character,$state,false);
foreach (['silver','copper'] as $metal) {
    $choice = walletSelection(['metal'=>$metal,'ordinal'=>197,'expectedCoins'=>$maximum['coins'],'expectedFaces'=>$maximum['coinFaces']]);
    checkWalletCapacity(strlen($maximum['coinFaces']) === 84 && walletSelectedCoinShare($state,$choice) === 0,
        'The final genuine '.$metal.' is inspectable at maximum physical capacity.');
}
$take('copper',197,'discard-coin');
checkWalletCapacity(walletObservedCoins($state) === $coins(98,198,197) && $state['counterfeit'] === $coins(0,99,99),
    'Discarding the final genuine copper keeps all forged coins.');
$state = walletInitialState();
$act('credit',$coins(0,0,100));
$act('set-counterfeit',$coins(0,0,1));
checkWalletCapacity(walletActualCoins($state) === $coins(0,0,100), '99 genuine and 1 fake copper do not make a silver.');
$act('credit',$coins(0,0,1));
checkWalletCapacity(walletActualCoins($state) === $coins(0,1,1), '100 genuine copper convert without touching the extra fake.');
$act('withdraw',$coins(0,1));
checkWalletCapacity(walletObservedCoins($state) === $coins(0,0,1) && walletActualCoins($state) === $coins(0,0,1)
    && $state['counterfeit'] === $coins(0,0,1), 'A withdrawal spends genuine money first.');
$state = walletInitialState();
$legacy = $state;
unset($legacy['pouch'], $legacy['pouchMint']);
checkWalletCapacity(walletCanonicalState($legacy) == $state, 'A pre-pouch wallet is read without a migration');
foreach ([['pouch'=>$coins(101)], ['pouch'=>$coins(-1)], ['pouchMint'=>$coins(1)], ['pouch'=>['copper'=>1]]] as $corrupt) {
    try {
        walletCanonicalState([...$state, ...$corrupt]);
        throw new RuntimeException('An invalid compartment must not change the available balance');
    } catch (WalletError $error) {
        checkWalletCapacity($error->status === 500 && $error->reason === 'wallet_unavailable', 'Fail closed on corrupt purse data');
    }
}
$act('credit', $coins(1, 1, 99));
$act('set-counterfeit', $coins(1, 0, 1));
$take('gold', 0, 'discard-coin');
checkWalletCapacity(walletCoinValue($state['counterfeit']) === 1 && $state['actual'] === $coins(0, 1, 99)
    && $state['pouch'] === walletZeroCoins(), 'Discard takes the selected fake even if genuine coins remain');
$act('set-counterfeit', $coins(0, 1, 99));
for ($i = 0; $i < 99; ++$i) $take('copper', 0);
$act('credit', $coins(0, 0, 1));
$act('set-counterfeit', $coins(0, 1, 1));
$take('copper', 0);
$take('silver', 0);
checkWalletCapacity($state['actual'] === walletZeroCoins() && $state['pouch'] === $coins(0, 1, 100)
    && $state['pouchMint'] === $coins(0, 100, 100), 'Raw denominations do not roll across the two compartments');
// Existing pockets may still contain genuine coins, which must not be reclassified or discarded.
$state['pouchMint'] = $coins(0, 0, 1);
$state = walletCanonicalState($state);
$act('refill');
checkWalletCapacity($state['actual'] === $coins(99, 98) && $state['coins'] === $state['actual'],
    'The refill respects the joint physical capacity');
$act('steal', $coins(10));
$act('credit', $coins(5));
checkWalletCapacity($state['actual'] === $coins(94, 98) && $state['coins'] === $coins(99, 98),
    'The estimated balance stays inside the joint capacity after a hidden theft and credit');
walletDebitPouch($state, $coins(0, 1, 99));
checkWalletCapacity($state['pouch'] === $coins(0, 0, 1) && $state['pouchMint'] === $coins(0, 0, 1)
    && $state['coins'] === $coins(99, 98), 'A partial pocket debit spends genuine coins first without refilling the purse');
walletDebitPouch($state, $coins(0, 0, 1));
checkWalletCapacity($state['pouch'] === walletZeroCoins() && $state['pouchMint'] === walletZeroCoins()
    && !isset(walletProjection('hero', $character, $state, true)['pouch']), 'An empty pocket has no counterfeit balance or public payload');

$state = walletInitialState();
$act('credit', $coins(3));
$act('set-counterfeit', $coins(2));
$act('steal', $coins(2));
$snapshot = $state;
$visibleFaces = walletCoinFaces($state['coins'], $state['observedMintValue']);
checkWalletCapacity(walletSelectedCoinShare($state, ['gold', 1, $state['coins'], $visibleFaces]) === 10000
    && walletSelectedCoinShare($state, ['gold', 2, $state['coins'], $visibleFaces]) === null,
    'Only an equivalent coin can be inspected after an unseen theft');
try {
    $take('gold', 2);
    throw new RuntimeException('Cannot move a stolen genuine coin');
} catch (WalletError $error) {
    checkWalletCapacity($error->status === 409 && $error->reason === 'wallet_balance_changed' && $state === $snapshot,
        'An absent coin cannot be replaced with a different strike');
}
$take('gold', 1);
checkWalletCapacity($state['pouch'] === $coins(1) && $state['actual'] === walletZeroCoins()
    && $state['coins'] === $coins(2) && $state['observedMintValue'] === 10000 && $state['pouchMint']['gold'] === 10000,
    'An equivalent physical coin is sufficient, without disclosing the theft');

$state = walletInitialState();
$act('credit', $coins(0, 0, 10));
$act('set-counterfeit', $coins(0, 0, 1));
$act('steal', $coins(0, 0, 10));
$act('credit', $coins(0, 0, 2));
$snapshot = $state;
$known = walletProjection('hero', $character, $state, false);
$missing = ['copper', 0, $known['coins'], $known['coinFaces']];
checkWalletCapacity($known['coins']['copper'] === 12 && $state['actual']['copper'] === 2
    && walletSelectedCoinShare($state, $missing) === null
    && walletSelectedCoinShare($state, ['copper', 1, $known['coins'], $known['coinFaces']]) === 0,
    'Two new genuine coins cannot stand in for the vanished counterfeit');
foreach (['discard-coin', 'isolate-coin'] as $action) {
    try {
        walletTakeCoin($state, $action, $missing);
        throw new RuntimeException('Cannot move the disappeared counterfeit');
    } catch (WalletError $error) {
        checkWalletCapacity($error->status === 409 && $state === $snapshot,
            'The known balance and both genuine coins survive '.$action);
    }
}
$act('request-count');
$act('approve-count', [], $state['pendingCount']['id']);
checkWalletCapacity($state['coins'] === $coins(0, 0, 2) && $state['observedMintValue'] === 0
    && walletSelectedCoinShare($state, $missing) === null,
    'A confirmed count clears the stale engraving without reviving an old selection');

// The MJ sees 2 real fakes, while the owner still remembers 6. Isolating either or both must preserve the gap.
$state = walletInitialState();
$act('credit', $coins(10));
$act('set-counterfeit', $coins(6));
$act('steal', $coins(8));
walletIsolateCounterfeit($state, 'gold');
walletIsolateCounterfeit($state, 'gold');
checkWalletCapacity($state['actual'] === $coins(0) && $state['counterfeit'] === $coins(0)
    && $state['coins'] === $coins(8) && $state['observedMintValue'] === 40000
    && $state['pouch'] === $coins(2) && $state['knownPouch'] === $coins(2) && $state['countedAt'] === null,
    'MJ sorting moves only real forgeries and does not reconcile the owner’s missing coins');

// A hidden pouch theft followed by a refill can make the remembered purse smaller than the physical purse.
$picker = walletInitialState();
walletTransferTheft($picker, $state, 2, static fn(int $min, int $max): int => $min);
$act('refill');
$act('set-counterfeit', $coins(100));
for ($i = 0; $i < 98; ++$i) walletIsolateCounterfeit($state, 'gold');
$snapshot = $state;
try {
    walletIsolateCounterfeit($state, 'gold');
    throw new RuntimeException('An unresolved pouch cannot hold over 100 visible gold');
} catch (WalletError $error) {
    checkWalletCapacity($error->status === 409 && $error->reason === 'wallet_balance_changed' && $state === $snapshot
        && $state['actual'] === $coins(2) && $state['coins'] === $coins(0),
        'An overfull remembered pouch requires a count before the transfer');
}
$act('request-count');
$act('approve-count', [], $state['pendingCount']['id']);
walletIsolateCounterfeit($state, 'gold');
walletIsolateCounterfeit($state, 'gold');
checkWalletCapacity($state === walletCanonicalState($state) && $state['actual'] === $coins(0)
    && $state['coins'] === $coins(0) && $state['pouch'] === $coins(100) && $state['knownPouch'] === $coins(100)
    && $state['pouchMint'] === $coins(1000000), 'The complete transfer fits after the explicit count');
echo json_encode(['ok'=>true, 'checks'=>$checks], JSON_THROW_ON_ERROR)."\n";
