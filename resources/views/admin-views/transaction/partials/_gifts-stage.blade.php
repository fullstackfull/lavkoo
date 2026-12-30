{{-- What was given into the wallets: how many gifts, and beside it one gift card for each currency they were given in. --}}
@php
    use App\Services\Reports\MoneyOnThePage;
    use App\Services\Storefront\StorefrontChoice;

    $places = count($totals) + 1;
    $across = $places <= 4 ? $places : ($places % 4 === 0 ? 4 : 3);
@endphp
<section class="k-pane k-night k-stage k-gifts" style="--k-across: {{ $across }}">
    <div class="k-lead">
        <h2 class="k-lead__name">{{ translate('gifts') }}</h2>
        <b class="k-lead__value" data-k-count="{{ $bonuses->total() }}">{{ number_format($bonuses->total()) }}</b>
    </div>
    @if ($bonuses->total() > 0)
        <ul class="k-gifts__cards">
            @foreach ($totals as $total)
                @php($country = MoneyOnThePage::countryOf(countedIn: $total))
                <li>
                    <span class="k-gifts__of">@if (StorefrontChoice::isTold(country: $country))<x-k.flag :market="$country" :size="20" /> {{ StorefrontChoice::nameOf(country: $country) }}@else<x-k.icon name="gift" :size="16" /> {{ orderCurrencyCode(order: $total) }}@endif</span>
                    <b dir="ltr">{{ orderMoney(order: $total, amount: $total['bonus']) }}</b>
                    <small>{{ translate('gifts') }}: <span class="k-num">{{ number_format($total['count']) }}</span></small>
                </li>
            @endforeach
        </ul>
    @else
        <x-k.empty scene="gift" :title="translate('no_wallet_bonus_was_given_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
    @endif
</section>
