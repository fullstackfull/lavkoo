{{-- Give the money back. Expects $refund, $walletStatus and $walletAddRefund. An order paid later is refunded through its provider, and the desk takes no other word for it (D2-09). --}}
@php
    use App\Services\Payments\Bnpl\BnplOrderDesk;
    use App\Services\Payments\Doors\RefundsAtTheDesk;
    use App\Services\Refund\GivenBack;

    $isPaidLater = app(BnplOrderDesk::class)->isRefundedThroughTheProvider($refund);
    $desk = app(RefundsAtTheDesk::class);
    $isSentFromHere = !$isPaidLater && $desk->wasPaidHere(order: $refund->order);
    $isOnItsWay = $isSentFromHere && $desk->isOnItsWay(what: GivenBack::byTheDesk(refundRequestId: $refund['id']), order: $refund->order)();
    $method = 'k-refund-by-' . $refund['id'];
@endphp
<x-k.dialog id="refundModal-{{ $refund['id'] }}" scene="receipt" :title="translate('give_this_money_back')" :lead="translate('nothing_about_it_can_be_changed_afterwards')">
    <form action="{{ route('admin.refund-section.refund.refund-status-update') }}" method="post" data-k-answers="{{ translate('this_field_is_required') }}" id="submit-refund-form-{{$refund['id']}}">
        @csrf
        <input type="hidden" name="id" value="{{ $refund->id}}">
        <input type="hidden" name="refund_status" value="refunded">
        <div class="modal-body k-return__fields">
            <p class="k-return__asked"><b class="k-num">{{ orderMoney(order: $refund, amount: $refund->amount) }}</b></p>
            <div class="k-field">
                <span class="k-field__label" id="{{ $method }}-name">{{ translate('payment_method') }}<span class="k-field__required" aria-hidden="true">*</span></span>
                <x-k.choose :for="$method" look="words" :label="translate('payment_method')">
                    @if (!$isPaidLater && !$isOnItsWay)<x-k.choice value="cash">{{ translate('cash') }}</x-k.choice>@endif
                    <x-k.choice value="digitally_paid">{{ translate('digitally_paid') }}</x-k.choice>
                    @if (!$isPaidLater && $walletStatus == 1 && $walletAddRefund == 1)@if (!$isOnItsWay)<x-k.choice value="customer_wallet">{{ translate('customer_wallet') }}</x-k.choice>@endif @endif
                </x-k.choose>
                <select name="payment_method" id="{{ $method }}" aria-labelledby="{{ $method }}-name">
                    @if (!$isPaidLater && !$isOnItsWay)
                        <option value="cash">{{ translate('cash') }}</option>
                    @endif
                    <option value="digitally_paid">{{ translate('digitally_paid') }}</option>
                    @if (!$isPaidLater && $walletStatus == 1 && $walletAddRefund == 1)
                        @if (!$isOnItsWay)<option value="customer_wallet">{{ translate('customer_wallet') }}</option>@endif
                    @endif
                </select>
                @if ($isSentFromHere)<p class="k-field__hint">{{ translate('digitally_paid_sends_the_money_through_the_gateway_that_took_it_when_you_press_the_button') }}</p>@endif
            </div>
            <x-k.field :label="translate('payment_info')" :for="'k-refund-info-' . $refund['id']" :hint="translate('the_number_of_the_transfer_or_who_handed_it_over')" required>
                <input type="text" class="form-control" id="k-refund-info-{{ $refund['id'] }}" name="payment_info" dir="auto" required>
            </x-k.field>
            @if($refund['status'] != 'approved')
                <x-k.field :label="translate('Approval_Note')" :for="'k-refund-note-' . $refund['id']" :hint="translate('the_customer_reads_this_note')" required>
                    <textarea name="approved_note" id="k-refund-note-{{ $refund['id'] }}" class="form-control" rows="3" dir="auto" placeholder="{{ translate('please_write_the_approve_reason') }}" required></textarea>
                </x-k.field>
            @endif
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('close') }}</button>
            <button type="button" class="k-btn k-btn--primary form-submit" data-form-id="submit-refund-form-{{$refund['id']}}"
                    data-message="{{ asked(translate('want_to_refund_this_refund_request')) }}"
                    data-redirect-route="{{ route('admin.refund-section.refund.list', ['status'=>$refund['status']]) }}">{{ $refund['status'] != 'approved' ? translate('Approve_&_Refund') : translate('Refund') }}</button>
        </div>
    </form>
</x-k.dialog>
