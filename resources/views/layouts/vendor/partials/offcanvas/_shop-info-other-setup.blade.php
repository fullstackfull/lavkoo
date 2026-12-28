@include("layouts.vendor.partials.offcanvas._view-guideline-button")

<div class="offcanvas-sidebar guide-offcanvas k-tells" id="offcanvasSetupGuide" data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content">
        <div class="offcanvas-header">
            <h2 id="offcanvasSetupGuideLabel">{{ translate('Shop_Settings') }}</h2>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
        </div>
        <div class="offcanvas-body">
            <details id="withdrawSettings_01" open>
                <summary>{{ translate('Current_Balance') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('configure_minimum_order_amount_free_delivery_threshold_and_product_reorder_level_to_optimize_order_flow_and_stock_management') }}.</p>
            </details>
            <details id="withdrawSettings_02">
                <summary>{{ translate('Business_TIN') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('add_your_tin_upload_the_certificate_and_set_its_expiry_date') }}.</p>
            </details>
       

        </div>
    </div>
</div>
