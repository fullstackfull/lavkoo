{{-- Out of a hundred that was sold: a field of a hundred stones, and lit in it the ones that are tax. One field for each currency, and under it what the tax is made of. --}}
<section class="k-hundred">
    @foreach ($totalOrderAmount as $place => $figure)
        @php
            $tax = $totalTax[$place] ?? ['amount' => 0] + $figure;
            $part = $figure['amount'] > 0 ? min(100, max(0, $tax['amount'] / $figure['amount'] * 100)) : 0;
        @endphp
        <div class="k-hundred__one">
            <div class="k-hundred__stones" style="--k-part: {{ round($part, 2) }}" role="img" aria-label="{{ translate('tax_out_of_a_hundred') }}: {{ round($part, 1) }}">
                @for ($stone = 0; $stone < 100; $stone++)<i style="--k-lit: {{ round(min(1, max(0, $part - $stone)), 2) }}"></i>@endfor
            </div>
            <dl>
                <div><dt>{{ translate('Total_Order_Amount') }}</dt><dd>{{ orderMoney(order: $figure, amount: $figure['amount']) }}</dd></div>
                <div class="is-tax"><dt>{{ translate('Total_VAT_Amount') }}</dt><dd>{{ orderMoney(order: $tax, amount: $tax['amount']) }}</dd></div>
                <div><dt>{{ translate('tax_out_of_a_hundred') }}</dt><dd class="k-num">{{ round($part, 1) }}</dd></div>
            </dl>
        </div>
    @endforeach
    <div class="k-hundred__made">
        <p>{{ translate('Total_Orders') }}: <b class="k-num">{{ number_format($totalOrders) }}</b></p>
        @foreach ($typeWiseTaxesList as $chargedOn => $taxes)
            <h2>{{ $chargedOn === 'Order Tax' ? translate('order_tax') : translateIfKnown($chargedOn) }}</h2>
            <dl>@foreach ($taxes as $tax)<div><dt>{{ ucwords($tax['name']) }} ({{ percentInFigures(figure: $tax['tax_rate']) }})</dt><dd>{{ $reportMoney->printed(figures: $tax['total_amount']) }}</dd></div>@endforeach</dl>
        @endforeach
    </div>
</section>
