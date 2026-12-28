@extends('layouts.admin.app')

@section('title', translate('google_map_apis'))

@php
    $isOn = getWebConfig(name: 'map_api_status') == 1;
    $drawsTheMap = filled($mapAPIKey);
    $findsAddresses = filled($mapAPIKeyServer);
    // Google is asked for a map only when there is a key to ask it with; without one the page stays with its own drawing.
    $canBeTried = $isOn && $drawsTheMap;
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Google_Map_API')">
            @if ($canBeTried)
                <x-slot:actions>
                    <button type="button" class="k-btn k-btn--primary" data-bs-toggle="modal" data-bs-target="#mapViewModal"><x-k.icon name="pin" :size="16" />{{ translate('Test_Map_View') }}</button>
                </x-slot:actions>
            @endif
        </x-k.page-header>
        @include('admin-views.third-party._third-party-others-menu')

        <form action="{{ config('app.mode') != 'demo' ? route('admin.third-party.map-api') : 'javascript:' }}"
            method="POST" enctype="multipart/form-data" id="google-map-api-status-form" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate>
            @csrf
            <section @class(['k-pane', 'k-night', 'k-atlas', 'is-on' => $canBeTried]) aria-labelledby="k-atlas-name">
                @include('admin-views.third-party.map-api._drawn-map')
                <div class="k-atlas__card">
                    <div class="k-atlas__switch">
                        <h2 id="k-atlas-name" @class(['is-bad' => $isOn && ! $drawsTheMap])>
                            @if (! $isOn) {{ translate('the_map_is_folded') }}
                            @elseif ($drawsTheMap) {{ translate('the_map_is_open_to_customers') }}
                            @else {{ translate('the_map_is_on_but_has_no_key') }}
                            @endif
                        </h2>
                        <x-k.step-up id="map-key-switch" action="credential_change" form="google-map-api-status-form" dialog />
                        <label class="switcher" for="map-api-status-id">
                            <input
                        class="switcher_input custom-modal-plugin"
                        type="checkbox" value="1" name="status"
                        id="map-api-status-id"
                        {{ $mapAPIStatus && $mapAPIStatus['value'] == 1 ? 'checked':''}}
                        data-modal-type="input-change-form"
                        data-modal-form="#google-map-api-status-form"
                        data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/delivery-available-country-on.png') }}"
                        data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/delivery-available-country-off.png') }}"
                        data-on-title = "{{translate('want_to_turn_ON_map').'?'}}"
                        data-off-title = "{{translate('want_to_turn_OFF_map').'?'}}"
                        data-on-message = "<p>{{translate('if_enabled,map_will_be_available_in_the_system')}}</p>"
                        data-off-message = "<p>{{translate('if_enabled,map_will_be_hidden_from_the_system')}}</p>"
                        data-on-button-text="{{ translate('turn_on') }}"
                        data-off-button-text="{{ translate('turn_off') }}">
                            <span class="switcher_control"></span>
                        </label>
                    </div>
                    <p>{{ $canBeTried ? translate('fill-up_google_apis_credentials_to_setup_&_active_google_map_integration_to_your_system') : translate('without_configuring_this_section_map_functionality_will_not_work_properly_thusthe_whole_system_will_not_work_as_it_planned') }}.</p>
                </div>
                <p @class(['k-atlas__tag', 'k-atlas__tag--find', 'is-lit' => $isOn && $findsAddresses])><x-k.icon name="search" :size="15" />{{ translate('finds_the_address_that_is_typed') }}</p>
                <p @class(['k-atlas__tag', 'k-atlas__tag--pin', 'is-lit' => $isOn && $drawsTheMap])>{{ translate('draws_the_map_and_its_pin') }}</p>
            </section>

            <div class="k-legs">
                <div class="k-leg">
                    <header><x-k.scene name="pin" :height="54" /><div><h3>{{ translate('the_key_of_the_shop_window') }}</h3><p @class(['k-leg__state', 'is-good' => $drawsTheMap])>{{ $drawsTheMap ? translate('the_key_is_here') : translate('no_key_yet') }}</p></div></header>
                    <x-k.field :label="translate('map_api_key') . ' (' . translate('client') . ')'" for="map-key-client" required>
                        <input type="text" id="map-key-client" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="map_api_key" data-required-msg="{{translate('map_api_key_field_is_required')}}" value="{{ showDemoModeInputValue(value: $mapAPIKey) }}" required>
                    </x-k.field>
                    <p class="k-leg__rule">{{ translate('client_key_should_have_enable_map') }} <b>{{ translate('javascript_API') }}</b> {{ translate('and_you_can_restrict_it_with_http_refer') }}.</p>
                </div>
                <div class="k-leg">
                    <header><x-k.scene name="search_none" :height="54" /><div><h3>{{ translate('the_key_of_the_back_room') }}</h3><p @class(['k-leg__state', 'is-good' => $findsAddresses])>{{ $findsAddresses ? translate('the_key_is_here') : translate('no_key_yet') }}</p></div></header>
                    <x-k.field :label="translate('map_api_key') . ' (' . translate('server') . ')'" for="map-key-server" required>
                        <input type="text" id="map-key-server" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="map_api_key_server" data-required-msg="{{translate('map_api_key_field_is_required')}}" value="{{ showDemoModeInputValue(value: app(\App\Services\Settings\MaskedCredentials::class)->shown(key: 'map_api_key_server', value: $mapAPIKeyServer)) }}" required>
                    </x-k.field>
                    <p class="k-leg__rule"><b>{{ translate('Server_Key') }}</b> {{ translate('should_have_enable_place_api_key_and_you_can_restrict_it_with_ip_you_can_use_same_api_for_both_field_without_any_restrictions') }}.</p>
                </div>
            </div>
            <x-k.step-up id="map-key" action="credential_change" />
            <x-k.save>
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>

    @if ($canBeTried)
        @php $middle = getWebConfig(name: 'default_location') ?: []; $lat = $middle['lat'] ?? '-33.8688'; $lng = $middle['lng'] ?? '151.2195'; @endphp
        <x-k.dialog id="mapViewModal" size="wide" :title="translate('Map_View')">
            <div class="modal-body k-atlas-try">
                <input id="map-pac-input" class="form-control" title="{{ translate('search_your_location_here') }}" type="text" placeholder="{{ translate('search_here') }}">
                <div id="location-map-canvas"></div>
                <dl class="k-atlas-try__place" dir="ltr">
                    <div><dt>Lat</dt><dd class="k-num" id="get-default-latitude" data-latitude="{{ $lat }}">{{ $lat }}</dd></div>
                    <div><dt>Long</dt><dd class="k-num" id="get-default-longitude" data-longitude="{{ $lng }}">{{ $lng }}</dd></div>
                </dl>
                <input type="hidden" id="latitude" name="latitude" value="{{ $lat }}">
                <input type="hidden" id="longitude" name="longitude" value="{{ $lng }}">
            </div>
        </x-k.dialog>
    @endif

    @include("layouts.admin.partials.offcanvas._google-map-api")
@endsection

@push('script')
    @if ($canBeTried)
        <script src="https://maps.googleapis.com/maps/api/js?key={{ getWebConfig('map_api_key') }}&callback=googleMapInitialize&loading=async&libraries=places&v=3.56"
                defer>
        </script>
    @endif
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/general-page.js') }}"></script>
@endpush
