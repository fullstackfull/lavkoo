{{-- The kinds of a new product, asked for again whenever a colour or a size is added. --}}
@if(isset($combinations) && count($combinations) > 0)
    @include('admin-views.product.making._matrix', ['prefill' => null, 'least' => 1])
@endif
