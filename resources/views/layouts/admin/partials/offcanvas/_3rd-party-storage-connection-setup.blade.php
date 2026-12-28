@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Storage_Connection') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapse3rdPartyMapApi_01" open>
            <summary>{{ translate('storage_connection_(s3_storage)') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('third-party_storage_refers_to_an_off-site_storage_facility_managed_by_a_commercial_provider.') }}</p>
            <p>{{ translate('this_system_currently_offers_s3_storage_as_a_connection_option.') }}
            {{ translate('to_enable_s3_storage_for_the_system,_you_will_need_to_provide_your_s3_credentials_and_save_all_the_necessary_information.') }}</p>
        </details>
    </div>
</div>
