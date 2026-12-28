{{-- The running featured-deal campaign, and the clearance shelf: both are product rows whose source is a screen of the panel. --}}
@php
    $offerRail = ($s['style'] ?? 'rail') !== 'grid';
    $offerRailId = 'ml-offer-' . ($__section['id'] ?? $loop->index);
@endphp
@include('theme-sections.partials.heading', ['head' => ['eyebrow' => $type === 'featured_deal' ? translate('featured_deal') : translate('clearance_sale'), 'row' => $offerRail ? $offerRailId : null]])
@include('theme-sections.partials.shelf', ['rail' => $offerRail, 'id' => $offerRailId, 'products' => $offerProducts])
