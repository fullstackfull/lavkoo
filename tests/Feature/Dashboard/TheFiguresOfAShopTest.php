<?php

namespace Tests\Feature\Dashboard;

use App\Services\Dashboard\SalesFigures;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * What the seller app is told about a period, asked over HTTP as the app asks it. Today is Monday, 15 March 2027, at noon.
 *
 * Shop 1 sells in Saudi Arabia, Kuwait and Bahrain and shop 2 is somebody else's. Product 11 is Saudi, 12 and 13 are Kuwaiti, 14 is of Bahrain.
 */
class TheFiguresOfAShopTest extends TestCase
{
    use GrantsSellerMarkets;
    use SellsInSeveralCurrencies;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const FIGURES = 'seller-center/figures';

    private const STAFF_TOKEN = 'a-staff-token-that-is-longer-than-thirty-characters';

    private int $orders = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheReviewTables();
        $this->createTheSellerCentreTables();
        DB::table('business_settings')->insert(['type' => 'stock_limit', 'value' => '10']);
        Schema::dropIfExists('translations');
        Schema::create('translations', static function (Blueprint $table): void {
            $table->id();
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key')->nullable();
            $table->longText('value');
        });
        DB::table('currencies')->insert(array_map(static fn (string $code): array => ['name' => $code, 'symbol' => $code, 'code' => $code, 'exchange_rate' => '1', 'status' => 1], ['KWD', 'BHD']));
        $this->insertSellerProduct(id: 11, sellerId: self::SELLER, market: 'SA', stock: 90, unitPrice: 10);
        $this->insertSellerProduct(id: 12, sellerId: self::SELLER, market: 'KW', stock: 3, unitPrice: 10);
        $this->insertSellerProduct(id: 13, sellerId: self::SELLER, market: 'KW', stock: 0, unitPrice: 10);
        $this->insertSellerProduct(id: 14, sellerId: self::SELLER, market: 'BH', stock: 60, unitPrice: 10);
        $this->insertSellerProduct(id: 21, sellerId: self::OTHER_SELLER, market: 'SA', stock: 70, unitPrice: 10);
        $this->switchMarketScopesOn();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('translations');
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    public function test_a_shop_is_told_what_it_sold_itself_and_nothing_of_anybody_else(): void
    {
        $this->aSale(on: '2027-03-10 09:00', amount: 100, units: 2);
        $this->aSale(on: '2027-03-10 21:00', amount: 700, product: 21, units: 9, soldBy: self::OTHER_SELLER);
        $this->aSale(on: '2027-03-10 22:00', amount: 5000, product: 11, units: 50, soldAs: 'admin');

        $answer = $this->figures()->assertOk()->json();

        $this->assertSame([1, 1], [$answer['orders']['value'], $answer['orders']['paid']]);
        $this->assertEquals([['SAR', 100]], $this->moneyOf($answer));
        $this->assertSame(['delivered' => 1], $this->stagesOf($answer));
        $this->assertSame([[3, 9]], $this->hoursOf($answer));
        $this->assertSame([[11, 2]], $this->productsOf($answer));
        $this->assertSame(['plenty' => 2, 'low' => 1, 'sold_out' => 1], $answer['stock']);

        $other = $this->figures(token: self::OTHER_SELLER_TOKEN)->assertOk()->json();

        $this->assertEquals([1, [['SAR', 700]], [[21, 9]], ['plenty' => 1, 'low' => 0, 'sold_out' => 0]], [$other['orders']['value'], $this->moneyOf($other), $this->productsOf($other), $other['stock']]);
    }

    public function test_money_of_two_currencies_stands_in_two_blocks_and_is_never_added(): void
    {
        $this->aSale(on: '2027-03-10 09:00', amount: 40, market: 'KW', currency: 'KWD', product: 12);
        $this->aSale(on: '2027-03-10 10:00', amount: 100);
        $this->aSale(on: '2027-03-11 10:00', amount: 150);
        $this->aSale(on: '2027-03-12 10:00', amount: 900, paid: false);
        $this->aSale(on: '2027-02-10 10:00', amount: 50);

        $answer = $this->figures()->assertOk()->json();
        [$riyals, $dinars] = $answer['sales'];

        $this->assertEquals([['SAR', 250], ['KWD', 40]], $this->moneyOf($answer));
        $this->assertEquals([2, 50, 400, 100, 150, 0], [$riyals['decimals'], $riyals['before'], $riyals['change'], $riyals['series'][9], $riyals['series'][10], $riyals['series'][11]]);
        $this->assertEquals([3, 0, null, 40], [$dinars['decimals'], $dinars['before'], $dinars['change'], $dinars['series'][9]]);
        $this->assertStringContainsString('250.00', $riyals['text']);
        $this->assertStringContainsString('40.000', $dinars['text']);
        $this->assertSame([4, 3], [$answer['orders']['value'], $answer['orders']['paid']]);
    }

    public function test_the_average_order_and_what_did_not_stay_sold_are_told_in_each_money_of_the_shop(): void
    {
        $this->aSale(on: '2027-03-10 09:00', amount: 100);
        $this->aSale(on: '2027-03-10 10:00', amount: 50, status: 'returned');
        $this->aSale(on: '2027-03-11 10:00', amount: 30, paid: false, status: 'canceled');
        $this->aSale(on: '2027-03-11 11:00', amount: 900, product: 21, status: 'returned', soldBy: self::OTHER_SELLER);
        $this->aSale(on: '2027-02-10 10:00', amount: 40, status: 'returned');
        $this->aSale(on: '2027-03-12 11:00', amount: 2.5, market: 'KW', currency: 'KWD', product: 12, paid: false, status: 'failed');

        $sales = $this->figures()->assertOk()->json('sales');
        [$riyals, $dinars] = $sales;

        $this->assertSame(['SAR', 'KWD'], array_column($sales, 'currency'));
        $this->assertEquals([2, 75, 40, 80, 40], [$riyals['paid'], $riyals['average'], $riyals['average_before'], $riyals['back'], $riyals['back_before']]);
        $this->assertSame([[2, 50], [0, 30], [0, 0], [null, null]], array_map(static fn (int $day): array => [$riyals['paid_series'][$day], $riyals['back_series'][$day]], [9, 10, 11, 15]));
        $this->assertSame([15, 1, 15, 40], [count($riyals['paid_series_before']), $riyals['paid_series_before'][9], count($riyals['back_series_before']), $riyals['back_series_before'][9]]);
        $this->assertSame([0, 0, null, null, 2.5], [$dinars['value'], $dinars['paid'], $dinars['average'], $dinars['average_text'], $dinars['back']]);
        $this->assertStringContainsString('75.00', $riyals['average_text']);
        $this->assertStringContainsString('80.00', $riyals['back_text']);
        $this->assertStringContainsString('2.500', $dinars['back_text']);
    }

    public function test_what_came_back_is_told_of_the_chosen_market_alone(): void
    {
        array_map(fn (string $market) => $this->grantMarket(sellerId: self::SELLER, market: $market), ['SA', 'KW']);
        $this->aSale(on: '2027-03-10 10:00', amount: 50, status: 'returned');
        $this->aSale(on: '2027-03-12 11:00', amount: 20, market: 'KW', currency: 'KWD', product: 12, status: 'returned');
        $this->aSale(on: '2027-03-12 12:00', amount: 7, market: 'BH', currency: 'BHD', product: 14, status: 'returned');

        $told = fn (?string $chosen): array => array_map(static fn (array $block): array => [$block['currency'], $block['back']], $this->figures(chosen: $chosen)->assertOk()->json('sales'));

        $this->assertSame([[['SAR', 50], ['KWD', 20]], [['KWD', 20]]], [$told(null), $told('KW')]);
    }

    public function test_a_grant_is_not_read_while_the_markets_of_shops_are_not_switched_on(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');
        config([SellerMarketScope::SWITCH => false]);
        $this->aSale(on: '2027-03-10 09:00', amount: 100);

        $answer = $this->figures()->assertOk()->json();

        $this->assertEquals([1, [['SAR', 100]], ['plenty' => 2, 'low' => 1, 'sold_out' => 1]], [$answer['orders']['value'], $this->moneyOf($answer), $answer['stock']]);
    }

    /** @return iterable<string, array{0: list<string>, 1: ?string, 2: int, 3: list<array{string, int}>, 4: list<array{int, int}>, 5: array<string, int>}> what is granted, what is asked for, and what is told of it */
    public static function markets(): iterable
    {
        yield 'a shop nothing limits' => [[], null, 3, [['SAR', 100], ['KWD', 20], ['BHD', 7]], [[11, 5], [12, 4], [14, 3]], ['plenty' => 2, 'low' => 1, 'sold_out' => 1]];
        yield 'two markets of three' => [['SA', 'KW'], null, 2, [['SAR', 100], ['KWD', 20]], [[11, 5], [12, 4]], ['plenty' => 1, 'low' => 1, 'sold_out' => 1]];
        yield 'one of the two' => [['SA', 'KW'], 'KW', 1, [['KWD', 20]], [[12, 4]], ['plenty' => 0, 'low' => 1, 'sold_out' => 1]];
        yield 'the one there is' => [['BH'], null, 1, [['BHD', 7]], [[14, 3]], ['plenty' => 1, 'low' => 0, 'sold_out' => 0]];
    }

    #[DataProvider('markets')]
    public function test_every_figure_is_of_the_markets_that_were_granted_and_of_the_one_that_is_chosen(array $granted, ?string $chosen, int $orders, array $money, array $products, array $stock): void
    {
        array_map(fn (string $market) => $this->grantMarket(sellerId: self::SELLER, market: $market), $granted);
        $this->aSale(on: '2027-03-10 09:00', amount: 100, units: 5);
        $this->aSale(on: '2027-03-10 10:00', amount: 20, market: 'KW', currency: 'KWD', product: 12, units: 4);
        $this->aSale(on: '2027-03-10 11:00', amount: 7, market: 'BH', currency: 'BHD', product: 14, units: 3);

        $answer = $this->figures(chosen: $chosen)->assertOk()->json();
        $report = $this->sellerApi('GET', 'seller-center/reports/orders?date_type=this_month', headers: $chosen === null ? [] : ['X-Storefront' => $chosen])->assertOk();

        $this->assertEquals([$orders, $money, $products, $stock], [$answer['orders']['value'], $this->moneyOf($answer), $this->productsOf($answer), $answer['stock']]);
        $this->assertSame([$orders, $orders], [array_sum($this->stagesOf($answer)), array_sum(array_map(array_sum(...), $answer['hours']['orders']))]);
        $this->assertSame($orders, $report->json('counts.total'), 'the figures and the order report count the same orders');
    }

    public function test_a_market_that_was_not_granted_is_refused(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');

        $this->figures(chosen: 'KW')->assertStatus(403)->assertJsonPath('errors.0.code', 'market_scope')->assertJsonMissingPath('orders');
        $this->figures(question: 'storefront=KW')->assertStatus(403)->assertJsonPath('errors.0.code', 'market_scope');
    }

    public function test_a_member_of_the_shop_reads_the_markets_they_hold(): void
    {
        $this->aSale(on: '2027-03-10 09:00', amount: 100);
        $this->aSale(on: '2027-03-10 10:00', amount: 20, market: 'KW', currency: 'KWD', product: 12);
        $this->grantMarket(sellerId: self::SELLER, market: 'KW', staffId: $this->staffWho(['orders.view', 'products.view']));

        $answer = $this->figures(token: self::STAFF_TOKEN)->assertOk()->json();

        $this->assertEquals([1, [['KWD', 20]], [[12, 1]], ['plenty' => 0, 'low' => 1, 'sold_out' => 1]], [$answer['orders']['value'], $this->moneyOf($answer), $this->productsOf($answer), $answer['stock']]);
    }

    public function test_a_product_is_a_best_seller_by_the_units_that_were_delivered(): void
    {
        $this->aSale(on: '2027-03-10 09:00', units: 2);
        $this->aSale(on: '2027-03-11 09:00', units: 5, status: 'returned');
        $this->aSale(on: '2027-03-12 09:00', units: 4, product: 12, status: 'pending');

        $this->assertSame([[11, 2]], $this->productsOf($this->figures()->assertOk()->json()));
    }

    public function test_the_six_products_most_units_were_sold_of_are_told_with_the_most_sold_in_front(): void
    {
        foreach ([15, 16, 17] as $product) {
            $this->insertSellerProduct(id: $product, sellerId: self::SELLER, market: 'SA', stock: 20, unitPrice: 10);
        }
        foreach ([14, 11, 17, 12, 16, 13, 15] as $place => $product) {
            $this->aSale(on: '2027-03-10 09:00', product: $product, units: 9 - $place);
        }

        $this->assertSame([[14, 9], [11, 8], [17, 7], [12, 6], [16, 5], [13, 4]], $this->productsOf($this->figures()->assertOk()->json()));
    }

    public function test_a_best_seller_comes_to_what_its_units_cost_without_the_discount(): void
    {
        $this->aSale(on: '2027-03-10 09:00', units: 3);
        DB::table('order_details')->where('order_id', $this->orders)->update(['price' => 50, 'discount' => 10]);

        $this->assertSame('140.00SR', $this->figures()->assertOk()->json('products.0.amount'));
    }

    /** A product may have moved to a market the shop was not granted after it was sold in one that it was: its name is not told. */
    public function test_a_best_seller_that_stands_in_another_market_now_is_left_out(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'SA');
        $this->aSale(on: '2027-03-10 09:00', units: 9, product: 12);
        $this->aSale(on: '2027-03-10 09:00', units: 2);

        $this->assertSame([[11, 2]], $this->productsOf($this->figures()->assertOk()->json()));
    }

    public function test_half_of_a_month_is_held_against_the_same_half_of_the_one_before(): void
    {
        $this->aSale(on: '2027-03-02 09:00', amount: 60);
        $this->aSale(on: '2027-02-15 11:59', amount: 40);
        $this->aSale(on: '2027-02-15 12:01', amount: 500);
        $this->aSale(on: '2027-02-27 09:00', amount: 500);

        $answer = $this->figures(question: 'period=this_month')->assertOk()->json();

        $this->assertEquals([1, 1, 60, 40, 50], [$answer['orders']['value'], $answer['orders']['before'], $answer['sales'][0]['value'], $answer['sales'][0]['before'], $answer['sales'][0]['change']]);
        $this->assertSame([15, 15], [count($answer['orders']['series_before']), count(array_filter($answer['orders']['series'], is_int(...)))]);
        $this->assertSame(['this_month', 'day', '1 – 15 March 2027', '1 – 15 February 2027'], [$answer['period']['type'], $answer['period']['bucket'], $answer['period']['words'], $answer['period']['before']]);
        $this->assertSame([31, '15 March'], [count($answer['period']['marks']), $answer['period']['marks'][14]]);
        $this->assertSame([15, '15 February', 15, 'Monday 15 February'], [count($answer['period']['before_marks']), $answer['period']['before_marks'][14], count($answer['period']['before_long_labels']), $answer['period']['before_long_labels'][14]]);
    }

    public function test_a_day_without_a_sale_is_zero_and_a_day_that_has_not_come_is_null(): void
    {
        $this->aSale(on: '2027-03-15 09:00', amount: 60);

        $answer = $this->figures()->assertOk()->json();

        foreach ([$answer['orders']['series'], $answer['sales'][0]['series'], $answer['products'][0]['series']] as $line) {
            $this->assertCount(31, $line);
            $this->assertSame([0, null, null], [$line[13], $line[15], $line[30]]);
            $this->assertGreaterThan(0, $line[14]);
        }
        $this->assertCount(31, $answer['period']['labels']);
        $this->assertCount(31, $answer['period']['long_labels']);
    }

    public function test_everything_begins_with_the_first_order_of_the_shop_and_is_held_against_nothing(): void
    {
        $this->aSale(on: '2019-01-01 09:00', product: 21, soldBy: self::OTHER_SELLER);
        $this->aSale(on: '2027-01-05 09:00', amount: 60);

        $answer = $this->figures(question: 'period=everything')->assertOk()->json();

        $this->assertSame(['Jan', 'Feb', 'Mar'], $answer['period']['labels']);
        $this->assertSame([1, null, null, [], null], [$answer['orders']['value'], $answer['orders']['before'], $answer['orders']['change'], $answer['orders']['series_before'], $answer['period']['before']]);
        $this->assertSame([[], null, null, null], [$answer['sales'][0]['series_before'], $answer['sales'][0]['before'], $answer['sales'][0]['before_text'], $answer['sales'][0]['change']]);
        $this->assertSame([[], null, [], null], [$answer['sales'][0]['back_series_before'], $answer['sales'][0]['back_before'], $answer['sales'][0]['paid_series_before'], $answer['sales'][0]['average_before']]);
        $this->assertSame([null, null], [$answer['period']['before_marks'], $answer['period']['before_long_labels']]);
    }

    public function test_a_shop_that_has_sold_nothing_is_told_a_zero_in_its_own_money(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');
        $this->grantMarket(sellerId: self::SELLER, market: 'BH');

        $answer = $this->figures()->assertOk()->json();
        [$nothing] = $answer['sales'];

        $this->assertEquals([0, 1, 'KWD', 0, 0, null], [$answer['orders']['value'], count($answer['sales']), $nothing['currency'], $nothing['value'], $nothing['before'], $nothing['change']]);
        $this->assertSame([31, 15], [count($nothing['series']), count($nothing['series_before'])]);
        $this->assertSame([0, null, 0, 31, 31], [$nothing['paid'], $nothing['average'], $nothing['back'], count($nothing['paid_series']), count($nothing['back_series'])]);
        $this->assertSame([], $answer['products']);
        $this->assertSame('BHD', $this->figures(chosen: 'BH')->json('sales.0.currency'));
    }

    /** @return iterable<string, array{0: list<string>, 1: bool}> what a member of the shop may do, and whether the products and the stock are in the answer for them */
    public static function roles(): iterable
    {
        yield 'who sees the orders' => [['orders.view'], false];
        yield 'who works them' => [['orders.manage'], false];
        yield 'who keeps the books' => [['finance.view'], false];
        yield 'who sees the products too' => [['orders.view', 'products.view'], true];
        yield 'who keeps the shelves too' => [['orders.view', 'inventory.manage'], true];
    }

    #[DataProvider('roles')]
    public function test_a_role_that_opens_no_report_of_the_goods_is_told_so_with_a_null(array $permissions, bool $opensTheGoods): void
    {
        $this->aSale(on: '2027-03-10 09:00', amount: 60);
        $this->staffWho($permissions);

        $answer = $this->figures(token: self::STAFF_TOKEN)->assertOk()->json();

        $this->assertEquals([1, [['SAR', 60]]], [$answer['orders']['value'], $this->moneyOf($answer)]);
        $this->assertSame([$opensTheGoods, $opensTheGoods], [$answer['products'] !== null, $answer['stock'] !== null]);
        $this->sellerApi('GET', 'seller-center/reports/stock', token: self::STAFF_TOKEN)->assertStatus($opensTheGoods ? 200 : 403);
    }

    public function test_whoever_may_not_read_the_order_report_may_not_read_the_figures(): void
    {
        $this->staffWho(['products.view', 'products.manage', 'inventory.manage', 'reviews.view']);

        foreach ([self::FIGURES, 'seller-center/reports/orders'] as $address) {
            $this->sellerApi('GET', $address, token: self::STAFF_TOKEN)->assertStatus(403)->assertJsonPath('errors.0.code', 'permission');
        }
    }

    public function test_a_guest_and_a_token_that_is_no_sellers_are_refused(): void
    {
        $this->getJson('/api/v3/seller/' . self::FIGURES)->assertStatus(401)->assertJsonMissingPath('orders');
        $this->figures(token: 'the-token-of-a-customer-that-is-longer-than-thirty-characters')->assertStatus(401)->assertJsonMissingPath('orders');
    }

    public function test_a_period_that_is_not_offered_and_a_day_that_is_no_day_are_refused(): void
    {
        foreach (['period=yesterday' => 'period', 'period=custom_date' => 'from', 'period=custom_date&from=2027-13-40&to=2027-03-01' => 'from', 'period=custom_date&from=2027-03-01&to=soon' => 'to'] as $question => $refused) {
            $this->figures(question: $question)->assertStatus(422)->assertJsonPath('errors.0.code', $refused)->assertJsonMissingPath('orders');
        }

        $this->figures(question: 'period=custom_date&from=2027-03-01&to=2027-03-04')->assertOk()->assertJsonCount(4, 'period.labels');
    }

    public function test_the_stock_is_of_the_physical_products_on_sale_and_a_shelf_is_low_at_the_limit_itself(): void
    {
        $this->insertSellerProduct(id: 15, sellerId: self::SELLER, market: 'SA', stock: 10, unitPrice: 10);
        $this->insertSellerProduct(id: 16, sellerId: self::SELLER, market: 'SA', stock: 11, unitPrice: 10);
        foreach ([17 => ['product_type' => 'digital'], 18 => ['status' => 0], 19 => ['request_status' => 0]] as $product => $onNoShelf) {
            $this->insertSellerProduct(id: $product, sellerId: self::SELLER, market: 'SA', stock: 50, unitPrice: 10);
            DB::table('products')->where('id', $product)->update($onNoShelf);
        }

        $this->assertSame(['plenty' => 3, 'low' => 2, 'sold_out' => 1], $this->figures()->json('stock'));
    }

    public function test_a_shelf_is_low_by_the_limit_the_shop_has_set_itself(): void
    {
        DB::table('sellers')->where('id', self::SELLER)->update(['stock_limit' => 75]);

        $this->assertSame(['plenty' => 1, 'low' => 2, 'sold_out' => 1], $this->figures()->json('stock'));
    }

    public function test_the_stock_is_counted_where_the_table_of_the_shops_has_columns_of_the_same_name(): void
    {
        foreach (array_diff(['added_by', 'user_id'], Schema::getColumnListing('sellers')) as $column) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->string($column)->nullable());
        }

        $this->assertSame(['plenty', 'low', 'sold_out'], array_keys($this->figures()->assertOk()->json('stock')));
    }

    public function test_the_answer_holds_these_words_and_no_others(): void
    {
        $this->aSale(on: '2027-03-10 09:00', amount: 60);

        $answer = $this->figures()->assertOk()->json();

        $this->assertSame(['period', 'orders', 'sales', 'stages', 'hours', 'products', 'stock'], array_keys($answer));
        $this->assertSame(['type', 'bucket', 'words', 'before', 'labels', 'long_labels', 'marks', 'before_labels', 'before_marks', 'before_long_labels'], array_keys($answer['period']));
        $this->assertSame(['value', 'paid', 'before', 'change', 'series', 'series_before'], array_keys($answer['orders']));
        $this->assertSame([
            'currency', 'decimals', 'value', 'before', 'series', 'series_before', 'back', 'back_before', 'back_series', 'back_series_before', 'text', 'short', 'before_text', 'change',
            'paid', 'paid_series', 'paid_series_before', 'average', 'average_text', 'average_before', 'back_text',
        ], array_keys($answer['sales'][0]));
        $this->assertSame(SalesFigures::STAGES, array_column($answer['stages'], 'key'));
        $this->assertSame(['key', 'label', 'orders'], array_keys($answer['stages'][0]));
        $this->assertSame(['id', 'name', 'image', 'units', 'amount', 'stock', 'series'], array_keys($answer['products'][0]));
        $this->assertSame(['orders', 'days', 'words'], array_keys($answer['hours']));
        $this->assertSame([7, 24, 7, 'Sunday'], [count($answer['hours']['orders']), count($answer['hours']['orders'][6]), count($answer['hours']['days']), $answer['hours']['days'][0]]);
    }

    public function test_the_names_are_told_in_the_language_of_the_phone(): void
    {
        DB::table('business_settings')->insert(['type' => 'language', 'value' => json_encode([['id' => 1, 'name' => 'English', 'code' => 'en', 'status' => 1, 'default' => true, 'direction' => 'ltr'], ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'status' => 1, 'default' => false, 'direction' => 'rtl']])]);
        DB::table('translations')->insert(['translationable_type' => 'App\Models\Product', 'translationable_id' => 11, 'locale' => 'sa', 'key' => 'name', 'value' => 'فيتامين سي']);
        Cache::flush();
        $this->aSale(on: '2027-03-10 09:00');

        $answer = $this->sellerApi('GET', self::FIGURES, headers: ['lang' => 'sa'])->assertOk()->json();

        $this->assertSame(['فيتامين سي', 'الأحد', '1 – 15 مارس 2027'], [$answer['products'][0]['name'], $answer['hours']['days'][0], $answer['period']['words']]);
        $this->assertNotSame('Delivered', $answer['stages'][4]['label']);
    }

    public function test_more_sales_do_not_ask_more_of_the_database(): void
    {
        $this->aSale(on: '2027-03-10 09:00');
        $this->figures()->assertOk();
        $few = $this->statementsOf(fn () => $this->figures()->assertOk());

        foreach (range(1, 14) as $day) {
            $this->aSale(on: "2027-03-{$day} {$day}:00", market: ['SA', 'KW', 'BH'][$day % 3], product: [11, 12, 13, 14][$day % 4], status: SalesFigures::STAGES[$day % 8]);
        }

        $many = $this->statementsOf(fn () => $this->figures()->assertOk());

        $this->assertSame(count($few), count($many), implode("\n", $many));
        $this->assertCount(7, array_filter($many, static fn (string $statement): bool => preg_match('/sum\(|count\(/i', $statement) === 1), implode("\n", $many));
    }

    private function aSale(string $on, float $amount = 10, ?string $market = 'SA', ?string $currency = 'SAR', int $product = 11, int $units = 1, bool $paid = true, string $status = 'delivered', int $soldBy = self::SELLER, string $soldAs = 'seller'): void
    {
        $this->aDeliveredSale(orderId: ++$this->orders, amount: $amount, currency: $currency, on: Carbon::parse($on), sellerId: $soldBy, sellerIs: $soldAs);
        DB::table('orders')->where('id', $this->orders)->update(['storefront_country' => $market, 'payment_status' => $paid ? 'paid' : 'unpaid', 'order_status' => $status]);
        DB::table('order_details')->where('order_id', $this->orders)->update(['product_id' => $product, 'qty' => $units, 'delivery_status' => $status]);
    }

    /** @param list<string> $permissions */
    private function staffWho(array $permissions): int
    {
        return $this->insertStaff(sellerId: self::SELLER, roleId: $this->insertRole(sellerId: self::SELLER, name: 'A member', permissions: $permissions), token: self::STAFF_TOKEN);
    }

    private function figures(string $question = '', string $token = self::SELLER_TOKEN, ?string $chosen = null): TestResponse
    {
        return $this->sellerApi('GET', self::FIGURES . '?' . $question, token: $token, headers: $chosen === null ? [] : ['X-Storefront' => $chosen]);
    }

    /** @return list<array{string, int|float}> */
    private function moneyOf(array $answer): array
    {
        return array_map(static fn (array $block): array => [$block['currency'], $block['value']], $answer['sales']);
    }

    /** @return array<string, int> the stages something stands at */
    private function stagesOf(array $answer): array
    {
        return array_filter(array_column($answer['stages'], 'orders', 'key'));
    }

    /** @return list<array{int, int}> the hours something was ordered in, each by its day from Sunday and its hour */
    private function hoursOf(array $answer): array
    {
        $busy = [];

        foreach ($answer['hours']['orders'] as $day => $hours) {
            foreach (array_filter($hours) as $hour => $orders) {
                $busy[] = [$day, $hour];
            }
        }

        return $busy;
    }

    /** @return list<array{int, int}> each product by its id, with the units that were sold of it */
    private function productsOf(array $answer): array
    {
        return array_map(static fn (array $product): array => [$product['id'], $product['units']], $answer['products']);
    }

    /** @return list<string> */
    private function statementsOf(callable $asked): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $asked();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }
}
