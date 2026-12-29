@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Summary') => [
            translate('total_Restock_Request') => count($data['products']),
        ],
        translate('filter_Criteria') => [
            translate('category') => SheetFacts::chosen(choice: $data['category']),
            translate('sub_Category') => SheetFacts::chosen(choice: $data['subCategory']),
            translate('brand') => SheetFacts::chosen(choice: $data['brand']),
            translate('search') => $data['searchValue'] ?? null,
            translate('from') => SheetFacts::day(date: $data['startDate'] ?? null),
            translate('to') => SheetFacts::day(date: $data['endDate'] ?? null),
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('restock_product_List')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}</td>
                <td> {{translate('Product_Image')}}	</td>
                <td> {{translate('image_URL')}}	</td>
                <td> {{translate('product_Name')}}	</td>
                <td> {{translate('selling_price')}}</td>
                <td> {{translate('variant')}}</td>
                <td> {{translate('last_request_date')}}</td>
                <td> {{translate('number_of_Request')}}</td>
            </tr>
            @foreach ($data['products'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td></td>
                    <td>{{ $item?->product ? dynamicStorage(path: 'storage/app/public/product/thumbnail/' . $item->product->thumbnail) : '' }}</td>
                    <td> {{$item?->product?->name}}</td>
                    <td>{{ $item?->product ? productMoney(product: $item->product, amount: $item->product->unit_price) : '' }}</td>
                    <td>{{ $item['variant'] ?? translate('no_variation') }}</td>
                    <td>{{ $item->updated_at->format('d F Y, h:i A')}}</td>
                    <td>{{ $item?->restockProductCustomers?->count() ?? 0}}</td>
                </tr>
            @endforeach
        </thead>
    </table>
