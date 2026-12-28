@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Configuration') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseFirebaseConfig_01" open>
            <summary>{{ translate('Firebase_Configuration') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('firebase_configuration_for_push_notification_send_refers_to_the_process_of_setting_up_and_integrating_your_application_(web,_android,_ios,_or_other_supported_platforms)_with_firebase_cloud_messaging_(fcm)_to_enable_the_sending_of_push_notifications_to_users.') }}</p>
            <p>{{ translate('completing_firebase_configuration_requires_obtaining_the_necessary_information_and_credentials_from_your_firebase_project_setup_and_associating_this_system_with_that_project.') }}</p>
        </details>
    </div>
</div>
