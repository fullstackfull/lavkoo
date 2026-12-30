@include("layouts.admin.partials.offcanvas._view-guideline-button")

{{-- The advice speaks in the words of the page: the two questions of its stage, then how a way is written and how the roads are read. --}}
<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('shipping_methods') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseShippingMethod_01" open>
            <summary>{{ translate('who_carries_the_orders') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <ul>
                <li><strong>{{ translate('the_platform') }}:</strong> {{ translate('the_platform_packs_and_delivers_every_order_and_its_prices_count_for_all_shops') }}</li>
                <li><strong>{{ translate('each_shop') }}:</strong> {{ translate('a_shop_packs_and_delivers_what_it_sells_and_sets_its_prices_in_its_own_panel') }}</li>
            </ul>
        </details>
        <details id="collapseShippingMethod_04">
            <summary>{{ translate('what_the_price_hangs_on') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <ul>
                <li><strong>{{ translate('the_whole_order') }}:</strong> {{ translate('the_customer_chooses_a_way_of_sending_and_pays_its_price_once') }}</li>
                <li><strong>{{ translate('the_category') }}:</strong> {{ translate('then_write_the_delivery_price_under_each_category_zero_is_free') }}</li>
                <li><strong>{{ translate('the_product') }}:</strong> {{ translate('the_delivery_price_is_written_on_the_page_of_each_product_zero_is_free') }}</li>
            </ul>
        </details>
        <details id="collapseShippingMethod_02">
            <summary>{{ translate('a_new_way_of_sending') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('write_the_name_the_customer_reads_the_days_and_the_price') }}
            {{ translate('with_several_ways_the_customer_chooses_between_faster_and_cheaper') }}</p>
        </details>
        <details id="collapseShippingMethod_03">
            <summary>{{ translate('how_the_roads_are_read') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <ul>
                <li><strong>{{ translate('the_road') }}:</strong> {{ translate('whole_as_far_as_the_first_day_and_dotted_to_the_last_day_it_may_arrive') }}</li>
                <li><strong>{{ translate('the_sign_at_its_end') }}:</strong> {{ App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled() ? translate('the_price_in_the_currency_of_its_market') : translate('the_price') }}</li>
                <li><strong>{{ translate('the_switch') }}:</strong> {{ translate('hides_the_way_from_the_checkout_or_brings_it_back') }}</li>
            </ul>
        </details>
    </div>
</div>
