{{-- The purse of the shop: a jar for each currency it has sold in, and the figures the old account counts beside them. --}}
@php
    $isOneCurrency = !$account;
    $counted = [
        ['label' => translate('pending_Withdraw'), 'amount' => $walletMoney->written(amount: $dashboardData['pendingWithdraw'])],
        ['label' => translate('already_Withdrawn'), 'amount' => $walletMoney->written(amount: $dashboardData['withdrawn'])],
        ['label' => translate('total_Commission'), 'amount' => $walletMoney->written(amount: $dashboardData['adminCommission'])],
        ['label' => translate('total_delivery_charge_earned'), 'amount' => $walletMoney->written(amount: $dashboardData['deliveryManChargeEarned'])],
        ['label' => translate('total_tax'), 'amount' => $walletMoney->written(amount: $dashboardData['collectedTotalTax'])],
        ['label' => translate('collected_cash'), 'amount' => $walletMoney->written(amount: $dashboardData['collectedCash'])],
    ];
@endphp
<section class="k-pane k-purse">
    @foreach ($account as $code => $held)
        <div class="k-purse__one">
            @include('vendor-views.dashboard.partials._jar', ['key' => $code, 'free' => $held['available'], 'held' => $held['pending'], 'away' => $held['reserved']])
            <div class="k-purse__said">
                <h2>{{ translate('vendor_Wallet') }} ({{ $code }})</h2>
                <p class="k-purse__lead"><b class="k-num">{{ accountMoney($code, $held['withdrawable']) }}</b> <span>{{ translate('withdrawable_now') }}</span></p>
                <dl>
                    <div class="is-held"><dt>{{ translate('pending_in_return_window') }}</dt><dd class="k-num">{{ accountMoney($code, $held['pending']) }}</dd></div>
                    <div class="is-free"><dt>{{ translate('available') }}</dt><dd class="k-num">{{ accountMoney($code, $held['available']) }}</dd></div>
                    <div class="is-away"><dt>{{ translate('reserved_for_payouts') }}</dt><dd class="k-num">{{ accountMoney($code, $held['reserved']) }}</dd></div>
                </dl>
            </div>
        </div>
    @endforeach
    @if ($isOneCurrency)
        <div class="k-purse__one">
            @include('vendor-views.dashboard.partials._jar', ['key' => 'one', 'free' => $dashboardData['totalEarning'], 'held' => 0, 'away' => $dashboardData['pendingWithdraw']])
            <div class="k-purse__said">
                <h2>{{ translate('vendor_Wallet') }}</h2>
                <p class="k-purse__lead"><b class="k-num">{{ $walletMoney->written(amount: $dashboardData['totalEarning']) }}</b> <span>{{ translate('withdrawable_balance') }}</span></p>
            </div>
        </div>
        <x-k.facts lines class="k-purse__counted">
            @foreach ($counted as $row)
                <div><dt>{{ $row['label'] }}</dt> <dd class="k-num">{{ $row['amount'] }}</dd></div>
            @endforeach
        </x-k.facts>
    @endif
    <footer class="k-purse__end">
        <button type="button" class="k-btn k-btn--primary" data-toggle="modal" data-target="#balance-modal">{{ translate('draw_your_balance') }}</button>
        @unless ($isOneCurrency)
            <details class="k-purse__old">
                <summary>{{ translate('the_wallet_with_all_currencies_added') }}</summary>
                <p class="k-purse__lead"><b class="k-num">{{ $walletMoney->written(amount: $dashboardData['totalEarning']) }}</b> <span>{{ translate('withdrawable_balance') }}</span></p>
                <x-k.facts lines>
                    @foreach ($counted as $row)
                        <div><dt>{{ $row['label'] }}</dt> <dd class="k-num">{{ $row['amount'] }}</dd></div>
                    @endforeach
                </x-k.facts>
            </details>
        @endunless
    </footer>
</section>
