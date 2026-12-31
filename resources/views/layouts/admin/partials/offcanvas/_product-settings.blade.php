@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('products') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseProductSettings_01" open>
            <summary>{{ translate('general_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('after_enabling_the_sell_digital_product_feature,_one_can_easily_offer_and_sell_downloadable_goods_like_ebooks,_software,_music,_videos,_or_templates_to_customers._') }}
            {{ translate('expand_the_online_store_beyond_physical_items_and_tap_into_a_new_market_of_digital_products.') }}</p>
            <p>{{ translate('showing_the_brand_name_on_your_product_pages_helps_customers_know_who_makes_the_item.') }}
            {{ translate('this_builds_trust_and_provides_important_information_for_their_purchase_decisions.') }}</p>
        </details>
        <details id="collapseProductSettings_02">
            <summary>{{ translate('need_product_approval') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('new_product_approval') }}</h3>
            <p>{{ translate('if_enabled,_vendors_must_get_approval_from_the_admin_before_their_new_products_are_shown_online.') }}</p>
            <h3>{{ translate('update_Product-wise_shipping_cost') }}</h3>
            <p>{{ translate('if_enabled,_vendors_must_get_admin_approval_before_their_updated_shipping_cost_is_applied.') }}</p>
            <h3>{{ translate('when_a_seller_changes_an_approved_product') }}</h3>
            <p>{{ translate('what_you_choose_here_waits_for_you_and_the_approved_product_stays_on_sale_until_then') }} {{ translate('the_price_and_the_stock_never_wait') }}</p>
        </details>
        <details id="collapseProductSettings_03">
            <summary>{{ translate('reorder_level') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_reorder_level_also_called_reorder_point_is_the_minimum_stock_level_for_a_product.') . ' ' . translate('when_inventory_goes_below_this_level,_the_system_will_show_an_alert_and_mark_the_product_as_Low_Stock.') }}</p>
            <p>{{ translate('this_helps_make_sure_you_restock_before_running_out.') }}</p>
        </details>
    </div>
</div>
