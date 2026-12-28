{{-- In which market it is sold and by whom, what is offered beside it, and on which further channels it stands. --}}
@php $product ??= null; @endphp
<x-k.part :title="translate('where_it_is_sold')">
    <div class="k-making__fields">
        @include('admin-views.product.partials._storefront-country', ['product' => $product])
        @include('admin-views.partials._bought-together-picker', ['boughtTogetherIds' => $product->bought_together_ids ?? ''])
        @include('admin-views.partials._sales-channels-product', ['product' => $product])
    </div>
</x-k.part>
