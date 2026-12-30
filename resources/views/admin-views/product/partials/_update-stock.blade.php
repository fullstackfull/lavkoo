{{-- What is left of one product, counted anew: of each of its kinds where it has some, or as one number. The window around it holds the form. --}}
@php($kinds = json_decode($product['variation'] ?? '[]', true) ?: [])
<a class="k-ware k-counting__what" href="{{ route('admin.products.view', ['addedBy' => ($product['added_by']=='seller'?'vendor' : 'in-house'), 'id' => $product['id']]) }}">
    <img class="k-ware__niche" src="{{ getStorageImages(path: $product->thumbnail_full_url, type:'backend-product') }}" alt="" width="66" height="80">
    <span class="k-ware__said">
        <b dir="auto">{{ $product->nameForItsReader() }}</b>
        <span>{{ translate('Price') }}: <span class="k-num">{{ productMoney(product: $product, amount: $product['unit_price']) }}</span></span>
    </span>
</a>
<input type="hidden" name="product_id" value="{{ $product['id'] }}">
<input type="hidden" name="opened_shelf" value="{{ \App\Services\Marketplace\ShelfAsTheFormOpened::of(product: $product) }}">
<div id="quantity" class="k-counting__all">
    <label for="counted-stock">{{ translate('main_stock') }}</label>
    <input type="number" id="counted-stock" min="0" value="{{ $product->current_stock }}" step="1" name="current_stock" class="k-num" inputmode="numeric" @if ($kinds) readonly @endif required>
</div>
@if ($kinds)
    <h3 class="k-counting__kinds">{{ translate('Variations_Stock') }}</h3>
    <div class="sku_combination" id="sku_combination">
        @include('admin-views.product.partials._kinds-counted', ['combinations' => $kinds])
        @if ($restockId)
            <input type="hidden" name="restock_id" value="{{ $restockId }}">
        @endif
    </div>
@endif
