<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActivatesStorefront;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * K-V4.2 and K-V4.3, the half that was missing: the seller's own work is DRIVEN while one market is stopped.
 *
 * What existed was a reading of the route table. `StorefrontStopContinuityTest` finds no stop gate on the seller's order, refund
 * and settlement routes and says so in its own words -- "a refund decision, a refund payout, the submission of a shipment to a
 * courier and a settlement run while a storefront is stopped" are NOT covered. A route table is the right place to catch a gate
 * that was declared; it is the wrong place to catch a stop that is read inside a controller, a service or a model scope, and it
 * says nothing at all about whether the write at the end of the route still happens.
 *
 * So each action here is called over HTTP on the real seller API v3 -- real route, real token middleware, real permission
 * middleware -- with a market paused, and the ROW IT WRITES is read back. Every case is run twice over, once on an order of the
 * market that was STOPPED (the orders a seller already owes a customer, which a pause must not strand) and once on an order of a
 * market that is SELLING beside it, and in each of the three stop modes with no stop at all as the control.
 *
 * Markets are not enforced here on purpose: `SellerMarketScopeTest` and `SellerMarketRowBoundTest` own the question of which
 * market a token may reach, and a grant refusing a market would hide whether a STOP refuses it. The seller holds every market in
 * this world, so the only thing that could refuse the request is the stop.
 *
 * Teeth, measured one at a time by putting the gate in and taking it out again: a sale gate or a maintenance gate on the seller
 * order group, on the refund group or on the payout group turns every stopped case of that group red and leaves the controls
 * green.
 */
class SellerWorkContinuesWhileAMarketIsStoppedTest extends TestCase
{
    use ActivatesStorefront;
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const PERSON = 'The head of the operations team';

    private const REASON = 'Decision of the operations meeting';

    /** The market stopped in every case, and the one selling beside it. Order 102 is of the first and order 103 of the second. */
    private const STOPPED = 'AE';

    private const SELLING = 'KW';

    private const ORDER_IN_THE_STOPPED_MARKET = 102;

    private const ORDER_IN_A_SELLING_MARKET = 103;

    private const WITHDRAWAL_METHOD = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->createTheSellerCentreTables();
        $this->createTheSellerLedger();
        $this->theShopHasEarnedSomethingInEveryMarket();
        $this->createTheDigitalCatalogueTables();
        $this->createThePayoutRequestTable();
        $this->createWhatAnOrderWriteLeavesBehind();
        $this->createTheWalletAndItsWithdrawalMethod();
        $this->everyMarketSells();
    }

    protected function tearDown(): void
    {
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /** @return array<string, array{?string}> */
    public static function everyStopAndItsControl(): array
    {
        return [
            'browse only' => [StorefrontLifecycle::BROWSE_ONLY],
            'maintenance' => [StorefrontLifecycle::MAINTENANCE],
            'a redirect' => [StorefrontLifecycle::REDIRECT],
            'no stop (the control)' => [null],
        ];
    }

    /** @return array<string, array{int, string}> the two orders every action is driven on: the stopped market's and a selling one's */
    public static function bothSidesOfTheStop(): array
    {
        return [
            'an order of the market that stopped' => [self::ORDER_IN_THE_STOPPED_MARKET, self::STOPPED],
            'an order of a market that is selling' => [self::ORDER_IN_A_SELLING_MARKET, self::SELLING],
        ];
    }

    /** Both of the above, crossed: every action is asked of both orders in every stop mode. @return array<string, array{?string, int}> */
    public static function everyOrderInEveryStop(): array
    {
        $cases = [];

        foreach (self::everyStopAndItsControl() as $stop => [$mode]) {
            foreach (self::bothSidesOfTheStop() as $side => [$orderId, $ignored]) {
                $cases[$side . ', ' . $stop] = [$mode, $orderId];
            }
        }

        return $cases;
    }

    // ---- order handling (K-V4.2) ------------------------------------------------------------------------------------------

    #[DataProvider('everyOrderInEveryStop')]
    public function test_the_seller_still_moves_an_earlier_order_on(?string $mode, int $orderId): void
    {
        $this->stop($mode);

        $answer = $this->sellerApi('put', 'orders/order-detail-status/' . $orderId, ['order_id' => $orderId, 'id' => $orderId, 'order_status' => 'confirmed']);

        $answer->assertStatus(200);
        $this->assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_status'), 'the order really moved on');
        $this->assertSame(1, DB::table('order_status_histories')->where('order_id', $orderId)->count(), 'and the move is in its history');
    }

    #[DataProvider('everyOrderInEveryStop')]
    public function test_the_seller_still_records_the_money_of_an_earlier_order(?string $mode, int $orderId): void
    {
        $this->theGoodsHaveArrived($orderId);
        $this->stop($mode);

        $answer = $this->sellerApi('post', 'orders/update-payment-status', ['order_id' => $orderId, 'id' => $orderId, 'payment_status' => 'paid']);

        $answer->assertStatus(200);
        $this->assertSame('paid', DB::table('orders')->where('id', $orderId)->value('payment_status'), 'the payment really was recorded');
    }

    #[DataProvider('everyOrderInEveryStop')]
    public function test_the_seller_still_hands_an_earlier_order_to_a_courier(?string $mode, int $orderId): void
    {
        $this->stop($mode);

        $answer = $this->sellerApi('post', 'orders/assign-third-party-delivery', [
            'order_id' => $orderId, 'id' => $orderId, 'delivery_service_name' => 'Courier of the paused market',
            'third_party_delivery_tracking_id' => 'TRK-' . $orderId,
        ]);

        $answer->assertStatus(200);
        $this->assertSame(
            'Courier of the paused market',
            DB::table('orders')->where('id', $orderId)->value('delivery_service_name'),
            'the courier really was named on the order',
        );
    }

    // ---- the refund decision (K-V4.3) -------------------------------------------------------------------------------------

    #[DataProvider('everyOrderInEveryStop')]
    public function test_the_seller_still_refuses_a_refund_of_an_earlier_order(?string $mode, int $orderId): void
    {
        $refundId = $this->aCustomerAsksForTheirMoneyBack($orderId);
        $this->stop($mode);

        $answer = $this->sellerApi('post', 'refund/refund-status-update', [
            'refund_request_id' => $refundId, 'refund_status' => 'rejected', 'note' => 'The goods were used',
        ]);

        $answer->assertStatus(200);
        $this->assertSame('rejected', DB::table('refund_requests')->where('id', $refundId)->value('status'), 'the decision really was taken');
        $this->assertSame('seller', DB::table('refund_requests')->where('id', $refundId)->value('change_by'), 'and recorded as the seller\'s');
        $this->assertSame(1, DB::table('refund_statuses')->where('refund_request_id', $refundId)->count(), 'with its line in the history');
    }

    #[DataProvider('everyOrderInEveryStop')]
    public function test_the_seller_still_approves_a_refund_of_an_earlier_order_and_the_goods_are_asked_back(?string $mode, int $orderId): void
    {
        $refundId = $this->aCustomerAsksForTheirMoneyBack($orderId);
        $this->stop($mode);

        $answer = $this->sellerApi('post', 'refund/refund-status-update', [
            'refund_request_id' => $refundId, 'refund_status' => 'approved', 'note' => 'Send it back',
        ]);

        $answer->assertStatus(200);
        $this->assertSame('approved', DB::table('refund_requests')->where('id', $refundId)->value('status'), 'the money decision really was taken');
        $this->assertSame(
            1,
            DB::table('return_shipments')->where('refund_request_id', $refundId)->count(),
            'and the return that brings the units back was opened, which is the half of an approval a pause could silently drop',
        );
    }

    // ---- the money leaving (K-V4.3) ---------------------------------------------------------------------------------------

    #[DataProvider('everyStopAndItsControl')]
    public function test_the_seller_still_asks_for_a_payout_while_a_market_is_stopped(?string $mode): void
    {
        $this->stop($mode);

        $answer = $this->sellerApi('post', 'seller-center/payouts', ['amount' => 40, 'method' => 'bank_transfer']);

        $this->assertSame(200, $answer->status(), (string) $answer->getContent());
        $this->assertSame(1, DB::table('vendor_payout_requests')->where('seller_id', self::SELLER)->count(), 'the payout request really was written');
    }

    #[DataProvider('everyStopAndItsControl')]
    public function test_the_seller_still_asks_to_withdraw_their_earnings_while_a_market_is_stopped(?string $mode): void
    {
        $this->stop($mode);

        $answer = $this->sellerApi('post', 'balance-withdraw', [
            'withdraw_method_id' => self::WITHDRAWAL_METHOD, 'amount' => 50, 'iban' => 'SA0380000000608010167519',
        ]);

        $answer->assertStatus(200);
        $this->assertSame(1, DB::table('withdraw_requests')->where('seller_id', self::SELLER)->count(), 'the withdrawal really was asked for');
    }

    #[DataProvider('everyStopAndItsControl')]
    public function test_the_seller_still_reads_the_books_of_every_market_while_one_is_stopped(?string $mode): void
    {
        $this->stop($mode);

        $answer = $this->sellerApi('get', 'seller-center/payouts');

        $answer->assertStatus(200);
        $byCurrency = collect((array) $answer->json('balances_by_currency'))->keyBy('currency_code');
        $this->assertSame(['AED', 'KWD', 'SAR'], $byCurrency->keys()->sort()->values()->all(), 'every market\'s money is still on the books');
        $this->assertSame(200.0, (float) $byCurrency['AED']['withdrawable'], 'the stopped market\'s own earnings are still withdrawable');
        $this->assertSame(100.0, (float) $byCurrency['KWD']['withdrawable'], 'and a selling market\'s are untouched by its neighbour');
    }

    // ---- the world --------------------------------------------------------------------------------------------------------

    private function stop(?string $mode): void
    {
        if ($mode === null) {
            return;
        }

        app(StorefrontLifecycle::class)->pause(country: self::STOPPED, mode: $mode, by: self::PERSON, reason: self::REASON);

        $this->assertSame($mode, app(StorefrontLifecycle::class)->stopModeOf(self::STOPPED), 'the market really is stopped');
        $this->assertTrue(app(StorefrontLifecycle::class)->isOpenForSale(self::SELLING), 'and its neighbour really is not');
    }

    /** Every market the platform knows is configured and active, so the only thing that can refuse a request below is the stop. */
    private function everyMarketSells(): void
    {
        $this->switchStorefrontsOn();
        $this->activateStorefrontFor('AE', 'KW', 'QA', 'BH', 'OM');
    }

    /** The order is delivered and so no longer cash-pending: the precondition every money write on it asks for, met before the stop. */
    private function theGoodsHaveArrived(int $orderId): void
    {
        DB::table('orders')->where('id', $orderId)->update(['order_status' => 'delivered']);
        DB::table('order_details')->where('order_id', $orderId)->update(['delivery_status' => 'delivered']);
    }

    /** A refund request of the customer against the one line of that order: the thing a seller then has to decide. */
    private function aCustomerAsksForTheirMoneyBack(int $orderId): int
    {
        $refundId = 900 + $orderId;
        $this->insertRefundRequest(id: $refundId, orderId: $orderId, productId: 500 + $orderId, amount: 25);

        return $refundId;
    }

    /**
     * The payout request as its own writer writes it. The shared catalogue helper builds a table of this name with every column
     * of every screen in it, which is enough to READ a payout and not enough to make one: its `product_id` is not nullable, and a
     * payout request has no product.
     */
    private function createThePayoutRequestTable(): void
    {
        Schema::dropIfExists('vendor_payout_requests');

        Schema::create('vendor_payout_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('seller_id');
            $table->string('seller_is')->default('seller');
            $table->decimal('amount', 24, 3)->default(0);
            $table->string('currency')->nullable();
            $table->string('status')->nullable();
            $table->string('method')->nullable();
            $table->text('method_details')->nullable();
            $table->unsignedBigInteger('reserve_entry_id')->nullable();
            $table->unsignedBigInteger('payout_entry_id')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('payout_currency')->nullable();
            $table->decimal('payout_amount', 24, 3)->nullable();
            $table->decimal('exchange_rate', 24, 6)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Earnings on the books in the money of each market, the stopped one included.
     *
     * The stopped market's own earnings matter here: a seller whose Emirates market is paused for a week has already earned the
     * money of the orders it took, and a payout is drawn on the books and not on whether the shop is open today.
     */
    private function theShopHasEarnedSomethingInEveryMarket(): void
    {
        foreach (['SAR' => 300.0, 'AED' => 200.0, 'KWD' => 100.0] as $currency => $credit) {
            $this->insertLedgerEntry(sellerId: self::SELLER, currency: $currency, credit: $credit, debit: 0);
        }
    }

    /** The trail an order write leaves: the status history every move of an order writes a line into. */
    private function createWhatAnOrderWriteLeavesBehind(): void
    {
        Schema::dropIfExists('order_status_histories');

        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('status')->nullable();
            $table->string('cause')->nullable();
            $table->timestamps();
        });
    }

    /** The shop's earnings and the one method it is paid to: what a payout and a withdrawal are drawn on. */
    private function createTheWalletAndItsWithdrawalMethod(): void
    {
        foreach (['seller_wallets', 'withdraw_requests', 'withdrawal_methods', 'vendor_withdraw_method_infos'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('seller_wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('total_earning', 16, 2)->default(0);
            $table->decimal('pending_withdraw', 16, 2)->default(0);
            $table->decimal('withdrawn', 16, 2)->default(0);
            $table->decimal('commission_given', 16, 2)->default(0);
            $table->decimal('delivery_charge_earned', 16, 2)->default(0);
            $table->decimal('total_tax_collected', 16, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('withdraw_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->decimal('amount', 16, 2)->default(0);
            $table->tinyInteger('approved')->default(0);
            $table->text('transaction_note')->nullable();
            $table->unsignedBigInteger('withdrawal_method_id')->nullable();
            $table->text('withdrawal_method_fields')->nullable();
            $table->timestamps();
        });

        Schema::create('withdrawal_methods', function (Blueprint $table) {
            $table->id();
            $table->string('method_name')->nullable();
            $table->text('method_fields')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            // What `2026_04_28_000001_add_vendor_customer_status_to_withdrawal_methods_table` adds in production: whether a method is
            // offered to vendors and whether it is offered to customers. The seller's own withdrawal screen asks for both of
            // `App\Services\Marketplace\VendorWithdrawalMethod::OFFERED_TO_VENDORS`, so a table without this column answered the
            // screen with `Unknown column 'vendor_status'` and the request 500d -- a divergence of this fixture from the schema the
            // request runs against, and not a refusal the seller would ever see.
            $table->tinyInteger('vendor_status')->default(0);
            $table->tinyInteger('customer_status')->default(0);
            $table->timestamps();
        });

        Schema::create('vendor_withdraw_method_infos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('withdraw_method_id');
            $table->string('method_name');
            $table->text('method_info')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        DB::table('withdrawal_methods')->insert([
            'id' => self::WITHDRAWAL_METHOD, 'method_name' => 'Bank transfer',
            'method_fields' => json_encode([['input_name' => 'iban', 'is_required' => 1]]),
            // Offered to vendors, because the subject here is a market being stopped and not whether this method is on offer: a method
            // the platform does not offer vendors is refused whatever the market's state, which is what
            // PayoutDetailsNameAMethodVendorsAreOfferedTest is for.
            'is_default' => 1, 'is_active' => 1, 'vendor_status' => 1, 'customer_status' => 0,
        ]);
        DB::table('vendor_withdraw_method_infos')->insert([
            'user_id' => self::SELLER, 'withdraw_method_id' => self::WITHDRAWAL_METHOD, 'method_name' => 'Bank transfer',
            'method_info' => json_encode(['iban' => 'SA0380000000608010167519']), 'is_active' => 1, 'is_default' => 1,
        ]);
        DB::table('seller_wallets')->insert(['seller_id' => self::SELLER, 'total_earning' => 500, 'pending_withdraw' => 0]);
    }
}
