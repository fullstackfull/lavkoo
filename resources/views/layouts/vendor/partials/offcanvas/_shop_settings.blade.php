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
                <summary>{{ translate('Store_Availability') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('this_store_availability_option_allows_you_to_show_or_hide_your_store_and_its_products_from_customers') }}.
                {{ translate('if_you_turn_the_status_off_customers_will_no_longer_see_your_store_and_products_in_the_available_listings') }}</p>
            </details>
            <details id="showInfoSettings_02">
                <summary>{{ translate('Shop_Details') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('this_shop_details_section_displays_key_information_about_your_stores_such_as_their_current_availability') }}.
                {{ translate('the_date_they_were_created_and_other_relevant_details') }}</p>
            </details>
            <details id="showInfoSettings_03">
                <summary>{{ translate('Visit_Website') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('selecting_the_visit_website_option_will_redirect_you_to_the_store_details_page_on_the_customer_website_where_your_stores_information_can_be_viewed.') }}.</p>
            </details>
            <details id="showInfoSettings_04">
                <summary>{{ translate('Edit_Shop') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('if_you_want_to_update_the_store_information_you_can_go_to_the_edit_shop_page_to_modify_the_existing_information_as_per_your_choice.') }}.</p>
            </details>
        </div>
    </div>
</div>
