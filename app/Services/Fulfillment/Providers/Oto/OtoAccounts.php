<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Models\OtoAccount;
use App\Models\OtoAccountBinding;
use App\Services\AuditLogger;
use App\Services\Fulfillment\ConfiguredProvider;
use App\Services\Fulfillment\Contracts\KeepsItsOwnAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Settings\SealedSet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * The accounts a shop holds at OTO: kept, read and chosen here and nowhere else.
 *
 * A parcel is sent on the one account that is kept for what the parcel is. Where two fit equally well nobody is chosen: a parcel on another company's
 * account is billed to that company, so the shop has to say which, and the page shows that it has not.
 */
class OtoAccounts implements KeepsItsOwnAccounts
{
    public const CODE = 'oto';

    /** The setting that says this shop has opened an account. A shop without one is known by it from the settings in hand, and its database is asked nothing. */
    public const OPENED = 'oto_account_was_opened';

    public const REFRESH_TOKEN = 'refresh_token';
    public const ACCESS_TOKEN = 'access_token';
    public const ACCESS_TOKEN_EXPIRES = 'access_token_expires_at';
    public const WEBHOOK_SECRET = 'webhook_secret';
    public const WEBHOOK_AUTHORIZATION = 'webhook_authorization';

    /** What a person may type. The access token is the system's own and is never taken from a form. */
    private const TYPED_SECRETS = [self::REFRESH_TOKEN, self::WEBHOOK_SECRET, self::WEBHOOK_AUTHORIZATION];

    public function __construct(private readonly AuditLogger $audit, private readonly BusinessSettingRepositoryInterface $settings)
    {
    }

    public static function wereEverOpened(): bool
    {
        return (int) getWebConfig(name: self::OPENED) === 1;
    }

    public static function identity(): ConfiguredProvider
    {
        return ConfiguredProvider::fromConfig(self::CODE) ?? throw new LogicException('OTO is not declared in config/fulfillment.php.');
    }

    /** @return list<ProviderConfig> */
    public function accounts(): array
    {
        return OtoSchema::ready()
            ? OtoAccount::query()->orderBy('id')->get()->map($this->configOf(...))->values()->all()
            : [];
    }

    public function account(int $id): ?ProviderConfig
    {
        $account = OtoSchema::ready() ? OtoAccount::find($id) : null;

        return $account === null ? null : $this->configOf($account);
    }

    public function configOf(OtoAccount $account): ProviderConfig
    {
        $settings = (array) $account->settings;
        $switches = (array) ($settings['switches'] ?? []);
        $settings['switches'] = array_map(static fn (string $name): bool => ($switches[$name] ?? false) === true, array_combine(OtoSwitch::values(), OtoSwitch::values()));

        return new ProviderConfig(
            provider: self::identity(),
            enabled: $account->enabled,
            baseUrl: $account->environment->baseUrl(),
            settings: array_replace(self::defaults(), $settings, [
                'name' => $account->name,
                'environment' => $account->environment->value,
                // What the dispatcher asks every carrier: for OTO a parcel goes out only where both its order and its shipment may be made.
                'dispatch_enabled' => $settings['switches'][OtoSwitch::Ordering->value] && $settings['switches'][OtoSwitch::Booking->value],
            ]),
            credentials: SealedSet::open(stored: $account->getAttribute('credentials')) ?? [],
            accountId: $account->id,
            country: $account->country,
        );
    }

    /** @return array<string, mixed> an account that nobody has set up rehearses, waits for a person before each parcel, and collects no cash */
    public static function defaults(): array
    {
        return ['dry_run' => true, 'auto_dispatch' => false, 'cod_verified' => false, 'go_live_at' => null];
    }

    public function isOpen(ProviderConfig $account, OtoSwitch $switch): bool
    {
        return $account->enabled && ($account->get('switches', [])[$switch->value] ?? false) === true;
    }

    /**
     * The account kept for these facts, or null where none fits or two fit equally.
     *
     * @param array<string, string|int|null> $facts by kind of binding
     */
    public function chooseFor(array $facts, OtoEnvironment $environment): ?OtoAccount
    {
        if (!OtoSchema::ready()) {
            return null;
        }

        $fitting = [];
        foreach (OtoAccount::query()->in($environment)->where('enabled', true)->with('bindings')->orderBy('id')->get() as $account) {
            $closeness = $this->closeness(account: $account, facts: $facts);
            if ($closeness !== null) {
                $fitting[$closeness][] = $account;
            }
        }
        krsort($fitting);
        $best = reset($fitting) ?: [];

        return count($best) === 1 ? $best[0] : null;
    }

    /** @param array<string, string|int|null> $facts @return int|null how many of its bindings speak of this, null where one of them excludes it */
    private function closeness(OtoAccount $account, array $facts): ?int
    {
        $matched = 0;
        foreach ($account->bindings->groupBy('kind') as $kind => $bound) {
            if (!$bound->contains(static fn (OtoAccountBinding $binding): bool => $binding->value === (string) ($facts[$kind] ?? ''))) {
                return null;
            }
            $matched++;
        }

        return $matched;
    }

    public function open(string $name, OtoEnvironment $environment, string $country = ''): OtoAccount
    {
        // Before the account and not with it: another process that read the settings in between would hold the old ones for hours.
        $this->noteThatOneIsOpened();
        $account = OtoAccount::create([
            'name' => $name,
            'environment' => $environment,
            'enabled' => false,
            'country' => $country,
            'public_key' => Str::lower(Str::random(32)),
            'settings' => ['switches' => []] + self::defaults(),
        ]);
        $this->record(action: 'integration.oto_account_opened', account: $account, after: ['name' => $name, 'environment' => $environment->value, 'country' => $country]);

        return $account;
    }

    /**
     * @param array<string, mixed> $settings what is not secret, laid over what is kept
     * @param array<string, string|null> $secrets only what was typed replaces what is kept
     * @param list<string> $forget
     */
    public function save(int $id, ?string $name = null, ?bool $enabled = null, array $settings = [], array $secrets = [], array $forget = []): OtoAccount
    {
        $this->noteThatOneIsOpened();

        return DB::transaction(function () use ($id, $name, $enabled, $settings, $secrets, $forget): OtoAccount {
            $account = OtoAccount::whereKey($id)->lockForUpdate()->firstOrFail();
            $before = ['name' => $account->name, 'enabled' => $account->enabled, 'settings' => $account->settings];

            $account->fill(array_filter(['name' => $name, 'enabled' => $enabled], static fn (mixed $value): bool => $value !== null));
            $kept = (array) $account->settings;
            if (isset($settings['switches'])) {
                $settings['switches'] = array_intersect_key($settings['switches'] + (array) ($kept['switches'] ?? []), array_flip(OtoSwitch::values()));
            }
            $account->settings = $this->withItsFirstLiveMoment(account: $account, before: $before, settings: array_replace($kept, $settings));
            $changed = $this->writeSecrets($account, $secrets, $forget);
            $account->save();
            $this->record(
                action: 'integration.oto_account_changed',
                account: $account,
                before: $before,
                after: ['name' => $account->name, 'enabled' => $account->enabled, 'settings' => $account->settings],
                context: ['secrets_changed' => $changed],
            );

            return $account;
        });
    }

    /** @param array<string, list<string|int>> $bindings by kind; a kind that is not named is emptied */
    public function bind(int $id, array $bindings): void
    {
        $rows = [];
        foreach ($bindings as $kind => $values) {
            if (!in_array($kind, OtoAccountBinding::KINDS, true)) {
                throw new InvalidArgumentException("An account of OTO is not bound to a '{$kind}'.");
            }
            foreach (array_unique(array_filter(array_map(static fn (mixed $value): string => trim((string) $value), $values))) as $value) {
                $rows[] = ['oto_account_id' => $id, 'kind' => $kind, 'value' => $value];
            }
        }

        DB::transaction(function () use ($id, $rows): void {
            $account = OtoAccount::whereKey($id)->lockForUpdate()->firstOrFail();
            $before = $account->bindings()->get(['kind', 'value'])->toArray();
            $account->bindings()->delete();
            array_map(static fn (array $row): OtoAccountBinding => OtoAccountBinding::create($row), $rows);
            $this->record(action: 'integration.oto_account_bound', account: $account, before: ['bindings' => $before], after: ['bindings' => $rows]);
        });
    }

    /**
     * Keeps a token OTO issued, unless the refresh token it came from has been replaced in the meantime: then it is of an account that is no
     * longer this one.
     *
     * @param array<string, string> $issued
     */
    public function keepToken(int $id, string $issuedFrom, array $issued): bool
    {
        return DB::transaction(function () use ($id, $issuedFrom, $issued): bool {
            $account = OtoAccount::whereKey($id)->lockForUpdate()->first();
            $kept = $account === null ? null : SealedSet::open(stored: $account->getAttribute('credentials'));
            if ($kept === null || ($kept[self::REFRESH_TOKEN] ?? null) !== $issuedFrom) {
                return false;
            }
            $account->setAttribute('credentials', SealedSet::saved(stored: $account->getAttribute('credentials'), keys: array_replace($kept, $issued)));
            $account->save();

            return true;
        });
    }

    /** Forgets this access token, and only this one: another worker may have a newer one in place already. */
    public function forgetToken(int $id, string $refused): void
    {
        DB::transaction(static function () use ($id, $refused): void {
            $account = OtoAccount::whereKey($id)->lockForUpdate()->first();
            $kept = $account === null ? null : SealedSet::open(stored: $account->getAttribute('credentials'));
            if ($kept === null || ($kept[self::ACCESS_TOKEN] ?? null) !== $refused) {
                return;
            }
            unset($kept[self::ACCESS_TOKEN], $kept[self::ACCESS_TOKEN_EXPIRES]);
            $account->setAttribute('credentials', SealedSet::saved(stored: $account->getAttribute('credentials'), keys: $kept));
            $account->save();
        });
    }

    private function noteThatOneIsOpened(): void
    {
        if (!self::wereEverOpened()) {
            $this->settings->updateOrInsert(type: self::OPENED, value: 1);
        }
    }

    /** @param array<string, string|null> $secrets @param list<string> $forget @return list<string> which were changed, never to what */
    private function writeSecrets(OtoAccount $account, array $secrets, array $forget): array
    {
        $stored = $account->getAttribute('credentials');
        $keys = SealedSet::open(stored: $stored) ?? [];
        $changed = [];
        foreach (self::TYPED_SECRETS as $key) {
            if (in_array($key, $forget, true)) {
                unset($keys[$key]);
                $changed[] = $key . ':cleared';
            } elseif (is_string($secrets[$key] ?? null) && $secrets[$key] !== '') {
                $keys[$key] = $secrets[$key];
                $changed[] = $key;
            }
        }
        if (array_intersect([self::REFRESH_TOKEN, self::REFRESH_TOKEN . ':cleared'], $changed) !== []) {
            // Another refresh token is another account's: the old access token, and what was learnt with it, are not of it.
            unset($keys[self::ACCESS_TOKEN], $keys[self::ACCESS_TOKEN_EXPIRES]);
            $account->forceFill(['abilities' => null, 'package_name' => null, 'checked_at' => null]);
        }
        $account->setAttribute('credentials', SealedSet::saved(stored: $stored, keys: $keys));

        return $changed;
    }

    /** An order from before the account began to send by itself is not swept out by the switch, as with every other carrier. */
    private function withItsFirstLiveMoment(OtoAccount $account, array $before, array $settings): array
    {
        $sendsByItself = static fn (bool $enabled, array $kept): bool => $enabled && ($kept['auto_dispatch'] ?? false) && !($kept['dry_run'] ?? true)
            && ($kept['switches'][OtoSwitch::Ordering->value] ?? false) && ($kept['switches'][OtoSwitch::Booking->value] ?? false);
        $did = $sendsByItself((bool) $before['enabled'], (array) $before['settings']);
        $does = $sendsByItself($account->enabled, $settings);

        return ['go_live_at' => match (true) {
            !$does => null,
            !$did => now()->toDateTimeString(),
            default => $settings['go_live_at'] ?? null,
        }] + $settings;
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after @param array<string, mixed> $context */
    private function record(string $action, OtoAccount $account, array $before = [], array $after = [], array $context = []): void
    {
        $this->audit->record(
            action: $action,
            subject: ['type' => 'oto_account', 'id' => $account->id],
            before: $before,
            after: $after,
            context: $context,
            country: $account->country === '' ? null : $account->country,
        );
    }
}
