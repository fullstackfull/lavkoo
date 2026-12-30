<?php

namespace Tests\Feature\Storefront;

use App\Models\Redirect;
use App\Services\Seo\SlugRedirectSuggester;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSeoRedirectRules;
use Tests\TestCase;

/**
 * The 301 a slug change leaves behind belongs to the market of the thing that moved (A1-V2).
 *
 * `ApplySeoRedirects` reads the rules per market and the unmarked rows are the DEFAULT market's, so the rule
 * `SlugRedirectSuggester` wrote -- which named no market whatever product had moved -- was served to Saudi shoppers for a product that
 * was not theirs, while Kuwait, whose product it was, went on answering 404 on the old URL. A 301 is remembered by a browser and by a
 * search engine, so it is not a mistake a later fix undoes.
 *
 * The "already exists" guard had the same hole from the other side: one market's rule for a path stood in for every market's, so the
 * first storefront to move a product stopped the other five from ever getting their own rule.
 *
 * Measured at the suggester, which is the one writer of these rules, with the real migration's column under it
 * ({@see BuildsSeoRedirectRules}). Brands and categories pass no market and are meant to: they own no market column, and which markets
 * show them is `storefront_entity_visibility`, not a column of their own.
 */
class SlugRedirectBelongsToItsMarketTest extends TestCase
{
    use BuildsSeoRedirectRules;

    private const OLD = 'vitamin-c-1000';

    private const NEW = 'vitamin-c-1000mg';

    private const FROM = '/product/vitamin-c-1000';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheRedirectTable();
        Cache::forget(Redirect::ACTIVE_CACHE_KEY);
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.default_country' => 'SA', 'gcc.storefronts.countries.KW.active' => true]);
        app(StorefrontMarketRows::class)->forget();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('redirects');
        Cache::forget(Redirect::ACTIVE_CACHE_KEY);

        parent::tearDown();
    }

    public function test_the_rule_names_the_market_of_the_product_that_moved(): void
    {
        $this->assertSame('KW', $this->marketOfTheRuleMade(market: 'KW'));
    }

    public function test_a_product_of_the_default_market_gets_a_rule_of_the_default_market(): void
    {
        $this->assertSame('SA', $this->marketOfTheRuleMade(market: 'SA'));
    }

    public function test_a_lower_case_market_is_written_as_the_column_is_compared(): void
    {
        $this->assertSame('KW', $this->marketOfTheRuleMade(market: 'kw'), 'the market is compared byte for byte, so the stamp decides the case');
    }

    public function test_the_old_address_of_a_shop_leads_to_the_page_a_shop_has(): void
    {
        $made = app(SlugRedirectSuggester::class)->suggest('vendor', 'rose-house', 'rose-garden');

        $this->assertSame([route('vendor-shop', ['slug' => 'rose-house'], false), route('vendor-shop', ['slug' => 'rose-garden'], false)], [$made->from_path, $made->to_path]);
    }

    public function test_a_thing_that_owns_no_market_leaves_the_unmarked_rule_it_always_left(): void
    {
        $made = app(SlugRedirectSuggester::class)->suggest('brand', 'bayer', 'bayer-gulf');

        $this->assertInstanceOf(Redirect::class, $made);
        $this->assertNull(DB::table('redirects')->where('id', $made->id)->value(StorefrontMarketRows::COLUMN));
    }

    public function test_with_storefronts_switched_off_the_rule_carries_no_market(): void
    {
        config(['gcc.storefronts.enabled' => false]);
        app(StorefrontMarketRows::class)->forget();

        $this->assertNull($this->marketOfTheRuleMade(market: 'KW'), 'the switch off writes the row it always wrote');
    }

    public function test_another_markets_rule_for_the_same_path_does_not_stop_this_markets_rule(): void
    {
        $this->aRuleOf('SA', self::FROM, '/product/something-saudi');

        $made = $this->ruleMade(market: 'KW');

        $this->assertInstanceOf(Redirect::class, $made, 'Kuwait never got a rule because Saudi Arabia already had one for that path');
        $this->assertSame('KW', DB::table('redirects')->where('id', $made->id)->value(StorefrontMarketRows::COLUMN));
        $this->assertSame(2, DB::table('redirects')->where('from_path', self::FROM)->count());
    }

    public function test_the_same_markets_rule_still_stops_a_second_one(): void
    {
        $this->aRuleOf('KW', self::FROM, '/product/an-operators-own-choice');

        $this->assertNull($this->ruleMade(market: 'KW'), 'a rule an operator may have customized is never overwritten');
        $this->assertSame(1, DB::table('redirects')->where('from_path', self::FROM)->count());
    }

    public function test_an_unmarked_rule_stops_a_rule_of_the_default_market(): void
    {
        $this->aRuleOf(null, self::FROM, '/product/written-before-the-column');

        $this->assertNull($this->ruleMade(market: 'SA'), 'the unmarked rows are the default market\'s, so that path is already covered there');
    }

    public function test_an_unmarked_rule_does_not_stop_another_markets_rule(): void
    {
        $this->aRuleOf(null, self::FROM, '/product/written-before-the-column');

        $this->assertInstanceOf(Redirect::class, $this->ruleMade(market: 'KW'), 'an unmarked rule is not Kuwait\'s');
    }

    private function ruleMade(string $market): ?Redirect
    {
        return app(SlugRedirectSuggester::class)->suggest(
            entityType: 'product',
            oldSlug: self::OLD,
            newSlug: self::NEW,
            market: $market,
        );
    }

    private function marketOfTheRuleMade(string $market): ?string
    {
        $made = $this->ruleMade(market: $market);

        $this->assertInstanceOf(Redirect::class, $made, 'no rule was made, so there is no market to read');

        return DB::table('redirects')->where('id', $made->id)->value(StorefrontMarketRows::COLUMN);
    }
}
