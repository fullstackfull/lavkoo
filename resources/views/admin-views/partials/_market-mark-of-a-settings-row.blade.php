{{-- Whose market a row of a list is, said only while there is more than one shop (A1-10). --}}
@use('App\Services\Storefront\StorefrontChoice')
@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')
@if ($markets->isAsked(table: $row->getTable()))
    @php($marketOfTheRow = $markets->of(row: $row))
    <span class="k-market-mark"><x-k.flag :market="$marketOfTheRow" :size="18" />{{ StorefrontChoice::nameOf(country: $marketOfTheRow) }}</span>
@endif
