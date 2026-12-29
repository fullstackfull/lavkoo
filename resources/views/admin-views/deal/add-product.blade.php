@php
    use App\Services\Deals\DealsByTheirDays;
    use App\Services\Storefront\FlashDealMarkets;

    $isFeatured = $deal['deal_type'] === 'feature_deal';
    $promotionMarkets = app(FlashDealMarkets::class);
@endphp
@extends('layouts.admin.app')

@section('title', translate('products_of_the_deal'))

@section('content')
    <x-k.area name="deals" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$deal['title']" :back="route($isFeatured ? 'admin.deal.feature' : 'admin.deal.flash')" :backLabel="translate($isFeatured ? 'featured_deals' : 'flash_deals')">
            <x-slot:actions>
                @include('admin-views.deal.partials._markets-of', ['promotion' => $deal])
                @include('admin-views.deal.partials._state', ['state' => DealsByTheirDays::stateOf(deal: $deal)])
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-counter" data-k-counter data-k-markets-of-the-deal="{{ implode(' ', $promotionMarkets->applies() ? $promotionMarkets->of($deal) : []) }}" data-k-elsewhere="{{ translate('no_customer_of_this_deal_sees_it') }}">
            <section class="k-standing" aria-labelledby="k-standing-name">
                <header>
                    <h2 class="k-title" id="k-standing-name">{{ translate('they_stand_in_the_deal') }}</h2>
                    <b class="k-num">{{ $dealProducts->total() }}</b>
                </header>
                @if(count($dealProducts)==0)
                    <x-k.empty scene="shelf" :title="translate('no_product_stands_in_it_yet')" :text="translate('choose_products_beside_and_they_come_over_here')" />
                @else
                    <ul class="k-standing__shelf">
                        @foreach($dealProducts as $key => $product)
                            <li class="k-niche">
                                <a class="k-niche__face" href="{{ route('admin.products.view', ['addedBy' => $product['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $product['id']]) }}" title="{{ $product->nameForItsReader() }}">
                                    <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                                    @if ($product?->clearanceSale)<span class="k-niche__mark">{{ translate('Clearance_Sale') }}</span>@endif
                                    <b dir="auto">{{ $product->nameForItsReader() }}</b>
                                </a>
                                <strong class="k-num">{{ productMoney(product: $product, amount: $product['unit_price']) }}</strong>
                                @if ($product['product_type'] === 'physical')
                                    <span @class(['k-left', 'is-out' => $product->current_stock <= 0, 'is-low' => $product->current_stock > 0 && $product->current_stock <= 20])><i aria-hidden="true" style="--k-full:{{ min(100, max(0, (int) $product->current_stock)) }}"></i>{{ $product->current_stock <= 0 ? translate('Out_of_Stock') : translate('Stock') . ': ' }}@if ($product->current_stock > 0)<span class="k-num">{{ $product->current_stock }}</span>@endif</span>
                                @else
                                    <span class="k-left is-digital">{{ translate(str_replace('_', ' ', $product['product_type'])) }}</span>
                                @endif
                                <small class="k-niche__shop">@include('admin-views.deal.partials._shop-of')</small>
                                <button type="button" class="k-round k-round--small delete-data-without-form" data-action="{{ route('admin.deal.delete-product', ['deal_id' => $deal['id']]) }}" data-id="{{ $product['id'] }}" title="{{ translate('take_it_out_of_the_deal') }}" aria-label="{{ translate('take_it_out_of_the_deal') }}: {{ $product->nameForItsReader() }}"><x-k.icon name="trash" :size="15" /></button>
                            </li>
                        @endforeach
                    </ul>
                    {!! $dealProducts->links() !!}
                @endif
            </section>

            <form action="{{route('admin.deal.add-product',[$deal['id']]) }}" method="post" class="k-pane k-coming-in">
                @csrf
                <h2 class="k-title">{{ translate('they_can_come_in') }}</h2>
                <div class="dropdown select-product-search">
                    <label class="k-search">
                        <x-k.icon name="search" :size="16" />
                        <input type="search" id="searchInput" autocomplete="off" class="k-input js-form-search search-bar-input search-all-type-product" data-deal-id="{{$deal_id}}"
                               placeholder="{{ translate('search_by_product_name') }}" aria-label="{{ translate('search_by_product_name') }}">
                    </label>
                    <div class="search-result-box k-offered" tabindex="0" role="group" aria-label="{{ translate('they_can_come_in') }}">
                        @include('admin-views.partials._search-product',['products' => $products])
                    </div>
                </div>
                <div class="k-tray" data-k-tray>
                    <p class="k-tray__none">{{ translate('touch_a_product_and_it_waits_here') }}</p>
                    <div class="selected-products" id="selected-products">
                        @include('admin-views.partials._select-product')
                    </div>
                    <div class="k-tray__do">
                        <button type="button" class="k-btn k-btn--ghost reset-selected-products">{{ translate('reset') }}</button>
                        <button type="submit" class="k-btn k-btn--primary" id="add-products-btn">{{ translate('put_them_in_the_deal') }}<span class="k-num" data-k-chosen></span></button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <span id="product-already-selected-message" data-message="{{ translate('product_is_already_selected') }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/search-and-select-multiple-product.js') }}"></script>
    <script>
        $('.search-all-type-product').off('focus click');
    </script>
@endpush
