{{-- An order read beside its list. Expects what App\Services\Orders\OrderAtAGlance::of() answers. --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Services\Address\AddressSnapshotLines;
    use App\Services\Storefront\StorefrontChoice;
    use App\Utils\Helpers;

    $isPaid = $order['payment_status'] === 'paid';
    $sums = array_filter([
        'item_price' => $summary['itemPrice'],
        'item_discount' => $summary['itemDiscount'],
        'extra_discount' => $summary['extraDiscount'],
        'coupon_discount' => $summary['couponDiscount'],
        'referral_discount' => $summary['referAndEarnDiscount'],
        'tax' => $summary['tax_model'] === 'include' ? 0 : $summary['totalTaxAmount'],
        'shipping_fee' => $summary['shippingTotal'],
    ]);
    $buyer = match (true) {
        (bool) $order->is_guest => translate('guest_customer'),
        $order->customer_id == 0 => translate('Walk-In-Customer'),
        $order->customer !== null => trim($order->customer['f_name'] . ' ' . $order->customer['l_name']),
        default => null,
    };
@endphp
<div class="k-glance">
    <header class="k-glance__lead">
        <strong class="k-glance__figure k-num">{{ orderMoney(order: $order, amount: $summary['totalAmount']) }}</strong>
        <p class="k-glance__when">{{ dateForItsReaders($order['created_at'], 'l j F Y g:i A') }}</p>
        <div class="k-glance__tags">
            <x-k.badge :tone="$isPaid ? 'success' : 'warning'">{{ translate($isPaid ? 'paid' : 'unpaid') }}</x-k.badge>
            <x-k.badge :dot="false">{{ translate($order['payment_method']) }}</x-k.badge>
            @if ($order['storefront_country'])
                <x-k.badge :dot="false">{{ StorefrontChoice::nameOf(country: $order['storefront_country']) }}</x-k.badge>
            @endif
            @if ($order->order_type === 'POS')
                <x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>
            @endif
            @if ($order->edited_status == 1)
                <x-k.badge tone="info" :dot="false">{{ translate('Edited') }}</x-k.badge>
            @endif
        </div>
    </header>

    <x-k.stages :status="$order['order_status']" :moments="$moments" />

    <section class="k-glance__part">
        <h3 class="k-glance__title">{{ translate('items') }} <span class="k-num">{{ $summary['totalItemQuantity'] }}</span></h3>
        <ul class="k-glance__lines">
            @foreach ($lines as $line)
                <li>
                    <img src="{{ getStorageImages(path: $line['image'], type: 'backend-product') }}" alt="" width="56" height="56" loading="lazy">
                    <span class="k-glance__name">
                        {{ $line['name'] }}
                        @if ($line['variant'])<small>{{ $line['variant'] }}</small>@endif
                    </span>
                    <span class="k-glance__many k-num">× {{ $line['quantity'] }}</span>
                    <span class="k-num">{{ orderMoney(order: $order, amount: $line['total']) }}</span>
                </li>
            @endforeach
        </ul>
        <dl class="k-glance__sums">
            @foreach ($sums as $label => $amount)
                <div>
                    <dt>{{ translate($label) }}</dt>
                    <dd class="k-num">{{ orderMoney(order: $order, amount: $amount) }}</dd>
                </div>
            @endforeach
            <div class="is-total">
                <dt>{{ translate('total') }}</dt>
                <dd class="k-num">{{ orderMoney(order: $order, amount: $summary['totalAmount']) }}</dd>
            </div>
        </dl>
    </section>

    <section class="k-glance__part">
        <h3 class="k-glance__title">{{ translate('customer') }}</h3>
        <div class="k-glance__who">
            @if ($buyer === null)
                <x-k.badge tone="danger">{{ translate('Customer_not_found!') }}</x-k.badge>
            @else
                <x-k.avatar :name="$buyer" />
                <span>
                    @if (!$order->is_guest && $order->customer && Helpers::module_permission_check('people'))
                        <a href="{{ route('admin.customer.view', ['user_id' => $order->customer['id']]) }}">{{ $buyer }}</a>
                    @else
                        <strong>{{ $buyer }}</strong>
                    @endif
                    @if ($phone = $address?->phone ?? $order->customer['phone'] ?? null)
                        <a dir="ltr" href="tel:{{ $phone }}">{{ $phone }}</a>
                    @endif
                </span>
            @endif
        </div>
        @if ($address)
            <p class="k-glance__place">
                {{ implode('، ', array_filter([$address->contact_person_name ?? null, $address->address ?? null, ...array_column(AddressSnapshotLines::location($address), 'value'), AddressCountry::readable($address->country ?? null)])) }}
            </p>
        @endif
    </section>

    @if ($order->deliveryMan || $order['delivery_service_name'] || $order['order_note'])
        <dl class="k-glance__facts">
            @if ($order->deliveryMan)
                <div>
                    <dt>{{ translate('delivery_man') }}</dt>
                    <dd>{{ $order->deliveryMan['f_name'] . ' ' . $order->deliveryMan['l_name'] }} <a dir="ltr" href="tel:{{ $order->deliveryMan['phone'] }}">{{ $order->deliveryMan['phone'] }}</a></dd>
                </div>
            @elseif ($order['delivery_service_name'])
                <div>
                    <dt>{{ translate('delivery_service_name') }}</dt>
                    <dd>{{ $order['delivery_service_name'] }} <span class="k-num" dir="ltr">{{ $order['third_party_delivery_tracking_id'] }}</span></dd>
                </div>
            @endif
            @if ($order['order_note'])
                <div>
                    <dt>{{ translate('order_note') }}</dt>
                    <dd>{{ $order['order_note'] }}</dd>
                </div>
            @endif
        </dl>
    @endif

    <a class="k-glance__more" href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}" target="_blank" rel="noopener">
        <x-k.icon name="download" :size="16" /> {{ translate('invoice') }}
    </a>
</div>
