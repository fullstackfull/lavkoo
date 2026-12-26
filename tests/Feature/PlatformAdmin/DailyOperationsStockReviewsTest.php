<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformStockReviews;
use Illuminate\Support\Facades\DB;
use Tests\Support\SeedsPlatformMarketData;

/**
 * L2-2 of GCC-20's daily operations: asking a seller to review the stock of one of their products.
 *
 * **It writes no stock, and that is the first thing asked here**: the whole catalogue is held byte for byte across an ask, so the row this action
 * writes cannot quietly become a correction to a shelf. The rest is what the owner asked of every act of this class -- the market, the company and the
 * employee's scope, the capability apart from the reads, the class above the capability, the second factor on the write and not on the read, and the
 * refusals read one by one rather than assumed.
 *
 * Its rate limit is the open-request rule, so it is asked here as a rule and not as a count: one ask per product stands until somebody closes it,
 * whoever asks.
 */
class DailyOperationsStockReviewsTest extends PlatformAdminTestCase
{
    use SeedsPlatformMarketData;

    private const LIST = self::PREFIX . '/stock-reviews';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
    }

    public function test_an_operator_of_the_market_asks_the_seller_and_the_row_and_the_trail_both_say_what_was_asked(): void
    {
        $product = $this->sellersProduct(market: 'KW');
        $operator = $this->operator(countries: ['KW']);

        $response = $this->postJson(self::LIST, ['product_id' => $product, 'note' => 'Three customers say it is out'], $this->bearer($operator['token']))->assertOk();

        $this->assertSame($product, $response->json('data.product_id'));
        $this->assertSame(10, $response->json('data.seller_id'));
        $this->assertSame('KW', $response->json('data.market'));

        $row = DB::table(PlatformStockReviews::TABLE)->latest('id')->first();
        $this->assertNotNull($row);
        $this->assertSame($product, (int) $row->product_id);
        $this->assertSame(10, (int) $row->seller_id);
        $this->assertSame('KW', $row->storefront_country);
        $this->assertSame($operator['admin']['id'], (int) $row->requested_by);
        $this->assertSame('Three customers say it is out', $row->note);
        $this->assertNull($row->closed_at, 'an ask is open when it is made');

        $line = DB::table('platform_admin_audit_logs')->where('action', 'stock_reviews.ask')->latest('id')->first();
        $this->assertNotNull($line, 'the act wrote a line of the trail');
        $this->assertSame('KW', $line->market);
        $this->assertSame(
            [
                'after' => ['open_review_id' => (int) $row->id],
                'before' => ['open_review_id' => null],
                'product_id' => $product,
                'review_id' => (int) $row->id,
                'seller_id' => 10,
                'status' => 200,
            ],
            $this->sortedByKey((array) json_decode((string) $line->context, true)),
            'the line says which product was asked about and of whom',
        );
    }

    /** THE SENTENCE THE ROW OF THE CANDIDATE LIST IS BUILT ON: the seller still decides, so nothing of the catalogue moves. */
    public function test_asking_writes_no_stock_and_touches_no_product_row_at_all(): void
    {
        $product = $this->sellersProduct(market: 'KW');
        $operator = $this->operator(countries: ['KW']);
        $catalogue = DB::table('products')->orderBy('id')->get()->toJson();
        $sellers = DB::table('sellers')->orderBy('id')->get()->toJson();

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($operator['token']))->assertOk();

        $this->assertSame($catalogue, DB::table('products')->orderBy('id')->get()->toJson(), 'the ask wrote to the catalogue');
        $this->assertSame($sellers, DB::table('sellers')->orderBy('id')->get()->toJson(), 'the ask wrote to a shop');
    }

    public function test_a_product_of_another_country_is_refused_and_so_is_that_market_s_list(): void
    {
        $product = $this->sellersProduct(market: 'AE');
        $kuwait = $this->operator(countries: ['KW']);

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($kuwait['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'market_not_allowed');

        $this->getJson(self::LIST . '?market=AE', $this->bearer($kuwait['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'market_not_allowed');

        $this->assertSame(0, DB::table(PlatformStockReviews::TABLE)->count(), 'the refusal asked nothing');
    }

    public function test_a_level_one_grant_holding_every_capability_reaches_neither_the_list_nor_the_ask(): void
    {
        $product = $this->sellersProduct(market: 'KW');
        $monitor = $this->operator(countries: ['KW'], level: PlatformAdminGrant::LEVEL_MONITOR);

        foreach ([['GET', self::LIST . '?market=KW', []], ['POST', self::LIST, ['product_id' => $product]]] as [$method, $uri, $body]) {
            $this->json($method, $uri, $body, $this->bearer($monitor['token']))
                ->assertStatus(403)
                ->assertJsonPath('errors.0.code', 'level_not_allowed');
        }

        $this->assertSame(0, DB::table(PlatformStockReviews::TABLE)->count());
    }

    public function test_the_capability_is_asked_for_as_well_as_the_level(): void
    {
        $product = $this->sellersProduct(market: 'KW');
        $withoutTheKey = $this->operator(
            countries: ['KW'],
            capabilities: array_values(array_diff(PlatformAdminGrant::CAPABILITIES, [PlatformAdminGrant::CAPABILITY_STOCK_REVIEWS])),
        );

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($withoutTheKey['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'capability_not_allowed')
            ->assertJsonPath('errors.0.capability', PlatformAdminGrant::CAPABILITY_STOCK_REVIEWS);
    }

    /** The key is apart from `products` and `inventory` on purpose: reading a market's shelves is not writing to its sellers about them. */
    public function test_the_key_is_not_one_of_the_reads_of_the_same_rows(): void
    {
        $product = $this->sellersProduct(market: 'KW');
        $reader = $this->operator(countries: ['KW'], capabilities: [
            PlatformAdminGrant::CAPABILITY_PRODUCTS,
            PlatformAdminGrant::CAPABILITY_INVENTORY,
        ]);

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($reader['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'capability_not_allowed');
    }

    public function test_without_a_second_factor_proved_minutes_ago_the_ask_is_refused_and_the_list_is_not(): void
    {
        config(['gcc.platform_admin.mfa.required' => true]);

        $product = $this->sellersProduct(market: 'KW');
        $stale = $this->operator(countries: ['KW'], tokenOverrides: ['mfa_method' => 'totp']);

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($stale['token']))
            ->assertStatus(403)
            ->assertJsonPath('errors.0.code', 'step_up_required');

        $this->getJson(self::LIST . '?market=KW', $this->bearer($stale['token']))->assertOk();

        DB::table('platform_admin_tokens')->where('token_hash', hash('sha256', $stale['token']))->update(['stepped_up_at' => now()]);

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($stale['token']))->assertOk();
    }

    /** One open ask per product, whoever asks: this action's rate limit, and stricter than a count. */
    public function test_a_second_ask_about_one_product_is_refused_while_the_first_stands(): void
    {
        $product = $this->sellersProduct(market: 'KW');
        $first = $this->operator(countries: ['KW']);
        $second = $this->operator(countries: null);

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($first['token']))->assertOk();

        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($second['token']))
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'stock_review_already_open');

        $this->assertSame(1, DB::table(PlatformStockReviews::TABLE)->count(), 'the second ask wrote nothing');

        // Closed, it may be asked again -- which is what makes this a limit on the OPEN ask and not a ban.
        DB::table(PlatformStockReviews::TABLE)->update(['closed_at' => now(), 'closed_by' => $first['admin']['id']]);
        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($first['token']))->assertOk();
        $this->assertSame(2, DB::table(PlatformStockReviews::TABLE)->count());
    }

    public function test_the_shop_that_counts_its_stock_has_answered_and_nobody_else_has(): void
    {
        $product = $this->sellersProduct(market: 'KW');
        $operator = $this->operator(countries: ['KW']);
        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($operator['token']))->assertOk();

        $reviews = app(PlatformStockReviews::class);
        $reviews->answeredBy(productId: $product, sellerId: 11);
        $this->assertNull(DB::table(PlatformStockReviews::TABLE)->value('closed_at'), 'another shop answers nothing');

        $reviews->answeredBy(productId: $product, sellerId: 10);
        $this->assertNotNull(DB::table(PlatformStockReviews::TABLE)->value('closed_at'));
        $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($operator['token']))->assertOk();
    }

    public function test_an_in_house_product_and_a_shop_that_is_no_longer_one_are_refused_with_the_same_answer(): void
    {
        $operator = $this->operator(countries: null);
        $inHouse = $this->sellersProduct(market: 'SA', sellerId: null);
        $pending = $this->sellersProduct(market: 'SA', sellerId: 11);
        $deleted = $this->sellersProduct(market: 'SA', sellerId: 12);
        $missing = $this->sellersProduct(market: 'SA', sellerId: 9_999);

        foreach ([$inHouse, $pending, $deleted, $missing] as $product) {
            $this->postJson(self::LIST, ['product_id' => $product], $this->bearer($operator['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'product_has_no_seller');
        }

        $this->assertSame(0, DB::table(PlatformStockReviews::TABLE)->count());
    }

    public function test_a_product_that_is_not_there_is_not_found_and_a_product_id_that_is_not_an_id_is_refused(): void
    {
        $operator = $this->operator(countries: null);

        $this->postJson(self::LIST, ['product_id' => 999_999], $this->bearer($operator['token']))
            ->assertStatus(404)
            ->assertJsonPath('errors.0.code', 'product_not_found');

        foreach ([null, '', 'seven', '0', -3, ['1']] as $given) {
            $this->postJson(self::LIST, ['product_id' => $given], $this->bearer($operator['token']))
                ->assertStatus(422)
                ->assertJsonPath('errors.0.code', 'invalid_field')
                ->assertJsonPath('errors.0.field', 'product_id');
        }
    }

    public function test_the_list_is_of_one_market_and_shows_the_open_asks_first(): void
    {
        $operator = $this->operator(countries: null);
        $kuwait = $this->sellersProduct(market: 'KW');
        $emirates = $this->sellersProduct(market: 'AE');

        $this->postJson(self::LIST, ['product_id' => $kuwait], $this->bearer($operator['token']))->assertOk();
        $this->postJson(self::LIST, ['product_id' => $emirates], $this->bearer($operator['token']))->assertOk();
        DB::table(PlatformStockReviews::TABLE)->where('product_id', $kuwait)->update(['closed_at' => now()]);
        $stillOpen = $this->sellersProduct(market: 'KW');
        $this->postJson(self::LIST, ['product_id' => $stillOpen], $this->bearer($operator['token']))->assertOk();

        $page = $this->getJson(self::LIST . '?market=KW', $this->bearer($operator['token']))->assertOk();

        $this->assertSame([$stillOpen, $kuwait], array_column($page->json('data'), 'product_id'), 'one market, open first');
        $this->assertSame([true, false], array_column($page->json('data'), 'open'));
        $this->assertSame(2, $page->json('meta.total'), "the other market's ask is not counted here");

        $this->getJson(self::LIST . '?market=all', $this->bearer($operator['token']))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'one_market_only');
    }

    public function test_a_note_longer_than_the_limit_is_refused_rather_than_clipped(): void
    {
        $operator = $this->operator(countries: null);
        $product = $this->sellersProduct(market: 'SA');

        $this->postJson(self::LIST, ['product_id' => $product, 'note' => str_repeat('a', PlatformStockReviews::NOTE_LIMIT + 1)], $this->bearer($operator['token']))
            ->assertStatus(422)
            ->assertJsonPath('errors.0.code', 'invalid_field')
            ->assertJsonPath('errors.0.field', 'note');

        $this->assertSame(0, DB::table(PlatformStockReviews::TABLE)->count());
    }

    /** Before the migration has run this part says it is unavailable, rather than reading a table that is not there. */
    public function test_before_the_migration_the_ask_and_its_list_answer_that_the_service_is_unavailable(): void
    {
        $operator = $this->operator(countries: null);
        $this->rollBackPlatformAdminLevelTwoMigrations();

        foreach ([['GET', self::LIST . '?market=SA', []], ['POST', self::LIST, ['product_id' => 1]]] as [$method, $uri, $body]) {
            $this->json($method, $uri, $body, $this->bearer($operator['token']))
                ->assertStatus(503)
                ->assertJsonPath('errors.0.code', 'stock_reviews_not_migrated');
        }
    }

    /**
     * @param list<string>|null $countries
     * @param list<string>|null $capabilities
     * @param array<string, mixed> $tokenOverrides
     *
     * @return array{admin: array<string, mixed>, token: string}
     */
    private function operator(?array $countries, int $level = PlatformAdminGrant::LEVEL_DAILY_OPERATIONS, ?array $capabilities = null, array $tokenOverrides = []): array
    {
        $admin = $this->platformAdmin($countries, grantOverrides: [
            'level' => $level,
            'capabilities' => json_encode($capabilities ?? PlatformAdminGrant::CAPABILITIES),
        ]);

        return ['admin' => $admin, 'token' => $this->mintToken($admin, $tokenOverrides)];
    }

    /** One product of one market, of the approved shop unless another seller is named. */
    private function sellersProduct(string $market, ?int $sellerId = 10): int
    {
        $id = ((int) DB::table('products')->max('id')) + 1;
        $this->product(id: $id, country: $market, stock: 0, sellerId: $sellerId);

        return $id;
    }
}
