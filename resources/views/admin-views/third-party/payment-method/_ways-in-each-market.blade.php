{{-- What the page is opened for: can a customer in each of the markets pay, and with what. Asked of the server the way the checkout asks it. --}}
@php
    use App\Services\Payments\WaysToPayInEachMarket as Ways;
    use App\Services\Storefront\StorefrontChoice;

    $comma = Session::get('direction') === 'rtl' ? '، ' : ', ';
    $flagOf = static fn (string $market): string => dynamicAsset(path: 'public/assets/front-end/img/flags/' . strtolower(substr($market, 0, 2)) . '.png');
    $noOneCanPayIn = array_filter($waysToPay, static fn (array $market): bool => !$market['can_pay']);
    $isOpen = static fn (mixed $door): bool => (int) (is_array($door) ? $door['status'] ?? 0 : $door) === 1;
    $doors = [
        Ways::CASH => ['icon' => 'cash', 'name' => translate('cash_on_delivery'), 'open' => $isOpen($cashOnDelivery)],
        Ways::CARD => ['icon' => 'card', 'name' => translate('digital_payment'), 'open' => $isOpen($digitalPayment)],
        Ways::TRANSFER => ['icon' => 'bank', 'name' => translate('bank_transfer'), 'open' => $isOpen($offlinePayment)],
        Ways::WALLET => ['icon' => 'wallet', 'name' => translate('wallet'), 'open' => $isOpen(getWebConfig(name: 'wallet_status'))],
    ];
@endphp
<section class="k-pane k-night k-stage k-purses" aria-labelledby="k-purses-name">
    <header class="k-purses__head">
        <h2 id="k-purses-name" class="k-purses__title">{{ translate('with_what_your_customers_pay_today') }}</h2>
        @if ($noOneCanPayIn !== [])
            <p class="k-purses__answer is-bad"><x-k.icon name="alert" :size="17" />{{ translate('nobody_can_pay_in') }} {{ implode($comma, array_map(static fn (array $market): string => StorefrontChoice::nameOf(country: $market['market']), $noOneCanPayIn)) }}</p>
        @elseif ($waysToPay !== [])
            <p class="k-purses__answer">{{ translate('customers_can_pay_in_every_open_market') }}</p>
        @endif
    </header>

    <ul class="k-purses__doors">
        @foreach ($doors as $way => $door)
            @php $worksIn = count(array_filter($waysToPay, static fn (array $market): bool => in_array($market['ways'][$way], [Ways::WORKS, Ways::REHEARSES], true))); @endphp
            <li @class(['k-purses__door', 'is-open' => $door['open']]) data-way="{{ $way }}">
                <span class="k-purses__sign"><x-k.icon :name="$door['icon']" :size="21" /></span>
                <span class="k-purses__name">{{ $door['name'] }}</span>
                <span class="k-purses__state">{{ $door['open'] ? translate('open_to_customers') : translate('shut_for_customers') }}</span>
                @if ($door['open'])<span class="k-purses__count" data-k-tip="{{ translate('markets') }}"><x-k.icon name="globe" :size="14" /><span class="k-num">{{ $worksIn }}/{{ count($waysToPay) }}</span></span>@endif
            </li>
        @endforeach
    </ul>

    <ul class="k-purses__row">
        @foreach ($waysToPay as $market)
            <li @class(['k-purse', 'is-empty' => !$market['can_pay']]) data-k-purse>
                <div class="k-purse__body">
                    @include('admin-views.third-party.payment-method._purse', ['market' => $market])
                    <img class="k-purse__flag" src="{{ $flagOf($market['market']) }}" alt="" width="34" height="34" loading="lazy">
                </div>
                <h3 class="k-purse__name" dir="auto">{{ StorefrontChoice::nameOf(country: $market['market']) }}</h3>
                <span class="visually-hidden">{{ implode($comma, array_map(static fn (string $way): string => $doors[$way]['name'], array_keys($market['ways'], Ways::WORKS, true))) }}</span>
                @if (!$market['can_pay'])<p class="k-purse__word is-bad">{{ translate('nobody_can_pay_here') }}</p>@endif
                @if ($market['ways'][Ways::CARD] === Ways::REHEARSES)<p class="k-purse__word is-near">{{ translate('the_card_only_rehearses') }}</p>@endif
                @if ($market['ways'][Ways::CARD] === Ways::EMPTY)<p class="k-purse__word">{{ translate('no_gateway_takes') }} <bdi>{{ $market['currency'] }}</bdi></p>@endif
                @if ($market['ways'][Ways::TRANSFER] === Ways::EMPTY)<p class="k-purse__word">{{ translate('no_account_to_transfer_to') }}</p>@endif
                @if (array_unique(array_values($market['ways'])) === [Ways::WORKS])<p class="k-purse__word is-good">{{ translate('every_way_to_pay_works') }}</p>@endif
            </li>
        @endforeach
    </ul>

    <p class="k-purses__foot">{{ translate('they_are_opened_and_shut_in') }} <a href="{{ route('admin.business-settings.web-config.index') }}">{{ translate('Business_Information') }}</a></p>
</section>
