{{-- Which order one asks for: its number, and the telephone it was ordered with. --}}
<form action="{{ route('track-order.result') }}" method="get" class="lk-lookup">
    <x-lk.field :label="translate('order_number')" for="ask-order-id">
        <input id="ask-order-id" type="number" inputmode="numeric" min="1" name="order_id" value="{{ $number ?? '' }}" autocomplete="off" required>
    </x-lk.field>
    <x-lk.field :label="translate('the_telephone_you_ordered_with')" for="ask-phone">
        <input id="ask-phone" type="tel" name="phone_number" value="{{ $phone ?? '' }}" autocomplete="tel" required>
    </x-lk.field>
    <x-lk.button kind="main" type="submit" name="trackOrder" class="lk-lookup__send">{{ translate('track_order') }}</x-lk.button>
</form>
