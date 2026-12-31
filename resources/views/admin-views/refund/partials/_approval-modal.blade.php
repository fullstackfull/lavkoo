{{-- Accept the request and keep the money for later. Expects $refund. --}}
<x-k.dialog id="approveModal-{{ $refund['id'] }}" size="narrow" scene="parcel_open" :title="translate('accept_this_return')" :lead="translate('the_request_is_accepted_and_the_money_waits')">
    <form action="{{ route('admin.refund-section.refund.refund-status-update') }}" method="post" data-k-answers="{{ translate('this_field_is_required') }}" id="submit-approve-form-{{$refund['id']}}">
        @csrf
        <input type="hidden" name="id" value="{{ $refund->id}}">
        <input type="hidden" name="refund_status" value="approved">
        <div class="modal-body k-return__fields">
            <p class="k-return__asked"><b class="k-num">{{ orderMoney(order: $refund, amount: $refund->amount) }}</b></p>
            <x-k.field :label="translate('Approval_Note')" :for="'k-approved-' . $refund['id']" :hint="translate('the_customer_reads_this_note')" required>
                <textarea class="form-control" id="k-approved-{{ $refund['id'] }}" name="approved_note" rows="3" dir="auto" placeholder="{{ translate('please_write_the_approve_reason').'...'}}" required></textarea>
            </x-k.field>
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('close') }}</button>
            <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="submit-approve-form-{{$refund['id']}}"
                    data-message="{{ asked(translate('want_to_approve_this_refund_request')) }}"
                    data-redirect-route="{{ route('admin.refund-section.refund.list',['status'=>$refund['status']]) }}">{{ translate('approve') }}</button>
        </div>
    </form>
</x-k.dialog>
