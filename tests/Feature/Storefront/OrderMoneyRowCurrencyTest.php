<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsTheCommissionLedger;
use Tests\Support\Wallet\WalletTables;

/**
 * What the money rows of an order are counted in (D1-06): every order line, every payment transaction of the order and both refund rows record
 * the currency of their own amount, copied from the order's own record and never asked of the settings of the day they are read.
 *
 * Every figure here is read back out of the database after a real route put it there: a cash-on-delivery checkout of the customer API, the
 * customer app's refund route, the panel's refund approval and the panel's delivery. Nothing in this test writes a currency anywhere, so a
 * writer that records nothing shows as a NULL and a writer that copies the wrong thing shows as the wrong code.
 *
 * A Kuwaiti order is the measurement because its amounts are held in dinars while the platform's own default is the riyal: a row that took its
 * currency from the settings instead of the order would say SAR over an amount of thirty dinars.
 */
class OrderMoneyRowCurrencyTest extends ApiAddressTestCase
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsTheCommissionLedger;

    private const KUWAITI_PRODUCT = 3;

    private const SECOND_KUWAITI_PRODUCT = 7;

    private const SAUDI_PRODUCT = 1;

    /** Thirty dinars, charged, stored as thirty. The platform's own default currency, which no money row of this order may name. */
    private const SOLD_IN = 'KWD';

    private const PLATFORM_DEFAULT = 'SAR';

    /**
     * The four tables the migration this class runs gives their columns to. The four that were given theirs later (d:144) are followed from the
     * checkout to the settlement by {@see \Tests\Feature\Money\EveryRowOfAnOrdersMoneyNamesTheCurrencyItWasSoldInTest}.
     */
    private const TABLES = ['order_details', 'order_transactions', 'refund_requests', 'refund_transactions'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildOrderCurrencySurfaceWorld();
        $this->createRefundWorld();
        // A refund that is paid asks the wallet's ledger first whether cancelling its order has paid the customer back.
        WalletTables::createLedger();
        $this->runOrderMoneyRowCurrencyMigration();
    }

    public function test_the_line_of_a_kuwaiti_order_records_the_dinars_it_was_sold_in(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $line = DB::table('order_details')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $line->currency_code, 'the saved line names the currency its price is counted in');
        $this->assertSame(1.0, (float) $line->currency_rate, 'at the rate that turns its stored price into that currency');
        $this->assertSame(30.0, (float) $line->price, 'and the price is the thirty dinars that were charged, unchanged');
    }

    public function test_the_payment_transaction_of_a_delivered_kuwaiti_order_records_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $this->deliverTheOrder($order);

        $transaction = DB::table('order_transactions')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $transaction->currency_code, 'the saved transaction names the currency its amounts are counted in');
        $this->assertSame(1.0, (float) $transaction->currency_rate);
        $this->assertSame(30.0, (float) $transaction->order_amount, 'and the amount is the dinars the order was for');
    }

    public function test_a_refund_filed_on_a_kuwaiti_order_records_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $refund = $this->fileRefundOn($order, $order->customer);

        $this->assertSame(self::SOLD_IN, $refund->currency_code, 'the refund the customer filed names the currency of the money it asks back');
        $this->assertSame(1.0, (float) $refund->currency_rate);
        $this->assertSame(30.0, (float) $refund->amount);
    }

    public function test_the_refund_transaction_of_a_refunded_kuwaiti_order_records_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $refund = $this->fileRefundOn($order, $order->customer);

        $this->approveTheRefund($refund);

        $transaction = DB::table('refund_transactions')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $transaction->currency_code, 'the money the panel paid back is recorded in the currency it was taken in');
        $this->assertSame(1.0, (float) $transaction->currency_rate);
        $this->assertSame(30.0, (float) $transaction->amount);
    }

    /** The website's own refund form is a second writer of the same table, and it records the same thing. */
    public function test_a_refund_filed_from_the_website_records_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $refund = $this->fileRefundOnTheWebsite($order, $order->customer);

        $this->assertSame(self::SOLD_IN, $refund->currency_code, 'the refund the website filed names the currency of the money it asks back');
        $this->assertSame(1.0, (float) $refund->currency_rate);
    }

    /**
     * The order of operations, measured instead of read. The lines of an order are saved before the order can be stamped from the one country
     * its products belong to, so a line that asked for the order's currency at the moment it was inserted would find the order still empty and
     * record a NULL. No money row of a stamped order may hold one.
     */
    /**
     * An order whose lines belong to one market, stamped while ANOTHER market is being served: it records the market its lines belong to
     * and NO currency.
     *
     * This is the one branch of this writer nothing drove. `recordCurrency` asks for a currency only when the request names no market or
     * names the order's own; otherwise it writes the country and leaves the currency null. It is a refusal and not a fallback: an order
     * reached from a storefront other than its own is an order whose amounts could be in either market's money, and a writer that guessed
     * would label thirty dinars as thirty dirhams -- the whole defect this column exists to stop. Null means unknown, which every reader
     * of these columns already treats as "print by the platform's settings as before".
     *
     * Called on the service rather than through a checkout, because a checkout cannot reach it: the catalogue is narrowed per market, so
     * no shopper on the Emirati storefront can buy a Kuwaiti line. It guards the paths that do not go through that narrowing -- a console
     * command, a queue worker, an import -- and the control below is the same call from the order's own market, which must still record
     * the dinars.
     */
    public function test_an_order_stamped_while_another_market_is_served_records_its_market_and_no_currency(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->forgetWhatTheOrderRecorded(orderId: $order->id);

        StorefrontResolver::fromConfig()->context(explicitChoice: 'AE')->serve(
            fn (): null => app(OrderStorefrontSnapshot::class)->record(orderId: $order->id),
        );

        $this->assertSame(
            ['KW', null, null],
            $this->whatTheOrderRecorded(orderId: $order->id),
            'the market of the lines is recorded and the money is left unknown rather than guessed from the storefront being served',
        );

        $this->forgetWhatTheOrderRecorded(orderId: $order->id);

        StorefrontResolver::fromConfig()->context(explicitChoice: 'KW')->serve(
            fn (): null => app(OrderStorefrontSnapshot::class)->record(orderId: $order->id),
        );

        $this->assertSame(
            ['KW', self::SOLD_IN, '1'],
            $this->whatTheOrderRecorded(orderId: $order->id),
            'the control: asked from the order\'s own market, the same call records the dinars it was sold in',
        );
    }

    private function forgetWhatTheOrderRecorded(int|string $orderId): void
    {
        DB::table('orders')->where('id', $orderId)->update(['storefront_country' => null, 'currency_code' => null, 'currency_rate' => null]);
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} the market, the currency and the rate the order holds, the rate as text so engines that answer "1.00" and "1" agree */
    private function whatTheOrderRecorded(int|string $orderId): array
    {
        $recorded = DB::table('orders')->where('id', $orderId)->sole();

        return [
            $recorded->storefront_country,
            $recorded->currency_code,
            $recorded->currency_rate === null ? null : (string) (float) $recorded->currency_rate,
        ];
    }

    public function test_no_money_row_of_a_stamped_order_is_left_without_a_currency(): void
    {
        $order = $this->liveThroughAnOrder(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $this->assertSame(self::SOLD_IN, DB::table('orders')->where('id', $order->id)->value('currency_code'), 'the order itself is stamped');

        foreach (self::TABLES as $table) {
            $rows = DB::table($table)->where('order_id', $order->id)->get();

            $this->assertNotEmpty($rows, $table . ' has no money row of this order, so this test proves nothing about it');
            $this->assertSame(
                [],
                $rows->whereNull('currency_code')->pluck('id')->all(),
                $table . ' left a money row of a stamped order without a currency',
            );
            $this->assertSame(
                [self::SOLD_IN],
                $rows->pluck('currency_code')->unique()->values()->all(),
                $table . ' did not take the currency from the order it belongs to',
            );
        }
    }

    /** The one unit stated: no money row may name the platform's own default currency over an amount that is held in dinars. */
    public function test_no_money_row_of_a_kuwaiti_order_names_the_platform_default_currency(): void
    {
        $order = $this->liveThroughAnOrder(country: 'KW', productId: self::KUWAITI_PRODUCT);

        foreach (self::TABLES as $table) {
            $this->assertSame(
                [],
                DB::table($table)->where('order_id', $order->id)->where('currency_code', self::PLATFORM_DEFAULT)->pluck('id')->all(),
                $table . ' labelled an amount of dinars with the currency of the platform settings',
            );
        }
    }

    /**
     * `order_item_commissions` is a money row this class's generic stamper cannot reach, and it was labelling dinars as riyals.
     *
     * Its currency column is its own shape -- one `currency`, no rate -- and it is written EAGERLY when the order is placed rather than left
     * null to be filled in, so `stampMoneyRows()` has no row to stamp and no column to stamp it in. Nothing had proven what it records, and
     * D1-06's own record claimed it "writes the system default over an amount in the storefront's currency". **THAT CLAIM IS WRONG AND THIS
     * TEST IS THE MEASUREMENT THAT REPLACED IT.** The row is correct today, and the single mutation says why: there are TWO independent
     * sources of the right answer and either alone suffices, so neither one on its own has teeth here.
     *
     *   - `OrderStorefrontSnapshot::currencyOfRecord()`, the order's own saved record, which this writer now asks first;
     *   - `getWebConfig('system_default_currency')` itself, which `StorefrontCurrency` INTERCEPTS and answers with the served storefront's
     *     currency -- so the "platform default" reading was never the platform's default on a storefront request.
     *
     * Reverting the writer to the base reading alone leaves this green; so does making `currencyOfRecord()` answer null; so does taking
     * `system_default_currency` out of the settings `StorefrontCurrency` intercepts. Removing the writer's reading AND that interception
     * together turns this red -- and the value it then records is **null**, not the wrong code: with no storefront settings to ask, the old
     * reading found no currency row and no session, so what the claim called a wrong unit is in fact an absent one. That is the honest shape of
     * it, and why the writer now reads the order's record: a money row that is right only because the request's settings happen to be in force
     * is a money row a queue worker or a console command writes blank.
     *
     * The order placed here is a real cash-on-delivery checkout of the customer API, so the figure is read back out of what the real writer
     * wrote. The commissions table has to EXIST for that writer to run at all (it returns early when it does not), which is also why this test
     * asserts that a row is there before it asserts anything about it.
     */
    public function test_the_frozen_commission_of_a_kuwaiti_line_names_the_dinars_the_line_is_counted_in(): void
    {
        $this->createTheCommissionLedgerTable();

        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $commission = DB::table('order_item_commissions')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $commission->currency, 'the frozen commission names the currency its amount is counted in');
        $this->assertNotSame(self::PLATFORM_DEFAULT, $commission->currency, 'not the currency of the platform settings');
        $this->assertSame(
            (float) DB::table('order_details')->where('order_id', $order->id)->value('price'),
            (float) $commission->commissionable_amount,
            'and the amount it is a share of is the line amount it was handed, in that same currency',
        );
    }

    /** The default storefront records exactly what it always recorded: the order carries no currency of its own, so the base reading stands. */
    public function test_the_frozen_commission_of_a_saudi_line_records_what_it_always_recorded(): void
    {
        $this->createTheCommissionLedgerTable();

        $order = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);

        $this->assertNull(
            DB::table('orders')->where('id', $order->id)->value('currency_code'),
            'the default storefront converts from a base currency, so its order records none',
        );
        $this->assertSame(
            self::PLATFORM_DEFAULT,
            DB::table('order_item_commissions')->where('order_id', $order->id)->sole()->currency,
            'so the commission falls back to the platform base currency, which is what it recorded before',
        );
    }

    /**
     * The till is the one writer whose lines exist before the order row does, so the ORDER it stamps them from is one it has just stamped itself.
     * Stamping in the other order leaves every line of a till sale without a currency, which nothing else here would notice.
     */
    public function test_the_lines_of_a_till_sale_record_the_currency_the_till_sold_in(): void
    {
        $order = $this->sellAtTheTill(productId: self::KUWAITI_PRODUCT);

        $this->assertSame(self::SOLD_IN, $order->currency_code, 'the till stamps the order from the one country its lines belong to');

        $line = DB::table('order_details')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $line->currency_code, 'and the line takes that currency afterwards, not before the order exists');
        $this->assertSame(1.0, (float) $line->currency_rate);
    }

    /**
     * The TWO PANEL tills, which recorded their order's currency and left its lines unlabelled.
     *
     * Three screens write a till sale on this platform -- the admin panel's, the vendor panel's and the seller app's -- and only the seller
     * app's labelled the lines it wrote. The other two called `record()` and stopped there, so a Kuwaiti sale rung up on either panel got an
     * order row saying "dinars at rate one" over lines that said nothing at all, and every reader of a line (the invoice, the seller's
     * statement, a refund of that line) falls back to the platform's settings when the line is silent: thirty dinars printed as thirty
     * riyals, under an order that says dinars.
     *
     * The case is parameterised over both screens rather than written twice, because the defect was the same omission in two files and a
     * reader should see that it is one rule and not two.
     *
     * **The teeth.** Taking the two `stampMoneyRows()` calls out again reddens exactly these two cases and leaves the dormancy pair below
     * green, which is what a dormancy case is for: it asserts the empty column the mutation produces by accident. `PosSingleCompanyTest`'s
     * query pin (26/25/26) is unmoved by the repair, because an order that records no currency costs the writer two schema questions and no
     * read, and that test does not count schema questions.
     */
    #[DataProvider('theTwoPanelTills')]
    public function test_the_lines_of_a_panel_till_sale_record_the_currency_the_till_sold_in(string $till): void
    {
        $order = $this->sellAtAPanelTill(till: $till, productId: self::KUWAITI_PRODUCT);

        $this->assertSame(self::SOLD_IN, $order->currency_code, 'the premise: the ' . $till . ' till stamps the order from the one country its lines belong to');

        $line = DB::table('order_details')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $line->currency_code, 'the ' . $till . " till's line says nothing, so its amount is counted by the platform's settings and not by the order's own record");
        $this->assertSame(1.0, (float) $line->currency_rate);
    }

    /**
     * DORMANCY at the same two screens: a sale of the default storefront records no order currency, so the lines stay exactly as empty as
     * they were and a Saudi till is untouched by this.
     */
    #[DataProvider('theTwoPanelTills')]
    public function test_a_panel_till_sale_of_the_default_storefront_leaves_its_lines_alone(string $till): void
    {
        $order = $this->sellAtAPanelTill(till: $till, productId: self::SAUDI_PRODUCT);

        $this->assertNull($order->currency_code, 'the default storefront of a converting platform records no currency');
        $this->assertNull(
            DB::table('order_details')->where('order_id', $order->id)->value('currency_code'),
            'an order that records no currency may not hand one to its lines',
        );
    }

    /** @return array<string, array{0: string}> */
    public static function theTwoPanelTills(): array
    {
        return ['the admin panel' => ['admin'], 'the vendor panel' => ['vendor']];
    }

    /**
     * Every amount of a till sale in ONE unit. The till takes its lines from the cart and stores them as they were typed, but what was paid and
     * what the coupon took off came through a converter into the platform's base unit, so a ten-dinar coupon was stored as 2.67 on an order
     * stamped "every amount here is in dinars at rate one" — and a reader of that record printed 2.666KD, a figure nobody was charged.
     */
    public function test_a_till_sale_stores_every_amount_in_the_currency_the_order_records(): void
    {
        $order = $this->sellAtTheTill(productId: self::KUWAITI_PRODUCT, overrides: $this->withACouponOfTheTill(keptAs: 10));

        $this->assertSame(self::SOLD_IN, $order->currency_code);
        // 20, not 30: the cart carries a ten-dinar coupon and the sale now takes it off, because the total is the SERVER's
        // (`SellerApiCartPrice`, DR-7). It used to be arithmetic over the figures the client echoed back, and this fixture echoed
        // `coupon_discount: 0` on the line while the request asked for ten dinars off the cart -- so the coupon came off the order's
        // `discount_amount` and off nothing else, and the shop charged 30 for a cart it had agreed cost 20.
        $this->assertSame(20.0, (float) $order->order_amount, 'the cart total, as the shelf and the cart-level coupon make it');
        $this->assertSame(30.0, (float) DB::table('order_details')->where('order_id', $order->id)->value('price'), 'the line, at the price the shelf holds');
        $this->assertSame(10.0, (float) $order->discount_amount, 'the ten dinars the coupon took off, not the 2.67 a conversion to the platform base makes of them');
        $this->assertSame(30.0, (float) $order->paid_amount, 'and the thirty dinars that were handed over, not 8');
    }

    /**
     * The same sale in the default storefront, which records no order currency and keeps its money in the platform's base unit: what was paid is
     * typed at the counter and is converted into that unit once, and the coupon's figure is kept in it already and is not converted again.
     */
    public function test_a_till_sale_of_the_default_storefront_stores_what_it_always_stored(): void
    {
        $order = $this->sellAtTheTill(productId: self::SAUDI_PRODUCT, overrides: $this->withACouponOfTheTill(keptAs: 10 / 3.75));

        $this->assertNull($order->currency_code, 'the default storefront of a converting platform records no currency');
        // To two decimals, which is as many as a money column of this schema holds: what is measured is that the
        // amounts are in the platform's base unit, not that a rounding is reproduced exactly.
        $this->assertSame(round(10 / 3.75, 2), round((float) $order->discount_amount, 2), 'the coupon takes off what its own row says, in the unit that row is kept in');
        $this->assertSame(round(30 / 3.75, 2), round((float) $order->paid_amount, 2), 'and what was paid is converted into that unit');
        $this->assertNotSame(10.0, (float) $order->discount_amount, 'a till of the default storefront stores no amount as it was typed');
    }

    /**
     * A non-cash sale writes its payment transaction inside the checkout rather than at delivery, which is a second writer of the same table and
     * a second place the order's currency has to reach.
     */
    public function test_the_payment_transaction_a_non_cash_checkout_writes_records_dinars(): void
    {
        $order = $this->payByCardFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $transaction = DB::table('order_transactions')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $transaction->currency_code, 'the transaction the checkout itself wrote names the order\'s currency');
        $this->assertSame(1.0, (float) $transaction->currency_rate);
    }

    /**
     * The panel's delivery and the seller app's delivery write the same table from two different places. The seller app's is the branch a
     * courier's app uses too, and it is the one that runs when a cash sale is handed over away from the panel.
     */
    public function test_the_payment_transaction_a_seller_writes_on_delivering_a_cash_sale_records_dinars(): void
    {
        $order = $this->sellAtTheTill(productId: self::KUWAITI_PRODUCT, overrides: ['customer_id' => $this->makeCustomer()->id, 'fulfillment' => 'delivery', 'payment_method' => 'cash', 'paid_amount' => 0]);

        $this->deliverAsTheSeller($order);

        $transaction = DB::table('order_transactions')->where('order_id', $order->id)->sole();

        $this->assertSame(self::SOLD_IN, $transaction->currency_code, 'the row the seller app wrote names the order\'s own currency');
        $this->assertSame(1.0, (float) $transaction->currency_rate);
    }

    /**
     * An edit adds a line to an order that is already stamped, and the writer it adds it with records no currency of its own: an edited Kuwaiti
     * order ended with some lines naming the dinar and some naming nothing, in the very column this records what an amount is counted in.
     */
    public function test_a_line_an_edit_adds_to_a_stamped_order_records_that_order_s_currency(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->addASecondKuwaitiProduct();

        $this->editTheLinesOf($order, [$this->editedLine(self::KUWAITI_PRODUCT), $this->editedLine(self::SECOND_KUWAITI_PRODUCT)]);

        $lines = DB::table('order_details')->where('order_id', $order->id)->get();

        $this->assertCount(2, $lines, 'the edit kept one line and added one');
        $this->assertSame([], $lines->whereNull('currency_code')->pluck('product_id')->all(), 'the edit left a line of a stamped order without a currency');
        $this->assertSame([self::SOLD_IN], $lines->pluck('currency_code')->unique()->values()->all());
    }

    /**
     * What an amount is counted in is written once. A row that already carries a currency is never rewritten, so a second call — a retried
     * transaction, a second edit, a backfill — records the same thing once and cannot relabel an amount that is already labelled.
     */
    public function test_a_money_row_that_already_carries_a_currency_is_never_relabelled(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->addASecondKuwaitiProduct();
        $this->editTheLinesOf($order, [$this->editedLine(self::KUWAITI_PRODUCT), $this->editedLine(self::SECOND_KUWAITI_PRODUCT)]);

        $labelled = DB::table('order_details')->where('order_id', $order->id)->orderBy('id')->value('id');
        DB::table('order_details')->where('id', $labelled)->update(['currency_code' => 'AED', 'currency_rate' => 1]);
        DB::table('order_details')->where('id', '!=', $labelled)->where('order_id', $order->id)->update(['currency_code' => null, 'currency_rate' => null]);

        app(OrderStorefrontSnapshot::class)->stampMoneyRows(table: 'order_details', orderId: $order->id);

        $this->assertSame('AED', DB::table('order_details')->where('id', $labelled)->value('currency_code'), 'a row that already said what its amount is counted in was overwritten');
        $this->assertSame(
            [self::SOLD_IN],
            DB::table('order_details')->where('order_id', $order->id)->where('id', '!=', $labelled)->pluck('currency_code')->unique()->values()->all(),
            'and the row that said nothing took the order\'s currency',
        );
    }

    /**
     * DORMANCY, for an order that records no currency. The default storefront on a platform that converts from a base currency cannot say what
     * an order's figures are in, so the order records nothing — and its money rows must record nothing either rather than guess.
     */
    public function test_an_order_of_the_default_storefront_leaves_its_money_rows_alone(): void
    {
        $order = $this->liveThroughAnOrder(country: 'SA', productId: self::SAUDI_PRODUCT);

        $this->assertNull(DB::table('orders')->where('id', $order->id)->value('currency_code'), 'the order itself records no currency');

        foreach (self::TABLES as $table) {
            $rows = DB::table($table)->where('order_id', $order->id)->get();

            $this->assertNotEmpty($rows, $table . ' has no money row of this order, so this test proves nothing about it');
            $this->assertSame([], $rows->whereNotNull('currency_code')->pluck('id')->all(), $table . ' invented a currency for an order that has none');
            $this->assertSame([], $rows->whereNotNull('currency_rate')->pluck('id')->all(), $table . ' invented a rate for an order that has none');
        }
    }

    /**
     * DORMANCY, before the migration has run. A shop whose money rows have no currency columns places, refunds, pays back and delivers an order
     * exactly as it did: every route answers as it answered, and every amount is stored as it was stored.
     */
    public function test_a_shop_whose_money_rows_have_no_currency_columns_is_unchanged(): void
    {
        $this->dropOrderMoneyRowCurrencyColumns();

        $before = $this->storedAmountsOf($this->liveThroughAnOrder(country: 'KW', productId: self::KUWAITI_PRODUCT)->id);

        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'currency_code'), $table . ' still has the column this test runs without');
        }

        $this->restoreOrderMoneyRowCurrencyColumns();

        $after = $this->storedAmountsOf($this->liveThroughAnOrder(country: 'KW', productId: self::KUWAITI_PRODUCT)->id);

        $this->assertNotEmpty($before, 'the order placed before the migration stored amounts to compare');
        $this->assertSame($before, $after, 'an amount an order stores changed when the currency columns appeared');
    }

    /**
     * What a sold amount is counted in cannot be worked out again from the amount, so the rollback refuses while any money row carries a
     * currency — and rolls back cleanly once none does, which is the state a shop that never switched a storefront currency on is in.
     */
    public function test_the_rollback_is_refused_while_a_money_row_carries_a_currency_and_runs_when_none_does(): void
    {
        $migration = require database_path('migrations/2026_11_27_100000_add_order_currency_to_order_money_rows.php');
        $this->liveThroughAnOrder(country: 'KW', productId: self::KUWAITI_PRODUCT);

        try {
            $migration->down();
            $this->fail('The rollback must be refused while a money row carries a currency.');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('Rolling this migration back would forget', $refusal->getMessage());
        }

        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'currency_code'), $table . ' lost its column to a rollback that was refused');
        }

        foreach (self::TABLES as $table) {
            DB::table($table)->update(['currency_code' => null, 'currency_rate' => null]);
        }
        $migration->down();

        foreach (self::TABLES as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'currency_code'), $table . ' kept currency_code through a rollback');
            $this->assertFalse(Schema::hasColumn($table, 'currency_rate'), $table . ' kept currency_rate through a rollback');
        }
    }
}
