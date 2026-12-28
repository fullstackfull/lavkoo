@php
    $facts = [
        translate('filter_Criteria') => [
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('Tax_List')" :facts="$facts"/>
    <tr>
        <th>{{ translate('SL') }}</th>
        <th>{{ translate('tax_name') }}</th>
        <th>{{ translate('tax_rate') }}</th>
        <th>{{ translate('status') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach($data['data'] as $taxVat)
        <tr>
            <td>{{ $loop->iteration }}</td>
            <td>{{ $taxVat->name }}</td>
            <td>{{ $taxVat->tax_rate }} %</td>
            <td>{{ $taxVat->is_active == 1 ? translate('Active') : translate('Inactive') }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
