{{-- The brand half of category_showcase: one brand, its mark on a plate, its products. --}}
@php
    $brandRail = ($s['style'] ?? 'rail') !== 'grid';
    $brandRailId = 'ml-brand-' . ($__section['id'] ?? $loop->index);
    $shownBrand = $brandShowcase['brand'];
@endphp
@include('theme-sections.partials.heading', ['head' => [
    'mark' => ($s['logo'] ?? true) && !empty($shownBrand->image_full_url) ? getStorageImages(path: $shownBrand->image_full_url, type: 'brand') : null,
    'title' => $shownBrand->name,
    'way' => ($s['view_all'] ?? true) ? ($viewAllUrl ?: route('products', ['brand_id' => $shownBrand->id])) : null,
    'row' => $brandRail ? $brandRailId : null,
]])
@include('theme-sections.partials.shelf', ['rail' => $brandRail, 'id' => $brandRailId, 'products' => $brandShowcase['products']])
