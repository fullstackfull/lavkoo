@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('from') => SheetFacts::day(date: $data['startDate'] ?? null),
            translate('to') => SheetFacts::day(date: $data['endDate'] ?? null),
        ],
        translate('Total_Tax_Amount') => SheetFacts::amounts(written: $data['reportMoney']->printed(figures: $data['totalTaxAmount'])),
        translate($data['taxSource'] == 'admin_commission' ? 'Total_Commission' : 'total_Delivery_Charge') => SheetFacts::amounts(written: $data['reportMoney']->printed(figures: $data['totalAmount'])),
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('Tax_Details_Report') . ' – ' . translate($data['taxSource'])" :facts="$facts"/>
    <tr>
        <th>{{ translate('SL') }}</th>
        <th>{{ translate('Order_ID') }}</th>
        <th>{{ translate('transaction_ID') }}</th>
        @if($data['taxSource'] == 'admin_commission')
            <th>{{ translate('Commission') }}</th>
        @else
            <th>{{ translate('Delivery_Charge') }}</th>
        @endif
        <th>{{ translate('Tax_Amount') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($data['transactions'] as $key => $transaction)
        @php($record = $data['reportMoney']->recordOf(transaction: $transaction))
        @php($base = $transaction[$data['taxSource'] == 'admin_commission' ? 'admin_commission' : 'delivery_charge'])
        <tr>
            <td>{{ $key + 1 }}</td>
            <td>{{ '#'.$transaction['order_id'] }}</td>
            <td>{{ Str::upper($transaction['transaction_id']) }}</td>
            <td>{{ orderMoney(order: $record, amount: $base) }}</td>
            <td>
                {{ translate('Total_Tax') }} ({{ $data['taxRates']->sum('tax_rate') }}%): {{ orderMoney(order: $record, amount: ($base * $data['taxRates']->sum('tax_rate')) / 100) }}
                @foreach($data['taxRates'] as $taxRate)
                    <br>
                    {{ $taxRate['name'] }} ({{ $taxRate['tax_rate'] }}%): {{ $data['taxLines'][$transaction['id']][$taxRate['id']] }}
                @endforeach
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
