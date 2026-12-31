{{-- What goes into the parcels: whose order, what to put in and how many, and what the courier collects. No price of any line stands here, because the paper travels with the goods. --}}
@use('App\Services\Address\AddressCountry')
@use('App\Services\Address\AddressSnapshotLines')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ isReadFromTheRight() ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <title>{{ translate('packing_slips') }}</title>
    <style>
        body { font-family: tajawal, sans-serif; font-size: 10pt; color: #000; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 1.4mm 0; vertical-align: top; font-weight: normal; }
        .end { text-align: {{ isReadFromTheRight() ? 'left' : 'right' }}; }
        .middle { text-align: center; }
        .quiet { font-size: 8.5pt; color: #444; }
        .strong { font-weight: bold; font-size: 12pt; }
        .goods td, .goods th { border-bottom: 0.2mm solid #999; padding: 2mm 0; }
        .goods th { font-size: 8.5pt; color: #444; }
        .box { width: 4.5mm; height: 4.5mm; border: 0.3mm solid #000; }
        .many { font-weight: bold; font-size: 13pt; }
        .collect { border: 0.6mm solid #000; padding: 2.5mm; text-align: center; font-size: 12pt; font-weight: bold; }
    </style>
</head>
<body>
@foreach ($orders as $order)
    @php
        $address = $order->shippingAddressSnapshot() ?? $order->shippingAddress?->toArray() ?? [];
        $shop = $order->seller_is === 'admin' ? getInHouseShopConfig() : $order->seller?->shop;
        $start = isReadFromTheRight() ? 'right' : 'left';
        $isCollected = $order->payment_method === 'cash_on_delivery' && $order->payment_status !== 'paid';
    @endphp
    @if (!$loop->first)
        <pagebreak resetpagenum="1"/>
    @endif
    <table>
        <tr>
            <td width="58%">
                <div class="quiet">{{ translate('packing_slip') }}</div>
                <div class="strong">{{ translate('order') }} <bdo dir="ltr">#{{ $order->id }}</bdo></div>
                <div class="quiet">{{ dateForItsReaders($order->created_at, 'j F Y') }}</div>
                <div>{{ $shop?->name }}</div>
            </td>
            <td class="end"><barcode code="{{ $order->id }}" type="C128A" size="1.1" height="1"/></td>
        </tr>
    </table>
    <table>
        <tr>
            <td>
                <div class="quiet">{{ translate('to') }}</div>
                <div class="strong">{{ $address['contact_person_name'] ?? trim($order->customer?->f_name . ' ' . $order->customer?->l_name) }}</div>
                <div>{{ $address['address'] ?? '' }}</div>
                <div class="quiet">{{ collect(AddressSnapshotLines::location($address))->map(static fn (array $line): string => translate($line['label']) . ': ' . $line['value'])->push(AddressCountry::readable(country: $address['country'] ?? null))->filter()->implode(' / ') }}</div>
                <div><bdo dir="ltr">{{ $address['phone'] ?? '' }}</bdo></div>
            </td>
        </tr>
    </table>
    <table class="goods">
        <thead>
            <tr>
                <th width="8%"></th>
                <th align="{{ $start }}">{{ translate('products') }}</th>
                <th width="16%" class="middle">{{ translate('quantity') }}</th>
            </tr>
        </thead>
        <tbody>
        @php($batches = \App\Services\Marketplace\Batches\OrdersOfABatch::inAnOrder(orderId: $order->id))
        @foreach ($order->details as $line)
            @php($sold = $line->productAllStatus ?? json_decode($line->product_details))
            <tr>
                <td><table class="box"><tr><td></td></tr></table></td>
                <td>
                    <b>{{ $sold?->name }}</b>
                    @if ($line->variant)<div>{{ $line->variant }}</div>@endif
                    @foreach ($batches[$line->product_id] ?? [] as $part)
                        @continue(!in_array($part['variant'], ['', (string) $line->variant], true))
                        <div>{{ translate('batch') }}: {{ $part['number'] ?? '—' }}@if ($part['expiry']) · {{ $part['expiry'] }}@endif · {{ $part['units'] }}</div>
                    @endforeach
                    @if ($sold?->code ?? null)<div class="quiet"><bdo dir="ltr">{{ $sold->code }}</bdo></div>@endif
                </td>
                <td class="middle many">{{ $line->qty }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @if ($order->order_note)
        <table><tr><td><div class="quiet">{{ translate('order_note') }}</div>{{ $order->order_note }}</td></tr></table>
    @endif
    <table>
        <tr>
            <td class="collect">
                @if ($isCollected)
                    {{ translate('cash_to_collect') }}: <bdo dir="ltr">{{ orderMoney(order: $order, amount: $order->order_amount) }}</bdo>
                @else
                    {{ $order->payment_status === 'paid' ? translate('paid_nothing_to_collect') : translate('unpaid') }}
                @endif
            </td>
        </tr>
    </table>
    <div class="quiet middle">{{ translate('all_pieces') }}: {{ $order->details->sum('qty') }}</div>
@endforeach
</body>
</html>
