@extends('layouts.admin.app')

@if(isset($product->name))
    @section('title', $product?->name . ' '.translate('barcode').' ' . date('Y/m/d'))
@else
    @section('title', translate('barcode').' ' . date('Y/m/d'))
@endif

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/admin/css/barcode.css') }}"/>
@endpush

@section('content')
    <x-k.area name="shelf" script />
    @php($labels = count($barcodes, COUNT_RECURSIVE) - count($barcodes))
    @php($label = $product->barcode ? translate('barcode') : translate('code'))
    <div class="content container-fluid k-press" data-k-labels>
        <div class="k-press__stage">
            <div id="print-area">
                @foreach($barcodes as $key => $array)
                    <div class="barcode-a4">
                        @for ($i = 0; $i < count($array); $i++)
                            <div class="item style24">
                                <span class="barcode_site text-capitalize">
                                    {{ getInHouseShopConfig(key: 'name') }}
                                </span>
                                <span class="barcode_name text-capitalize">
                                    <bdi>{{ Str::limit($product->name, 20) }}</bdi>
                                </span>
                                <div class="barcode_price text-capitalize">
                                    {{ productMoney(product: $product, amount: $product->unit_price) }}
                                </div>

                                {{-- The label prints the product's OWN barcode when it has one, so a scan at the
                                     counter reads the same number the supplier printed; the SKU is the fallback. --}}
                                @if ($product->scan_code !== null)
                                    <div class="barcode_image">
                                        {!! DNS1D::getBarcodeHTML($product->scan_code, 'C128') !!}
                                    </div>
                                    <div class="barcode_code text-capitalize">
                                        {{ $label }} : <bdi dir="ltr">{{ $product->scan_code }}</bdi>
                                    </div>
                                @else
                                    <p class="barcode_none">
                                        {{ translate('please_update_product_code') }}
                                    </p>
                                @endif
                            </div>
                        @endfor
                    </div>
                @endforeach
            </div>
        </div>

        <aside class="k-press__side">
            <x-k.page-header :title="translate('generate_Barcode')" :subtitle="$product?->name" :back="route('admin.products.view', ['addedBy' => $product['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $product['id']])" :back-label="translate('product_details')" />

            <form action="{{ url()->current() }}" method="GET" class="k-press__many">
                <label for="limit">{{ translate('how_many_labels') }}</label>
                <input id="limit" type="number" name="limit" min="1" max="270" inputmode="numeric" value="{{ request('limit') ?? 4 }}" aria-describedby="press-most">
                <small id="press-most">{{ translate('maximum_quantity_270') }}</small>

                <nav class="k-press__sheets" aria-label="{{ translate('full_sheets') }}">
                    @foreach ([1, 2, 4, 8, 12] as $sheets)
                        <a href="{{ route('admin.products.barcode', [$product['id'], 'limit' => $sheets * 21]) }}" data-k-many="{{ $sheets * 21 }}" @if ($labels === $sheets * 21) aria-current="true" @endif><i aria-hidden="true"></i><span class="k-num">{{ $sheets * 21 }}</span></a>
                    @endforeach
                </nav>
                <p class="k-press__fit">{{ translate('21_labels_fit_on_one_sheet') }}</p>

                <div class="k-press__do">
                    <button type="button" id="print_bar" data-value="print-area" class="k-btn k-btn--primary action-print-invoice"><x-k.icon name="print" :size="17" /> {{ translate('print') }}</button>
                    <button class="k-btn k-btn--secondary" type="submit" data-k-redraw>{{ translate('generate_barcode') }}</button>
                    <a href="{{ route('admin.products.barcode', [$product['id']]) }}" class="k-btn k-btn--ghost">{{ translate('reset') }}</a>
                </div>
            </form>

            <h2>{{ translate('what_stands_on_a_label') }}</h2>
            <x-k.facts lines :items="[[translate('shop_name'), getInHouseShopConfig(key: 'name')], [translate('name'), $product->name], [translate('price'), productMoney(product: $product, amount: $product->unit_price)]]">
                <div>
                    <dt>{{ $label }}</dt>
                    <dd>
                        @if ($product->scan_code)
                            <bdi dir="ltr">{{ $product->scan_code }}</bdi>
                        @else
                            <a class="k-link" href="{{route('admin.products.update', [$product['id']]) }}">{{ translate('update_your_product_code') }}</a>
                        @endif
                    </dd>
                </div>
            </x-k.facts>
        </aside>
    </div>
@endsection
