{{-- Products beside each other: a row one pushes on (`rail`), or columns. `more` are the attributes of the row itself. --}}
<div class="{{ $rail ? 'ml-rail' : 'ml-grid' }} {{ $class ?? '' }}" @if (!empty($id)) id="{{ $id }}" @endif @if (!empty($goes)) data-ml-rail-auto="{{ $goes }}" @endif>
    @foreach ($products as $product)
        @include('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => (bool) ($s['add_to_cart'] ?? true), 'wishlisted' => $__wishlisted])
    @endforeach
</div>
