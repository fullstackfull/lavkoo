@extends('layouts.front-end.app')

{{-- Visual Theme Builder home sections (Phase 1). When a published theme defines home sections they
     REPLACE the hardcoded home below — one theme on the page, never two stacked. With no published
     sections this outputs nothing and the default home renders unchanged.

     Rendered HERE, before any section or stack is opened, and not where it is echoed. A view that
     throws while being rendered inside a section takes Laravel's whole view state with it —
     handleViewException calls flushState(), which drops the open @section, and the page then dies
     at @endsection with "cannot end a section without first starting one". The catch below is
     useless in that position: the exception is reported, the storefront still 500s, and the error
     the merchant sees names a line of layout code with nothing wrong with it. Out here a flush
     costs nothing, so the promise this guard makes — a broken section never takes the shop down —
     is one it can actually keep. --}}
@php
    $__themedHome = '';
    try {
        $__themedHome = trim(view('theme-sections.home')->render());
    } catch (\Throwable $themeSectionsError) {
        report($themeSectionsError);
        $__themedHome = '';
    }
@endphp

@section('title', $web_config['meta_title'])
@php
    $__auctions = function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction') && getWebConfig(name: 'auction_feature_status');
@endphp

@if ($__auctions)
@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/owl.theme.default.min.css') }}">
    <script>
        (function () {
            try {
                var hu = parseInt(localStorage.getItem('auction_badge_hidden_until') || '0', 10);
                if (hu && Date.now() < hu) {
                    var s = document.createElement('style');
                    s.textContent = '.auction__badge{display:none !important}';
                    document.head.appendChild(s);
                } else if (hu) {
                    localStorage.removeItem('auction_badge_hidden_until');
                }
            } catch (e) {}
        })();
    </script>
@endpush
@endif

@section('content')

{!! $__themedHome !!}

@if ($__auctions)
<div class="auction__badge dropdown">
    <a href="javascript:" class="btn_auction p-0 d-flex align-items-center justify-content-center" role="button" data-toggle="dropdown" aria-expanded="false">
        <img width="31" src="{{ dynamicAsset(path: 'public/assets/front-end/auction/images/icons/sale-icon1.png') }}" alt="img" data-toggle="tooltip" data-placement="bottom" data-title="{{ translate('See_Auction') }}">
    </a>
    <ul class="dropdown-menu">
        <li>
            <a href="{{ route('auction.index') }}" class="dropdown-item d-flex align-items-center gap-2 fs-14 text-black">
                <i class="fi fi-sr-compass-alt text-primary"></i>
                {{ translate('Explore Auction') }}
                <i class="fi fi-sr-arrow-small-right fs-16 text-black"></i>
            </a>
        </li>
        @if(getWebConfig(name: 'active_auction_for_customer'))
        <li>
            <a href="{{ auth('customer')->check() ? '' : route('customer.auth.login') }}" class="dropdown-item d-flex align-items-center gap-2 fs-14 text-black">
                <i class="fi fi-sr-add text-primary"></i>
                {{ translate('Create Auction') }}
                <i class="fi fi-sr-arrow-small-right fs-16 text-black"></i>
            </a>
        </li>
        @endif
    </ul>
    <button type="button" class="auction_remove d-center btn p-0 outline-0 border-0">
        <i class="fi fi-sr-cross d-flex"></i>
    </button>
</div>
@endif

<?php
    $orderSuccessIds = session('order_success_ids');
    $isNewCustomerInSession = session('isNewCustomerInSession');
    session()->forget('order_success_ids');
    session()->forget('isNewCustomerInSession');
?>
@if ($orderSuccessIds)
    @include("web-views.partials._order-success-modal",['orderSuccessIds' => $orderSuccessIds,'isNewCustomerInSession' => $isNewCustomerInSession])
@endif

@if ($__themedHome === '')
    {{-- The home of a shop that composed none: what the panel holds, in the parts every theme draws with. Each stands only where the panel has something for it. --}}
    @php($__wishlisted = app(\App\Services\Theme\SectionDataResolver::class)->wishlistedProductIds())
    <x-lk.area name="home" script />
    <x-lk.area name="offers" script />
    <div class="theme-builder-sections ml-sections">
        @include('web-views.partials._home-top-slider')

        @if ($flashDeal['flashDeal'] && $flashDeal['flashDealProducts'] && count($flashDeal['flashDealProducts']) > 0)
            @include('web-views.partials._flash-deal')
        @endif

        @if ($__auctions)
            @include('auction.web-views.partials._auction-home-slider', ['auctionProducts' => $auctionProducts])
        @endif

        @if ($featuredProductsList->count() > 0)
            @include('web-views.partials._home-shelf', ['id' => 'featured', 'title' => translate('featured_products'), 'way' => route('featured-products'), 'products' => $featuredProductsList])
        @endif

        @include('web-views.partials._category-section-home')

        {{-- Banners that belong to no department, laid out by each banner's own layout. --}}
        @if (($homePromoBanners ?? collect())->count() > 0)
            <section class="tbs is-home"><div class="container">@include('web-views.partials._banner-grid', ['banners' => $homePromoBanners])</div></section>
        @endif

        @if (count($__featuredDeal = getFeaturedDealsProductList() ?: []) > 0)
            @include('web-views.partials._home-shelf', ['id' => 'deal', 'title' => translate('featured_deal'), 'under' => translate('see_the_latest_deals_and_exciting_new_offers'), 'way' => route('featured-deal-products'), 'products' => $__featuredDeal])
        @endif

        @if (count($clearanceSaleProducts) > 0)
            @include('web-views.partials._home-shelf', ['id' => 'clearance', 'title' => translate('Clearance_Sale'), 'way' => route('clearance-sale-products'), 'products' => $clearanceSaleProducts])
        @endif

        @if (isset($bannerTypeMainSectionBanner))
            <section class="tbs is-home"><div class="container">@include('web-views.partials._home-banner', ['banner' => $bannerTypeMainSectionBanner, 'kind' => 'wide-banner'])</div></section>
        @endif

        @if (getWebConfig(name: 'business_mode') == 'multi' && count($topVendorsList) > 0)
            @include('web-views.partials._top-sellers')
        @endif

        @include('web-views.partials._deal-of-the-day')

        @if ($newArrivalProducts->count() > 0)
            @include('web-views.partials._home-shelf', ['id' => 'new', 'title' => translate('new_arrivals'), 'products' => $newArrivalProducts])
        @endif

        @if ($bestSellProduct->count() > 0 || $topRatedProducts->count() > 0)
            <section class="tbs is-home">
                <div class="container lk-home-lists">
                    @if ($bestSellProduct->count() > 0)
                        @include('web-views.partials._home-list', ['title' => translate('best_sellings'), 'way' => route('best-selling-products'), 'products' => $bestSellProduct->filter()->take(6)])
                    @endif
                    @if ($topRatedProducts->count() > 0)
                        @include('web-views.partials._home-list', ['title' => translate('top_rated'), 'way' => route('top-rated-products'), 'products' => $topRatedProducts->take(6)])
                    @endif
                </div>
            </section>
        @endif

        @if (count($bannerTypeFooterBanner) > 0)
            <section class="tbs is-home">
                <div class="container">
                    <div class="{{ count($bannerTypeFooterBanner) > 1 ? 'ml-rail lk-home-banners__row' : 'lk-home-banners' }}">
                        @foreach ($bannerTypeFooterBanner as $banner)
                            @include('web-views.partials._home-banner', ['banner' => $banner, 'class' => count($bannerTypeFooterBanner) > 1 ? 'is-slide' : 'is-half'])
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @if ($web_config['brand_setting'] && $brands->count() > 0)
            <section class="tbs is-home">
                <div class="container">
                    @include('theme-sections.partials.heading', ['s' => [], 'head' => ['title' => translate('brands'), 'way' => route('brands'), 'said' => translate('all_brands')]])
                    <div class="ml-rail" id="ml-home-brands">
                        @foreach ($brands->take(15)->filter(fn ($brand): bool => !empty($brand['slug'])) as $brand)
                            <a href="{{ route('brand-products', ['slug' => $brand['slug']]) }}" class="ml-brand"><img src="{{ getStorageImages(path: $brand->image_full_url, type: 'brand') }}" alt="{{ $brand->image_alt_text ?: $brand->name }}" width="160" height="80" loading="lazy" decoding="async"></a>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        @foreach ($homeCategories as $category)
            @include('web-views.partials._category-wise-product')
        @endforeach

        @if (($companyReliability = getWebConfig(name: 'company_reliability')) != null)
            @include('web-views.partials._company-reliability')
        @endif
    </div>
@endif

    <span id="direction-from-session" data-value="{{ session()->get('direction') }}"></span>
@endsection

@push('script')
    @if($orderSuccessIds)
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var modalEl = document.getElementById('order_successfully');
                // Bootstrap 4 API: this storefront loads BS4 + jQuery, and `new bootstrap.Modal`
                // is a BS5 global that does not exist here — the call threw and the order-success
                // modal never appeared for anyone.
                if (window.jQuery && jQuery.fn.modal) {
                    jQuery(modalEl).modal({backdrop: 'static', keyboard: false, show: true});
                } else if (window.bootstrap && bootstrap.Modal) {
                    new bootstrap.Modal(modalEl, {backdrop: 'static', keyboard: false}).show();
                }


                document.querySelectorAll('.copy-order-id').forEach(function(copyBtn) {
                    copyBtn.addEventListener('click', function() {
                        let orderTextEl = null;
                        orderTextEl = this.closest('tr')?.querySelector('.order-id-text');
                        if (!orderTextEl) {
                            orderTextEl = this.parentElement.querySelector('.order-id-text');
                        }
                        const orderText = orderTextEl?.textContent.trim();
                        if (orderText) {
                            navigator.clipboard.writeText(orderText).then(() => {
                                toastr.success(inTheirWords('Order ID copied successfully!'));
                            }).catch(err => {
                                console.warn('Clipboard error:', err);
                                toastr.warning(inTheirWords('Unable to copy. Clipboard requires HTTPS or localhost.'));
                            });
                        }
                    });
                });
            });
        </script>
    @endif

    @if(Request::is('/') && \Illuminate\Support\Facades\Cookie::has('popup_banner') == false && empty($orderSuccessIds))
        <script>
            $(document).ready(function () {
                $('#popup-modal').modal('show');
            });
        </script>
        @php(\Illuminate\Support\Facades\Cookie::queue('popup_banner', 'off', 1))
    @endif
    @if ($__auctions)
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/home.js') }}"></script>

    <script>
        $(document).on('click', '.auction_remove', function () {
            localStorage.setItem('auction_badge_hidden_until', String(Date.now() + 5 * 60 * 1000));
            $(this).closest('.auction__badge').hide();
        });
    </script>
    @endif
@endpush
