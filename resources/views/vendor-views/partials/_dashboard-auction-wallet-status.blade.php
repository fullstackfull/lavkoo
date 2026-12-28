@php
    $written = fn (mixed $amount): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode(type: 'default'));
@endphp
<section class="k-pane k-purse k-purse--auction">
    <div class="k-purse__one">
        @include('vendor-views.dashboard.partials._jar', ['key' => 'auction', 'free' => $dashboardData['auction_withdrawable_balance'] ?? 0, 'held' => $dashboardData['auction_total_pending_amount'] ?? 0, 'away' => $dashboardData['auction_pending_withdraw'] ?? 0])
        <div class="k-purse__said">
            <h2>{{ translate('auction_Wallet') }}</h2>
            <p class="k-purse__lead"><b class="k-num">{{ $written($dashboardData['auction_total_earning'] ?? 0) }}</b> <span>{{ translate('total_Earning') }}</span></p>
        </div>
    </div>
    <x-k.facts :items="[
        [translate('withdrawable_balance'), $written($dashboardData['auction_withdrawable_balance'] ?? 0)],
        [translate('Pending_Withdraw'), $written($dashboardData['auction_pending_withdraw'] ?? 0)],
        [translate('Vat_Collected'), $written($dashboardData['auction_total_vat'] ?? 0)],
        [translate('Total_Shipping'), $written($dashboardData['auction_total_shipping'] ?? 0)],
        [translate('commission_Given'), $written($dashboardData['auction_total_commission_given'] ?? 0)],
        [translate('Pending_Commission'), $written($dashboardData['auction_pending_commission'] ?? 0)],
        [translate('Order_Pending'), $written($dashboardData['auction_total_pending_amount'] ?? 0)],
    ]" lines class="k-purse__counted" />
</section>
