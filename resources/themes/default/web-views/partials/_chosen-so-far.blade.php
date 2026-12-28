{{-- What was chosen on the pages before this one, one line each, with the way back to it. $withAddress: also where it goes. --}}
@php
    $groups = \App\Utils\CartManager::getCartListQuery(type: 'checked')->pluck('cart_group_id')->unique();
    $ways = \App\Models\ShippingMethod::whereIn('id', \App\Models\CartShipping::whereIn('cart_group_id', $groups)->pluck('shipping_method_id'))->get();
    $goesTo = $withAddress ? \App\Models\ShippingAddress::find(session('address_id')) : null;
    $chosen = array_filter([
        $goesTo ? ['icon' => 'pin', 'name' => translate('shipping_address'), 'text' => $goesTo->contact_person_name, 'more' => trim($goesTo->address . ', ' . $goesTo->city, ', '), 'url' => route('checkout-details')] : null,
        $ways->isNotEmpty() ? ['icon' => 'truck', 'name' => translate('shipping_method'), 'text' => $ways->pluck('title')->map(ucfirst(...))->unique()->implode(' + '), 'more' => $ways->pluck('duration')->unique()->implode(' + '), 'url' => route('shop-cart')] : null,
    ]);
@endphp
@if ($chosen)
    <ul class="lk-chosen">
        @foreach ($chosen as $one)
            <li><span class="lk-chosen__sign" aria-hidden="true"><x-lk.icon :name="$one['icon']" /></span><span class="lk-chosen__said"><small>{{ $one['name'] }}</small><b><bdi>{{ $one['text'] }}</bdi></b><span><bdi>{{ $one['more'] }}</bdi></span></span><a href="{{ $one['url'] }}" aria-label="{{ translate('change') }}: {{ $one['name'] }}">{{ translate('change') }}</a></li>
        @endforeach
    </ul>
@endif
