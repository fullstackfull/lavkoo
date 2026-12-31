{{-- Every advertising tag of the shop, held in a template: a browser asks nobody for what stands in one. consent.js starts what every template[data-consent-tags]
     of the page holds after the page is there, once the visitor and the rule of the shop's country allow it. A visitor who said no is not even sent these. --}}
@use('App\Services\Advertising\AdEvents')
@use('App\Services\Analytics\Support\AnalyticsPolicy')
@use('App\Services\Analytics\Support\PrivacyGate')
@use('App\Services\Privacy\ConsentRules')
@use('App\Services\Profiles\Credit\OpenedLink')
@php
    $__gate = app(PrivacyGate::class);
    $__isAskedNotToTrack = $__gate->reason(request()) === 'do_not_track';
    $__isKeptBack = $__gate->keepsTagsBack(request());
    $__isMeasured = app(AnalyticsPolicy::class)->enabled();
    $__hasTags = config('app.mode') === 'demo' || getWebConfig(name: 'sharethis_property_id') || collect($web_config['analytic_scripts'] ?? [])->contains(static fn ($tag): bool => (bool) $tag['script_id']);
    $__opened = requestString(OpenedLink::WAITS_AS);
    $__asks = !$__isAskedNotToTrack && ($__isMeasured || $__hasTags) && app(ConsentRules::class)->ofThisShop() !== ConsentRules::DO_NOT_ASK;
@endphp
<template id="consent" data-consent-tags data-asks="{{ (int) $__asks }}" data-starts="{{ (int) $__gate->allows(request()) }}" data-kept-back="{{ (int) $__isKeptBack }}" data-days="{{ PrivacyGate::DAYS_AN_ANSWER_IS_KEPT }}"@if (preg_match('/^[a-z0-9]{4,24}$/D', $__opened) === 1) data-opened="{{ url(config('analytics.campaigns.path', 'go') . '/' . $__opened) }}"@endif
    data-question="{{ translate('may_we_count_your_visit_and_show_you_our_offers_on_other_sites_too_the_shop_works_the_same_with_a_no_and_you_can_change_your_answer_at_the_foot_of_any_page') }}">
@unless ($__isKeptBack)
    @include('system-partials._analytics_script')
    @includeWhen(app(AdEvents::class)->areTold(), 'system-partials._ad-events')
@endunless
</template>
<script src="{{ dynamicAsset(path: 'public/assets/front-end/js/consent.js') }}" defer></script>
