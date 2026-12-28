@use('App\Services\Markets\MarketConfirmations')
<x-k.part :title="translate('payment')" :lead="translate('no_gateway_is_taken_to_work_in_a_country_until_its_provider_confirmed_it_for_that_country_and_currency')">
    @if ($gateways === [])
        <p>{{ translate('no_payment_gateway_is_switched_on_and_complete') }}</p>
    @else
        <ul class="k-sockets">
            @foreach ($gateways as $gateway)
                <li data-gateway="{{ $gateway['name'] }}" data-offered="{{ $gateway['refusal'] === null ? 'yes' : 'no' }}">
                    <i aria-hidden="true"></i><b dir="ltr">{{ \App\Services\Payments\NameOfAGateway::shown(key: $gateway['name']) }}</b>
                    <small>{{ $gateway['refusal'] === null ? translate('confirmed') : translate('not_confirmed_so_it_is_not_offered') }}</small>
                </li>
            @endforeach
        </ul>
    @endif
    @if ($setup['country_is_prepared_here'])
        @foreach ($ways_to_pay as $way)
            @include('admin-views.storefronts.markets.partials._confirmation', ['kind' => $way['method'], 'confirmation' => $way['confirmation'], 'mayConfirm' => $mayPrepareItsCountry && $mayDescribe])
        @endforeach
    @endif
</x-k.part>

<x-k.part :title="translate('shipping')" :lead="translate('no_courier_is_taken_to_reach_a_country_until_it_confirmed_it')">
    @if (!$setup['is_shipped'])
        @include('admin-views.storefronts.markets.partials._confirmation', ['kind' => MarketConfirmations::SHIPPING, 'confirmation' => $shipping, 'mayConfirm' => $mayPrepare && $mayDescribe])
    @else
        @foreach ($shipping_methods as $title)<p class="k-owned"><x-k.icon name="truck" :size="24" /><b dir="auto">{{ $title }}</b></p>@endforeach
    @endif
</x-k.part>
