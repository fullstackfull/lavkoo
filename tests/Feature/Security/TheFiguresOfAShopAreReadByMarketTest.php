<?php

namespace Tests\Feature\Security;

use App\Services\Analytics\AnalyticsEvent;
use App\Services\DigitalProductFileService;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\SellerMarketTotals;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * Every figure the seller app reads about a shop's money, work and riders, asked by two staff members of one shop who hold a market each, and by an owner
 * nothing limits (k:206).
 *
 * The shop sells in Saudi Arabia and in the Emirates, and every row has a twin in the other market with a figure of its own, so that an answer over
 * both, or over the wrong one, is a different number and never a coincidence. A line that names no market is the default store's.
 */
class TheFiguresOfAShopAreReadByMarketTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const SAUDI_STAFF = 'the-saudi-staff-token-that-is-longer-than-thirty-characters';

    private const EMIRATI_STAFF = 'the-emirati-staff-token-that-is-longer-than-thirty-characters';

    private const EVERYTHING = [
        'products.view', 'products.manage', 'orders.view', 'orders.manage', 'inventory.manage', 'promotions.manage', 'finance.view', 'payouts.request', 'reviews.view',
        'shop_settings.manage', 'staff.manage',
    ];

    private const RIDER = 71;

    private const TABLES = [
        'vendor_payout_requests', 'withdraw_requests', 'delivery_man_transactions', 'deliveryman_wallets', 'stock_movements', 'product_batches', 'seller_insights',
        'order_transactions', 'product_moderation_events', 'seller_wallets', 'brands', 'translations', 'analytics_events',
        'analytics_daily',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-05 12:00:00');
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->giveOrdersTheColumnsTheAnswerCarries();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerLedger();
        $this->createTheSellerCentreTables();
        $this->createTheReviewTables();
        $this->createTheTablesOfTheseFigures();
        $this->sellInTwoMarkets();
        $this->switchMarketScopesOn();
        $this->staffWith(['SA'], self::SAUDI_STAFF);
        $this->staffWith(['AE'], self::EMIRATI_STAFF);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /**
     * An address, what is read of its answer, and what that is for the Saudi member, the Emirati one and the owner of everything.
     *
     * @return iterable<string, array{0: string, 1: string, 2: mixed, 3: mixed, 4: mixed}>
     */
    public static function figures(): iterable
    {
        yield 'the lines of the statement' => ['seller-center/statement?limit=50', 'entries.*.id', [1, 5, 6], [2, 3, 4], [1, 2, 3, 4, 5, 6]];
        yield 'the payouts' => ['seller-center/payouts?limit=50', 'requests.*.id', [1, 3], [2], [1, 2, 3]];
        yield 'the withdrawals' => ['transactions', '*.id', [1, 3], [2], [1, 2, 3]];
        yield 'the orders waiting' => ['order-statistics?statistics_type=overall', 'pending', 2, 0, 3];
        yield 'the orders delivered' => ['order-statistics?statistics_type=overall', 'delivered', 1, 1, 2];
        yield 'the orders of the shop' => ['shop-info', 'total_orders', 3, 1, 5];
        yield 'the rating of the shop' => ['shop-info', 'rating', 5, 1, 3];
        yield 'the orders of the person' => ['seller-info', 'orders_count', 3, 1, 5];
        yield 'the products of the person' => ['seller-info', 'product_count', 1, 1, 2];
        yield 'the orders of the scorecard' => ['seller-center/scorecard', 'orders_total', 3, 1, 5];
        yield 'the refunds of the scorecard' => ['seller-center/scorecard', 'items_refunded', 0, 1, 1];
        yield 'the rating of the scorecard' => ['seller-center/scorecard', 'avg_rating', 5, 1, 3];
        yield 'the strikes of the scorecard' => ['seller-center/scorecard', 'moderation_strikes', 0, 1, 1];
        yield 'the warnings' => ['seller-center/action-center', 'counts.total', 2, 3, 6];
        yield 'the warnings by name' => ['seller-center/action-center', 'insights.*.id', [1, 3], [2, 4, 6], [1, 2, 3, 4, 5, 6]];
        yield 'the orders of the day' => ['seller-center/control-tower/briefing', 'today.orders', 1, 1, 2];
        yield 'the refunds waiting' => ['seller-center/control-tower/briefing', 'waiting.returns_to_answer', 0, 1, 1];
        yield 'the movements of stock' => ['seller-center/inventory/movements', 'movements.*.id', [1], [2], [1, 2, 3]];
        yield 'the batches about to expire' => ['seller-center/inventory/batches', 'expiring_soon.*.id', [1], [2], [1, 2]];
        yield 'the riders orders' => ['delivery-man/list?limit=10&offset=1', 'delivery_man.0.orders.0.count', 1, 1, 2];
        yield 'the riders reviews' => ['delivery-man/reviews/71?limit=10&offset=1', 'reviews.*.id', [91], [92], [91, 92]];
        yield 'the riders average' => ['delivery-man/reviews/71?limit=10&offset=1', 'average_rating', 4, 2, 3];
        yield 'the riders deliveries' => ['top-delivery-man?limit=10&offset=1', 'delivery_man.0.delivered_orders_count', 1, 1, 2];
        yield 'the cash the rider handed over' => ['delivery-man/collect-cash-list/71?limit=10&offset=1', 'collected_cash.*.id', [1], [2], [1, 2]];
        yield 'the withdrawals of the riders' => ['delivery-man/withdraw/list?status=all&limit=10&offset=1', 'withdraws.*.id', [11], [12], [11, 12]];
        yield 'the brands of the shop' => ['seller-center/brand-claims/exposure', 'brands.*.brand_id', [61], [62], [61, 62]];
        yield 'the products of the price policy' => ['seller-center/finance/pricing-policy', 'products_total', 1, 1, 2];
        yield 'the orders nobody opened' => ['seller-center/analytics/activities', 'new_order_count', 3, 1, 5];
    }

    #[DataProvider('figures')]
    public function test_a_figure_is_of_the_markets_of_whoever_asks(string $uri, string $path, mixed $saudi, mixed $emirati, mixed $everything): void
    {
        $this->assertSame($this->plain($saudi), $this->plain($this->ask($uri, self::SAUDI_STAFF)->json($path)), 'whoever holds Saudi Arabia');
        $this->assertSame($this->plain($emirati), $this->plain($this->ask($uri, self::EMIRATI_STAFF)->json($path)), 'whoever holds the Emirates');
        $this->assertSame($this->plain($everything), $this->plain($this->ask($uri, self::SELLER_TOKEN)->json($path)), 'the owner nothing limits');
    }

    /** The figures are the sums of the lines each may read, worked out by hand: 100 + 7 + 3 in riyals, 40 - 5 - 10 in dirhams. */
    public function test_a_balance_is_what_the_lines_they_read_come_to(): void
    {
        foreach ([[self::SAUDI_STAFF, 'SAR', 110.0], [self::EMIRATI_STAFF, 'AED', 25.0]] as [$token, $currency, $balance]) {
            $briefing = $this->ask('seller-center/control-tower/briefing', $token);
            $this->assertSame($currency, $briefing->json('balance.currency'));
            $this->assertEquals($balance, $briefing->json('balance.withdrawable'));
            $this->assertEquals($balance, $this->ask('seller-center/payouts', $token)->json('withdrawable'));
            $this->assertEquals($balance, $this->ask('seller-center/overview', $token)->json('finance.withdrawable'));
        }

        $running = $this->ask('seller-center/statement?limit=50', self::EMIRATI_STAFF)->json('entries');
        $this->assertEquals([2 => 40.0, 3 => 35.0, 4 => 25.0], array_map(floatval(...), array_column($running, 'balance_after', 'id')), 'the balance after each line is that of the lines they are shown');

        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $this->ask('seller-center/payouts', self::SELLER_TOKEN)->json('totals_refused_because'), 'and the owner, who reads both, is given no sum of the two');
    }

    /** One row of money over both markets says nothing of whose is which. It is not shown, and never as a zero. */
    public function test_a_wallet_over_both_markets_is_for_whoever_holds_both(): void
    {
        foreach ([self::SAUDI_STAFF, self::EMIRATI_STAFF] as $token) {
            $this->assertNull($this->ask('seller-info', $token)->json('wallet'));
            $this->assertNull($this->ask('delivery-man/earning/71?limit=10&offset=1', $token)->json('total_earn'));
            $this->assertNull($this->ask('delivery-man/earning/71?limit=10&offset=1', $token)->json('delivery_man.wallet'));
            $this->assertNull($this->ask('delivery-man/details/71', $token)->json('withdrawbale_balance'));
        }

        $this->assertEquals(500, $this->ask('seller-info', self::SELLER_TOKEN)->json('wallet.total_earning'));
        $this->assertEquals(30, $this->ask('delivery-man/details/71', self::SELLER_TOKEN)->json('delivery_man.wallet.current_balance'));

        $both = $this->staffWith(['SA', 'AE', 'KW'], 'the-token-of-both-markets-that-is-longer-than-thirty-characters');
        $this->assertNull($this->ask('seller-info', $both)->json('wallet'), 'a shop nobody limited may sell in every market the platform knows');
    }

    /** Cash taken from a rider, and a rider paid, move the one wallet of the rider, so it is for whoever holds every market of the shop. */
    public function test_the_money_of_a_rider_is_not_moved_by_whoever_holds_one_of_the_markets(): void
    {
        foreach ([[self::SAUDI_STAFF, 11], [self::EMIRATI_STAFF, 12], [self::SAUDI_STAFF, 12]] as [$token, $withdrawal]) {
            $this->flushHeaders();
            $this->sellerApi('post', 'delivery-man/cash-receive', ['deliveryman_id' => self::RIDER, 'amount' => 5], $token)->assertForbidden();
            $this->sellerApi('put', 'delivery-man/withdraw/status-update', ['id' => $withdrawal, 'approved' => 1], $token)->assertForbidden();
        }
        $this->assertEquals([12, 0], [DB::table('deliveryman_wallets')->value('cash_in_hand'), DB::table('withdraw_requests')->max('approved')]);

        $this->flushHeaders();
        $this->sellerApi('post', 'delivery-man/cash-receive', ['deliveryman_id' => self::RIDER, 'amount' => 5])->assertOk();
        $this->assertEquals(7, DB::table('deliveryman_wallets')->value('cash_in_hand'), 'the owner takes it');
    }

    /** What a shop earned in riyals and in dirhams is two figures: 90 and 180. */
    public function test_earnings_of_two_markets_are_never_one_line(): void
    {
        $statistics = 'get-earning-statitics?type=yearEarn';
        $this->assertEquals(90, array_sum($this->ask($statistics, self::SAUDI_STAFF)->json('seller_earn')));
        $this->assertEquals(180, array_sum($this->ask($statistics, self::EMIRATI_STAFF)->json('seller_earn')));
        $this->assertEquals(20, array_sum($this->ask($statistics, self::EMIRATI_STAFF)->json('commission_earn')));

        $both = $this->staffWith(['SA', 'AE'], 'the-token-of-two-markets-that-is-longer-than-thirty-characters');
        $refused = $this->ask($statistics, $both);
        $this->assertSame([], $refused->json('seller_earn'));
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $refused->json('totals_refused_because'));
        foreach (['monthly-earning', 'monthly-commission-given'] as $chart) {
            $this->flushHeaders();
            $this->sellerApi('get', $chart, token: $both)->assertForbidden();
        }

        $this->flushHeaders();
        $inOne = $this->sellerApi('get', $statistics, token: $both, headers: [StorefrontResolver::HEADER => 'AE'])->assertOk();
        $this->assertEquals(180, array_sum($inOne->json('seller_earn')), 'and in the market they work in it is one figure again');
    }

    /** What was looked at and bought is told by the product and the order an event is about; a visit to the shop's page is about no market. */
    public function test_the_visits_and_sales_of_a_shop_are_those_of_the_granted_markets(): void
    {
        $this->recordWhatWasLookedAtAndBought();

        foreach ([[self::SAUDI_STAFF, 1, 100, [601]], [self::EMIRATI_STAFF, 2, 200, [602]]] as [$token, $views, $revenue, $products]) {
            $answer = $this->ask('seller-center/analytics', $token);
            $this->assertSame($views, $answer->json('summary.product_views'));
            $this->assertSame(1, $answer->json('summary.orders'));
            $this->assertEquals($revenue, $answer->json('summary.revenue'));
            $this->assertSame($products, $answer->json('products.*.product_id'));
        }

        $everything = $this->ask('seller-center/analytics', self::SELLER_TOKEN);
        $this->assertSame(3, $everything->json('summary.product_views'));
        $this->assertSame(4, $everything->json('summary.visitors'), 'with whoever looked at the page of the shop only');
        $this->assertNull($everything->json('summary.revenue'), 'and no sum of riyals and dirhams');
    }

    /** The file a product or an order line delivers is the goods themselves. */
    public function test_a_digital_file_is_downloaded_within_the_granted_markets_only(): void
    {
        Storage::fake('public');
        Storage::fake(DigitalProductFileService::PRIVATE_DISK);
        $lines = [];
        foreach ([101 => 601, 102 => 602] as $order => $product) {
            Storage::disk('public')->put(DigitalProductFileService::DIRECTORY . $product . '.pdf', 'the goods');
            DB::table('products')->where('id', $product)->update(['digital_file_ready' => $product . '.pdf']);
            DB::table('order_details')->where('order_id', $order)->update(['digital_file_after_sell' => $product . '.pdf']);
            $lines[$product] = DB::table('order_details')->where('order_id', $order)->value('id');
        }

        foreach (['products/digital-file/' => [601, 602], 'orders/digital-file/' => array_values($lines)] as $address => [$saudi, $emirati]) {
            $this->ask($address . $saudi, self::SAUDI_STAFF);
            $this->ask($address . $emirati, self::EMIRATI_STAFF);
            foreach ([[$emirati, self::SAUDI_STAFF], [$saudi, self::EMIRATI_STAFF]] as [$file, $token]) {
                $this->flushHeaders();
                $this->sellerApi('get', $address . $file, token: $token)->assertNotFound();
            }
        }
    }

    /** With the switch off, which is how the platform ships, a grant that is already written down changes nothing for anybody. */
    public function test_nothing_is_narrowed_while_the_switch_is_off(): void
    {
        config([SellerMarketScope::SWITCH => false]);

        foreach (self::figures() as $name => [$uri, $path, , , $everything]) {
            $this->assertSame($this->plain($everything), $this->plain($this->ask($uri, self::SAUDI_STAFF)->json($path)), $name);
        }
        $this->assertEquals(500, $this->ask('seller-info', self::SAUDI_STAFF)->json('wallet.total_earning'));
        $this->assertArrayNotHasKey('totals_refused_because', $this->ask('get-earning-statitics?type=yearEarn', self::SAUDI_STAFF)->json());
    }

    private function ask(string $uri, string $token): TestResponse
    {
        $this->flushHeaders();

        return $this->sellerApi('get', $uri, token: $token)->assertOk();
    }

    /** Ids in one order and numbers as numbers, whichever engine answered. */
    private function plain(mixed $figure): mixed
    {
        if (is_array($figure)) {
            sort($figure);

            return $figure;
        }

        return is_numeric($figure) ? (float) $figure : $figure;
    }

    /** @param list<string> $markets */
    private function staffWith(array $markets, string $token): string
    {
        $role = $this->insertRole(sellerId: self::SELLER, name: 'Manager of ' . implode(' and ', $markets), permissions: self::EVERYTHING);
        $staff = $this->insertStaff(sellerId: self::SELLER, roleId: $role, token: $token);
        foreach ($markets as $market) {
            $this->grantMarket(sellerId: self::SELLER, market: $market, staffId: $staff, roleId: $role);
        }

        return $token;
    }

    /** Each row is in Saudi Arabia, in the Emirates, or says nothing of a market. */
    private function sellInTwoMarkets(): void
    {
        DB::table('currencies')->insert(['id' => 2, 'name' => 'Dirham', 'symbol' => 'AED', 'code' => 'AED', 'exchange_rate' => '1', 'status' => 1]);
        DB::table('delivery_men')->insert(['id' => self::RIDER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'l_name' => 'One']);
        DB::table('deliveryman_wallets')->insert(['delivery_man_id' => self::RIDER, 'current_balance' => 30, 'cash_in_hand' => 12]);
        DB::table('seller_wallets')->insert(['seller_id' => self::SELLER, 'total_earning' => 500]);

        foreach (['SA' => 1, 'AE' => 2] as $market => $n) {
            $currency = $n === 1 ? 'SAR' : 'AED';
            $order = 100 + $n;
            $product = 600 + $n;
            DB::table('brands')->insert(['id' => 60 + $n, 'name' => 'Brand of ' . $market, 'status' => 1]);
            $this->insertSellerProduct(id: $product, sellerId: self::SELLER, market: $market, stock: 5, unitPrice: 10);
            DB::table('products')->where('id', $product)->update(['brand_id' => 60 + $n]);
            DB::table('orders')->where('id', $order)->update(['order_status' => 'delivered', 'delivery_man_id' => self::RIDER, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('order_details')->where('order_id', $order)->update(['delivery_status' => 'delivered', 'price' => 100 * $n, 'refund_request' => $n - 1, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('order_transactions')->insert([
                'seller_id' => self::SELLER, 'seller_is' => 'seller', 'order_id' => $order, 'seller_amount' => 90 * $n, 'admin_commission' => 10 * $n, 'status' => 'disburse',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('reviews')->insert([
                ['id' => 80 + $n, 'product_id' => $product, 'order_id' => $order, 'delivery_man_id' => null, 'rating' => $n === 1 ? 5 : 1],
                ['id' => 90 + $n, 'product_id' => null, 'order_id' => $order, 'delivery_man_id' => self::RIDER, 'rating' => $n === 1 ? 4 : 2],
            ]);
            DB::table('withdraw_requests')->insert(['id' => 10 + $n, 'seller_id' => self::SELLER, 'delivery_man_id' => self::RIDER, 'amount' => '5', 'transaction_note' => '', 'currency_code' => $currency]);
            DB::table('delivery_man_transactions')->insert([
                'delivery_man_id' => self::RIDER, 'user_id' => self::SELLER, 'user_type' => 'seller', 'transaction_id' => 'cash-' . $n, 'debit' => 6 * $n,
                'transaction_type' => 'cash_in_hand', 'currency_code' => $currency,
            ]);
            DB::table('stock_movements')->insert(['id' => $n, 'product_id' => $product, 'seller_id' => self::SELLER, 'type' => 'adjustment', 'qty_change' => $n]);
            DB::table('product_batches')->insert(['id' => $n, 'product_id' => $product, 'seller_id' => self::SELLER, 'batch_number' => 'B' . $n, 'expiry_date' => '2026-11-10', 'quantity' => 3]);
        }

        DB::table('stock_movements')->insert(['id' => 3, 'product_id' => 9999, 'seller_id' => self::SELLER, 'type' => 'adjustment', 'qty_change' => 3]);
        DB::table('product_moderation_events')->insert(['product_id' => 602, 'action' => 'rejected']);
        $this->insertRefundRequest(id: 900, orderId: 102, productId: 602, amount: 5);

        foreach ([null, 'AED', 'SAR'] as $n => $currency) {
            DB::table('withdraw_requests')->insert(['id' => $n + 1, 'seller_id' => self::SELLER, 'amount' => '5', 'transaction_note' => '', 'currency_code' => $currency]);
        }
        foreach (['SAR', 'AED', null] as $n => $currency) {
            DB::table('vendor_payout_requests')->insert(['id' => $n + 1, 'reference' => 'PO-' . $n, 'seller_id' => self::SELLER, 'amount' => 5, 'currency' => $currency]);
        }
        foreach ([['order', 101], ['order', 102], ['product', 601], ['product', 602], ['shop', 1], ['refund_request', 900]] as $n => [$type, $row]) {
            DB::table('seller_insights')->insert([
                'id' => $n + 1, 'seller_id' => self::SELLER, 'type' => 'TEST', 'category' => 'orders', 'severity' => 'high', 'status' => 'open', 'title' => 'Warning ' . $n,
                'entity_type' => $type, 'entity_id' => (string) $row, 'fingerprint' => 'print-' . $n, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->keepTheBooks();
    }

    /** Six lines: the two sales, the money given back for the second, a payout in dirhams, a correction in riyals and a line from before there was a currency. */
    private function keepTheBooks(): void
    {
        $lineOf = static fn (int $order): int => (int) DB::table('order_details')->where('order_id', $order)->value('id');

        $this->createTheCommissionLedgerTable(fresh: false);
        foreach ([101 => ['SAR', 100], 102 => ['AED', 40]] as $order => [$currency, $sale]) {
            $this->recordTheCommissionOf(sellerId: self::SELLER, orderId: $order, orderLine: $lineOf($order), currency: $currency, sale: $sale, commission: 0);
            $this->insertLedgerEntry(sellerId: self::SELLER, currency: $currency, credit: $sale, debit: 0, referenceType: 'order_details', referenceId: $lineOf($order));
        }
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'AED', credit: 0, debit: 5, referenceType: 'refund_order_details', referenceId: 900);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'AED', credit: 0, debit: 10, referenceType: 'vendor_payout_request', referenceId: 2);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 7, debit: 0);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 3, debit: 0);
        DB::table('vendor_ledger_entries')->where('id', 6)->update(['currency' => null]);
    }

    private function recordWhatWasLookedAtAndBought(): void
    {
        Schema::create('analytics_events', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 48);
            $table->string('visitor_id', 64)->nullable();
            $table->string('session_id', 64)->nullable();
            $table->unsignedBigInteger('vendor_id')->nullable();
            $table->string('entity_type', 24)->nullable();
            $table->string('entity_id', 64)->nullable();
            $table->decimal('value', 24, 4)->nullable();
            $table->string('currency', 16)->nullable();
            $table->boolean('is_bot')->default(false);
            $table->boolean('is_internal')->default(false);
            $table->timestamp('occurred_at')->nullable();
        });
        Schema::create('analytics_daily', static function (Blueprint $table): void {
            $table->id();
            $table->date('date')->nullable();
        });

        foreach ([
            [AnalyticsEvent::PRODUCT_VIEWED, 'product', 601, null, null], [AnalyticsEvent::PRODUCT_VIEWED, 'product', 602, null, null],
            [AnalyticsEvent::PRODUCT_VIEWED, 'product', 602, null, null], [AnalyticsEvent::ORDER_PLACED, 'order', 101, 100, 'SAR'],
            [AnalyticsEvent::ORDER_PLACED, 'order', 102, 200, 'AED'], ['shop_viewed', 'shop', self::SELLER, null, null],
        ] as $n => [$name, $type, $row, $value, $currency]) {
            $visitor = ['a', 'b', 'c', 'a', 'b', 'd'][$n];
            DB::table('analytics_events')->insert([
                'name' => $name, 'visitor_id' => $visitor, 'session_id' => $visitor, 'vendor_id' => self::SELLER, 'entity_type' => $type, 'entity_id' => (string) $row,
                'value' => $value, 'currency' => $currency, 'occurred_at' => now()->subHour(),
            ]);
        }
    }

    /** The tables of the installation's dump these screens read, as the code that writes them fills them, and the columns this programme adds. */
    private function createTheTablesOfTheseFigures(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
        $this->createThePayoutRequestsTable();

        Schema::create('withdraw_requests', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('amount')->default('0.00');
            $table->string('currency_code', 8)->nullable();
            $table->unsignedBigInteger('withdrawal_method_id')->nullable();
            $table->json('withdrawal_method_fields')->nullable();
            $table->text('transaction_note')->nullable();
            $table->unsignedTinyInteger('approved')->default(0);
            $table->timestamps();
        });
        Schema::create('delivery_man_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('delivery_man_id');
            $table->bigInteger('user_id');
            $table->string('user_type', 20);
            $table->uuid('transaction_id');
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->string('transaction_type', 20);
            $table->string('currency_code', 8)->nullable();
            $table->timestamps();
        });
        Schema::create('deliveryman_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('current_balance', 40, 20)->default(0);
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('total_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });
        Schema::create('seller_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('total_earning', 40, 20)->default(0);
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_given', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });
        Schema::create('stock_movements', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('type', 24);
            $table->integer('qty_change');
            $table->integer('balance_after')->nullable();
            $table->string('reason', 40)->nullable();
            $table->text('note')->nullable();
            $table->string('created_by_type', 24)->nullable();
            $table->timestamps();
        });
        Schema::create('product_batches', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('batch_number', 80)->nullable();
            $table->date('expiry_date')->nullable();
            $table->integer('quantity')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });
        Schema::create('product_moderation_events', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('action')->nullable();
            $table->timestamps();
        });
        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('seller_is')->nullable();
            $table->unsignedBigInteger('order_id');
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('seller_insights', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            foreach (['type', 'category', 'severity', 'status', 'title', 'entity_type', 'entity_id', 'action_key', 'fingerprint', 'resolution_type', 'resolution_message'] as $column) {
                $table->string($column)->nullable();
            }
            foreach (['body', 'action_params', 'metadata'] as $column) {
                $table->text($column)->nullable();
            }
            foreach (['metric', 'impact'] as $column) {
                $table->decimal($column, 16, 2)->nullable();
            }
            foreach (['impact_score', 'affected_count', 'detection_count', 'escalation_level', 'assigned_staff_id'] as $column) {
                $table->integer($column)->nullable();
            }
            foreach (['expires_at', 'due_at', 'first_detected_at', 'last_detected_at', 'dismissed_at', 'resolved_at'] as $column) {
                $table->dateTime($column)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('translations', static function (Blueprint $table): void {
            $table->id();
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key')->nullable();
            $table->longText('value');
        });
        Schema::create('brands', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedTinyInteger('status')->default(1);
            $table->timestamps();
        });
    }
}
