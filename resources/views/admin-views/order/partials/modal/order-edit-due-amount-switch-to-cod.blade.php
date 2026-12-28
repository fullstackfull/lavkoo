<x-k.dialog id="switchToCODModal" size="narrow" scene="door" :title="translate('Switch_to_Cash_on_Delivery')" :lead="translate('the_customer_pays_the_rest_at_the_door_so_agree_on_it_first')">
    <form action="{{ route('admin.orders.customer-due-amount') }}" method="POST">
        @csrf
        <input type="hidden" name="order_id" value="{{ $order['id'] }}">
        <input type="hidden" name="order_due_amount" value="{{ $order['edit_due_amount'] ?? 0 }}">
        <div class="modal-body"><p class="k-order__sum k-num">{{ orderMoney(order: $order, amount: $order['edit_due_amount'] ?? 0) }}</p></div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
            <button type="submit" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('Switch_to_COD') }}</button>
        </div>
    </form>
</x-k.dialog>
