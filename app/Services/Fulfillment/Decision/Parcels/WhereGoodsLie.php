<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Enums\Fulfillment\PatternOfAPlace;
use App\Models\ProviderFulfillmentItem;
use App\Models\Warehouse;
use App\Services\Fulfillment\Contracts\ProviderIdentity;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Contracts\TellsWhereItsGoodsLie;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ProviderStorefrontCountry;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\DestinationCountryCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The places the goods of some lines leave from, in a fixed number of questions whatever their number.
 *
 * A product a company holds lies with that company. Any other lies in a warehouse of its seller: the only one that has enough of it, or the only one there is.
 * Where several could send it the warehouse is not known, and only their country is, if it is the same: nobody is taken for being the first or the default.
 * The country a product is sold in never answers for the place it lies in.
 */
final class WhereGoodsLie
{
    private const SUPPLIES = 'dropshipping_supplier';

    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly ProviderConnectionManager $connections,
        private readonly StandingOfAccounts $standing,
        private readonly TablesOfTheShop $tables,
    ) {
    }

    /**
     * @param Collection<int, GoodsLine> $lines
     * @return array<int, PlaceOfGoods> by the number of the line
     */
    public function of(Collection $lines): array
    {
        [$held, $own] = $lines->partition(fn (GoodsLine $line): bool => $this->holderOf($line) !== null);

        return $this->withACompany($held) + $this->inAWarehouse($own);
    }

    private function holderOf(GoodsLine $line): ?ProviderIdentity
    {
        return $line->holder === null || $line->holder === ProviderFulfillmentItem::SOURCE_IN_HOUSE ? null : $this->registry->identity($line->holder);
    }

    /** @param Collection<int, GoodsLine> $lines @return array<int, PlaceOfGoods> */
    private function withACompany(Collection $lines): array
    {
        $accounts = [];
        foreach ($lines->groupBy(fn (GoodsLine $line): string => $line->holder . '|' . $line->market()) as $ofOneMarket) {
            $provider = $this->holderOf($ofOneMarket->first());
            $connector = $this->registry->connector($provider->code());
            $open = $ofOneMarket->filter(static fn (GoodsLine $line): bool => $line->accountId === null);
            $named = $open->isNotEmpty() && $connector instanceof TellsWhereItsGoodsLie ? $connector->accountsOfProducts($open->map->productId()->unique()->values()->all()) : [];
            $stoodBefore = null;
            foreach ($ofOneMarket as $line) {
                // An order line that records no account was placed under the platform-wide one; a basket asks which it would be.
                $number = $line->accountId ?? $named[$line->productId()] ?? ($line->isPlaced ? 0 : null);
                $accounts[$line->id] = $number !== null
                    ? new AccountOfACompany($provider->code(), $number)
                    : $stoodBefore ??= StandingOfAccounts::named($this->connections->config($provider, $line->market()));
            }
        }
        $standing = $accounts === [] ? [] : $this->standing->ofMany(array_values($accounts));

        return array_map(static function (AccountOfACompany $account) use ($standing): PlaceOfGoods {
            $config = $standing[$account->key()]->config;

            return new PlaceOfGoods(
                from: $config === null ? null : ProviderStorefrontCountry::ofAccount(country: $config->country, settings: $config->settings()),
                heldBy: $account,
                isSuppliedByHolder: config("fulfillment.providers.{$account->provider}.role") === self::SUPPLIES,
            );
        }, $accounts);
    }

    /** @param Collection<int, GoodsLine> $lines @return array<int, PlaceOfGoods> */
    private function inAWarehouse(Collection $lines): array
    {
        if ($lines->isEmpty()) {
            return [];
        }
        $sellers = $lines->pluck('sellerId')->unique()->values()->all();
        $warehouses = !$this->tables->has('warehouses') ? new Collection() : DB::table('warehouses')->where('status', Warehouse::STATUS_ACTIVE)
            ->where(static fn ($of) => $of->whereIn('seller_id', $sellers)->when(in_array(0, $sellers, true), static fn ($either) => $either->orWhereNull('seller_id')))
            ->orderBy('id')->get();
        $stock = $warehouses->isEmpty() || !$this->tables->has('warehouse_stock') ? new Collection() : DB::table('warehouse_stock')
            ->whereIn('warehouse_id', $warehouses->pluck('id'))->whereIn('product_id', $lines->map->productId()->unique())->where('quantity', '>', 0)->get(['warehouse_id', 'product_id', 'quantity']);
        $stores = $this->storesOfCompanies($warehouses);

        $places = [];
        foreach ($lines as $line) {
            $ofTheSeller = $warehouses->filter(static fn (object $one): bool => (int) $one->seller_id === $line->sellerId);
            $holding = $stock->where('product_id', $line->productId());
            $enough = $holding->filter(static fn (object $one): bool => (int) $one->quantity >= $line->quantity);
            $could = $holding->isEmpty() ? $ofTheSeller : $ofTheSeller->whereIn('id', ($enough->isEmpty() ? $holding : $enough)->pluck('warehouse_id'));
            $countries = $could->map(static fn (object $one): ?string => DestinationCountryCode::of($one->country_code ?? null))->unique();
            $warehouseId = $could->count() === 1 ? (int) $could->first()->id : null;
            $places[$line->id] = new PlaceOfGoods(
                from: $countries->count() === 1 ? $countries->first() : null,
                warehouseId: $warehouseId,
                heldBy: $warehouseId === null ? null : ($stores[$warehouseId] ?? null),
            );
        }

        return $places;
    }

    /**
     * A warehouse of ours that stands in the house of a company, by what the owner wrote down about the places of that company.
     *
     * @return array<int, AccountOfACompany> by warehouse; where two companies claim one, neither counts
     */
    private function storesOfCompanies(Collection $warehouses): array
    {
        if ($warehouses->isEmpty() || !$this->tables->has('carrier_places')) {
            return [];
        }
        $patterns = array_map(static fn (PatternOfAPlace $one): string => $one->value, array_filter(PatternOfAPlace::cases(), static fn (PatternOfAPlace $one): bool => $one->mayHoldTheGoods()));

        return DB::table('carrier_places')->where('is_active', true)->whereIn('pattern', array_values($patterns))->whereIn('warehouse_id', $warehouses->pluck('id'))
            ->get(['warehouse_id', 'provider', 'account_key'])->groupBy('warehouse_id')
            ->map(static fn (Collection $claims): Collection => $claims->map(static fn (object $one): string => $one->provider . ':' . (int) $one->account_key)->unique())
            ->filter(static fn (Collection $keys): bool => $keys->count() === 1)
            ->map(static fn (Collection $keys): ?AccountOfACompany => AccountOfACompany::ofKey($keys->first()))->filter()->all();
    }
}
