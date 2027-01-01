{{-- M5AZN specific settings, one chapter for each thing it is told. Variables from provider.blade.php: $config, $secrets, $secretField, $importCategories, $homeCountry, $page. --}}
<x-k.part :title="translate('its_way_in')" :lead="translate('fulfillment_api_credentials_help')">
    <x-k.line :label="translate('m5azn_seller_email')" for="email"><input class="form-control" type="text" id="email" name="email" autocomplete="off" placeholder="{{ $secretField('email') }}">
        @if ($secrets['email'] ?? false)<label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="clear_secrets[]" value="email">{{ translate('clear_stored_value') }}</label>@endif</x-k.line>
    <x-k.line :label="translate('m5azn_seller_password')" for="password"><input class="form-control" type="password" id="password" name="password" autocomplete="new-password" placeholder="{{ $secretField('password') }}">
        @if ($secrets['password'] ?? false)<label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="clear_secrets[]" value="password">{{ translate('clear_stored_value') }}</label>@endif</x-k.line>
</x-k.part>
<x-k.part :title="translate('how_we_introduce_ourselves')">
    @include('admin-views.fulfillment.partials._storefront-country-field')
    <x-k.line :label="translate('platform_name_sent_to_m5azn')" for="platform_name"><input class="form-control" id="platform_name" name="platform_name" value="{{ old('platform_name', $config->string('platform_name')) }}"></x-k.line>
    <x-k.line :label="translate('country_code')" for="country_code"><input class="form-control" id="country_code" name="country_code" value="{{ old('country_code', $config->string('country_code', $homeCountry['code'])) }}" maxlength="2"></x-k.line>
    <x-k.line :label="translate('country_name')" for="country_name"><input class="form-control" id="country_name" name="country_name" value="{{ old('country_name', $config->string('country_name', (string) $homeCountry['name'])) }}"></x-k.line>
    <x-k.line :label="translate('api_language')" for="language"><select class="form-select" id="language" name="language">@foreach (['en', 'ar'] as $lang)<option value="{{ $lang }}" @selected(old('language', $config->string('language', 'en')) === $lang)>{{ $lang }}</option>@endforeach</select></x-k.line>
    <x-k.line label="X-Device" for="device"><input class="form-control" id="device" name="device" value="{{ old('device', $config->string('device', 'Android')) }}"></x-k.line>
    <x-k.line label="X-Api" for="api_version"><input class="form-control" id="api_version" name="api_version" value="{{ old('api_version', $config->string('api_version', '1.0')) }}"></x-k.line>
    <x-k.line label="X-Version" for="app_version"><input class="form-control" id="app_version" name="app_version" value="{{ old('app_version', $config->string('app_version', '1.0')) }}"></x-k.line>
</x-k.part>
@include('admin-views.fulfillment.partials._m5azn-import-fields')
<x-k.part :title="translate('order_responses')">
    <x-k.line :label="translate('order_response_reference_path')" for="order_response_reference_path" :hint="translate('order_response_reference_path_help')"><input class="form-control" id="order_response_reference_path" name="order_response_reference_path" value="{{ old('order_response_reference_path', $config->string('order_response_reference_path')) }}" placeholder="data.id"></x-k.line>
    <x-k.line :label="translate('status_map') . ' (JSON)'" for="status_map" :hint="translate('status_map_help')" kind="whole"><textarea class="form-control font-monospace" dir="ltr" rows="3" id="status_map" name="status_map" placeholder='{"shipped":"in_transit","delivered":"delivered"}'>{{ old('status_map', json_encode($config->get('status_map', []) ?: new stdClass, JSON_UNESCAPED_UNICODE)) }}</textarea></x-k.line>
</x-k.part>
