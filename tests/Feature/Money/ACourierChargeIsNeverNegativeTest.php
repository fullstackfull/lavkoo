<?php

namespace Tests\Feature\Money;

use App\Http\Controllers\Admin\Order\OrderController as AdminOrderController;
use App\Http\Controllers\RestAPI\v2\seller\OrderController as SellerApiV2OrderController;
use App\Http\Controllers\RestAPI\v3\seller\OrderController as SellerApiV3OrderController;
use App\Http\Controllers\Vendor\Order\OrderController as VendorOrderController;
use App\Models\Seller;
use App\Services\DeliveryManWalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * `orders.deliveryman_charge` is money the platform owes a courier for a delivery. Five screens write it from a posted figure and not one
 * of them asked what the figure was.
 *
 * A negative charge is not a refusal anywhere downstream. {@see \App\Services\DeliveryManWalletService::creditTheDelivery()} works the new
 * balance out FIRST -- `'current_balance' => self::add($wallet->current_balance, $charge)` -- and only then returns early on a charge of
 * zero or less. So the early return skips the `delivery_man_transactions` ROW and not the money: a delivery carrying -50 took 50 off what
 * the courier had earned and filed nothing saying why. The courier's own history, which is built from those rows, shows the balance falling
 * for no delivery it can name.
 *
 * Writing it is bounded at each of the five, and the credit is a backstop in the one place that moves the balance -- the discipline the
 * cash-collection sibling in the same service already follows (`if (!is_numeric($amountInBaseMoney) || self::compare(...) <= 0)` before any
 * write). A charge of exactly zero still behaves as it always did: the balance does not move, no row is filed, and the cash taken at the
 * door is still credited.
 */
class ACourierChargeIsNeverNegativeTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const ORDER = 410;

    /** What the order already owed the courier before anybody typed over it. */
    private const CHARGE_ON_RECORD = 20.0;

    private const SELLER_V2_TOKEN = 'characterization-fixture-seller-token-0001';

    /**
     * Every screen that writes this column from a posted figure.
     *
     * @return array<string, array{0: string}>
     */
    public static function everySurfaceThatSetsTheCharge(): array
    {
        return [
            'the admin panel' => ['admin panel'],
            'the vendor panel' => ['vendor panel'],
            'the seller app, charge and date' => ['seller api v3'],
            'the seller app, order edit' => ['seller api v3 order details'],
            'the older seller app' => ['seller api v2'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        $this->makeOrder(id: self::ORDER, attributes: [
            'order_status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery',
            'seller_id' => self::SELLER_ID, 'seller_is' => 'seller', 'delivery_man_id' => self::DELIVERY_MAN_ID,
            'deliveryman_charge' => self::CHARGE_ON_RECORD,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function setTheChargeThrough(string $surface, mixed $charge)
    {
        return match ($surface) {
            'admin panel' => app(AdminOrderController::class)->updateAmountDate(
                Request::create('/admin/orders/amount-date-update', 'POST', [
                    'order_id' => self::ORDER, 'field_name' => 'deliveryman_charge', 'field_val' => $charge,
                ]),
            ),
            'vendor panel' => $this->asTheVendor(fn () => app(VendorOrderController::class)->updateAmountDate(
                Request::create('/vendor/orders/amount-date-update', 'POST', [
                    'order_id' => self::ORDER, 'field_name' => 'deliveryman_charge', 'field_val' => $charge,
                ]),
            )),
            'seller api v3' => app(SellerApiV3OrderController::class)->amount_date_update(
                $this->asTheSellerApp(Request::create('/api/v3/seller/orders/delivery-charge-date-update', 'PUT', [
                    'order_id' => self::ORDER, 'deliveryman_charge' => $charge,
                ])),
            ),
            'seller api v3 order details' => app(SellerApiV3OrderController::class)->updateOrderDetails(
                $this->asTheSellerApp(Request::create('/api/v3/seller/orders/order-detail-info-update', 'POST', [
                    'order_id' => self::ORDER, 'payment_status' => 'paid', 'deliveryman_charge' => $charge,
                ])),
            ),
            'seller api v2' => app(SellerApiV2OrderController::class)->amount_date_update(
                Request::create('/api/v2/seller/orders/delivery-charge-date-update', 'PUT', [
                    'order_id' => self::ORDER, 'deliveryman_charge' => $charge,
                ], server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::SELLER_V2_TOKEN]),
            ),
        };
    }

    private function asTheSellerApp(Request $request): Request
    {
        $request['seller'] = Seller::find(self::SELLER_ID);

        return $request;
    }

    private function asTheVendor(callable $call)
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor']), 'seller');

        return $call();
    }

    private function theChargeOnRecord(): float
    {
        return (float) DB::table('orders')->where('id', self::ORDER)->value('deliveryman_charge');
    }

    #[DataProvider('everySurfaceThatSetsTheCharge')]
    public function test_a_negative_charge_is_refused_and_the_order_keeps_what_it_owed(string $surface): void
    {
        $answer = $this->setTheChargeThrough($surface, -50);

        $this->assertSame(
            self::CHARGE_ON_RECORD,
            $this->theChargeOnRecord(),
            $surface . ' recorded a delivery charge below zero, which is money taken off a courier rather than owed to them',
        );
        $this->assertContains(
            $answer->getStatusCode(),
            [403, 422],
            $surface . ' answered ' . $answer->getStatusCode() . ' to a charge it did not write: ' . $answer->getContent(),
        );
    }

    /** The refusal is about the figure, not the column: a charge the screen may legitimately set is still written. */
    #[DataProvider('everySurfaceThatSetsTheCharge')]
    public function test_a_charge_above_zero_is_still_written(string $surface): void
    {
        $this->setTheChargeThrough($surface, 30);

        $this->assertGreaterThan(
            0.0,
            $this->theChargeOnRecord(),
            $surface . ' stopped recording a charge it has always been allowed to record',
        );
        $this->assertNotSame(
            self::CHARGE_ON_RECORD,
            $this->theChargeOnRecord(),
            $surface . ' left the charge where it was instead of writing the figure that was posted',
        );
    }

    /** Zero is a charge: a delivery that earns the courier nothing is a thing an operator may record, and always was. */
    #[DataProvider('everySurfaceThatSetsTheCharge')]
    public function test_a_charge_of_nothing_is_still_written(string $surface): void
    {
        $this->setTheChargeThrough($surface, 0);

        $this->assertSame(0.0, $this->theChargeOnRecord(), $surface . ' refused a charge of zero, which it has always accepted');
    }

    /** Not a number is not a charge either: the column is NOT NULL and holds a decimal. */
    #[DataProvider('everySurfaceThatSetsTheCharge')]
    public function test_a_charge_that_is_not_a_number_is_refused(string $surface): void
    {
        $this->setTheChargeThrough($surface, 'twenty');

        $this->assertSame(
            self::CHARGE_ON_RECORD,
            $this->theChargeOnRecord(),
            $surface . ' wrote something that is not a number into a decimal column',
        );
    }

    /**
     * The backstop, in the one place that moves the balance. The five writers above are where a negative charge comes from, but data already
     * in the table reaches the credit too, so the credit must refuse it itself.
     */
    public function test_a_delivery_carrying_a_negative_charge_moves_no_balance_and_files_no_row(): void
    {
        DB::table('deliveryman_wallets')->insert([
            'delivery_man_id' => self::DELIVERY_MAN_ID, 'current_balance' => 500, 'cash_in_hand' => 2000,
            'pending_withdraw' => 0, 'total_withdraw' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(DeliveryManWalletService::class)->creditTheDelivery(
            deliveryManId: self::DELIVERY_MAN_ID,
            chargeInBaseMoney: -50,
            cashInHandInBaseMoney: 300,
            creditedBy: 'admin',
            creditorId: 0,
        );

        $wallet = DB::table('deliveryman_wallets')->where('delivery_man_id', self::DELIVERY_MAN_ID)->first();
        $this->assertSame(500.0, (float) $wallet->current_balance, 'a negative charge was added to the balance, which is a debit nothing authorised');
        $this->assertSame(2300.0, (float) $wallet->cash_in_hand, 'the cash taken at the door is the courier\'s to hand over whatever the charge was');
        $this->assertSame(
            0,
            DB::table('delivery_man_transactions')->where('delivery_man_id', self::DELIVERY_MAN_ID)->count(),
            'a balance that moved with no ledger row is a figure the books cannot explain',
        );
    }
}
