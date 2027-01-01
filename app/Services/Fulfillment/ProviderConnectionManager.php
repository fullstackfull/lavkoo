<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\IntegrationMode;
use App\Models\IntegrationSetting;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Contracts\KeepsItsOwnAccounts;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Exceptions\ProviderAccountMissingException;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\CurrencyCode;
use App\Services\Fulfillment\Support\PricesOfAnAccount;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use App\Services\Settings\SealedSet;
use App\Services\Storefront\StorefrontCountry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;

/**
 * Loads and stores each provider's connection settings.
 *
 * Same storage and encryption as the existing Chatwoot integration: one `integration_settings` row per
 * provider, secrets as `Crypt::encryptString(json)` in `credentials`, everything else plain JSON in
 * `settings`. Credentials never appear in source, in config files, in logs, or in any response — the
 * UI is told only WHICH secrets are present.
 *
 * Outbound traffic needs two independent switches: the environment's global kill switch and this
 * provider's own `enabled` flag. `canCall()` is the single place that rule lives.
 *
 * **One carrier, two countries** (H1-11). A carrier that serves Saudi Arabia and Kuwait is one adapter with TWO accounts, so a row is keyed
 * by (provider, country) and `''` is the PLATFORM-WIDE row -- the only row every installation has today. Every reader takes an optional
 * country and falls back to that row when the country asked for has no account of its own, so a platform with one account answers exactly as
 * it did, whatever country is asked about. Nothing writes a country until an operator gives a carrier a second account.
 *
 * **Several accounts in one country.** A supplier can give a shop more than one (`2027_09_11_100000`). The one a country has always had is found by
 * the country; a further one has a key of its own, is never found by its country and never falls back to another: it is worked under by its id alone.
 *
 * **Choosing an account and working under one are two things.** `config()` chooses, once, before a shipment leaves. Whatever then calls the
 * carrier is handed `forAccount()`: this same manager, answering for that one account whoever asks and refusing when it has gone.
 */
class ProviderConnectionManager
{
    /**
     * Secret keys the two shipped carriers accept. Anything else submitted is ignored.
     *
     * A DEFAULT, not a gate, since H1-11: a carrier declared in `config/fulfillment.php` names its own keys under `secret_keys`, because a carrier whose
     * credentials nothing would accept could be configured and never authenticate. The two below are not in the configuration on purpose -- what a
     * shipped adapter authenticates with is part of that adapter, not a setting -- so their behaviour is byte for byte what it was.
     */
    /** The row that belongs to no country in particular: the account every installation has before a carrier serves a second market. */
    public const PLATFORM_WIDE = '';

    private const COUNTRY = 'country';

    private const ACCOUNT_KEY = 'account_key';

    private ?bool $rowsCarryACountry = null;

    /** The one account this copy answers for, or null for the manager everybody shares, which chooses. */
    private ?ProviderAccount $account = null;

    private const SECRET_KEYS = [
        'm5azn' => ['email', 'password', 'access_token', 'token_expires_at', 'webhook_secret'],
        // Fulfillment API v5 authenticates with headers (username/password); Lastmile API v2 with an
        // e-mail/password in the request body. Usually the same account, but documented separately.
        'torod_point' => ['fulfillment_username', 'fulfillment_password', 'lastmile_email', 'lastmile_password', 'webhook_secret'],
    ];

    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly AuditLogger $audit,
    ) {
    }

    public function isGloballyEnabled(): bool
    {
        return (bool) config('fulfillment.enabled', false);
    }

    /** May anything be WRITTEN to a provider from this host? Off unless FULFILLMENT_EXTERNAL_WRITES_ENABLED is on. */
    public function externalWritesEnabled(): bool
    {
        return $this->isGloballyEnabled() && (bool) config('fulfillment.external_writes_enabled', false);
    }

    /** May an order be submitted right now? A real one needs this host to be allowed to write; a dry run sends nothing. */
    public function allowsSubmission(ProviderConfig $config): bool
    {
        return $config->bool('dry_run', true) || $this->externalWritesEnabled();
    }

    public function mode(): IntegrationMode
    {
        return IntegrationMode::resolve($this->isGloballyEnabled(), (bool) config('fulfillment.external_writes_enabled', false));
    }

    /**
     * The secret keys this carrier accepts: the ones its configuration entry names, or, for the two shipped carriers, the ones written above.
     *
     * @return list<string>
     */
    private function secretKeysOf(ProviderIdentity $provider): array
    {
        $declared = config('fulfillment.providers.' . $provider->code() . '.secret_keys');

        if (is_array($declared)) {
            return array_values(array_filter($declared, static fn (mixed $key): bool => is_string($key) && $key !== ''));
        }

        return self::SECRET_KEYS[$provider->code()] ?? [];
    }

    /**
     * This manager, speaking for one account of a carrier: what it reads of that carrier is that account's row, and what it writes goes there.
     * A copy, so nothing that shares the original is moved by it.
     */
    public function forAccount(ProviderAccount $account): self
    {
        $bound = clone $this;
        $bound->account = $account;

        return $bound;
    }

    /** May any outbound call be made for this provider right now? For the account of this country, where it has one of its own. */
    public function canCall(ProviderIdentity $provider, ?string $country = null): bool
    {
        return $this->isGloballyEnabled() && $this->config($provider, $country)->enabled;
    }

    /**
     * This carrier's connection settings for a country: its own account where it has one, and otherwise the platform-wide row.
     *
     * A caller that names no country gets the platform-wide row, which is what every caller got before carriers had countries.
     *
     * @throws ProviderAccountMissingException from a manager that speaks for one account, once that account has gone
     */
    public function config(ProviderIdentity $provider, ?string $country = null): ProviderConfig
    {
        $book = $this->bookOf($provider);
        if ($book !== null) {
            return $this->outOfTheBook(book: $book, provider: $provider);
        }

        $rows = $this->rowsOf($provider);
        $chosen = $this->accountAmong(rows: $rows, provider: $provider, country: $country);

        return $this->configOfTheRow(provider: $provider, country: $chosen, row: $rows[$chosen] ?? null, rows: $rows);
    }

    /**
     * Every account of this carrier: the platform-wide one first, whether or not it has been set up, then each country's own in order, then the further ones.
     *
     * @return list<ProviderConfig>
     */
    public function accounts(ProviderIdentity $provider): array
    {
        $book = $this->bookOf($provider);
        if ($book !== null) {
            return $book->accounts();
        }

        $rows = $this->rowsOf($provider);
        $keys = [self::PLATFORM_WIDE, ...self::countriesIn($rows), ...self::furtherOnesIn($rows)];

        return array_map(fn (string $key): ProviderConfig => $this->configOfTheRow(provider: $provider, country: $key, row: $rows[$key] ?? null, rows: $rows), $keys);
    }

    /** The carrier's own book of accounts, for one that may have several in a country; null for one that has a row here. */
    private function bookOf(ProviderIdentity $provider): ?KeepsItsOwnAccounts
    {
        $class = config('fulfillment.providers.' . $provider->code() . '.account_book');

        return is_string($class) ? app($class) : null;
    }

    /** Such a carrier has no account that serves by default: whoever names none gets one that is shut. */
    private function outOfTheBook(KeepsItsOwnAccounts $book, ProviderIdentity $provider): ProviderConfig
    {
        if (!$this->speaksFor($provider) || $this->account->id === null) {
            return new ProviderConfig(provider: $provider, enabled: false, baseUrl: '', settings: [], credentials: []);
        }

        return $book->account($this->account->id) ?? throw ProviderAccountMissingException::of($this->account);
    }

    /**
     * The account an operation is done under, out of a carrier's rows: the one this manager speaks for, and otherwise the country's own where it
     * has one and the platform-wide one where it has not.
     *
     * @param array<string, IntegrationSetting> $rows
     * @return string its key in `$rows`, whether or not that account has been set up
     */
    private function accountAmong(array $rows, ProviderIdentity $provider, ?string $country): string
    {
        if (!$this->speaksFor($provider)) {
            $code = $this->countryKey($country);

            return isset($rows[$code]) ? $code : self::PLATFORM_WIDE;
        }

        if ($this->account->id === null) {
            return $this->account->country;
        }

        foreach ($rows as $code => $row) {
            if ((int) $row->getKey() === $this->account->id) {
                return (string) $code;
            }
        }

        throw ProviderAccountMissingException::of($this->account);
    }

    private function speaksFor(ProviderIdentity $provider): bool
    {
        return $this->account !== null && $this->account->provider->code() === $provider->code();
    }

    /**
     * This carrier's rows by the list key of each account: the country it is the account of, and for a further one the country and its id. One query whatever is asked, because which countries have an account of their
     * own is part of every answer: the platform-wide one serves exactly the others. The country is compared BYTE for byte, as the column is
     * declared, so a stored `kw` is not read as `KW`; `countryKey()` is what keeps what this class writes upper case.
     *
     * @return array<string, IntegrationSetting>
     */
    private function rowsOf(ProviderIdentity $provider): array
    {
        $rows = [];
        foreach (IntegrationSetting::where('provider', $provider->code())->orderBy('id')->get() as $row) {
            $further = (string) $row->getAttribute(self::ACCOUNT_KEY) === '' ? null : (int) $row->getKey();
            $rows[RowsOfAnAccount::keyOf(country: (string) $row->getAttribute(self::COUNTRY), furtherAccount: $further)] ??= $row;
        }

        return $rows;
    }

    /**
     * @param array<string, IntegrationSetting> $rows
     * @return list<string>
     */
    private static function countriesIn(array $rows): array
    {
        $countries = array_values(array_filter(array_map('strval', array_keys($rows)), static fn (string $country): bool => $country !== self::PLATFORM_WIDE && RowsOfAnAccount::furtherAccountIn($country) === null));
        sort($countries);

        return $countries;
    }

    /**
     * @param array<string, IntegrationSetting> $rows
     * @return list<string>
     */
    private static function furtherOnesIn(array $rows): array
    {
        return array_values(array_filter(array_map('strval', array_keys($rows)), static fn (string $key): bool => RowsOfAnAccount::furtherAccountIn($key) !== null));
    }

    /** The row to write, locked, creating one for this country if it has none. */
    private function lockedRow(ProviderIdentity $provider, string $country): IntegrationSetting
    {
        $rows = IntegrationSetting::where('provider', $provider->code());
        $further = RowsOfAnAccount::furtherAccountIn($country);
        if ($further !== null) {
            return $rows->whereKey($further)->lockForUpdate()->first() ?? throw ProviderAccountMissingException::of($this->account);
        }

        if ($this->rowsCarryACountry()) {
            $rows->where(self::COUNTRY, $country);
        }

        return $rows->lockForUpdate()->orderBy('id')->get()->first(static fn (IntegrationSetting $row): bool => (string) $row->getAttribute(self::ACCOUNT_KEY) === '')
            ?? new IntegrationSetting(['provider' => $provider->code()]);
    }

    /**
     * The settings a given row holds, which is what `config()` answers once the row is chosen: the carrier's defaults, over them what the
     * configuration says of the account of this country, over them what the account itself keeps.
     *
     * @param array<string, IntegrationSetting> $rows every row of the carrier
     */
    private function configOfTheRow(ProviderIdentity $provider, string $country, ?IntegrationSetting $row, array $rows): ProviderConfig
    {
        $stored = is_array($row?->settings) ? $row->settings : [];
        $further = RowsOfAnAccount::furtherAccountIn($country);
        $declared = $this->declaredOfTheAccount(provider: $provider, country: $country, stored: $stored);
        // A list a person has emptied names nothing, so what is declared of the account stands again.
        $kept = array_filter($stored, static fn (mixed $value, string|int $key): bool => $value !== [] || !isset($declared[$key]), ARRAY_FILTER_USE_BOTH);

        return new ProviderConfig(
            provider: $provider,
            enabled: (bool) ($row?->enabled ?? false),
            baseUrl: rtrim((string) ($row?->base_url ?: config('fulfillment.providers.' . $provider->code() . '.default_base_url')), '/'),
            settings: array_replace($this->registry->defaultSettings($provider), $declared, $kept),
            credentials: $this->decrypt($row),
            accountId: $row?->id,
            country: $further === null ? $country : (string) $row->getAttribute(self::COUNTRY),
            countriesWithTheirOwnAccount: self::countriesIn($rows),
            isFurther: $further !== null,
            hasFurtherAccounts: self::furtherOnesIn($rows) !== [],
        );
    }

    /**
     * What `config/fulfillment.php` says of the account of ONE country, under the carrier's `accounts` (c:353): the currencies it settles in and
     * the country its goods leave from. Read for that country's account and for no other -- it is not a default of the carrier, which every
     * account would inherit -- and what an account keeps itself always wins. A further account is another contract, so nothing is declared of it.
     *
     * @param array<string, mixed> $stored
     * @return array<string, mixed>
     */
    private function declaredOfTheAccount(ProviderIdentity $provider, string $country, array $stored): array
    {
        $accounts = RowsOfAnAccount::furtherAccountIn($country) === null ? (array) config('fulfillment.providers.' . $provider->code() . '.accounts', []) : [];

        return $accounts === [] ? [] : (array) ($accounts[ProviderStorefrontCountry::ofAccount(country: $country, settings: $stored)] ?? []);
    }

    /**
     * The id of the account an operation for this country runs against, or null while the carrier has no account at all (C-04).
     *
     * One number that says WHICH account, for a record that has to stay true after the account's settings change: `integration_settings`
     * is unique on (provider, country), so the row is the account, and the fallback is the same one every reader here uses -- the
     * country's own row where it has one, otherwise the platform-wide row. A snapshot keeps the id rather than the pair because the pair
     * can be rewritten (a platform-wide account given a country) while an id cannot.
     */
    public function accountIdFor(ProviderIdentity $provider, ?string $country = null): ?int
    {
        $rows = $this->rowsOf($provider);

        return ($rows[$this->accountAmong(rows: $rows, provider: $provider, country: $country)] ?? null)?->id;
    }

    /**
     * The countries this carrier has an account of its OWN for, in order. The platform-wide row is not one of them: it is what every country
     * without an account falls back to, and calling it a country would make a one-account platform look as though it served none.
     *
     * @return list<string>
     */
    public function countriesWithTheirOwnAccount(ProviderIdentity $provider): array
    {
        return self::countriesIn($this->rowsOf($provider));
    }

    /** What a country means as a key here: upper case without spaces, and the platform-wide row for anything that names no country. */
    private function countryKey(?string $country): string
    {
        $code = StorefrontCountry::of((string) $country);

        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : self::PLATFORM_WIDE;
    }

    /** The country whose row a save writes: the one of the account this manager speaks for, and otherwise the one the caller names. */
    private function countryWritten(ProviderIdentity $provider, ?string $country): string
    {
        return $this->speaksFor($provider)
            ? $this->accountAmong(rows: $this->account->id === null ? [] : $this->rowsOf($provider), provider: $provider, country: null)
            : $this->countryKey($country);
    }

    /** Whether the credentials table carries a country at all. Before the migration it does not, and nothing here reads one. */
    private function rowsCarryACountry(): bool
    {
        return $this->rowsCarryACountry ??= Schema::hasColumn('integration_settings', self::COUNTRY);
    }

    /**
     * @param bool|null $enabled null keeps the stored switch: a caller that only changes a map or a secret must not rewrite it from a stale read
     * @param string|null $baseUrl null keeps the stored address; an empty string resets it to the provider's default
     * @param array<string, mixed> $settings non-secret values to merge over the stored ones
     * @param array<string, string|null> $secrets only non-empty values replace a stored secret
     * @param list<string> $clearSecrets secrets to wipe explicitly
     * @param array<string, mixed> $auditContext extra facts for the audit entry of this change (for example a gate that was overridden)
     */
    public function save(
        ProviderIdentity $provider,
        ?bool $enabled,
        ?string $baseUrl,
        array $settings,
        array $secrets = [],
        array $clearSecrets = [],
        array $auditContext = [],
        ?string $country = null,
    ): void {
        if ($this->bookOf($provider) !== null) {
            throw new LogicException("The accounts of '{$provider->code()}' are written in its own book and not here.");
        }

        DB::transaction(function () use ($provider, $enabled, $baseUrl, $settings, $secrets, $clearSecrets, $auditContext, $country): void {
            $key = $this->rowsCarryACountry() ? $this->countryWritten($provider, $country) : self::PLATFORM_WIDE;
            $row = $this->lockedRow(provider: $provider, country: $key);
            $code = RowsOfAnAccount::furtherAccountIn($key) === null ? $key : (string) $row->getAttribute(self::COUNTRY);

            // The row of the country being WRITTEN, not whichever row a reader would fall back to: starting a second country's account from
            // the platform-wide one's settings would hand it the first country's map and its switch. What the configuration
            // says of this account is kept in the row with the carrier's defaults, and is no change a person made: once it is saved, an account
            // states whose it is by itself, and naming another default storefront later does not move it to another country.
            $wasEnabled = (bool) $row->enabled;
            $stored = is_array($row->settings) ? $row->settings : [];
            $declared = $this->declaredOfTheAccount(provider: $provider, country: $key, stored: $stored);
            $before = array_replace($this->registry->defaultSettings($provider), $declared, $stored);
            $enabled ??= $wasEnabled;

            $merged = $this->applyGoLive($wasEnabled, $before, array_replace($before, $settings), $enabled);

            $allowed = $this->secretKeysOf($provider);
            $credentials = $this->decrypt($row);
            $changedSecrets = [];
            foreach ($secrets as $key => $value) {
                if (in_array($key, $allowed, true) && is_string($value) && $value !== '') {
                    $credentials[$key] = $value;
                    $changedSecrets[] = $key;
                }
            }
            foreach ($clearSecrets as $key) {
                if (in_array($key, $allowed, true)) {
                    unset($credentials[$key]);
                    $changedSecrets[] = $key . ':cleared';
                }
            }

            $row->name = RowsOfAnAccount::furtherAccountIn($key) === null ? config('fulfillment.providers.' . $provider->code() . '.label', $provider->code()) : $row->name;
            $row->enabled = $enabled;

            if ($this->rowsCarryACountry()) {
                $row->setAttribute(self::COUNTRY, $code);
            }

            $row->base_url = $baseUrl === null ? $row->base_url : ($baseUrl === '' ? null : rtrim($baseUrl, '/'));
            $row->settings = $merged;
            $row->credentials = SealedSet::saved(stored: $row->credentials, keys: $credentials);
            $row->save();

            $this->audit->record(
                action: 'integration.provider_settings_updated',
                subject: ['type' => 'integration_setting', 'id' => $row->id],
                before: ['enabled' => $wasEnabled, 'settings' => $this->auditableSettings($before)],
                after: ['enabled' => $enabled, 'settings' => $this->auditableSettings($merged)],
                context: ['provider' => $provider->code(), 'country' => $code, 'secrets_changed' => $changedSecrets] + $auditContext,
                // Filed under the market whose company's account it is. The platform-wide account is no one market's, and its line names none.
                country: $code === self::PLATFORM_WIDE ? null : $code,
            );
        });
    }

    /**
     * A further account of this carrier in a country: another sign-in, another catalogue and another contract beside the one the country has.
     *
     * It starts shut, sells in no shop and takes no road. Its money is asked for and never assumed, because a figure of an account names no
     * currency and would otherwise be read in the configured one.
     *
     * @param string $key a short name that stays with the account; asking twice for the same one gives the same account
     * @param string $catalogueCurrency what its costs are stated in
     * @param non-empty-list<string> $settlementCurrencies what it pays over, and is paid, in
     */
    public function openFurther(ProviderIdentity $provider, string $country, string $key, string $catalogueCurrency, array $settlementCurrencies): ProviderAccount
    {
        $code = $this->countryKey($country);
        $currencies = array_map(static fn (string $code): string => (string) CurrencyCode::canonical($code), [$catalogueCurrency, ...$settlementCurrencies]);
        if (!FulfillmentSchema::countriesCanHaveFurtherAccounts() || $code === self::PLATFORM_WIDE || trim($key) === '' || $settlementCurrencies === [] || preg_grep('/^[A-Z]{3}$/', $currencies, PREG_GREP_INVERT) !== []) {
            throw new ProviderUnavailableException(translate('provider_account_not_supported'));
        }

        $named = ['provider' => $provider->code(), self::COUNTRY => $code, self::ACCOUNT_KEY => trim($key)];
        $row = IntegrationSetting::where($named)->first();
        if ($row === null) {
            $row = IntegrationSetting::create($named + [
                'name' => config('fulfillment.providers.' . $provider->code() . '.label', $provider->code()) . ' ' . trim($key),
                'enabled' => false,
                'settings' => [PricesOfAnAccount::CATALOGUE_CURRENCY => $currencies[0], WhatACourierIsPaidIn::SETTLEMENT_CURRENCIES => array_slice($currencies, 1), 'dry_run' => true],
            ]);
            $this->audit->record(
                action: 'integration.provider_account_opened',
                subject: ['type' => 'integration_setting', 'id' => $row->id],
                before: [],
                after: ['enabled' => false, 'settings' => $row->settings],
                context: ['provider' => $provider->code(), 'country' => $code, 'account_key' => trim($key)],
                country: $code,
            );
        }

        return ProviderAccount::further(provider: $provider, id: (int) $row->getKey(), country: $code);
    }

    public function putRuntimeSecret(ProviderIdentity $provider, string $key, ?string $value, ?string $country = null): void
    {
        $this->putRuntimeSecrets(provider: $provider, secrets: [$key => $value], country: $country);
    }

    /**
     * Store secrets the SYSTEM obtained (an access token and when it lapses), together: neither is true without the other. Read-modify-write
     * under a row lock so a concurrent admin save cannot be overwritten by it, nor overwrite it.
     *
     * @param array<string, string|null> $secrets a null or empty value forgets the secret
     */
    public function putRuntimeSecrets(ProviderIdentity $provider, array $secrets, ?string $country = null): void
    {
        DB::transaction(function () use ($provider, $secrets, $country): void {
            // The row the token was obtained FOR, so a token issued by one country's account is never written over another's. A country
            // without an account of its own has none to write to, which is the platform-wide row it reads from.
            $id = $this->accountIdFor(provider: $provider, country: $country);
            $row = $id === null ? null : IntegrationSetting::whereKey($id)->lockForUpdate()->first();
            if ($row === null) {
                return;
            }

            $credentials = array_filter(
                array_replace($this->decrypt($row), $secrets),
                static fn (mixed $value, string $key): bool => !array_key_exists($key, $secrets) || ($value !== null && $value !== ''),
                ARRAY_FILTER_USE_BOTH,
            );

            $row->credentials = SealedSet::saved(stored: $row->credentials, keys: $credentials);
            $row->save();
        });
    }

    /** Generate a fresh webhook secret and return it ONCE; only its presence is shown afterwards. */
    public function rotateWebhookSecret(ProviderIdentity $provider, ?string $country = null): string
    {
        $secret = Str::random(48);
        $this->save(
            provider: $provider,
            enabled: null,
            baseUrl: null,
            settings: [],
            secrets: ['webhook_secret' => $secret],
            country: $country,
        );

        return $secret;
    }

    /** @return array<string, mixed> */
    public function defaultSettings(ProviderIdentity $provider): array
    {
        return $this->registry->defaultSettings($provider);
    }

    /**
     * `go_live_at` records the moment AUTOMATIC outbound dispatch last became live (enabled, not dry-run, and automatic sending on).
     * Orders placed before it are held rather than shipped retroactively when an operator flips the switch; an order that waited
     * for approval during the controlled phase is never swept out by the switch, an operator sends it or leaves it.
     *
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, mixed>
     */
    private function applyGoLive(bool $wasEnabled, array $before, array $after, bool $enabled): array
    {
        $wasLive = self::isLive($wasEnabled, $before);
        $willBeLive = self::isLive($enabled, $after);

        if ($willBeLive && !$wasLive) {
            $after['go_live_at'] = now()->toDateTimeString();
        } elseif (!$willBeLive) {
            $after['go_live_at'] = null;
        }

        return $after;
    }

    /**
     * Would orders be sent without a person approving each one? Needs the provider on, sending on, automatic sending on, and
     * dry run off: the one definition the go-live timestamp and the go-live checklist both use.
     *
     * @param array<string, mixed> $settings
     */
    public static function isLive(bool $enabled, array $settings): bool
    {
        return $enabled
            && filter_var($settings['dispatch_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && filter_var($settings['auto_dispatch'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && !filter_var($settings['dry_run'] ?? true, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function auditableSettings(array $settings): array
    {
        unset($settings['field_maps'], $settings['status_map']);

        return $settings;
    }

    /** @return array<string, mixed> */
    private function decrypt(?IntegrationSetting $row): array
    {
        $credentials = SealedSet::open(stored: $row?->credentials);
        if ($credentials === null) {
            Log::warning('Provider credentials could not be decrypted; treating as unset.', ['provider' => $row->provider]);
        }

        return $credentials ?? [];
    }
}
