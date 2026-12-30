{{-- The receipt while it is written, and under it the counter: how the goods leave, how they are paid, and the lamp that ends the sale. Every press that
     changes the cart brings this part anew, and every sum in it is the server's. --}}
@php
    use App\Services\Pos\WholeCoinsOfATillSale;
    use App\Services\Storefront\StorefrontCatalog;

    $lines = array_filter($cartItems['cartItemValue'], 'is_array');
    $isEmpty = $lines === [];
    // The figures the cashier reads out are those of the paper the customer is handed. The sale itself is asked of the cart.
    $isRead = WholeCoinsOfATillSale::onTheScreen(cart: $cartItems);
    $canBeSold = $cartItems['countItem'] > 0;
    // The money this cart is priced in: the one market its goods belong to, or the platform's own when they name none. The change-amount script does
    // that arithmetic in the browser and composes the text itself, so it is told the cart's sign and its decimals rather than the platform's.
    $cartCurrency = cartCurrencySymbol(cart: $cartItems);
    // A country that sells in its own money and keeps no wallet in it takes none here either.
    $walletStatus = withinTheMarketOf(
        market: data_get($cartItems, StorefrontCatalog::COLUMN),
        callback: static fn () => getWebConfig('wallet_status'),
    ) ?? 0;
    $systemTaxConfig = getTaxModuleSystemTypesConfig();
    $total = cartMoney(cart: $cartItems, amount: $cartItems['saleTotal']);
    $totalFigure = cartAmount(cart: $cartItems, amount: $cartItems['saleTotal']);
    $isWalkIn = str_contains(session('current_user'), 'walk-in-customer');
@endphp
<div class="k-bill @if ($isEmpty) is-empty @endif">
    @if ($isEmpty)
        <div class="k-bill__none"><x-k.scene name="receipt" :height="88" /><p>{{ translate('the_receipt_is_empty') }}</p><span>{{ translate('scan_the_first_product_or_take_it_from_the_shelf') }}</span></div>
    @else
        <button type="button" class="k-bill__fold" data-bs-toggle="collapse" data-bs-target="#collapsecCartList" data-toggle="collapse" data-target="#collapsecCartList" aria-expanded="true" aria-controls="collapsecCartList">
            <span>{{ translate('products') }}: <b class="k-num">{{ count($lines) }}</b></span><x-k.icon name="chevron-up" :size="16" />
        </button>
        <div class="collapse show" id="collapsecCartList">
            <ul class="k-bill__lines">
                @foreach ($cartItems['cartItemValue'] as $key => $item)
                    @continue(!is_array($item))
                    <li class="k-bill__line" data-k-line="{{ $item['id'] }}/{{ $item['variant'] }}" data-k-times="{{ $item['quantity'] }}">
                        <img src="{{ getStorageImages(path: $item['image'], type: 'backend-product') }}" alt="" width="44" height="52">
                        <p class="k-bill__name"><span><bdi>{{ $item['name'] }}</bdi></span>@if ($item['variant'])<small><bdi>{{ $item['variant'] }}</bdi></small>@endif</p>
                        <span class="k-times qty-input-group">
                            <button type="button" class="qty-count qty-count--minus" data-action="minus" aria-label="{{ translate('one_less') }}"><x-k.icon name="minus" :size="14" /></button>
                            <input class="product-qty action-pos-update-quantity" type="number" name="product-qty" min="1" value="{{ $item['quantity'] }}" data-key="{{ $key }}"
                                   data-product-key="{{ $item['id'] }}" data-product-variant="{{ $item['variant'] }}" aria-label="{{ translate('quantity') }}: {{ $item['name'] }}">
                            <button type="button" class="qty-count qty-count--add" data-action="plus" aria-label="{{ translate('one_more') }}"><x-k.icon name="plus" :size="14" /></button>
                        </span>
                        <b class="k-bill__price k-num">{{ cartMoney(cart: $cartItems, amount: $isRead['lines'][$key]) }}</b>
                        <button type="button" class="k-bill__out remove-from-cart" data-id="{{ $item['id'] }}" data-variant="{{ $item['variant'] }}" title="{{ translate('remove') }}" aria-label="{{ translate('remove') }}: {{ $item['name'] }}"><x-k.icon name="close" :size="14" /></button>
                    </li>
                @endforeach
            </ul>
        </div>
        <dl class="k-bill__sums">
            <div><dt>{{ translate('sub_total') }}</dt><dd class="k-num">{{ cartMoney(cart: $cartItems, amount: $isRead['goods']) }}</dd></div>
            @if ($cartItems['discountOnProduct'] > 0)
                <div><dt>{{ translate('product_Discount') }}</dt><dd class="k-num">{{ cartMoney(cart: $cartItems, amount: asTheTillRoundsIt(cart: $cartItems, amount: $isRead['discountOnProduct'])) }}</dd></div>
            @endif
            @php $isNothingLetGo = $cartItems['couponDiscount'] <= 0 && $cartItems['extraDiscount'] <= 0; @endphp
            <div @class(['k-bill__lets' => $isNothingLetGo])>
                <dt @class(['visually-hidden' => $isNothingLetGo])>{{ translate('coupon_Discount') }}</dt>
                <dd><button id="coupon_discount" type="button" class="k-bill__write" data-bs-toggle="modal" data-bs-target="#add-coupon-discount" data-toggle="modal" data-target="#add-coupon-discount">@if ($cartItems['couponDiscount'] > 0)<span class="k-num">{{ cartMoney(cart: $cartItems, amount: $isRead['couponDiscount']) }}</span> <x-k.icon name="edit" :size="14" />@else<x-k.icon name="plus" :size="14" /> {{ translate($isNothingLetGo ? 'coupon' : 'add') }}@endif</button></dd>
            </div>
            <div @class(['k-bill__lets' => $isNothingLetGo])>
                <dt @class(['visually-hidden' => $isNothingLetGo])>{{ translate('extra_Discount') }}</dt>
                <dd>
                    @if ($cartItems['extraDiscount'] > 0)@if (($house ?? 'admin') === 'vendor')<button type="button" id="pos-extra-discount-remove-vendor" class="k-bill__write is-out" title="{{ translate('remove') }}" aria-label="{{ translate('remove') }}: {{ translate('extra_Discount') }}">@else<button type="button" id="pos-extra-discount-remove-admin" class="k-bill__write is-out" title="{{ translate('remove') }}" aria-label="{{ translate('remove') }}: {{ translate('extra_Discount') }}">@endif<x-k.icon name="trash" :size="14" /></button>@endif
                    <button id="extra_discount" type="button" class="k-bill__write" data-bs-toggle="modal" data-bs-target="#add-discount" data-toggle="modal" data-target="#add-discount">@if ($cartItems['extraDiscount'] > 0)<span class="k-num">{{ cartMoney(cart: $cartItems, amount: $isRead['extraDiscount']) }}</span> <x-k.icon name="edit" :size="14" />@else<x-k.icon name="plus" :size="14" /> {{ translate($isNothingLetGo ? 'extra_Discount' : 'add') }}@endif</button>
                </dd>
            </div>
            @if (($systemTaxConfig['SystemTaxVat']['is_active'] ?? false) && !$systemTaxConfig['is_included'])
                <div><dt>{{ translate('VAT/TAX') }}</dt><dd class="k-num">{{ cartMoney(cart: $cartItems, amount: $isRead['saleTax']) }}</dd></div>
            @endif
            <div class="k-bill__total"><dt>{{ translate('total') }}</dt><dd class="k-num">{{ $total }}</dd></div>
        </dl>
    @endif
</div>
<input type="hidden" class="total-amount" name="amount" min="0" step="0.01" value="{{ $totalFigure }}" readonly>
@if ($walletStatus && isset($cartItems['walletBalance']))
    <input type="hidden" class="customer-wallet-balance" value="{{ cartAmount(cart: $cartItems, amount: $cartItems['walletBalance']) }}" readonly>
@endif

<div class="k-cash">
    <fieldset class="k-cash__how">
        <legend>{{ translate('order_fulfillment') }}</legend>
        <div class="k-segments option-buttons" data-k-segments>
            <label for="fulfillment-instant"><input type="radio" id="fulfillment-instant" value="instant" name="fulfillment" checked>{{ translate('instant_sale') }}</label>
            <label for="fulfillment-delivery"><input type="radio" id="fulfillment-delivery" value="delivery" name="fulfillment">{{ translate('home_delivery') }}</label>
        </div>
    </fieldset>
    <fieldset class="k-cash__how">
        <legend>{{ translate('paid_By') }}</legend>
        <div class="k-segments option-buttons" data-k-segments>
            <label for="cash"><input type="radio" class="paid-by-cash" id="cash" value="cash" name="type" checked>{{ translate('cash') }}</label>
            <label for="card"><input type="radio" value="card" id="card" name="type">{{ translate('card') }}</label>
            @if ($walletStatus)<label for="wallet" @if ($isWalkIn) hidden @endif><input type="radio" value="wallet" id="wallet" name="type">{{ translate('wallet') }}</label>@endif
        </div>
    </fieldset>
    <p class="k-cash__note fulfillment-delivery-note d-none">{{ translate('the_order_starts_as_pending_and_follows_the_regular_order_statuses_from_the_order_details_page._cash_is_collected_on_delivery.') }}</p>
    <div class="k-cash__cash cash-change-amount cash-change-section">
        <label class="k-cash__given">
            <span>{{ translate('Paid_Amount') }}</span>
            <span class="k-cash__box"><input type="number" inputmode="decimal" step="{{ smallestUnitAt(decimals: $cartCurrency['decimals']) }}" class="pos-paid-amount-element remove-spin" name="paid_amount" placeholder="0"
                   value="{{ $totalFigure }}" min="{{ $totalFigure }}" {{ $isEmpty ? 'disabled' : '' }} data-currency-position="{{ getWebConfig('currency_symbol_position') }}"
                   data-currency-symbol="{{ $cartCurrency['symbol'] }}" data-decimal-point="{{ $cartCurrency['decimals'] }}"><i>{{ $cartCurrency['symbol'] }}</i></span>
        </label>
        <p class="k-cash__back"><span>{{ translate('Change_Amount') }}</span><b class="k-num pos-change-amount-element">{{ cartMoney(cart: $cartItems, amount: 0) }}</b></p>
        <div class="k-cash__notes" data-k-notes aria-label="{{ translate('what_the_customer_gives') }}" role="group" hidden></div>
    </div>
    <p class="k-cash__said cash-change-card cash-change-section d-none"><x-k.icon name="card" :size="18" /> <span>{{ translate('the_whole_sum_is_taken_from_the_card') }}</span> <b class="k-num">{{ $total }}</b></p>
    <div class="k-cash__said cash-change-wallet cash-change-section d-none">
        <x-k.icon name="wallet" :size="18" />
        <span>{{ translate('wallet_balance') }} <strong id="message-insufficient-balance" data-text="{{ translate('insufficient_balance') }}"></strong></span>
        @isset($cartItems['walletBalance'])<b class="k-num">{{ cartMoney(cart: $cartItems, amount: $cartItems['walletBalance']) }}</b>@endisset
    </div>
    <div class="k-cash__end">
        <button type="button" class="k-round pos-clear-cart-btn" data-bs-toggle="modal" data-bs-target="#clearCartModal" data-toggle="modal" data-target="#clearCartModal" title="{{ translate($canBeSold ? 'empty_this_receipt' : 'the_receipt_is_empty') }}" aria-label="{{ translate('empty_this_receipt') }}" @disabled(!$canBeSold)><x-k.icon name="trash" :size="18" /></button>
        <button type="button" class="k-round pos-hold-btn" data-bs-toggle="modal" data-bs-target="#holdOrderModal" data-toggle="modal" data-target="#holdOrderModal" title="{{ translate($canBeSold ? 'hold_this_sale' : 'the_receipt_is_empty') }}" aria-label="{{ translate('hold_this_sale') }}" @disabled(!$canBeSold)><x-k.icon name="pause" :size="18" /></button>
        <div class="place-order-wrapper">
            <button id="submit_order" type="button" class="k-cash__lamp action-form-submit" data-message="{{ translate('complete_this_sale_now') }}" @disabled(!$canBeSold)>
                <span>{{ translate('complete_the_sale') }}</span>@if (!$isEmpty)<b class="k-num">{{ $total }}</b>@endif
            </button>
        </div>
    </div>
</div>
