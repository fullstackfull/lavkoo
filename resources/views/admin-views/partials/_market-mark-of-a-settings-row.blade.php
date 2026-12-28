{{-- Whose market a row of a list is, said only while there is more than one shop (A1-10). --}}
@use('App\Services\Storefront\ProductCountry')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: $row->getTable()))
    <x-k.badge :dot="false">{{ ProductCountry::label(country: $markets->of(row: $row)) }}</x-k.badge>
@endif
