{{-- How the goods travel: each way with its time and what it costs, one of them taken. $shippings, $chosen: the id of the way taken, $group: the part of the basket it is for. --}}
<div class="lk-ways" role="group" aria-label="{{ translate('choose_shipping_method') }}">
    @foreach ($shippings as $shipping)
        <button type="button" class="lk-choice setShippingIdFunctionCartDetails" data-id="{{ $shipping['id'] }}" data-cart-group="{{ $group }}" aria-pressed="{{ $chosen == $shipping['id'] ? 'true' : 'false' }}">
            <span class="lk-choice__mark" aria-hidden="true"></span>
            <span class="lk-choice__said"><span class="lk-choice__title"><bdi>{{ ucfirst($shipping['title']) }}</bdi></span><span class="lk-choice__text"><bdi>{{ $shipping['duration'] }}</bdi></span></span>
            <span class="lk-choice__end">{{ webCurrencyConverter(amount: $shipping['cost']) }}</span>
        </button>
    @endforeach
</div>
