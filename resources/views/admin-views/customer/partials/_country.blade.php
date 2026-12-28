{{-- The country of a customer: its flag and what people call it. Expects `country` as it was stored. --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Services\Storefront\StorefrontChoice;

    $market = AddressCountry::isoCode($country);
    $flag = 'public/assets/front-end/img/flags/' . strtolower((string) AddressCountry::anyCountryIsoCode($country)) . '.png';
@endphp
<span class="k-land">@if ($market)<x-k.flag :market="$market" :size="18" />@elseif (is_file(base_path($flag)))<img src="{{ dynamicAsset(path: $flag) }}" alt="" width="18" height="18" loading="lazy">@endif<bdi>{{ $market ? StorefrontChoice::nameOf(country: $market) : AddressCountry::readable($country) }}</bdi></span>
