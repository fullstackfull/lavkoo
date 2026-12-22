<?php

namespace Tests\Feature\Wallet;

use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use Illuminate\Support\Facades\DB;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * A figure the platform stores is already in the unit a wallet balance is kept in, so writing it converts nothing (e:396).
 *
 * `WalletPosting::of()` divides whatever it is handed by the default currency's rate, which is right for a figure in the store's own
 * money and wrong for an order's stored amount: at 3.75 riyals to the dollar, forty stored units arrive as 10.67. `ofAStoredFigure()` is
 * the shape for the second kind. It differs from the checkout's `alreadyInTheStoredUnit()` in one thing, and that thing is asserted here:
 * it does not settle the balance to two places, because the balance may be a dinar's.
 */
class AStoredFigureReachesTheWalletUnconvertedTest extends TestCase
{
    private const CUSTOMER_ID = 1;

    protected function setUp(): void
    {
        parent::setUp();
        WalletTables::reset();
        WalletTables::setSetting('wallet_status', '1');
        WalletTables::setSetting('decimal_point_settings', '2');
        WalletTables::setSetting('currency_model', 'single_currency');
    }

    protected function tearDown(): void
    {
        WalletTables::drop();
        parent::tearDown();
    }

    public function test_a_stored_figure_is_credited_and_debited_as_it_stands_in_a_store_that_sells_in_several_currencies(): void
    {
        $this->useSeveralCurrencies();
        WalletTables::seedCustomer(self::CUSTOMER_ID, 100.0);

        $this->write(WalletPosting::ofAStoredFigure(transactionType: 'order_refund', amount: 40.0));
        $this->assertSame(140.0, WalletTables::walletBalance(self::CUSTOMER_ID));

        $this->write(WalletPosting::ofAStoredFigure(transactionType: 'return_order_amount_by_admin', amount: 10.0));
        $this->assertSame(150.0, WalletTables::walletBalance(self::CUSTOMER_ID));

        $this->write(WalletPosting::ofAStoredFigure(transactionType: 'due_payment_for_order', amount: 60.0));
        $this->assertSame(90.0, WalletTables::walletBalance(self::CUSTOMER_ID));
        $this->assertSame(60.0, (float) DB::table('wallet_transactions')->orderByDesc('id')->value('debit'), 'the row says the figure the order owed');
    }

    /** The shape every other writer uses, beside it, so the difference between the two is on the page and not only in the comment. */
    public function test_the_converting_shape_divides_the_same_figure_by_the_rate(): void
    {
        $this->useSeveralCurrencies();
        WalletTables::seedCustomer(self::CUSTOMER_ID, 100.0);

        $this->write(WalletPosting::of(transactionType: 'order_refund', amount: 40.0));

        $this->assertEqualsWithDelta(100.0 + 40.0 / 3.75, WalletTables::walletBalance(self::CUSTOMER_ID), 0.0000001);
    }

    public function test_in_a_store_with_one_currency_the_two_shapes_are_one_figure(): void
    {
        foreach ([0.01, 10.01, 33.3355, 1500.0] as $amount) {
            $stored = WalletPosting::ofAStoredFigure(transactionType: 'order_refund', amount: $amount);
            $converted = WalletPosting::of(transactionType: 'order_refund', amount: $amount);

            $this->assertSame($converted->credit, $stored->credit);
            $this->assertSame($converted->debit, $stored->debit);
            $this->assertSame($converted->settlesBalancesToTwoPlaces, $stored->settlesBalancesToTwoPlaces);
        }
    }

    /** A balance of 10.005 dinars keeps its five fils through a credit, where the checkout's shape would round them away. */
    public function test_the_balance_keeps_the_precision_it_had(): void
    {
        WalletTables::seedCustomer(self::CUSTOMER_ID, 10.005);

        $this->write(WalletPosting::ofAStoredFigure(transactionType: 'order_refund', amount: 1.0));
        $this->assertEqualsWithDelta(11.005, WalletTables::walletBalance(self::CUSTOMER_ID), 0.0000001);

        $this->write(WalletPosting::alreadyInTheStoredUnit(transactionType: 'order_refund', amount: 1.0));
        $this->assertSame(round(11.005, 2) + 1.0, WalletTables::walletBalance(self::CUSTOMER_ID), 'the checkout settles both balances to the cent');
    }

    private function write(WalletPosting $posting): void
    {
        $this->assertNotFalse(CustomerWalletWriter::write(customerId: self::CUSTOMER_ID, posting: $posting));
    }

    private function useSeveralCurrencies(): void
    {
        $default = WalletTables::addCurrency(code: 'SAR', exchangeRate: 3.75);
        WalletTables::addCurrency(code: 'USD', exchangeRate: 1.0);
        WalletTables::setSetting('currency_model', 'multi_currency');
        WalletTables::setSetting('system_default_currency', (string) $default);
    }
}
