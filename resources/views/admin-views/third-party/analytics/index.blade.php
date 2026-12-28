@extends('layouts.admin.app')

@section('title', translate('analytics_Script'))

@php
    // The houses that count the visits of the shop, in the order most shops use them.
    $tools = [
        ['type' => 'google_analytics', 'slug' => 'google-analytics', 'name' => translate('Google_Analytics'), 'mark' => 'google.svg', 'sign' => 'chart', 'guide' => 'modalForGoogleAnalytics',
            'on' => translate('turn_on_google_analytics'), 'off' => translate('turn_off_google_analytics'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_google_analytics')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_google_analytics')),
            'label' => translate('Google_Analytics_Measurement_ID'), 'ask' => translate('Enter_the_GA_Measurement_ID')],
        ['type' => 'google_tag_manager', 'slug' => 'google-tag-manager', 'name' => translate('Google_Tag_Manager'), 'mark' => 'google.svg', 'sign' => 'tag', 'guide' => 'modalForGoogleTagManager',
            'on' => translate('turn_on_google_tag_manager'), 'off' => translate('turn_off_google_tag_manager'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_google_tag_manager')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_google_tag_manager')),
            'label' => translate('Google_Tag_Manager_Container_ID'), 'ask' => translate('enter_the_GTM_Container_ID')],
        ['type' => 'meta_pixel', 'slug' => 'meta-pixel', 'name' => translate('Meta_Pixel'), 'mark' => 'facebook.svg', 'guide' => 'modalForFacebookMeta',
            'on' => translate('turn_on_meta_pixel'), 'off' => translate('turn_off_meta_pixel'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_meta_pixel')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_meta_pixel')),
            'label' => translate('Meta_Pixel_ID'), 'ask' => translate('Enter_the_Meta_Pixel_ID')],
        ['type' => 'snapchat_tag', 'slug' => 'snapchat-tag', 'name' => translate('Snapchat_Pixel'), 'mark' => 'snapchat.svg', 'guide' => 'modalForSnapchatPixel',
            'on' => translate('turn_on_Snapchat_Pixel'), 'off' => translate('Turn_Off_Snapchat_Pixel'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_Snapchat_pixel')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_Snapchat_pixel')),
            'label' => translate('Snap_Pixel_ID'), 'ask' => translate('Enter_the_Snap_Pixel_ID')],
        ['type' => 'tiktok_tag', 'slug' => 'tiktok-tag', 'name' => translate('TikTok_Pixel'), 'mark' => 'tiktok.svg', 'guide' => 'modalForTikTokPixel',
            'on' => translate('Turn_ON_Tiktok_Pixel'), 'off' => translate('Turn_OFF_Tiktok_Pixel'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_Tiktok_pixel')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_Tiktok_pixel')),
            'label' => translate('TikTok_Pixel_ID'), 'ask' => translate('Enter_the_TikTok_Pixel_ID')],
        ['type' => 'linkedin_insight', 'slug' => 'linkedin-insight', 'name' => translate('LinkedIn_Insight_Tag'), 'mark' => 'linkedin.svg', 'guide' => 'modalForLinkedInInsight',
            'on' => translate('turn_on_linkedin_insight'), 'off' => translate('turn_off_linkedin_insight'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_linkedin_insight')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_linkedin_insight')),
            'label' => translate('Linkedin_insight_tag_id'), 'ask' => translate('Enter_Linkedin_insight_tag_id')],
        ['type' => 'pinterest_tag', 'slug' => 'pinterest-tag', 'name' => translate('Pinterest_Pixel'), 'mark' => 'pinterest.svg', 'guide' => 'modalForPinterestPixel',
            'on' => translate('turn_on_pinterest_pixel'), 'off' => translate('turn_off_pinterest_pixel'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_pinterest_pixel')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_pinterest_pixel')),
            'label' => translate('Pinterest_Tag_ID'), 'ask' => translate('Enter_the_Pinterest_Tag_ID')],
        ['type' => 'twitter_tag', 'slug' => 'twitter-tag', 'name' => translate('X') . ' (' . translate('Twitter') . ') ' . translate('Pixel'), 'mark' => 'twitter.svg', 'guide' => 'modalForTwitterPixel',
            'on' => translate('turn_on_twitter_pixel'), 'off' => translate('turn_off_twitter_pixel'), 'sureOn' => asked(translate('are_you_sure_to_turn_on_the_Twitter_pixel')), 'sureOff' => asked(translate('are_you_sure_to_turn_off_the_Twitter_pixel')),
            'label' => translate('Pixel_ID'), 'ask' => translate('Enter_the_Pixel_ID')],
    ];
    $isOn = fn (string $type): bool => ($analyticsData[$type] ?? null)?->is_active == 1;
    $hasId = fn (string $type): bool => filled(($analyticsData[$type] ?? null)?->script_id);
    $counting = count(array_filter($tools, fn (array $tool): bool => $isOn($tool['type']) && $hasId($tool['type'])));
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Marketing_Tools')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.meta-app.index') }}"><x-k.icon name="smartphone" :size="16" />{{ translate('Meta_App_Tracking') }}</a>
                <button type="button" class="k-btn k-btn--ghost" data-bs-toggle="modal" data-bs-target="#getInformationModal"><x-k.icon name="help" :size="16" />{{ translate('step_by_step_guide') }}</button>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party.analytics._market-choice')

        <section class="k-pane k-night k-counted" aria-labelledby="k-counted-name">
            <div class="k-counted__shop"><x-k.scene name="door_open" :height="150" /></div>
            <div class="k-counted__said">
                <h2 id="k-counted-name">{{ $counting ? translate('houses_that_count_the_visits') : translate('no_house_counts_the_visits') }}@if ($counting): <b class="k-num">{{ $counting }}</b>@endif</h2>
                <p>{{ translate('in_this_page_you_can_add_credentials_to_show_your_analytics_on_the_platform_make_sure_fill_with_proper_data_other_wise_you_can_not_see_the_analytics_properly') }}</p>
            </div>
            <ul class="k-counted__houses">
                @foreach ($tools as $tool)
                    <li @class(['is-lit' => $isOn($tool['type']) && $hasId($tool['type'])])><a href="#tool-{{ $tool['slug'] }}" title="{{ $tool['name'] }}"><img src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/svg/' . $tool['mark']) }}" alt="{{ $tool['name'] }}">@isset($tool['sign'])<x-k.icon :name="$tool['sign']" :size="14" />@endisset</a></li>
                @endforeach
            </ul>
        </section>

        <div class="k-tools">
            @foreach ($tools as $tool)
                @include('admin-views.third-party.analytics._tool', ['tool' => $tool, 'script' => $analyticsData[$tool['type']] ?? null])
            @endforeach
        </div>
    </div>

    @include("admin-views.third-party.analytics._information-modal")
    @include("admin-views.third-party.analytics._google-analytics-modal")
    @include("admin-views.third-party.analytics._google-tag-manager-modal")
    @include("admin-views.third-party.analytics._linkedin-insight-modal")
    @include("admin-views.third-party.analytics._facebook-meta-pixel-modal")
    @include("admin-views.third-party.analytics._pinterest-tag-modal")
    @include("admin-views.third-party.analytics._snapchat-tag-modal")
    @include("admin-views.third-party.analytics._tiktok-tag-modal")
    @include("admin-views.third-party.analytics._twitter-modal")

    @include("layouts.admin.partials.offcanvas._analytics-setup")
@endsection
