{{-- The price, the choices and the number of one product; order-edit.js asks for it again after every choice. --}}
@php
    use App\Services\Storefront\StorefrontCurrency;

    $isInStock = $currentVariation['current_stock'] > 0;
    $minQty = $product['minimum_order_qty'] ?? 1;
    $maxQty = $currentVariation['current_stock'];
    $reqQty = $variantRequest['quantity'] ?? $minQty;
    $finalQty = max($minQty, min($reqQty, $maxQty));
    $isChosen = static fn (string $name, string $value, bool $isFirst): bool => isset($variantRequest[$name]) ? $variantRequest[$name] == $value : $isFirst;
@endphp
<form class="order-edit-add-to-cart-form" method="POST"
      action="{{ route('vendor.orders.edit-order-product-add') }}"
      data-check-variant-price="{{ route('vendor.orders.edit-order-product-variant-price') }}">
    @csrf
    <input type="hidden" name="order_id" value="{{ $orderId }}">
    <input type="hidden" name="product_id" value="{{ $product['id'] }}">
    <input type="hidden" name="id" value="{{ $product->id }}">
    <input type="hidden" name="variant" value="{{ $currentVariation['variant'] }}">

    <h2 class="k-inhand__name"><bdi>{{ $product->nameForItsReader() }}</bdi></h2>
    <p class="k-inhand__price price-range-with-discount">
        <b class="discounted-unit-price k-num">{{ orderMoney(order: $order, amount: $currentVariation['discounted_price']) }}</b>
        @if ($currentVariation['discount'] > 0)<del class="product-total-unit-price k-num">{{ orderMoney(order: $order, amount: $currentVariation['current_price']) }}</del>@endif
        @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
            <x-k.badge tone="accent" :dot="false">-{{ app(StorefrontCurrency::class)->withinOrderCurrency(
                order: $order,
                callback: fn () => getProductPriceByType(product: $product, type: 'discount', result: 'string'),
            ) }}</x-k.badge>
        @endif
    </p>
    <p class="k-inhand__state">
        @if($product['product_type'] === 'physical')<x-k.badge :tone="$isInStock ? 'success' : 'danger'">{{ $isInStock ? translate('In_Stock') : translate('Out_Of_Stock') }}</x-k.badge> <span>{{ translate('Stock') }}: <b class="k-num">{{ $currentVariation['current_stock'] }}</b></span>@endif
        @if ($product['reviews_count'] > 0)<span>{{ translate('customer_review') }}: <b class="k-num">{{ $product['reviews_count'] }}</b></span>@endif
    </p>

    <div class="variant-change k-inhand__choices">
        @if (count(json_decode($product->colors)) > 0)
            <fieldset>
                <legend>{{ translate('color') }}</legend>
                @foreach (json_decode($product->colors) as $key => $color)
                    <label class="k-inhand__colour" style="--k-colour: {{ $color }}">
                        <input class="action-color-change visually-hidden" type="radio" id="{{ $product->id }}-color-{{ $key }}" name="color" value="{{ $color }}" data-color="{{ $color }}" aria-label="{{ $color }}" @checked($isChosen('color', $color, $key == 0)) autocomplete="off">
                    </label>
                @endforeach
            </fieldset>
        @endif
        @foreach (json_decode($product->choice_options) as $choice)
            <fieldset>
                <legend dir="auto">{{ ucfirst($choice->title) }}</legend>
                @foreach ($choice->options as $index => $option)
                    <label><input class="visually-hidden" type="radio" id="{{ $choice->name }}-{{ $option }}" name="{{ $choice->name }}" value="{{ $option }}" @checked($isChosen($choice->name, $option, $index == 0)) autocomplete="off"><span dir="auto">{{ $option }}</span></label>
                @endforeach
            </fieldset>
        @endforeach
        @php($extensionIndex = 0)
        @if (
            $product['product_type'] == 'digital' &&
                $product['digital_product_file_types'] &&
                count($product['digital_product_file_types']) > 0 &&
                $product['digital_product_extensions']
        )
            @foreach ($product['digital_product_extensions'] as $extensionKey => $extensionGroup)
                @if (count($extensionGroup) > 0)
                    <fieldset>
                        <legend>{{ translate($extensionKey) }}</legend>
                        @foreach ($extensionGroup as $extension)
                            @php($extensionValue = $extensionKey . '-' . preg_replace('/\s+/', '-', $extension))
                            <label><input class="visually-hidden" type="radio" id="extension_{{ str_replace(' ', '-', $extension) }}" name="variant_key" value="{{ $extensionValue }}" @checked($isChosen('variant_key', $extensionValue, $extensionIndex == 0)) autocomplete="off"><span dir="auto">{{ $extension }}</span></label>
                            @php($extensionIndex++)
                        @endforeach
                    </fieldset>
                @endif
            @endforeach
        @endif
    </div>

    @if($product['product_type'] == 'physical')
        <div class="k-inhand__end">
            <div class="product-quantity-group k-order__count">
                <button type="button" class="btn-number" data-type="minus" data-field="quantity" aria-label="{{ translate('one_less') }}" {{ $finalQty <= $minQty ? 'disabled' : '' }}><x-k.icon name="minus" :size="16" /></button>
                <input type="text" inputmode="numeric" name="quantity" class="cart-qty-field" aria-label="{{ translate('qty') }}" value="{{ $finalQty }}" min="{{ $minQty }}" max="{{ $maxQty }}">
                <button type="button" class="btn-number cart-qty-field-plus" data-type="plus" data-field="quantity" aria-label="{{ translate('one_more') }}" {{ $finalQty >= $maxQty ? 'disabled' : '' }}><x-k.icon name="plus" :size="16" /></button>
            </div>
            <p>{{ translate('total_Price') }} <b class="product-details-chosen-price-amount k-num">{{ orderMoney(order: $order, amount: $currentVariation['discounted_price'] * ($variantRequest['quantity'] ?? ($product['minimum_order_qty'] ?? 1))) }}</b></p>
            <button class="k-btn k-btn--primary" type="submit" data-loading-text="{{ translate('Checking Price') }}">
                <span class="submit-button-text">
                    @if(($currentVariation['has_variations'] && $currentVariation['stock_out_status']) || ($currentVariation['current_stock'] < 1) || ($currentVariation['current_stock'] < $product['minimum_order_qty']))
                        {{  translate('Out_of_Stock') }}
                    @elseif($currentVariation['already_in_cart'])
                        {{ translate("Update_to_cart") }}
                    @else
                        {{ translate("add_to_the_order") }}
                    @endif
                </span>
            </button>
        </div>
    @else
        <p class="k-order__nobody">{{ translate('Digital products cannot be added or edited when modifying an existing order.') }}</p>
    @endif
</form>
