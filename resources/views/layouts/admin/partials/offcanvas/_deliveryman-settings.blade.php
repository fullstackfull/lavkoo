@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('delivery_men') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseDMS_01" open>
            <summary>{{ translate('Proof_of_Delivery') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_option_allows_your_delivery_man_to_upload_a_photo_as__proof_of_delivery_(POD)_when_an_order_is_successfully_handed_over_to_the_customer.') }}
            <br>
            {{ translate('it_makes_things_clearer_and_helps_if_there_are_any_questions_about_the_delivery.') }}</p>
        </details>
        <details id="collapseDMS_02">
            <summary>{{ translate('forget_Password_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('delivery_men_who_forget_their_password_should_click_forgot_password_on_the_login_page.') }}
            {{ translate('they_will_then_follow_the_steps,_usually_using_their_phone_or_email,_to_create_a_new_password_and_get_back_to_delivering.') }}
            {{ translate('this_setup_typically_involves_providing_a_registered_email_address_or_phone_number_to_receive_a_verification_code,_ensuring_a_secure_way_to_recover_their_account.') }}</p>
        </details>
    </div>
</div>
