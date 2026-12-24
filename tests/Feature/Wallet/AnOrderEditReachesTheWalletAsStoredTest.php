<?php

namespace Tests\Feature\Wallet;

use App\Http\Controllers\Vendor\Order\OrderController as VendorOrderController;
use App\Models\Admin;
use App\Models\Seller;
use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Customer\WalletMinorUnit;
use App\Services\CustomerWalletService;
use App\Services\OrderEditReturnAmountService;
use App\Services\Refund\RefundClaims;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\KeepsTranslateOffLanguageFiles;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\OrderDuePayingHost;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * The two movements of an edited order (e:396), through the screens and the payment that make them.
 *
 * An edit that makes an order cheaper leaves the platform owing the customer, and one that makes it dearer leaves the customer owing. Both
 * figures are kept in dollars, as the wallet is, and both were handed to the writer that divides by the store's rate. In a store selling in
 * riyals a return of 40 reached the wallet as 10.67 while the books gave up 40, and a due of 60 took 16 out of it while they booked 60. In
 * a store of one currency the rate is one, which is why nobody there has seen it, and why the reading that ships moves nothing there.
 *
 * Both sides are asserted in every case: the customer's balance and the ledger row on one, the order and the platform's books on the other.
 */
class AnOrderEditReachesTheWalletAsStoredTest extends TestCase
{
    use KeepsTranslateOffLanguageFiles;

    private const RIYALS_PER_DOLLAR = 3.75;

    /** A dinar is worth more than a dollar, so there the division makes a figure larger. */
    private const DINARS_PER_DOLLAR = 0.307;

    private const OPENING_BALANCE = 100.0;

    private const SHOP = 1;

    private const SHOP_EARNING = 5000.0;

    /** What {@see RefundFlows::seedSettingsAndCustomer()} leaves pending with the platform. */
    private const PLATFORM_PENDING = 1000.0;

    protected function setUp(): void
    {
        parent::setUp();

        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        DB::table('users')->where('id', RefundFlows::CUSTOMER_ID)->update(['wallet_balance' => self::OPENING_BALANCE]);
        DB::table('seller_wallets')->insert([
            'seller_id' => self::SHOP, 'total_earning' => self::SHOP_EARNING, 'created_at' => now(), 'updated_at' => now(),
        ]);
        WalletTables::setSetting('decimal_point_settings', '2');
        // The handlers compare the posted amount with the stored one as the driver returns it, which on MySQL is text.
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $this->keepTranslateOffLanguageFiles();
    }

    protected function tearDown(): void
    {
        $this->assertLanguageFilesUntouched();
        RefundFlows::dropTables();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, bool}> each value of the setting, and whether an order edit goes in as stored under it */
    private static function readings(): iterable
    {
        yield 'as each path does today' => [HowAStoredFigureReachesTheWallet::AS_EACH_PATH_DOES_TODAY, false];
        yield 'a value nobody declared' => ['order_edits_as_stord', false];
        yield 'the order edits as stored' => [HowAStoredFigureReachesTheWallet::ORDER_EDITS_AS_STORED, true];
        yield 'every path as stored' => [HowAStoredFigureReachesTheWallet::EVERY_PATH_AS_STORED, true];
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function everyReadingOnEachPanel(): iterable
    {
        foreach (['admin', 'vendor'] as $panel) {
            foreach (self::readings() as $name => [$reading, $asStored]) {
                yield "{$panel} panel, {$name}" => [$panel, $reading, $asStored];
            }
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function everyReading(): iterable
    {
        yield from self::readings();
    }

    // ---------------------------------------------------------------- the platform owes the customer

    #[DataProvider('everyReadingOnEachPanel')]
    public function test_in_a_store_selling_in_riyals_a_return_credits_what_the_books_give_up(string $panel, string $reading, bool $asStored): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        WalletTables::sellIn(code: 'SAR', perDollar: self::RIYALS_PER_DOLLAR);

        $this->returnToTheWallet(panel: $panel, amount: 40.0);

        $this->assertTheReturnMoved(credited: $asStored ? 40.0 : 40.0 / self::RIYALS_PER_DOLLAR, givenUp: 40.0);
    }

    /** An amount finer than the two decimals shown, because a floor on the way would show here and nowhere else. */
    #[DataProvider('everyReadingOnEachPanel')]
    public function test_in_a_store_of_one_currency_a_return_is_the_same_to_the_digit_under_every_reading(string $panel, string $reading): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);

        $this->returnToTheWallet(panel: $panel, amount: 33.3355);

        $this->assertTheReturnMoved(credited: 33.3355, givenUp: 33.3355);
    }

    /** The customer is paid in coins that exist, and the books give up what was owed; the switch that says so ships off. */
    #[DataProvider('everyReadingOnEachPanel')]
    public function test_a_return_is_counted_in_the_smallest_coin_where_that_switch_is_on(string $panel, string $reading, bool $asStored): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading, WalletMinorUnit::CREDITS_SWITCH => true]);
        WalletTables::sellIn(code: 'SAR', perDollar: self::RIYALS_PER_DOLLAR);

        $this->returnToTheWallet(panel: $panel, amount: 33.3355);

        $this->assertTheReturnMoved(credited: $asStored ? 33.34 : 8.89, givenUp: 33.3355);
    }

    /** @return array<string, array{string}> */
    public static function bothPanels(): array
    {
        return ['admin panel' => ['admin'], 'vendor panel' => ['vendor']];
    }

    /**
     * The amount is claimed before the wallet is asked, inside the transaction, so a screen that answers from the middle of it has to close
     * it first. The admin's did not where the wallet is switched off: the claim was neither kept nor given back, the order's row stayed
     * locked, and whatever the request wrote after it was lost with it.
     */
    #[DataProvider('bothPanels')]
    public function test_a_return_to_a_wallet_that_is_switched_off_moves_nothing_and_leaves_no_transaction_open(string $panel): void
    {
        WalletTables::setSetting('wallet_status', '0');
        $openBefore = DB::transactionLevel();

        $this->returnToTheWallet(panel: $panel, amount: 40.0);

        $this->assertSame($openBefore, DB::transactionLevel(), 'no transaction is left open');
        $this->assertSame(40.0, $this->ofTheOrder('edit_return_amount'), 'the amount is still owed');
        $this->assertSame(RefundFlows::ORDER_AMOUNT, $this->ofTheOrder('order_amount'));
        $this->assertSame([self::PLATFORM_PENDING, self::SHOP_EARNING], [$this->platformPending(), $this->shopEarning()]);
        $this->assertSame(self::OPENING_BALANCE, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
        $this->assertSame(0, DB::table('wallet_transactions')->count());
        $this->assertSame('pending', DB::table('order_edit_histories')->value('order_return_payment_status'));
    }

    // ---------------------------------------------------------------- the customer owes the platform

    #[DataProvider('everyReading')]
    public function test_in_a_store_selling_in_riyals_a_due_debits_what_the_books_take(string $reading, bool $asStored): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        WalletTables::sellIn(code: 'SAR', perDollar: self::RIYALS_PER_DOLLAR);

        $answer = $this->payTheDue(60.0);

        $this->assertTrue($answer['status']);
        $this->assertTheDueMoved(debited: $asStored ? 60.0 : 16.0, booked: 60.0);
    }

    #[DataProvider('everyReading')]
    public function test_in_a_store_of_one_currency_a_due_is_the_same_to_the_digit_under_every_reading(string $reading): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);

        $answer = $this->payTheDue(33.3355);

        $this->assertTrue($answer['status']);
        $this->assertTheDueMoved(debited: 33.3355, booked: 33.3355);
    }

    /** A debit is what an order owes and is never rounded, so the switch that counts a credit in coins says nothing about it. */
    #[DataProvider('everyReading')]
    public function test_a_due_is_not_rounded_where_a_credit_would_be(string $reading, bool $asStored): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading, WalletMinorUnit::CREDITS_SWITCH => true]);
        WalletTables::sellIn(code: 'SAR', perDollar: self::RIYALS_PER_DOLLAR);

        $this->payTheDue(33.3355);

        $this->assertTheDueMoved(debited: $asStored ? 33.3355 : 33.3355 / self::RIYALS_PER_DOLLAR, booked: 33.3355);
    }

    /**
     * The other direction of the same division. The wallet holds the due and the screen says so, and the writer went on to ask it for three
     * times as much and refused.
     */
    #[DataProvider('everyReading')]
    public function test_in_a_store_selling_in_dinars_a_due_the_wallet_holds_is_paid(string $reading, bool $asStored): void
    {
        config([HowAStoredFigureReachesTheWallet::SETTING => $reading]);
        WalletTables::sellIn(code: 'KWD', perDollar: self::DINARS_PER_DOLLAR);

        $answer = $this->payTheDue(60.0);

        $this->assertSame($asStored, $answer['status']);
        if ($asStored) {
            $this->assertTheDueMoved(debited: 60.0, booked: 60.0);

            return;
        }
        $this->assertSame(self::OPENING_BALANCE, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
        $this->assertSame(0, DB::table('wallet_transactions')->count());
        $this->assertSame(60.0, $this->ofTheOrder('edit_due_amount'), 'and the customer still owes it');
        $this->assertSame(self::PLATFORM_PENDING, $this->platformPending());
    }

    // ---------------------------------------------------------------- the two movements

    private function returnToTheWallet(string $panel, float $amount): void
    {
        $sellerIs = $panel === 'admin' ? 'admin' : 'seller';
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', editReturnAmount: $amount, sellerId: self::SHOP, sellerIs: $sellerIs);
        RefundFlows::holdItsMoney();

        if ($panel === 'admin') {
            $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'name' => 'Head office']), 'admin');
            RefundFlows::returnAmountToWallet(amount: RefundFlows::storedReturnAmount());

            return;
        }

        $this->actingAs((new Seller())->forceFill(['id' => self::SHOP, 'f_name' => 'Shop']), 'seller');
        app(VendorOrderController::class)->orderReturnAmountToCustomer(
            Request::create('/vendor/orders/return-amount', 'POST', [
                'order_id' => RefundFlows::ORDER_ID,
                'amount' => RefundFlows::storedReturnAmount(),
                'order_return_payment_method' => 'wallet',
                'order_return_payment_note' => 'returned by the shop',
            ]),
            app(CustomerWalletService::class),
            app(OrderEditReturnAmountService::class),
            app(RefundClaims::class),
        );
    }

    /** @return array{status: bool, message: string} */
    private function payTheDue(float $amount): array
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', sellerId: self::SHOP);
        RefundFlows::holdItsMoney();
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['edit_due_amount' => $amount, 'payment_status' => 'unpaid']);
        DB::table('order_edit_histories')->insert([
            'order_id' => RefundFlows::ORDER_ID, 'order_due_amount' => $amount, 'order_due_payment_status' => 'unpaid',
        ]);

        return app(OrderDuePayingHost::class)->payFromWallet(RefundFlows::ORDER_ID, RefundFlows::CUSTOMER_ID);
    }

    // ---------------------------------------------------------------- both sides

    private function assertTheReturnMoved(float $credited, float $givenUp): void
    {
        $this->assertTheWalletMoved(type: 'return_order_amount_by_admin', reference: 'add_wallet_amount', credited: $credited, debited: 0.0);

        $this->assertSame(0.0, $this->ofTheOrder('edit_return_amount'), 'the order owes nothing more');
        $this->assertEqualsWithDelta(RefundFlows::ORDER_AMOUNT - $givenUp, $this->ofTheOrder('order_amount'), 0.000000001);
        $this->assertEqualsWithDelta(self::PLATFORM_PENDING - $givenUp, $this->platformPending(), 0.000000001, 'the platform holds that much less of the order');
        $this->assertSame(self::SHOP_EARNING, $this->shopEarning(), 'and the shop, which was never given it, pays nothing');
    }

    private function assertTheDueMoved(float $debited, float $booked): void
    {
        $this->assertTheWalletMoved(type: 'due_payment_for_order', reference: 'reduce_wallet_amount', credited: 0.0, debited: $debited);

        $this->assertSame(0.0, $this->ofTheOrder('edit_due_amount'), 'the customer owes nothing more');
        $this->assertEqualsWithDelta(RefundFlows::ORDER_AMOUNT + $booked, $this->ofTheOrder('order_amount'), 0.000000001);
        $this->assertEqualsWithDelta(self::PLATFORM_PENDING + $booked, $this->platformPending(), 0.000000001);
        $this->assertSame('paid', DB::table('order_edit_histories')->value('order_due_payment_status'));
    }

    private function assertTheWalletMoved(string $type, string $reference, float $credited, float $debited): void
    {
        $row = DB::table('wallet_transactions')->sole();
        $held = self::OPENING_BALANCE + $credited - $debited;

        $this->assertSame([$type, $reference], [$row->transaction_type, $row->reference]);
        $this->assertEqualsWithDelta($credited, (float) $row->credit, 0.000000001, 'what the ledger row credits');
        $this->assertEqualsWithDelta($debited, (float) $row->debit, 0.000000001, 'what the ledger row debits');
        $this->assertSame(0.0, (float) $row->admin_bonus);
        $this->assertEqualsWithDelta($held, (float) $row->balance, 0.000000001, 'what the ledger row says the wallet holds');
        $this->assertEqualsWithDelta($held, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 0.000000001, 'and what it holds');
    }

    private function ofTheOrder(string $column): float
    {
        return (float) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value($column);
    }

    private function platformPending(): float
    {
        return (float) DB::table('admin_wallets')->where('admin_id', 1)->value('pending_amount');
    }

    private function shopEarning(): float
    {
        return (float) DB::table('seller_wallets')->where('seller_id', self::SHOP)->value('total_earning');
    }
}
