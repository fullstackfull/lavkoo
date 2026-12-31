@php($__screen = app(\App\Services\Theme\ShopScreenFrame::class)->of(request: request()))
<!DOCTYPE html>
<html lang="{{ \App\Services\Localization\LanguageOfAFolder::of(str_replace('_', '-', app()->getLocale())) }}" dir="{{ session()->get('direction') ?? 'ltr' }}"{{ \App\Services\Localization\NamesOfTheMonths::onAPage() }}>

<head>
    <meta charset="utf-8">
    <title>@include('web-views.partials._name-of-the-page')</title>
    <meta name="_token" content="{{csrf_token()}}">
    <meta property="og:site_name" content="{{ $web_config['company_name'] }}" />

    <meta name="google-site-verification" content="{{getWebConfig('google_search_console_code')}}">
    <meta name="msvalidate.01" content="{{getWebConfig('bing_webmaster_code')}}">
    <meta name="baidu-site-verification" content="{{getWebConfig('baidu_webmaster_code')}}">
    <meta name="yandex-verification" content="{{getWebConfig('yandex_webmaster_code')}}">

    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- The pictures of the first screen are asked for with the style sheets, not after everything that stands before them in the page has been read. --}}
    @stack('first_pictures')
    @php([$ownTabIcon, $ownHomeScreenIcon] = [getStorageImages(path: null, type: 'own-icon'), getStorageImages(path: null, type: 'own-app-icon')])
    <link rel="apple-touch-icon" href="{{ $web_config['fav_icon']['path'] ?? $ownHomeScreenIcon ?? '' }}">
    <link rel="icon" href="{{ $web_config['fav_icon']['path'] ?? $ownTabIcon ?? '' }}">

    <link rel="stylesheet" media="screen" href="{{ theme_asset(path: 'public/assets/front-end/css/first-base.min.css') }}">
    <x-lk.later-sheet path="public/assets/front-end/css/rest-base.min.css" media="screen" />
    {{-- Sliders, zoom, gallery and the four icon sheets are fetched by on-demand.js for the pages that turn out to need them, and put where this stands.
         A browser that runs no script gets the icons with the page. --}}
    <noscript id="on-demand">
        <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/font-awesome.min.css') }}">
        <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/webfonts/uicons-regular-rounded.css') }}">
        <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/webfonts/uicons-solid-rounded.css') }}">
        <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/back-end/vendor/icon-set/style.css') }}">
    </noscript>
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/back-end/css/toastr.css') }}" media="print" onload="this.media='all'">

    @stack('css_or_js')

    @include(VIEW_FILE_NAMES['robots_meta_content_partials'], ['pictureOfTheShop' => \App\Services\Seo\PictureOnASharedLink::firstOf()])

    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/first-look.min.css') }}">
    <x-lk.later-sheet path="public/assets/front-end/css/rest-look.min.css" />

    <style>
        :root {
            --base: {{ $web_config['primary_color'] }};
            --bs-base-rgb: {{ getHexToRGBColorCode($web_config['primary_color']) }};
            --base-2: {{ $web_config['secondary_color'] }};
            --web-primary: {{ $web_config['primary_color'] }};
            --web-primary-rgb: {{ getHexToRGBColorCode($web_config['primary_color']) }};
            --web-primary-10: {{ $web_config['primary_color'] }}10;
            --web-primary-20: {{ $web_config['primary_color'] }}20;
            --web-primary-40: {{ $web_config['primary_color'] }}40;
            --web-secondary: {{ $web_config['secondary_color'] }};
            --web-direction: {{ Session::get('direction') }};
            --text-align-direction: {{ Session::get('direction') === "rtl" ? 'right' : 'left' }};
            --text-align-direction-alt: {{ Session::get('direction') === "rtl" ? 'left' : 'right'}};
        }
    </style>

    {{-- Active published theme's design tokens override the legacy colours above (emitted only when a
         theme is published; storefront unchanged otherwise). --}}
    @php($__themeSettings = app(\App\Services\Theme\StorefrontThemeRenderer::class)->publishedGlobalSettings(app(\App\Services\Theme\ThemeManager::class)))
    @if($__themeSettings)
        @include('partials.theme-global-tokens', ['themeSettings' => $__themeSettings])
    @endif

    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/first-custom.min.css') }}">
    <x-lk.later-sheet path="public/assets/front-end/css/rest-custom.min.css" />

    {{-- Kohl Store: token + base layer, loaded last so it can take over section by
         section. It styles nothing that does not opt in with a .k- class. --}}
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/kohl/css/store.css') }}">

    {{-- A theme on the signature engine: its tokens, its style sheet and the visitor's own light or dark, over everything above. --}}
    @php($__experience = $__themeSettings['experience'] ?? null)
@if ($__experience && isset($smallShop))
@php($__experience = app(\App\Services\Profiles\StorefrontLook::class)->worn(experience: $__experience, of: $smallShop['profile']))
@endif
    @if($__experience)
        @include('partials.experience.head', ['experience' => $__experience])
    @endif

    {!! getSystemDynamicPartials(type: 'analytics_script') !!}

    @if(config('app.mode')=='demo')
        <!-- Google Tag Manager -->
        <template data-consent-tags><script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
                    new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
                j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
                'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
            })(window,document,'script','dataLayer','GTM-TTLMKMHQ');</script></template>
        <!-- End Google Tag Manager -->
    @endif
    @include('layouts.partials._script-words')
    @stack('look')
</head>

<body class="k k-store toolbar-enabled {{ config('app.mode')=='demo'?'demo':'' }}{{ $__experience ? ' lk' : '' }}" id="demo"
    @if($__experience) @foreach(\App\Services\Theme\Experience\ExperienceStyles::attributes($__experience) as $__name => $__value) {{ $__name }}="{{ $__value }}" @endforeach @endif>

<a class="lk-skip sr-only sr-only-focusable" href="#lk-page">{{ translate('skip_to_the_page') }}</a>

@include('layouts.front-end.partials._modals')

@include('layouts.front-end.partials._quick-view-modal')
@include('layouts.front-end.partials.modal._buy-now')

@include(isset($smallShop) ? 'web-views.profiles._storefront-head' : 'layouts.front-end.partials._header')
@include('layouts.front-end.partials._alert-message')
@if ($__cameFrom = isset($smallShop) ? null : app(\App\Services\Profiles\StorefrontVisit::class)->seenOn(request()))
@include('web-views.profiles._way-back', ['from' => $__cameFrom])
@endif

@if(isset($isMobile) && $isMobile)
    <div id="app-banner" class="lk-app-banner">
        <button type="button" class="lk-app-banner__shut app-banner-close" aria-label="{{ translate('close') }}"><x-lk.icon name="close" size="18" /></button>
        <img width="48" height="48" src="{{ getStorageImages(path: $web_config['mob_logo'], type: 'own-app-icon') }}" alt="">
        <span class="lk-app-banner__said"><b>{{ getWebConfig(name: 'company_name') }} {{ translate('Mobile_App') }}</b><small>{{ translate('For_better_experience_download') }}</small></span>
        <x-lk.button id="install-btn" kind="main" small>{{ translate('Download') }}</x-lk.button>
    </div>
@endif

<span id="authentication-status" data-auth="{{ auth('customer')->check() ? 'true' : 'false' }}"></span>

<div class="loading-parent d--none" id="loading" role="status" aria-label="{{ translate('Loader') }}">
    <div class="loading-parent-first-div"><div class="lk-rings"><span></span></div></div>
</div>

<div id="global-loader" class="global-loader d-none">
    <div class="lk-rings"><span></span></div>
</div>

<main id="lk-page" tabindex="-1">
{!! $__screen['above'] !!}
@if ($__screen['page'] !== [] || $__screen['row'] !== null)
    <div class="lk-screen" @if ($__screen['row'] !== null) data-tb-section="{{ $__screen['row'] }}" @endif @foreach ($__screen['page'] as $arranged => $value) data-lk-{{ str_replace('page_', '', $arranged) }}="{{ $value }}"@endforeach>
        @yield('content')
    </div>
@else
    @yield('content')
@endif
{!! $__screen['below'] !!}
</main>

<span id="message-otp-sent-again" data-text="{{ translate('OTP_has_been_sent_again.') }}"></span>
<span id="message-wait-for-new-code" data-text="{{ translate('please_wait_for_new_code.') }}"></span>
<span id="message-password-not-match" data-text="{{ translate('password_do_not_match') }}"></span>
<span id="message-password-match" data-text="{{ translate('password_match') }}"></span>
<span id="message-password-need-longest" data-text="{{ translate('password_Must_Be_6_Character') }}"></span>
<span id="message-send-successfully" data-text="{{ translate('send_successfully') }}"></span>
<span id="message-update-successfully" data-text="{{ translate('update_successfully') }}"></span>
<span id="message-successfully-copied" data-text="{{ translate('successfully_copied') }}"></span>
<span id="message-copied-failed" data-text="{{ translate('copied_failed') }}"></span>
<span id="message-select-payment-method" data-text="{{ translate('please_select_a_payment_Methods') }}"></span>
<span id="message-please-choose-all-options" data-text="{{ translate('please_choose_all_the_options') }}"></span>
<span id="message-cannot-input-minus-value" data-text="{{ translate('cannot_input_minus_value') }}"></span>
<span id="message-all-input-field-required" data-text="{{ translate('all_input_field_required') }}"></span>
<span id="message-no-data-found" data-text="{{ translate('no_data_found') }}"></span>
<span id="message-minimum-order-quantity-cannot-less-than" data-text="{{ translate('minimum_order_quantity_cannot_be_less_than_') }}"></span>
<span id="message-item-has-been-removed-from-cart" data-text="{{ translate('item_has_been_removed_from_cart') }}"></span>
<span id="message-sorry-stock-limit-exceeded" data-text="{{ translate('sorry_stock_limit_exceeded') }}"></span>
<span id="message-sorry-the-minimum-order-quantity-not-match" data-text="{{ translate('sorry_the_minimum_order_quantity_does_not_match') }}"></span>
<span id="message-cart" data-text="{{ translate('cart') }}"></span>

<span id="route-messages-store" data-url="{{ route('messages') }}"></span>
<span id="route-address-update" data-url="{{ route('address-update') }}"></span>
<span id="route-coupon-apply" data-url="{{ route('coupon.apply') }}"></span>
<span id="route-cart-add" data-url="{{ route('cart.add') }}"></span>
<span id="route-cart-remove" data-url="{{ route('cart.remove') }}"></span>
<span id="route-cart-variant-price" data-url="{{ route('cart.variant_price') }}"></span>
<span id="route-cart-nav-cart" data-url="{{ route('cart.nav-cart') }}"></span>
<span id="route-cart-order-again" data-url="{{ route('cart.order-again') }}"></span>
<span id="route-cart-updateQuantity" data-url="{{route('cart.updateQuantity')}}"></span>
<span id="route-cart-updateQuantity-guest" data-url="{{route('cart.updateQuantity.guest')}}"></span>
<span id="route-pay-offline-method-list" data-url="{{ route('pay-offline-method-list') }}"></span>
<span id="route-customer-auth-sign-up" data-url="{{ route('customer.auth.sign-up') }}"></span>
<span id="route-searched-products" data-url="{{ url('/searched-products') }}"></span>
<span id="route-currency-change" data-url="{{ route('currency.change') }}"></span>
<span id="route-store-wishlist" data-url="{{ route('store-wishlist') }}"></span>
<span id="route-delete-wishlist" data-url="{{ route('delete-wishlist') }}"></span>
<span id="route-wishlists" data-url="{{ route('wishlists') }}"></span>
<span id="route-quick-view" data-url="{{ route('quick-view') }}"></span>
<span id="route-checkout-details" data-url="{{ route('checkout-details') }}"></span>
<span id="route-checkout-payment" data-url="{{ route('checkout-payment') }}"></span>
<span id="route-set-shipping-id" data-url="{{ route('customer.set-shipping-method') }}"></span>
<span id="route-order-note" data-url="{{ route('order_note') }}"></span>
<span id="route-product-restock-request" data-url="{{ route('cart.product-restock-request') }}"></span>
<div id="route-vendor-list" data-url="{{ route('vendors') }}"></div>

<span id="password-error-message" data-max-character="{{translate('at_least_8_characters').'.'}}" data-uppercase-character="{{translate('at_least_one_uppercase_letter_').'(A...Z)'.'.'}}" data-lowercase-character="{{translate('at_least_one_lowercase_letter_').'(a...z)'.'.'}}"
      data-number="{{translate('at_least_one_number').'(0...9)'.'.'}}" data-symbol="{{translate('at_least_one_symbol').'(!...%)'.'.'}}"></span>
<span class="system-default-country-code" data-value="{{ \App\Services\Storefront\StorefrontCatalog::countryOfTheVisitor() ?? getWebConfig(name: 'country_code') ?? \App\Services\Storefront\HomeCountry::code() }}"></span>
<span id="system-session-direction" data-value="{{ session()->get('direction') ?? 'ltr' }}"></span>

<span id="is-request-customer-auth-sign-up" data-value="{{ Request::is('customer/auth/sign-up*') ? 1:0 }}"></span>
<span id="is-customer-auth-active" data-value="{{ auth('customer')->check() ? 1:0 }}"></span>

<span id="storage-flash-deals" data-value="{{ $web_config['flash_deals']['start_date'] ?? '' }}"></span>
<span id="exceeds10MBSizeLimit" data-text="{{ translate('File_exceeds_10MB_size_limit') }}"></span>
<span id="imageUploadMaxSize" data-max-size="{{ getFileUploadMaxSize() }}"></span>
@includeWhen(isset($smallShop), 'web-views.profiles._storefront-basket')
@include('layouts.front-end.partials._footer')
@include('layouts.front-end.partials.modal._dynamic-modals')

<div class="floating-btn-grp">
    <div class="__floating-btn">
        @php($whatsapp = getWebConfig(name: 'whatsapp'))
        @if(isset($whatsapp['status']) && $whatsapp['status'] == 1 )
            <div class="wa-widget-send-button">
                <a href="https://wa.me/{{ $whatsapp['phone'] }}?text={{ rawurlencode(translate('hello')) }}" target="_blank" rel="noopener">
                    <img src="{{theme_asset(path: 'public/assets/front-end/img/whatsapp.svg')}}" class="wa-messenger-svg-whatsapp wh-svg-icon" alt="{{ translate('Chat_with_us_on_WhatsApp') }}">
                </a>
            </div>
        @endif
    </div>
    <a class="btn-scroll-top" aria-label="{{ translate('back_to_top') }}" href="#top" data-scroll>
        <i class="lk-i lk-i-up" aria-hidden="true"></i>
    </a>
</div>

<span class="d-none" id="text-validate-translate"
      data-required="{{ translate('this_field_is_required') }}"
      data-file-size-larger="{{ translate('file_size_is_larger') }}"
      data-max-limit-crossed="{{ translate('max_limit_crossed') }}"
      data-something-went-wrong="{{ translate('something_went_wrong') }}"
      data-server-error="{{ translate('the_server_could_not_finish_this_please_try_again') }}"
      data-network-error="{{ translate('no_connection_check_your_internet') }}"
      data-network-back="{{ translate('the_connection_is_back') }}"
      data-passwords-do-not-match="{{ translate('passwords_do_not_match') }}"
      data-valid-email="{{ translate('please_enter_a_valid_email') }}"
      data-password-validation="{{ translate('password_must_be_8+_chars_with_upper,_lower,_number_&_symbol') }}"
      data-file-type-not-allowed="{{ translate('Invalid_file_type_selected') }}"
></span>

<span id="see-more-less"
    data-see-more="{{ translate('See_More') }}"
    data-see-less="{{ translate('See_Less') }}"
    >
</span>

<script src="{{ theme_asset(path: 'public/assets/front-end/vendor/jquery/dist/jquery-2.2.4.min.js') }}"></script>
<script src="{{ theme_asset(path: 'public/assets/front-end/vendor/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
<x-lk.on-demand />
<script src="{{ theme_asset(path: 'public/assets/front-end/js/toastr.min.js')}}"></script>
<script src="{{ theme_asset(path: 'public/assets/front-end/js/theme.min.js') }}"></script>
<script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/change-by-post.js') }}"></script>
<script src="{{ theme_asset(path: 'public/assets/front-end/js/custom.min.js') }}"></script>
<script src="{{ theme_asset(path: 'public/assets/front-end/js/seller-filter.js') }}"></script>
<script src="{{ theme_asset(path: 'public/assets/front-end/js/account-order-details.min.js') }}"></script>
{{-- Phone-input assets are pushed by the pages that actually render a phone field;
     see partials/_phone-input-assets. --}}
@stack('phone_input_assets')

@if(getCheckAddonPublishedStatus(moduleName: 'Auction'))
    <script src="{{ dynamicAsset(path: 'public/assets/front-end/auction/js/auction-common.js') }}"></script>
@endif

@include('layouts.front-end.partials._session-answer')
{!! Toastr::message() !!}

@include('layouts.front-end.partials._firebase-script')


@if(isset($isMobile) && $isMobile)
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            const banner = document.getElementById("app-banner");
            if (!banner) return;

            const closeBtn = document.querySelector(".app-banner-close");
            const installBtn = document.getElementById("install-btn");

            const REOPEN_DELAY = 10 * 60 * 1000; // re-show 10 minutes after user closes
            const INITIAL_DELAY = 3000;
            // Built by DetectMobile so it carries the campaign this visit arrived on: an install
            // that came from a campaign is attributed to it instead of appearing out of nowhere.
            const STORE_URL = @json($appInstallUrl ?? '');

            let reopenTimer = null;

            function showBanner() {
                if (!document.hidden) {
                    banner.style.display = "flex";
                }
            }

            function scheduleReopen(delay) {
                if (reopenTimer) clearTimeout(reopenTimer);
                reopenTimer = setTimeout(showBanner, delay);
            }

            const closedAt = parseInt(localStorage.getItem("app_banner_closed_at") || "0");
            const elapsed = Date.now() - closedAt;

            if (closedAt && elapsed < REOPEN_DELAY) {
                banner.style.display = "none";
                scheduleReopen(REOPEN_DELAY - elapsed);
            } else {
                setTimeout(showBanner, INITIAL_DELAY);
            }

            closeBtn.addEventListener("click", function () {
                banner.style.display = "none";
                localStorage.setItem("app_banner_closed_at", Date.now().toString());
                scheduleReopen(REOPEN_DELAY);
            });

            installBtn.addEventListener("click", function () {
                if (!STORE_URL) return;
                window.location.href = STORE_URL;
            });
        });
    </script>
@endif


<script>
    "use strict";


    @if ($errors->any() && trim($__env->yieldPushContent('says_mistakes_itself')) === '')
    @foreach($errors->all() as $error)
    toastr.error(@js(e($error)), null, {
        CloseButton: true,
        ProgressBar: true
    });
    @endforeach
    @endif

    $(document).mouseup(function (e) {
        let container = $(".search-card");
        if (!container.is(e.target) && container.has(e.target).length === 0) {
            container.hide();
        }
    });

    function route_alert(route, message) {
        Swal.fire({
            title: @js(asked(translate('are_you_sure'))),
            text: message,
            type: 'warning',
            showCancelButton: true,
            cancelButtonColor: 'default',
            confirmButtonColor: '{{$web_config['primary_color']}}',
            cancelButtonText: '{{ translate("no")}}',
            confirmButtonText: '{{ translate("yes")}}',
            reverseButtons: true
        }).then((result) => {
            if (result.value) {
                changeByPost(route);
            }
        })
    }

    @php($cookie = $web_config['cookie_setting'] ? json_decode($web_config['cookie_setting']['value'], true):null)
    let cookie_text = @js((string) ($cookie ? $cookie['cookie_text'] : ''));
    let cookie_content = `
        <div class="lk-cookie">
            <div><h2>{{ translate("Your_Privacy_Matter")}}</h2><div class="cookie-text"></div></div>
            <div>
                <button type="button" class="lk-btn is-quiet is-small" id="cookie-reject">{{ translate("no_thanks")}}</button>
                <button type="button" class="lk-btn is-quiet is-small cookie-accept" id="cookie-accept">{{ translate('i_Accept')}}</button>
            </div>
        </div>
    `;
    window.askForConsent = () => $('#cookie-section').html(cookie_content).show().find('.cookie-text').text(cookie_text);
</script>
@if(config('app.mode') == 'demo')
    <script>
        'use strict'
        function checkDemoResetTime() {
            let currentMinute = new Date().getMinutes();
            if (currentMinute > 55 && currentMinute <= 60) {
                $('#demo-reset-warning').addClass('active');
            } else {
                $('#demo-reset-warning').removeClass('active');
            }
        }
        checkDemoResetTime();
        setInterval(checkDemoResetTime, 60000);
    </script>
@endif

{{-- First-party analytics beacon. Held back like the advertising tags and started by consent.js, after the page is there. It reports only what a
     server-side page load cannot see: the filter's pushState navigations, and interactions that never navigate. --}}
@if (config('analytics.enabled', true) && config('analytics.beacon.enabled', true))
    <template data-consent-tags>
        <div id="analytics-beacon" data-endpoint="{{ route('analytics.collect') }}" @if (app(\App\Services\Analytics\WayToTheBasket::class)->isFollowed()) data-follows @endif hidden></div>
        <script src="{{ dynamicAsset(path: 'public/assets/front-end/js/analytics-beacon.js') }}"></script>
    </template>
@endif

@if($__experience)
    @includeUnless(isset($smallShop), 'partials.experience.mobile-nav')
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo/js/signature.js') }}" defer></script>
@endif

@stack('script')
</body>
</html>
