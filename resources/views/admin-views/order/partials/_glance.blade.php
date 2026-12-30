{{-- An order read beside its list. Expects what App\Services\Orders\OrderAtAGlance::of() answers, and `moves`: whether the list it stands beside can send the order to its next stage. --}}
@php
    use App\Services\Address\AddressCountry;
    use App\Services\Address\AddressSnapshotLines;
    use App\Services\Storefront\StorefrontChoice;
    use App\Utils\Helpers;
    use Illuminate\Support\Facades\Session;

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
    $phone = $address?->phone ?? $order->customer['phone'] ?? null;
    $comma = Session::get('direction') === 'rtl' ? '، ' : ', ';
    $receiver = trim($address?->contact_person_name ?? '');
    $place = $address ? array_filter([
        array_filter([$receiver === $buyer ? null : $receiver]),
        array_filter([$address->address ?? null]),
        array_filter([...array_column(AddressSnapshotLines::location($address), 'value'), AddressCountry::readable($address->country ?? null)]),
    ]) : [];
    [$next, $nextLabel] = $moves ? match ($order['order_status']) {
        'pending' => ['confirmed', translate('confirm_the_order')],
        'confirmed' => ['processing', translate('start_packing')],
        'processing' => ['out_for_delivery', translate('hand_to_the_courier')],
        'out_for_delivery' => ['delivered', translate('mark_as_delivered')],
        default => [null, null],
    } : [null, null];
@endphp
<div class="k-glance">
    <header class="k-glance__lead">
        <p class="k-glance__when">{{ dateForItsReaders($order['created_at'], 'l j F Y, g:i A') }}</p>
        <div class="k-glance__tags">
            @if ($order->order_type === 'POS')
                <x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>
            @endif
            @if ($order->edited_status == 1)
                <x-k.badge tone="info" :dot="false">{{ translate('Edited') }}</x-k.badge>
            @endif
            @if (StorefrontChoice::isTold(country: $order['storefront_country']))
                <x-k.badge :dot="false">{{ StorefrontChoice::nameOf(country: $order['storefront_country']) }}</x-k.badge>
            @endif
        </div>
    </header>

    <x-k.stages :status="$order['order_status']" :moments="$moments" />

    @if ($next)
        <button type="button" class="k-btn k-btn--primary k-glance__next" value="{{ $order['id'] }}" data-k-move="{{ $next }}" data-k-sure="{{ translate('press_again_to_confirm') }}">
            <span>{{ $nextLabel }}</span>
            <svg class="k-glance__done" viewBox="0 0 24 24" aria-hidden="true"><path pathLength="1" d="m5 13 4 4 10-10"/></svg>
        </button>
    @endif

    <section class="k-glance__part">
        <h3 class="k-glance__title visually-hidden">{{ translate('customer') }}</h3>
        <div class="k-glance__who">
            @if ($buyer === null)
                <x-k.badge tone="danger">{{ translate('Customer_not_found!') }}</x-k.badge>
            @else
                <span>
                    @if (!$order->is_guest && $order->customer && Helpers::module_permission_check('people'))
                        <a href="{{ route('admin.customer.view', ['user_id' => $order->customer['id']]) }}">{{ $buyer }}</a>
                    @else
                        <strong>{{ $buyer }}</strong>
                    @endif
                    @if ($phone)<bdi class="k-num" dir="ltr">{{ $phone }}</bdi>@endif
                </span>
                @if ($phone)
                    <a class="k-round" dir="ltr" href="tel:{{ $phone }}" aria-label="{{ translate('Phone') }} {{ $phone }}"><x-k.icon name="phone" :size="18" /></a>
                @endif
            @endif
        </div>
        @if ($place)
            <address class="k-glance__place">
                @foreach ($place as $line)
                    <span>@foreach ($line as $piece)<bdi>{{ $piece }}</bdi>{{ $loop->last ? '' : $comma }}@endforeach</span>
                @endforeach
            </address>
        @endif
    </section>

    <section class="k-glance__part">
        <h3 class="k-glance__title visually-hidden">{{ translate('items') }} <span class="k-num">{{ $summary['totalItemQuantity'] }}</span></h3>
        <ul class="k-glance__lines{{ count($lines) < 4 ? ' is-large' : '' }}">
            @foreach ($lines as $line)
                <li>
                    <img src="{{ getStorageImages(path: $line['image'], type: 'backend-product') }}" alt="" width="84" height="84" loading="lazy" data-k-lands>
                    <span class="k-glance__name">
                        {{ $line['name'] }}
                        @if ($line['variant'])<small>{{ $line['variant'] }}</small>@endif
                    </span>
                    <span class="k-glance__many k-num">× {{ $line['quantity'] }}</span>
                    <span class="k-glance__cost k-num">{{ orderMoney(order: $order, amount: $line['total']) }}</span>
                </li>
            @endforeach
        </ul>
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

    <section class="k-glance__sum">
        <dl class="k-glance__sums">
            @foreach ($sums as $label => $amount)
                <div>
                    <dt>{{ translate($label) }}</dt>
                    <dd class="k-num">{{ str_ends_with($label, '_discount') ? '- ' : '' }}{{ orderMoney(order: $order, amount: $amount) }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="k-glance__total">
            <span>
                <b>{{ translate('total') }}</b>
                <span class="k-pay{{ $isPaid ? ' is-paid' : '' }}"><i aria-hidden="true"></i><span>{{ translate($isPaid ? 'paid' : 'unpaid') }}</span> <small>{{ translate(str_replace('_', ' ', $order['payment_method'])) }}</small></span>
            </span>
            <strong class="k-glance__figure k-num" data-k-figure>{{ orderMoney(order: $order, amount: $summary['totalAmount']) }}</strong>
        </div>
    </section>

    <footer class="k-glance__papers">
        <a class="k-btn k-btn--secondary" href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}" target="_blank" rel="noopener">
            <x-k.icon name="print" :size="17" /> {{ translate('invoice') }}
        </a>
        @if ($moves && $order->edited_status == 1 && $order->edit_return_amount > 0)
            <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#returnDueAmountModal-{{ $order['id'] }}">
                <x-k.icon name="refresh" :size="17" /> {{ translate('Return_Amount') }}
            </button>
        @endif
    </footer>
</div>
