@include('layouts.vendor.partials.offcanvas._view-guideline-button')
<div class="offcanvas-sidebar guide-offcanvas k-tells" id="offcanvasSetupGuide"
    data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content">
        <div class="offcanvas-header">
            <h2 id="offcanvasSetupGuideLabel">{{ translate('Payment_Information') }}</h2>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
        </div>
        <div class="offcanvas-body">
            <details id="paymentInfoSetting01" open>
                <summary>{{ translate('Benefit') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('save_your_withdrawal_methods_securely_for_faster_and_smoother_payouts') }}</p>
                <p>{{ translate('view_and_manage_your_saved_withdrawal_methods_with_account_details') }}, {{ translate('status_and_quick_actions_like_edit_or_delete') }}.</p>
            </details>
        </div>
    </div>
</div>
