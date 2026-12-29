@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('total__Request') => count($data['withdraw_request']),
            translate('pending_Request') => $data['pending_request'],
            translate('approved_Request') => $data['approved_request'],
            translate('denied_Request') => $data['denied_request'],
        ],
        translate('filter_Criteria') => [
            translate('status') => SheetFacts::chosen(choice: $data['filter'] ?? null),
            translate('search') => $data['searchValue'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('delivery_Man_Withdraw_Request_List')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}    </td>
        <td> {{translate('first_Name')}}</td>
        <td> {{translate('last_Name')}}</td>
        <td> {{translate('request_time')}}</td>
        <td> {{translate('amount')}}</td>
        <td> {{translate('status')}}</td>
    </tr>
    @foreach ($data['withdraw_request'] as $key=>$item)
        <tr>
            <td> {{++$key}}  </td>
            <td> {{ ucwords($item?->deliveryMan?->f_name ?? translate('not_found')) }}</td>
            <td> {{ ucwords($item?->deliveryMan?->l_name ?? translate('not_found')) }}</td>
            <td> {{ date_format( $item->created_at, 'd M ,Y, h:i:s A') }} </td>
            <td> {{ riderMoney(currencyCode: $item['currency_code'], amount: $item['amount'] ?? 0) }} </td>
            <td> {{translate($item->approved==0 ? 'pending' : ($item->approved==1 ? 'approved' : 'denied'))}}</td>
        </tr>
    @endforeach
    </thead>
</table>
