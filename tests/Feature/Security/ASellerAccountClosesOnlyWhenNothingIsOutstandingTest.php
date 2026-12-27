<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTheAccountClosingLedger;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A seller closes their own account only once nothing is outstanding, on both of the API versions that offer it (#306).
 *
 * `RestAPI/v3/seller/SellerController::account_delete` asked three questions -- an order of theirs still on its way, commission unsettled
 * with the platform, a courier of theirs still holding cash -- and deleted the seller's own coupons along with the account.
 * `RestAPI/v2/seller/SellerController::account_delete`, the same action on the same table, asked NONE of them: it resolved the token and
 * called `$seller->delete()`. So a seller with a parcel out for delivery closed their shop from the older app, and their coupons stayed
 * live for customers to keep claiming at checkout. Both calls now ask through
 * `App\Traits\ClosesASellerAccountOnlyWhenNothingIsOutstanding`, so the questions cannot be answered on one surface alone again.
 *
 * Found by `docs/gcc/tools/which_refusals_one_side_makes_alone.php` on the v2/v3 pair: three lines of `SellerController::account_delete`,
 * each a sentence only v3 said, read in `Tests\Unit\Ci\EverySellerApiAndWebRefusalOneSideMakesAloneIsReadTest`.
 *
 * One of the three refused nothing on either surface until card #308: commission owed was compared against
 * `seller_wallets.admin_commission`, a column that table has never had, so the right-hand side was 0 and a sum of a non-negative column
 * is never below it. The figure it reads now is not an aggregate of the wallet at all but the settlement rows themselves, and only
 * those of an order that reached the customer -- nothing clears a settlement row when an order is cancelled or returned, so reading
 * those would leave such a seller unable ever to close their account. Both halves are driven below.
 */
class ASellerAccountClosesOnlyWhenNothingIsOutstandingTest extends TestCase
{
    use BuildsTheAccountClosingLedger;
    use RestoresLanguageFiles;

    private const TOKEN = 'a-seller-session-token-longer-than-thirty-characters';

    private const OTHER_TOKEN = 'another-seller-session-token-longer-than-thirty-chars';

    private int $rowCount = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildTheAccountClosingLedger();
        $this->withoutMiddleware([
            ThrottleRequests::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class, ActivationCheckMiddleware::class,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * The two calls that close a seller's own account, and nothing else reaches this code.
     *
     * @return array<string, array{string, string}>
     */
    public static function bothCallsThatCloseAnAccount(): array
    {
        return [
            'the seller app' => ['delete', '/api/v3/seller/account-delete'],
            'the older seller app' => ['get', '/api/v2/seller/account-delete'],
            'the older seller app at the newer address' => ['get', '/api/v3/seller/account-delete'],
        ];
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_an_account_with_an_order_still_on_its_way_is_not_closed(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $couponId = $this->couponOf($sellerId);
        $this->orderOf($sellerId, 'out_for_delivery');

        $response = $this->closeTheAccount($method, $uri)->assertForbidden();

        $this->assertSame('ongoing_order_left', $response->json('key'));
        $this->assertNull($this->deletedAt($sellerId), 'the account must still be open');
        $this->assertTrue($this->couponExists($couponId), 'a refused closing takes nothing with it');
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_an_account_whose_courier_still_holds_cash_is_not_closed(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->courierOf($sellerId, balance: 120, cashInHand: 120);

        $response = $this->closeTheAccount($method, $uri)->assertForbidden();

        $this->assertSame('delivery_man_transaction_left', $response->json('key'));
        $this->assertNull($this->deletedAt($sellerId));
    }

    /** Dinars are in a balance of their own, which no figure of the wallet shows (i:140): they hold the account open while money is kept in each currency. */
    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_an_account_whose_courier_still_holds_dinars_is_not_closed(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->courierOf($sellerId, balance: 0, cashInHand: 0);
        $this->keepACouriersMoneyInEachCurrency();
        DB::table('deliveryman_balances')->insert([
            'delivery_man_id' => DB::table('delivery_men')->value('id'), 'currency_code' => 'KWD', 'cash_in_hand' => 10.5,
        ]);

        $this->assertSame('delivery_man_transaction_left', $this->closeTheAccount($method, $uri)->assertForbidden()->json('key'));
        $this->assertNull($this->deletedAt($sellerId));

        DB::table('deliveryman_balances')->update(['cash_in_hand' => 0]);
        $this->app->forgetScopedInstances();
        $this->closeTheAccount($method, $uri)->assertOk();
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_an_account_with_nothing_outstanding_is_closed_and_its_coupons_go_with_it(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $ownCoupon = $this->couponOf($sellerId);
        $platformCoupon = $this->couponOf(sellerId: null, bearer: 'inhouse');
        $anotherShopsCoupon = $this->couponOf($this->seller(['auth_token' => self::OTHER_TOKEN]));

        $this->closeTheAccount($method, $uri)->assertOk();

        $this->assertNotNull($this->deletedAt($sellerId), 'the row is soft-deleted, so an order of theirs stays readable (E-08)');
        $this->assertFalse($this->couponExists($ownCoupon), 'a closed shop offers no discounts');
        $this->assertTrue($this->couponExists($platformCoupon), "the platform's own coupon is not the shop's");
        $this->assertTrue($this->couponExists($anotherShopsCoupon), "another shop's coupon is not this shop's");
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_a_delivered_order_does_not_hold_an_account_open(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->orderOf($sellerId, 'delivered');
        $this->orderOf($sellerId, 'canceled');

        $this->closeTheAccount($method, $uri)->assertOk();

        $this->assertNotNull($this->deletedAt($sellerId));
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_another_shops_unfinished_business_does_not_hold_this_account_open(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $otherSellerId = $this->seller(['auth_token' => self::OTHER_TOKEN]);
        $this->orderOf($otherSellerId, 'pending');
        $this->settlementOf($otherSellerId, orderStatus: 'delivered', settlement: 'hold', commission: 300);
        $this->courierOf($otherSellerId, balance: 90, cashInHand: 90);

        $this->closeTheAccount($method, $uri)->assertOk();

        $this->assertNotNull($this->deletedAt($sellerId));
        $this->assertNull($this->deletedAt($otherSellerId), 'the other shop is untouched');
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_the_courier_question_asks_for_both_figures_at_once(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->courierOf($sellerId, balance: 0, cashInHand: 75);

        $this->closeTheAccount($method, $uri)->assertOk();

        $this->assertNotNull(
            $this->deletedAt($sellerId),
            'the question is `current_balance != 0 AND cash_in_hand != 0`, so a courier holding cash against a zero balance passes it',
        );
    }

    /**
     * Commission the platform and this seller have not cleared: a delivered order whose settlement row never moved to `disburse`.
     *
     * This test asserted the opposite until card #308 -- that such a seller closed their account anyway -- because the question
     * compared `sum(order_transactions.admin_commission)` against `seller_wallets.admin_commission`, a column that table has never
     * had. The figure settled on is the settlement rows themselves, which is what the platform's own monitoring reads for the same
     * condition ({@see \App\Services\Monitoring\Panels\PaymentsPanel::codNotDisbursed()}).
     */
    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_an_account_whose_delivered_order_was_never_settled_is_not_closed(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $couponId = $this->couponOf($sellerId);
        $this->settlementOf($sellerId, orderStatus: 'delivered', settlement: 'hold', commission: 500);

        $response = $this->closeTheAccount($method, $uri)->assertForbidden();

        $this->assertSame('admin_commission_not_paid', $response->json('key'), 'both calls answer the commission question alike');
        $this->assertNull($this->deletedAt($sellerId), 'the account must still be open');
        $this->assertTrue($this->couponExists($couponId), 'a refused closing takes nothing with it');
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_a_delivered_order_that_was_settled_does_not_hold_the_account_open(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->settlementOf($sellerId, orderStatus: 'delivered', settlement: 'disburse', commission: 500);

        $this->closeTheAccount($method, $uri)->assertOk();

        $this->assertNotNull($this->deletedAt($sellerId), 'a settled order is cleared business');
    }

    /**
     * MEASURED: a cancelled or returned order keeps its settlement row on `hold` for good, so the question may not read those.
     *
     * A prepaid order's row is written on `hold` at order time by `OrderManager::getAddOrderTransactionsOnGenerateOrder()`, and
     * `App\Services\Settlement\DeliverySettlement` is the only thing that ever moves it -- on the delivery path. Nothing deletes or
     * flips it when the order is cancelled or returned. A question that counted those rows would leave a seller with one cancelled
     * prepaid order unable ever to close their account, which is a worse defect than the one that refused nothing.
     */
    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_a_settlement_left_on_hold_by_a_cancelled_order_does_not_hold_the_account_open(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->settlementOf($sellerId, orderStatus: 'canceled', settlement: 'hold', commission: 500);
        $this->settlementOf($sellerId, orderStatus: 'returned', settlement: 'hold', commission: 120);

        $this->closeTheAccount($method, $uri)->assertOk();

        $this->assertNotNull($this->deletedAt($sellerId), 'the hold row of an order that never arrived is not outstanding commission');
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_the_commission_question_is_asked_before_the_courier_one(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->settlementOf($sellerId, orderStatus: 'delivered', settlement: 'hold', commission: 500);
        $this->courierOf($sellerId, balance: 60, cashInHand: 60);

        $response = $this->closeTheAccount($method, $uri)->assertForbidden();

        $this->assertSame('admin_commission_not_paid', $response->json('key'), 'both calls answer the three in the same order');
    }

    #[DataProvider('bothCallsThatCloseAnAccount')]
    public function test_the_order_question_is_asked_before_the_courier_one(string $method, string $uri): void
    {
        $sellerId = $this->seller();
        $this->orderOf($sellerId, 'processing');
        $this->courierOf($sellerId, balance: 60, cashInHand: 60);

        $response = $this->closeTheAccount($method, $uri)->assertForbidden();

        $this->assertSame('ongoing_order_left', $response->json('key'), 'both calls answer the same question first');
    }

    private function keepACouriersMoneyInEachCurrency(): void
    {
        foreach (['deliveryman_balances', 'delivery_man_transactions', 'withdraw_requests'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (['delivery_man_transactions', 'withdraw_requests'] as $table) {
            Schema::create($table, static function (Blueprint $blueprint): void {
                $blueprint->id();
                $blueprint->unsignedBigInteger('delivery_man_id')->nullable();
                $blueprint->string('currency_code', 8)->nullable();
            });
        }
        (require database_path('migrations/2027_03_11_100000_keep_a_riders_money_in_each_currency.php'))->up();
        config(['gcc.couriers.cash_is_kept_per_currency' => true]);
    }

    private function closeTheAccount(string $method, string $uri, string $token = self::TOKEN): TestResponse
    {
        return $this->json($method, $uri, [], ['Authorization' => 'Bearer ' . $token]);
    }

    private function seller(array $attributes = []): int
    {
        $this->rowCount++;

        return DB::table('sellers')->insertGetId(array_merge([
            'f_name' => 'Seller',
            'l_name' => (string) $this->rowCount,
            'phone' => '05000000' . str_pad((string) $this->rowCount, 2, '0', STR_PAD_LEFT),
            'email' => "seller{$this->rowCount}@example.test",
            'password' => bcrypt('Aa1!aaaaaa'),
            'status' => 'approved',
            'auth_token' => self::TOKEN,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }

    private function couponOf(?int $sellerId, string $bearer = 'seller'): int
    {
        $this->rowCount++;

        return DB::table('coupons')->insertGetId([
            'added_by' => $bearer === 'seller' ? 'seller' : 'admin',
            'coupon_type' => 'discount_on_purchase',
            'coupon_bearer' => $bearer,
            'seller_id' => $sellerId,
            'title' => 'Coupon ' . $this->rowCount,
            'code' => 'CODE' . $this->rowCount,
            'discount' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function orderOf(int $sellerId, string $status): int
    {
        $this->rowCount++;

        DB::table('orders')->insert([
            'id' => $this->rowCount,
            'customer_id' => 1,
            'order_status' => $status,
            'seller_is' => 'seller',
            'seller_id' => $sellerId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->rowCount;
    }

    private function courierOf(int $sellerId, float $balance, float $cashInHand): void
    {
        $courierId = DB::table('delivery_men')->insertGetId([
            'seller_id' => $sellerId,
            'f_name' => 'Courier',
            'phone' => '0590000' . str_pad((string) ++$this->rowCount, 3, '0', STR_PAD_LEFT),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('deliveryman_wallets')->insert([
            'delivery_man_id' => $courierId,
            'current_balance' => $balance,
            'cash_in_hand' => $cashInHand,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** An order of this seller's in a given state, and the settlement row the delivery path writes against it. */
    private function settlementOf(int $sellerId, string $orderStatus, string $settlement, float $commission): void
    {
        DB::table('order_transactions')->insert([
            'seller_id' => $sellerId,
            'seller_is' => 'seller',
            'order_id' => $this->orderOf($sellerId, $orderStatus),
            'admin_commission' => $commission,
            'status' => $settlement,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function deletedAt(int $sellerId): mixed
    {
        return DB::table('sellers')->where('id', $sellerId)->value('deleted_at');
    }

    private function couponExists(int $couponId): bool
    {
        return DB::table('coupons')->where('id', $couponId)->exists();
    }
}
