{{-- The country of a customer: its flag and what people call it. Expects `country` as it was stored; `isStamp` keeps the flag square for the stamps of the letters. --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Services\Storefront\StorefrontChoice;

    $market = AddressCountry::isoCode($country);
    $flag = 'public/assets/front-end/img/flags/' . strtolower((string) AddressCountry::anyCountryIsoCode($country)) . '.png';
@endphp
<span class="k-land">@if ($market && !($isStamp ?? false))<x-k.flag :market="$market" size="16" />@elseif (is_file(base_path($flag)))<img src="{{ dynamicAsset(path: $flag) }}" alt="" width="16" height="11" loading="lazy">@endif<bdi>{{ $market ? StorefrontChoice::nameOf(country: $market) : AddressCountry::readable($country) }}</bdi></span>
