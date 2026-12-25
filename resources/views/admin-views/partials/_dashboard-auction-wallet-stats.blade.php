@php
    $written = fn (mixed $amount): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount ?? 0), currencyCode: getCurrencyCode());
@endphp
<x-k.ledger :title="translate('Auction_Wallet')"
            :leadLabel="translate('In-house_Total_Earning')"
            :leadAmount="$written($data['auction_inhouse_earning'] ?? 0)"
            :rows="[
                ['label' => translate('Entry_Fee'), 'amount' => $written($data['auction_total_entry_fee'] ?? 0)],
                ['label' => translate('Tax'), 'amount' => $written($data['auction_total_tax_collected'] ?? 0)],
                ['label' => translate('Commission_Collected'), 'amount' => $written($data['auction_total_commission_earned'] ?? 0)],
                ['label' => translate('Self_Auction_Shipping_Fee'), 'amount' => $written($data['auction_total_shipping_fee'] ?? 0)],
            ]" />
