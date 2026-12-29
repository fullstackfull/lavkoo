@props(['market', 'size' => 26])
{{-- The flag of a market, round and sharp at every size. The name stands beside it, so it says nothing by itself. --}}
<img {{ $attributes->merge(['class' => 'k-flag']) }} src="{{ \App\Services\Storefront\StorefrontChoice::flagOf(country: $market) }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy">
