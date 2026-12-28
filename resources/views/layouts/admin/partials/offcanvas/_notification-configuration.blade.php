@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('push_notification') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapsePushNotification_01" open>
            <summary>{{ translate('Customer') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('push_notification') }}</h3>
            <p>{{ translate('set_up_the_push_notification_messages_for_all_order_statuses_on_this_page.') }} {{ translate('following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_customer_upon_an_update.') }}</p>
        </details>
        <details id="collapsePushNotification_02">
            <summary>{{ translate('Vendor') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('push_notification') }}</h3>
            <p>{{ translate('set_up_the_push_notification_messages_for_vendors_on_this_page.') }} {{ translate('following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_vendor_upon_an_update.') }}</p>
        </details>
        <details id="collapsePushNotification_03">
            <summary>{{ translate('delivery_man') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('push_notification') }}</h3>
            <p>{{ translate('set_up_the_push_notification_messages_for_deliveryman_on_this_page.') }} {{ translate('following_configuration,_if_a_status_is_active,_the_system_will_send_the_corresponding_message_to_the_deliveryman_upon_an_update.') }}</p>
        </details>
    </div>
</div>
