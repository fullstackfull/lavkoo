@extends('layouts.vendor.app')

@section('title', $product?->name . ' '.translate('barcode').' ' . date('Y/m/d'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/barcode.css') }}"/>
@endpush

@section('content')
    @php
        $labels = count($barcodes, COUNT_RECURSIVE) - count($barcodes);
        $label = $product->barcode ? translate('barcode') : translate('code');
        $shopName = Str::limit($product->seller?->shop?->name ?? getInHouseShopConfig(key: 'name'), 20);
    @endphp

    <x-k.area name="shelf" script />
    <x-k.area name="shop-goods" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('generate_Barcode')" :subtitle="$product->name" :back="route('vendor.products.view', ['id' => $product['id']])" :back-label="translate('product_details')" />

        {{-- The printer on the counter of the shop: how many is set on its face, and the sheet comes out of it as it will lie in the hand. --}}
        <div class="k-printer" data-k-labels>
            <form class="k-printer__face" action="{{ url()->current() }}" method="GET">
                <div class="k-printer__window">
                    <label for="limit">{{ translate('how_many_labels') }}</label>
                    <input id="limit" class="k-num" type="number" name="limit" min="1" max="270" inputmode="numeric"
                           value="{{ request('limit') ?? 4 }}" aria-describedby="printer-most">
                    <small id="printer-most">{{ translate('maximum_quantity_270') }}</small>
                </div>
                <nav class="k-printer__sheets" aria-label="{{ translate('full_sheets') }}">
                    @foreach ([1, 2, 4, 8, 12] as $sheets)
                        <a href="{{ route('vendor.products.barcode', [$product['id'], 'limit' => $sheets * 21]) }}" data-k-many="{{ $sheets * 21 }}" @if ($labels === $sheets * 21) aria-current="true" @endif><i aria-hidden="true"></i><span class="k-num">{{ $sheets * 21 }}</span></a>
                    @endforeach
                    <small>{{ translate('21_labels_fit_on_one_sheet') }}</small>
                </nav>
                <div class="k-printer__do">
                    <button type="button" id="print_bar" data-value="print-area" class="action-print-invoice"><x-k.icon name="print" :size="26" /> {{ translate('print') }}</button>
                    <button class="k-btn k-btn--secondary k-btn--sm" type="submit" data-k-redraw>{{ translate('generate_barcode') }}</button>
                    <a href="{{ route('vendor.products.barcode', [$product['id']]) }}">{{ translate('reset') }}</a>
                </div>
            </form>

            <div class="k-printer__out">
                <div id="print-area">
                    @foreach($barcodes as $key => $array)
                        <div class="barcode-a4">
                            @for ($i = 0; $i < count($array); $i++)
                                <div class="item style24">
                                    <span class="barcode_site text-capitalize"><bdi>{{ $shopName }}</bdi></span>
                                    <span class="barcode_name text-capitalize"><bdi>{{ Str::limit($product->name, 20) }}</bdi></span>
                                    <div class="barcode_price text-capitalize">{{ productMoney(product: $product, amount: $product->unit_price) }}</div>
                                    @if ($product->scan_code !== null)
                                        <div class="barcode_image">{!! DNS1D::getBarcodeHTML($product->scan_code, 'C128') !!}</div>
                                        <div class="barcode_code text-capitalize">{{ $label }} : <bdi dir="ltr">{{ $product->scan_code }}</bdi></div>
                                    @else
                                        <p class="barcode_none">{{ translate('please_update_product_code') }}</p>
                                    @endif
                                </div>
                            @endfor
                        </div>
                    @endforeach
                </div>
            </div>

            <aside class="k-printer__says">
                <h2>{{ translate('what_stands_on_a_label') }}</h2>
                <dl>
                    <div><dt>{{ translate('shop_name') }}</dt><dd dir="auto">{{ $shopName }}</dd></div>
                    <div><dt>{{ translate('name') }}</dt><dd dir="auto">{{ Str::limit($product->name, 20) }}</dd></div>
                    <div><dt>{{ $label }}</dt><dd>
                        @if ($product->scan_code)
                            <bdi class="k-num" dir="ltr">{{ $product->scan_code }}</bdi>
                        @else
                            <a class="k-link" href="{{ route('vendor.products.update', [$product['id']]) }}">{{ translate('update_your_product_code') }}</a>
                        @endif
                    </dd></div>
                </dl>
                <a class="k-link" href="{{ route('vendor.products.update', [$product['id']]) }}">{{ translate('edit') }}</a>
            </aside>
        </div>
    </div>
@endsection
