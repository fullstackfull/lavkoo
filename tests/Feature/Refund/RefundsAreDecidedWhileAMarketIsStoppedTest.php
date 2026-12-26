<?php

namespace Tests\Feature\Refund;

use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\RefundStatusService;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Cache\Events\KeyForgetFailed;
use Illuminate\Cache\Events\KeyForgotten;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActivatesStorefront;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * I2-16: the money owed on an earlier order is still paid back while that order's market is stopped -- DRIVEN.
 *
 * Two of the three flows `StorefrontStopContinuityTest` names as uncovered: "a refund decision" and "a refund payout" while a storefront
 * is stopped. That file reads the route table, finds no stop gate on the staff side of a refund, and stops there; a route table catches a
 * gate that was DECLARED and can say nothing about a stop read inside a controller, a service or a model scope, nor about whether the
 * money actually moves at the end. The third flow, the submission of a shipment to a courier, is driven by
 * {@see \Tests\Feature\Fulfillment\ShipmentsLeaveWhileAMarketIsStoppedTest}; the settlement run is still undriven.
 *
 * The question in the customer's words: the Emirates storefront was paused on Tuesday, and on Wednesday the platform owes me a hundred
 * for the order I returned. Does the refund the admin approves still reach my wallet? A stop must close the till, not the cash drawer --
 * a platform that stops paying what it owes the moment a market is paused has turned an operational pause into a financial default, and
 * the stop is a decision someone makes in an afternoon.
 *
 * Both admin actions are driven on the REAL controllers through `RefundFlows`, which the sequential characterization tests and the
 * refund concurrency workers already share, so what runs here is the code those tests pin and not a second path:
 *   - the DECISION: `RefundController::updateRefundStatus` with the real `RefundStatusService`, `RefundTransactionService` and
 *     `RefundClaims` -- the one route the admin's decision and its payout both run through, inside the claim's transaction;
 *   - the PAYOUT of an edited order: `OrderController::orderReturnAmountToCustomer` with the real `CustomerWalletService`,
 *     `OrderEditReturnAmountService` and `RefundClaims`.
 *
 * Each runs in the three stop modes and, as the control, with no stop at all. The control is what says these assertions are the
 * assertions of a platform that pays, not of one where nothing happens either way. The order carries the market that is STOPPED, which
 * is what makes this the continuity case; a neighbour market is kept selling and asserted to be selling, so a failure cannot be read as
 * "the whole platform was down".
 *
 * Teeth, measured by writing a storefront gate into the decision and taking it out again: a stop check on the order's market in
 * `RefundController::updateRefundStatus` turns the three stopped cases of each test red -- 6 of the 8 -- and leaves both controls green.
 */
class RefundsAreDecidedWhileAMarketIsStoppedTest extends TestCase
{
    use ActivatesStorefront;
    use RestoresLanguageFiles;

    /** The market the order belongs to, and the one that is stopped in every case below. */
    private const STOPPED = 'AE';

    /** Kept selling beside it, so a refusal cannot be read as the platform being down. */
    private const SELLING = 'KW';

    private const PERSON = 'The head of the Emirates market';

    private const REASON = 'Decision of the operations meeting';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        // The settings a request holds are put away by the events of the cache, so those are left to happen.
        Event::fakeExcept([KeyWritten::class, KeyForgotten::class, KeyForgetFailed::class, CacheFlushed::class]);
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        $this->ordersCanRecordTheirMarket();
        $this->everyMarketSells();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{?string}> the three ways a market is stopped, and no stop at all as the control */
    public static function everyStopAndItsControl(): array
    {
        return [
            'browse only' => [StorefrontLifecycle::BROWSE_ONLY],
            'maintenance' => [StorefrontLifecycle::MAINTENANCE],
            'a redirect' => [StorefrontLifecycle::REDIRECT],
            'no stop (the control)' => [null],
        ];
    }

    /**
     * The admin approves the refund of a delivered order of the stopped market, and the customer is paid.
     *
     * Everything the decision owes is asserted, because "it did not throw" is not payment: the wallet balance, the ledger row that names
     * the refund it pays, the loyalty points taken back with it, and the refund transaction that records the whole thing.
     */
    #[DataProvider('everyStopAndItsControl')]
    public function test_a_refund_of_an_order_of_the_stopped_market_is_still_decided_and_paid(?string $mode): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        $this->theOrderBelongsTo(self::STOPPED);
        RefundFlows::seedRefundRequest();
        $this->stop($mode);

        $answer = RefundFlows::markRefunded();

        $this->assertArrayNotHasKey('error', $answer, 'the decision was refused: ' . json_encode($answer));
        $this->assertSame('refunded', DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->value('status'));
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 'the customer was paid');
        $this->assertSame(
            RefundStatusService::REFUND_REFERENCE_PREFIX . RefundFlows::REFUND_ID,
            DB::table('wallet_transactions')->where('transaction_type', 'order_refund')->value('reference'),
            'and the ledger row names the refund it pays',
        );
        $this->assertSame(RefundFlows::OPENING_POINTS - RefundFlows::LINE_REWARD_POINTS, LoyaltyTables::loyaltyPointsOf(RefundFlows::CUSTOMER_ID), 'the points go back with it');
        $this->assertSame(1, DB::table('refund_transactions')->count());
    }

    /** The payout of an edited order -- the amount an admin returns without a refund request -- also still reaches the wallet. */
    #[DataProvider('everyStopAndItsControl')]
    public function test_the_amount_returned_on_an_edited_order_of_the_stopped_market_still_reaches_the_wallet(?string $mode): void
    {
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', editReturnAmount: RefundFlows::RETURN_AMOUNT);
        $this->theOrderBelongsTo(self::STOPPED);
        $this->stop($mode);

        RefundFlows::returnAmountToWallet(amount: RefundFlows::storedReturnAmount());

        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'return_order_amount_by_admin')->count(), 'the payout was written once');
        $this->assertSame(RefundFlows::RETURN_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 'the customer was paid');
        $this->assertSame(0.0, (float) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('edit_return_amount'), 'and the order no longer owes it');
    }

    /** The order of the test world belongs to one market, recorded the way a checkout records it. */
    private function theOrderBelongsTo(string $country): void
    {
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update([OrderStorefrontSnapshot::COLUMN => $country]);
    }

    private function stop(?string $mode): void
    {
        if ($mode === null) {
            $this->assertTrue(app(StorefrontLifecycle::class)->isOpenForSale(self::STOPPED), 'the control sells, so what follows is the answer of a platform that works');

            return;
        }

        app(StorefrontLifecycle::class)->pause(country: self::STOPPED, mode: $mode, by: self::PERSON, reason: self::REASON);

        $this->assertSame($mode, app(StorefrontLifecycle::class)->stopModeOf(self::STOPPED), 'the market of the order really is stopped');
        $this->assertTrue(app(StorefrontLifecycle::class)->isOpenForSale(self::SELLING), 'and its neighbour really is still selling');
    }

    /** Orders can carry the market they were placed in, which is how this test tells the stopped market's order from its neighbour's. */
    private function ordersCanRecordTheirMarket(): void
    {
        if (!Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN)) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        }

        app()->forgetInstance(OrderStorefrontSnapshot::class);
    }

    /** Every market the platform knows is configured and active, so which storefront sells is decided by the stop and by nothing else. */
    private function everyMarketSells(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        foreach (['AE', 'KW', 'QA', 'BH', 'OM'] as $country) {
            config(["gcc.storefronts.countries.{$country}.active" => true]);
        }

        StorefrontCatalog::flush();
        $this->activateStorefrontFor('AE', 'KW', 'QA', 'BH', 'OM');
    }
}
