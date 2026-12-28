<x-k.dialog id="logoutModal" size="narrow" scene="door" :title="translate('leave_the_panel_now')" :lead="translate('your_shop_stays_as_it_is_and_waits_for_you')">
    <div class="modal-footer">
        <button class="k-btn k-btn--ghost" type="button" data-dismiss="modal">{{ translate('cancel') }}</button>
        <a class="k-btn k-btn--primary" href="{{route('vendor.auth.logout')}}">{{ translate('logout') }}</a>
    </div>
</x-k.dialog>

{{-- Opened by the panel's own script when an order came that nobody has looked at. --}}
<x-k.dialog id="popup-modal" size="narrow" scene="bag_full" :title="translate('a_new_order_came_in')" :lead="translate('somebody_waits_for_it_to_be_packed')">
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--ghost ignore-check-order">{{ translate('Ignore_this_now') }}</button>
        <button type="button" class="k-btn k-btn--primary check-order">{{ translate('look_at_the_order') }}</button>
    </div>
</x-k.dialog>

<div class="modal fade k-dialog k-dialog--narrow" id="NotificationModal" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{ translate('notification') }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content" id="NotificationModalContent">
        </div>
    </div>
</div>
