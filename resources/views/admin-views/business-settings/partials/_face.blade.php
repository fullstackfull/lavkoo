{{-- The shop's site in small, in the clothes that stand on this page: every mark in its place, both colours at work. It follows what is chosen before it is saved.
     The look of the site goes before the two colours of this page, so where there is one the site is shown in it, as customers see it. --}}
@use('App\Services\Theme\StorefrontThemeRenderer')
@use('App\Services\Theme\ThemeManager')
@php
    $kept = static fn (string $which): ?string => ($businessSetting[$which]['path'] ?? '') ? getStorageImages(path: $businessSetting[$which], type: 'backend-logo') : null;
    $named = getWebConfig(name: 'company_name');
    $look = app(StorefrontThemeRenderer::class)->publishedGlobalSettings(manager: app(ThemeManager::class))['colors'] ?? [];
    $colours = $look ?: ['primary' => $businessSetting['primary_color'], 'secondary' => $businessSetting['secondary_color']];
@endphp
<section class="k-pane k-night k-face" data-k-face="{{ $look ? 'look' : 'colours' }}" style="--k-one: {{ $colours['primary'] }}; --k-two: {{ $colours['secondary'] }}" aria-label="{{ translate('what_customers_see') }}">
    <i class="k-face__light" aria-hidden="true"></i>
    <div class="k-face__desk" aria-hidden="true">
        <div class="k-face__tabs">
            <span class="k-face__tab"><i class="k-face__icon"><img data-k-mirror-picture="company_fav_icon" src="{{ $kept('fav_icon') }}" alt="" @if (!$kept('fav_icon')) hidden @endif></i><bdi>{{ $named }}</bdi></span>
        </div>
        <div class="k-face__head">
            <img class="k-face__logo" data-k-mirror-picture="company_web_logo" src="{{ $kept('web_logo') }}" alt="" @if (!$kept('web_logo')) hidden @endif>
            <span class="k-face__menu"><i></i><i></i><i></i></span>
            <span class="k-face__seek"><i></i></span>
        </div>
        <div class="k-face__hero">
            <div class="k-face__words"><i></i><i></i><b>{{ translate('buy_now') }}</b></div>
            <div class="k-face__arches"><i></i><i></i><i></i></div>
        </div>
        <div class="k-face__goods">
            @foreach (['bottle_full', 'lipstick_chart', 'gift'] as $thing)
                <span><x-k.scene :name="$thing" :height="46" /><em></em><b>{{ translate('add_to_cart') }}</b></span>
            @endforeach
        </div>
        <div class="k-face__foot">
            <img class="k-face__logo" data-k-mirror-picture="company_footer_logo" src="{{ $kept('footer_logo') }}" alt="" @if (!$kept('footer_logo')) hidden @endif>
            <span class="k-face__menu"><i></i><i></i></span>
            <span class="k-face__stores">
                <b data-k-when="app_store_download_status">App Store</b>
                <b data-k-when="play_store_download_status">Google Play</b>
            </span>
        </div>
    </div>
    <div class="k-phone k-face__phone" aria-hidden="true">
        <div class="k-phone__screen">
            <div class="k-face__top"><img class="k-face__logo" data-k-mirror-picture="company_mobile_logo" src="{{ $kept('mob_logo') }}" alt="" @if (!$kept('mob_logo')) hidden @endif><i></i></div>
            <div class="k-face__opening"><img data-k-mirror-picture="loader_gif" src="{{ $kept('loader_gif') }}" alt="" @if (!$kept('loader_gif')) hidden @endif><i class="k-face__waits"></i></div>
            <div class="k-face__thumbs"><i></i><i></i><i></i><i></i></div>
        </div>
    </div>
    <div class="k-face__said">
        <h2>{{ translate('this_is_how_your_shop_is_seen') }}</h2>
        <p>{{ translate('it_follows_what_you_choose_and_is_saved_with_the_button_below') }}</p>
    </div>
</section>
