@php
    $facts = [
        translate('Summary') => [
            translate('total_Vendor') => count($data['vendors']),
            translate('active_vendors') => $data['active'],
            translate('inactive_vendors') => $data['inactive'],
        ],
        translate('filter_Criteria') => [
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('vendor_List')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}</td>
                <td> {{translate('store_Logo')}}</td>
                <td> {{translate('store_Name')}}</td>
                <td> {{translate('vendor_name')}}</td>
                <td> {{translate('phone')}}	</td>
                <td> {{translate('email')}}	</td>
                <td> {{translate('joined_At')}}	</td>
                <td> {{translate('total_Products')}}	</td>
                <td> {{translate('total_Order')}} </td>
                <td> {{translate('status')}}</td>
            </tr>
            @foreach ($data['vendors'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td></td>
                    <td> {{ucwords($item?->shop?->name ?? '')}}</td>
                    <td> {{ucwords($item->f_name.' '.$item->l_name)}}</td>
                    <td> {{$item?->phone ?? translate('not_found')}}</td>
                    <td> {{ $item->email }}</td>
                    <td> {{date('d M, Y h:i A',strtotime($item->created_at))}}</td>
                    <td> {{$item->product_count}}</td>
                    <td> {{$item->orders_count}}</td>
                    <td> {{translate($item->status == 'approved' ? 'active' : 'inactive')}}</td>
                </tr>
            @endforeach
        </thead>
    </table>
