<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderFulfillmentItem;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Decision\Accounts\RoadsOfAccounts;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Support\Collection;

/**
 * Divides the lines an order has with one supplier into the parcels they can leave in: each further account sends its own, and so does each service of it,
 * such as goods that come from abroad. The accounts that stood before are not divided: lines that name two of them wait for a person, as they always did.
 */
class GoodsOfOneSupplier
{
    public function __construct(private readonly RoadsOfAccounts $roads, private readonly ProviderConnectionManager $connections)
    {
    }

    /**
     * @param Collection<int, ProviderFulfillmentItem> $lines
     * @return list<Collection<int, ProviderFulfillmentItem>> one where nothing divides them
     */
    public function of(Collection $lines, ProviderIdentity $provider): array
    {
        if (!DecisionRecords::began()) {
            return [$lines];
        }

        $parts = [];
        foreach ($lines->groupBy(static fn (ProviderFulfillmentItem $line): int => self::furtherAccountOf($line, $provider)) as $account => $ofOneAccount) {
            $services = $account === 0 ? [] : $this->servicesOf($ofOneAccount, ProviderAccount::recorded(provider: $provider, id: $account, country: ProviderConnectionManager::PLATFORM_WIDE));
            $byService = $ofOneAccount->groupBy(static fn (ProviderFulfillmentItem $line): string => (string) ($services[(string) $line->external_product_id] ?? ''));
            $parts = [...$parts, ...$byService->values()->all()];
        }

        return $parts;
    }

    private static function furtherAccountOf(ProviderFulfillmentItem $line, ProviderIdentity $provider): int
    {
        $account = (int) OwnershipHistory::accountIdOf($line);

        return ProviderAccount::recorded(provider: $provider, id: $account, country: ProviderConnectionManager::PLATFORM_WIDE)->isFurther() ? $account : 0;
    }

    /** @return array<string, string|null> none where the account has gone: its parcel waits for a person undivided */
    private function servicesOf(Collection $lines, ProviderAccount $account): array
    {
        try {
            return $this->roads->servicesOf($lines->map(static fn (ProviderFulfillmentItem $line): string => (string) $line->external_product_id)->all(), $this->connections->forAccount($account)->config($account->provider));
        } catch (ProviderUnavailableException) {
            return [];
        }
    }
}
