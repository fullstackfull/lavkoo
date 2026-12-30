{{-- The fields of a channel account, for creating one and for editing it. Secrets are write-only (see _secret-field).
     Expects $channel (SalesChannel), $creating (bool), $account (?SalesChannelAccount), $settings, $secretFields, $secretsSet (secret => bool), $carrierCodesText, $labels,
     and when editing $sellingCompany (?LegalEntity, the company registered for the market this account sells in). --}}
@use('App\Enums\SalesChannels\ExecutionPolicy')
@use('App\Enums\SalesChannels\SalesChannel')
@use('App\Http\Controllers\Admin\SalesChannels\Support\AccountForm')
@use('App\Services\SalesChannels\Support\ChannelAccountCountry')
@use('App\Services\SalesChannels\Support\ChannelAccountEntity')
@use('App\Services\SalesChannels\Support\ChannelSettings')
@use('App\Services\Storefront\HomeCountry')
@use('App\Services\Storefront\ProductCountry')
@use('App\Services\Storefront\StorefrontChoice')
@php
    $isAmazon = $channel === SalesChannel::Amazon;
    $isNoon = $channel === SalesChannel::Noon;
    $marketplaceOfTheShop = ChannelAccountCountry::marketplaceIdOf(country: HomeCountry::code());
    $setting = static fn (string $key, mixed $default = null): mixed => old('settings.' . $key, $settings[$key] ?? $default);
@endphp
<x-k.part :title="translate($creating ? 'account_facts' : 'account_settings')">
<div class="k-askings">
    <x-k.field :label="translate('account_name')" for="account-name" required :error="$errors->first('name') ?: null">
        <input class="form-control" id="account-name" name="name" maxlength="120" required value="{{ old('name', $account?->name) }}">
    </x-k.field>
    @if ($creating)
        <x-k.field :label="translate('environment')" for="account-environment" required :hint="translate('environment_is_fixed_after_creation')" :error="$errors->first('environment') ?: null">
            <select class="form-select" id="account-environment" name="environment" required>
                @foreach (['production', 'sandbox'] as $environment)
                    <option value="{{ $environment }}" @selected(old('environment', 'production') === $environment)>{{ $labels->environment($environment) }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('seller_id_platform_is_zero')" for="account-seller" :error="$errors->first('seller_id') ?: null">
            <input class="form-control" type="number" min="0" dir="ltr" id="account-seller" name="seller_id" value="{{ old('seller_id', 0) }}">
        </x-k.field>
    @else
        <div class="k-settled"><span>{{ translate('environment') }}</span><b>{{ $labels->environment($account->environment) }}</b><small>{{ translate('environment_is_fixed_after_creation') }}</small></div>
    @endif
    <x-k.field :label="translate($isAmazon ? 'amazon_seller_id' : ($isNoon ? 'noon_merchant_code' : 'trendyol_seller_id'))" for="account-external-id" required :hint="translate($isAmazon ? 'amazon_seller_id_help' : ($isNoon ? 'noon_merchant_code_help' : 'trendyol_seller_id_help'))" :error="$errors->first('external_account_id') ?: null">
        <input class="form-control" id="account-external-id" name="external_account_id" maxlength="64" required inputmode="{{ $isAmazon ? 'text' : 'numeric' }}"
               value="{{ old('external_account_id', $account?->external_account_id) }}">
    </x-k.field>
    <x-k.field :label="translate('Currency')" for="account-currency" :error="$errors->first('currency') ?: null">
        <input class="form-control" id="account-currency" name="currency" maxlength="3" placeholder="{{ HomeCountry::currency() }}" value="{{ old('currency', $account?->currency) }}">
    </x-k.field>
    @if (ChannelSettings::marketMayBeDeclared($channel->value))
        {{-- Which storefront this account sells in, declared rather than guessed (H2-06). Until this row existed the declaration could be
             made only from the console: ChannelSettings validated it, ChannelAccountCountry preferred it, and the form dropped the key.
             Not declaring one is the answer every account has today -- the country is then derived from the channel's own setting. It is
             part of the account's identity, so changing it withdraws the connection result, the approvals and the write permission. --}}
        <x-k.field :label="translate('storefront_country_of_this_connection')" for="account-storefront-country" :error="$errors->first('settings.' . ChannelSettings::MARKET) ?: null">
            <select class="form-select" id="account-storefront-country" name="settings[{{ ChannelSettings::MARKET }}]">
                <option value="">{{ translate('not_set') }}</option>
                @foreach (ProductCountry::offered() as $accountCountry)
                    <option value="{{ $accountCountry }}" @selected(strtoupper((string) $setting(ChannelSettings::MARKET)) === $accountCountry)>{{ ProductCountry::label(country: $accountCountry) }}</option>
                @endforeach
            </select>
        </x-k.field>
    @endif
    @if (!$creating && app(ChannelAccountEntity::class)->isRecorded())
        {{-- The company this account sells for (H2-06): its orders, its settled fees and its statements are that company's books. The only
             company it may name is the one registered for the market it sells in, so this offers that one and nothing else -- the choice is
             derived and the stored id is frozen, so a later edit of the registry does not move an account's books in silence. Not offered
             while creating, because the market is not settled until the form is saved. --}}
        <x-k.field :label="translate('selling_company_of_this_connection')" for="account-legal-entity" :hint="($sellingCompany ?? null) === null ? null : translate('selling_company_of_this_connection_help')" :error="$errors->first('legal_entity_id') ?: null">
            @if (($sellingCompany ?? null) === null)
                <p class="k-settled" id="account-legal-entity">{{ translate('no_company_is_registered_for_this_market') }}</p>
            @else
                <select class="form-select" id="account-legal-entity" name="legal_entity_id">
                    <option value="">{{ translate('not_set') }}</option>
                    <option value="{{ $sellingCompany->id }}" @selected((int) old('legal_entity_id', $account->legal_entity_id) === (int) $sellingCompany->id)>{{ $sellingCompany->legal_name }}</option>
                </select>
            @endif
        </x-k.field>
    @endif
</div>
</x-k.part>
<x-k.part :title="translate('how_it_works')">
<div class="k-askings">
    <x-k.field :label="translate('when_no_rule_matches')" for="account-policy" required :hint="translate('when_no_rule_matches_help')" :error="$errors->first('execution_policy') ?: null">
        <select class="form-select" id="account-policy" name="execution_policy" required>
            @foreach (AccountForm::DEFAULT_POLICIES as $policy)
                <option value="{{ $policy->value }}" @selected(old('execution_policy', $account?->execution_policy ?? ExecutionPolicy::ManualReview->value) === $policy->value)>{{ $labels->executionPolicy($policy->value) }}</option>
            @endforeach
        </select>
    </x-k.field>

    @if ($isNoon)
        {{-- noon (H2-02). A noon price and a noon stock figure belong to a (country, warehouse) pair rather than to the account, so
             both are fields of their own: without them nothing can be published, which is why they are here and not assumed. --}}
        <x-k.field :label="translate('noon_country')" for="noon-country" required :hint="translate('noon_country_help')" :error="$errors->first('settings.country_code') ?: null">
            <select class="form-select" id="noon-country" name="settings[country_code]" required>
                @if (blank($setting('country_code')))<option value="">{{ translate('Select_from_dropdown') }}</option>@endif
                @foreach (ChannelSettings::marketsOf('noon') as $country)
                    <option value="{{ strtolower($country) }}" @selected(strtoupper((string) $setting('country_code')) === $country)>{{ StorefrontChoice::nameOf(country: $country) }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('noon_warehouse_code')" for="noon-warehouse" :hint="translate('noon_warehouse_code_help')" :error="$errors->first('settings.warehouse_code') ?: null">
            <input class="form-control" id="noon-warehouse" name="settings[warehouse_code]" maxlength="60" value="{{ $setting('warehouse_code') }}">
        </x-k.field>
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[use_sandbox]', 'id' => 'noon-sandbox', 'label' => translate('use_the_noon_sandbox'), 'checked' => (bool) $setting('use_sandbox'), 'help' => translate('noon_sandbox_help')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[sync_fbn_inventory]', 'id' => 'noon-sync-fbn', 'label' => translate('read_fbn_inventory'), 'checked' => (bool) $setting('sync_fbn_inventory'), 'help' => translate('fbn_units_are_noons_own_stock')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[route_cod_orders]', 'id' => 'noon-route-cod', 'label' => translate('route_cash_on_delivery_orders'), 'checked' => (bool) $setting('route_cod_orders'), 'help' => translate('route_cod_help')])
    @elseif ($isAmazon)
        <x-k.field :label="translate('amazon_region')" for="amazon-region" :error="$errors->first('settings.region') ?: null">
            <select class="form-select" id="amazon-region" name="settings[region]">
                @foreach (['na', 'eu', 'fe'] as $region)
                    <option value="{{ $region }}" @selected($setting('region') === $region)>{{ $labels->amazonRegion($region) }}</option>
                @endforeach
            </select>
        </x-k.field>
        @if ($creating)
            <x-k.field class="is-whole" :label="translate('marketplace_ids')" for="amazon-marketplaces" required :hint="$marketplaceOfTheShop ? strtr(translate('marketplace_ids_help_with_that_of_the_country'), [':id' => $marketplaceOfTheShop, ':country' => StorefrontChoice::nameOf(country: HomeCountry::code())]) : translate('marketplace_ids_help')" :error="$errors->first('settings.marketplace_ids') ?: $errors->first('settings.marketplace_ids.*') ?: null">
                <input class="form-control" id="amazon-marketplaces" name="settings[marketplace_ids]" required dir="ltr" placeholder="{{ $marketplaceOfTheShop }}"
                       value="{{ old('settings.marketplace_ids', implode(', ', (array) ($settings['marketplace_ids'] ?? []))) }}">
            </x-k.field>
        @else
            <div class="k-settled is-whole"><span>{{ translate('marketplace_ids') }}</span>
                @forelse ((array) $account->marketplace_ids as $marketplaceId)
                    <b dir="ltr">{{ $marketplaceId }}</b>
                @empty
                    @include('admin-views.sales-channels.partials._missing', ['label' => translate('not_set')])
                @endforelse
                <small>{{ translate('marketplace_ids_are_fixed_after_creation') }}</small></div>
        @endif
        @include('admin-views.sales-channels.partials._account-dispatch-fields', ['shipmentCreationOptions' => ['unset', 'app']])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[sync_fba_inventory]', 'id' => 'amazon-sync-fba', 'label' => translate('read_fba_inventory'), 'checked' => (bool) $setting('sync_fba_inventory')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[request_buyer_data]', 'id' => 'amazon-buyer-data', 'label' => translate('ask_amazon_for_buyer_data'), 'checked' => (bool) $setting('request_buyer_data'), 'help' => translate('buyer_data_is_never_stored')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[auto_link_exact_sku]', 'id' => 'amazon-auto-link', 'label' => translate('link_listings_with_an_exact_sku'), 'checked' => (bool) $setting('auto_link_exact_sku'), 'help' => translate('auto_link_help')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[route_cod_orders]', 'id' => 'amazon-route-cod', 'label' => translate('route_cash_on_delivery_orders'), 'checked' => (bool) $setting('route_cod_orders'), 'help' => translate('route_cod_help')])
    @else
        @php($asksForItsCountry = $creating && ChannelSettings::asksForItsCountry('trendyol'))
        <x-k.field :label="translate('storefront_code')" for="trendyol-storefront" :required="$asksForItsCountry" :error="$errors->first('settings.storefront_code') ?: null">
            <select class="form-select" id="trendyol-storefront" name="settings[storefront_code]" @required($asksForItsCountry)>
                @if ($asksForItsCountry && blank($setting('storefront_code')))<option value="">{{ translate('Select_from_dropdown') }}</option>@endif
                {{-- The markets the register names, and the one the account already has: a select without it would move the account at the next save. --}}
                @foreach (array_unique($asksForItsCountry ? [...ChannelSettings::marketsOf('trendyol'), ChannelSettings::TRENDYOL_TURKEY] : [...ChannelSettings::marketsOf('trendyol'), '', strtoupper((string) $setting('storefront_code'))]) as $storefront)
                    <option value="{{ $storefront }}" @selected(strtoupper((string) $setting('storefront_code')) === $storefront)>{{ $labels->trendyolStorefront($storefront) }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('integration_name')" for="trendyol-integration" required :hint="translate('integration_name_help')" :error="$errors->first('settings.integration_name') ?: null">
            <input class="form-control" id="trendyol-integration" name="settings[integration_name]" maxlength="30" required value="{{ $setting('integration_name') }}">
        </x-k.field>
        <x-k.field :label="translate('response_language')" for="trendyol-language">
            <select class="form-select" id="trendyol-language" name="settings[accept_language]">
                @foreach (['ar', 'en', 'tr'] as $language)
                    <option value="{{ $language }}" @selected($setting('accept_language') === $language)>{{ $labels->responseLanguage($language) }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('torod_reference_field')" for="trendyol-torod-field" :hint="translate('torod_reference_field_help')">
            <select class="form-select" id="trendyol-torod-field" name="settings[torod_reference_field]">
                @foreach (['order_number', 'package_id', 'tracking_number'] as $field)
                    <option value="{{ $field }}" @selected($setting('torod_reference_field') === $field)>{{ $labels->torodReference($field) }}</option>
                @endforeach
            </select>
        </x-k.field>
        @include('admin-views.sales-channels.partials._account-dispatch-fields', ['shipmentCreationOptions' => ['unset', 'app', 'provider_direct']])
        <x-k.field class="is-whole" :label="translate('carrier_codes')" for="trendyol-carrier-codes" :hint="translate('carrier_codes_help')" :error="$errors->first('settings.carrier_codes') ?: $errors->first('settings.carrier_codes.*') ?: null">
            <textarea class="form-control k-mono" dir="ltr" id="trendyol-carrier-codes" name="settings[carrier_codes]" rows="3" placeholder="smsa=SMSA">{{ old('settings.carrier_codes', $carrierCodesText) }}</textarea>
        </x-k.field>
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[auto_link_exact_barcode]', 'id' => 'trendyol-auto-link', 'label' => translate('link_listings_with_an_exact_barcode'), 'checked' => (bool) $setting('auto_link_exact_barcode'), 'help' => translate('auto_link_help')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[prices_include_tax]', 'id' => 'trendyol-prices-tax', 'label' => translate('prices_include_tax'), 'checked' => (bool) $setting('prices_include_tax'), 'help' => translate('prices_include_tax_help')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[route_cod_orders]', 'id' => 'trendyol-route-cod', 'label' => translate('route_cash_on_delivery_orders'), 'checked' => (bool) $setting('route_cod_orders'), 'help' => translate('route_cod_help')])
        @include('admin-views.sales-channels.partials._switch', ['name' => 'settings[auto_restock_accepted_returns]', 'id' => 'trendyol-auto-restock', 'label' => translate('auto_restock_accepted_returns'), 'checked' => (bool) $setting('auto_restock_accepted_returns'), 'disabled' => !$mayDecideReturns, 'help' => translate('auto_restock_accepted_returns_help') . ($mayDecideReturns ? '' : ' ' . translate('needs_the_operational_costs_permission'))])
    @endif
</div>
</x-k.part>
<x-k.part :title="translate('credentials')" :lead="translate('credentials_are_write_only')">
    @error('clear_secrets')<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
    <div class="k-keyring">
        @foreach ($secretFields as $secret)
            @include('admin-views.sales-channels.partials._secret-field', ['name' => $secret, 'label' => $labels->secret($secret), 'isSet' => (bool) ($secretsSet[$secret] ?? false)])
        @endforeach
    </div>
</x-k.part>
