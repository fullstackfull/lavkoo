<x-letter :title="translate('Order_Received_Notify_Seller')">
    <div class="lk-mail-body">
        <x-letter.opening icon="order">{{ translate('Notification mail for new order received') }}</x-letter.opening>
        <p>{{ translate('We have sent you this email to notify that you have a new order. You will be able to see your orders after login to your panel') }}.</p>
        <h2>{{ translate('New order ID for you') }}</h2>
        <div class="lk-mail-code" dir="ltr">{{ $id }}</div>
        <p class="lk-mail-quiet">{{ translate('If you need help, or you have any other questions, feel free to email us') }}.</p>
    </div>
    <x-letter.closing></x-letter.closing>
</x-letter>
