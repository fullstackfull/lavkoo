{{-- The fields of a channel account, for creating one and for editing it. Secrets are write-only (see _secret-field).
     Expects $channel (SalesChannel), $creating (bool), $account (?SalesChannelAccount), $settings, $secretFields, $secretsSet (secret => bool), $carrierCodesText, $labels,
     and when editing $sellingCompany (?LegalEntity, the company registered for the market this account sells in). --}}
@use('App\Enums\SalesChannels\ExecutionPolicy')
@use('App\Enums\SalesChannels\SalesChannel')
@use('App\Http\Controllers\Admin\SalesChannels\Support\AccountForm')
@use('App\Services\SalesChannels\Support\ChannelAccountEntity')
@use('App\Services\SalesChannels\Support\ChannelSettings')
@use('App\Services\Storefront\ProductCountry')
@php
    $isAmazon = $channel === SalesChannel::Amazon;
    $isNoon = $channel === SalesChannel::Noon;
    $setting = static fn (string $key, mixed $default = null): mixed => old('settings.' . $key, $settings[$key] ?? $default);
@endphp
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label" for="account-name">{{ translate('account_name') }}</label>
        <input class="form-control" id="account-name" name="name" maxlength="120" required value="{{ old('name', $account?->name) }}">
        @error('name')<div class="text-danger fs-12">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3">
        @if ($creating)
            <label class="form-label" for="account-environment">{{ translate('environment') }}</label>
            <select class="form-select" id="account-environment" name="environment" required>
                @foreach (['production', 'sandbox'] as $environment)
                    <option value="{{ $environment }}" @selected(old('environment', 'production') === $environment)>{{ $labels->environment($environment) }}</option>
                @endforeach
            </select>
            @error('environment')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        @else
            <span class="form-label d-block">{{ translate('environment') }}</span>
            <x-k.badge :tone="$account->isSandbox() ? 'warning' : 'info'">{{ $labels->environment($account->environment) }}</x-k.badge>
            <div class="fs-12 text-muted">{{ translate('environment_is_fixed_after_creation') }}</div>
        @endif
    </div>
    <div class="col-md-3">
        @if ($creating)
            <label class="form-label" for="account-seller">{{ translate('seller_id_platform_is_zero') }}</label>
            <input class="form-control" type="number" min="0" id="account-seller" name="seller_id" value="{{ old('seller_id', 0) }}">
            @error('seller_id')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        @else
            <span class="form-label d-block">{{ translate('seller') }}</span>
            {{ $account->seller_id === 0 ? translate('platform') : '#' . $account->seller_id }}
        @endif
    </div>
    <div class="col-md-6">
        <label class="form-label" for="account-external-id">{{ translate($isAmazon ? 'amazon_seller_id' : ($isNoon ? 'noon_merchant_code' : 'trendyol_seller_id')) }}</label>
        <input class="form-control" id="account-external-id" name="external_account_id" maxlength="64" required inputmode="{{ $isAmazon ? 'text' : 'numeric' }}"
               value="{{ old('external_account_id', $account?->external_account_id) }}">
        <div class="fs-12 text-muted">{{ translate($isAmazon ? 'amazon_seller_id_help' : ($isNoon ? 'noon_merchant_code_help' : 'trendyol_seller_id_help')) }}</div>
        @error('external_account_id')<div class="text-danger fs-12">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-3">
        <label class="form-label" for="account-currency">{{ translate('Currency') }}</label>
        <input class="form-control" id="account-currency" name="currency" maxlength="3" placeholder="SAR" value="{{ old('currency', $account?->currency) }}">
        @error('currency')<div class="text-danger fs-12">{{ $message }}</div>@enderror
    </div>
    @if (ChannelSettings::marketMayBeDeclared($channel->value))
        {{-- Which storefront this account sells in, declared rather than guessed (H2-06). Until this row existed the declaration could be
             made only from the console: ChannelSettings validated it, ChannelAccountCountry preferred it, and the form dropped the key.
             Not declaring one is the answer every account has today -- the country is then derived from the channel's own setting. It is
             part of the account's identity, so changing it withdraws the connection result, the approvals and the write permission. --}}
        <div class="col-md-3">
            <label class="form-label" for="account-storefront-country">{{ translate('storefront_country_of_this_connection') }}</label>
            <select class="form-select" id="account-storefront-country" name="settings[{{ ChannelSettings::MARKET }}]">
                <option value="">{{ translate('not_set') }}</option>
                @foreach (ProductCountry::options() as $accountCountry)
                    <option value="{{ $accountCountry }}" @selected(strtoupper((string) $setting(ChannelSettings::MARKET)) === $accountCountry)>{{ ProductCountry::label(country: $accountCountry) }}</option>
                @endforeach
            </select>
            @error('settings.' . ChannelSettings::MARKET)<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
    @endif
    @if (!$creating && app(ChannelAccountEntity::class)->isRecorded())
        {{-- The company this account sells for (H2-06): its orders, its settled fees and its statements are that company's books. The only
             company it may name is the one registered for the market it sells in, so this offers that one and nothing else -- the choice is
             derived and the stored id is frozen, so a later edit of the registry does not move an account's books in silence. Not offered
             while creating, because the market is not settled until the form is saved. --}}
        <div class="col-md-6">
            <label class="form-label" for="account-legal-entity">{{ translate('selling_company_of_this_connection') }}</label>
            @if (($sellingCompany ?? null) === null)
                <div class="fs-12 text-muted" id="account-legal-entity">{{ translate('no_company_is_registered_for_this_market') }}</div>
            @else
                <select class="form-select" id="account-legal-entity" name="legal_entity_id">
                    <option value="">{{ translate('not_set') }}</option>
                    <option value="{{ $sellingCompany->id }}" @selected((int) old('legal_entity_id', $account->legal_entity_id) === (int) $sellingCompany->id)>{{ $sellingCompany->legal_name }}</option>
                </select>
                <div class="fs-12 text-muted">{{ translate('selling_company_of_this_connection_help') }}</div>
            @endif
            @error('legal_entity_id')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
    @endif
    <div class="col-md-6">
        <label class="form-label" for="account-policy">{{ translate('when_no_rule_matches') }}</label>
        <select class="form-select" id="account-policy" name="execution_policy" required>
            @foreach (AccountForm::DEFAULT_POLICIES as $policy)
                <option value="{{ $policy->value }}" @selected(old('execution_policy', $account?->execution_policy ?? ExecutionPolicy::ManualReview->value) === $policy->value)>{{ $labels->executionPolicy($policy->value) }}</option>
            @endforeach
        </select>
        <div class="fs-12 text-muted">{{ translate('when_no_rule_matches_help') }}</div>
        @error('execution_policy')<div class="text-danger fs-12">{{ $message }}</div>@enderror
    </div>

    @if ($isNoon)
        {{-- noon (H2-02). A noon price and a noon stock figure belong to a (country, warehouse) pair rather than to the account, so
             both are fields of their own: without them nothing can be published, which is why they are here and not assumed. --}}
        <div class="col-md-3">
            <label class="form-label" for="noon-country">{{ translate('noon_country') }}</label>
            <select class="form-select" id="noon-country" name="settings[country_code]" required>
                @foreach (ChannelSettings::marketsOf('noon') as $country)
                    <option value="{{ strtolower($country) }}" @selected(strtoupper((string) $setting('country_code')) === $country)>{{ $country }}</option>
                @endforeach
            </select>
            <div class="fs-12 text-muted">{{ translate('noon_country_help') }}</div>
            @error('settings.country_code')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-3">
            <label class="form-label" for="noon-warehouse">{{ translate('noon_warehouse_code') }}</label>
            <input class="form-control" id="noon-warehouse" name="settings[warehouse_code]" maxlength="60" value="{{ $setting('warehouse_code') }}">
            <div class="fs-12 text-muted">{{ translate('noon_warehouse_code_help') }}</div>
            @error('settings.warehouse_code')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[use_sandbox]', 'id' => 'noon-sandbox', 'label' => translate('use_the_noon_sandbox'), 'checked' => (bool) $setting('use_sandbox'), 'help' => translate('noon_sandbox_help')])</div>
        <div class="col-md-4">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[sync_fbn_inventory]', 'id' => 'noon-sync-fbn', 'label' => translate('read_fbn_inventory'), 'checked' => (bool) $setting('sync_fbn_inventory'), 'help' => translate('fbn_units_are_noons_own_stock')])</div>
        <div class="col-md-4">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[route_cod_orders]', 'id' => 'noon-route-cod', 'label' => translate('route_cash_on_delivery_orders'), 'checked' => (bool) $setting('route_cod_orders'), 'help' => translate('route_cod_help')])</div>
    @elseif ($isAmazon)
        <div class="col-md-3">
            <label class="form-label" for="amazon-region">{{ translate('amazon_region') }}</label>
            <select class="form-select" id="amazon-region" name="settings[region]">
                @foreach (['na', 'eu', 'fe'] as $region)
                    <option value="{{ $region }}" @selected($setting('region') === $region)>{{ $labels->amazonRegion($region) }}</option>
                @endforeach
            </select>
            @error('settings.region')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
        <div class="col-12">
            @if ($creating)
                <label class="form-label" for="amazon-marketplaces">{{ translate('marketplace_ids') }}</label>
                <input class="form-control" id="amazon-marketplaces" name="settings[marketplace_ids]" required placeholder="A17E79C6D8DWNP"
                       value="{{ old('settings.marketplace_ids', implode(', ', (array) ($settings['marketplace_ids'] ?? []))) }}">
                <div class="fs-12 text-muted">{{ translate('marketplace_ids_help') }}</div>
                @error('settings.marketplace_ids')<div class="text-danger fs-12">{{ $message }}</div>@enderror
                @error('settings.marketplace_ids.*')<div class="text-danger fs-12">{{ $message }}</div>@enderror
            @else
                <span class="form-label d-block">{{ translate('marketplace_ids') }}</span>
                @forelse ((array) $account->marketplace_ids as $marketplaceId)
                    <x-k.badge tone="info" :dot="false">{{ $marketplaceId }}</x-k.badge>
                @empty
                    @include('admin-views.sales-channels.partials._missing', ['label' => translate('not_set')])
                @endforelse
                <div class="fs-12 text-muted">{{ translate('marketplace_ids_are_fixed_after_creation') }}</div>
            @endif
        </div>
        <div class="col-md-6">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[sync_fba_inventory]', 'id' => 'amazon-sync-fba', 'label' => translate('read_fba_inventory'), 'checked' => (bool) $setting('sync_fba_inventory')])</div>
        <div class="col-md-6">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[request_buyer_data]', 'id' => 'amazon-buyer-data', 'label' => translate('ask_amazon_for_buyer_data'), 'checked' => (bool) $setting('request_buyer_data'), 'help' => translate('buyer_data_is_never_stored')])</div>
        <div class="col-md-6">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[auto_link_exact_sku]', 'id' => 'amazon-auto-link', 'label' => translate('link_listings_with_an_exact_sku'), 'checked' => (bool) $setting('auto_link_exact_sku'), 'help' => translate('auto_link_help')])</div>
        <div class="col-md-6">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[route_cod_orders]', 'id' => 'amazon-route-cod', 'label' => translate('route_cash_on_delivery_orders'), 'checked' => (bool) $setting('route_cod_orders'), 'help' => translate('route_cod_help')])</div>
        @include('admin-views.sales-channels.partials._account-dispatch-fields', ['shipmentCreationOptions' => ['unset', 'app']])
    @else
        <div class="col-md-3">
            <label class="form-label" for="trendyol-storefront">{{ translate('storefront_code') }}</label>
            <select class="form-select" id="trendyol-storefront" name="settings[storefront_code]">
                {{-- The markets the register names, and the one the account already has: a select without it would move the account at the next save. --}}
                @foreach (array_unique([...ChannelSettings::marketsOf('trendyol'), '', strtoupper((string) $setting('storefront_code'))]) as $storefront)
                    <option value="{{ $storefront }}" @selected(strtoupper((string) $setting('storefront_code')) === $storefront)>{{ $labels->trendyolStorefront($storefront) }}</option>
                @endforeach
            </select>
            @error('settings.storefront_code')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-4">
            <label class="form-label" for="trendyol-integration">{{ translate('integration_name') }}</label>
            <input class="form-control" id="trendyol-integration" name="settings[integration_name]" maxlength="30" required value="{{ $setting('integration_name') }}">
            <div class="fs-12 text-muted">{{ translate('integration_name_help') }}</div>
            @error('settings.integration_name')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-2">
            <label class="form-label" for="trendyol-language">{{ translate('response_language') }}</label>
            <select class="form-select" id="trendyol-language" name="settings[accept_language]">
                @foreach (['ar', 'en', 'tr'] as $language)
                    <option value="{{ $language }}" @selected($setting('accept_language') === $language)>{{ $labels->responseLanguage($language) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label" for="trendyol-torod-field">{{ translate('torod_reference_field') }}</label>
            <select class="form-select" id="trendyol-torod-field" name="settings[torod_reference_field]">
                @foreach (['order_number', 'package_id', 'tracking_number'] as $field)
                    <option value="{{ $field }}" @selected($setting('torod_reference_field') === $field)>{{ $labels->torodReference($field) }}</option>
                @endforeach
            </select>
            <div class="fs-12 text-muted">{{ translate('torod_reference_field_help') }}</div>
        </div>
        <div class="col-md-4">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[auto_link_exact_barcode]', 'id' => 'trendyol-auto-link', 'label' => translate('link_listings_with_an_exact_barcode'), 'checked' => (bool) $setting('auto_link_exact_barcode'), 'help' => translate('auto_link_help')])</div>
        <div class="col-md-4">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[prices_include_tax]', 'id' => 'trendyol-prices-tax', 'label' => translate('prices_include_tax'), 'checked' => (bool) $setting('prices_include_tax'), 'help' => translate('prices_include_tax_help')])</div>
        <div class="col-md-4">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[route_cod_orders]', 'id' => 'trendyol-route-cod', 'label' => translate('route_cash_on_delivery_orders'), 'checked' => (bool) $setting('route_cod_orders'), 'help' => translate('route_cod_help')])</div>
        <div class="col-12">@include('admin-views.sales-channels.partials._switch', ['name' => 'settings[auto_restock_accepted_returns]', 'id' => 'trendyol-auto-restock', 'label' => translate('auto_restock_accepted_returns'), 'checked' => (bool) $setting('auto_restock_accepted_returns'), 'disabled' => !$mayDecideReturns, 'help' => translate('auto_restock_accepted_returns_help') . ($mayDecideReturns ? '' : ' ' . translate('needs_the_operational_costs_permission'))])</div>
        @include('admin-views.sales-channels.partials._account-dispatch-fields', ['shipmentCreationOptions' => ['unset', 'app', 'provider_direct']])
        <div class="col-12">
            <label class="form-label" for="trendyol-carrier-codes">{{ translate('carrier_codes') }}</label>
            <textarea class="form-control font-monospace fs-12" id="trendyol-carrier-codes" name="settings[carrier_codes]" rows="3" placeholder="smsa=SMSA">{{ old('settings.carrier_codes', $carrierCodesText) }}</textarea>
            <div class="fs-12 text-muted">{{ translate('carrier_codes_help') }}</div>
            @error('settings.carrier_codes')<div class="text-danger fs-12">{{ $message }}</div>@enderror
            @error('settings.carrier_codes.*')<div class="text-danger fs-12">{{ $message }}</div>@enderror
        </div>
    @endif

    <div class="col-12">
        <hr class="my-1">
        <h6 class="mb-1">{{ translate('credentials') }}</h6>
        <div class="fs-12 text-muted">{{ translate('credentials_are_write_only') }}</div>
        @error('clear_secrets')<div class="text-danger fs-12">{{ $message }}</div>@enderror
    </div>
    @foreach ($secretFields as $secret)
        <div class="col-md-6">@include('admin-views.sales-channels.partials._secret-field', ['name' => $secret, 'label' => $labels->secret($secret), 'isSet' => (bool) ($secretsSet[$secret] ?? false)])</div>
    @endforeach
</div>
