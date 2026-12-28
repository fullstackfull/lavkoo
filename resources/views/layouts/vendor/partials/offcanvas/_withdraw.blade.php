@include("layouts.vendor.partials.offcanvas._view-guideline-button")

<div class="offcanvas-sidebar guide-offcanvas k-tells" id="offcanvasSetupGuide" data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content">
        <div class="offcanvas-header">
            <h2 id="offcanvasSetupGuideLabel">{{ translate('withdraw') }}</h2>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
        </div>
        <div class="offcanvas-body">
            <details id="withdrawSettings_01" open>
                <summary>{{ translate('Current_Balance') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('total_available_balance_for_withdrawal') }}.</p>
            </details>
            <details id="withdrawSettings_02">
                <summary>{{ translate('Requested_Balance') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('amount_currently_requested_but_not_yet_approved') }}.</p>
            </details>
            <details id="withdrawSettings_03">
                <summary>{{ translate('Withdraw_Balance') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('amount_already_withdrawn_successfully') }}.</p>
            </details>
            <details id="withdrawSettings_04">
                <summary>{{ translate('All_Request_List_Table') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <ul>
                    <li><strong>{{ translate('amount') }}:</strong> {{ translate('requested_withdrawal_amount') }}.</li>
                    <li><strong>{{ translate('Request_Timeount') }}:</strong> {{ translate('date_and_time_of_the_request') }}.</li>
                    <li><strong>{{ translate('Status') }}:</strong> {{ translate('shows_if_the_request_is') }}, {{ translate('approved') }}, {{ translate('pending') }}, {{ translate('or_rejected') }}</li>
                    <li><strong>{{ translate('Action') }}:</strong> {{ translate('use_the_delete_button_to_cancel_pending_requests') }}.</li>
                </ul>
            </details>
        </div>
    </div>
</div>
