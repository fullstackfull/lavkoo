{{-- The markets a shop sells in: their flags, and the name beside the flag where there is only one. Expects `sells`, a list of markets; `named` writes every name. --}}
@php
    use App\Services\Storefront\StorefrontChoice;
    use App\Services\Vendor\MarketsOfTheShops;
@endphp
@if ($sells && MarketsOfTheShops::areTold(markets: $sells))
    <span class="k-lands" title="{{ implode(translate('list_comma'), array_map(fn ($market) => StorefrontChoice::nameOf(country: $market), $sells)) }}">
        @foreach (array_slice($sells, 0, 4) as $market)<x-k.flag :market="$market" :size="16" />@endforeach
        <bdi>{{ count($sells) === 1 || isset($named) ? implode(translate('list_comma'), array_map(fn ($market) => StorefrontChoice::nameOf(country: $market), $sells)) : translate('markets') . ': ' . count($sells) }}</bdi>
    </span>
@endif
