{{-- The way from the basket to the order, as a road. $step: 1 basket, 2 address (and bill), 3 payment. What lies behind leads back. --}}
@php($billingInputByCustomer = getWebConfig(name: 'billing_input_by_customer'))
@php($stations = [
    1 => ['name' => translate('cart'), 'icon' => 'cart', 'url' => route('shop-cart')],
    2 => ['name' => $billingInputByCustomer == 1 ? translate('address_and_bill') : translate('address'), 'icon' => 'truck', 'url' => route('checkout-details')],
    3 => ['name' => translate('payment'), 'icon' => 'card', 'url' => null],
])
<nav class="lk-way-to-order" aria-label="{{ translate('the_way_to_your_order') }}">
    <ol class="lk-road is-lying">
        @foreach ($stations as $index => $station)
            <li class="is-{{ $step > $index ? 'done' : ($step == $index ? 'now' : 'ahead') }}" @if ($step == $index) aria-current="step" @endif>
                @if ($step > $index && $station['url'])
                    <a href="{{ $station['url'] }}"><span class="lk-road__mark" aria-hidden="true"><x-lk.icon name="check" /></span><span class="lk-road__name">{{ $station['name'] }}</span></a>
                @else
                    <span class="lk-road__mark" aria-hidden="true"><x-lk.icon :name="$station['icon']" /></span><span class="lk-road__name">{{ $station['name'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
