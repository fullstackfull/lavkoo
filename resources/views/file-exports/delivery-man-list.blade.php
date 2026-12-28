@php
    $facts = [
        translate('Summary') => [
            translate('store_Name') => ($data['vendor'] ?? null)?->shop?->name,
            translate('Total_Delivery_Man') => count($data['delivery_men']),
            translate('active_Delivery_Man') => $data['active'],
            translate('inactive_Delivery_man') => $data['inactive'],
        ],
        translate('filter_Criteria') => [
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('delivery_men')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}	</td>
                <td> {{translate('Deliveryman_Image')}}</td>
                <td> {{translate('first_Name')}}</td>
                <td> {{translate('last_Name')}}</td>
                <td> {{translate('phone')}}	</td>
                <td> {{translate('email')}}	</td>
                <td> {{translate('identity_Number')}}	</td>
                <td> {{translate('total_Order')}} </td>
                <td> {{translate('rating')}} </td>
                <td> {{translate('status')}}</td>
            </tr>
            @foreach ($data['delivery_men'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td></td>
                    <td> {{ucwords($item->f_name)}}</td>
                    <td> {{ucwords($item->l_name)}}</td>
                    <td> {{$item->phone}}</td>
                    <td> {{ $item->email }}</td>
                    <td> {{ucwords($item?->identity_number)}}</td>
                    <td> {{$item->orders_count}}</td>
                    <td> {{isset($item->rating[0]->average) ? number_format($item->rating[0]->average, 1, '.', ' ') : 0 }}</td>
                    <td> {{translate($item->is_active == 1 ? 'active' : 'inactive')}}</td>
                </tr>
            @endforeach
        </thead>
    </table>
