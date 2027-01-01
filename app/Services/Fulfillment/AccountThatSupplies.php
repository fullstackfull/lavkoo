<?php

namespace App\Services\Fulfillment;

use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Accounts\DecisionRecords;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use Illuminate\Support\Collection;

/**
 * Whose goods a product is: the account of the carrier whose item it is matched to.
 *
 * A product is matched once, so where the match is in a further account's list ({@see RowsOfAnAccount}) that account supplies it, whichever
 * country its warehouse stands in. Everything else is supplied by the account its shop's country has always had, as it was before a country
 * could have two. A further account that has gone or is switched off still supplies it: no other is used in its place.
 */
class AccountThatSupplies
{
    public function __construct(private readonly ProviderConnectionManager $connections)
    {
    }

    /**
     * @param string|null $market the country of the shop the product is sold in
     * @param string|null $variantKey one variant of it, null for the product as a whole
     */
    public function of(ProviderIdentity $provider, int $productId, ?string $market, ?string $variantKey = null): ProviderConfig
    {
        $ofTheCountry = $this->connections->config($provider, $market);
        if (!DecisionRecords::began()) {
            return $ofTheCountry;
        }

        $matches = ProviderProductMapping::where('provider', $provider->code())->where('product_id', $productId)->orderBy('id')->get();
        $match = self::matchOf($matches, $variantKey);

        return (int) $match?->getAttribute(RowsOfAnAccount::ACCOUNT) === 0 ? $ofTheCountry : $this->configOfTheMatch($provider, $match);
    }

    /** The further account in whose list a match stands. */
    public function configOfTheMatch(ProviderIdentity $provider, ProviderProductMapping $match): ProviderConfig
    {
        return $this->connections
            ->forAccount(ProviderAccount::recorded(provider: $provider, id: (int) $match->getAttribute(RowsOfAnAccount::ACCOUNT), country: (string) $match->getAttribute(RowsOfAnAccount::COLUMN)))
            ->config($provider);
    }

    /**
     * The further accounts that supply some lines, in one question for all of them. A line left out is supplied by the account of its shop's country.
     *
     * @param array<int, array{product: int, variant: string}> $lines
     * @return array<int, int> the account by the key of its line
     */
    public function furtherOnesOf(ProviderIdentity $provider, array $lines): array
    {
        return array_map(static fn (ProviderProductMapping $match): int => (int) $match->getAttribute(RowsOfAnAccount::ACCOUNT), $this->furtherMatchesOf($provider, $lines));
    }

    /**
     * The same with the items they are matched to.
     *
     * @param array<int, array{product: int, variant: string}> $lines
     * @return array<int, ProviderProductMapping> by the key of its line
     */
    public function furtherMatchesOf(ProviderIdentity $provider, array $lines): array
    {
        if ($lines === [] || !DecisionRecords::began()) {
            return [];
        }
        $matches = ProviderProductMapping::where('provider', $provider->code())->whereIn('product_id', array_unique(array_column($lines, 'product')))->orderBy('id')->get()->groupBy('product_id');

        return array_filter(
            array_map(static fn (array $line): ?ProviderProductMapping => self::matchOf($matches->get($line['product'], new Collection()), $line['variant']), $lines),
            static fn (?ProviderProductMapping $match): bool => (int) $match?->getAttribute(RowsOfAnAccount::ACCOUNT) > 0,
        );
    }

    /** @param Collection<int, ProviderProductMapping> $matches of one product */
    private static function matchOf(Collection $matches, ?string $variantKey): ?ProviderProductMapping
    {
        return $variantKey === null
            ? $matches->first(static fn (ProviderProductMapping $mapping): bool => (int) $mapping->getAttribute(RowsOfAnAccount::ACCOUNT) > 0)
            : $matches->firstWhere('variant_key', $variantKey) ?? $matches->firstWhere('variant_key', '');
    }
}
