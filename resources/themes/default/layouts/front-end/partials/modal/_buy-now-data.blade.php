<form action="{{ route('cart.add') }}" method="POST" data-lk-waits>
    @csrf
    <div class="lk-window__head">
        <div><h2 class="lk-window__title" id="buyNowModalLabel">{{ translate('Shipping_Method') }}</h2><p class="lk-window__text">{{ translate('Choose_Shipping_Method') }}</p></div>
        <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
    </div>
    <div class="lk-window__body lk-ways-to-send" role="radiogroup" aria-labelledby="buyNowModalLabel">
        @foreach ($shipping_method_list as $shippingMethodKey => $shippingMethod)
            <x-lk.choice :title="ucfirst($shippingMethod['title'])" :text="$shippingMethod['duration']">
                <x-slot:input><input type="radio" name="shipping_method_id" id="shipping_method_id-{{ $shippingMethod['id'] }}" value="{{ $shippingMethod['id'] }}" {{ $shippingMethodKey == 0 ? 'checked' : '' }}></x-slot:input>
                <x-slot:end><bdi>{{ webCurrencyConverter($shippingMethod['cost']) }}</bdi></x-slot:end>
            </x-lk.choice>
        @endforeach
        <input type="hidden" value="1" name="shipping_method_exist">
        @foreach ($productData as $inputKey => $productInputData)
            <input type="hidden" value="{{ $productInputData }}" name="{{ $inputKey }}">
        @endforeach
    </div>
    <div class="lk-window__foot"><button type="submit" class="lk-btn is-main is-wide">{{ translate('Proceed_to_Checkout') }}</button></div>
</form>
