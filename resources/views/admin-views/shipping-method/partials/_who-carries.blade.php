{{-- Who carries the orders, and on what the price of carrying hangs: two answers, one road. The road is drawn as the answers stand and turns with them. --}}
<section class="k-pane k-night k-stage k-carry" data-k-bench data-k-carry>
    <header class="k-carry__said">
        <h2 data-k-when="shipping_method=inhouse_shipping" @if ($shippingMethod !== 'inhouse_shipping') hidden @endif>{{ translate('the_platform_carries_every_order') }}</h2>
        <h2 data-k-when="shipping_method=sellerwise_shipping" @if ($shippingMethod !== 'sellerwise_shipping') hidden @endif>{{ translate('every_shop_carries_its_own_orders') }}</h2>
        <p data-k-when="shippingType=order_wise" @if ($shippingType !== 'order_wise') hidden @endif>{{ translate('one_price_for_the_whole_order_by_the_way_it_is_sent') }}</p>
        <p data-k-when="shippingType=category_wise" @if ($shippingType !== 'category_wise') hidden @endif>{{ translate('every_category_has_its_own_price_of_carrying') }}</p>
        <p data-k-when="shippingType=product_wise" @if ($shippingType !== 'product_wise') hidden @endif>{{ translate('every_product_has_its_own_price_of_carrying') }}</p>
        <p class="k-carry__whose" data-k-when="shipping_method=sellerwise_shipping" @if ($shippingMethod !== 'sellerwise_shipping') hidden @endif><x-k.icon name="info" :size="17" />{{ translate('what_stands_below_counts_for_the_shop_of_the_platform_only') }}</p>
    </header>

    <div class="k-carry__picture" aria-hidden="true">
        <svg class="k-carry__ways" viewBox="0 0 1000 210" preserveAspectRatio="none">
            <g class="k-carry__one">
                <path d="M40 34C170 34 190 105 330 105M40 105H330M40 176C170 176 190 105 330 105"/>
                <path class="is-broad" d="M330 105H960"/><path class="is-middle" d="M330 105H960"/>
            </g>
            <g class="k-carry__each">
                <path d="M40 34H640C800 34 830 105 960 105M40 105H960M40 176H640C800 176 830 105 960 105"/>
                <path class="is-middle" d="M40 34H640C800 34 830 105 960 105M40 105H960M40 176H640C800 176 830 105 960 105"/>
            </g>
        </svg>
        @for ($door = 0; $door < 3; $door++)
            <i class="k-carry__door" style="--k-row: {{ $door }}"><x-k.icon name="store" :size="19" /></i>
            <x-k.scene name="van" :height="46" class="k-carry__car" style="--k-row: {{ $door }}" />
        @endfor
        <x-k.scene name="van" :height="88" class="k-carry__van" />
        <span class="k-carry__tag"><x-k.scene name="parcel" :height="62" /><x-k.scene name="shelf" :height="62" /><x-k.scene name="bottle_full" :height="62" /></span>
        <i class="k-carry__home"><x-k.icon name="home" :size="26" /></i>
    </div>

    <div class="k-carry__asks">
        <form action="{{ route('admin.business-settings.shipping-method.update-shipping-responsibility') }}" method="post">
            @csrf
            <input type="hidden" name="id" value="{{ isset($shippingMethod->id) ? $shippingMethod->id : null }}">
            <fieldset class="k-carry__ask">
                <legend>{{ translate('who_carries_the_orders') }}</legend>
                <div class="k-choices">
                    <div class="k-choice">
                        <input
                            class="form-check-input custom-modal-plugin"
                            type="radio" value="inhouse_shipping" name="shipping_method"
                            id="inhouse-shipping" data-k-name="{{ translate('who_carries_the_orders') }}"
                            {{ $shippingMethod == 'inhouse_shipping' ? 'checked' : '' }}
                            data-modal-type="input-change"
                            data-on-title="{{ asked(translate('shall_the_platform_carry_every_order')) }}"
                            data-off-title="{{ asked(translate('shall_the_platform_carry_every_order')) }}"
                            data-on-message="<p>{{ translate('every_order_goes_out_by_the_ways_and_prices_of_this_page') }}</p>"
                            data-off-message="<p>{{ translate('every_order_goes_out_by_the_ways_and_prices_of_this_page') }}</p>">
                        <label for="inhouse-shipping">{{ translate('the_platform') }}</label>
                        <p>{{ translate('one_carrier_and_one_price_list_for_all_shops') }}</p>
                    </div>
                    <div class="k-choice">
                        <input
                            class="form-check-input custom-modal-plugin"
                            type="radio" value="sellerwise_shipping" name="shipping_method"
                            id="seller-wise-shipping" data-k-name="{{ translate('who_carries_the_orders') }}"
                            {{ $shippingMethod == 'sellerwise_shipping' ? 'checked' : '' }}
                            data-modal-type="input-change"
                            data-on-title="{{ asked(translate('shall_every_shop_carry_its_own_orders')) }}"
                            data-off-title="{{ asked(translate('shall_every_shop_carry_its_own_orders')) }}"
                            data-on-message="<p>{{ translate('every_shop_uses_the_ways_and_prices_of_its_own_panel_this_page_counts_for_the_shop_of_the_platform') }}</p>"
                            data-off-message="<p>{{ translate('every_shop_uses_the_ways_and_prices_of_its_own_panel_this_page_counts_for_the_shop_of_the_platform') }}</p>">
                        <label for="seller-wise-shipping">{{ translate('each_shop') }}</label>
                        <p>{{ translate('a_shop_sets_its_own_ways_and_prices_in_its_panel') }}</p>
                    </div>
                </div>
            </fieldset>
            <x-k.save>
                <x-k.button type="reset">{{ translate('Reset') }}</x-k.button>
                <x-k.button type="submit" variant="primary">{{ translate('save_Changes') }}</x-k.button>
            </x-k.save>
        </form>

        <form action="{{ route('admin.business-settings.shipping-type.index') }}" method="post" id="shipping-type-form">
            @csrf
            <fieldset class="k-carry__ask">
                <legend>{{ translate('what_the_price_hangs_on') }}</legend>
                <div class="k-choices">
                    <div class="k-choice">
                        <input
                            class="form-check-input custom-modal-plugin"
                            type="radio" value="order_wise" name="shippingType"
                            id="order_wise" {{ $shippingType == 'order_wise' ? 'checked' : '' }}
                            data-modal-type="input-change-form"
                            data-modal-form="#shipping-type-form"
                            data-on-title="{{ asked(translate('shall_one_price_count_for_the_whole_order')) }}"
                            data-off-title="{{ asked(translate('shall_one_price_count_for_the_whole_order')) }}"
                            data-on-message="<p>{{ translate('the_customer_chooses_a_way_of_sending_and_pays_its_price_once') }}</p>"
                            data-off-message="<p>{{ translate('the_customer_chooses_a_way_of_sending_and_pays_its_price_once') }}</p>">
                        <label for="order_wise">{{ translate('the_whole_order') }}</label>
                        <p>{{ translate('price_by_the_way_the_customer_chooses') }}</p>
                    </div>
                    <div class="k-choice">
                        <input
                            class="form-check-input custom-modal-plugin"
                            type="radio" value="category_wise" name="shippingType"
                            id="category_wise" {{ $shippingType == 'category_wise' ? 'checked' : '' }}
                            data-modal-type="input-change-form"
                            data-modal-form="#shipping-type-form"
                            data-on-title="{{ asked(translate('shall_every_category_have_its_own_delivery_price')) }}"
                            data-off-title="{{ asked(translate('shall_every_category_have_its_own_delivery_price')) }}"
                            data-on-message="<p>{{ translate('then_write_the_delivery_price_under_each_category_zero_is_free') }}</p>"
                            data-off-message="<p>{{ translate('then_write_the_delivery_price_under_each_category_zero_is_free') }}</p>">
                        <label for="category_wise">{{ translate('the_category') }}</label>
                        <p>{{ translate('a_price_for_each_category') }}</p>
                    </div>
                    <div class="k-choice">
                        <input
                            class="form-check-input custom-modal-plugin"
                            type="radio" value="product_wise" name="shippingType"
                            id="product_wise" {{ $shippingType == 'product_wise' ? 'checked' : '' }}
                            data-modal-type="input-change-form"
                            data-modal-form="#shipping-type-form"
                            data-on-title="{{ asked(translate('shall_every_product_have_its_own_delivery_price')) }}"
                            data-off-title="{{ asked(translate('shall_every_product_have_its_own_delivery_price')) }}"
                            data-on-message="<p>{{ translate('the_delivery_price_is_written_on_the_page_of_each_product_zero_is_free') }}</p>"
                            data-off-message="<p>{{ translate('the_delivery_price_is_written_on_the_page_of_each_product_zero_is_free') }}</p>">
                        <label for="product_wise">{{ translate('the_product') }}</label>
                        <p>{{ translate('the_price_stands_with_each_product') }}</p>
                    </div>
                </div>
            </fieldset>
        </form>
    </div>
</section>
