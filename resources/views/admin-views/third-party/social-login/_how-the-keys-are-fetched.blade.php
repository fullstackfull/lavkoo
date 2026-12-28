{{-- How the keys are fetched at each house, step by step. --}}
<x-k.dialog id="google-modal" :title="translate('google_API_Set_up_Instructions')" scene="lock">
    <div class="modal-body">
        <ol class="k-told-steps">
                <li>{{ translate('go_to_the_Google_Developers_Console') }}.</li>
                <li>{{ translate('create_a_new_project_or_select_an_existing_project').'.'}}</li>
                <li>{{ translate('click_on_Credentials_in_the_left-hand_menu').'.'}}</li>
                <li>{{ translate('create_an_OAuth_client_ID_for_a_web_application').'.'}}</li>
                <li>{{ translate('enter_a_name_for_your_client ID_and_click_Create').'.'}}</li>
                <li>{{ translate('enter_the_URL_of_your_website_as_an_authorized_JavaScript_origin').'.'}}</li>
                <li>{{ translate('enter_the_callback_URL_as_an_authorized_redirect_URL').'.'}}</li>
                <li>{{ translate('copy_and_paste_the_client_ID_and_client_secret_into_your_application`s_settings').'.'}}</li>
                <li>{{ translate('enable_the_Google_login_option_in_your_application`s_settings_and_thoroughly_test_the_integration_before_deploying_it_to_a_live_environment').'.'}}</li>
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
<x-k.dialog id="facebook-modal" :title="translate('facebook_API_set_up_instructions')" scene="lock">
    <div class="modal-body">
        <ol class="k-told-steps">
                <li>{{ translate('go_to_the_Facebook_Developer_website').'.'}}</li>
                <li>{{ translate('create_a_new_app_or_select_an_existing_app').'.'}}</li>
                <li>{{ translate('click_on_Add_a_New_App_or_select_an_existing_app_from_the_dashboard').'.'}}</li>
                <li>{{ translate('fill_in_the_required_details,_such_as_Display_Name,_Contact_Email,_and_App_Purpose').'.'}}</li>
                <li>{{ translate('click_Create_App_to_create_your_app').'.'}}</li>
                <li>{{ translate('in_the_left-hand_menu,_click_on_Settings_and_then_Basic_to_access_your_app`s_basic_settings').'.'}}</li>
                <li>{{ translate('scroll_down_to_the_Facebook_Login_section_and_click_on_Set_Up_to_configure_your_Facebook_login_settings').'.'}}</li>
                <li>{{ translate('choose_the_login_behavior,_permissions,_and_other_settings_as_per_your_requirements').'.'}}</li>
                <li>{{ translate('copy_and_paste_the_App_ID_and_App_Secret_into_your_application`s_settings').'.'}}</li>
                <li>{{ translate('enable_the_Facebook_login_option_in_your_applications_settings_and_thoroughly_test_the_integration_before_deploying_it_to_a_live_environment').'.'}}</li>
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
<x-k.dialog id="apple-modal" :title="translate('apple_API_Set_up_Instructions')" scene="lock">
    <div class="modal-body">
        <ol class="k-told-steps">
                <li>{{ translate('go_to_apple_developer_page') }} (<a href="https://developer.apple.com/account/resources/identifiers/list" target="_blank">{{ translate('click_here') }}</a>) </li>
                <li>{{ translate('here_in_top_left_corner_you_can_see_the') }} <b>{{ translate('team_ID') }}</b> [{{ translate('apple_developer_account_name') }} ]{{'-'.' '. translate('team_ID') }}</li>
                <li>{{ translate('click_plus_icon') }} -> {{ translate('select_app_IDs') }} -> {{ translate('click_on_continue') }}</li>
                <li>{{ translate('put_a_description_and_also_identifier_(identifier that used for app)_and_this_is_the') }} <b>{{ translate('client_ID') }}</b></li>
                <li>{{ translate('click_continue_and_download_the_file_in_device_named_AuthKey_ID.p8_(store_it_safely_and_it_is_used_for_push_notification)') }} </li>
                <li>{{ translate('again_click_plus_icon') }} -> {{ translate('select_service_IDs').' '.'->'.' '.translate('click_on_continue') }}</li>
                <li>{{ translate('push_a_description_and_also_identifier_and_continue') }} </li>
                <li>{{ translate('download_the_file_in_device_named') }} <b>{{ translate('AuthKey_KeyID.p8') }}</b> [{{ translate('this_is_the_service_key_ID_file_and_also_after_AuthKey_that_is_the_key_ID') }} ] </li>
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
<x-k.dialog id="twitter-modal" size="narrow" :title="translate('twitter_API_Set_up_Instructions')" scene="hourglass">
    <div class="modal-body"><p>{{ translate('instruction_will_be_available_very_soon') }}</p></div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
