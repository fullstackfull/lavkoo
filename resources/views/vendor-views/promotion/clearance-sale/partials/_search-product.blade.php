{{-- What the search of the add window finds among the goods of this shop. The scripts read .product-id of the touched one. --}}
@forelse ($products as $product)
    <div class="select-clearance-product-item select-product-item" data-id="{{ $product['id'] }}">
        <img src="{{ getStorageImages(path:$product->thumbnail_full_url , type: 'backend-basic') }}" alt="" loading="lazy">
        <div class="media-body">
            <span class="product-id" hidden>{{$product['id']}}</span>
            <b class="product-name" dir="auto">{{ $product->nameForItsReader() }}</b>
            <span class="k-offered__said">
                <span class="k-num">{{ withinTheMarketOfProduct(
                    product: $product,
                    callback: fn () => webCurrencyConverter(amount: $product->unit_price - getProductDiscount(product: $product, price: $product->unit_price)),
                ) }}</span>
                @if($product->discount > 0)
                    <del class="k-num">{{ withinTheMarketOfProduct(product: $product, callback: fn () => webCurrencyConverter(amount: $product->unit_price)) }}</del>
                @endif
                @if($product?->product_type !== 'digital')
                    <span>{{ translate('left_in_stock') }}: <span class="k-num">{{ $product->current_stock }}</span></span>
                @endif
                <span dir="auto">{{isset($product->category) ? $product->category->default_name : translate('category_not_found') }}</span>
                @if($product?->product_type !== 'digital' && isset($product->brand))
                    <span dir="auto">{{ $product->brand->default_name }}</span>
                @endif
            </span>
        </div>
    </div>
@empty
    <x-k.empty scene="search_none" :title="translate('no_product_found')" />
@endforelse
