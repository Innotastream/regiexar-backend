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
    [$coins(0, 1), $coins(0, 0, 1), 'AQ=='],
    [$coins(1), $coins(0, 0, 1), 'AQ=='],
    [$coins(2, 2, 1), $coins(0, 3, 40), 'HQ=='],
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

// Each selected coin takes its actual share of the forgery, including fractional strikes.
$take = static function (string $metal, int $ordinal, string $action = 'isolate-coin') use (&$state): void {
    walletTakeCoin($state, $action, [$metal, $ordinal, $state['coins'], walletCoinFaces($state['coins'], $state['observedMintValue'])]);
};
foreach ([
    [$coins(2, 3, 4), $coins(1, 2, 3), 'gold', 1, 0],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'gold', 0, 10000],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'silver', 1, 100],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'copper', 3, 0],
    [$coins(2, 3, 4), $coins(1, 2, 3), 'copper', 2, 1],
    [$coins(0, 1), $coins(0, 0, 1), 'silver', 0, 1],
    [$coins(2, 3), $coins(0, 0, 135), 'silver', 1, 35],
    [$coins(1), $coins(0, 0, 1), 'gold', 0, 1],
    [$coins(2, 2, 1), $coins(0, 3, 40), 'gold', 0, 139],
    [$coins(2, 1, 1), $coins(1, 1, 99), 'gold', 1, 98],
    [$coins(100), $coins(100), 'gold', 99, 10000],
] as [$held, $fakes, $metal, $ordinal, $share]) {
    $state = walletInitialState();
    $act('credit', $held);
    $act('set-counterfeit', $fakes);
    $selection = [$metal, $ordinal, $held, walletCoinFaces($held, $state['observedMintValue'])];
    checkWalletCapacity(walletSelectedCoinShare($state, $selection) === $share,
        'Inspection matches the exact counterfeit share in '.$metal.' #'.$ordinal);
    $take($metal, $ordinal);
    --$held[$metal];
    $one = walletZeroCoins();
    ++$one[$metal];
    $known = walletProjection('hero', $character, $state, false);
    $gm = walletProjection('hero', $character, $state, true);
    checkWalletCapacity($known['pouch'] === $one && $gm['pouch'] === $one && $known['coins'] === $held && $gm['actual'] === $held
        && !array_intersect(['pouchMint', 'pouchCounterfeit', 'counterfeit', 'actual'], array_keys($known))
        && walletCoinValue($gm['pouchCounterfeit']) === $share && $state['pouchMint'][$metal] === $share
        && walletCoinValue($state['counterfeit']) === walletCoinValue($fakes) - $share
        && $state['observedMintValue'] === walletCoinValue($fakes) - $share, 'Conserve the selected strike in '.$metal.' #'.$ordinal);
}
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
for ($i = 0; $i < 99; ++$i) $take('copper', 0);
$act('credit', $coins(0, 0, 1));
$take('copper', 0);
$take('silver', 0);
checkWalletCapacity($state['actual'] === walletZeroCoins() && $state['pouch'] === $coins(0, 1, 100)
    && $state['pouchMint'] === $coins(0, 0, 1), 'Raw denominations do not roll across the two compartments');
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
echo json_encode(['ok'=>true, 'checks'=>$checks], JSON_THROW_ON_ERROR)."\n";
