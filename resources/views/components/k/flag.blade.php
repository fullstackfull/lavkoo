@props(['market', 'size' => 26])
{{-- The flag of a market, round and sharp at every size. The name stands beside it, so it says nothing by itself. The drawings of the old library still show the
     former flag of Syria, so that one is drawn anew. --}}
@php
    $country = strtolower(substr($market, 0, 2));
    $flag = $country === 'sy' ? 'public/assets/lavkoo/flags/sy.svg' : "public/assets/back-end/vendor/flag-icon-css/flags/1x1/$country.svg";
@endphp
<img {{ $attributes->merge(['class' => 'k-flag']) }} src="{{ dynamicAsset(path: $flag) }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy">
