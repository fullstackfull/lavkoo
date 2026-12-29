{{-- The purse of the shop: a jar for each currency it has sold in, and the figures the old account counts beside them. --}}
@php
    $isOneCurrency = !$account;
    $counted = [
        ['label' => translate('pending_Withdraw'), 'of' => 'pendingWithdraw'],
        ['label' => translate('already_Withdrawn'), 'of' => 'withdrawn'],
        ['label' => translate('total_Commission'), 'of' => 'adminCommission'],
        ['label' => translate('total_delivery_charge_earned'), 'of' => 'deliveryManChargeEarned'],
        ['label' => translate('total_tax'), 'of' => 'collectedTotalTax'],
        ['label' => translate('collected_cash'), 'of' => 'collectedCash'],
    ];
@endphp
<section class="k-pane k-purse">
    @foreach ($account as $code => $held)
        @php ['available' => $available, 'settling' => $inASettlement] = \App\Services\Marketplace\VendorLedger::rowsOf(held: $held); @endphp
        <div class="k-purse__one">
            @include('vendor-views.dashboard.partials._jar', ['key' => $code, 'free' => $available + min(0, $held['reserved']), 'held' => $held['pending'], 'away' => abs($held['reserved'])])
            <div class="k-purse__said">
                <h2>{{ translate('vendor_Wallet') }} ({{ $code }})</h2>
                <p class="k-purse__lead"><b class="k-num">{{ accountMoney($code, abs($held['withdrawable'])) }}</b> <span>{{ $held['withdrawable'] < 0 ? translate('it_will_be_taken_from_what_you_earn_next') : translate('withdrawable_now') }}</span></p>
                <dl>
                    <div class="is-held"><dt>{{ translate('pending_in_return_window') }}</dt><dd class="k-num">{{ accountMoney($code, $held['pending']) }}</dd></div>
                    <div class="is-free"><dt>{{ translate('the_return_period_is_over') }}</dt><dd class="k-num">{{ accountMoney($code, $available) }}</dd></div>
                    @if ($inASettlement > 0)
                        <div class="is-within"><dt>{{ translate('in_a_settlement_being_prepared') }}</dt><dd class="k-num">{{ accountMoney($code, $inASettlement) }}</dd></div>
                    @endif
                    <div class="is-away"><dt>{{ translate('reserved_for_payouts') }}</dt><dd class="k-num">{{ accountMoney($code, abs($held['reserved'])) }}</dd></div>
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
                <div><dt>{{ $row['label'] }}</dt> <dd class="k-num">{{ $walletMoney->written(amount: $dashboardData[$row['of']]) }}</dd></div>
            @endforeach
        </x-k.facts>
    @endif
    <footer class="k-purse__end">
        @if (app(\App\Services\Marketplace\OpenDoors::class)->may('payouts.request'))
            <div class="k-purse__ask">
                @if ($whyClosed !== null)
                    <p class="k-note">{{ $whyClosed }}</p>
                    @php($hasSomething = collect($account)->contains(static fn (array $held): bool => $held['withdrawable'] > 0))
                    <a class="k-btn k-btn--{{ $hasSomething ? 'primary' : 'secondary' }}" href="{{ route('vendor.business-settings.payouts.index') }}">{{ translate($hasSomething ? 'ask_for_your_money' : 'payouts') }}</a>
                @elseif ($dashboardData['totalEarning'] <= 0)
                    <span data-k-tip="{{ translate('due_to_no_balance_this_button_is_disable') }}"><button type="button" class="k-btn k-btn--primary" disabled>{{ translate('draw_your_balance') }}</button></span>
                @else
                    <button type="button" class="k-btn k-btn--primary" data-toggle="modal" data-target="#balance-modal">{{ translate('draw_your_balance') }}</button>
                @endif
            </div>
        @endif
        @unless ($isOneCurrency)
            <details class="k-purse__old">
                <summary>{{ translate('the_wallet_with_all_currencies_added') }}</summary>
                <p class="k-purse__lead"><b class="k-num">{{ $walletMoney->written(amount: $dashboardData['totalEarning']) }}</b> <span>{{ translate('withdrawable_balance') }}</span></p>
                <x-k.facts lines>
                    @foreach ($counted as $row)
                        <div><dt>{{ $row['label'] }}</dt> <dd class="k-num">{{ $walletMoney->written(amount: $dashboardData[$row['of']]) }}</dd></div>
                    @endforeach
                </x-k.facts>
            </details>
        @endunless
    </footer>
</section>
