@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('store') => SheetFacts::shop(shop: $data['seller'] ?? null),
            translate('wishlist_Sort_By') => translate($data['sort'] == 'ASC' ? 'Low_to_High' : 'High_to_Low'),
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('product_Wishlisted_Report_List')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}</td>
                <td> {{translate('product_Name')}}</td>
                <td> {{translate('Date')}}	</td>
                <td> {{translate('total_in_Wishlist')}}</td>
            </tr>
            @foreach ($data['products'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td> {{$item['name']}}	</td>
                    <td> {{ date('d M, Y', $item['created_at']  ? strtotime($item['created_at']) : null) }}	</td>
                    <td> {{ $item->wish_list_count }}</td>
                </tr>
            @endforeach
        </thead>
    </table>
