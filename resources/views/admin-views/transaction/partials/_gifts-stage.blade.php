{{-- What was given into the wallets: one gift card for each currency it was given in. --}}
<section class="k-pane k-night k-stage k-gifts">
    <div class="k-lead">
        <h2 class="k-lead__name">{{ translate('gifts') }}</h2>
        <b class="k-lead__value" data-k-count="{{ $bonuses->total() }}">{{ number_format($bonuses->total()) }}</b>
    </div>
    @if ($bonuses->total() > 0)
        <ul class="k-gifts__cards">
            @foreach ($totals as $total)
                <li>
                    <span class="k-gifts__of"><x-k.icon name="gift" :size="16" /> {{ orderCurrencyCode(order: $total) }}</span>
                    <b dir="ltr">{{ orderMoney(order: $total, amount: $total['bonus']) }}</b>
                    <small>{{ translate('gifts') }}: <span class="k-num">{{ number_format($total['count']) }}</span></small>
                </li>
            @endforeach
        </ul>
    @else
        <x-k.empty scene="gift" :title="translate('no_wallet_bonus_was_given_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
    @endif
</section>
