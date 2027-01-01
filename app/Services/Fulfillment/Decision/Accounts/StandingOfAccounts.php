<?php

namespace App\Services\Fulfillment\Decision\Accounts;

use App\Models\CarrierAccount;
use App\Models\CarrierAccountOperation;
use App\Models\CarrierAccountRoad;
use App\Models\CarrierAccountRole;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/** Reads what accounts may do, many at once: one question to each table however many accounts are asked about, and none where nothing was ever written. */
final readonly class StandingOfAccounts
{
    public function __construct(private ProviderRegistry $registry, private ProviderConnectionManager $connections, private DecisionRecords $records)
    {
    }

    public function of(AccountOfACompany $account): StandingOfAnAccount
    {
        return $this->ofMany([$account])[$account->key()];
    }

    /** The standing of the account a parcel travels under. */
    public function ofConfig(ProviderConfig $config): StandingOfAnAccount
    {
        return $this->of(self::named($config));
    }

    public static function named(ProviderConfig $config): AccountOfACompany
    {
        return new AccountOfACompany(provider: $config->provider->code(), id: (int) $config->accountId);
    }

    /**
     * @param list<AccountOfACompany> $accounts
     * @return array<string, StandingOfAnAccount> by the key of the account
     */
    public function ofMany(array $accounts): array
    {
        $accounts = array_values(array_combine(array_map(static fn (AccountOfACompany $account): string => $account->key(), $accounts), $accounts));
        $ids = array_unique(array_map(static fn (AccountOfACompany $account): int => $account->id, $accounts));
        $isWritten = $accounts !== [] && DecisionRecords::began() && $this->records->areReady();
        $read = static fn (string $model): Collection => $isWritten ? $model::query()->whereIn('account_id', $ids)->orderBy('id')->get() : new Collection();
        $roles = $read(CarrierAccountRole::class);
        $operations = $read(CarrierAccountOperation::class);
        $roads = $read(CarrierAccountRoad::class);
        $rows = $isWritten ? CarrierAccount::query()->whereKey($ids)->get()->keyBy('id') : new Collection();

        $standing = [];
        foreach ($accounts as $account) {
            $isOfIt = static fn (object $row): bool => $row->provider === $account->provider && $row->account_id === $account->id;
            $row = $rows->get($account->id);
            $row = $row?->provider === $account->provider ? $row : null;
            $own = $operations->filter($isOfIt)->values();
            $standing[$account->key()] = new StandingOfAnAccount(
                account: $account,
                row: $row,
                config: $account->id >= CarrierAccount::FIRST_NUMBER
                    ? ($row === null ? null : CarrierAccountBook::of($account->provider)->configOf($row, $own->all()))
                    : $this->configThatStoodBefore($account),
                describes: $this->registry->describe($account->provider),
                roles: $roles->filter($isOfIt)->values(),
                operations: $own,
                roads: $roads->filter($isOfIt)->values(),
            );
        }

        return $standing;
    }

    private function configThatStoodBefore(AccountOfACompany $account): ?ProviderConfig
    {
        $provider = $this->registry->identity($account->provider);
        if ($provider === null) {
            return null;
        }
        $named = $account->id === 0
            ? ProviderAccount::ofCountry(provider: $provider, country: ProviderConnectionManager::PLATFORM_WIDE)
            : ProviderAccount::recorded(provider: $provider, id: $account->id, country: ProviderConnectionManager::PLATFORM_WIDE);

        try {
            return $this->connections->forAccount($named)->config($provider);
        } catch (ProviderUnavailableException) {
            return null;
        }
    }
}
