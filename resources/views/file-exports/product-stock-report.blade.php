@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('store') => SheetFacts::shop(shop: $data['seller'] ?? null),
            translate('category') => SheetFacts::chosen(choice: $data['category'] ?? null, name: 'defaultName'),
            translate('stock_Sort_By') => translate($data['sort'] == 'ASC' ? 'Low_to_High' : 'High_to_Low'),
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('product_Stock_Report_List')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}</td>
                <td> {{translate('product_Name')}}</td>
                <td> {{translate('last_Updated_Stock')}}	</td>
                <td> {{translate('current_Stock')}}</td>
                <td> {{translate('status')}}</td>
            </tr>
            @foreach ($data['products'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td> {{$item['name']}}	</td>
                    <td> {{ date('d M Y, h:i:s a', $item['updated_at'] ? strtotime($item['updated_at']) : null) }}	</td>
                    <td> {{$item['current_stock']}}</td>
                    <td>
                        @if($item['current_stock'] >= $data['stock_limit'])
                             {{translate('in-Stock')}}
                        @elseif($item['current_stock']  <= 0)
                            {{translate('out_of_Stock')}}
                        @elseif($item['current_stock'] < $data['stock_limit'])
                            {{translate('soon_Stock_Out')}}
                        @endif
                    </td>
                </tr>
            @endforeach
        </thead>
    </table>
