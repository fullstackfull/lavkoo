<?php

namespace App\Services\SalesChannels\Amazon;

use App\Enums\SalesChannels\ChannelOrderStatus;
use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\ChannelAccountService;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Leaves an Amazon account that was set up for several countries with one of them (h:484).
 *
 * New accounts are made one for each country. One made before that holds two countries' listings, two currencies and two companies' orders, and a price
 * of ours has no one place to go. Nothing here guesses which row belongs where: the account is told the marketplaces it keeps, and each account then
 * reads its own listings from Amazon.
 *
 * Refused while anything would be left without an account: until each country given up has an account of its own that may do all that this one may, and
 * while an order bought there is unfinished here, because its shipment could then be confirmed nowhere.
 */
final class AmazonAccountCountries
{
    private const LEFT_THE_SHELF = [ChannelOrderStatus::Shipped, ChannelOrderStatus::Delivered, ChannelOrderStatus::Cancelled, ChannelOrderStatus::Returned, ChannelOrderStatus::Failed];

    public function __construct(private readonly ChannelAccountService $accounts)
    {
    }

    /** @return Collection<int, SalesChannelAccount> */
    public function accountsOfSeveral(): Collection
    {
        return SalesChannelAccount::where('channel', 'amazon')->orderBy('id')->get()
            ->filter(fn (SalesChannelAccount $account): bool => count($this->of($account)) > 1)->values();
    }

    /** @return list<string> the countries of the account's marketplaces; an empty one for a marketplace this platform does not know */
    public function of(SalesChannelAccount $account): array
    {
        return array_keys($this->marketplacesByCountry($account));
    }

    /** @throws InvalidArgumentException with what has to be done first */
    public function keepOnly(SalesChannelAccount $account, string $country, int $adminId): void
    {
        $marketplaces = $this->marketplacesByCountry($account);
        if (count($marketplaces) < 2) {
            throw new InvalidArgumentException('This account already sells in one country.');
        }
        if ($country === '' || !isset($marketplaces[$country])) {
            throw new InvalidArgumentException('Say which of its countries the account keeps: ' . implode(', ', array_filter(array_keys($marketplaces))) . '.');
        }

        $givenUp = array_diff_key($marketplaces, [$country => true]);
        foreach (array_keys($givenUp) as $other) {
            $this->refuseWithoutAnAccountOf((string) $other, $account);
        }
        $unfinished = $this->unfinishedOrdersOf($account, array_merge(...array_values($givenUp)));
        if ($unfinished > 0) {
            throw new InvalidArgumentException("{$unfinished} orders of the other countries, or of no marketplace this platform can read, are unfinished in this account. Finish them first.");
        }

        $this->accounts->update($account, ['settings' => ['marketplace_ids' => $marketplaces[$country]]], secrets: [], clearSecrets: [], adminId: $adminId);
    }

    private function refuseWithoutAnAccountOf(string $country, SalesChannelAccount $account): void
    {
        if ($country === '') {
            throw new InvalidArgumentException('The account holds a marketplace this platform does not know, so nobody can say which account takes it over.');
        }

        $ready = SalesChannelAccount::where('channel', 'amazon')->where('environment', $account->environment)
            ->where('external_account_id', $account->external_account_id)->whereKeyNot($account->getKey())->get()
            ->contains(fn (SalesChannelAccount $other): bool => $this->of($other) === [$country]
                && $other->connectionStatus()->isUsable()
                && array_diff((array) $account->capabilities, (array) $other->capabilities) === []
                && array_diff_key((array) $account->capability_approvals, (array) $other->capability_approvals) === []);
        if (!$ready) {
            throw new InvalidArgumentException("The same seller has no account of its own for {$country} whose connection is proven and which is approved for all this one is. Set it up first.");
        }
    }

    /** @param list<string> $marketplaceIds */
    private function unfinishedOrdersOf(SalesChannelAccount $account, array $marketplaceIds): int
    {
        $kept = array_diff(array_map(self::spelled(...), (array) $account->marketplace_ids), array_map(self::spelled(...), $marketplaceIds));

        return ExternalOrderMapping::where('account_id', $account->id)
            ->whereNotIn('status', array_column(self::LEFT_THE_SHELF, 'value'))->get(['id', 'snapshot'])
            ->reject(static fn (ExternalOrderMapping $order): bool => in_array(self::spelled(((array) $order->snapshot)['marketplace_id'] ?? ''), $kept, true))
            ->count();
    }

    /** @return array<string, list<string>> */
    private function marketplacesByCountry(SalesChannelAccount $account): array
    {
        return AmazonMarketplaceChoice::byCountry(marketplaceIds: array_map(strval(...), (array) $account->marketplace_ids));
    }

    private static function spelled(mixed $marketplaceId): string
    {
        return strtoupper(trim((string) $marketplaceId));
    }
}
