{{-- Accept what came back. Expects $refund, $window where it has a name of its own, and $returnsTo where another page than this one is to follow. --}}
<x-k.dialog :id="$window ?? 'approveModal-' . $refund['id']" size="narrow" scene="parcel_open" :title="translate('accept_this_return')" :lead="translate('the_goods_come_back_and_the_platform_sends_the_money')">
    <form action="{{route('vendor.refund.update-status')}}" method="post" data-k-answers="{{ translate('this_field_is_required') }}" id="submit-approve-form-{{$refund['id']}}">
        @csrf
        <input type="hidden" name="id" value="{{ $refund->id}}">
        <input type="hidden" name="refund_status" value="approved">
        <div class="modal-body k-return__fields">
            <p class="k-return__asked"><b class="k-num">{{ orderMoney(order: $refund, amount: $refund->amount) }}</b></p>
            <x-k.field :label="translate('Approval_Note')" :for="'k-approved-' . $refund['id']" required>
                <textarea class="form-control" id="k-approved-{{ $refund['id'] }}" name="approved_note" rows="4" dir="auto" placeholder="{{ translate('please_write_the_approve_reason').'...'}}" required></textarea>
            </x-k.field>
            @include('vendor-views.refund.partials._left', ['used' => $refund['approved_count']])
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{ translate('close') }}</button>
            <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="submit-approve-form-{{$refund['id']}}"
                    data-message="{{ translate('want_to_approve_this_refund_request') . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                    data-redirect-route="{{ $returnsTo ?? '' }}">{{ translate('accept_the_return') }}</button>
        </div>
    </form>
</x-k.dialog>
