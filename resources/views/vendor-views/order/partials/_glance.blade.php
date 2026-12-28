{{-- An order of the shop read beside its list: what is packed, for whom, and what the shop has of it. Expects what App\Services\Orders\OrderAtAGlance::of() answers, `next` (NextStepOfAParcel) and `earning` (SellerOrderBreakdownService). --}}
@php
    use App\Services\Address\AddressSnapshotLines;
    use Illuminate\Support\Facades\Session;

    $isPaid = $order['payment_status'] === 'paid';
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
        array_filter(array_column(AddressSnapshotLines::location($address), 'value')),
    ]) : [];
@endphp
<div class="k-glance k-glance--shop">
    <header class="k-glance__lead">
        <p class="k-glance__when">{{ dateForItsReaders($order['created_at'], 'l j F Y, g:i A') }}</p>
        <div class="k-glance__tags">
            @if ($order->order_type === 'POS')<x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>@endif
            @if ($order->edited_status == 1)<x-k.badge tone="info" :dot="false">{{ translate('Edited') }}</x-k.badge>@endif
        </div>
    </header>

    <x-k.stages :status="$order['order_status']" :moments="$moments" />

    @if ($order['order_note'])
        <q class="k-glance__note" dir="auto">{{ $order['order_note'] }}</q>
    @endif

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

    @if ($next)
        <button type="button" class="k-btn k-btn--primary k-glance__next" value="{{ $order['id'] }}" data-k-move="{{ $next['status'] }}" data-k-sure="{{ translate('press_again_to_confirm') }}">
            <span>{{ $next['words'] }}</span>
            <svg class="k-glance__done" viewBox="0 0 24 24" aria-hidden="true"><path pathLength="1" d="m5 13 4 4 10-10"/></svg>
        </button>
    @endif

    <section class="k-glance__part">
        <h3 class="k-glance__title visually-hidden">{{ translate('customer') }}</h3>
        <div class="k-glance__who">
            @if ($buyer === null)
                <x-k.badge tone="danger">{{ translate('invalid_customer_data') }}</x-k.badge>
            @else
                <span>
                    <strong dir="auto">{{ $buyer }}</strong>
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

    @if ($order->deliveryMan || $order['delivery_service_name'])
        <dl class="k-glance__facts">
            @if ($order->deliveryMan)
                <div>
                    <dt>{{ translate('delivery_man') }}</dt>
                    <dd>{{ $order->deliveryMan['f_name'] . ' ' . $order->deliveryMan['l_name'] }} <a dir="ltr" href="tel:{{ $order->deliveryMan['phone'] }}">{{ $order->deliveryMan['phone'] }}</a></dd>
                </div>
            @else
                <div>
                    <dt>{{ translate('delivery_service_name') }}</dt>
                    <dd>{{ $order['delivery_service_name'] }} <span class="k-num" dir="ltr">{{ $order['third_party_delivery_tracking_id'] }}</span></dd>
                </div>
            @endif
        </dl>
    @endif

    <section class="k-glance__sum">
        <div class="k-glance__total">
            <span>
                <b>{{ translate('total') }}</b>
                <span class="k-pay{{ $isPaid ? ' is-paid' : '' }}"><i aria-hidden="true"></i><span>{{ translate($isPaid ? 'paid' : 'unpaid') }}</span> <small>{{ translateIfKnown(str_replace('_', ' ', $order['payment_method'])) }}</small></span>
            </span>
            <strong class="k-glance__figure k-num" data-k-figure>{{ orderMoney(order: $order, amount: $summary['totalAmount']) }}</strong>
        </div>
        @if (!is_null($earning['seller_receives'] ?? null))
            <p class="k-glance__yours"><span>{{ translate('You_receive') }}</span> <b class="k-num">{{ orderMoney(order: $order, amount: $earning['seller_receives']) }}</b></p>
        @endif
    </section>

    <footer class="k-glance__papers">
        <a class="k-btn k-btn--secondary" href="{{ route('vendor.orders.generate-invoice', [$order['id']]) }}" target="_blank" rel="noopener">
            <x-k.icon name="print" :size="17" /> {{ translate('invoice') }}
        </a>
    </footer>
</div>
