{{-- Writes down that the customer got back what a change of the order left over. Expects $order. --}}
@once
    <x-k.area name="orders" />
@endonce
<x-k.dialog id="returnDueAmountModal-{{ $order['id'] }}" size="narrow" scene="receipt" :title="translate('Returned_the_Due_Amount')" :lead="translate('write_down_how_the_customer_got_this_money_back')">
    <form action="{{ route('admin.orders.customer-return-amount') }}" method="POST" id="order-return-amount-form-{{ $order['id'] }}">
        @csrf
        <input type="hidden" name="amount" value="{{ $order?->edit_return_amount ?? 0 }}">
        <input type="hidden" name="order_id" value="{{ $order['id'] }}">
        <div class="modal-body k-order__fields is-one">
            <p class="k-order__sum k-num">{{ orderMoney(order: $order, amount: $order?->edit_return_amount ?? 0) }}</p>
            <div class="k-field">
                <span class="k-field__label" id="k-returned-by-name-{{ $order['id'] }}">{{ translate('Payment_Method') }}</span>
                <x-k.choose :for="'k-returned-by-' . $order['id']" look="words" :label="translate('Payment_Method')">
                    <x-k.choice value="manually">{{ translate('Paid_by_manually') }}</x-k.choice>
                    @if($order['is_guest'] == 0 && getWebConfig(name: 'wallet_status') == 1)<x-k.choice value="wallet">{{ translate('Wallet') }}</x-k.choice>@endif
                </x-k.choose>
                <select name="order_return_payment_method" id="k-returned-by-{{ $order['id'] }}" aria-labelledby="k-returned-by-name-{{ $order['id'] }}">
                    <option value="manually">{{ translate('Paid_by_manually') }}</option>
                    @if($order['is_guest'] == 0 && getWebConfig(name: 'wallet_status') == 1)
                        <option value="wallet">{{ translate('Wallet') }}</option>
                    @endif
                </select>
            </div>
            <x-k.field :label="translate('Payment_Info')" :for="'k-return-note-' . $order['id']" :hint="translate('the_number_of_the_transfer_or_who_handed_it_over')" required>
                <input type="text" class="form-control" id="k-return-note-{{ $order['id'] }}" name="order_return_payment_note" dir="auto" required>
            </x-k.field>
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('Cancel') }}</button>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('record_the_return') }}</button>
        </div>
    </form>
</x-k.dialog>
