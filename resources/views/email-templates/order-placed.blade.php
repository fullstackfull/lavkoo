<x-letter :title="translate('Order_Placed')">
    <div class="lk-mail-body">
        <x-letter.opening icon="order">{{ translate('Notification mail for order placed') }}</x-letter.opening>
        <p>{{ translate('We have sent you this email in response to your order placed. You will be able to see your order status after login to your account') }}.</p>
        <h2>{{ translate('Your_Order_ID') }}</h2>
        <div class="lk-mail-code" dir="ltr">{{ $id }}</div>
        <p class="lk-mail-quiet">{{ translate('If you need help, or you have any other questions, feel free to email us') }}.</p>
    </div>
    <x-letter.closing></x-letter.closing>
</x-letter>
