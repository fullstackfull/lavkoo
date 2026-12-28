@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('store_Name') => ($data['vendor'] ?? null)?->shop?->name,
            translate('category') => SheetFacts::chosen(choice: $data['category']),
            translate('sub_Category') => SheetFacts::chosen(choice: $data['sub_category']),
            translate('sub_Sub_Category') => SheetFacts::chosen(choice: $data['sub_sub_category']),
            translate('brand') => SheetFacts::chosen(choice: $data['brand'], name: 'defaultName'),
            ...$data['type'] === 'seller' ? [
                translate('store') => $data['seller']?->shop?->name ?? translate('all'),
                translate('status') => translate(match ((int) $data['status']) {
                    0 => 'pending',
                    1 => 'approved',
                    default => 'denied',
                }),
            ] : [],
            translate('search') => $data['searchValue'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate($data['type'].'_product_List')" :facts="$facts"/>
            <tr>
                <td> {{translate('SL')}}</td>
                <td> {{translate('Product_Image')}}	</td>
                <td> {{translate('image_URL')}}	</td>
                <td> {{translate('product_Name')}}	</td>
                <td> {{translate('product_SKU')}}</td>
                <td> {{translate('description')}}</td>

                <td>
                    @if($data['type']=='seller')
                        {{translate('store_Name')}}
                    @endif
                </td>
                <td> {{translate('category_Name')}}</td>
                <td> {{translate('Sub_Category_Name')}}</td>
                <td> {{translate('sub_Sub_Category_Name')}}</td>
                <td> {{translate('brand')}}</td>
                <td> {{translate('product_Type')}}</td>
                <td> {{translate('price')}}</td>
                <td> {{translate('discount')}}</td>
                <td> {{translate('discount_Type')}}</td>
                <td> {{translate('rating')}}</td>
                <td> {{translate('product_Tags')}}</td>
                <td> {{translate('status')}}</td>
                @if ($data['productWiseTax'])
                    <th>{{ translate('Vat/Tax') }}</th>
                @endif
                @if ($data['countryColumn'] ?? false)
                    <td> {{translate('product_country')}}</td>
                @endif
                @if ($data['sourceColumn'] ?? false)
                    <td> {{translate('fulfillment_source')}}</td>
                @endif
            </tr>
            @foreach ($data['products'] as $key=>$item)
                <tr>
                    <td> {{++$key}}	</td>
                    <td></td>
                    <td>{{dynamicStorage(path: 'storage/app/public/product/thumbnail/'.$item->thumbnail)}}</td>
                    <td> {{$item->name}}</td>
                    <td>{{$item->code}}</td>
                    <td>{{strip_tags(str_replace('&nbsp;', ' ', $item->details))}}</td>
                    <td>
                        @if($data['type']=='seller')
                        {{ucwords($item?->seller?->shop->name ?? translate('not_found'))}}
                        @endif
                    </td>
                    <td>{{ $item?->category->name ?? translate('N/A')}}</td>
                    <td>{{ $item?->subCategory->name ?? translate('N/A')}}</td>
                    <td>{{ $item?->subSubCategory->name ?? translate('N/A')}}</td>
                    <td>{{ $item?->brand?->name ?? translate('N/A')}}</td>
                    <td>{{ translateIfKnown($item?->product_type) }}</td>
                    <td>{{productMoney($item, $item['unit_price'] ?? 0)}}</td>
                    <td>{{ in_array($item->discount_type, ['percent', 'percentage'], true) ? (float) ($item['discount'] ?? 0) . '%' : productMoney($item, $item['discount'] ?? 0) }}</td>
                    <td>{{ translateIfKnown($item->discount_type) }}</td>
                    <td>{{$item?->rating && count($item->rating) > 0 ?  number_format($item->rating[0]->average,2) : translate('N/A')}}</td>
                    <td>
                        {{ $item->tags?->pluck('tag')->implode(', ') }}
                    </td>
                    <td> {{translate($item->status == 1 ? 'active' : 'inactive')}}</td>
                    @if ($data['productWiseTax'])
                        <td>
                            <span class="d-block font-size-sm text-body">
                                @forelse ($item?->taxVats as $key => $taxVat)
                                    <br>
                                    <span> {{ $taxVat?->tax?->name }} :
                                        <span class="font-bold">
                                            ({{ $taxVat?->tax?->tax_rate }}%)
                                        </span>
                                    </span>
                                    <br>
                                @empty
                                    <span> {{ translate('N/A') }} </span>
                                @endforelse
                            </span>
                        </td>
                    @endif
                    @if ($data['countryColumn'] ?? false)
                        <td>{{ $item->storefront_country }}</td>
                    @endif
                    @if ($data['sourceColumn'] ?? false)
                        <td>{{ \App\Services\Fulfillment\ProductSource::label(source: \App\Services\Fulfillment\ProductSource::of($item->fulfillment_provider ?? null)) }}</td>
                    @endif
                </tr>
            @endforeach
        </thead>
    </table>
