<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Models\DirectAccount;
use App\Services\AuditLogger;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Contracts\KeepsItsOwnAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use App\Services\Settings\SealedSet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * The accounts a shop holds at one company. An account is of one service, one environment and one country for good, and no account serves by default: an
 * operation names the one it is done under, or it is not done.
 */
abstract class DirectAccounts implements KeepsItsOwnAccounts
{
    public const WEBHOOK_KEY = 'webhook_key';

    private const OPENED = 'direct_account_was_opened';

    public function __construct(
        private readonly BusinessSettingRepositoryInterface $settings,
        private readonly AuditLogger $audit,
    ) {
    }

    abstract public static function code(): string;

    /** @return list<string> the keys a person types for an account of this service */
    abstract public function secretsOf(DirectService $service): array;

    /** @return list<DirectService> */
    abstract public function services(): array;

    /** A shop that never opened an account of any such company is known by its settings, and its database is asked nothing. */
    public static function wereEverOpened(): bool
    {
        return (int) getWebConfig(name: self::OPENED) === 1;
    }

    public static function identity(): ConfiguredProvider
    {
        return ConfiguredProvider::fromConfig(static::code()) ?? throw new LogicException(static::code() . ' is not declared in config/fulfillment.php.');
    }

    /** @return list<ProviderConfig> */
    public function accounts(): array
    {
        return DirectSchema::ready()
            ? DirectAccount::query()->where('provider', static::code())->orderBy('id')->get()->map($this->configOf(...))->values()->all()
            : [];
    }

    public function account(int $id): ?ProviderConfig
    {
        $account = DirectSchema::ready() ? DirectAccount::query()->where('provider', static::code())->find($id) : null;

        return $account === null ? null : $this->configOf($account);
    }

    public function configOf(DirectAccount $account): ProviderConfig
    {
        $kept = (array) $account->settings;
        $switches = [];
        foreach (DirectSwitch::values() as $name) {
            $switches[$name] = ($kept['switches'][$name] ?? false) === true;
        }

        return new ProviderConfig(
            provider: static::identity(),
            enabled: $account->enabled,
            baseUrl: rtrim((string) config('fulfillment.providers.' . static::code() . ".environments.{$account->service->value}.{$account->environment}"), '/'),
            settings: array_replace(self::defaults(), $kept, [
                'switches' => $switches,
                'service' => $account->service->value,
                'environment' => $account->environment,
                'currency' => $account->currency,
                WhatACourierIsPaidIn::SETTLEMENT_CURRENCIES => [$account->currency],
                'public_key' => $account->public_key,
                'dispatch_enabled' => $switches[DirectSwitch::Booking->value],
            ]),
            credentials: SealedSet::open(stored: $account->getAttribute('credentials')) ?? [],
            accountId: $account->id,
            country: $account->country,
        );
    }

    /** @return array<string, mixed> an account that nobody has set up rehearses, waits for a person before each parcel, and collects no cash */
    public static function defaults(): array
    {
        return ['dry_run' => true, 'auto_dispatch' => false, 'cod_verified' => false, 'go_live_at' => null, 'stock_minutes' => 30];
    }

    public static function serviceOf(ProviderConfig $account): DirectService
    {
        return DirectService::from($account->string('service'));
    }

    public function isOpen(ProviderConfig $account, DirectSwitch $switch): bool
    {
        return $account->enabled && ($account->get('switches', [])[$switch->value] ?? false) === true;
    }

    /** @throws DirectRefusal where the switch is shut */
    public function mustBeOpen(ProviderConfig $account, DirectSwitch $switch): void
    {
        if (!$this->isOpen($account, $switch)) {
            throw DirectRefusal::because('direct_switch_is_off', translate($switch->labelKey()));
        }
    }

    /** @throws DirectRefusal where the company has no such service or environment */
    public function open(string $name, DirectService $service, string $country, string $currency, string $environment = 'live', ?string $contract = null): DirectAccount
    {
        if (!in_array($service, $this->services(), true) || config('fulfillment.providers.' . static::code() . ".environments.{$service->value}.{$environment}") === null) {
            throw DirectRefusal::because('direct_no_such_environment', $environment);
        }
        // Before the account and not with it: another process that read the settings in between would hold the old ones for hours.
        if (!self::wereEverOpened()) {
            $this->settings->updateOrInsert(type: self::OPENED, value: 1);
        }
        $account = DirectAccount::create([
            'provider' => static::code(), 'service' => $service, 'environment' => $environment, 'name' => $name, 'enabled' => false, 'country' => strtoupper($country),
            'currency' => strtoupper($currency), 'contract_number' => $contract, 'public_key' => Str::lower(Str::random(32)), 'settings' => ['switches' => []] + self::defaults(),
        ]);
        $this->record(action: 'integration.direct_account_opened', account: $account, after: ['name' => $name, 'service' => $service->value, 'country' => $account->country]);

        return $account;
    }

    /**
     * Saving asks the company nothing and makes nothing there.
     *
     * @param array<string, mixed> $settings what is not secret, laid over what is kept
     * @param array<string, string|null> $secrets only what was typed replaces what is kept
     * @param list<string> $forget
     */
    public function save(int $id, ?string $name = null, ?bool $enabled = null, array $settings = [], array $secrets = [], array $forget = []): DirectAccount
    {
        return DB::transaction(function () use ($id, $name, $enabled, $settings, $secrets, $forget): DirectAccount {
            $account = DirectAccount::where('provider', static::code())->whereKey($id)->lockForUpdate()->firstOrFail();
            $before = ['name' => $account->name, 'enabled' => $account->enabled, 'settings' => $account->settings];

            $account->fill(array_filter(['name' => $name, 'enabled' => $enabled], static fn (mixed $value): bool => $value !== null));
            $kept = (array) $account->settings;
            if (isset($settings['switches'])) {
                $settings['switches'] = array_intersect_key($settings['switches'] + (array) ($kept['switches'] ?? []), array_flip(DirectSwitch::values()));
            }
            $account->settings = self::withItsFirstLiveMoment(before: $before, isEnabled: $account->enabled, settings: array_replace($kept, $settings));
            $changed = $this->writeSecrets($account, $secrets, $forget);
            $account->save();
            $this->record(
                action: 'integration.direct_account_changed',
                account: $account,
                before: $before,
                after: ['name' => $account->name, 'enabled' => $account->enabled, 'settings' => $account->settings],
                context: ['secrets_changed' => $changed],
            );

            return $account;
        });
    }

    /**
     * Changes the sealed keys of an account under a lock, by what is there at that moment.
     *
     * @param callable(array<string, mixed>): ?array<string, mixed> $change null leaves them as they are
     */
    public function reseal(int $id, callable $change): bool
    {
        return DB::transaction(static function () use ($id, $change): bool {
            $account = DirectAccount::whereKey($id)->lockForUpdate()->first();
            $kept = $account === null ? null : SealedSet::open(stored: $account->getAttribute('credentials'));
            $new = $kept === null ? null : $change($kept);
            if ($new === null) {
                return false;
            }
            $account->setAttribute('credentials', SealedSet::saved(stored: $account->getAttribute('credentials'), keys: $new));
            $account->save();

            return true;
        });
    }

    /** @return list<string> keys that were issued for the typed ones, and fall with them */
    protected function issued(): array
    {
        return [];
    }

    /** @param array<string, string|null> $secrets @param list<string> $forget @return list<string> which were changed, never to what */
    private function writeSecrets(DirectAccount $account, array $secrets, array $forget): array
    {
        $stored = $account->getAttribute('credentials');
        $keys = SealedSet::open(stored: $stored) ?? [];
        $changed = [];
        foreach ([...$this->secretsOf($account->service), self::WEBHOOK_KEY] as $key) {
            if (in_array($key, $forget, true)) {
                unset($keys[$key]);
                $changed[] = $key;
            } elseif (is_string($secrets[$key] ?? null) && $secrets[$key] !== '') {
                $keys[$key] = $secrets[$key];
                $changed[] = $key;
            }
        }
        if (array_diff($changed, [self::WEBHOOK_KEY]) !== []) {
            $keys = array_diff_key($keys, array_flip($this->issued()));
            $account->forceFill(['checked_at' => null]);
        }
        $account->setAttribute('credentials', SealedSet::saved(stored: $stored, keys: $keys));

        return $changed;
    }

    /** An order from before the account began to send by itself is not swept out by the switch, as with every other carrier. */
    private static function withItsFirstLiveMoment(array $before, bool $isEnabled, array $settings): array
    {
        $sendsByItself = static fn (bool $enabled, array $kept): bool => $enabled && ($kept['auto_dispatch'] ?? false) && !($kept['dry_run'] ?? true)
            && ($kept['switches'][DirectSwitch::Booking->value] ?? false);
        $did = $sendsByItself((bool) $before['enabled'], (array) $before['settings']);
        $does = $sendsByItself($isEnabled, $settings);

        return ['go_live_at' => match (true) {
            !$does => null,
            !$did => now()->toDateTimeString(),
            default => $settings['go_live_at'] ?? null,
        }] + $settings;
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after @param array<string, mixed> $context */
    private function record(string $action, DirectAccount $account, array $before = [], array $after = [], array $context = []): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'direct_account', 'id' => $account->id],
            before: $before,
            after: $after,
            context: $context + ['provider' => static::code()],
            country: $account->country === '' ? null : $account->country,
        );
    }
}
