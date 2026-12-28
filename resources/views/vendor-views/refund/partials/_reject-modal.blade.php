{{-- Refuse what came back and say why. Expects $refund, $window where it has a name of its own, and $returnsTo where another page than this one is to follow. --}}
<x-k.dialog :id="$window ?? 'rejectModal-' . $refund['id']" size="narrow" scene="candle_out" :title="translate('refuse_this_return')" :lead="translate('the_customer_keeps_the_product_and_reads_your_reason')">
    <form action="{{route('vendor.refund.update-status')}}" method="post" data-k-answers="{{ translate('this_field_is_required') }}" id="submit-rejected-form-{{$refund['id']}}">
        @csrf
        <input type="hidden" name="id" value="{{ $refund->id}}">
        <input type="hidden" name="refund_status" value="rejected">
        <div class="modal-body k-return__fields">
            <x-k.field :label="translate('rejection_note')" :for="'k-rejected-' . $refund['id']" required>
                <textarea class="form-control" id="k-rejected-{{ $refund['id'] }}" name="rejected_note" rows="4" dir="auto" placeholder="{{ translate('please_write_the_reject_reason').'...'}}" required></textarea>
            </x-k.field>
            @include('vendor-views.refund.partials._left', ['used' => $refund['denied_count']])
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{ translate('close') }}</button>
            <button type="button" class="k-btn k-btn--danger form-submit" data-form-id="submit-rejected-form-{{$refund['id']}}"
                    data-message="{{ translate('want_to_reject_this_refund_request') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                    data-redirect-route="{{ $returnsTo ?? '' }}">{{ translate('refuse_the_return') }}</button>
        </div>
    </form>
</x-k.dialog>
