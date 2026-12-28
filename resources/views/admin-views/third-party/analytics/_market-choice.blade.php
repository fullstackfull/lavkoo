{{-- One market's scripts are shown at a time (A1-10): a shop is counted by its own accounts, and a visit to one market is never sent to another's. --}}
@use('App\Services\Storefront\ProductCountry')
@use('App\Services\Storefront\StorefrontChoice')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: 'analytic_scripts'))
    <x-k.way :label="translate('market')">
        @foreach ($markets->choices(table: 'analytic_scripts') as $choice)
            <x-k.way-to :href="route('admin.third-party.analytics-index', [$markets::FIELD => $choice])" :open="$choice === $market">@if (strlen($choice) === 2)<x-k.flag :market="$choice" :size="18" />@endif{{ strlen($choice) === 2 ? StorefrontChoice::nameOf(country: $choice) : ProductCountry::label(country: $choice) }}</x-k.way-to>
        @endforeach
    </x-k.way>
@endif
