{{-- Refuse the request and say why. Expects $refund. --}}
<x-k.dialog id="rejectModal-{{ $refund['id'] }}" size="narrow" scene="candle_out" :title="translate('refuse_this_return')" :lead="translate('the_money_stays_and_you_write_why')">
    <form action="{{ route('admin.refund-section.refund.refund-status-update') }}" method="post" data-k-answers="{{ translate('this_field_is_required') }}" id="submit-rejected-form-{{$refund['id']}}">
        @csrf
        <input type="hidden" name="id" value="{{ $refund->id}}">
        <input type="hidden" name="refund_status" value="rejected">
        <div class="modal-body k-return__fields">
            <x-k.field :label="translate('rejection_note')" :for="'k-rejected-' . $refund['id']" :hint="translate('the_customer_reads_this_note')" required>
                <textarea class="form-control" id="k-rejected-{{ $refund['id'] }}" name="rejected_note" rows="4" dir="auto" placeholder="{{ translate('please_write_the_reject_reason').'...'}}" required></textarea>
            </x-k.field>
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('close') }}</button>
            <button type="button" class="k-btn k-btn--danger form-submit" data-form-id="submit-rejected-form-{{$refund['id']}}"
                    data-message="{{ asked(translate('want_to_reject_this_refund_request')) }}"
                    data-redirect-route="{{ route('admin.refund-section.refund.list',['status'=>$refund['status']]) }}">{{ translate('reject') }}</button>
        </div>
    </form>
</x-k.dialog>
