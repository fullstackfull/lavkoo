<x-k.dialog id="editWithdrawInfoModal{{ $withdrawRequest['id'] }}" scene="card" :title="translate('change_this_request')" :lead="translate('you_can_change_it_as_long_as_nobody_has_answered_it')">
    <form action="{{ route('vendor.dashboard.withdraw-request-update') }}" method="post">
        @csrf
        <div class="modal-body">
            @include("vendor-views.withdraw._withdraw-request-update-form", [
                'withdrawalMethods' => $withdrawalMethods,
                'vendorWithdrawMethods' => $vendorWithdrawMethods,
                'withdrawRequest' => $withdrawRequest,
            ])
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{ translate('close') }}</button>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
        </div>
    </form>
</x-k.dialog>
