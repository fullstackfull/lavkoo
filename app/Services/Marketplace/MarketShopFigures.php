<?php

namespace App\Services\Marketplace;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shops that sell in one market, and how many principals were granted it (L-13).
 *
 * **It lives here and not in the platform-admin service for the reason `SettlementTotals` gives.** Answering "which shops sell in Kuwait" means
 * naming `shops.seller_id`, and answering "how many of their people may work there" means asking `SellerMarketScope` for its table and its switch --
 * both of them the seller world, which the platform-admin area may not mention at all: `ReverseIsolationTest` scans every file of that area for the
 * seller vocabulary, the session guards and the credentials, and stops at the first one that names any of them. That guard is what keeps the platform
 * principal from acquiring a seller credential by accident, so the answer is an indirection and never a widening of the guard. The platform service
 * asks this class, exactly as it asks `SettlementTotals` for money and `ShopIssueCounts` for counts.
 *
 * **The POPULATION is the caller's, not this class's.** `pageOfMarket()` takes the query the platform's figures already use for every stock number
 * they report and only adds the shop columns to it. A second definition of "a live product of this market" here is how a market's vendor list and its
 * product count would come to disagree about which products are in it, with nothing to say which was right.
 */
#[Scoped]
final class MarketShopFigures
{
    /** The row of a shop's own account in the market grant table, rather than one of its staff. */
    private const OWN_ACCOUNT = SellerMarketScope::OWNER_STAFF_ID;

    /**
     * One page of the shops selling in a market, the one holding most of the market's catalogue first, then by id.
     *
     * A shop is named by `shops.name`, the trading name the storefront publishes to every shopper, and never by `sellers.f_name`, which is a person's
     * first name: what personal data a read of the platform API may show is an open owner decision (L-13), so the person is neither shown nor read.
     * This platform keeps one shop per account; where an account somehow has two, both members read the lowest-numbered of them, because both
     * subqueries order by the same id.
     *
     * @param Builder $population the caller's "a live product of this market" query, already narrowed to the market
     *
     * @return array{sellers: list<array{seller_id: int, shop_id: ?int, shop_name: ?string, status: ?string, live_products: int}>, has_more: bool}
     */
    public function pageOfMarket(Builder $population, int $offset, int $limit): array
    {
        $rows = $population
            ->where('products.added_by', 'seller')
            ->whereNotNull('sellers.id')
            ->groupBy('sellers.id', 'sellers.status')
            ->selectRaw('sellers.id AS account_id, sellers.status AS status, COUNT(products.id) AS live_products, ' . $this->shopOfTheAccount())
            ->orderByRaw('COUNT(products.id) DESC')
            ->orderBy('sellers.id')
            ->offset($offset)
            ->limit($limit + 1)
            ->get();

        return [
            'sellers' => $rows->take($limit)
                ->map(static fn (object $row): array => self::shopRow(id: (int) $row->account_id, account: $row, liveProducts: (int) $row->live_products))
                ->values()
                ->all(),
            'has_more' => $rows->count() > $limit,
        ];
    }

    /**
     * One page of the shops an alert counted, in the order they are given, each with the live products of the market it holds.
     *
     * Every shop of the list has a row: one that sells nothing in the market is still late or still waiting for a decision there, and one whose
     * account is gone is still behind the figure, with nothing left to say of it but its id.
     *
     * @param Builder $population the caller's "a live product of this market" query, already narrowed to the market
     * @param list<int> $shops
     *
     * @return array{sellers: list<array{seller_id: int, shop_id: ?int, shop_name: ?string, status: ?string, live_products: int}>, has_more: bool}
     */
    public function pageOfShops(Builder $population, array $shops, int $offset, int $limit): array
    {
        $page = array_slice($shops, $offset, $limit);
        $accounts = DB::table('sellers')
            ->whereIntegerInRaw('sellers.id', $page)
            ->selectRaw('sellers.id AS account_id, sellers.status AS status, ' . $this->shopOfTheAccount())
            ->get()
            ->keyBy('account_id');
        $liveProducts = $population
            ->where('products.added_by', 'seller')
            ->whereIntegerInRaw('products.user_id', $page)
            ->groupBy('products.user_id')
            ->selectRaw('products.user_id AS account_id, COUNT(products.id) AS live_products')
            ->pluck('live_products', 'account_id');

        return [
            'sellers' => array_map(
                static fn (int $shop): array => self::shopRow(id: $shop, account: $accounts->get($shop), liveProducts: (int) $liveProducts->get($shop, 0)),
                $page,
            ),
            'has_more' => count($shops) > $offset + $limit,
        ];
    }

    /** The columns that name the shop of the account a row is about, as SQL: nothing where this installation keeps no shops. */
    private function shopOfTheAccount(): string
    {
        $shopsRecorded = Schema::hasTable('shops');
        $shopOf = static fn (string $column): string => $shopsRecorded
            ? "(SELECT shops.{$column} FROM shops WHERE shops.seller_id = sellers.id ORDER BY shops.id LIMIT 1)"
            : 'NULL';

        return $shopOf('id') . ' AS shop_id, ' . $shopOf('name') . ' AS shop_name';
    }

    /** @return array{seller_id: int, shop_id: ?int, shop_name: ?string, status: ?string, live_products: int} */
    private static function shopRow(int $id, ?object $account, int $liveProducts): array
    {
        $shopId = (int) ($account->shop_id ?? 0);

        return [
            'seller_id' => $id,
            'shop_id' => $shopId === 0 ? null : $shopId,
            'shop_name' => $account?->shop_name === null ? null : (string) $account->shop_name,
            'status' => $account?->status === null ? null : (string) $account->status,
            'live_products' => $liveProducts,
        ];
    }

    /**
     * How many of a shop's principals were granted one market: the accounts, and the staff members, counted apart.
     *
     * Facts and not a presentation: whether the grant table exists at all, whether the switch that reads it is on, and the two counts. What an absent
     * table or a switched-off scope MEANS is the caller's to say, because a count alone cannot carry it -- "nobody is granted Kuwait" and "grants are
     * not enforced, so everybody reaches Kuwait" are opposite facts that look identical in a number.
     *
     * @return array{recorded: bool, enforced: bool, accounts: ?int, staff: ?int}
     */
    public function principalCountsOfMarket(string $market): array
    {
        if (!Schema::hasTable(SellerMarketScope::TABLE)) {
            return ['recorded' => false, 'enforced' => false, 'accounts' => null, 'staff' => null];
        }

        $granted = DB::table(SellerMarketScope::TABLE)->where('country', $market);

        return [
            'recorded' => true,
            'enforced' => app(SellerMarketScope::class)->enabled(),
            'accounts' => (clone $granted)->where('staff_id', self::OWN_ACCOUNT)->distinct()->count('seller_id'),
            'staff' => (clone $granted)->where('staff_id', '<>', self::OWN_ACCOUNT)->distinct()->count('staff_id'),
        ];
    }
}
