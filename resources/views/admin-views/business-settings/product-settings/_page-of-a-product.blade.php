{{-- The page of a product, cut into the parts one can switch. Each setting stands beside the part of the page it makes; what is off is left out of the page. --}}
@php
    $liveViewersStatus = getWebConfig(name: 'product_live_viewers_status');
    $liveViewersMin = getWebConfig(name: 'product_live_viewers_min');
    $liveViewersMax = getWebConfig(name: 'product_live_viewers_max');
    $authenticityStatus = getWebConfig(name: 'product_authenticity_badge_status');
    $authenticityText = getWebConfig(name: 'product_authenticity_badge_text');
@endphp
<section class="k-slices" data-k-part="{{ translate('the_page_of_a_product') }}" aria-labelledby="the-page-of-a-product">
    <header class="k-slices__head">
        <h2 id="the-page-of-a-product">{{ translate('the_page_of_a_product') }}</h2>
        <p>{{ translate('each_setting_stands_beside_the_part_of_the_page_it_makes_what_you_switch_off_leaves_the_page') }}</p>
    </header>

    <div class="k-slice">
        <x-k.line :label="translate('Sell_Digital_Product')" for="digital-product" :hint="translate('if_this_option_is_enabled_vendors_can_sell_digital_products_(such_as_software,_ebooks,_activation_keys,_jpg,_png_etc.)_in_their_shops.')" kind="switch">
            <label class="switcher" for="digital-product">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="digital_product" id="digital-product"
                       {{ $digitalProduct && $digitalProduct['value'] ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/digital-product-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/digital-product-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_Digital_Product') . '?' }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_Digital_Product') . '?' }}"
                       data-on-message="<p>{{ translate('if_enabled_vendors_can_sell_digital_products_in_their_shops') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_vendors_can_not_sell_digital_products_in_their_shops') }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
        <p class="k-slice__way">{{ translate('to_add_new_digital_product_for_your_shop_visit') }} <a href="{{ route('admin.products.add') }}" target="_blank">{{ translate('Add_New_Product') }}</a></p>
        <div class="k-slice__page k-slice__page--first" aria-hidden="true">
            <div class="k-slice__photo"><x-k.scene name="bottle_full" :height="112" /></div>
            <div class="k-slice__photo k-slice__photo--file" data-k-follows="digital_product"><x-k.icon name="download" :size="26" /><span>{{ translate('Digital_Product') }}</span></div>
        </div>
    </div>

    <div class="k-slice">
        <x-k.line :label="translate('show_brand')" for="product-brand" :hint="translate('if_enabled_customers_can_see_brands_and_they_can_browse_and_search_for_products_from_each_brand_inside_any_shop')" kind="switch">
            <label class="switcher" for="product-brand">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="product_brand" id="product-brand"
                       {{ $brand && $brand['value'] ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-brand-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-brand-off.png') }}"
                       data-on-title="{{ translate('Do_You_Want_to_Show_Brands') . '?' }}"
                       data-off-title="{{ translate('Do_You_Want_to_Hide_Brands') . '?' }}"
                       data-on-message="<p>{{ translate('if_enabled_customers_can_see_brands_and_they_can_browse_and_search_for_products_from_each_brand_inside_any_shop') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_brand_section_will_be_hidden_from_the_customer_app_and_website') }}</p>"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
        <p class="k-slice__way">{{ translate('you_can_manage_all_brands_from_this_page') }} <a href="{{ route('admin.brand.list') }}" target="_blank">{{ translate('Brand_List') }}</a></p>
        <div class="k-slice__page" aria-hidden="true">
            <span class="k-slice__brand" data-k-follows="product_brand">{{ translate('brand') }}</span>
            <b class="k-slice__title">{{ translate('perfume') }}</b>
        </div>
    </div>

    <div class="k-slice">
        <x-k.line :label="translate('authenticity_badge')" for="product-authenticity-badge" :hint="translate('a_short_trust_badge_beside_the_product_title_such_as_100_percent_authentic')" kind="switch">
            <label class="switcher" for="product-authenticity-badge">
                <input class="switcher_input" type="checkbox" value="1" name="product_authenticity_badge_status" id="product-authenticity-badge" {{ $authenticityStatus ? 'checked' : '' }}>
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
        <x-k.field class="k-slice__more" :label="translate('badge_text')" for="product-authenticity-text">
            <input type="text" class="form-control" id="product-authenticity-text" name="product_authenticity_badge_text" maxlength="40" value="{{ $authenticityText }}" placeholder="{{ translate('100_percent_authentic') }}">
        </x-k.field>
        <div class="k-slice__page" aria-hidden="true">
            <span class="k-slice__badge" data-k-follows="product_authenticity_badge_status"><x-k.icon name="check" :size="14" /><span data-k-mirror="product_authenticity_badge_text" data-k-empty="{{ translate('100_percent_authentic') }}">{{ $authenticityText ?: translate('100_percent_authentic') }}</span></span>
        </div>
    </div>

    <div class="k-slice">
        <x-k.line :label="translate('people_viewing_this_product_now')" for="product-live-viewers" :hint="translate('shows_a_live_viewers_line_on_the_product_page_the_number_is_generated_within_the_range_below_and_is_not_real_traffic')" kind="switch">
            <label class="switcher" for="product-live-viewers">
                <input class="switcher_input" type="checkbox" value="1" name="product_live_viewers_status" id="product-live-viewers" {{ $liveViewersStatus ? 'checked' : '' }}>
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
        <div class="k-slice__more k-slice__pair">
            <x-k.field :label="translate('minimum')" for="product-live-viewers-min">
                <input type="number" min="2" class="form-control" id="product-live-viewers-min" name="product_live_viewers_min" value="{{ $liveViewersMin ?: 8 }}">
            </x-k.field>
            <x-k.field :label="translate('maximum')" for="product-live-viewers-max">
                <input type="number" min="3" class="form-control" id="product-live-viewers-max" name="product_live_viewers_max" value="{{ $liveViewersMax ?: 60 }}">
            </x-k.field>
        </div>
        <p class="k-slice__way">{{ translate('the_number_stays_steady_for_a_few_minutes_per_product_instead_of_changing_on_every_refresh') }}</p>
        <div class="k-slice__page" aria-hidden="true">
            <span class="k-slice__eyes" data-k-follows="product_live_viewers_status"><x-k.icon name="eye" :size="16" />{{ translate('viewing_now') }}: <span class="k-num"><span data-k-mirror="product_live_viewers_min">{{ $liveViewersMin ?: 8 }}</span>–<span data-k-mirror="product_live_viewers_max">{{ $liveViewersMax ?: 60 }}</span></span></span>
            <span class="k-slice__buy">{{ translate('add_to_cart') }}</span>
        </div>
    </div>

    <div class="k-slice">
        <x-k.line :label="translate('frequently_bought_together')" for="bought-together-status" :hint="translate('a_panel_of_companion_products_under_the_buy_buttons_pick_them_on_each_product_or_let_the_store_learn_them_from_orders')" kind="switch">
            <label class="switcher" for="bought-together-status">
                <input class="switcher_input" type="checkbox" value="1" name="bought_together_status" id="bought-together-status" {{ getWebConfig(name: 'bought_together_status') ? 'checked' : '' }}>
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
        <div class="k-slice__more k-slice__pair k-slice__pair--short">
            <x-k.field :label="translate('max_items')" for="bought-together-limit">
                <input type="number" min="2" max="12" class="form-control" id="bought-together-limit" name="bought_together_limit" value="{{ getWebConfig(name: 'bought_together_limit') ?: 6 }}">
            </x-k.field>
            <div class="form-check k-slice__fill">
                <input class="form-check-input checkbox--input" type="checkbox" value="1" name="bought_together_auto_fill" id="bought-together-auto" {{ getWebConfig(name: 'bought_together_auto_fill') ? 'checked' : '' }}>
                <label for="bought-together-auto">{{ translate('fill_the_rest_from_what_customers_buy_together') }}</label>
            </div>
        </div>
        <p class="k-slice__way">{{ translate('pick_the_companions_on_a_product_from') }} <a href="{{ route('admin.products.list', ['in-house']) }}" target="_blank">{{ translate('product_List') }}</a></p>
        <div class="k-slice__page k-slice__page--last" aria-hidden="true">
            <div class="k-slice__together" data-k-follows="bought_together_status" data-k-as-many="bought_together_limit">
                <b>{{ translate('frequently_bought_together') }}</b>
                <div>
                    @foreach (['lipstick_chart', 'gift', 'bottle_low', 'card', 'bag_full', 'star', 'heart', 'bottle_full', 'parcel', 'lipstick_chart', 'gift', 'bag_full'] as $thing)
                        <i><x-k.scene :name="$thing" :height="34" /></i>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>
