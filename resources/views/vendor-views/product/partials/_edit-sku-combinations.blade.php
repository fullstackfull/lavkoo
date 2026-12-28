@php
    use App\Services\Catalog\ProductFormPrefill;

    // The variants of the form a seller's gallery copy submits: see ProductFormPrefill and making/_card.
    $prefill = ProductFormPrefill::ofASellersForm(source: $product);
@endphp
@if(count($combinations) > 0)
    @include('admin-views.product.making._matrix', ['prefill' => $prefill, 'least' => 0])
@endif
