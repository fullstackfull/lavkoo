@include("layouts.vendor.partials.offcanvas._view-guideline-button")

<div class="offcanvas-sidebar guide-offcanvas k-tells" id="offcanvasSetupGuide" data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content">
        <div class="offcanvas-header">
            <h2 id="offcanvasSetupGuideLabel">{{ translate('Shop_Settings') }}</h2>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
        </div>
        <div class="offcanvas-body">
            <details id="showInfoSettings_01" open>
                <summary>{{ translate('your_shop_takes_orders') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('customers_see_your_products_and_can_order_from_you') }} {{ translate('switch_it_off_and_customers_see_that_you_are_closed_and_cannot_order_until_you_open_again') }}</p>
            </details>
            <details id="showInfoSettings_02">
                <summary>{{ translate('holiday_of_the_shop') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('during_a_holiday_customers_see_your_products_but_cannot_order_until_it_ends') }}</p>
            </details>
            <details id="showInfoSettings_03">
                <summary>{{ translate('Visit_Website') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('your_shop_opens_on_the_website_as_customers_see_it') }}</p>
            </details>
            <details id="showInfoSettings_04">
                <summary>{{ translate('Edit_Information') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('change_the_name_the_pictures_the_telephone_and_the_address_there') }}</p>
            </details>
        </div>
    </div>
</div>
