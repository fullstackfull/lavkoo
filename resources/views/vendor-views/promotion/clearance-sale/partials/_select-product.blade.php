{{-- The goods that wait to be put into the window, each with its own discount when the window has one per product. --}}
@php
    use App\Services\Catalogue\ProductMoneyUnit;
@endphp
@if(isset($selectedProducts))
    @foreach($selectedProducts as $key=>$product)
        <div class="remove-selected-clearance-parent k-chosen">
            <input type="hidden" name="productIds[]" value="{{ $product->id }}">
            <img src="{{ getStorageImages(path:$product->thumbnail_full_url , type: 'backend-basic') }}" alt="">
            <div class="k-chosen__said">
                <b class="product-name" dir="auto">{{$product->nameForItsReader()}}</b>
                <span class="k-num">{{productMoney(product: $product, amount: $product['unit_price'])}}</span>
                @if($product->product_type != 'digital')
                    <small>{{ translate('left_in_stock') }}: <span class="k-num">{{ $product->current_stock }}</span></small>
                @endif
            </div>
            <button type="button" class="k-round k-round--small remove-selected-clearance-product" data-product-id="{{$product['id']}}" aria-label="{{ translate('remove') }}: {{ $product->nameForItsReader() }}"><x-k.icon name="close" :size="14" /></button>
            @if(isset($clearanceConfig) && $clearanceConfig->discount_type == 'product_wise')
                <div class="k-off-field">
                    <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" class="form-control" dir="ltr" placeholder="{{ translate('discount') }}" aria-label="{{ translate('discount') }}: {{ $product->nameForItsReader() }}" name="discount_amount[{{ $product->id }}]" required>
                    <select name="discount_type[{{ $product->id }}]" class="custom-select ltr" aria-label="{{ translate('Discount_Type') }}">
                        <option value="percentage">%</option>
                        <option value="flat">{{ app(ProductMoneyUnit::class)->symbolOf(product: $product) }}</option>
                    </select>
                </div>
            @endif
        </div>
    @endforeach
@endif
