{{-- The sellers of the marketplace as a street of shop fronts. A front carries what a buyer weighs before entering: its window, its sign, its rating and how much it sells. --}}
@php
    $vendorStyle = $s['style'] ?? 'cards';
    // Three of them are streets one walks along, two stand in columns.
    $vendorRail = in_array($vendorStyle, ['rail', 'storefront', 'logos'], true);
    $vendorRailId = 'ml-vendors-' . ($__section['id'] ?? $loop->index);
@endphp
@include('theme-sections.partials.heading', ['head' => [
    'title' => translate('our_vendors'),
    'way' => ($s['view_all'] ?? true) ? $viewAllUrl : null,
    'row' => $vendorRail ? $vendorRailId : null,
]])
<div class="{{ $vendorRail ? 'ml-rail ml-vendor-rail' : 'ml-grid' }} ml-vendors--{{ $vendorStyle }}" id="{{ $vendorRailId }}">
    @foreach ($vendors as $shop)
        @include('theme-sections.partials.vendor-card', ['shop' => $shop, 'variant' => $vendorStyle, 'stats' => (bool) ($s['stats'] ?? true)])
    @endforeach
</div>
