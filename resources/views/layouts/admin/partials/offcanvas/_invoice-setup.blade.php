@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Invoice_Setup') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseInvoiceSetup_01" open>
            <summary>{{ translate('general_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('keep_your_customers_informed_of_the_current_terms_&_conditions_by_showing_them_on_completed_invoices_through_this_settings.') }}</p>
        </details>
        <details id="collapseInvoiceSetup_02">
            <summary>{{ translate('business_identity') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('first,_activate_the_option_to_show_business_identity_details.') }}
            {{ translate('next,_select_the_desired_business_identity_to_include_its_name_and_number_on_the_invoice.') }}</p>
        </details>
        <details id="collapseInvoiceSetup_03">
            <summary>{{ translate('logo_on_invoice') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_display_a_logo_on_your_invoices:_1._activate_the_logo_on_invoice_option._2._choose_an_existing_logo_from_the_selection_or_upload_a_new_logo_if_needed.') }}</p>
        </details>
    </div>
</div>
