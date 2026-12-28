<x-k.dialog id="sign-out-modal" size="narrow" scene="door" :title="translate('leave_the_panel_now')" :lead="translate('your_shop_stays_as_it_is_and_waits_for_you')">
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{ translate('cancel') }}</button>
        <a href="{{route('vendor.auth.logout')}}" class="k-btn k-btn--primary">{{ translate('logout') }}</a>
    </div>
</x-k.dialog>
