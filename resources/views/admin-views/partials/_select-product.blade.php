{{-- The products that were chosen in a search and wait to be taken in, each with the field that is sent. --}}
@if(isset($selectedProducts))
    @foreach($selectedProducts as $key=>$product)
        <div class="select-product-item k-chosen">
            <input type="text" class="product_id" name="product_id[]" value="{{$product['id']}}" required hidden>
            <img src="{{ getStorageImages(path:$product->thumbnail_full_url , type: 'backend-basic') }}" alt="">
            <div class="k-chosen__said">
                <b class="product-name" dir="auto">{{$product['name']}}{{ app(\App\Services\Catalog\ProductCodeScope::class)->countryTag(product: $product) }}</b>
                <span class="k-num">{{productMoney(product: $product, amount: $product['unit_price'])}}</span>
                @if ($product->added_by == "seller")
                    <small dir="auto">{{ isset($product->seller) ? $product->seller->shop->name : translate('shop_not_found') }}</small>
                @else
                    <small dir="auto">{{getInHouseShopConfig(key:'name')}}</small>
                @endif
            </div>
            <button class="remove-selected-product k-round k-round--small" type="button" data-product-id="{{$product['id']}}" aria-label="{{ translate('remove') }}: {{ $product['name'] }}"><x-k.icon name="close" :size="14" /></button>
        </div>
    @endforeach
@endif
