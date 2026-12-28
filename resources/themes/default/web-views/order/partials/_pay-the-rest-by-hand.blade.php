{{-- The rest of an order paid by hand: which account, then what that account asks for (drawn into #payment_method_field_… by payment.js). --}}
<form action="{{ route('customer.customer-order-edit-pay-amount') }}" method="post" class="needs-validation form-loading-button-form lk-transfer">
    @csrf
    <input type="hidden" name="payment_method" value="offline">
    <input type="hidden" name="order_id" value="{{ $order['id'] }}">
    <input type="hidden" name="payment_platform" value="web">
    <p>{{ translate('pay_your_bill_using_any_of_the_payment_method_below_and_input_the_required_information_in_the_form') }}</p>
    <x-lk.field :label="translate('payment_Method')" for="pay_offline_method_{{ $order['id'] }}">
        <x-lk.select>
            <select class="pay_offline_method" id="pay_offline_method_{{ $order['id'] }}" data-edit-due="{{ $order['edit_due_amount'] }}" data-order-id="{{ $order['id'] }}" name="payment_by" required>
                <option value="" disabled selected>{{ translate('select_Payment_Method') }}</option>
                @foreach ($offlinePaymentMethods as $method)
                    <option value="{{ $method->id }}">{{ $method->method_name }}</option>
                @endforeach
            </select>
        </x-lk.select>
    </x-lk.field>
    <div id="payment_method_field_{{ $order['id'] }}"></div>
</form>
