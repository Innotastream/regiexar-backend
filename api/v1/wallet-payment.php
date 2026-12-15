<?php
declare(strict_types=1);

// Make exact change first. If a larger coin is needed, keep all smaller coins in the purse.
function walletPaymentTender(array $state, int $price, callable $draw): array
{
    if ($price <= 0 || $price > walletCoinValue($state['coins']) || $price > walletCoinValue($state['actual'])) {
        throw new WalletError(409, 'wallet_insufficient', 'Ce paiement n’a pas pu être effectué.');
    }
    $physical = walletActualCoins($state);
    $handed = walletZeroCoins();
    $left = $price;
    foreach (array_reverse(XAR_WALLET_COIN_VALUES, true) as $metal => $unit) {
        $handed[$metal] = min($physical[$metal], intdiv($left, $unit));
        $left -= $handed[$metal] * $unit;
    }
    if ($left) {
        foreach (XAR_WALLET_COIN_VALUES as $metal => $unit) {
            if ($physical[$metal] > $handed[$metal]) {
                ++$handed[$metal];
                break;
            }
            $handed[$metal] = 0;
        }
    }
    $forged = 0;
    $modifier = 0;
    foreach (array_reverse(XAR_WALLET_COIN_VALUES, true) as $metal => $unit) {
        $remaining = $physical[$metal];
        $marked = $state['counterfeit'][$metal];
        for ($count = $handed[$metal]; $count > 0 && $marked > 0; --$count, --$remaining) {
            if ($remaining === $marked || $draw(0, $remaining - 1) < $marked) {
                --$marked;
                $forged += $unit;
                $modifier = min($modifier, match ($metal) { 'gold' => -20, 'silver' => -10, default => 0 });
            }
        }
    }
    return ['handed' => $handed, 'forged' => $forged, 'modifier' => $modifier];
}

function walletDecidePayment(PDO $db, array &$state, array $character, string $gmId, string $decisionId,
    bool $approve, int $now, callable $draw): void
{
    $pending = $state['pendingPayment'] ?? null;
    if (($pending['id'] ?? null) !== $decisionId || ($pending['accountId'] ?? '') !== ($character['ownerPlayerId'] ?? '')) {
        throw new WalletError(409, 'wallet_payment_unavailable', 'Ce paiement n’est plus en attente.');
    }
    $status = $approve ? 'approved' : 'rejected';
    $chance = null;
    if ($approve) {
        $price = walletCoinValue($pending['coins']);
        $tender = walletPaymentTender($state, $price, $draw);
        $forged = $tender['forged'];
        if ($forged) {
            $records = [];
            $threshold = onlineCharacterLuckThreshold($db, $records, [], $character['id']) ?? 50;
            $roll = classifyOnlineD100Outcome($draw(1, 100), $threshold, $tender['modifier']);
            $chance = array_intersect_key($roll, array_flip(['raw', 'threshold', 'modifier', 'success']));
            if (!$chance['success']) {
                $status = 'infraction';
                privatePaymentInfraction($db, $character, $gmId, $now);
            }
        }
        if ($status === 'approved') {
            // Change is always genuine. A forged gold paid for one copper removes a whole forged gold.
            $state['actual'] = walletCoinsForValue(walletCoinValue($state['actual']) - $price);
            $state['coins'] = walletCoinsForValue(walletCoinValue($state['coins']) - $price);
            $state['counterfeit'] = walletCoinsForValue(walletCoinValue($state['counterfeit']) - $forged);
            $state['observedMintValue'] = min(walletCoinValue($state['coins']), max(0, $state['observedMintValue'] - $forged));
        }
    }
    $state['lastPayment'] = ['id' => $pending['id'], 'decidedAt' => $now, 'accountId' => $pending['accountId'],
        'status' => $status, 'coins' => $pending['coins'], ...($chance ? ['chance' => $chance] : [])];
    unset($state['pendingPayment']);
}
