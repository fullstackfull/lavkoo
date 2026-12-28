@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Social_Media') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapse3rdPartyLogin_01" open>
            <summary>{{ translate('social_media_chat') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_allows_you_to_enable_customer_communication_through_social_media._currently,_whatsapp_chat_functionality_is_supported.') }}
            {{ translate('to_make_it_available,_you_need_to_activate_the_status_and_enter_a_whatsapp_number.') }}</p>
        </details>
        <details id="collapse3rdPartyLogin_02">
            <summary>{{ translate('3rd-social_media_login') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_allows_customers_to_log_in_using_their_social_media_accounts.') }}</p>
            <p>{{ translate('currently,_google,_facebook,_and_apple_login_functionalities_are_supported.') }}</p>
            <p>{{ translate('to_make_these_options_available,_you_need_to_configure_the_necessary_credentials,_which_can_be_obtained_from_the_respective_social_media_platforms.') }}</p>
        </details>
    </div>
</div>
