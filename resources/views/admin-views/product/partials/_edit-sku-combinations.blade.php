@php
    use App\Services\Catalog\ProductFormPrefill;

    // The gallery's "use this product info" submits this form as a new product, for which a country is chosen, so a figure filled in from the source would cross a border: see
    // ProductFormPrefill. Nothing changes while countries are not tracked.
    $prefill = app(ProductFormPrefill::class);
@endphp
@if(count($combinations) > 0)
    @include('admin-views.product.making._matrix', ['prefill' => $prefill, 'least' => 0])
@endif
