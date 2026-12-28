@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('from') => SheetFacts::day(date: $data['startDate'] ?? null),
            translate('to') => SheetFacts::day(date: $data['endDate'] ?? null),
            translate('total_orders') => $data['totalOrders'] ?? null,
            translate('search') => $data['search'] ?? null,
        ],
        ...isset($data['totalOrderAmount']) ? [translate('total_order_amount') => SheetFacts::amounts(written: $data['reportMoney']->printed(figures: $data['totalOrderAmount']))] : [],
        ...isset($data['totalTax']) ? [translate('total_tax') => SheetFacts::amounts(written: $data['reportMoney']->printed(figures: $data['totalTax']))] : [],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('Vendor_Vat_Report')" :facts="$facts"/>
    <tr>
        <td>{{ translate('SL') }}</td>
        <td>{{ translate('Vendor_Info') }}</td>
        <td>{{ translate('Total_Order') }}</td>
        <td>{{ translate('Total_Order_Amount') }}</td>
        <td>{{ translate('VAT_Amount') }}</td>
    </tr>
    @php($count = 1)
    @foreach($data['shopTaxList'] as $key => $shopTaxItem)
        @php($shopItem = $shopTaxItem->first()->shop ?? null)
        <tr>
            <td>{{ $count++ }}</td>
            <td>
                {{ $shopItem['name'] ?? translate('N/A') }}
                <br />
                @if(!empty($shopItem['contact']))
                    ({{ $shopItem['contact'] }})
                @endif
            </td>
            <td>{{ count($shopTaxItem) }}</td>
            <td>
                {{ $data['reportMoney']->printed(figures: $data['reportMoney']->totalOf(transactions: $shopTaxItem, column: 'order_amount')) }}
            </td>
            <td>
                {{ translate('Total') }}: {{ $data['reportMoney']->printed(figures: $data['reportMoney']->totalOf(transactions: $shopTaxItem, column: 'tax')) }}
                @foreach($shopTaxItem?->pluck('orderTaxes')->flatten()->groupBy('tax_on')->sortKeys() as $orderTaxItemKey => $orderTaxItem)
                    @if($orderTaxItemKey == 'basic')
                        @php($groupLabel = translate('order_tax'))
                    @else
                        @php($groupLabel = ucwords(translateIfKnown(str_replace('_', ' ', $orderTaxItemKey))))
                    @endif
                    @foreach($orderTaxItem->groupBy('tax_name') as $taxItemKey => $taxGroup)
                        <br>
                        {{ $groupLabel }} – {{ ucwords($taxItemKey) }}: {{ $data['reportMoney']->printed(figures: $data['reportMoney']->totalOfTaxes(orderTaxes: $taxGroup, transactions: $shopTaxItem)) }}
                    @endforeach
                @endforeach
            </td>
        </tr>
    @endforeach
    </thead>
</table>
