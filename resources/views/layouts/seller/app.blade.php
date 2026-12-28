@php
    use App\Services\SellerCenter\Shell;

    $scDirection = Shell::direction();
    $scLocale = Shell::locale();
    $scDensity = Shell::density();
    $scSays = [
        'search' => route('seller.search'),
        'noMatch' => translate('no_match_for'),
        'searchHint' => translate('orders_and_shipments_search_by_full_reference_try_an_order_number_a_tracking_code_or_an_sku'),
        'searchUnavailable' => translate('search_is_unavailable_retry'),
        'seeAll' => translate('see_all'),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ $scLocale }}" dir="{{ $scDirection }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', translate('seller_center'))</title>
    <link rel="shortcut icon" href="{{ getStorageImages(path: getWebConfig(name: 'company_fav_icon'), type: 'backend-logo') }}">

    {{-- The sheets of the shop's panel, in its order: whoever goes from one to the other stays in the same house. --}}
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/css/vendor-v2.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/kohl/css/console.css') }}">
    <link rel="expect" href="#k-page-stands" blocking="render">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/css/panels.css') }}">
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/css/areas/centre.css') }}">
    {{-- The light or dark chosen in the vendor panel, known before the first paint. --}}
    <script>(function(){try{document.documentElement.setAttribute('data-k-theme',localStorage.getItem('6v_vendor_v2_theme')==='"dark"'?'dark':'light');}catch(e){}})();</script>
    @stack('css')
</head>
@include('layouts.partials._panel-words')
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/panels.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/motion.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/charts.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/forms.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/side.js') }}"></script>
{{-- `dir`, `lang` and the density are set once on the root of the page and read by every rule below. --}}
<body class="k k-console v2-active k-centre" lang="{{ $scLocale }}" dir="{{ $scDirection }}" data-density="{{ $scDensity }}">

<a class="v2-skip" href="#sc-main">{{ translate('skip_to_the_page') }}</a>
<div class="app-v2" id="appV2">
    @include('layouts.seller.partials._topbar')
    @include('layouts.seller.partials._rail')
    @include('layouts.seller.partials._panel')

    <main class="v2-main" id="sc-main" role="main" tabindex="-1">
        <div class="content">@yield('content')</div>
    </main>
</div>
<i id="k-page-stands" hidden></i>

@include('layouts.seller.partials._mobile-nav')
@include('layouts.seller.partials._palette')

{{-- What was done, or was not: one that failed stays until it is read. --}}
<div class="k-toasts k-night" id="k-toasts" role="status" aria-live="polite" aria-atomic="false">
    @foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $type => $tone)
        @if (session($type))
            <div class="k-toast k-toast--{{ $tone }}" @if ($type !== 'error') data-k-passes @endif>
                <div class="k-toast__body"><div class="k-toast__title">{{ session($type) }}</div></div>
                <button type="button" class="k-btn k-btn--ghost k-btn--icon k-btn--sm" data-k-read aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="14" /></button>
            </div>
        @endif
    @endforeach
</div>

<script type="application/json" id="k-centre-says">{!! json_encode($scSays, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ dynamicAsset(path: 'public/assets/kohl/js/kohl.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/back-end/js/vendor-v2.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/areas/centre.js') }}"></script>
@stack('script')
</body>
</html>
