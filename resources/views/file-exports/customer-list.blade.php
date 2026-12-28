@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('Total_Customer') => count($data['customers']),
        ],
        translate('filter_Criteria') => [
            translate('status') => translate(match ($data['status']) {
                '1' => 'active',
                '0' => 'inactive',
                default => 'all',
            }),
            translate('sort_by') => empty($data['sortBy']) ? null : translate(match ($data['sortBy']) {
                'order_amount' => 'Sort_By_Order_Amount',
                'asc' => 'Sort_By_Oldest',
                default => 'Sort_By_Newest',
            }),
            translate('Choose_First') => $data['chooseFirst'] ?? null,
            translate('search') => $data['searchValue'] ?? null,
            translate('order_start_date') => SheetFacts::day(date: $data['orderStartDate'] ?? null),
            translate('order_end_date') => SheetFacts::day(date: $data['orderEndDate'] ?? null),
            translate('joining_start_date') => SheetFacts::day(date: $data['joiningStartDate'] ?? null),
            translate('joining_end_date') => SheetFacts::day(date: $data['joiningEndDate'] ?? null),
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('customer_List')" :facts="$facts"/>
    <tr>
        <td>{{ translate('SL') }}</td>
        <td>{{ translate('customer_Image') }}</td>
        <td>{{ translate('Name') }}</td>
        <td>{{ translate('phone') }}</td>
        <td>{{ translate('email') }}</td>
        <td>{{ translate('date_of_Joining') }}</td>
        <td>{{ translate('total_Order') }}</td>
        <td>{{ translate('status') }}</td>
    </tr>
    @foreach ($data['customers'] as $key=>$item)
        <tr>
            <td> {{++$key}}    </td>
            <td></td>
            <td>{{ ucwords(($item->f_name?? translate('not_found')).' '.$item->l_name) }}</td>
            <td>{{ (string)$item?->phone ?? translate('not_found') }}</td>
            <td>{{ $item->email }}</td>
            <td>{{ date('d M, Y ',strtotime($item->created_at)) }}</td>
            <td>{{ $item->orders->count() ?? 0 }}</td>
            <td>{{ translate($item->is_active == 1 ? 'active' : 'inactive') }}</td>
        </tr>
    @endforeach
    </thead>
</table>
