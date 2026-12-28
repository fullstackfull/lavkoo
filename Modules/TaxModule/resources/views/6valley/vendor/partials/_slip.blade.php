{{-- The slip of one order: what it came to, and each tax in it by what it was charged on. --}}
@php
    $record = $reportMoney->recordOf(transaction: $orderTransaction);
    $order = $orderTransaction->order;
    $taxes = $orderTransaction->orderTaxes;
@endphp
<div class="offcanvas-sidebar k-asks" id="vatDetailsOffcanvas-{{ $orderTransaction['id'] }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content" role="dialog" aria-modal="true" aria-label="{{ translate('Order_ID') }} {{ $orderTransaction['order_id'] }}">
        <div class="offcanvas-header">
            <h3>{{ translate('Order_ID') }} <span class="k-num">#{{ $orderTransaction['order_id'] }}</span></h3>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" /></button>
        </div>
        <div class="offcanvas-body">
            <div class="k-tax-slip">
                <dl class="k-tax-slip__facts">
                    @if ($order)
                        <div><dt>{{ translate('Date') }}</dt><dd>{{ dateForItsReaders($order->created_at, 'j F Y H:i') }}</dd></div>
                        <div><dt>{{ translate('status') }}</dt><dd>{{ translate($order->order_status) }}</dd></div>
                        <div><dt>{{ translate('Payment_Status') }}</dt><dd>{{ translate($order->payment_status) }}</dd></div>
                    @endif
                    <div class="is-sum"><dt>{{ translate('Order_Amount') }}</dt><dd>{{ orderMoney(order: $record, amount: $orderTransaction['order_amount']) }}</dd></div>
                </dl>
                @foreach ($taxes->groupBy('tax_on')->sortKeys() as $chargedOn => $ofIt)
                    <h4>{{ $chargedOn == 'basic' ? translate('order_tax') : ucwords(translateIfKnown(str_replace('_', ' ', $chargedOn))) }}</h4>
                    <dl>@foreach ($ofIt->groupBy('tax_name') as $name => $same)<div><dt>{{ ucwords($name) }}</dt><dd>{{ $taxLines[$orderTransaction['id']][$chargedOn . '|' . $name] }}</dd></div>@endforeach</dl>
                @endforeach
                <dl class="k-tax-slip__foot"><div><dt>{{ translate('Total_VAT_Amount') }}</dt><dd>{{ orderMoney(order: $record, amount: count($taxes) > 0 ? $taxes->sum('tax_amount') : $order?->total_tax_amount) }}</dd></div></dl>
            </div>
        </div>
    </div>
</div>
