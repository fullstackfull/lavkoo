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
<x-k.part :title="translate('catalog_and_import')">
    <x-k.line :label="translate('catalog_product_type')" for="catalog_product_type" :hint="translate('catalog_product_type_help')"><input class="form-control" id="catalog_product_type" name="catalog_product_type" value="{{ old('catalog_product_type', $config->string('catalog_product_type', 'local')) }}"></x-k.line>
    <x-k.line :label="translate('catalog_category_filter')" for="catalog_category_id"><input class="form-control" id="catalog_category_id" name="catalog_category_id" value="{{ old('catalog_category_id', $config->string('catalog_category_id')) }}"></x-k.line>
    <x-k.line :label="translate('store_category_for_imports')" for="default_category_id"><select class="form-select" id="default_category_id" name="default_category_id">
        <option value="">{{ translate('select_category') }}</option>
        @foreach ($importCategories as $category)
            <option value="{{ $category->id }}" @selected((int) old('default_category_id', $config->get('default_category_id')) === (int) $category->id)>{{ $category->name }}</option>
        @endforeach
    </select></x-k.line>
    <x-k.line :label="translate('pull_selected_products')" for="product_sync_enabled" kind="switch"><input type="hidden" name="product_sync_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="product_sync_enabled" name="product_sync_enabled" value="1" @checked(old('product_sync_enabled', $config->bool('product_sync_enabled')))></x-k.line>
    <x-k.line :label="translate('product_sync_interval_minutes')" for="product_sync_interval_minutes" :hint="translate('sync_interval_help')"><input class="form-control" id="product_sync_interval_minutes" name="product_sync_interval_minutes" value="{{ old('product_sync_interval_minutes', $config->int('product_sync_interval_minutes', 30)) }}" type="number" min="5" max="1440"></x-k.line>
    <x-k.line :label="translate('import_into_store_automatically')" for="import_enabled" :hint="translate('import_needs_verified_map')" kind="switch"><input type="hidden" name="import_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="import_enabled" name="import_enabled" value="1" @checked(old('import_enabled', $config->bool('import_enabled')))></x-k.line>
    <x-k.line :label="translate('publish_on_import')" for="publish_on_import" :hint="translate('publish_on_import_help')" kind="switch"><input type="hidden" name="publish_on_import" value="0"><input class="k-switch" type="checkbox" role="switch" id="publish_on_import" name="publish_on_import" value="1" @checked(old('publish_on_import', $config->bool('publish_on_import')))></x-k.line>
    <x-k.line :label="translate('update_content_on_sync')" for="update_content_on_sync" kind="switch"><input type="hidden" name="update_content_on_sync" value="0"><input class="k-switch" type="checkbox" role="switch" id="update_content_on_sync" name="update_content_on_sync" value="1" @checked(old('update_content_on_sync', $config->bool('update_content_on_sync')))></x-k.line>
    <x-k.line :label="translate('follow_m5azn_stock')" for="inventory_sync_enabled" kind="switch"><input type="hidden" name="inventory_sync_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="inventory_sync_enabled" name="inventory_sync_enabled" value="1" @checked(old('inventory_sync_enabled', $config->bool('inventory_sync_enabled')))></x-k.line>
    <x-k.line :label="translate('inventory_sync_interval_minutes')" for="inventory_sync_interval_minutes"><input class="form-control" id="inventory_sync_interval_minutes" name="inventory_sync_interval_minutes" value="{{ old('inventory_sync_interval_minutes', $config->int('inventory_sync_interval_minutes', 30)) }}" type="number" min="5" max="1440"></x-k.line>
</x-k.part>
<x-k.part :title="translate('pricing')" :lead="translate('m5azn_margin_limitation')">
    <x-k.line :label="translate('price_policy')" for="price_policy" :hint="translate('price_policy_help')"><select class="form-select" id="price_policy" name="price_policy">
        <option value="store_controlled" @selected(old('price_policy', $config->string('price_policy', 'store_controlled')) === 'store_controlled')>{{ translate('price_policy_store_controlled') }}</option>
        <option value="supplier_retail" @selected(old('price_policy', $config->string('price_policy')) === 'supplier_retail')>{{ translate('price_policy_supplier_retail') }}</option>
    </select></x-k.line>
    <x-k.line :label="translate('minimum_margin_percent')" for="min_margin_percent"><input class="form-control" id="min_margin_percent" name="min_margin_percent" value="{{ old('min_margin_percent', $config->get('min_margin_percent', 0)) }}" type="number" min="0"></x-k.line>
</x-k.part>
<x-k.part :title="translate('order_responses')">
    <x-k.line :label="translate('order_response_reference_path')" for="order_response_reference_path" :hint="translate('order_response_reference_path_help')"><input class="form-control" id="order_response_reference_path" name="order_response_reference_path" value="{{ old('order_response_reference_path', $config->string('order_response_reference_path')) }}" placeholder="data.id"></x-k.line>
    <x-k.line :label="translate('status_map') . ' (JSON)'" for="status_map" :hint="translate('status_map_help')" kind="whole"><textarea class="form-control font-monospace" dir="ltr" rows="3" id="status_map" name="status_map" placeholder='{"shipped":"in_transit","delivered":"delivered"}'>{{ old('status_map', json_encode($config->get('status_map', []) ?: new stdClass, JSON_UNESCAPED_UNICODE)) }}</textarea></x-k.line>
</x-k.part>
