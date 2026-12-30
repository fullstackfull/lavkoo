<?php

namespace App\Http\Controllers\Admin\SalesChannels\Support;

use App\Enums\SalesChannels\AccountEnvironment;
use App\Enums\SalesChannels\ExecutionPolicy;
use App\Enums\SalesChannels\SalesChannel;
use App\Models\SalesChannelAccount;
use App\Models\Seller;
use App\Services\SalesChannels\Amazon\AmazonMarketplaceChoice;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\SalesChannels\Support\ChannelAccountEntity;
use App\Services\SalesChannels\Support\ChannelSettings;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * What an administrator may type for a channel account, how it is validated, and how it becomes the arguments of ChannelAccountService.
 *
 * Secrets are write-only: the form never receives a stored one, a blank field keeps what is stored, and each secret has its own "clear" box. They travel under one
 * request key (`secrets`) so that a rejected form can be sent back without them (`Request::except(self::SECRETS_KEY)`).
 *
 * The environment and the Amazon marketplaces are chosen when an account is created and are not edited afterwards: a different environment or marketplace is a different
 * account. A changed seller id, region or storefront is allowed, and ChannelAccountService withdraws what had been proven or approved for the previous one.
 */
final class AccountForm
{
    public const SECRETS_KEY = 'secrets';

    /** The secrets typed in per channel (a subset of ChannelCredentialStore::SECRET_KEYS: the rest are written by the system or no longer used). */
    public const SECRET_FIELDS = [
        'amazon' => ['lwa_client_id', 'lwa_client_secret', 'refresh_token'],
        'trendyol' => ['api_key', 'api_secret'],
        // noon hands out a JSON key file once, from its Access app, and `NoonClient::signIn()` needs all three of its values. There was
        // no entry here at all, so `SECRET_FIELDS[$channel->value]` was an undefined index for noon and the account form could not be
        // opened, let alone submitted: the channel was connectable in the enum and unreachable in the panel (H2-02).
        'noon' => ['key_id', 'private_key', 'project_code'],
    ];

    /**
     * The settings that say WHICH seller account a connection test was about: changing one leaves the earlier test describing something else.
     *
     * The DECLARED storefront country is one of them, for every channel (H2-06). `ChannelAccountService::identityOf()` withdraws the
     * connection result, every approval and the write permission when it changes, and this list is what makes the screen SAY SO -- the
     * update action compares it before and after to raise `account_identity_changed_withdrawn`. The two have to name the same things or an
     * operator has everything withdrawn and is told nothing. It reads as nothing for every account that declares no country, which is
     * every account while storefronts are off.
     */
    public const IDENTITY_SETTINGS = [
        'amazon' => [ChannelSettings::MARKET, 'region'],
        'trendyol' => [ChannelSettings::MARKET, 'storefront_code'],
        // A noon price belongs to a COUNTRY and a noon stock figure to a WAREHOUSE, so changing either leaves an earlier connection test
        // describing something else -- which is exactly what the identity set is for (E12-F02 recorded that neither was in it).
        'noon' => [ChannelSettings::MARKET, 'country_code', 'warehouse_code'],
    ];

    /** What an account does with an order no rule decides about. It can follow only; creating shipments needs a rule that says from where. */
    public const DEFAULT_POLICIES = [ExecutionPolicy::ManualReview, ExecutionPolicy::ExternallyManaged];

    /**
     * The settings an administrator may send, per channel. A key that is not here is DROPPED, which is why the declared storefront country
     * had to be added to all three: the field existed in `ChannelSettings`, was validated there, and was settable from the console and the
     * service -- and the form threw it away, so the one screen an operator uses could not declare which storefront an account sells in.
     */
    private const SETTING_FIELDS = [
        'amazon' => [ChannelSettings::MARKET, 'region', 'marketplace_ids', 'sync_fba_inventory', 'request_buyer_data', 'auto_link_exact_sku', 'route_cod_orders', 'shipment_creation', 'dispatch_mode'],
        'trendyol' => [ChannelSettings::MARKET, 'storefront_code', 'integration_name', 'accept_language', 'auto_link_exact_barcode', 'prices_include_tax', 'route_cod_orders', 'auto_restock_accepted_returns', 'torod_reference_field', 'carrier_codes', 'shipment_creation', 'dispatch_mode'],
        'noon' => [ChannelSettings::MARKET, 'country_code', 'warehouse_code', 'use_sandbox', 'sync_fbn_inventory', 'route_cod_orders'],
    ];

    /** A setting that decides something another module owns: changing it needs that module's permission, whichever page the form is on (the account pages need only Sales channels). */
    private const SETTING_PERMISSIONS = ['auto_restock_accepted_returns' => 'operational_costs'];

    public function __construct(
        private readonly ValidationFactory $validation,
        private readonly ChannelAccountCountry $markets,
        private readonly StaffModuleAccess $access,
        private readonly AmazonMarketplaceChoice $marketplaces,
    ) {
    }

    /** May the signed-in administrator change this setting of this account, or of one that is not saved yet? */
    public function mayChange(string $setting, ?SalesChannelAccount $account = null): bool
    {
        return $this->mayChangeIn(setting: $setting, market: $account === null ? null : $this->markets->of($account));
    }

    /** The permission is the one they hold in the market the account sells in (g:254); for an account that names no market they need it in every country they hold. */
    private function mayChangeIn(string $setting, ?string $market): bool
    {
        return !isset(self::SETTING_PERMISSIONS[$setting])
            || $this->access->inCountry(admin: auth('admin')->user(), country: $market, permissions: [self::SETTING_PERMISSIONS[$setting]]);
    }

    public function validator(Request $request, SalesChannel $channel, ?SalesChannelAccount $account = null): Validator
    {
        [$input, $carrierCodesReadable] = $this->normalised($request->all(), $channel);
        $validator = $this->validation->make($input, $this->rules($channel, $account, (string) ($input['environment'] ?? '')), [], $this->attributes());

        $validator->after(function (Validator $validator) use ($input, $carrierCodesReadable, $channel, $account): void {
            if (!$carrierCodesReadable) {
                $validator->errors()->add('settings.carrier_codes', translate('carrier_codes_line_invalid'));
            }
            if ($this->typedAndCleared($input) !== []) {
                $validator->errors()->add('clear_secrets', translate('secret_typed_and_cleared'));
            }
            $sellerId = (int) ($input['seller_id'] ?? 0);
            if ($account === null && $sellerId > 0 && !Seller::whereKey($sellerId)->exists()) {
                $validator->errors()->add('seller_id', translate('seller_not_found'));
            }
            $externalId = trim((string) ($input['external_account_id'] ?? ''));
            if ($externalId !== '' && $this->sellerIdIsConnectedElsewhere($channel, $account?->environment ?? (string) ($input['environment'] ?? ''), $account, $externalId, (array) $input['settings'])) {
                $validator->errors()->add('external_account_id', translate('seller_id_already_connected_for_this_market'));
            }
        });

        return $validator;
    }

    /**
     * @param array<string, mixed> $validated
     * @param SalesChannelAccount|null $account the account the form changes, or null for one it creates
     * @return array{data: array<string, mixed>, secrets: array<string, string>, clear: list<string>}
     */
    public function payload(array $validated, SalesChannel $channel, ?SalesChannelAccount $account = null): array
    {
        $given = (array) ($validated['settings'] ?? []);
        // The market the account will sell in once this is saved: what was sent is laid over what is stored. A form that moves an account
        // needs the permission where the account stands as well.
        $describes = $this->markets->ofDescribed(channel: $channel->value, settings: array_replace((array) $account?->settings, $given));
        $settings = array_filter(
            Arr::only($given, self::SETTING_FIELDS[$channel->value]),
            fn (string $setting): bool => $this->mayChangeIn(setting: $setting, market: $describes)
                && ($account === null || $this->mayChange(setting: $setting, account: $account)),
            ARRAY_FILTER_USE_KEY,
        );
        if (($settings['storefront_code'] ?? null) === ChannelSettings::TRENDYOL_TURKEY && !in_array(ChannelSettings::TRENDYOL_TURKEY, ChannelSettings::marketsOf('trendyol'), true)) {
            $settings['storefront_code'] = '';
        }
        $data = [
            'name' => $validated['name'],
            'external_account_id' => $validated['external_account_id'],
            'currency' => $validated['currency'] ?? null,
            'execution_policy' => $validated['execution_policy'] ?? null,
            'settings' => $settings,
        ];
        if (array_key_exists('legal_entity_id', $validated)) {
            $data['legal_entity_id'] = $validated['legal_entity_id'];
        }
        if ($account === null) {
            $data += ['environment' => $validated['environment'], 'seller_id' => (int) ($validated['seller_id'] ?? 0)];
        } else {
            unset($data['settings']['marketplace_ids']);
        }

        return [
            'data' => $data,
            'secrets' => array_filter(Arr::only((array) ($validated[self::SECRETS_KEY] ?? []), self::SECRET_FIELDS[$channel->value]), static fn ($value): bool => is_string($value) && $value !== ''),
            'clear' => array_values((array) ($validated['clear_secrets'] ?? [])),
        ];
    }

    /** The settings as the form shows them: the channel's defaults under what is stored. @return array<string, mixed> */
    public function settingsFor(SalesChannel $channel, ?SalesChannelAccount $account): array
    {
        return array_replace(ChannelSettings::defaults($channel->value), (array) ($account?->settings ?? []));
    }

    /** The carrier map as the text area shows it: one `carrier=CODE` per line. */
    public function carrierCodesText(mixed $codes): string
    {
        return collect((array) $codes)->map(static fn ($code, $carrier): string => "{$carrier}={$code}")->implode("\n");
    }

    /** @return array<string, mixed> */
    private function rules(SalesChannel $channel, ?SalesChannelAccount $account, string $environment): array
    {
        $creating = $account === null;
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'external_account_id' => ['required', 'string', 'max:64', $channel === SalesChannel::Trendyol ? 'regex:/^\d+$/' : 'regex:/^[A-Za-z0-9_-]+$/'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'execution_policy' => ['nullable', Rule::in(array_map(static fn (ExecutionPolicy $policy): string => $policy->value, self::DEFAULT_POLICIES))],
            'settings' => ['required', 'array'],
            self::SECRETS_KEY => ['nullable', 'array:' . implode(',', self::SECRET_FIELDS[$channel->value])],
            self::SECRETS_KEY . '.*' => ['nullable', 'string', 'max:4000'],
            'clear_secrets' => ['nullable', 'array'],
            'clear_secrets.*' => ['string', Rule::in(self::SECRET_FIELDS[$channel->value])],
        ];
        // The declared storefront country is every channel's, so it is here rather than in one of settingRules()' three branches. The empty
        // value is allowed and means "declare nothing": the derived answer stands, which is what every account has today. `''` is listed
        // beside the countries as well as `nullable`, because the global ConvertEmptyStringsToNull turns the form's empty option into null
        // on a web request and leaves it as `''` for a caller that does not go through it.
        if (ChannelSettings::marketMayBeDeclared($channel->value)) {
            $rules['settings.' . ChannelSettings::MARKET] = ['nullable', 'string', Rule::in([...StorefrontResolver::fromConfig()->configuredCountries(), ''])];
        }
        // The company the account sells for (H2-06). Offered only while the legal-entity registry is on and migrated, which is no
        // installation today; `ChannelAccountEntity` is what decides whether the chosen company is the one registered for this account's
        // market, so the rule here only has to say that the field is an id. Empty means "names no company", which is every account now.
        if (app(ChannelAccountEntity::class)->isRecorded()) {
            $rules['legal_entity_id'] = ['nullable', 'integer', 'min:1'];
        }
        if ($creating) {
            $rules += [
                'environment' => ['required', Rule::enum(AccountEnvironment::class)],
                'seller_id' => ['nullable', 'integer', 'min:0', 'max:9999999999'],
            ];
        }

        return $rules + $this->settingRules($channel, $creating);
    }

    /** @return array<string, mixed> */
    private function settingRules(SalesChannel $channel, bool $creating): array
    {
        $flags = static fn (array $names): array => array_combine(
            array_map(static fn (string $name): string => "settings.{$name}", $names),
            array_fill(0, count($names), ['sometimes', 'boolean']),
        );

        if ($channel === SalesChannel::Noon) {
            // The country is checked against the countries noon serves (H2-07), read from the configuration so that opening a market is
            // a list to edit. The warehouse code is optional because noon publishes no way to list the warehouses: an account with none
            // simply publishes no stock, which the stock gate already says.
            return $flags(['use_sandbox', 'sync_fbn_inventory', 'route_cod_orders']) + [
                'settings.country_code' => ['required', 'string', Rule::in(array_map('strtolower', ChannelSettings::marketsOf('noon')))],
                'settings.warehouse_code' => ['nullable', 'string', 'max:60'],
            ];
        }

        if ($channel === SalesChannel::Amazon) {
            return $flags(['sync_fba_inventory', 'request_buyer_data', 'auto_link_exact_sku', 'route_cod_orders'])
                + ['settings.region' => ['required', Rule::in(ChannelSettings::AMAZON_REGIONS)], 'settings.shipment_creation' => ['nullable', Rule::in(['unset', 'app'])], 'settings.dispatch_mode' => ['nullable', Rule::in(ChannelSettings::DISPATCH_MODES)]]
                + ($creating ? ['settings.marketplace_ids' => ['required', 'array', 'min:1'], 'settings.marketplace_ids.*' => ['string', 'regex:/^[A-Z0-9]{8,16}$/']] : []);
        }

        return $flags(['auto_link_exact_barcode', 'prices_include_tax', 'route_cod_orders', 'auto_restock_accepted_returns']) + [
            // In a shop of a country Trendyol does not serve, an empty answer would quietly connect the Turkish marketplace, so that one is an answer of its own.
            'settings.storefront_code' => $creating && ChannelSettings::asksForItsCountry('trendyol')
                ? ['required', 'string', Rule::in([...ChannelSettings::marketsOf('trendyol'), ChannelSettings::TRENDYOL_TURKEY])]
                : ['nullable', 'string', Rule::in(ChannelSettings::marketsOf('trendyol'))],
            'settings.integration_name' => ['required', 'string', 'regex:/^[A-Za-z0-9]{1,30}$/'],
            'settings.accept_language' => ['required', Rule::in(['ar', 'en', 'tr'])],
            'settings.torod_reference_field' => ['required', Rule::in(['order_number', 'package_id', 'tracking_number'])],
            'settings.shipment_creation' => ['nullable', Rule::in(ChannelSettings::SHIPMENT_CREATION)],
            'settings.dispatch_mode' => ['nullable', Rule::in(ChannelSettings::DISPATCH_MODES)],
            'settings.carrier_codes' => ['nullable', 'array'],
            'settings.carrier_codes.*' => ['string', 'regex:/^[A-Z0-9_]{2,30}$/'],
        ];
    }

    /**
     * Whether this seller id is already connected for the market the form describes (H2-06).
     *
     * One account per seller id, channel, environment AND MARKET: a merchant selling as the same seller in Saudi Arabia and the United Arab
     * Emirates has an account for each, with its own credentials, its own approvals and its own go-live moment. The database says so too
     * (`sca_channel_env_external_country_unique`); this is what explains it instead of showing a duplicate-key error.
     *
     * The market is asked of `ChannelAccountCountry` for BOTH sides, and not of the stored column, because the column is written by
     * `ChannelAccountService` and so is `''` on every row saved before its migration: comparing columns would let a second account be
     * created beside a legacy one of the same market, which is the duplicate this refusal exists for. An account whose market this platform
     * cannot tell reads as no market and collides only with others of no market, which is exactly today's behaviour.
     *
     * @param array<string, mixed> $settings the settings as `normalised()` leaves them, which is what the stored ones will be read from
     */
    private function sellerIdIsConnectedElsewhere(SalesChannel $channel, string $environment, ?SalesChannelAccount $account, string $sellerId, array $settings): bool
    {
        if ($sellerId === '') {
            return false;
        }

        // One for a form that makes one account, and one for each account it makes: an Amazon seller of several countries gets an account in each.
        $describes = array_map(
            fn (array $marketplaceIds): ?string => $this->markets->ofDescribed($channel->value, $marketplaceIds === [] ? $settings : ['marketplace_ids' => $marketplaceIds] + $settings),
            array_values($this->marketplaces->accountsFor(marketplaceIds: $account === null ? array_values((array) ($settings['marketplace_ids'] ?? [])) : [])),
        );

        return SalesChannelAccount::query()
            ->where('channel', $channel->value)
            ->where('environment', $environment)
            ->where('external_account_id', $sellerId)
            ->when($account !== null, static fn ($query) => $query->whereKeyNot($account->getKey()))
            ->get()
            ->contains(fn (SalesChannelAccount $other): bool => in_array($this->markets->of($other), $describes, true));
    }

    /** @param array<string, mixed> $input @return list<string> the secrets that were both typed and ticked for clearing */
    private function typedAndCleared(array $input): array
    {
        $typed = array_keys(array_filter((array) ($input[self::SECRETS_KEY] ?? []), static fn ($value): bool => is_string($value) && trim($value) !== ''));

        return array_values(array_intersect($typed, (array) ($input['clear_secrets'] ?? [])));
    }

    /** @return array<string, string> */
    private function attributes(): array
    {
        return [
            'name' => translate('account_name'),
            'external_account_id' => translate('seller_id_at_the_channel'),
            'currency' => translate('Currency'),
            'execution_policy' => translate('when_no_rule_matches'),
            'environment' => translate('environment'),
            'seller_id' => translate('seller_id_platform_is_zero'),
            'legal_entity_id' => translate('selling_company'),
            // Safe to name, unlike noon's two below: this key has text in every locale already (the fulfilment connection form shows it).
            'settings.' . ChannelSettings::MARKET => translate('storefront_country_of_this_connection'),
            'settings.region' => translate('amazon_region'),
            'settings.marketplace_ids' => translate('marketplace_ids'),
            'settings.storefront_code' => translate('storefront_code'),
            'settings.integration_name' => translate('integration_name'),
            'settings.accept_language' => translate('response_language'),
            'settings.torod_reference_field' => translate('torod_reference_field'),
            'settings.shipment_creation' => translate('shipment_creation_setting'),
            'settings.dispatch_mode' => translate('dispatch_mode_setting'),
            'settings.carrier_codes' => translate('carrier_codes'),
            'settings.carrier_codes.*' => translate('carrier_codes'),
            // noon's two fields are deliberately NOT named here. `attributes()` runs on every POST, `translate()` writes a key it cannot
            // find into the language files, and `AdminPagesTestCase` hashes those files around every page test -- so naming a key that has
            // no text yet fails tests that never render a page. The validator falls back to the field name, which is what every other noon
            // field already does; the names come back here with the twelve words the screens owe (see AdminNoonAccountTest::WORDS).
            'clear_secrets' => translate('clear_stored_value'),
        ];
    }

    /**
     * The request as the rules want it: the marketplace ids as a list and the carrier codes as a map.
     *
     * @param array<string, mixed> $input
     * @return array{0: array<string, mixed>, 1: bool} the input, and whether every line of the carrier codes could be read
     */
    private function normalised(array $input, SalesChannel $channel): array
    {
        $settings = (array) ($input['settings'] ?? []);
        $readable = true;

        if ($channel === SalesChannel::Amazon && is_string($settings['marketplace_ids'] ?? null)) {
            $settings['marketplace_ids'] = array_values(array_unique(array_filter(array_map('strtoupper', preg_split('/[\s,;]+/', $settings['marketplace_ids']) ?: []))));
        }
        if ($channel === SalesChannel::Trendyol && is_string($settings['carrier_codes'] ?? null)) {
            [$settings['carrier_codes'], $readable] = $this->carrierCodes($settings['carrier_codes']);
        }
        $input['settings'] = $settings;

        return [$input, $readable];
    }

    /** @return array{0: array<string, string>, 1: bool} the carrier => Trendyol code map, and whether every line could be read */
    private function carrierCodes(string $text): array
    {
        $map = [];
        $readable = true;
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^([^=:]{1,60})[=:]\s*([A-Za-z0-9_]{2,30})$/', $line, $matches) !== 1) {
                $readable = false;
                continue;
            }
            $map[strtolower(trim($matches[1]))] = strtoupper($matches[2]);
        }

        return [$map, $readable];
    }
}
