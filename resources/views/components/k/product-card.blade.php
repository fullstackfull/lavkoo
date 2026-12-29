@use('App\Services\Theme\SectionDataResolver')
@props([
    'product',
    'variant' => 'inline',
    'aboveTheFold' => false,
])
{{--
    The card of a product in a list. It is the card of the shelves (theme-sections/partials/product-card): one drawing, so that a product looks the same wherever it is met.

    What the two lists still say differently is said by `variant`:
      inline-plain  _inline-single-product-without-eye (brand and shop pages: no look inside)
      filter        _filter-single-product             (search and filtered lists)
--}}
@isset($product)
    @include('theme-sections.partials.product-card', [
        'product' => $product,
        'inList' => true,
        'addToCart' => true,
        'wishlisted' => SectionDataResolver::wishlistOfThisVisit(),
        'quickView' => $variant !== 'inline-plain',
        'aboveTheFold' => $aboveTheFold,
    ])
@endisset
