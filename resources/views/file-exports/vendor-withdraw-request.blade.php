@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('store_Name') => ($data['vendor'] ?? null)?->shop?->name,
            translate('total_Withdraw_Request') => count($data['withdraw_request']),
            ...$data['filter'] === 'all' ? [
                translate('total_Pending') => $data['pending'],
                translate('total_Approved') => $data['approved'],
                translate('total_Denied') => $data['denied'],
            ] : [],
        ],
        translate('filter_Criteria') => [
            translate('status') => SheetFacts::chosen(choice: $data['filter'] ?? null),
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate(($data['data-from'] ?? null) == 'admin' ? 'vendor_Withdraw_Request' : 'withdraw_requests')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}    </td>
        <td> {{translate('amount')}}</td>
        @if(isset($data['data-from']) && $data['data-from'] == 'admin')
        <td> {{translate('name')}}</td>
        @endif
        <td> {{translate('request_time')}}</td>
        <td> {{translate('status')}}</td>
    </tr>
    @foreach ($data['withdraw_request'] as $key=>$item)
        <tr>
            <td> {{++$key}}    </td>
            <td> {{$data['requestMoney'][$item['id']]->written(amount: $item['amount'] ?? 0)}} </td>
            @if(isset($data['data-from']) && $data['data-from'] == 'admin')
            <td>{{ ucwords(($item?->seller?->f_name ?? translate('not_found')) . ' ' . $item?->seller?->l_name) }}</td>
            @endif
            <td> {{ date_format( $item->created_at, 'd M ,Y, h:i:s A') }} </td>
            <td> {{translate($item->approved==0 ? 'pending' : ($item->approved==1 ? 'approved' : 'denied'))}}</td>
        </tr>
    @endforeach
    </thead>
</table>
