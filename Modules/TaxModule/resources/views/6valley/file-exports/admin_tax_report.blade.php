@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('from') => SheetFacts::day(date: $data['from'] ?? null),
            translate('to') => SheetFacts::day(date: $data['to'] ?? null),
        ],
        translate('Total_Tax_Amount') => SheetFacts::amounts(written: $data['reportMoney']->printed(figures: $data['total_tax_amount'])),
        translate('total_amount') => SheetFacts::amounts(written: $data['reportMoney']->printed(figures: $data['total_amount'])),
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('Admin_Tax_Report')" :facts="$facts"/>
    <tr>
        <th>{{ translate('SL') }}</th>
        <th>{{ translate('Income_Source') }}</th>
        <th>{{ translate('Total_Income') }}</th>
        <th>{{ translate('Total_Tax') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($data['taxData'] as $reportItem)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ ucwords(translate($reportItem['type'])) }}</td>
            <td>{{ $data['reportMoney']->printed(figures: $reportItem['amount']) }}</td>
            <td>
                {{ translate('Total') }} ({{ $reportItem['total_tax_percentage'] }}%): {{ $data['reportMoney']->printed(figures: $reportItem['total_tax_amount']) }}
                @foreach ($reportItem['taxes'] as $taxItems)
                    <br>
                    {{ $taxItems['name'] }} ({{ $taxItems['tax_rate'] }}%): {{ $data['reportMoney']->printed(figures: $taxItems['applicable_amount']) }}
                @endforeach
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
