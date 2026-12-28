@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('search') => $data['key'] ?? null,
            translate('store_Name') => ($data['vendor'] ?? null)?->shop?->name,
            translate('product') => $data['product_name'] === 'all_products' ? translate('all_Products') : $data['product_name'],
            translate('customer') => SheetFacts::person(person: $data['customer_name'] ?? null) ?? translate('All_Customers'),
            translate('status') => translate(match (true) {
                is_null($data['status']) => 'all',
                $data['status'] == 1 => 'active',
                default => 'inactive',
            }),
            translate('from') => SheetFacts::day(date: $data['from'] ?? null),
            translate('to') => SheetFacts::day(date: $data['to'] ?? null),
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('customer_Reviews')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}	</td>
                <td> {{translate('product_Name')}}	</td>
                <td> {{translate('customer_Name')}}	</td>
                @if(isset($data['data-from']) && $data['data-from'] == 'admin')
                <td> {{translate('store_Name')}}	</td>
                @endif
                <td> {{translate('item_Price')}}	</td>
                <td> {{translate('rating')}}</td>
                <td> {{translate('review_in_words')}}</td>
            </tr>
            @foreach ($data['reviews'] as $key=>$item)
                <tr >
                    <td > {{++$key}}	</td>
                    <td> {{$item?->product?->name ?? translate('product_not_found')}}	</td>
                    <td>{{ucwords(($item->customer?->f_name ?? translate('Customer_not_found!')).' '.$item->customer?->l_name)}}</td>
                    @if(isset($data['data-from']) && $data['data-from'] == 'admin')
                    <td> {{ucwords($item?->product?->seller?->shop->name ?? translate('store_not_found'))}}	</td>
                    @endif
                    <td> {{$item?->product ? productMoney($item?->product, $item?->product->unit_price ?? 0) : translate('not_found')}}</td>
                    <td> {{$item?->rating}}</td>
                    <td> {{$item?->comment}}</td>
                </tr>
            @endforeach
        </thead>
    </table>
