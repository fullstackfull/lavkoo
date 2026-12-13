<?php

namespace Tests\Feature\Wallet;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsReferralRewardWorld;
use Tests\TestCase;

/**
 * One delivery pays the courier once, through all six screens that mark an order delivered.
 *
 * Every one of them read the courier's wallet with nothing holding it, worked the sum out in PHP and wrote it back, behind a READ of the
 * order's status: `if ($order->order_status == 'delivered') return`. A read is not a claim. A seller tapping Delivered twice because the
 * first tap was slow to answer, or an operator's double submit, passes that check twice before either write lands -- so the courier was
 * credited the charge twice, took credit for the cash twice, and two `deliveryman_charge` rows stood against one delivery.
 *
 * The move to delivered is one conditional UPDATE now, {@see \App\Services\Refund\RefundClaims::claimOrderStatus()}, and the credit is one
 * write under the wallet's own row lock with its ledger row in the same transaction,
 * {@see \App\Services\DeliveryManWalletService::creditTheDelivery()}. The loser of the claim is told the order is already delivered and
 * pays nothing -- not the courier, not the shop's settlement, not the buyer's points.
 *
 * Two of the six were worse than the race. `RestAPI/v3/seller/OrderController::updateOrderDetails()` SET the two balances to this order's
 * figures instead of adding to them, so one delivery erased everything the courier had earned and every riyal of collected cash the
 * platform's books said they were holding; and the courier's own app moved the balance while filing no ledger row at all, leaving a credit
 * that nothing accounted for.
 */
class ADeliveryPaysTheCourierOnceTest extends TestCase
{
    use BuildsReferralRewardWorld;

    private const ORDER = 100;

    /** What the delivery earns the courier, and what the buyer pays at the door. */
    private const CHARGE = 20.0;

    private const COLLECTED_AT_THE_DOOR = 300.0;

    /** What the courier had already earned and was already holding before this delivery. */
    private const EARNED_BEFORE = 500.0;

    private const HELD_BEFORE = 2000.0;

    /**
     * Every screen that marks an order delivered and pays the courier for it, and what its ledger row says about who put it through.
     *
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function everySurfaceThatPaysACourier(): array
    {
        return [
            'the admin panel' => ['admin panel', 'admin', 0],
            'the vendor panel' => ['vendor panel', 'seller', self::SELLER_ID],
            'the seller app, order status' => ['seller api v3', 'seller', self::SELLER_ID],
            'the seller app, order edit' => ['seller api v3 order details', 'seller', self::SELLER_ID],
            'the older seller app' => ['seller api v2', 'seller', self::SELLER_ID],
            "the courier's own app" => ['delivery man app', 'delivery_man', self::DELIVERY_MAN_ID],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpReferralRewardWorld();
        // Paid before delivered on purpose: the older seller app refuses to deliver an unpaid order at all ('Before delivered you need to
        // make payment status paid!'), so that is the state an operator is in when they reach the Delivered button there.
        $this->makeOrder(id: self::ORDER, attributes: [
            'order_status' => 'confirmed', 'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery',
            'seller_id' => self::SELLER_ID, 'seller_is' => 'seller', 'delivery_man_id' => self::DELIVERY_MAN_ID,
            'deliveryman_charge' => self::CHARGE, 'order_amount' => self::COLLECTED_AT_THE_DOOR,
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function deliverThrough(string $surface, int $orderId = self::ORDER)
    {
        return match ($surface) {
            'admin panel' => $this->deliverThroughAdminPanel($orderId),
            'vendor panel' => $this->deliverThroughVendorPanel($orderId),
            'seller api v3' => $this->deliverThroughSellerApiV3OrderDetailStatus($orderId),
            'seller api v3 order details' => $this->deliverThroughSellerApiV3UpdateOrderDetails($orderId),
            'seller api v2' => $this->deliverThroughSellerApiV2($orderId),
            'delivery man app' => $this->deliverThroughDeliveryManApp($orderId),
        };
    }

    /** @return array{earned: float, held: float, rows: int, filed: float} */
    private function theCouriersBooks(): array
    {
        $wallet = DB::table('deliveryman_wallets')->where('delivery_man_id', self::DELIVERY_MAN_ID)->first();
        $rows = DB::table('delivery_man_transactions')
            ->where(['delivery_man_id' => self::DELIVERY_MAN_ID, 'transaction_type' => 'deliveryman_charge']);

        return [
            'earned' => (float) ($wallet->current_balance ?? -1),
            'held' => (float) ($wallet->cash_in_hand ?? -1),
            'rows' => $rows->count(),
            'filed' => (float) $rows->sum('credit'),
        ];
    }

    private function giveTheCourierAWalletWithWorkInIt(): void
    {
        DB::table('deliveryman_wallets')->insert([
            'delivery_man_id' => self::DELIVERY_MAN_ID, 'current_balance' => self::EARNED_BEFORE, 'cash_in_hand' => self::HELD_BEFORE,
            'pending_withdraw' => 0, 'total_withdraw' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_a_delivery_marked_twice_pays_the_courier_once(string $surface): void
    {
        $this->giveTheCourierAWalletWithWorkInIt();

        $this->deliverThrough($surface);
        $this->deliverThrough($surface);

        $this->assertSame(
            [
                'earned' => self::EARNED_BEFORE + self::CHARGE,
                'held' => self::HELD_BEFORE + self::COLLECTED_AT_THE_DOOR,
                'rows' => 1,
                'filed' => self::CHARGE,
            ],
            $this->theCouriersBooks(),
            $surface . ' paid one delivery more than once',
        );
    }

    /**
     * The overwrite, which is not a race: one delivery through the seller app's order-edit screen used to leave the courier with this
     * order's charge and this order's cash and nothing else, whatever they had earned and were holding.
     */
    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_a_delivery_adds_to_what_the_courier_had_rather_than_replacing_it(string $surface): void
    {
        $this->giveTheCourierAWalletWithWorkInIt();

        $this->deliverThrough($surface);

        $books = $this->theCouriersBooks();
        $this->assertSame(self::EARNED_BEFORE + self::CHARGE, $books['earned'], $surface . ' overwrote what the courier had earned');
        $this->assertSame(
            self::HELD_BEFORE + self::COLLECTED_AT_THE_DOOR,
            $books['held'],
            $surface . ' overwrote the cash the books said the courier was holding, which is money owed to the platform',
        );
    }

    /** The second submission is told so, rather than answering success on a delivery it did not make. */
    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_the_second_submission_is_refused(string $surface): void
    {
        $this->giveTheCourierAWalletWithWorkInIt();

        $this->deliverThrough($surface);
        $answer = $this->deliverThrough($surface)->getData(true);

        $this->assertSame(
            0,
            (int) ($answer['status'] ?? $answer['success'] ?? 1),
            $surface . ' answered success to a second delivery of one order: ' . json_encode($answer),
        );
    }

    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_the_ledger_row_names_who_put_the_delivery_through(string $surface, string $userType, int $userId): void
    {
        $this->giveTheCourierAWalletWithWorkInIt();

        $this->deliverThrough($surface);

        $row = DB::table('delivery_man_transactions')
            ->where(['delivery_man_id' => self::DELIVERY_MAN_ID, 'transaction_type' => 'deliveryman_charge'])
            ->first();

        $this->assertNotNull($row, $surface . ' credited the courier and filed nothing, so the balance says money arrived and the books do not say why');
        $this->assertSame($userType, $row->user_type, $surface . ' filed the delivery against the wrong sort of user');
        $this->assertSame($userId, (int) $row->user_id, $surface . ' filed the delivery against the wrong user');
        $this->assertNotEmpty($row->transaction_id, 'a ledger row with no reference cannot be matched to anything');
    }

    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_a_courier_with_no_wallet_gets_one_holding_this_delivery(string $surface): void
    {
        $this->assertSame(0, DB::table('deliveryman_wallets')->count(), 'this courier has never been paid');

        $this->deliverThrough($surface);

        $this->assertSame(
            ['earned' => self::CHARGE, 'held' => self::COLLECTED_AT_THE_DOOR, 'rows' => 1, 'filed' => self::CHARGE],
            $this->theCouriersBooks(),
            $surface . ' opened a wallet that does not hold the delivery that opened it',
        );
    }

    /** A card payment leaves nothing at the door: the charge is earned, and the courier is not recorded as holding the buyer's money. */
    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_a_prepaid_delivery_earns_the_charge_and_collects_no_cash(string $surface): void
    {
        $this->giveTheCourierAWalletWithWorkInIt();
        DB::table('orders')->where('id', self::ORDER)->update(['payment_method' => 'digital_payment']);

        $this->deliverThrough($surface);

        $books = $this->theCouriersBooks();
        $this->assertSame(self::EARNED_BEFORE + self::CHARGE, $books['earned'], $surface . ' did not pay the charge on a prepaid order');
        $this->assertSame(self::HELD_BEFORE, $books['held'], $surface . ' recorded a courier as holding cash nobody handed them');
    }

    /**
     * A charge below zero is money taken off a courier, and no screen may do that by delivering a parcel. The five screens that SET the
     * charge refuse a negative figure ({@see \Tests\Feature\Money\ACourierChargeIsNeverNegativeTest}); this is the same question asked of
     * every screen that SPENDS it, because a figure already in the table reaches them whatever the writers do now.
     */
    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_a_delivery_carrying_a_charge_below_zero_takes_nothing_off_the_courier(string $surface): void
    {
        $this->giveTheCourierAWalletWithWorkInIt();
        DB::table('orders')->where('id', self::ORDER)->update(['deliveryman_charge' => -50]);

        $this->deliverThrough($surface);

        $this->assertSame(
            [
                'earned' => self::EARNED_BEFORE,
                'held' => self::HELD_BEFORE + self::COLLECTED_AT_THE_DOOR,
                'rows' => 0,
                'filed' => 0.0,
            ],
            $this->theCouriersBooks(),
            $surface . ' debited the courier for making a delivery, and filed no row saying so',
        );
    }

    /** A delivery with no charge pays nothing, so it files nothing -- but the cash at the door is still the courier's to hand over. */
    #[DataProvider('everySurfaceThatPaysACourier')]
    public function test_a_delivery_that_earns_nothing_files_no_ledger_row(string $surface): void
    {
        $this->giveTheCourierAWalletWithWorkInIt();
        DB::table('orders')->where('id', self::ORDER)->update(['deliveryman_charge' => 0]);

        $this->deliverThrough($surface);

        $this->assertSame(
            [
                'earned' => self::EARNED_BEFORE,
                'held' => self::HELD_BEFORE + self::COLLECTED_AT_THE_DOOR,
                'rows' => 0,
                'filed' => 0.0,
            ],
            $this->theCouriersBooks(),
            $surface . ' filed a row for a delivery that earned nothing',
        );
    }
}
