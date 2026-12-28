@extends('layouts.seller.app')

@section('title', translate('order') . ' ' . $order->id)

@php
    use App\Utils\OrderManager;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    $isCod = ($order->payment_method ?? '') === 'cash_on_delivery';
    $currency = $breakdown === null ? orderCurrencyCode($order) : (string) $breakdown['currency'];
    $isCancelled = in_array($order->order_status, ['canceled', 'failed'], true);
    $sums = OrderManager::getOrderTotalPriceSummary(order: $order);
    $money = static fn (string|int|float|null $amount): string => orderMoney(order: $order, amount: $amount);
    $takenOff = array_filter(['item_discount' => $sums['itemDiscount'], 'extra_discount' => $sums['extraDiscount'], 'coupon_Discount' => $sums['couponDiscount'], 'referral_discount' => $sums['referAndEarnDiscount']]);
    $manageUrl = url('vendor/orders/details/' . $order->id);

    /* The system's own steps are told as such, so that nobody takes them for something the shop did. */
    $automatic = ['auto_resolved', 'reservation_released', 'webhook', 'sla_entered_risk', 'sla_breached'];
    $icons = [
        'order_placed' => 'receipt', 'status_pending' => 'receipt', 'status_confirmed' => 'check', 'status_processing' => 'catalog', 'status_out_for_delivery' => 'truck', 'status_delivered' => 'home',
        'status_returned' => 'undo', 'status_failed' => 'alert', 'status_canceled' => 'close', 'delivery_man_assigned' => 'user', 'expected_delivery_date_changed' => 'calendar',
        'fulfillment_picked' => 'package', 'fulfillment_packed' => 'catalog', 'fulfillment_shipped' => 'truck', 'order_edited' => 'edit', 'refund_requested' => 'undo',
    ];
    /* A line outlives the product it sold: the name is the one it was bought by. */
    $nameOf = static fn ($line): string => $line->product?->getRawOriginal('name') ?: (json_decode((string) $line->product_details)?->name ?? '#' . $line->product_id);
    $isCounted = $breakdown !== null && $breakdown['seller_receives'] !== null;
    $fromThePlatform = $isCounted ? (float) $breakdown['seller_receives'] - (float) $breakdown['commissionable_amount'] + (float) $breakdown['commission_amount'] : 0;
    $moments = array_reverse($timeline['events'] ?? []);
    /* When the order came to each place of its road, as far as somebody wrote it down. */
    $reached = collect($timeline['events'] ?? [])->filter(static fn (array $event): bool => str_starts_with($event['key'], 'status_'))->mapWithKeys(static fn (array $event): array => [substr($event['key'], 7) => $event['at']])->all() + ['pending' => $order->created_at];
@endphp

@section('content')
    <x-k.area name="orders" />
    <x-k.area name="shop-day" />
    <div class="k-one">
        <x-k.page-header :title="translate('order') . ' ' . $order->id" :back="route('seller.orders.index')" :backLabel="translate('nav_all_orders')"
                         :subtitle="translate('placed') . ' ' . dateForItsReaders($order->created_at, 'l j F, g:i A')">
            <x-slot:actions>
                @if ($isCancelled)
                    @include('vendor-views.order.partials._state', ['status' => $order->order_status])
                @else
                    <a class="k-btn k-btn--secondary" href="{{ url('vendor/orders/generate-invoice/' . $order->id) }}"><x-k.icon name="print" :size="16" /> {{ translate('print_invoice') }}</a>
                    @if (!$sla['deadline'])<a class="k-btn k-btn--primary" href="{{ $manageUrl }}">{{ translate('manage_order') }}</a>@endif
                @endif
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-one__promise" aria-label="{{ translate('where_the_order_stands') }}">
            <x-k.scene :name="$isCancelled ? 'parcel_open' : ($order->order_status === 'delivered' ? 'door' : ($sla['deadline'] ? 'hourglass' : 'van'))" :height="112" />
            <div class="k-one__said">
                <h2>{{ translate($sla['deadline'] ? 'it_has_to_leave_the_shop' : 'where_the_order_stands') }}</h2>
                @if ($sla['deadline'])
                    @include('seller-views.partials._due', ['at' => $sla['deadline']])
                @else
                    <b>{{ translate(['processing' => 'packaging', 'failed' => 'failed_to_deliver'][$order->order_status] ?? str_replace('_', ' ', $order->order_status)) }}</b>
                @endif
                @if ($sla['deadline'])<p>@include('vendor-views.order.partials._state', ['status' => $order->order_status])</p>@elseif ($order->expected_delivery_date)<p>{{ translate('promised_delivery') }} {{ dateForItsReaders($order->expected_delivery_date, 'l j F') }}</p>@endif
            </div>
            @if ($sla['deadline'])<a class="k-btn k-btn--primary" href="{{ $manageUrl }}">{{ translate('manage_order') }}</a>@endif
            <x-k.stages :status="$order->order_status" :moments="$reached" />
        </section>

        <div class="k-one__file">
            <div class="k-one__left">
                <section>
                    <h2>{{ translate('what_is_in_the_parcel') }}</h2>
                    <ul class="k-one__goods">
                        @foreach ($order->orderDetails as $line)
                            <li>
                                <img src="{{ getStorageImages(path: $pictures[$line->product_id] ?? null, type: 'backend-product') }}" alt="" width="74" height="88" loading="lazy">
                                <span>
                                    <b dir="auto">{{ $nameOf($line) }}</b>
                                    @if ($line->variant)<small dir="auto">{{ $line->variant }}</small>@endif
                                    @if ($line->product?->code)<small>{{ translate('SKU') }} <bdi class="k-num" dir="ltr">{{ $line->product->code }}</bdi></small>@endif
                                    <span class="k-num is-many" dir="ltr">× {{ (int) $line->qty }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section>
                    <h2>{{ translate('to_whom_and_how') }}</h2>
                    <div class="k-pane k-one__way">
                        <x-k.facts>
                            <div><dt>{{ translate('customer') }}</dt><dd dir="auto">{{ !$order->is_guest && $order->customer ? trim($order->customer->f_name . ' ' . $order->customer->l_name) : translate('walk_in_customer') }}</dd></div>
                            @if ($order->shippingAddress)
                                @if ($city = $order->deliveryCity())<div><dt>{{ translate('city') }}</dt><dd dir="auto">{{ $city }}</dd></div>@endif
                                {{-- Hidden on purpose; the courier gets the whole number when the parcel is handed over. --}}
                                <div><dt>{{ translate('phone') }}</dt><dd><bdi class="k-num" dir="ltr">{{ Str::mask((string) ($order->shippingAddress->phone ?? ''), '•', 5, 5) }}</bdi></dd></div>
                            @endif
                            <div><dt>{{ translate('who_brings_it') }}</dt><dd dir="auto">{{ $order->deliveryMan ? trim($order->deliveryMan->f_name . ' ' . $order->deliveryMan->l_name) : ($order->order_type === 'POS' ? translate('taken_along_in_the_shop') : ($order->shipping_type ? translate($order->shipping_type) : translate('nobody_yet'))) }}</dd></div>
                            @if ($order->expected_delivery_date)<div><dt>{{ translate('promised_delivery') }}</dt><dd>{{ dateForItsReaders(Carbon::parse($order->expected_delivery_date), 'j M') }}</dd></div>@endif
                        </x-k.facts>
                        <p class="k-one__quiet">{{ translate('disclaimer_customer_contact') }}</p>
                    </div>
                </section>

                <section class="k-order__story">
                    <h2>{{ translate('what_happened') }}</h2>
                    @if ($moments === [])
                        <p class="k-one__quiet">{{ translate('every_status_change_appears_here_with_who_made_it') }}</p>
                    @else
                        <x-k.story>
                            @foreach ($moments as $event)
                                @php $by = in_array($event['key'], $automatic, true) || ($event['actor'] ?? null) === 'system' ? 'system' : ($event['actor'] ?? null); @endphp
                                <x-k.moment :name="translate($event['key'])" :icon="$icons[$event['key']] ?? 'info'" :state="in_array($event['key'], ['status_canceled', 'status_failed', 'status_returned'], true) ? 'bad' : ($loop->first ? 'now' : null)"
                                            :when="dateForItsReaders(Carbon::parse($event['at']), 'j F, g:i A') . ($by ? ' (' . translate($by) . ')' : '')">
                                    @if ($event['note'])<q dir="auto">{{ $event['note'] }}</q>@endif
                                </x-k.moment>
                            @endforeach
                        </x-k.story>
                    @endif
                </section>
            </div>

            <section class="k-order__receipt k-packs__receipt" aria-labelledby="k-receipt-title">
                <header>
                    <h2 id="k-receipt-title">{{ translate('receipt_of_the_order') }}</h2>
                    <span @class(['k-order__stamp', 'is-paid' => $order->payment_status === 'paid'])>{{ translate($order->payment_status === 'paid' ? 'Paid' : 'Unpaid') }}</span>
                </header>
                <ul class="k-packs__lines">
                    @foreach ($order->orderDetails as $line)
                        <li>
                            <span><bdi>{{ $nameOf($line) }}</bdi>
                                <small><span class="k-num" dir="ltr">{{ (int) $line->qty }} × {{ $money($line->price) }}</span></small></span>
                            <b class="k-num">{{ $money((float) $line->price * (int) $line->qty) }}</b>
                        </li>
                    @endforeach
                </ul>
                <table class="k-order__sums">
                    <tbody>
                    @foreach ($takenOff as $name => $amount)<tr><td>{{ translate($name) }}</td><td><bdi dir="ltr">- {{ $money($amount) }}</bdi></td></tr>@endforeach
                    @if ($sums['totalTaxAmount'] > 0)<tr><td>{{ translate('vat') }}/{{ translate('tax') }}</td><td>{{ $money($sums['totalTaxAmount']) }}</td></tr>@endif
                    <tr><td>{{ translate('shipping_fee') }}</td><td>{{ $money($sums['shippingTotal']) }}</td></tr>
                    </tbody>
                    <tbody class="k-order__total">
                    <tr><td>{{ translate($isCod && $order->payment_status !== 'paid' ? 'the_customer_pays_at_the_door' : 'total') }} @if ($sums['tax_model'] == 'include')<small>{{ translate('Tax_:_Inc.') }}</small>@endif</td><td>{{ $money($sums['totalAmount']) }}</td></tr>
                    </tbody>
                </table>

                {{-- What the shop earns is told to whoever may see its money; others see the total and no empty place. --}}
                @if ($canSeeEarnings && $breakdown !== null)
                    <div class="k-earns">
                        <h3>{{ translate('your_earnings') }}</h3>
                        @if ($isCounted)
                        <table class="k-order__sums">
                            <tbody>
                            <tr><td>{{ translate('goods_of_the_shop') }}</td><td>{{ amountWithCode(currencyCode: $currency, amount: $breakdown['commissionable_amount']) }}</td></tr>
                            <tr><td>{{ translate('commission') }}</td><td><bdi dir="ltr">- {{ amountWithCode(currencyCode: $currency, amount: $breakdown['commission_amount']) }}</bdi></td></tr>
                            @if ($fromThePlatform >= 0.01)<tr><td>{{ translate('the_platform_pays_for_discounts') }}</td><td>{{ amountWithCode(currencyCode: $currency, amount: $fromThePlatform) }}</td></tr>@endif
                            </tbody>
                            <tbody class="k-order__total"><tr><td>{{ translate('net_to_balance') }}</td><td>{{ amountWithCode(currencyCode: $currency, amount: $breakdown['seller_receives']) }}</td></tr></tbody>
                        </table>
                            @if ((float) $breakdown['reversed_amount'] > 0)<p class="k-one__quiet">{{ translate('the_platform_gave_back_of_its_commission') }}: <b class="k-num">{{ amountWithCode(currencyCode: $currency, amount: $breakdown['reversed_amount']) }}</b></p>@endif
                        @endif
                        <p class="k-one__quiet">{{ translate($breakdown['is_settled'] ? 'it_is_in_your_account' : ($isCounted ? 'not_in_your_account_yet_this_is_what_it_will_be' : 'counted_when_the_order_has_arrived')) }}</p>
                    </div>
                @endif
            </section>
        </div>
    </div>
@endsection
