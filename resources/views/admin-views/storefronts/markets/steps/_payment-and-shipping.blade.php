@use('App\Services\Markets\MarketConfirmations')
<x-k.card :title="translate('payment')" class="mb-3">
    <p class="fs-12 text-muted mb-3">{{ translate('no_gateway_is_taken_to_work_in_a_country_until_its_provider_confirmed_it_for_that_country_and_currency') }}</p>
    @forelse ($gateways as $gateway)
        <div class="mb-2" data-gateway="{{ $gateway['name'] }}" data-offered="{{ $gateway['refusal'] === null ? 'yes' : 'no' }}">
            <x-k.badge :tone="$gateway['refusal'] === null ? 'success' : 'neutral'" :dot="false">{{ $gateway['refusal'] === null ? translate('confirmed') : translate('not_confirmed_so_it_is_not_offered') }}</x-k.badge>
            <span dir="ltr">{{ $gateway['name'] }}</span>
        </div>
    @empty
        <p>{{ translate('no_payment_gateway_is_switched_on_and_complete') }}</p>
    @endforelse
    @if ($setup['country_is_prepared_here'])
        @foreach ($ways_to_pay as $way)
            @include('admin-views.storefronts.markets.partials._confirmation', ['kind' => $way['method'], 'confirmation' => $way['confirmation'], 'mayConfirm' => $mayPrepareItsCountry && $mayDescribe])
        @endforeach
    @endif
</x-k.card>

<x-k.card :title="translate('shipping')" class="mb-3">
    <p class="fs-12 text-muted mb-3">{{ translate('no_courier_is_taken_to_reach_a_country_until_it_confirmed_it') }}</p>
    @if (!$setup['is_shipped'])
        @include('admin-views.storefronts.markets.partials._confirmation', ['kind' => MarketConfirmations::SHIPPING, 'confirmation' => $shipping, 'mayConfirm' => $mayPrepare && $mayDescribe])
    @else
        <ul class="mb-0">
            @foreach ($shipping_methods as $title)<li>{{ $title }}</li>@endforeach
        </ul>
    @endif
</x-k.card>
