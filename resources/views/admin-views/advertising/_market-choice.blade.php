{{-- A shop is advertised by its own accounts, so the keys are those of one market at a time. --}}
@use('App\Services\Storefront\ProductCountry')
@use('App\Services\Storefront\StorefrontChoice')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: 'analytic_scripts') && count($markets->choices(table: 'analytic_scripts')) > 1)
    <x-k.way :label="translate('market')">
        @foreach ($markets->choices(table: 'analytic_scripts') as $choice)
            <x-k.way-to :href="route('admin.advertising.index', [$markets::FIELD => $choice])" :open="$choice === $market">@if (strlen($choice) === 2)<x-k.flag :market="$choice" :size="18" />@endif{{ strlen($choice) === 2 ? StorefrontChoice::nameOf(country: $choice) : ProductCountry::label(country: $choice) }}</x-k.way-to>
        @endforeach
    </x-k.way>
@endif
