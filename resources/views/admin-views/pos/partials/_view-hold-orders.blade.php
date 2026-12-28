{{-- The sales that wait: one ticket each, with what is on it, resumed or given up here. areas/till.js hangs a small copy of every ticket on the rail of the page. --}}
@if ($totalHoldOrders > 0)
    @foreach (session()->has('cart_name') ? $cartItems : [] as $key => $singleCart)
        @continue(!$singleCart['customerOnHold'])
        @php
            $addedAt = collect(session($key))->first(static fn ($value): bool => $value instanceof \Carbon\Carbon);
            $who = $singleCart['customerName'] === 'Walk-In Customer' ? translate('Walk-In-Customer') : $singleCart['customerName'];
            $goods = array_filter($singleCart['cartItemValue'], 'is_array');
            $sum = cartMoney(cart: $singleCart, amount: asTheTillRoundsIt(cart: $singleCart, amount: $singleCart['total'] + $singleCart['totalTax']));
        @endphp
        <article class="k-held" data-k-held="{{ $key }}" data-k-who="{{ $who }}" data-k-many="{{ $singleCart['countItem'] }}" data-k-sum="{{ $sum }}">
            <header>
                <b><bdi>{{ $who }}</bdi></b>
                @if (!empty($singleCart['customerPhone']))<a href="tel:{{ $singleCart['customerPhone'] }}" dir="ltr">{{ $singleCart['customerPhone'] }}</a>@endif
                <time>{{ $addedAt ? dateForItsReaders(date: $addedAt, format: 'j F, h:i A') : translate('now') }}</time>
            </header>
            <ul>
                @foreach ($goods as $item)
                    <li>
                        <img src="{{ getStorageImages(path: $item['image'], type: 'backend-product') }}" alt="" width="36" height="42">
                        <span><bdi>{{ $item['name'] }}</bdi><small>@if ($item['variant'])<bdi>{{ $item['variant'] }}</bdi> @endif<span class="k-num">× {{ $item['quantity'] }}</span></small></span>
                        <b class="k-num">{{ cartMoney(cart: $singleCart, amount: $item['productSubtotal']) }}</b>
                    </li>
                @endforeach
            </ul>
            <footer>
                <p><span>{{ translate('total_amount') }}</span>
                    @if ($singleCart['discountOnProduct'] > 0)<del class="k-num">{{ cartMoney(cart: $singleCart, amount: asTheTillRoundsIt(cart: $singleCart, amount: $singleCart['subtotal'] + $singleCart['discountOnProduct'] + $singleCart['totalTax'])) }}</del>@endif
                    <strong class="k-num">{{ $sum }}</strong></p>
                <button type="button" class="k-btn k-btn--secondary action-cancel-customer-order" data-cart-id="{{ $key }}" data-k-asks="{{ translate('press_again_to_cancel') }}"><span>{{ translate('cancel_this_sale') }}</span></button>
                <button type="button" class="k-btn k-btn--primary action-cart-change" data-cart="{{ $key }}">{{ translate('resume') }}</button>
            </footer>
        </article>
    @endforeach
@else
    <x-k.empty scene="hourglass" :title="translate('no_sale_is_waiting')" :text="translate('a_sale_you_hold_hangs_here_until_its_customer_is_back')" />
@endif
