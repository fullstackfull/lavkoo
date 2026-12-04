<?php

namespace Tests\Feature\Catalogue;

use App\Models\FlashDeal;
use App\Utils\ProductManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsStorefrontVisibilityWorld;
use Tests\TestCase;

/**
 * B-354 and B-355: a flash or featured deal lists and COUNTS only the members the storefront may show, and the entry it is cached under
 * belongs to that storefront alone.
 *
 * Both halves were CODED and not MET, for the same reason: the code was read and believed. `FlashDeal::activeProducts()` goes through
 * `Product::active()`, which ends in `inCurrentStorefront()`, and `ProductManager::getPriorityWiseFlashDealsProductsQuery` and
 * `getFeaturedDealsProductList` write their entries under `storefrontCacheKey(...)`. What no test took was the MEASUREMENT: a deal whose
 * members are split across two markets, read from each of them, with the count the deal PUBLISHES beside the list it serves.
 *
 * The count matters on its own. `withCount('activeProducts as products_count')` is what the deal banner prints ("24 offers"), and it is
 * cached WITH the deal row, so a count taken in one market and served in another is a number a customer can check and find wrong. And
 * because the row and the count are cached together, an unkeyed cache would not merely mislabel the banner: the first market to warm the
 * entry would decide the banner of every market until the entry expired.
 *
 * TEETH, and the shape of it is worth stating because this class could not be run against a mutated application: changing `app/` is
 * outside what this lane may touch, so the discrimination is demonstrated INSIDE the class instead, against the un-narrowed read that
 * sits beside each narrowed one.
 *   - `test_the_deal_without_the_narrowing_holds_both_members` reads `FlashDeal::withCount('products')`, the relation `activeProducts()`
 *     wraps, and gets 2 in the market where the narrowed count is 1. So the 1 is produced by the narrowing and by nothing else: were
 *     `active()` dropped from `activeProducts()`, the four counting tests would read that same 2.
 *   - `test_an_entry_warmed_under_the_bare_key_is_not_served_to_a_market` puts a sentinel under the key the deal would be cached under
 *     if `storefrontCacheKey()` were the identity, and the Kuwaiti read does not see it. Were the keying removed, the market reads would
 *     be served each other's warmed entries, which is what the third and fourth tests here assert they are not.
 */
class AFlashDealCountsOnlyItsOwnMarketsMembersTest extends TestCase
{
    use BuildsStorefrontVisibilityWorld;

    private const DEAL = 1;

    private const SAUDI_PRODUCT = 1;

    private const KUWAITI_PRODUCT = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontVisibilityWorld();
        $this->seedTheDealAcrossTwoMarkets();
        Cache::flush();
    }

    /** One deal, one Saudi member and one Kuwaiti member, both of them products a customer may see in their own market. */
    private function seedTheDealAcrossTwoMarkets(): void
    {
        $this->insertProduct(id: self::SAUDI_PRODUCT, name: 'Saudi serum', extra: ['storefront_country' => 'SA']);
        $this->insertProduct(id: self::KUWAITI_PRODUCT, name: 'Kuwaiti serum', extra: ['storefront_country' => 'KW']);

        DB::table('flash_deals')->insert([
            'id' => self::DEAL,
            'title' => 'The deal of two markets',
            'deal_type' => 'flash_deal',
            'status' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);
        DB::table('flash_deal_products')->insert([
            ['flash_deal_id' => self::DEAL, 'product_id' => self::SAUDI_PRODUCT],
            ['flash_deal_id' => self::DEAL, 'product_id' => self::KUWAITI_PRODUCT],
        ]);

        DB::table('flash_deals')->insert([
            'id' => 2,
            'title' => 'The featured deal of two markets',
            'deal_type' => 'feature_deal',
            'status' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);
        DB::table('flash_deal_products')->insert([
            ['flash_deal_id' => 2, 'product_id' => self::SAUDI_PRODUCT],
            ['flash_deal_id' => 2, 'product_id' => self::KUWAITI_PRODUCT],
        ]);
    }

    /** @return array{count: int, ids: list<int>} what the deal publishes and what it serves, as one read gives them. */
    private function readTheDeal(): array
    {
        $answer = ProductManager::getPriorityWiseFlashDealsProductsQuery(id: self::DEAL);

        return [
            'count' => (int) $answer['flashDeal']['products_count'],
            'ids' => $this->idsOf($answer['flashDealProducts'] ?? []),
        ];
    }

    /** @return list<int> the ids the featured deal rail serves. */
    private function readTheFeaturedDeal(): array
    {
        return $this->idsOf(getFeaturedDealsProductList());
    }

    public function test_the_saudi_market_counts_and_lists_only_its_own_member(): void
    {
        $this->switchStorefrontsOn();
        $this->serveStorefront(country: 'SA');

        $this->assertSame(['count' => 1, 'ids' => [self::SAUDI_PRODUCT]], $this->readTheDeal());
    }

    public function test_the_kuwaiti_market_counts_and_lists_only_its_own_member(): void
    {
        $this->switchStorefrontsOn();
        $this->serveStorefront(country: 'KW');

        $this->assertSame(['count' => 1, 'ids' => [self::KUWAITI_PRODUCT]], $this->readTheDeal());
    }

    public function test_the_count_the_kuwaiti_market_warmed_is_not_served_to_the_saudi_one(): void
    {
        $this->switchStorefrontsOn();

        $this->serveStorefront(country: 'KW');
        $this->assertSame(['count' => 1, 'ids' => [self::KUWAITI_PRODUCT]], $this->readTheDeal(), 'the Kuwaiti read is the one that warms the cache');

        $this->serveStorefront(country: 'SA');
        $this->assertSame(['count' => 1, 'ids' => [self::SAUDI_PRODUCT]], $this->readTheDeal(), 'the Saudi market was served the entry Kuwait warmed');
    }

    public function test_the_featured_rail_serves_each_market_its_own_member(): void
    {
        $this->switchStorefrontsOn();

        $this->serveStorefront(country: 'KW');
        $this->assertSame([self::KUWAITI_PRODUCT], $this->readTheFeaturedDeal());

        $this->serveStorefront(country: 'SA');
        $this->assertSame([self::SAUDI_PRODUCT], $this->readTheFeaturedDeal());
    }

    public function test_the_two_markets_write_the_deal_under_two_different_keys(): void
    {
        $this->switchStorefrontsOn();

        $this->serveStorefront(country: 'KW');
        $kuwaitiKey = storefrontCacheKey(key: 'cache_flash_deal_' . self::DEAL);

        $this->serveStorefront(country: 'SA');
        $saudiKey = storefrontCacheKey(key: 'cache_flash_deal_' . self::DEAL);

        $this->assertNotSame($kuwaitiKey, $saudiKey, 'the two markets would share one cached deal row and one cached count');
    }

    public function test_the_two_markets_write_the_featured_rail_under_two_different_keys(): void
    {
        $this->switchStorefrontsOn();

        $this->serveStorefront(country: 'KW');
        $kuwaitiKey = storefrontCacheKey(key: 'cache_for_Featured_deals_products_list_' . getDefaultLanguage());

        $this->serveStorefront(country: 'SA');
        $saudiKey = storefrontCacheKey(key: 'cache_for_Featured_deals_products_list_' . getDefaultLanguage());

        $this->assertNotSame($kuwaitiKey, $saudiKey);
    }

    public function test_the_key_a_kuwaiti_read_writes_is_the_one_it_is_served_from(): void
    {
        $this->switchStorefrontsOn();
        $this->serveStorefront(country: 'KW');

        $this->readTheDeal();
        $this->readTheFeaturedDeal();

        $this->assertNotNull(Cache::get(storefrontCacheKey(key: 'cache_flash_deal_' . self::DEAL)), 'the deal row was not written under the Kuwaiti key');
        $this->assertNotNull(
            Cache::get(storefrontCacheKey(key: 'cache_for_Featured_deals_products_list_' . getDefaultLanguage())),
            'the featured rail was not written under the Kuwaiti key',
        );
    }

    /** The clearing registers are what `cacheForgetByKeys` walks, and a key missing from them is an entry no change to a product clears. */
    public function test_the_key_each_market_writes_is_registered_for_clearing(): void
    {
        $this->switchStorefrontsOn();
        $this->serveStorefront(country: 'KW');
        $this->readTheDeal();
        $this->readTheFeaturedDeal();

        $this->serveStorefront(country: 'SA');
        $this->readTheDeal();
        $this->readTheFeaturedDeal();

        $this->assertSame(
            ['storefront:KW:cache_flash_deal_1', 'cache_flash_deal_1'],
            Cache::get(CACHE_FLASH_DEAL_KEYS, []),
            'a flash deal key that is not registered is an entry no product change clears',
        );
        $this->assertCount(2, Cache::get(CACHE_FOR_FEATURED_DEAL_PRODUCTS_LIST, []));
    }

    /** The un-narrowed relation `activeProducts()` wraps: it holds both members, so the 1 the markets count is the narrowing's own work. */
    public function test_the_deal_without_the_narrowing_holds_both_members(): void
    {
        $this->switchStorefrontsOn();
        $this->serveStorefront(country: 'KW');

        $this->assertSame(2, (int) FlashDeal::withCount('products')->find(self::DEAL)->products_count);
        $this->assertSame(1, (int) FlashDeal::withCount('activeProducts')->find(self::DEAL)->active_products_count);
    }

    /** The key the deal would be cached under if the storefront were not part of it. A market that reads it is a market reading another's. */
    public function test_an_entry_warmed_under_the_bare_key_is_not_served_to_a_market(): void
    {
        $this->switchStorefrontsOn();
        Cache::put('cache_flash_deal_' . self::DEAL, 'a sentinel no market may be served', 600);

        $this->serveStorefront(country: 'KW');

        $this->assertSame(['count' => 1, 'ids' => [self::KUWAITI_PRODUCT]], $this->readTheDeal());
    }

    public function test_the_saudi_market_keeps_the_key_it_always_had(): void
    {
        $this->switchStorefrontsOn();
        $this->serveStorefront(country: 'SA');

        $this->assertSame('cache_flash_deal_1', storefrontCacheKey(key: 'cache_flash_deal_' . self::DEAL));
    }

    public function test_while_the_markets_are_off_the_whole_catalogue_is_one_deal_under_the_key_it_always_had(): void
    {
        $this->assertSame('cache_flash_deal_1', storefrontCacheKey(key: 'cache_flash_deal_' . self::DEAL));
        $this->assertSame(
            ['count' => 2, 'ids' => [self::SAUDI_PRODUCT, self::KUWAITI_PRODUCT]],
            $this->readTheDeal(),
            'a Saudi installation with the flag off must see the deal it always saw',
        );
    }
}
