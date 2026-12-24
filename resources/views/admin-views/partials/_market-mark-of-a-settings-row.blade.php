{{-- Whose market a row of a list is, said only while there is more than one shop (A1-10). --}}
@use('App\Services\Storefront\ProductCountry')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: $row->getTable()))
    <span class="badge text-dark bg-body-secondary fw-semibold rounded-50">{{ ProductCountry::label(country: $markets->of(row: $row)) }}</span>
@endif
