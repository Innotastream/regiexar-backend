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
echo json_encode(['ok'=>true, 'checks'=>$checks], JSON_THROW_ON_ERROR)."\n";
