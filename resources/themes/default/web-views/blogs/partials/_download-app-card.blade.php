<?php
    $downloadAppStatus = getWebConfig(name: 'blog_feature_download_app_status') ?? 0;
    $appTitleData = getWebConfig(name: 'blog_feature_download_app_title') ?? [];
    $appSubTitleData = getWebConfig(name: 'blog_feature_download_app_subtitle') ?? [];
    $googleStoreLink = getWebConfig(name: 'download_app_google_store') ?? [];
    $appleStoreLink = getWebConfig(name: 'download_app_apple_store') ?? [];
    $downloadSectionData = [
        'title' => $appTitleData[getDefaultLanguage()] ?? ($appTitleData['en'] ?? ''),
        'subtitle' => $appSubTitleData[getDefaultLanguage()] ?? ($appSubTitleData['en'] ?? ''),
        'google_app_button' => getWebConfig(name: 'blog_feature_download_google_app_button_status') && (!empty($googleStoreLink) && $googleStoreLink['status'] && $googleStoreLink['link']) ? $googleStoreLink['link'] : '',
        'apple_app_button' => getWebConfig(name: 'blog_feature_download_apple_app_button_status') && (!empty($appleStoreLink) && $appleStoreLink['status'] && $appleStoreLink['link']) ? $appleStoreLink['link'] : '',
        'app_icon' => getWebConfig(name: 'blog_feature_download_app_icon'),
        'app_background' => getWebConfig(name: 'blog_feature_download_app_background'),
    ];
    $cardShowAble = 0;
    if ($downloadAppStatus && (
        isset($downloadSectionData['app_icon']['path']) ||
        !empty($downloadSectionData['title']) ||
        !empty($downloadSectionData['subtitle']) ||
        !empty($downloadSectionData['google_app_button']) ||
        !empty($downloadSectionData['apple_app_button'])
        )
    ) {
        $cardShowAble = 1;
    }
?>

@if ($cardShowAble && isset($blogPlatform) && $blogPlatform == 'web')
    <section class="lk-journal__app" data-lk-scheme="dark" @isset($downloadSectionData['app_background']['path']) data-bg-img="{{ $downloadSectionData['app_background']['path'] }}" @endisset>
        @isset($downloadSectionData['app_icon']['path'])<img width="64" height="64" src="{{ $downloadSectionData['app_icon']['path'] }}" alt="" loading="lazy">@endisset
        <h2>{{ $downloadSectionData['title'] }}</h2>
        <p>{!! $downloadSectionData['subtitle'] !!}</p>
        @if ($downloadSectionData['google_app_button'])
            <a href="{{ $downloadSectionData['google_app_button'] }}" target="_blank" rel="noopener"><img width="22" height="22" src="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/play-store.svg') }}" alt="">{{ translate('Google_Play') }}</a>
        @endif
        @if ($downloadSectionData['apple_app_button'])
            <a href="{{ $downloadSectionData['apple_app_button'] }}" target="_blank" rel="noopener"><img width="22" height="22" src="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/apple-store.svg') }}" alt="">{{ translate('App_Store') }}</a>
        @endif
    </section>
@endif
