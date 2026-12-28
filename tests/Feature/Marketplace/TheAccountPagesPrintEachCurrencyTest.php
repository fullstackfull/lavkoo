<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Admin\Marketplace\PayoutController as AdminPayoutController;
use App\Http\Controllers\Admin\Marketplace\SettlementController;
use App\Http\Controllers\Seller\HomeController;
use App\Http\Controllers\Seller\OrderController;
use App\Http\Controllers\Vendor\Marketplace\PayoutController;
use App\Http\Controllers\Vendor\Marketplace\SellerCenterController;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Models\Seller;
use App\Models\SellerStaff;
use App\Models\VendorLedgerEntry;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Contracts\View\View as Page;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\SellsInSeveralCurrencies;
use Tests\TestCase;

/**
 * The pages that print a seller's account and orders: the payouts of both panels, the ledger the platform reads, the seller's overview, the home and the
 * order pages of the Seller Center (d:146).
 *
 * Each printed the account as one amount of the store's own money, cut to its decimals: 6.178 dinars read "6.18SR", and riyals and dinars were added on the
 * way. An account of dinars is printed in dinars to the fils, an account of two currencies says each beside the other, and a page of riyals is what it was.
 *
 * The real controllers and the real pages, inside the test's own stand-in for the shell of each panel.
 */
class TheAccountPagesPrintEachCurrencyTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use GrantsSellerMarkets;
    use SellsInSeveralCurrencies;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildASellerSellingInAnyCurrency();
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->giveOrdersTheColumnsItsWritersWrite();
        Schema::table('sellers', static fn (Blueprint $table) => $table->decimal('sales_commission_percentage', 40, 20)->nullable());
        foreach (['vendor_ledger_entries', 'order_item_commissions'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->createSellerLedgerTables();
        $this->createThePayoutRequestsTable();
        DB::table('currencies')->insert(['code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->insert(['type' => 'decimal_point_settings', 'value' => '2']);
        Cache::flush();

        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $seller = Seller::findOrFail(self::SELLER);
        $this->actingAs($seller, 'seller');
        request()->attributes->set(SellerApiAuthMiddleware::PRINCIPAL, SellerPrincipal::owner($seller));
    }

    protected function tearDown(): void
    {
        foreach (['vendor_ledger_entries', 'order_item_commissions', 'vendor_payout_requests'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheMarketGrantTable();
        $this->tearDownTheSellerSellingInAnyCurrency();

        parent::tearDown();
    }

    public function test_an_account_of_dinars_is_printed_in_dinars_to_the_fils(): void
    {
        $this->earnAndAskForAPayout(currency: 'KWD', cleared: 12.22, commission: 0.917, pending: 7.005, asked: 5.125, paidAs: ['BHD', 6.278, 1.225]);

        $this->assertPageSays(
            ['Waiting for the return period to end 7.005KD', 'Past its return period 11.303KD', 'Reserved for payouts 5.125KD', 'You can ask for 6.178KD', '5.125KD Paid as: 6.278 BHD'],
            $this->payoutsOfTheVendorPanel(),
        );
        $this->assertPageSays(['5.125KD 6.278 BHD Exchange rate: 1.225'], $this->payoutsOfTheAdminPanel());
        $this->assertPageSays(
            [
                'Pending 7.005KD', 'Available 11.303KD', 'Reserved -5.125KD', 'Total balance 13.183KD',
                'Order line #1 #1 12:00 Available Credit 12.220KD Balance after 12.220KD',
                'Order line #1 #2 12:00 Available Debit 0.917KD Balance after 11.303KD',
                'Order line #2 #3 12:00 Pending Credit 7.005KD Balance after 18.308KD',
            ],
            $this->ledgerOfTheAdminPanel(),
        );
        $this->assertPageSays(['6.178KD Withdrawable', 'Pending 7.005KD'], $this->overviewOfTheVendorPanel());
        $this->assertPageSays(
            ['6.178KD Withdrawable now Past its return period 11.303KD', 'Waiting for the return period to end 7.005KD', 'Reserved for payouts 5.125KD'],
            $this->homeOfTheSellerCenter(),
        );
    }

    public function test_an_account_of_riyals_is_printed_as_it_was(): void
    {
        $this->earnAndAskForAPayout(currency: 'SAR', cleared: 98.4, commission: 7.38, pending: 1200.55, asked: 41.01, paidAs: ['USD', 10.9361, 0.266667]);

        $this->assertPageSays(
            ['Waiting for the return period to end 1,200.55SR', 'Past its return period 91.02SR', 'Reserved for payouts 41.01SR', 'You can ask for 50.01SR', '41.01SR Paid as: 10.94 USD'],
            $this->payoutsOfTheVendorPanel(),
        );
        $this->assertPageSays(['41.01SR 10.94 USD Exchange rate: 0.266667'], $this->payoutsOfTheAdminPanel());
        $this->assertPageSays(
            [
                'Pending 1,200.55SR', 'Available 91.02SR', 'Reserved -41.01SR', 'Total balance 1,250.56SR',
                'Order line #1 #1 12:00 Available Credit 98.40SR Balance after 98.40SR',
                'Order line #1 #2 12:00 Available Debit 7.38SR Balance after 91.02SR',
                'Order line #2 #3 12:00 Pending Credit 1,200.55SR Balance after 1,291.57SR',
            ],
            $this->ledgerOfTheAdminPanel(),
        );
        $this->assertPageSays(['50.01SR Withdrawable', 'Pending 1,200.55SR'], $this->overviewOfTheVendorPanel());
        $this->assertPageSays(
            ['50.01SR Withdrawable now Past its return period 91.02SR', 'Waiting for the return period to end 1,200.55SR', 'Reserved for payouts 41.01SR'],
            $this->homeOfTheSellerCenter(),
        );
    }

    public function test_an_account_with_nothing_on_it_is_a_zero_of_the_stores_own_money(): void
    {
        $this->assertPageSays(['Past its return period 0.00SR', 'You can ask for 0.00SR'], $this->payoutsOfTheVendorPanel());
        $this->assertPageSays(['Total balance 0.00SR'], $this->ledgerOfTheAdminPanel());
        $this->assertPageSays(['Finance No earnings yet'], $this->overviewOfTheVendorPanel());
        $this->assertPageSays(['0.00SR Withdrawable now', 'Paid out 0.00SR'], $this->homeOfTheSellerCenter());
    }

    /** Neither page may print the sum, and the running balance beside an entry is that of the entry's own currency. */
    public function test_an_account_of_two_currencies_says_each_and_adds_neither(): void
    {
        $this->earn(currency: 'SAR', orderLine: 1, cleared: 98.4, commission: 7.38);
        $this->earn(currency: 'KWD', orderLine: 2, cleared: 12.22, commission: 0.917);

        $payouts = $this->payoutsOfTheVendorPanel();
        $ledger = $this->ledgerOfTheAdminPanel();
        $overview = $this->overviewOfTheVendorPanel();
        $home = $this->homeOfTheSellerCenter();

        $this->assertPageSays(['You can ask for 11.303KD Past its return period 11.303KD', 'You can ask for 91.02SR Past its return period 91.02SR', 'Your balance is in more than one currency'], $payouts);
        $this->assertPageSays(
            [
                'Total balance 11.303KD', 'Total balance 91.02SR',
                'Order line #1 #2 12:00 Available Debit 7.38SR Balance after 91.02SR',
                'Order line #2 #3 12:00 Available Credit 12.220KD Balance after 12.220KD',
                'Order line #2 #4 12:00 Available Debit 0.917KD Balance after 11.303KD',
            ],
            $ledger,
        );
        $this->assertPageSays(['11.303KD Withdrawable 91.02SR Withdrawable'], $overview);
        $this->assertPageSays(['(KWD) 11.303KD Withdrawable now', '(SAR) 91.02SR Withdrawable now'], $home);
        foreach ([$payouts, $ledger, $overview, $home] as $page) {
            $this->assertStringNotContainsString('102.32', $page, 'riyals and dinars added together');
        }
    }

    /**
     * The ledger once labelled its entries with the money the customer was browsing in. The commission of such a sale names the store's own, so it is riyals on
     * every page, and the seller is asked how many of them to send, as before. Only the overview differs: refused a figure over two labels, it printed a zero.
     */
    public function test_riyals_under_an_old_label_are_printed_with_the_other_riyals(): void
    {
        $this->earn(currency: 'SAR', orderLine: 1, cleared: 98.4, commission: 7.38);
        $this->earn(currency: 'SAR', orderLine: 2, cleared: 100.55, commission: 7.5413);
        DB::table('vendor_ledger_entries')->where('reference_id', 2)->update(['currency' => 'KWD']);

        $this->assertPageSays(['Past its return period 184.03SR', 'You can ask for 184.03SR'], $this->payoutsOfTheVendorPanel());
        $this->assertMatchesRegularExpression(
            '/step="0\.01" min="0\.01" max="184\.0287"[^>]*id="amount" name="amount"[^>]*\s+required>/',
            $this->theVendorsPayoutForm(),
        );
        $this->assertPageSays(
            [
                'Total balance 184.03SR',
                'Order line #2 #3 12:00 Available Credit 100.55SR Balance after 191.57SR',
                'Order line #2 #4 12:00 Available Debit 7.54SR Balance after 184.03SR',
            ],
            $this->ledgerOfTheAdminPanel(),
        );
        $this->assertPageSays(['184.03SR Withdrawable'], $this->overviewOfTheVendorPanel());
        $this->assertPageSays(['184.03SR Withdrawable now'], $this->homeOfTheSellerCenter());
    }

    /** What the form lets a seller type is a coin of their own account, and an account of two currencies is asked for nothing it cannot name. */
    public function test_the_payout_form_takes_the_coins_of_the_account(): void
    {
        $this->earn(currency: 'KWD', orderLine: 1, cleared: 12.22, commission: 0.917);
        $this->assertMatchesRegularExpression('/step="0\.001" min="0\.01" max="11\.303"[^>]*id="amount" name="amount"[^>]*\s+required>/', $this->theVendorsPayoutForm());

        $this->earn(currency: 'SAR', orderLine: 2, cleared: 98.4, commission: 7.38);
        $this->assertStringNotContainsString('name="amount"', $this->theVendorsPayoutForm());

        DB::table('vendor_ledger_entries')->where('currency', 'KWD')->delete();
        $this->assertMatchesRegularExpression('/step="0\.01" min="0\.01" max="91\.02"[^>]*id="amount" name="amount"[^>]*\s+required>/', $this->theVendorsPayoutForm());
    }

    /** While the balances are told apart the form is open to an account of two, and asks which of them pays (E-17.2). */
    public function test_with_the_balances_told_apart_the_payout_form_asks_which_of_them_pays(): void
    {
        $this->earn(currency: 'KWD', orderLine: 1, cleared: 12.22, commission: 0.917);
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);
        $this->assertStringNotContainsString('name="account"', $this->theVendorsPayoutForm(), 'one balance is no question');

        $this->earn(currency: 'SAR', orderLine: 2, cleared: 98.4, commission: 7.38);
        $form = $this->theVendorsPayoutForm();

        $this->assertMatchesRegularExpression('/<option value="KWD"[^>]*>\s*11\.303KD\s*<\/option>\s*<option value="SAR"[^>]*>\s*91\.02SR\s*<\/option>/', $form);
        $this->assertMatchesRegularExpression('/id="amount" name="amount"[^>]*\s+required>/', $form);
    }

    /** A payout asked for and refused before payouts were written in the money of their account: two entries in riyals, which come to nothing. */
    public function test_a_payout_of_before_does_not_close_the_form_of_a_shop_that_sells_in_dinars(): void
    {
        $this->earn(currency: 'KWD', orderLine: 1, cleared: 12.22, commission: 0.917);
        $this->enter(VendorLedgerEntry::TYPE_PAYOUT, VendorLedgerEntry::STATUS_RESERVED, 'SAR', debit: 5, reference: ['payout_reserve', 1]);
        $this->enter(VendorLedgerEntry::TYPE_MANUAL_ADJUSTMENT, VendorLedgerEntry::STATUS_AVAILABLE, 'SAR', credit: 5, reference: ['payout_release', 1]);

        $this->assertMatchesRegularExpression('/step="0\.001" min="0\.01" max="11\.303"[^>]*id="amount" name="amount"[^>]*\s+required>/', $this->theVendorsPayoutForm());
        $this->assertPageSays(
            [
                'Total balance 11.303KD',
                'Payout request #1 #3 12:00 Reserved Debit 5.000KD Balance after 6.303KD',
                'Payout request #1 #4 12:00 Available Credit 5.000KD Balance after 11.303KD',
            ],
            $this->ledgerOfTheAdminPanel(),
        );
        $this->assertPageSays(['11.303KD Withdrawable'], $this->overviewOfTheVendorPanel());
    }

    /** With the figures told which money they are in (E-18), the home prints a week of dinars to the fils, and a week of riyals to the halala. */
    public function test_the_home_prints_a_week_of_dinars_to_the_fils(): void
    {
        $this->turnTheCurrencyNamingOn();
        $this->insertSellerProduct(id: 501, sellerId: self::SELLER, market: 'KW', stock: 3, unitPrice: 12.831);
        $this->insertSellerProduct(id: 502, sellerId: self::SELLER, market: 'SA', stock: 3, unitPrice: 1150.75);

        $this->aDeliveredSale(orderId: 1, amount: 12.831, currency: 'KWD', on: now()->subDay());
        $this->assertPageSays(['What was sold 12.831 KWD', 'Avg order value 12.831 KWD', 'Sold: 1 Product 501 12.831 KWD In stock: 3'], $this->homeOfTheSellerCenter());

        $this->aDeliveredSale(orderId: 2, amount: 1150.75, currency: 'SAR', on: now()->subDay());
        $this->assertPageSays(['What was sold SAR KWD 1,150.75 SAR 12.831 KWD', 'Totals of different currencies are not added'], $this->homeOfTheSellerCenter());

        DB::table('orders')->where('id', 1)->update(['order_status' => 'canceled']);
        DB::table('order_details')->where('order_id', 1)->delete();
        $this->assertPageSays(['What was sold 1,150.75 SAR', 'Sold: 1 Product 502 1,150.75 SAR In stock: 3'], $this->homeOfTheSellerCenter());
    }

    public function test_the_order_pages_print_a_dinar_order_to_the_fils_and_a_riyal_order_to_the_halala(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 12.831, currency: 'KWD', on: now()->subDay());
        $this->aDeliveredSale(orderId: 2, amount: 1150.75, currency: 'SAR', on: now()->subDay());
        $this->aDeliveredSale(orderId: 3, amount: 99.5, currency: null, on: now()->subDay());

        $orders = $this->textOf(app(OrderController::class)->index(request()));

        $this->assertPageSays(['3 14 Mar, 12:00 PM × 1 Customer One Paid Cash on delivery 99.50SR', '2 14 Mar, 12:00 PM × 1 Customer One Paid Cash on delivery 1,150.75SR', '1 14 Mar, 12:00 PM × 1 Customer One Paid Cash on delivery 12.831KD'], $orders);
        $this->assertPageSays(
            ['Product 1 1 × 12.831KD 12.831KD', 'Total 12.831KD'],
            $this->textOf(app(OrderController::class)->show(request(), 1)),
        );
        $this->assertPageSays(
            ['Product 2 1 × 1,150.75SR 1,150.75SR', 'Total 1,150.75SR'],
            $this->textOf(app(OrderController::class)->show(request(), 2)),
        );
    }

    /** They are given no breakdown to read a currency from, and the total of a riyal order was labelled "SYP" for them. */
    public function test_staff_who_may_not_see_the_finances_read_an_orders_own_currency(): void
    {
        $this->aDeliveredSale(orderId: 1, amount: 12.831, currency: 'KWD', on: now()->subDay());
        $this->aDeliveredSale(orderId: 2, amount: 1150.75, currency: 'SAR', on: now()->subDay());
        $packer = SellerPrincipal::staff(seller: Seller::findOrFail(self::SELLER), staff: new SellerStaff(), permissions: ['orders.view']);
        request()->attributes->set(SellerApiAuthMiddleware::PRINCIPAL, $packer);

        $this->assertPageSays(['Total 12.831KD'], $this->textOf(app(OrderController::class)->show(request(), 1)));
        $this->assertPageSays(['Total 1,150.75SR'], $this->textOf(app(OrderController::class)->show(request(), 2)));
    }

    /**
     * One sale past the days a return may take, one still inside them, and a payout asked for in another currency.
     *
     * @param array{string, float, float} $paidAs the currency the seller is paid in, the amount and the rate
     */
    private function earnAndAskForAPayout(string $currency, float $cleared, float $commission, float $pending, float $asked, array $paidAs): void
    {
        $this->earn(currency: $currency, orderLine: 1, cleared: $cleared, commission: $commission);
        $this->enter(VendorLedgerEntry::TYPE_ORDER_EARNING, VendorLedgerEntry::STATUS_PENDING, $currency, credit: $pending, reference: ['order_details', 2]);
        $this->enter(VendorLedgerEntry::TYPE_PAYOUT, VendorLedgerEntry::STATUS_RESERVED, $currency, debit: $asked, reference: ['payout_reserve', 1]);

        DB::table('vendor_payout_requests')->insert([
            'reference' => 'PO-1', 'seller_id' => self::SELLER, 'seller_is' => 'seller', 'amount' => $asked, 'currency' => $currency, 'status' => 'requested',
            'payout_currency' => $paidAs[0], 'payout_amount' => $paidAs[1], 'exchange_rate' => $paidAs[2], 'method' => 'bank_transfer',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** One sale as the checkout leaves it, past the days a return may take: the record of its commission, its earning and the charge. */
    private function earn(string $currency, int $orderLine, float $cleared, float $commission): void
    {
        $line = ['order_details', $orderLine];
        $this->recordTheCommissionOf(self::SELLER, $orderLine, $orderLine, currency: $currency, sale: $cleared, commission: $commission);
        $this->enter(VendorLedgerEntry::TYPE_ORDER_EARNING, VendorLedgerEntry::STATUS_AVAILABLE, $currency, credit: $cleared, reference: $line);
        $this->enter(VendorLedgerEntry::TYPE_COMMISSION_CHARGE, VendorLedgerEntry::STATUS_AVAILABLE, $currency, debit: $commission, reference: $line);
    }

    /** @param array{string, int} $reference */
    private function enter(string $type, string $status, string $currency, array $reference, float $credit = 0, float $debit = 0): void
    {
        app(VendorLedger::class)->record(
            sellerId: self::SELLER,
            entryType: $type,
            credit: $credit,
            debit: $debit,
            status: $status,
            referenceType: $reference[0],
            referenceId: $reference[1],
            currency: $currency,
        );
    }

    private function payoutsOfTheVendorPanel(): string
    {
        return $this->textOf(app(PayoutController::class)->index(request()));
    }

    private function theVendorsPayoutForm(): string
    {
        return app(PayoutController::class)->index(request())->render();
    }

    private function payoutsOfTheAdminPanel(): string
    {
        return $this->textOf(app(AdminPayoutController::class)->index(request()));
    }

    private function ledgerOfTheAdminPanel(): string
    {
        return $this->textOf(app(SettlementController::class)->ledger(request(), self::SELLER));
    }

    private function overviewOfTheVendorPanel(): string
    {
        return $this->textOf(app(SellerCenterController::class)->index(request()));
    }

    private function homeOfTheSellerCenter(): string
    {
        return $this->textOf(app(HomeController::class)(request()));
    }

    /** What a reader sees of a page, in one line. */
    private function textOf(Page $page): string
    {
        $markup = preg_replace('#<(script|style|svg)\b.*?</\1>#s', ' ', $page->render());

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $markup)))));
    }

    /** @param list<string> $pieces a label with the figure beside it, or a row of a table */
    private function assertPageSays(array $pieces, string $text): void
    {
        foreach ($pieces as $piece) {
            $this->assertStringContainsString($piece, $text);
        }
    }
}
