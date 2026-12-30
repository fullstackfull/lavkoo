{{-- Torod Point specific settings, one chapter for each thing it is told. Variables from provider.blade.php: $config, $secrets, $secretField, $defaultCompanyId, $page. --}}
@php use App\Services\Storefront\HomeCountry; @endphp
<x-k.part :title="translate('fulfillment_api_credentials')" :lead="translate('fulfillment_api_credentials_help')">
    <x-k.line :label="translate('company_id')" for="company_id" :hint="$defaultCompanyId !== null ? translate('company_id_help') . ' ' . $defaultCompanyId : null"><input class="form-control" id="company_id" name="company_id" inputmode="numeric" value="{{ old('company_id', $config->string('company_id')) }}" placeholder="{{ $defaultCompanyId }}"></x-k.line>
    <x-k.line :label="translate('username')" for="fulfillment_username"><input class="form-control" id="fulfillment_username" name="fulfillment_username" autocomplete="off" placeholder="{{ $secretField('fulfillment_username') }}">
        @if ($secrets['fulfillment_username'] ?? false)<label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="clear_secrets[]" value="fulfillment_username">{{ translate('clear_stored_value') }}</label>@endif</x-k.line>
    <x-k.line :label="translate('password')" for="fulfillment_password"><input class="form-control" type="password" id="fulfillment_password" name="fulfillment_password" autocomplete="new-password" placeholder="{{ $secretField('fulfillment_password') }}">
        @if ($secrets['fulfillment_password'] ?? false)<label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="clear_secrets[]" value="fulfillment_password">{{ translate('clear_stored_value') }}</label>@endif</x-k.line>
</x-k.part>
<x-k.part :title="translate('lastmile_api_credentials')" :lead="translate('lastmile_api_credentials_help')">
    <x-k.line :label="translate('lastmile_api_base_url')" for="lastmile_base_url"><input class="form-control" type="url" dir="ltr" id="lastmile_base_url" name="lastmile_base_url" value="{{ old('lastmile_base_url', $config->string('lastmile_base_url')) }}"></x-k.line>
    <x-k.line :label="translate('email')" for="lastmile_email"><input class="form-control" id="lastmile_email" name="lastmile_email" autocomplete="off" placeholder="{{ $secretField('lastmile_email') }}">
        @if ($secrets['lastmile_email'] ?? false)<label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="clear_secrets[]" value="lastmile_email">{{ translate('clear_stored_value') }}</label>@endif</x-k.line>
    <x-k.line :label="translate('password')" for="lastmile_password"><input class="form-control" type="password" id="lastmile_password" name="lastmile_password" autocomplete="new-password" placeholder="{{ $secretField('lastmile_password') }}">
        @if ($secrets['lastmile_password'] ?? false)<label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="clear_secrets[]" value="lastmile_password">{{ translate('clear_stored_value') }}</label>@endif</x-k.line>
</x-k.part>
<x-k.part :title="translate('warehouse_orders')">
    @include('admin-views.fulfillment.partials._storefront-country-field')
    <x-k.line :label="translate('receiver_phone_format')" for="phone_format"><select class="form-select" id="phone_format" name="phone_format">
        <option value="international_00" @selected(old('phone_format', $config->string('phone_format', 'international_00')) === 'international_00')>00{{ HomeCountry::diallingCode() . HomeCountry::numberLike(hidden: 'X') }}</option>
        <option value="local" @selected(old('phone_format', $config->string('phone_format')) === 'local')>{{ HomeCountry::nationalNumberLike(hidden: 'X') }}</option>
    </select></x-k.line>
    <x-k.line :label="translate('default_parcel_weight_kg')" for="default_weight_kg"><input class="form-control" id="default_weight_kg" name="default_weight_kg" value="{{ old('default_weight_kg', $config->get('default_weight_kg', 1)) }}" type="number" step="0.1" min="0"></x-k.line>
    <x-k.line :label="translate('cost_field_carries')" for="cost_source" :hint="translate('cost_field_help')"><select class="form-select" id="cost_source" name="cost_source">
        @foreach (['omit', 'shipping_fee', 'items_total'] as $source)<option value="{{ $source }}" @selected(old('cost_source', $config->string('cost_source', 'omit')) === $source)>{{ translate('cost_source_' . $source) }}</option>@endforeach
    </select></x-k.line>
    <x-k.line :label="translate('cod_collection_method_value')" for="cod_collection_method" :hint="translate('cod_collection_method_help')"><input class="form-control" id="cod_collection_method" name="cod_collection_method" value="{{ old('cod_collection_method', $config->string('cod_collection_method')) }}"></x-k.line>
    <x-k.line :label="translate('order_response_reference_path')" for="order_response_reference_path" :hint="translate('order_response_reference_path_help')"><input class="form-control" id="order_response_reference_path" name="order_response_reference_path" value="{{ old('order_response_reference_path', $config->string('order_response_reference_path')) }}" placeholder="barcode"></x-k.line>
</x-k.part>
<x-k.part :title="translate('products_and_stock')">
    <x-k.line :label="translate('read_warehouse_products')" for="product_sync_enabled" kind="switch"><input type="hidden" name="product_sync_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="product_sync_enabled" name="product_sync_enabled" value="1" @checked(old('product_sync_enabled', $config->bool('product_sync_enabled')))></x-k.line>
    <x-k.line :label="translate('product_sync_interval_minutes')" for="product_sync_interval_minutes" :hint="translate('sync_interval_help')"><input class="form-control" id="product_sync_interval_minutes" name="product_sync_interval_minutes" value="{{ old('product_sync_interval_minutes', $config->int('product_sync_interval_minutes', 30)) }}" type="number" min="5" max="1440"></x-k.line>
    <x-k.line :label="translate('allow_pushing_products_to_warehouse')" for="push_products_enabled" kind="switch"><input type="hidden" name="push_products_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="push_products_enabled" name="push_products_enabled" value="1" @checked(old('push_products_enabled', $config->bool('push_products_enabled')))></x-k.line>
    <x-k.line :label="translate('follow_warehouse_stock')" for="inventory_sync_enabled" kind="switch"><input type="hidden" name="inventory_sync_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="inventory_sync_enabled" name="inventory_sync_enabled" value="1" @checked(old('inventory_sync_enabled', $config->bool('inventory_sync_enabled')))></x-k.line>
    <x-k.line :label="translate('inventory_sync_interval_minutes')" for="inventory_sync_interval_minutes"><input class="form-control" id="inventory_sync_interval_minutes" name="inventory_sync_interval_minutes" value="{{ old('inventory_sync_interval_minutes', $config->int('inventory_sync_interval_minutes', 30)) }}" type="number" min="5" max="1440"></x-k.line>
    <div class="k-dock__promise">
        @if ($stockField['path'])
            <input type="hidden" name="stock_field_path" value="{{ $stockField['path'] }}">
            <input type="hidden" name="loaded_stock_field_confirmed" value="{{ $stockField['stated'] ? 1 : 0 }}">
            <label for="stock_field_confirmed"><input class="form-check-input" type="checkbox" id="stock_field_confirmed" name="stock_field_confirmed" value="1" @checked($stockField['stated'])><span><b>{{ translate('i_confirm_the_stock_field_is_available_to_sell') }}</b> <code>{{ $stockField['path'] }}</code></span></label>
        @else
            <b>{{ translate('stock_field_path_not_set') }}</b>
        @endif
        <p>{{ translate('torod_stock_confirmation_help') }}</p>
        @if ($stockField['stated'])<p>{{ translate('confirmed_at') }}: {{ $config->get('stock_field_confirmed_at') }}</p>@endif
    </div>
    <x-k.line :label="translate('warehouse_product_defaults') . ' (JSON)'" for="product_defaults" :hint="translate('warehouse_product_defaults_help')" kind="whole"><textarea class="form-control font-monospace" dir="ltr" rows="3" id="product_defaults" name="product_defaults" placeholder='{"categoryId":309,"storageType":"BIN","pickingMethod":"FIFO"}'>{{ old('product_defaults', json_encode($config->get('product_defaults', []) ?: new stdClass, JSON_UNESCAPED_UNICODE)) }}</textarea></x-k.line>
</x-k.part>
<x-k.part :title="translate('webhook_security')">
    <x-k.line :label="translate('accept_webhooks')" for="webhooks_enabled" kind="switch"><input type="hidden" name="webhooks_enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="webhooks_enabled" name="webhooks_enabled" value="1" @checked(old('webhooks_enabled', $config->bool('webhooks_enabled')))></x-k.line>
    <x-k.line :label="translate('confirm_delivered_events_with_provider')" for="verify_terminal_webhooks" :hint="translate('confirm_delivered_events_help')" kind="switch"><input type="hidden" name="verify_terminal_webhooks" value="0"><input class="k-switch" type="checkbox" role="switch" id="verify_terminal_webhooks" name="verify_terminal_webhooks" value="1" @checked(old('verify_terminal_webhooks', $config->bool('verify_terminal_webhooks', true)))></x-k.line>
    <x-k.line :label="translate('webhook_ip_allow_list')" for="webhook_ip_allowlist"><input class="form-control" id="webhook_ip_allowlist" name="webhook_ip_allowlist" value="{{ old('webhook_ip_allowlist', $config->string('webhook_ip_allowlist')) }}" placeholder="203.0.113.7, 203.0.113.8"></x-k.line>
</x-k.part>
