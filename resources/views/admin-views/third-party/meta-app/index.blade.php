@extends('layouts.admin.app')

@section('title', translate('Meta_App_Tracking'))

@use('App\Services\Privacy\ConsentRules')
@php
    // The road of a customer through the app; each station is told to Meta or kept.
    $events = [
        'app_open' => ['name' => translate('opens_the_app'), 'icon' => 'smartphone'],
        'complete_registration' => ['name' => translate('makes_an_account'), 'icon' => 'user-plus'],
        'search' => ['name' => translate('looks_for_something'), 'icon' => 'search'],
        'view_content' => ['name' => translate('looks_at_a_product'), 'icon' => 'eye'],
        'add_to_cart' => ['name' => translate('lays_it_in_the_basket'), 'icon' => 'cart'],
        'initiate_checkout' => ['name' => translate('goes_to_pay'), 'icon' => 'card'],
        'purchase' => ['name' => translate('has_bought'), 'icon' => 'receipt'],
    ];
    $savedEvents = $integration?->events ?? [];
    $asksFirst = app(ConsentRules::class)->ofThisShop() === ConsentRules::ASK_FIRST;
    $isTold = $integration?->is_active && filled($integration?->meta_app_id);
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Meta_App_Tracking')">
            <x-slot:actions><a class="k-btn k-btn--secondary" href="{{ route('admin.third-party.analytics-index') }}">{{ translate('Marketing_Tools') }}</a></x-slot:actions>
        </x-k.page-header>
        <x-k.way :label="translate('platform')">
            <x-k.way-to :href="route('admin.meta-app.index', ['app_type' => $appType, 'platform' => 'android'])" :open="$platform === 'android'">Android</x-k.way-to>
            <x-k.way-to :href="route('admin.meta-app.index', ['app_type' => $appType, 'platform' => 'ios'])" :open="$platform === 'ios'">iOS</x-k.way-to>
        </x-k.way>

        <form action="{{ route('admin.meta-app.store') }}" method="POST">
            @csrf
            <input type="hidden" name="app_type" value="{{ $appType }}">
            <input type="hidden" name="platform" value="{{ $platform }}">

            <section class="k-pane k-night k-stage k-wayfare" aria-labelledby="k-wayfare-name">
                <div class="k-wayfare__head">
                    <div>
                        <h2 id="k-wayfare-name">{{ translate('what_the_app_tells_meta_about_a_customers_way') }}</h2>
                        <p>{{ $isTold ? translate('an_app_built_to_measure_for_meta_sends_every_lit_station_any_other_app_sends_nothing') : translate('nothing_is_told_now_the_stations_are_kept_for_later') }}</p>
                    </div>
                    <label class="k-wayfare__switch"><span>{{ translate('Enable_Meta_App_Tracking') }}</span>
                        <span class="switcher"><input class="switcher_input" type="checkbox" name="is_active" value="1" {{ $integration?->is_active ? 'checked' : '' }}><span class="switcher_control"></span></span>
                    </label>
                </div>
                <ol class="k-wayfare__stations" aria-label="{{ translate('App_Events') }}">
                    @foreach ($events as $key => $event)
                        <li><label><input type="checkbox" name="events[{{ $key }}]" value="1" {{ !empty($savedEvents[$key]) ? 'checked' : '' }}><span class="k-wayfare__stop"><x-k.icon :name="$event['icon']" :size="22" /></span><b>{{ $event['name'] }}</b></label></li>
                    @endforeach
                </ol>
            </section>
            <p class="k-note">{{ translate('this_page_cannot_see_which_app_your_customers_hold_ask_whoever_builds_it_whether_it_measures_for_meta') }}. {{ $asksFirst ? translate('visitors_are_asked_first_here_so_nothing_is_sent_from_an_app_that_has_not_brought_their_yes') : translate('what_you_choose_here_reaches_the_app_the_next_time_it_starts') }}.</p>

            <div class="k-sheet">
                <x-k.part :title="translate('the_app_as_meta_knows_it')" :lead="translate('Configure_Meta_SDK_settings_and_choose_which_app_events_should_be_sent_to_Meta.')">
                    <x-k.line :label="translate('Meta_App_ID')" for="meta-app-id">
                        <input type="text" id="meta-app-id" dir="ltr" inputmode="numeric" name="meta_app_id" class="form-control" value="{{ old('meta_app_id', $integration?->meta_app_id) }}" placeholder="123456789012345">
                    </x-k.line>
                    <x-k.line :label="translate('Meta_Client_Token')" for="meta-client-token">
                        <div class="input-group" dir="ltr">
                            <input type="password" id="meta-client-token" autocomplete="off" name="client_token" class="form-control" value="{{ app(\App\Services\Settings\MaskedCredentials::class)->shown(key: 'client_token', value: $integration?->client_token) }}">
                            <div class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                        </div>
                    </x-k.line>
                    @if($platform === 'android')
                        <x-k.line :label="translate('Android_Package_Name')" for="meta-package">
                            <input type="text" id="meta-package" dir="ltr" name="package_name" class="form-control" value="{{ old('package_name', $integration?->package_name) }}" placeholder="com.example.app">
                        </x-k.line>
                    @endif
                    @if($platform === 'ios')
                        <x-k.line :label="translate('iOS_Bundle_ID')" for="meta-bundle">
                            <input type="text" id="meta-bundle" dir="ltr" name="bundle_id" class="form-control" value="{{ old('bundle_id', $integration?->bundle_id) }}" placeholder="com.example.app">
                        </x-k.line>
                    @endif
                </x-k.part>
                <x-k.step-up id="meta-app" action="credential_change" />
                <x-k.save><button type="submit" class="k-btn k-btn--primary">{{ translate('Save') }}</button></x-k.save>
            </div>
        </form>
    </div>
@endsection
