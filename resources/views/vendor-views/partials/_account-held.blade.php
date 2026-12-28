{{-- What the account holds in one currency, in the same words on the page of the wallet and on the page of the payouts. The ledger writes what is held back for a payout with a minus: how much that is, is the figure without it. --}}
@php(['available' => $available, 'settling' => $inASettlement] = \App\Services\Marketplace\VendorLedger::rowsOf(held: $held))
<div class="k-mine__one">
    @include('vendor-views.dashboard.partials._jar', ['key' => $code ?: 'one', 'free' => $available + min(0, $held['reserved']), 'held' => $held['pending'], 'away' => abs($held['reserved'])])
    <div class="k-purse__said">
        <h2>{{ $held['withdrawable'] < 0 ? translate('comes_off_your_next_earnings') : translate('you_can_ask_for') }}</h2>
        <p class="k-mine__figure k-num">{{ accountMoney($code, abs($held['withdrawable'])) }}</p>
        <dl>
            <div class="is-free"><dt>{{ translate('the_return_period_is_over') }}</dt><dd class="k-num">{{ accountMoney($code, $available) }}</dd></div>
            @if ($inASettlement > 0)
                <div class="is-within"><dt>{{ translate('in_a_settlement_being_prepared') }}</dt><dd class="k-num">{{ accountMoney($code, $inASettlement) }}</dd></div>
            @endif
            <div class="is-held"><dt>{{ translate('pending_in_return_window') }}</dt><dd class="k-num">{{ accountMoney($code, $held['pending']) }}</dd></div>
            <div class="is-away"><dt>{{ translate('reserved_for_payouts') }}</dt><dd class="k-num">{{ accountMoney($code, abs($held['reserved'])) }}</dd></div>
        </dl>
    </div>
</div>
