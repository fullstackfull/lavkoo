@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('from') => SheetFacts::day(date: $data['startDate'] ?? null),
            translate('to') => SheetFacts::day(date: $data['endDate'] ?? null),
            translate('total_orders') => $data['totalOrders'] ?? null,
            translate('total_order_amount') => isset($data['totalOrderAmount']) ? $data['reportMoney']->printed(figures: $data['totalOrderAmount']) : null,
            translate('total_tax') => isset($data['totalTax']) ? $data['reportMoney']->printed(figures: $data['totalTax']) : null,
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('Vendor_Vat_Report')" :facts="$facts"/>
        <tr>
            <th>{{ translate('SL') }}</th>
            <th>{{ translate('Order_ID') }}</th>
            <th>{{ translate('Order_Date') }}</th>
            <th>{{ translate('Order_Amount') }}</th>
            <th>{{ translate('VAT_Type') }}</th>
            <th>{{ translate('VAT_Amount') }}</th>
        </tr>
    </thead>
    <tbody>
    @foreach($data['orderTransactions'] as $key => $orderTransaction)
        @php($record = $data['reportMoney']->recordOf(transaction: $orderTransaction))
        @php($taxes = $orderTransaction?->orderTaxes)
        <tr>
            <td>{{ $key + 1 }}</td>
            <td>{{ '#'.$orderTransaction['order_id'] }}</td>
            <td>{{ $orderTransaction?->order?->created_at?->format('d M, Y') ?? translate('N/A') }}</td>
            <td>{{ orderMoney(order: $record, amount: $orderTransaction['order_amount']) }}</td>
            <td>
                @if($orderTransaction?->order?->tax_model == 'include')
                    {{ translate('Tax_Included') }}
                @else
                    {{ translate($taxes?->first()?->tax_type ?? 'order_wise') }}
                @endif
            </td>
            <td>
                {{ translate('Total') }}: {{ orderMoney(order: $record, amount: count($taxes) > 0 ? $taxes->sum('tax_amount') : $orderTransaction?->order?->total_tax_amount) }}
                @foreach($taxes->groupBy('tax_on')->sortKeys() as $chargedOn => $taxesOfOne)
                    @foreach($taxesOfOne->groupBy('tax_name') as $taxName => $taxesOfOneName)
                        <br>
                        {{ $chargedOn == 'basic' ? translate('order_tax') : ucwords(translateIfKnown(str_replace('_', ' ', $chargedOn))) }}, {{ ucwords($taxName) }}: {{ $data['taxLines'][$orderTransaction['id']][$chargedOn . '|' . $taxName] }}
                    @endforeach
                @endforeach
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
