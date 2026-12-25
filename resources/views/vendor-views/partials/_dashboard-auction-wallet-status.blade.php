@php
    $written = fn (mixed $amount): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode(type: 'default'));
@endphp
<x-k.ledger :title="translate('auction_Wallet')"
            :leadLabel="translate('total_Earning')"
            :leadAmount="$written($dashboardData['auction_total_earning'] ?? 0)"
            :rows="[
                ['label' => translate('withdrawable_balance'), 'amount' => $written($dashboardData['auction_withdrawable_balance'] ?? 0)],
                ['label' => translate('Pending_Withdraw'), 'amount' => $written($dashboardData['auction_pending_withdraw'] ?? 0)],
                ['label' => translate('Vat_Collected'), 'amount' => $written($dashboardData['auction_total_vat'] ?? 0)],
                ['label' => translate('Total_Shipping'), 'amount' => $written($dashboardData['auction_total_shipping'] ?? 0)],
                ['label' => translate('commission_Given'), 'amount' => $written($dashboardData['auction_total_commission_given'] ?? 0)],
                ['label' => translate('Pending_Commission'), 'amount' => $written($dashboardData['auction_pending_commission'] ?? 0)],
                ['label' => translate('Order_Pending'), 'amount' => $written($dashboardData['auction_total_pending_amount'] ?? 0)],
            ]" />
