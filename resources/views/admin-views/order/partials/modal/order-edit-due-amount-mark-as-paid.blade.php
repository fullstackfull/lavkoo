@php($toBePaid = ($order['payment_status'] == 'paid' ? 0 : $order['order_amount']) + ($order['edit_due_amount'] ?? 0))
<x-k.dialog id="markAsPaidModal-{{ $order['id'] }}" size="narrow" scene="receipt" :title="translate('Mark_as_Paid')" :lead="translate('please_carefully_review_the_customer’s_payment_details_and_the_receiving_account_information_before_marking_this_order_as_paid.')">
    <form action="{{ route('admin.orders.customer-due-amount-mark-as-paid') }}" method="post">
        @csrf
        <input type="hidden" name="order_id" value="{{ $order['id'] }}">
        <div class="modal-body"><p class="k-order__sum k-num">{{ orderMoney(order: $order, amount: $toBePaid) }}</p></div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('Mark_as_Paid') }}</button>
        </div>
    </form>
</x-k.dialog>
