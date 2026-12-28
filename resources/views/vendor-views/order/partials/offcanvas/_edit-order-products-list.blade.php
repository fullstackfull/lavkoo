<input type="hidden" name="order_id" value="{{ $order['id'] }}">
<ul class="k-order__lines" aria-label="{{ translate('Products_List') }}">
    @foreach($orderProductsSession['product_list'] as $key => $detail)
        <?php
            $isDigital = $detail['product_type'] === 'digital';
            $isLocked = isset($detail['is_quantity_editable']) && $detail['is_quantity_editable'] === false;
            $minQty = $detail['minimum_order_qty'] ?? 1;
            $maxQty = $detail['current_stock'] ?? 100;
            $reqQty = $detail['qty'] ?? $minQty;

            if ($reqQty < $minQty) {
                $finalQty = $minQty;
            } elseif ($reqQty > $maxQty) {
                $finalQty = $maxQty < $minQty ? $minQty : $maxQty;
            } else {
                $finalQty = $reqQty;
            }
        ?>
        <li @class(['is-old' => $detail['existing_product'] ?? false])>
            <span class="k-order__photo"><img src="{{ getStorageImages(path: $detail['thumbnail_full_url'], type: 'backend-product') }}" alt="" loading="lazy"></span>
            <div class="k-order__thing">
                <b dir="auto">{{ $detail['name'] ?? '' }}</b>
                <p>
                    @if($detail['variant'])<span dir="auto">{{ $detail['variant'] }}</span>@endif
                    <span>{{ translate('Unit_Price') }}: <b class="k-num">{{ orderMoney(order: $order, amount: $detail['price']) }}</b></span>
                    @if($detail['discount'] > 0)<span>{{ translate('Discount') }}: <b class="k-num">{{ orderMoney(order: $order, amount: $detail['discount']) }}</b></span>@endif
                </p>
                @if ($detail['product_type'] === 'digital')<small>{{ translate('Digital_Product_is_not_editable') }}</small>@elseif ($isLocked)<small>{{ translate('The_quantity_cannot_be_updated_because_the_product_has_been_modified') }}</small>@endif
            </div>
            <div class="qty-input-group-design qty-input-group-js product-quantity-group k-order__count">
                <button type="button" class="qty-count" data-action="minus" aria-label="{{ translate('one_less') }}" {{ $finalQty <= $minQty || $isDigital || $isLocked ? 'disabled' : '' }}><x-k.icon name="minus" :size="16" /></button>
                <input class="product-qty" type="number" name="products[{{ $key }}][qty]" value="{{ $finalQty }}" min="{{ $minQty }}" max="{{ $maxQty }}" aria-label="{{ translate('Qty') }}" {{ $isDigital || $isLocked ? 'readonly' : '' }}>
                <button type="button" class="qty-count" data-action="plus" aria-label="{{ translate('one_more') }}" {{ $finalQty >= $maxQty || $isDigital || $isLocked ? 'disabled' : '' }}><x-k.icon name="plus" :size="16" /></button>
            </div>
            <b class="k-order__cost k-num">{{ orderMoney(order: $order, amount: ($detail['price'] - $detail['discount']) * $detail['qty']) }}</b>
            @if($detail['product_type'] != 'digital')
                <button type="button" class="k-round k-round--small edit-order-product-remove-js" aria-label="{{ translate('take_it_out') }}"
                        data-route="{{ route('vendor.orders.edit-order-product-remove', ['order_id' => $detail['order_id'], 'product_id' => $detail['product_id'], 'variant' => $detail['variant'] ?? '']) }}"><x-k.icon name="trash" :size="17" /></button>
            @endif
        </li>
    @endforeach
</ul>
