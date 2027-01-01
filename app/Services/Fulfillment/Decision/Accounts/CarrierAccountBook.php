<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Enums\Fulfillment\CarrierEnvironment;
use App\Enums\Fulfillment\OperationMode;
use App\Models\CarrierAccount;
use App\Models\CarrierAccountOperation;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Contracts\KeepsItsOwnAccounts;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Settings\SealedSet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * The accounts a shop holds at one company, as many as it has contracts: several in one branch, one in each of three, a trial one beside a live one.
 *
 * A company names this book in `config/fulfillment.php` as `carrier_accounts.<code>`: under `account_book` where all its accounts are here, under
 * `more_accounts` where one stood before in `integration_settings`. A key typed for one account is used for no other, and where an account fails nobody
 * else's is used in its place.
 */
class CarrierAccountBook implements KeepsItsOwnAccounts
{
    public const SERVICE = 'carrier_accounts.';

    public function __construct(
        private readonly string $provider,
        private readonly ProviderRegistry $registry,
        private readonly DecisionRecords $records,
        private readonly AuditLogger $audit,
    ) {
    }

    /** The book of one company. */
    public static function of(string $provider): self
    {
        return app(self::SERVICE . $provider);
    }

    /** @return list<ProviderConfig> */
    public function accounts(): array
    {
        if (!$this->isKept()) {
            return [];
        }

        $accounts = CarrierAccount::query()->ofProvider($this->provider)->orderBy('id')->get();
        $modes = CarrierAccountOperation::query()->where('provider', $this->provider)->whereIn('account_id', $accounts->modelKeys())->get()->groupBy('account_id');

        return $accounts->map(fn (CarrierAccount $account): ProviderConfig => $this->configOf($account, $modes->get($account->id)?->all() ?? []))->all();
    }

    public function account(int $id): ?ProviderConfig
    {
        $account = $this->find($id);

        return $account === null ? null : $this->configOf($account, CarrierAccountOperation::query()->where('provider', $this->provider)->where('account_id', $id)->get()->all());
    }

    public function find(int $id): ?CarrierAccount
    {
        return $this->isKept() ? CarrierAccount::query()->ofProvider($this->provider)->find($id) : null;
    }

    /** The account the company's messages come in for, by the key that stands in the address they are sent to. */
    public function withPublicKey(string $key): ?CarrierAccount
    {
        return $this->isKept() ? CarrierAccount::query()->ofProvider($this->provider)->where('public_key', $key)->first() : null;
    }

    /**
     * What an adapter and the standing engine read of an account. The switches the engine asks of every carrier follow from the modes of its operations: an
     * account with several services answers with the strictest here, and the parcel's own service is asked again before it is sent.
     *
     * @param list<CarrierAccountOperation> $modes
     */
    public function configOf(CarrierAccount $account, array $modes): ProviderConfig
    {
        $bookings = array_filter($modes, static fn (CarrierAccountOperation $row): bool => $row->operation?->makesABooking() && $row->mode !== OperationMode::Closed);
        $modesOfBookings = array_map(static fn (CarrierAccountOperation $row): OperationMode => $row->mode, $bookings);

        return new ProviderConfig(
            provider: $this->registry->declared($this->provider) ?? throw new LogicException("'{$this->provider}' is not declared in config/fulfillment.php."),
            enabled: $account->enabled,
            baseUrl: $this->addressOf($account),
            settings: array_replace($this->registry->defaultSettings($this->provider), (array) $account->settings, [
                'environment' => $account->environment->value,
                'branch' => $account->branch,
                'storefront_country' => $account->storefront_country,
                'merchant_number' => $account->merchant_number,
                'catalogue_currency' => $account->catalogue_currency,
                'parcel_currency' => $account->parcel_currency,
                'cash_currency' => $account->cash_currency,
                'settlement_currencies' => array_values(array_filter([$account->settlement_currency])),
                'dispatch_enabled' => $modesOfBookings !== [] && !$account->isStopped(),
                'dry_run' => $modesOfBookings === [] || in_array(OperationMode::Simulated, $modesOfBookings, true),
                'auto_dispatch' => $modesOfBookings !== [] && array_filter($modesOfBookings, static fn (OperationMode $mode): bool => $mode !== OperationMode::ByItself) === [],
            ]),
            credentials: SealedSet::open(stored: $account->getAttribute('credentials')) ?? [],
            accountId: $account->id,
            country: $account->country,
        );
    }

    /** @param array<string, mixed> $facts of `CarrierAccount::FACTS` */
    public function open(string $name, string $branch, CarrierEnvironment $environment, array $facts = []): CarrierAccount
    {
        $described = $this->registry->describe($this->provider)?->branch($branch) ?? throw new InvalidArgumentException("'{$this->provider}' has no branch '{$branch}'.");
        $this->records->begin();

        return DB::transaction(function () use ($name, $described, $environment, $facts): CarrierAccount {
            $account = new CarrierAccount([
                'name' => $name, 'provider' => $this->provider, 'branch' => $described->code, 'country' => $described->country, 'environment' => $environment,
                'enabled' => false, 'public_key' => Str::lower(Str::random(32)), 'settings' => [],
            ] + array_intersect_key($facts, array_flip(CarrierAccount::FACTS)));
            if (!CarrierAccount::query()->lockForUpdate()->exists()) {
                $account->forceFill(['id' => CarrierAccount::FIRST_NUMBER]);
            }
            $account->save();
            $this->write(action: 'integration.carrier_account_opened', account: $account, after: $this->plain($account));

            return $account;
        });
    }

    /**
     * @param array<string, mixed> $facts of `CarrierAccount::FACTS`
     * @param array<string, mixed> $settings what is the connector's own and not secret, laid over what is kept
     * @param array<string, string|null> $secrets only what was typed replaces what is kept
     * @param list<string> $forget
     */
    public function save(int $id, ?bool $enabled = null, array $facts = [], array $settings = [], array $secrets = [], array $forget = []): CarrierAccount
    {
        return DB::transaction(function () use ($id, $enabled, $facts, $settings, $secrets, $forget): CarrierAccount {
            $account = $this->locked($id);
            $before = $this->plain($account);
            $account->fill(array_intersect_key($facts, array_flip(CarrierAccount::FACTS)));
            $account->enabled = $enabled ?? $account->enabled;
            $account->settings = array_replace((array) $account->settings, $settings);
            if ($account->isDirty(['contract_number', 'contract_version'])) {
                // Another contract is proved anew.
                $account->forceFill(['contract_proof' => null, 'contract_proved_at' => null, 'contract_proved_by' => null]);
            }
            $changed = $this->writeSecrets($account, $secrets, $forget);
            $account->save();
            $this->write(action: 'integration.carrier_account_changed', account: $account, before: $before, after: $this->plain($account), context: ['secrets_changed' => $changed]);

            return $account;
        });
    }

    /** Somebody has the contract before them and says where its proof is kept. */
    public function proveContract(int $id, string $proof, ?int $by): void
    {
        $this->change($id, 'integration.carrier_contract_proved', ['contract_proof' => $proof, 'contract_proved_at' => now(), 'contract_proved_by' => $by]);
    }

    /** What the last look at the account came to. A look reads and never books, orders or subscribes to anything. */
    public function noteCheck(int $id, bool $passed, string $said): void
    {
        $this->locked($id)->forceFill(['checked_at' => now(), 'check_passed' => $passed, 'check_said' => Str::limit($said, 250, '')])->save();
    }

    /** No new booking leaves from this moment. What is on the road is still followed and may still be cancelled. */
    public function stop(int $id, string $because, ?int $by): void
    {
        $this->change($id, 'integration.carrier_account_stopped', ['stopped_at' => now(), 'stopped_by' => $by, 'stopped_because' => Str::limit($because, 250, '')]);
    }

    public function goOn(int $id): void
    {
        $this->change($id, 'integration.carrier_account_goes_on', ['stopped_at' => null, 'stopped_by' => null, 'stopped_because' => null]);
    }

    /**
     * Keeps what the company issued for these keys, such as a token and when it runs out, unless the keys were replaced in the meantime.
     *
     * @param array<string, mixed> $issued
     */
    public function keepIssued(int $id, string $key, string $issuedFor, array $issued): bool
    {
        return DB::transaction(function () use ($id, $key, $issuedFor, $issued): bool {
            $account = CarrierAccount::query()->ofProvider($this->provider)->whereKey($id)->lockForUpdate()->first();
            $stored = $account?->getAttribute('credentials');
            $kept = $account === null ? null : SealedSet::open(stored: $stored);
            if ($kept === null || ($kept[$key] ?? null) !== $issuedFor) {
                return false;
            }
            $account->setAttribute('credentials', SealedSet::saved(stored: $stored, keys: array_filter(array_replace($kept, $issued), static fn (mixed $value): bool => $value !== null)));
            $account->save();

            return true;
        });
    }

    private function isKept(): bool
    {
        return DecisionRecords::began() && $this->records->areReady();
    }

    private function addressOf(CarrierAccount $account): string
    {
        return rtrim((string) $this->registry->describe($this->provider)?->branch($account->branch)?->addressIn($account->environment), '/');
    }

    private function locked(int $id): CarrierAccount
    {
        return CarrierAccount::query()->ofProvider($this->provider)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /** @param array<string, mixed> $with */
    private function change(int $id, string $action, array $with): void
    {
        DB::transaction(function () use ($id, $action, $with): void {
            $account = $this->locked($id);
            $before = $account->only(array_keys($with));
            $account->forceFill($with)->save();
            $this->write(action: $action, account: $account, before: $before, after: $with);
        });
    }

    /** @return array<string, mixed> what may stand in the book of changes */
    private function plain(CarrierAccount $account): array
    {
        return $account->only(['provider', 'branch', 'country', 'environment', 'enabled', 'settings', ...CarrierAccount::FACTS]);
    }

    /** @param array<string, string|null> $secrets @param list<string> $forget @return list<string> which were changed, never to what */
    private function writeSecrets(CarrierAccount $account, array $secrets, array $forget): array
    {
        $typed = (array) config('fulfillment.providers.' . $this->provider . '.secret_keys', []);
        $stored = $account->getAttribute('credentials');
        $keys = SealedSet::open(stored: $stored) ?? [];
        $changed = [];
        foreach ($typed as $key) {
            if (in_array($key, $forget, true)) {
                unset($keys[$key]);
                $changed[] = $key . ':cleared';
            } elseif (is_string($secrets[$key] ?? null) && $secrets[$key] !== '') {
                $keys[$key] = $secrets[$key];
                $changed[] = $key;
            }
        }
        if ($changed !== []) {
            // What the company issued was issued for the keys before these, and so was the word that they work.
            $keys = array_intersect_key($keys, array_flip($typed));
            $account->forceFill(['checked_at' => null, 'check_passed' => null, 'check_said' => null]);
        }
        $account->setAttribute('credentials', SealedSet::saved(stored: $stored, keys: $keys));

        return $changed;
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after @param array<string, mixed> $context */
    private function write(string $action, CarrierAccount $account, array $before = [], array $after = [], array $context = []): void
    {
        $this->audit->record(
            action: $action, subject: ['type' => 'carrier_account', 'id' => $account->id], before: $before, after: $after,
            context: $context + ['provider' => $account->provider], country: $account->storefront_country,
        );
    }
}
