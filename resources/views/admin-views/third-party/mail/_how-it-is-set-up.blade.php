<x-k.dialog id="getInformationModal" scene="lock" :title="translate('configure_SMTP_settings')">
    <div class="modal-body">
        <x-k.story>
            <x-k.moment icon="search" :name="translate('find_SMTP_server_details')">
                {{translate('contact_your_email_service_provider_or_IT_administrator_to_obtain_the_SMTP_server_details_such_as_hostname_port_username_and_password').'.'}}
                {{translate('if_you`re_not_sure_where_to_find_these_details,_check_the_email_provider`s_documentation_or_support_resources_for_guidance').'.'}}
            </x-k.moment>
            <x-k.moment icon="server" :name="translate('configure_SMTP_settings')">
                {{translate('go_to_the_SMTP_mail_setup_page_in_the_admin_panel').'.'}}
                {{translate('enter_the_obtained_SMTP_server_details,_including_the_hostname,_port,_username,_and password').'.'}}
                {{translate('choose_the_appropriate_encryption_method').' '.'(SSL, TLS)'.' '.translate('if_required').'.'}}
                {{translate('save_the_settings').'.'}}
            </x-k.moment>
            <x-k.moment icon="send" :name="translate('test_SMTP_connection')">
                {{translate('click_on_the').' "'.translate('send_test_mail').'" '.translate('button_to_verify_the_SMTP_connection')}}.
                {{translate('if_successful,_you_will_see_a_confirmation_message_indicating_that_the_connection_is_working_fine').'.'}}
                {{translate('if_not,_double-check_your_SMTP_settings_and_try_again').'.'}}
                {{translate('if_you_are_unsure_about_the_SMTP_settings,_contact_your_email_service_provider_or_IT_administrator_for_assistance').'.'}}
            </x-k.moment>
            <x-k.moment icon="power" :name="translate('enable_mail_configuration')">
                {{ translate('if_the_SMTP_connection_test_is_successful') }} {{ translate('you_can_now_enable_the_mail_configuration_services_by_toggling_the_switch_to_ON')}}.
                {{ translate('this_will_allow_the_system_to_send_emails_using_the_configured_SMTP_settings').'.' }}
            </x-k.moment>
        </x-k.story>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
