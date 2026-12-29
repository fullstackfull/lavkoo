<?php

namespace Tests\Feature\Storefront;

use App\Models\Order;
use App\Models\Seller;
use App\Services\SellerInvoiceService;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\Support\TeachesSqliteTheStringFunctionsOfMysql;

/**
 * What the invoice, the order e-mail and the exports print of an order's money (D1-06): the currency the order was sold in, at the rate it was
 * sold at, and never the currency of whoever is looking or the rate of today.
 *
 * Every figure here is read from the template a real route renders, inside that request. A Kuwaiti order is placed by a real cash-on-delivery
 * checkout of the API and then printed from a request that names no storefront, which the Saudi one serves — an administrator at a desk, or a
 * customer opening their own history. The order e-mail is written where production writes it, in the queue worker that has no request at all.
 * Nothing in the setup loads a currency or writes one into the session: the world is a platform that holds amounts in a base unit and converts
 * them at the rate of whichever currency is in force, which is what made every one of these documents print the wrong money.
 */
class OrderCurrencyOnEverySurfaceTest extends ApiAddressTestCase
{
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use TeachesSqliteTheDateFunctionsOfMysql;
    use TeachesSqliteTheStringFunctionsOfMysql;

    private const KUWAITI_PRODUCT = 3;

    private const EMIRATI_PRODUCT = 2;

    private const SAUDI_PRODUCT = 1;

    /** The seller whose panel and app read one of these orders. */
    private const VENDOR = 1;

    /** The courier whose order history is one row per delivery. */
    private const COURIER = 1;

    /** 30 dinars, charged. What the platform's rate turns the same stored 30 into, and the sign it puts on it: the figure nobody was charged. */
    private const KUWAITI_ORDER_IN_ITS_OWN_MONEY = '30.000KD';

    private const KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE = '112.50SAR';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildOrderCurrencySurfaceWorld();
        // The refund tables and the currency columns on the money rows come from the world that already builds them for this same criterion and
        // from the shipped migration itself, which is the only thing that ever adds those columns. Building them here instead -- and above all
        // putting refund_transactions into the shared address harness -- breaks every other suite: three supports create that table with a plain
        // Schema::create, which throws the moment something else has already made it.
        $this->createRefundWorld();
        $this->runOrderMoneyRowCurrencyMigration();
    }


    /**
     * The customer's own invoice is the first money its template asks for, before any converter has run, so it is the one reader that finds
     * nothing in the session. getCurrencyCode() is declared to return a string and handed back what the session held, and PdfGenerator's writer
     * is declared to return a string and returns nothing, so the whole document was a 500 rather than an invoice.
     *
     * The order is a sale of the default storefront, which records no currency on a platform that converts from a base currency. That is the
     * only order whose invoice reaches the session at all: for an order that names its own currency the reader answers from the record and the
     * session branch is never entered, so a Kuwaiti order would leave the half of this fault that lives in getCurrencyCode() unmeasured.
     */
    public function test_a_customer_downloading_their_invoice_is_not_served_a_type_error(): void
    {
        $order = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);

        $this->assertNull(DB::table('orders')->where('id', $order->id)->value('currency_code'), 'the one order whose invoice asks the session what currency it is in');

        $this->asTheCustomerOnTheWebsite($order->customer);

        $this->callRouteThatWritesAFile(fn () => $this->get(route('generate-invoice', ['id' => $order->id])))->assertStatus(200);
    }

    public function test_the_customer_invoice_of_a_kuwaiti_order_prints_dinars_to_a_saudi_request(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->asTheCustomerOnTheWebsite($order->customer);

        $document = $this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->get(route('generate-invoice', ['id' => $order->id])),
        );
        $printed = $this->moneyPrintedIn($document);

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'the invoice states the dinars that were charged');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed, 'and never the riyals today would turn them into');
        $this->assertStringContainsString('Invoice total KWD', $document, 'and it names the currency its figures are in, beside the total');
    }

    public function test_the_panel_invoice_of_a_kuwaiti_order_prints_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.invoice',
            fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /**
     * The operator's SCREEN, which every document surface above had covered and this one had not.
     *
     * `OrderController::getView` renders `order-details` with no currency in force, while `generateInvoice` -- the next method in the same
     * file -- wraps its render in `withinOrderCurrency`. So one operator opening one Kuwaiti order saw riyals on the screen and dinars on the
     * invoice of that same sale. Eighty-two cells across the four detail screens, admin and vendor, default and POS; every one of them a
     * figure of THIS order -- its lines, its totals, its edit history -- and not one a sum over markets, which is why all eighty-two take the
     * order's money and none keeps the platform's.
     *
     * The controller could not be scoped the way the invoice is: `view()` returns a view that Laravel renders when it builds the response,
     * after the closure has put the previous currency back, so the scope would be gone by the time a single cell was printed. The cells
     * therefore ask `orderMoney()` themselves, which is the same expression the closed report screens use.
     *
     * What this drives and what it does not. It renders the real route through the real panel chrome, so the screen, its edit offcanvas, its
     * product chooser and the header's own order list are all measured -- the chooser included, because an operator adding a line to a
     * Kuwaiti order was being shown that product at the riyal price it would not be charged at. It does NOT drive the four AJAX endpoints of
     * the order-edit flow, whose JSON carries an `edit_order_total_amount` built by the same expression as the offcanvas cell this renders;
     * that one string is changed by the same edit and proven only by reading it, which is weaker than the rest of this case and is said so
     * here rather than left for someone to assume.
     */
    public function test_the_panel_order_details_screen_of_a_kuwaiti_order_prints_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.order-details',
            fn () => $this->get(route('admin.orders.details', ['id' => $order->id]))->assertOk(),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'the screen states the dinars that were charged');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed, 'and never the riyals today would turn them into');
    }

    public function test_the_sellers_order_details_screen_of_a_kuwaiti_order_prints_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->sellTheOrderToTheVendor(order: $order, vendorId: self::VENDOR);
        $this->openTheVendorPanel(vendorId: self::VENDOR);

        $printed = $this->moneyPrintedIn($this->captureRender(
            'vendor-views.order.order-details',
            fn () => $this->get(route('vendor.orders.details', ['id' => $order->id]))->assertOk(),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, "the seller's screen states the dinars that were charged");
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed, 'and never the riyals today would turn them into');
    }

    /** The defect in one sentence: one operator, one order, two surfaces, two answers. Stated as an agreement so that fixing either one alone cannot satisfy it. */
    public function test_the_screen_and_the_invoice_of_one_order_do_not_disagree(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->openTheAdminPanel();

        $screen = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.order-details',
            fn () => $this->get(route('admin.orders.details', ['id' => $order->id])),
        ));
        $invoice = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.invoice',
            fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $invoice, 'the invoice states the dinars that were charged');
        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $screen, 'and the screen of that same sale states something else');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $screen, 'the screen converts the sale at the reader\'s rate while the invoice does not');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $invoice);
    }

    /** The order's own record wins over the storefront serving the request, not only over the platform's default. */
    public function test_a_kuwaiti_order_read_from_the_emirati_storefront_still_prints_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->asTheCustomerOnTheWebsite($order->customer);

        $printed = $this->moneyPrintedIn($this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->withHeader('X-Storefront', 'AE')->get(route('generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains('30.00AED', $printed, 'the dirham sign is never put on a Kuwaiti sale');
    }

    /** An export is a page of many sales at once, so one currency cannot be put in force for it: each row is its own order's money and decimals. */
    public function test_the_order_export_prints_each_row_in_the_currency_that_row_was_sold_in(): void
    {
        $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->placeOrderFrom(country: 'AE', productId: self::EMIRATI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.order-export',
            fn () => $this->get(route('admin.orders.export-excel', ['status' => 'all'])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'the Kuwaiti row is in dinars, to three decimals');
        $this->assertContains('250.00AED', $printed, 'the Emirati row is in dirhams, to two');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
        $this->assertNotContains('937.50SAR', $printed, 'and neither is re-converted into the platform currency');
    }

    /**
     * The order LIST of both panels, which is the screen an operator opens first and the one place a Kuwaiti sale sits beside an Emirati one.
     *
     * `$orderTotalPriceSummary` is computed INSIDE the row loop, from that row's own `$order`, so it is one order's total and not a period's.
     * The record of the increment that converted the detail screens named this cell among the cross-order aggregates it deliberately left for
     * the owner's mixed-period question, and that was a misreading of a variable name: the genuine aggregates of the lane -- the courier
     * history's three period totals and the vendor dashboard's chart average -- are still untouched and still that question.
     *
     * Asserted per row rather than per page, because a page holding a Saudi order legitimately holds riyals: "no riyals anywhere" would be
     * satisfied by a list with one order on it and would fail for the right reasons on a list with two.
     */
    public function test_the_order_list_prints_each_row_in_the_money_that_row_was_sold_in(): void
    {
        $kuwaiti = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $emirati = $this->placeOrderFrom(country: 'AE', productId: self::EMIRATI_PRODUCT);
        $this->theListScreensCanPaginate();
        $this->openTheAdminPanel();

        $screen = $this->captureRender(
            'admin-views.order.list',
            fn () => $this->get(route('admin.orders.list', ['status' => 'all']))->assertOk(),
        );

        $dinars = $this->moneyPrintedIn($this->theRowOf($screen, $kuwaiti, 'admin'));
        $dirhams = $this->moneyPrintedIn($this->theRowOf($screen, $emirati, 'admin'));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $dinars, 'the Kuwaiti row states the dinars that were charged');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $dinars, 'and never the riyals today would turn them into');
        $this->assertContains('250.00AED', $dirhams, 'the Emirati row states the dirhams that were charged');
        $this->assertNotContains('937.50SAR', $dirhams, 'and never the riyals today would turn them into');
    }

    /** The seller's own list of the same orders, which is a different template reading the same per-row figure. */
    public function test_the_sellers_order_list_prints_each_row_in_the_money_that_row_was_sold_in(): void
    {
        $kuwaiti = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $emirati = $this->placeOrderFrom(country: 'AE', productId: self::EMIRATI_PRODUCT);
        $this->sellTheOrderToTheVendor(order: $kuwaiti, vendorId: self::VENDOR);
        $this->sellTheOrderToTheVendor(order: $emirati, vendorId: self::VENDOR);
        $this->theListScreensCanPaginate();
        $this->openTheVendorPanel(vendorId: self::VENDOR);

        $screen = $this->captureRender(
            'vendor-views.order.list',
            fn () => $this->get(route('vendor.orders.list', ['status' => 'all']))->assertOk(),
        );

        $dinars = $this->moneyPrintedIn($this->theRowOf($screen, $kuwaiti, 'vendor'));
        $dirhams = $this->moneyPrintedIn($this->theRowOf($screen, $emirati, 'vendor'));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $dinars, "the seller's Kuwaiti row states the dinars that were charged");
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $dinars);
        $this->assertContains('250.00AED', $dirhams, "the seller's Emirati row states the dirhams that were charged");
        $this->assertNotContains('937.50SAR', $dirhams);
    }

    /**
     * Both list screens page their rows through `getWebConfig(PAGINATION_LIMIT)` and hand the answer to a repository that takes `string|int`,
     * so an installation where that setting is missing serves a 500 rather than a list. Every shipped installation has it -- it comes with
     * `installation/backup/database.sql` -- so this is the harness supplying what a real platform already has, set here rather than in the
     * shared world because these two cases are the only readers of it in this suite.
     */
    private function theListScreensCanPaginate(): void
    {
        $this->setSetting('pagination_limit', '25');
        $this->teachSqliteTheStringFunctionsOfMysql();
    }

    /**
     * The courier's incentive, which is the one figure of an order an operator TYPES rather than reads -- so its currency is a write and not
     * only a label.
     *
     * The courier's own history already prints this charge in the order's money ({@see test_the_courier_order_history_prints_each_delivery_in_the_currency_its_order_was_sold_in}),
     * so the platform has already decided what unit `deliveryman_charge` is in. The field an operator fills it from had not followed:
     * `OrderRepository::updateAmountDate` converts the posted number with `currencyConverter()`, which reads the PLATFORM's default rate out
     * of the database and knows nothing about `currencyCodeInForce()`, and the request that posts it carries no order scope. So a 20 typed
     * against a Kuwaiti order is divided by the Saudi rate and recorded as 5.333 dinars, and the field redisplays 20.00 because the read is
     * the same conversion backwards -- the round trip hides it, and only the courier's history ever shows the figure that was kept.
     */
    public function test_an_incentive_typed_on_a_kuwaiti_order_is_recorded_in_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 0);
        $this->openTheAdminPanel();

        $this->post(route('admin.orders.amount-date-update'), [
            'order_id' => $order->id,
            'field_name' => 'deliveryman_charge',
            'field_val' => 20,
        ])->assertOk();

        $this->assertSame(
            '20.000',
            number_format((float) DB::table('orders')->where('id', $order->id)->value('deliveryman_charge'), 3, '.', ''),
            'the twenty dinars an operator typed on a dinar order were not the twenty dinars the order kept',
        );
    }

    /**
     * The field the operator fills it from, and the sign beside it. The field is a NUMBER the form posts, so the figure and its label have
     * to be the same money or the screen is asking for one currency and recording another.
     */
    public function test_the_incentive_field_of_a_kuwaiti_order_is_filled_and_labelled_in_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 20);
        $this->openTheAdminPanel();

        $screen = $this->captureRender(
            'admin-views.order.order-details',
            fn () => $this->get(route('admin.orders.details', ['id' => $order->id]))->assertOk(),
        );

        $this->assertStringContainsString(
            'value="20"',
            $this->theIncentiveFieldIn($screen),
            'the field offers the dinars the order recorded, not that figure multiplied by another market\'s rate',
        );
        $this->assertMatchesRegularExpression('/name="deliveryman_charge"[^>]*>\s*<span class="k-unit__of">KD<\/span>/', $screen, 'and the sign beside it names the money the field is in');
        $this->assertStringNotContainsString('(SAR)', $screen, 'never the platform sign over a dinar figure');
    }

    /**
     * The platform as it stands: an order of the default storefront records no currency, both halves run their callback untouched, and the
     * figure written is the figure that was always written. This is the assertion that would catch the new scope leaking into Saudi orders.
     */
    public function test_an_incentive_typed_on_a_saudi_order_is_recorded_as_it_always_was(): void
    {
        $order = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 0);
        $this->openTheAdminPanel();

        $this->post(route('admin.orders.amount-date-update'), [
            'order_id' => $order->id,
            'field_name' => 'deliveryman_charge',
            'field_val' => 75,
        ])->assertOk();

        $this->assertSame(
            '20.000',
            number_format((float) DB::table('orders')->where('id', $order->id)->value('deliveryman_charge'), 3, '.', ''),
            'a Saudi order still divides the riyals typed into it by the platform rate, exactly as before',
        );
    }

    /** The seller's own panel posts the same field to its own route, and both go through the one repository method. */
    public function test_the_sellers_panel_records_an_incentive_in_the_money_of_its_own_order(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->sellTheOrderToTheVendor(order: $order, vendorId: self::VENDOR);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 0);
        $this->openTheVendorPanel(vendorId: self::VENDOR);

        $this->post(route('vendor.orders.amount-date-update'), [
            'order_id' => $order->id,
            'field_name' => 'deliveryman_charge',
            'field_val' => 20,
        ])->assertOk();

        $this->assertSame(
            '20.000',
            number_format((float) DB::table('orders')->where('id', $order->id)->value('deliveryman_charge'), 3, '.', ''),
            "the seller's own dinar order kept the dinars its seller typed",
        );
    }

    /** The one input the incentive is typed into, so a `value="20"` somewhere else on a long screen cannot stand in for it. */
    private function theIncentiveFieldIn(string $screen): string
    {
        $fields = array_filter(explode('<input', $screen), static fn (string $field): bool => str_contains($field, 'name="deliveryman_charge"'));

        $this->assertCount(1, $fields, 'the screen does not carry exactly one incentive field, so no figure can be read off it');

        return (string) reset($fields);
    }

    /** The same writing, read back by the one document that prints this charge: what the courier is actually owed. */
    public function test_the_courier_is_owed_the_incentive_that_was_typed_on_the_order(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 0);
        $this->openTheAdminPanel();

        $this->post(route('admin.orders.amount-date-update'), [
            'order_id' => $order->id,
            'field_name' => 'deliveryman_charge',
            'field_val' => 20,
        ])->assertOk();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.delivery-man-order-history',
            fn () => $this->get(route('admin.delivery-man.order-history-log-export', ['id' => self::COURIER, 'type' => 'earn'])),
        ));

        $this->assertContains('20.000KD', $printed, "the courier's history states the incentive the operator set on this dinar order");
        $this->assertNotContains('5.333KD', $printed, 'and not that figure divided by a rate belonging to another market');
    }

    /**
     * A Saudi order of the default storefront, which is every order on the platform as it stands: it records no currency, `orderMoney()` runs
     * its callback untouched, and the row prints the platform's own money exactly as it did before this cell was touched.
     */
    public function test_the_order_list_prints_a_saudi_row_as_it_always_did(): void
    {
        $saudi = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->theListScreensCanPaginate();
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->theRowOf($this->captureRender(
            'admin-views.order.list',
            fn () => $this->get(route('admin.orders.list', ['status' => 'all']))->assertOk(),
        ), $saudi, 'admin'));

        $this->assertNotEmpty($printed, 'the Saudi row prints no figure at all, so nothing was measured');

        foreach ($printed as $figure) {
            $this->assertStringContainsString('SAR', $figure, 'a Saudi row of the default storefront is in the platform currency, as it always was');
        }
    }

    /**
     * Everything one list page says about ONE of its orders: the table row, and the per-order return-amount modal the page appends in a second
     * loop over the same collection. Both are figures of that one order, so both belong in the same reading and a page that got the row right
     * and the modal wrong would not pass.
     *
     * Found by the link each fragment carries to its own order, with the id bounded by the closing quote of the `href`, because `details/1` is
     * a prefix of `details/10` and a list of ten orders would otherwise read the money of whichever matched first.
     */
    private function theRowOf(string $screen, object $order, string $panel): string
    {
        $link = '/' . $panel . '/orders/details/' . $order->id . '"';
        $fragments = array_filter(explode('<tr', $screen), static fn (string $row): bool => str_contains($row, $link));

        $this->assertNotEmpty($fragments, "the list says nothing about order {$order->id}, so no figure can be read off it");

        return implode('', $fragments);
    }

    /**
     * The customer app asks for the same invoice over the API, and gets the bytes of the same document. The request names no storefront, as a
     * customer reopening an old order from another market makes none: the order's own record is the only thing that says what it was sold in.
     */
    public function test_the_customer_api_invoice_of_a_kuwaiti_order_prints_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->asTheCustomerOnTheWebsite($order->customer)->asCustomer($order->customer);

        $printed = $this->moneyPrintedIn($this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->getJson('/api/v1/customer/order/generate-invoice?order_id=' . $order->id)->assertOk(),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /** The seller sees the sale too: the vendor panel's own invoice route, on the seller's own order. */
    public function test_the_vendor_panel_invoice_of_a_kuwaiti_order_prints_dinars(): void
    {
        $order = $this->sellTheOrderToTheVendor($this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT));
        $this->openTheVendorPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'vendor-views.order.invoice',
            fn () => $this->get(route('vendor.orders.generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /** And in the seller's app, which asks the same service for the bytes of the same template. */
    public function test_the_seller_app_invoice_of_a_kuwaiti_order_prints_dinars(): void
    {
        $order = $this->sellTheOrderToTheVendor($this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT));
        $invoices = app(SellerInvoiceService::class);
        $this->asAQueueWorker();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'vendor-views.order.invoice',
            fn () => $invoices->bytes(Order::findOrFail($order->id), self::VENDOR),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /**
     * The invoice the shop files itself rather than serves: OrderManager stores a copy for an order, from wherever in the application that is
     * asked for, which is a request with no storefront and no customer of its own.
     */
    public function test_the_stored_invoice_of_a_kuwaiti_order_prints_dinars(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->asAQueueWorker();
        Storage::fake('public');

        $printed = $this->moneyPrintedIn($this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => OrderManager::storeInvoice($order->id),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /** The order report's own download, which lists many sales of many currencies and so reads each row's own order. */
    public function test_the_order_report_export_prints_each_row_in_the_currency_that_row_was_sold_in(): void
    {
        $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->placeOrderFrom(country: 'AE', productId: self::EMIRATI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.order-report-export',
            fn () => $this->get(route('admin.report.order-report-excel')),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'the Kuwaiti row is in dinars');
        $this->assertContains('250.00AED', $printed, 'the Emirati row is in dirhams');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /**
     * The TWO SCREENS of that same report, which were left behind when its download was put right.
     *
     * `file-exports/order-report-export` prints ten per-order figures through `orderMoney()` -- measured from the real route in the case
     * above. The admin page (`admin-views/report/order-index`) printed the same ten, and the vendor page
     * (`vendor-views/report/order-report`) eight of them, through `usdToDefaultCurrency` labelled `getCurrencyCode()`. So one Kuwaiti sale
     * was 30.000KD in the sheet and 112.50SAR on the page it was downloaded from, and a vendor reading their own report saw the same.
     *
     * Counted at source, because a count is what a cell added later cannot pass. The two pages are read whole, from their real routes, in
     * {@see \Tests\Feature\Reports\ARowOfOneSalePrintsTheMoneyItWasSoldInTest}, and the sheet one case above.
     *
     * The assertion that has teeth is the SECOND one: not that the right helper appears, but that **no** per-order figure in any of the
     * three documents is still converted at the rate of whichever currency the reader happens to be in. The figures ABOVE the rows -- what
     * is due, what is settled, the six of the payment panel -- are sums over every market at once, which no one order can be asked to name
     * a currency for. They are counted in {@see test_no_total_above_a_report_is_printed_at_the_readers_own_rate}.
     */
    public function test_neither_page_of_the_order_report_converts_a_sale_at_the_readers_own_rate(): void
    {
        // Calls, not cells: the SHEET's courier column is a conditional with an `orderMoney` on each arm -- the charge where the order was
        // carried by the platform's own courier, zero where it was not -- so eleven calls print ten columns. The pages print that column
        // unconditionally, which is a difference in the FIGURE and not in its currency; it is older than this work and is recorded in the
        // audit rather than changed here, because changing a figure needs that figure measured.
        $documents = [
            'the admin page' => ['resources/views/admin-views/report/partials/_order-lines.blade.php', 10],
            'the vendor page' => ['resources/views/vendor-views/report/partials/_orders-of-the-shop.blade.php', 4],
            'the sheet both are downloaded as' => ['resources/views/file-exports/order-report-export.blade.php', 11],
        ];

        foreach ($documents as $which => [$path, $calls]) {
            $document = (string) file_get_contents(base_path($path));

            $this->assertSame(
                $calls,
                preg_match_all('/orderMoney\(order: \$(order|item), amount:/', $document),
                "{$which} prints each of its per-order figures in the money of the order that row IS",
            );

            $this->assertSame(
                0,
                preg_match_all('/usdToDefaultCurrency\(amount: \(?\$(order|item)/', $document),
                "{$which} still converts a figure belonging to ONE sale at the rate of whichever currency is in force, which is the "
                    . 'defect this criterion is about -- and a cell added that way fails here even if the others are right',
            );
        }
    }

    /** The orders of one customer, downloaded from their page in the panel. */
    public function test_the_customer_order_list_export_prints_each_row_in_the_currency_that_row_was_sold_in(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.customer-order-list',
            fn () => $this->get(route('admin.customer.order-list-export', ['user_id' => $order->customer->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /** The orders of one vendor, downloaded from their page in the panel. */
    public function test_the_vendor_order_list_export_prints_each_row_in_the_currency_that_row_was_sold_in(): void
    {
        $this->sellTheOrderToTheVendor($this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT));
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.vendor-order-list',
            fn () => $this->get(route('admin.vendors.order-list-export', ['vendor_id' => self::VENDOR])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /** The e-mail is written by a queue worker, which has no storefront and no session: the order's record is the only thing left that knows. */
    /**
     * A transaction row is the settlement of ONE order, so its money is that order's money -- and the three documents whose rows are
     * transaction rows were left out of the work that put the four order-row documents right (D1-06, recorded on this axis as the remainder of
     * that criterion). Each of them printed every row through `usdToDefaultCurrency` and labelled it with `getCurrencyCode()`, so a Kuwaiti
     * settlement arrived as riyals at today's rate, in a column beside an Emirati one converted the same way: two sales in two currencies,
     * printed as one.
     */
    public function test_the_order_transaction_export_prints_each_row_in_the_currency_that_row_was_sold_in(): void
    {
        $this->settle($this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT));
        $this->settle($this->placeOrderFrom(country: 'AE', productId: self::EMIRATI_PRODUCT));
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.order-transaction-report-export',
            fn () => $this->get(route('admin.transaction.order-transaction-export-excel')),
        ));

        // WHICH figures the document prints, not in WHAT ORDER: the controller's query is `latest('created_at')` with no tiebreaker, and two
        // sales placed inside the same second are returned in whichever order the engine likes -- this assertion was written as assertSame and
        // passed alone, then failed in the full suite on the same tree with the two orders swapped. The document's row order belongs to
        // StableReportPaginationTest, which is the test for it; this criterion is about the unit each figure is printed in. Do not "fix" this
        // back to assertSame by giving the fixture two different seconds: that would pin this test to a sort order it does not care about.
        $this->assertEqualsCanonicalizing(
            ['30.000KD', '0.000KD', '250.00AED', '0.00AED'],
            $printed,
            'EVERY figure this document prints, and not only the ones a reader thought to name: three decimals of dinars beside two of '
                . 'dirhams, in one page. Before this change the same two sales printed 112.50SAR and 937.50SAR -- 30 x 3.75 and 250 x 3.75, '
                . 'figures nobody was charged. The whole set is asserted so that a seventeenth money cell added to the document cannot reach '
                . "every report uncompared. Printed: " . implode(', ', $printed),
        );
    }

    /**
     * EVERY document whose rows are settlements, in one guard: five pages and two sheets.
     *
     * A settlement belongs to ONE order, so its money is that order's money -- and `order_transactions` carries `currency_code` and
     * `currency_rate` for exactly this reason. The sheets were corrected earlier this round and the PAGES were left behind, which is how
     * the platform came to show one reader two different figures for one sale: `TransactionReportController` calls
     * `getOrderTransactionListFormatedData()` once for the order-transaction page and once for its sheet, so those sixteen
     * money columns are the same sixteen, and one Kuwaiti settlement read 112.50SAR on the page and 30.000KD in the sheet. The transaction
     * copy of it on a vendor's own record in the panel prints five more; the expense page prints the one its sheet already printed
     * correctly. The customer-wallet transaction LIST page was a sixth until `ca5a7c83` deleted it with the unreachable controller that was
     * its only renderer -- nothing on this platform routed `admin-views.transaction.list`, so there is no document left to read. The
     * SELLER'S copies of the order-transaction page and of the expense page were left out of this list, and so of the correction: thirteen
     * cells and one, over the same rows, went on reading 112.50SAR beside an admin page that said 30.000KD.
     *
     * Counted at source, because a count is what a cell added later cannot pass. The pages are read whole, from their real routes, in
     * {@see \Tests\Feature\Reports\ARowOfOneSalePrintsTheMoneyItWasSoldInTest}.
     *
     * TWO assertions per document, and the second is the one with teeth: not that the right helper appears, but that **no** figure
     * belonging to one settlement is still converted at the reader's own rate. A count of zero fails for a cell added that way even when
     * every other cell in the document is right, which naming the known columns would not.
     */
    public function test_no_document_whose_rows_are_settlements_converts_one_at_the_readers_own_rate(): void
    {
        $documents = [
            'the order-transaction page' => ['resources/views/admin-views/transaction/partials/_settlement-lines.blade.php', 4],
            'the order-transaction sheet' => ['resources/views/file-exports/order-transaction-report-export.blade.php', 16],
            "one vendor's transactions in the panel" => ['resources/views/admin-views/vendor/view/transaction.blade.php', 5],
            'the expense page' => ['resources/views/admin-views/transaction/partials/_expense-lines.blade.php', 1],
            'the expense sheet' => ['resources/views/file-exports/expense-transaction-report-export.blade.php', 2],
            "the seller's own order-transaction page" => ['resources/views/vendor-views/transaction/partials/_settled.blade.php', 4],
            "the seller's own expense page" => ['resources/views/vendor-views/transaction/partials/_stubs.blade.php', 1],
        ];

        // The page shows three of its sixteen figures in the row and writes the other thirteen with one call, under the line that is opened.
        $lines = (string) file_get_contents(resource_path('views/admin-views/transaction/partials/_settlement-lines.blade.php'));
        foreach ([
            'total_product_amount', 'product_discount', 'coupon_discount', 'referral_discount', 'discounted_amount', 'tax', 'shipping_charge', 'edit_due_amount',
            'edit_return_amount', 'deliveryman_incentive', 'admin_discount', 'vendor_discount', 'admin_commission', 'order_amount', 'admin_net_income', 'vendor_net_income',
        ] as $figure) {
            $this->assertStringContainsString("'{$figure}'", $lines, "the order-transaction page lost {$figure}");
        }
        // The seller's page the same: three in the row and ten under the line that is opened.
        $lines = (string) file_get_contents(resource_path('views/vendor-views/transaction/partials/_settled.blade.php'));
        foreach ([
            'total_product_amount', 'product_discount', 'coupon_discount', 'referral_discount', 'discounted_amount', 'tax', 'shipping_charge',
            'deliveryman_incentive', 'admin_discount', 'vendor_discount', 'admin_commission', 'order_amount', 'vendor_net_income',
        ] as $figure) {
            $this->assertStringContainsString("'{$figure}'", $lines, "the seller's order-transaction page lost {$figure}");
        }

        foreach ($documents as $which => [$path, $calls]) {
            $document = (string) file_get_contents(base_path($path));

            $this->assertSame(
                $calls,
                preg_match_all('/orderMoney\(order: \$transaction, amount:/', $document),
                "{$which} prints each of its per-settlement figures in the money of the order that settlement IS",
            );

            $this->assertSame(
                0,
                preg_match_all('/usdToDefaultCurrency\(amount: *\(?\$transaction/', $document),
                "{$which} still converts a figure belonging to ONE settlement at the rate of whichever currency is in force, which is the "
                    . 'defect this criterion is about -- and a cell added that way fails here even if the others are right',
            );
        }
    }

    /**
     * The pages where a row, or the whole page, is one claim, one refund, one delivery or one order, and the two sheets the refunds are
     * downloaded as. A person decides a claim by reading them, and 30 dinars asked back read 112.50SAR there and 30.000KD in the sheet.
     *
     * The sale is read from the line that was sold and the claim from the claim, each of which records its own money, as the sheet does. No
     * page converts anything at the reader's own rate any more: the last that did, the seller's page of a courier's earnings, writes what the
     * courier may take out through riderMoney() since 2026-12-28.
     */
    public function test_no_page_of_one_sale_converts_a_figure_of_it_at_the_readers_own_rate(): void
    {
        $documents = [
            'the claims the platform decides' => ['admin-views/refund/list', '$refund', 1],
            'the claims a seller decides' => ['vendor-views/refund/index', '$refund', 1],
            'the sheet both are downloaded as' => ['file-exports/refund-request-list', '$item', 1],
            'one claim, as the platform reads it: the sale' => ['admin-views/refund/partials/details/_decision', '$refund->orderDetails', 7],
            'one claim, as the platform reads it: the claim' => ['admin-views/refund/partials/details/_decision', '$refund', 2],
            'one claim, as its seller reads it: the sale' => ['vendor-views/refund/partials/details/_money', '$refund->orderDetails', 7],
            'one claim, as its seller reads it: the claim' => ['vendor-views/refund/partials/details/_money', '$refund', 1],
            'the refunds that were paid' => ['admin-views/refund-transaction/list', '$refund_transaction', 1],
            'their sheet' => ['file-exports/refund-transaction-report', '$transaction', 1],
            'the orders of a customer' => ['admin-views/customer/customer-view', '$order', 1],
            'the orders of a vendor' => ['admin-views/vendor/view/order', '$order', 1],
            'the window the platform adds a product to an order from' => ['admin-views/order/partials/_quick-view-details', '$order', 3],
            'the window a seller adds a product to an order from' => ['vendor-views/order/partials/_quick-view-details', '$order', 3],
            "a courier's deliveries, as the platform reads them" => ['admin-views/delivery-man/earning-statement/_table', '$order', 1],
            "a courier's deliveries, as their seller reads them" => ['vendor-views/delivery-man/wallet/earning', '$order', 1],
        ];

        foreach ($documents as $which => $counted) {
            [$view, $row, $calls] = $counted;
            $document = (string) file_get_contents(resource_path("views/{$view}.blade.php"));

            $this->assertSame(
                $calls,
                substr_count($document, "orderMoney(order: {$row}, amount:"),
                "{$which} prints each of its figures in the money of the record that figure belongs to",
            );

            preg_match_all('/usdToDefaultCurrency\(amount: *([^()]+)\)/', $document, $converted);

            $this->assertSame([], $converted[1], "{$which} converts a figure of ONE sale at the rate of whichever currency is in force");
        }
    }

    /**
     * What stands ABOVE the rows of the report screens: the cards and the six figures of the payment panel. Each adds a period up, so each is
     * printed out of the blocks it is handed, one per currency where the owner's decision 3.7 is switched on and one for the whole sum where it
     * is not, and the block says what money it is in.
     *
     * What goes on reading the sum at the reader's own rate is what a CHART is drawn from, by that same decision: the series, and the hidden
     * spans the ring reads. A total printed for a person that way is the defect again, so the count of those is zero, and what a vendor's wallet
     * holds is no exception: its currency is read from the sales behind it.
     */
    public function test_no_total_above_a_report_is_printed_at_the_readers_own_rate(): void
    {
        $screens = [
            'admin-views/report/partials/_orders-stage' => [], 'admin-views/report/partials/_discount-given' => [], 'admin-views/report/partials/_how-it-was-paid' => [],
            'admin-views/transaction/partials/_ledger-stage' => [], 'admin-views/transaction/partials/_borne-stage' => [],
            'admin-views/report/partials/_river-stage' => [],
            'vendor-views/report/partials/_till' => [], 'vendor-views/report/partials/_sold-in-all' => [],
            'vendor-views/transaction/partials/_what-stays' => [], 'vendor-views/transaction/partials/_strip' => [],
        ];

        foreach ($screens as $screen => $balances) {
            $document = file(resource_path("views/{$screen}.blade.php"));
            $converted = preg_grep('/usdToDefaultCurrency\(|setCurrencySymbol\(/', $document);
            $printed = preg_grep('/data-text="|@php\(\$\w+\[\] = usdToDefaultCurrency\(amount: \$amount\)\)/', $converted, PREG_GREP_INVERT);

            $this->assertSame(
                $balances,
                array_values(preg_replace('/.*\$payment_data\[\'(\w+)\'\].*/s', '$1', $printed)),
                "{$screen} prints a total at the rate of whichever currency is in force",
            );
            $this->assertNotSame([], preg_grep('/orderMoney\(order: \$block, amount:/', $document), "{$screen} prints no block at all");
        }
    }

    /**
     * The per-order PDFs, which are ONE order's document and so have that order's money in force for all of it.
     *
     * These five actions -- the order-wise transaction PDF and the order-wise expense PDF, in the admin panel and in the vendor's, plus the
     * expense report's own copy -- print thirty-one money cells between them, and every one of those cells belongs to the single sale the
     * document is about, including the sums the views compute from it (`$adminNetIncome`, the bearer totals). So the repair is the scoping
     * `Admin\Order\OrderController::generateInvoice` already puts around an invoice -- `withinOrderCurrency` once, around the render --
     * and NOT a call per cell: a figure added to one of these documents later is then right without anyone having to find it.
     *
     * Rendered, not pinned: these PDFs carry their own CSS and never load the panel's chrome, so unlike the report PAGES they can be read
     * end to end here.
     */
    public function test_the_per_order_pdfs_print_one_sale_in_the_money_that_sale_was_made_in(): void
    {
        $this->givenTheCompanyDetailsEveryPdfHeaderReads();

        $kuwaiti = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->settle($kuwaiti);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.transaction.order_wise_pdf',
            fn () => $this->callRouteThatWritesAFile(
                fn () => $this->get(route('admin.transaction.pdf-order-wise-transaction', ['order_id' => $kuwaiti->id])),
            ),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'the sale is printed in the dinars it was made in');
        $this->assertNotContains(
            self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE,
            $printed,
            'the whole document was converted at the rate of whichever currency the reader was in. Printed: ' . implode(', ', $printed),
        );

        foreach ($printed as $figure) {
            $this->assertStringNotContainsString('SAR', $figure, 'no cell of a Kuwaiti order\'s own document is in riyals');
        }
    }

    /** The same scoping on the expense PDF, whose document is one order too and whose rows the expense sheet already printed correctly. */
    public function test_the_order_wise_expense_pdf_prints_that_orders_discounts_in_that_orders_money(): void
    {
        $this->givenTheCompanyDetailsEveryPdfHeaderReads();

        $kuwaiti = $this->asAnExpenseBearingOrder($this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT));
        $this->settle($kuwaiti);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.transaction.order_wise_expense_pdf',
            fn () => $this->callRouteThatWritesAFile(
                fn () => $this->get(route('admin.transaction.pdf-order-wise-expense-transaction', ['id' => $kuwaiti->id])),
            ),
        ));

        $this->assertNotSame([], $printed, 'the document prints at least one figure, or this case would pass on an empty page');

        foreach ($printed as $figure) {
            $this->assertStringNotContainsString('SAR', $figure, 'an expense borne on a Kuwaiti sale is a dinar expense');
        }
    }

    /** The same document, reached from the seller's own panel, where the rows are the transaction records themselves and not a formatted copy. */
    public function test_the_vendor_order_transaction_export_prints_each_row_in_the_currency_that_row_was_sold_in(): void
    {
        $kuwaiti = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->settle($this->sellTheOrderToTheVendor($kuwaiti, vendorId: self::VENDOR), sellerIs: 'seller');
        $this->openTheVendorPanel(vendorId: self::VENDOR);

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.order-transaction-report-export',
            fn () => $this->get(route('vendor.transaction.order-transaction-export-excel')),
        ));

        $this->assertSame(
            ['30.000KD', '0.000KD'],
            $printed,
            'the seller is shown the dinars their sale was made in, and 112.50SAR appears nowhere. This path matters on its own because its '
                . 'rows are the transaction RECORDS, where the panel sends a formatted copy, so the two reach the same document by different '
                . "shapes. Printed: " . implode(', ', $printed),
        );
    }

    /** The expense document's rows are orders, so each row already knows its own currency; nothing but the printing was in the way. */
    public function test_the_expense_transaction_export_prints_each_row_in_the_currency_that_row_was_sold_in(): void
    {
        $this->settle($this->asAnExpenseBearingOrder($this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT)));
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.expense-transaction-report-export',
            fn () => $this->get(route('admin.transaction.expense-transaction-export-excel')),
        ));

        $this->assertSame(
            ['5.000KD'],
            $printed,
            "the platform's share of a Kuwaiti sale's discount is 5 dinars, not the 18.75SAR of 5 x 3.75, which nobody bore. Printed: "
                . implode(', ', $printed),
        );
    }

    /**
     * A refund row states its own unit: `refund_transactions.currency_code` and `currency_rate` are its own columns, written beside the order's
     * when the row is made. So this document asks the ROW and not its order, which is also what makes it right for a refund of an order whose
     * own currency was later changed.
     */
    public function test_the_refund_transaction_export_prints_each_row_in_the_currency_it_was_refunded_in(): void
    {
        $this->givenTheInstallationsPaginationLimit();
        $this->refund($this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT), amount: 30);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.refund-transaction-report',
            fn () => $this->get(route('admin.report.transaction.refund-transaction-export')),
        ));

        $this->assertSame(
            ['30.000KD'],
            $printed,
            'the refund is the 30 dinars it was taken in, not the 112.50SAR this document printed before. Read off the ROW and not its '
                . "order, which is what makes it right for a refund of an order whose own currency was later changed. Printed: "
                . implode(', ', $printed),
        );
    }

    /**
     * The claim the refund document rests on, driven rather than asserted in a comment: it reads the ROW's recorded currency and not its
     * order's. The two are written together, so they agree in every ordinary case and no ordinary case can tell them apart -- which is why
     * this one makes them disagree. A refund taken in dinars against an order whose record now says dirhams prints dinars.
     */
    public function test_a_refund_is_printed_in_the_currency_the_refund_recorded_and_not_the_one_its_order_now_carries(): void
    {
        $this->givenTheInstallationsPaginationLimit();
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->refund($order, amount: 30);
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => 'AED']);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.refund-transaction-report',
            fn () => $this->get(route('admin.report.transaction.refund-transaction-export')),
        ));

        $this->assertSame(['30.000KD'], $printed, 'the refund row states its own unit and the document reads it. Printed: ' . implode(', ', $printed));
    }

    /**
     * The Saudi half, which is the one that must not move: on a platform where the order records no currency -- every order on this platform
     * today -- these three documents print exactly what they printed before, through the platform's own settings. `withinOrderCurrency` returns
     * the callback untouched when the record is absent, so the dormancy is in the helper and not in a condition at each of the nineteen cells.
     */
    public function test_an_order_recording_no_currency_is_printed_by_the_three_documents_as_it_was(): void
    {
        $this->givenTheInstallationsPaginationLimit();
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->settle($this->asAnExpenseBearingOrder($order));
        $this->refund($order, amount: 30);
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => null, 'currency_rate' => null]);
        DB::table('refund_transactions')->where('order_id', $order->id)->update(['currency_code' => null, 'currency_rate' => null]);
        $this->openTheAdminPanel();

        $settlement = $this->moneyPrintedIn($this->captureRender(
            'file-exports.order-transaction-report-export',
            fn () => $this->get(route('admin.transaction.order-transaction-export-excel')),
        ));
        $expense = $this->moneyPrintedIn($this->captureRender(
            'file-exports.expense-transaction-report-export',
            fn () => $this->get(route('admin.transaction.expense-transaction-export-excel')),
        ));
        $refund = $this->moneyPrintedIn($this->captureRender(
            'file-exports.refund-transaction-report',
            fn () => $this->get(route('admin.report.transaction.refund-transaction-export')),
        ));

        $this->assertSame(
            [self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, '0.00SAR', '18.75SAR'],
            $settlement,
            'a record-less order is the platform conversion it has always been: 30 x 3.75 for the sale and 5 x 3.75 for the discount this '
                . 'order carries, both in riyals. Printed: ' . implode(', ', $settlement),
        );
        $this->assertSame(['18.75SAR'], $expense, 'and so is the expense figure. Printed: ' . implode(', ', $expense));
        $this->assertSame([self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE], $refund, 'and the refund. Printed: ' . implode(', ', $refund));

    }

    /** A settlement row for an order, which is all the admin transaction report asks for beside the order itself and a date in this year. */
    /**
     * The courier's own copy of what they are owed, which D1-06 names in as many words: "courier-cash figures". One row per order, each row a
     * single order's `deliveryman_charge`, so each is that order's money and is printed in the currency that order was sold in.
     *
     * THE THREE FIGURES IN THE HEADER ARE NOT THIS, and the assertion keeps them in view rather than filtering them out: total earning,
     * withdrawable balance and already withdrawn are sums over a period and over however many markets the courier delivered in, so there is no
     * one order and no one currency to put in force. They are the same question as the two earning reports, they still print in the platform's
     * currency, and what they SHOULD say is an owner's decision about whether a mixed period prints per-currency blocks or refuses to total.
     * Asserting them here means that question cannot be closed by accident.
     */
    public function test_the_courier_order_history_prints_each_delivery_in_the_currency_its_order_was_sold_in(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 2.5);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.delivery-man-order-history',
            fn () => $this->get(route('admin.delivery-man.order-history-log-export', ['id' => self::COURIER, 'type' => 'earn'])),
        ));

        $this->assertEqualsCanonicalizing(
            ['2.500KD', '9.37SAR', '0.00SAR'],
            $printed,
            'the delivery row is the order\'s own money and prints in its currency; the three header totals are sums over a period and stay '
                . 'in the platform\'s currency, which is the open question this assertion keeps visible rather than hiding',
        );
    }

    public function test_the_table_of_a_couriers_earnings_shows_what_each_delivery_earned_and_whether_it_was_received(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 2.5);
        $this->openTheAdminPanel();
        $read = fn (array $asked): array => $this->getJson(route('admin.delivery-man.order-wise-earning-list-by-filter', ['id' => self::COURIER] + $asked))->assertOk()->json();

        $received = $read(['order_status' => ['delivered'], 'payment_status' => ['paid']]);
        $this->assertSame($received, $read(['order_status' => 'delivered', 'payment_status' => 'paid']), 'one word is a list of one');
        $this->assertSame(1, $received['count']);
        $this->assertStringContainsString(route('admin.orders.details', ['id' => $order->id]), $received['view']);
        $this->assertSame(['2.500KD'], $this->moneyPrintedIn($received['view']));
        $this->assertStringContainsString(translate('is_theirs_now'), $received['view']);
        $this->assertStringNotContainsString(translate('is_theirs_once_delivered_and_paid'), $received['view']);

        $other = $read(['order_status' => ['pending']]);
        $this->assertSame(0, $other['count']);
        $this->assertStringContainsString(translate('no_order_earned_them_anything_here'), $other['view']);
        $this->assertSame([], $this->moneyPrintedIn($other['view']));

        $this->giveTheDeliveryTo(courier: self::COURIER, order: $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT), charge: 1.5);
        DB::table('business_settings')->updateOrInsert(['type' => 'pagination_limit'], ['value' => '1']);
        cache()->flush();
        $pages = $read(['order_status' => ['delivered']]);
        $this->assertSame([2, ['1.500KD']], [$pages['count'], $this->moneyPrintedIn($pages['view'])], 'the figure beside the title counts every page');
    }

    /**
     * The same document for an order that recorded nothing, which is every order on this platform today: the delivery charge is the platform
     * conversion it has always been. Its own case and its own order rather than a fourth read inside the three-document one, because marking an
     * order delivered and paid changes what the SETTLEMENT document prints of it -- a courier fixture in that case moved a figure there, which
     * is the kind of coupling that makes a dormancy assertion mean something other than it says.
     */
    public function test_the_courier_order_history_prints_a_record_less_delivery_as_it_always_did(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->giveTheDeliveryTo(courier: self::COURIER, order: $order, charge: 2.5);
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => null, 'currency_rate' => null]);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.delivery-man-order-history',
            fn () => $this->get(route('admin.delivery-man.order-history-log-export', ['id' => self::COURIER, 'type' => 'earn'])),
        ));

        $this->assertEqualsCanonicalizing(
            ['9.37SAR', '0.00SAR'],
            $printed,
            'with nothing recorded on the order, 2.5 x 3.75 in riyals as before -- and it collapses onto the header total\'s own string, '
                . 'because both are riyals again. Printed: ' . implode(', ', $printed),
        );
    }

    /**
     * The courier's pages need the courier's two tables, and only the tests that open one build them: several supports create `delivery_men` with a
     * plain `Schema::create`, and a table put into a harness every test shares is what turned 180 tests of this directory red once.
     */
    private function giveTheDeliveryTo(int $courier, object $order, float $charge): void
    {
        $this->givenTheCourierTable();
        $this->givenTheCourierWalletTable();

        // The document also averages the courier's review rating, so the column it averages has to be there for the page to render at all.
        if (Schema::hasTable('reviews') && !Schema::hasColumn('reviews', 'rating')) {
            Schema::table('reviews', fn (Blueprint $table) => $table->integer('rating')->default(0));
        }

        // The column the courier's charge is kept in, as `orders` really declares it. Guarded and local for the same reason as the two tables:
        // each test of this class gets its own in-memory database, so nothing here reaches another test, let alone another suite.
        if (!Schema::hasColumn('orders', 'deliveryman_charge')) {
            Schema::table('orders', fn (Blueprint $table) => $table->decimal('deliveryman_charge', 40, 20)->default(0));
        }

        DB::table('delivery_men')->updateOrInsert(['id' => $courier], ['f_name' => 'Courier', 'is_active' => true]);
        // A courier who has already been paid for earlier work, so the header's period totals are not zero and the assertion below can show
        // what this change does and does not touch: `delivery_man_total_earn()` is this wallet's current balance plus what it has paid out.
        DB::table('deliveryman_wallets')->updateOrInsert(
            ['delivery_man_id' => $courier],
            ['current_balance' => $charge, 'total_withdraw' => 0],
        );

        // What an assignment and a delivery leave on the order. How the charge gets written is the courier-assignment flow's own criterion; what
        // this case measures is the unit the document prints it in.
        DB::table('orders')->where('id', $order->id)->update([
            'delivery_man_id' => $courier,
            'deliveryman_charge' => $charge,
            'order_status' => 'delivered',
            'payment_status' => 'paid',
        ]);
    }

    /**
     * The three settings rows every one of these PDF headers reads, which an installed shop always has and this world does not build.
     *
     * Needed because each action reads them as `BusinessSetting::where('type', …)->first()->value` with nothing between it and a missing
     * row, so without them the route is a 500 and a currency assertion would be passing on an empty document. That unguarded read is
     * older than this work and is recorded in the audit rather than changed here.
     */
    private function givenTheCompanyDetailsEveryPdfHeaderReads(): void
    {
        foreach (['company_phone' => '+966500000000', 'company_email' => 'shop@example.test', 'company_name' => 'Lavkoo'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function settle(object $order, string $sellerIs = 'admin'): object
    {
        DB::table('order_transactions')->insert([
            'seller_id' => $order->seller_id ?? self::VENDOR,
            'shop_id' => 0,
            'order_id' => $order->id,
            'order_amount' => $order->order_amount,
            'seller_amount' => $order->order_amount,
            'admin_commission' => 0,
            'received_by' => 1,
            'status' => 'disburse',
            'delivery_charge' => $order->shipping_cost ?? 0,
            'tax' => 0,
            'customer_id' => $order->customer_id,
            'seller_is' => $sellerIs,
            'delivered_by' => 'admin',
            'payment_method' => $order->payment_method ?? 'cash_on_delivery',
            'transaction_id' => 'tx-' . $order->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $order;
    }

    /** What the expense report selects: a delivered order of the platform's own discount, which is the condition its query names. */
    private function asAnExpenseBearingOrder(object $order): object
    {
        DB::table('orders')->where('id', $order->id)->update([
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'coupon_discount_bearer' => 'inhouse',
            'coupon_code' => 'KW-WELCOME',
            'discount_amount' => 5,
        ]);

        return DB::table('orders')->where('id', $order->id)->first();
    }

    /**
     * A LATENT FAULT WORKED AROUND HERE AND RECORDED RATHER THAN FIXED, found by driving this route for the first time.
     *
     * Both of `RefundTransactionController`'s reads -- the refund transaction LIST and this export -- call
     * `getListWhere(dataLimit: getWebConfig(WebConfigKey::PAGINATION_LIMIT))`, and that parameter is declared `int|string`. The setting is read
     * from `business_settings`, so an installation whose `pagination_limit` row is missing or empty gets a TypeError and an HTTP 500 on both,
     * not a short page: `RefundTransactionRepository::getListWhere(): Argument #5 ($dataLimit) must be of type string|int, null given`. The
     * installed dump has the row, which is why nobody has met it, and it is the same shape as the `getCurrencyCode()` fault that made the
     * customer invoice a 500 until round 11 -- a nullable setting handed to a non-nullable parameter. Not fixed here because this change is
     * about what the document PRINTS and a parameter default is somebody's decision about what an unset limit means; the fixture writes the
     * row the dump has, as the APP_MODE work did for `mail_config`.
     */
    private function givenTheInstallationsPaginationLimit(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => 'pagination_limit'], ['value' => json_encode(25)]);

        Cache::forget('business_settings');
    }

    /**
     * A refund REQUEST is the customer's claim against one line of one order, so both figures the document prints belong to that order: the
     * price that line was sold at, and the amount being claimed back. Each is read off the row that owns it -- the order line for the sale,
     * the request for the claim -- which is the same rule the refund transaction document follows.
     */
    public function test_the_refund_request_list_prints_the_sale_and_the_claim_in_the_currency_the_order_was_sold_in(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->requestARefundFor($order, amount: 12.5);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.refund-request-list',
            fn () => $this->get(route('admin.refund-section.refund.export', ['status' => 'pending'])),
        ));

        $this->assertEqualsCanonicalizing(
            ['30.000KD', '12.500KD'],
            $printed,
            'the 30 dinar sale and the 12.5 dinar claim were printed as 112.50SAR and 46.87SAR before this -- and 46.875 truncated to 46.87, so '
                . 'the document lost a fil as well as naming the wrong currency. Printed: ' . implode(', ', $printed),
        );
    }

    /** The same document for a Saudi order, which is the case that must not move: three cells, two figures, exactly as before. */
    public function test_the_refund_request_list_prints_a_saudi_claim_as_it_always_did(): void
    {
        $order = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->requestARefundFor($order, amount: 4.25);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'file-exports.refund-request-list',
            fn () => $this->get(route('admin.refund-section.refund.export', ['status' => 'pending'])),
        ));

        $this->assertEqualsCanonicalizing(
            ['375.00SAR', '15.93SAR'],
            $printed,
            'the Saudi claim is converted from the stored base at 3.75 and printed in riyals exactly as it was before this change: 100 base is '
                . '375.00SAR and 4.25 is 15.9375 truncated to 15.93. Printed: ' . implode(', ', $printed),
        );
    }

    private function requestARefundFor(object $order, float $amount): void
    {
        $line = DB::table('order_details')->where('order_id', $order->id)->first();

        DB::table('refund_requests')->insert([
            'order_details_id' => $line->id,
            'customer_id' => $order->customer_id,
            'status' => 'pending',
            'amount' => $amount,
            'product_id' => $line->product_id,
            'order_id' => $order->id,
            'refund_reason' => 'measured by a test',
            'currency_code' => $order->currency_code,
            'currency_rate' => $order->currency_rate,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function refund(object $order, float $amount): object
    {
        DB::table('refund_transactions')->insert([
            'order_id' => $order->id,
            'payment_for' => 'customer',
            'payer_id' => 1,
            'payment_receiver_id' => $order->customer_id,
            'paid_by' => 'admin',
            'paid_to' => 'customer',
            'payment_method' => 'manual',
            'payment_status' => 'paid',
            'amount' => $amount,
            'transaction_type' => 'refund',
            'order_details_id' => 0,
            'currency_code' => $order->currency_code,
            'currency_rate' => $order->currency_rate,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $order;
    }

    public function test_the_order_mail_a_queue_worker_sends_prints_dinars(): void
    {
        $this->openTheAdminPanel();
        $this->switchTheOrderMailOn();
        Storage::fake('public');

        $documents = $this->orderMailsAQueueWorkerWrites(fn () => $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT));

        $this->assertCount(2, $documents, 'the customer is told and so is the shop');

        foreach ($documents as $document) {
            $printed = $this->moneyPrintedIn($document);
            $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
            $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
        }
    }

    /**
     * Dormancy. An order placed before the snapshot columns records no currency, and so does the default storefront on a platform that converts
     * from a base currency: both are printed exactly as they were, by the platform's settings and today's rate.
     */
    public function test_an_order_that_records_no_currency_is_printed_by_the_platform_settings_as_before(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => null, 'currency_rate' => null]);
        $this->asTheCustomerOnTheWebsite($order->customer);

        $document = $this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->get(route('generate-invoice', ['id' => $order->id])),
        );
        $printed = $this->moneyPrintedIn($document);

        $this->assertContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed, 'nothing about such an order is read, so nothing about it changes');
        $this->assertNotContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertMatchesRegularExpression('~Invoice total</span><br><span[^>]*>' . preg_quote(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, '~') . '</span>~', $document, 'the amount names its currency, and nothing says it twice');

        DB::table('currencies')->where('code', 'SAR')->update(['symbol' => '﷼']);
        clearWebConfigCacheKeys();
        session()->forget(['currency_symbol', 'currency_code', 'currency_exchange_rate', 'system_default_currency_info']);
        $this->assertStringContainsString('Invoice total SAR', $this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->get(route('generate-invoice', ['id' => $order->id])),
        ), 'and the total still names the platform currency beside a sign that does not, which the session loader is what puts there');
    }

    /**
     * The order report has two downloads of the same period, and both are read as one answer. The rows of each state the money their own order
     * was sold in, so the summary under them cannot be a single figure: adding dinars to dirhams, multiplying the sum by the riyal rate and
     * printing it under the riyal sign states a figure nobody was charged, over a period in which no order was in riyals.
     */
    public function test_the_report_pdf_totals_one_block_per_currency_the_period_was_sold_in(): void
    {
        $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->placeOrderFrom(country: 'AE', productId: self::EMIRATI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.transaction.total_orders_report_pdf',
            fn () => $this->get(route('admin.report.order-report-pdf')),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'the dinars of the period are totalled in dinars');
        $this->assertContains('250.00AED', $printed, 'and the dirhams in dirhams');
        $this->assertNotContains('1,050.00SAR', $printed, 'never the two added together at the riyal rate');
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /** Dormancy of the same document: a period whose orders record no currency is the one summary it has always been, figure for figure. */
    public function test_the_report_pdf_of_a_period_whose_orders_record_no_currency_is_the_summary_it_was(): void
    {
        $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.transaction.total_orders_report_pdf',
            fn () => $this->get(route('admin.report.order-report-pdf')),
        ));

        $this->assertContains('750.00SAR', $printed, 'two sales of 100 held as base, at the riyal rate of 3.75, summed as this report has always summed them');
    }

    /** And a period with no order in it keeps its summary table, rather than losing it to a loop with nothing to loop over. */
    public function test_the_report_pdf_of_a_period_with_no_orders_still_prints_its_summary(): void
    {
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.transaction.total_orders_report_pdf',
            fn () => $this->get(route('admin.report.order-report-pdf')),
        ));

        $this->assertSame(['0.00SAR'], $printed, 'ten zeroes in the platform currency, as the report has always shown an empty period');
    }

    /**
     * A riyal is written with its two decimals, whatever number the operator typed under "digit after decimal point" (the owner's decision 1 of
     * 2026-12-26, F-045). Until then an order's document followed that number, and a dinar shop and a riyal shop could not both be right.
     */
    public function test_a_single_currency_shop_prints_its_own_order_with_the_decimals_of_its_currency(): void
    {
        $this->setSetting('currency_model', 'single_currency');
        $this->setSetting('decimal_point_settings', '3');
        DB::table('products')->where('id', self::SAUDI_PRODUCT)->update(['unit_price' => 10.5]);

        $order = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);

        $this->assertSame('SAR', DB::table('orders')->where('id', $order->id)->value('currency_code'), 'a single-currency shop does stamp its own orders');

        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.invoice',
            fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains('10.50SAR', $printed);
        $this->assertNotContains('10.500SAR', $printed, 'the operator typed three, and a riyal has two');
    }

    /** The same for a currency that is not the platform's default and that the configuration does not list: ISO 4217 gives the dirham two. */
    public function test_an_order_in_a_currency_the_configuration_does_not_list_is_printed_with_the_decimals_of_that_currency(): void
    {
        $this->setSetting('decimal_point_settings', '3');
        DB::table('products')->where('id', self::EMIRATI_PRODUCT)->update(['unit_price' => 10.5]);

        $order = $this->placeOrderFrom(country: 'AE', productId: self::EMIRATI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.invoice',
            fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains('10.50AED', $printed);
        $this->assertNotContains('10.500AED', $printed, 'the operator typed three, and a dirham has two');
    }

    /** And the other way round, over an operator who typed fewer. */
    public function test_a_dinar_order_keeps_the_three_decimals_of_its_currency_over_an_operator_who_set_two(): void
    {
        $this->setSetting('decimal_point_settings', '2');

        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.invoice',
            fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'three decimals, because the dinar has three');
    }

    /** Dormancy, the other half: a sale of the default storefront, which records no currency on this platform, is the document it always was. */
    public function test_a_saudi_order_of_the_default_storefront_is_printed_as_before(): void
    {
        $order = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);

        $this->assertNull(DB::table('orders')->where('id', $order->id)->value('currency_code'), 'the default storefront of a converting platform records none');

        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->captureRender(
            'admin-views.order.invoice',
            fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains('375.00SAR', $printed, '100 held as base, at the riyal rate of 3.75, as the panel has always printed it');
    }

    /**
     * A document is read, not entered: printing an order must not change the money the reader is shown next. loadCurrency() writes the
     * platform's default currency into the session, so an invoice that put its own currency there would leave the panel in dinars.
     */
    public function test_printing_a_kuwaiti_invoice_leaves_the_reader_in_their_own_currency(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->openTheAdminPanel();

        $this->captureRender('admin-views.order.invoice', fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])));

        $this->assertSame('SAR', session('currency_code'), 'the panel is still in the platform currency after the Kuwaiti invoice was printed');
    }

    /**
     * currency_rate is the rate that turns a stored amount into the order's currency. Every order recorded so far holds its amounts in its own
     * currency, so its rate is one. What any other rate would mean for a printed figure is not decided, and a document is not re-scaled by a
     * guess: such an order is left exactly as it is, and the decision is the owner's.
     */
    public function test_an_order_whose_record_names_a_rate_other_than_one_is_left_alone(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        DB::table('orders')->where('id', $order->id)->update(['currency_rate' => 0.307]);
        $this->asTheCustomerOnTheWebsite($order->customer);

        $printed = $this->moneyPrintedIn($this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->get(route('generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
    }

    /** A code the platform has no currency for cannot be printed, so that order is left alone too, rather than labelled with a sign nobody has. */
    public function test_an_order_whose_currency_the_platform_does_not_know_is_left_alone(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        DB::table('orders')->where('id', $order->id)->update(['currency_code' => 'ZZZ']);
        $this->asTheCustomerOnTheWebsite($order->customer);

        $printed = $this->moneyPrintedIn($this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->get(route('generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /**
     * A currency an operator stops selling in is still the currency the order was sold in: switching the dinar off must not turn a Kuwaiti
     * invoice back into riyals at today's rate.
     */
    public function test_an_order_keeps_its_currency_after_that_currency_is_switched_off(): void
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        DB::table('currencies')->where('code', 'KWD')->update(['status' => 0]);
        cache()->forget('active_currency_list');
        $this->asTheCustomerOnTheWebsite($order->customer);

        $printed = $this->moneyPrintedIn($this->captureRender(
            VIEW_FILE_NAMES['order_invoice'],
            fn () => $this->get(route('generate-invoice', ['id' => $order->id])),
        ));

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed);
    }

    /**
     * **A PERIOD TOTAL, WHICH IS NOT AN ORDER ROW, AND THE REASON THIS DOCUMENT NEEDED MORE THAN A HELPER SWAP.** Every surface above prints a
     * figure that belongs to one order. The vendor report prints `sum(order_amount)` grouped by `seller_id`: one figure standing for a whole
     * period. A vendor who sold in Kuwait and in Saudi Arabia had those sales ADDED TOGETHER as stored numbers, multiplied by today's riyal rate
     * and printed under the riyal sign -- 130 becoming 487.50SAR, a figure nobody was charged, for a period in which 30 dinars really were.
     *
     * So the period is grouped by the currency of the orders in it and each group totalled on its own, which is the rule
     * {@see \App\Services\Reports\OrderReportTotals} already applies to the order report's summary. One vendor selling in two currencies is
     * two rows, each in its own money, and nothing is added across a currency boundary.
     */
    public function test_the_vendor_report_totals_each_currency_on_its_own_row(): void
    {
        $this->vendorSold(country: 'KW', productId: self::KUWAITI_PRODUCT, commission: 3);
        $this->vendorSold(country: 'SA', productId: self::SAUDI_PRODUCT, commission: 10);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->theVendorReport());

        $this->assertEqualsCanonicalizing(
            ['30.000KD', '3.000KD', '375.00SAR', '37.50SAR'],
            $printed,
            'the two periods were summed as stored numbers and printed as one riyal figure before this: 30 + 100 at 3.75 is 487.50SAR of sales '
                . 'and 48.75SAR of commission, over a vendor who was paid 30 dinars. Printed: ' . implode(', ', $printed),
        );
    }

    /**
     * The VENDOR EARNING report, whose eight columns are a different question from the vendor report's two: every one of them is a period total
     * of one vendor's money, and a vendor who sells in two storefronts has two currencies in that period. Eight tables are built and joined by
     * vendor id; per currency they are joined by vendor AND currency, so the vendor gets a line per currency instead of one line adding dinars
     * to riyals through today's rate.
     */
    public function test_the_vendor_earning_report_gives_each_currency_its_own_line(): void
    {
        $this->vendorSold(country: 'KW', productId: self::KUWAITI_PRODUCT, commission: 3);
        $this->vendorSold(country: 'SA', productId: self::SAUDI_PRODUCT, commission: 10);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->theVendorEarningReport());

        $this->assertEqualsCanonicalizing(
            ['30.000KD', '0.000KD', '3.000KD', '27.000KD', '375.00SAR', '0.00SAR', '37.50SAR', '337.50SAR'],
            $printed,
            'the dinar line is 30 sold, 3 of commission and 27 earned, and the riyal line is the 100 riyal sale at 3.75 -- 375.00 sold, '
                . '37.50 of commission, 337.50 earned. Before this the two were added as stored numbers and printed as ONE riyal line: '
                . '130 sold is 487.50SAR, 13 of commission is 48.75SAR and 117 earned is 438.75SAR, over a vendor who was paid 30 '
                . 'dinars. Printed: ' . implode(', ', $printed),
        );
    }

    /**
     * The SCREEN of the same report, because a download and the page it is downloaded from must not disagree. Read the way this suite reads
     * the vendor report screen -- the rows the page is handed, not its HTML -- so the assertion is about the figures and not about a layout.
     */
    public function test_the_vendor_earning_screen_hands_the_page_one_row_per_currency(): void
    {
        $this->vendorSold(country: 'KW', productId: self::KUWAITI_PRODUCT, commission: 3);
        $this->vendorSold(country: 'SA', productId: self::SAUDI_PRODUCT, commission: 10);
        $this->openTheAdminPanel();

        $rows = $this->theRowsTheEarningScreenIsHanded();

        // Newest sale first, which is what this table has always ordered by -- and now orders by to the row, not to the second.
        $this->assertSame(
            [[null, 100.0, 10.0], ['KWD', 30.0, 3.0]],
            array_map(static fn (array $row): array => [
                $row['currency_code'],
                (float) $row['earn_from_order'],
                (float) $row['commission_given'],
            ], $rows),
            'the screen was handed one row adding 30 dinars to 100 riyals as stored numbers',
        );
    }

    /**
     * The earning report's case that must not move: a vendor who sold only in the default storefront records no currency, so its eight
     * columns are one group and the document is the converted summary it has always been.
     */
    public function test_the_vendor_earning_report_prints_a_saudi_only_vendor_as_it_always_did(): void
    {
        $this->vendorSold(country: 'SA', productId: self::SAUDI_PRODUCT, commission: 10);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->theVendorEarningReport());

        $this->assertEqualsCanonicalizing(
            ['375.00SAR', '0.00SAR', '37.50SAR', '337.50SAR'],
            $printed,
            'a Saudi-only vendor must read exactly as it did before the per-currency keys. Printed: ' . implode(', ', $printed),
        );
    }

    /**
     * The case that must not move. A vendor who sold only in the default storefront records no currency on any order, so the period is one group
     * and the document is the single converted summary it has always been, figure for figure.
     */
    public function test_the_vendor_report_prints_a_saudi_only_vendor_as_it_always_did(): void
    {
        $this->vendorSold(country: 'SA', productId: self::SAUDI_PRODUCT, commission: 10);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->theVendorReport());

        $this->assertEqualsCanonicalizing(
            ['375.00SAR', '37.50SAR'],
            $printed,
            'a Saudi-only period is converted from the stored base at 3.75 and printed in riyals exactly as before: 100 is 375.00SAR and the 10 '
                . 'of commission is 37.50SAR. Printed: ' . implode(', ', $printed),
        );
    }

    /**
     * **THE RATE IS A RATIO, SO BOTH OF ITS SIDES HAVE TO BE ONE MONEY.** The third column divides a vendor's refunds by their order total.
     * Splitting the orders by currency without splitting the refunds would divide every refund of the period -- dinars and riyals added
     * together -- by the orders of ONE currency, and print a refund rate over a hundred per cent for a vendor who refunded a fraction. Here the
     * vendor refunds 15 dinars of a 30 dinar Kuwaiti sale and nothing in Saudi Arabia: 50% against the dinar row, 0% against the riyal one.
     */
    public function test_the_vendor_report_divides_a_refund_by_the_orders_of_its_own_currency(): void
    {
        $kuwaiti = $this->vendorSold(country: 'KW', productId: self::KUWAITI_PRODUCT, commission: 3);
        $this->vendorSold(country: 'SA', productId: self::SAUDI_PRODUCT, commission: 10);
        $this->chargeTheVendorForARefund($kuwaiti, amount: 15);
        $this->openTheAdminPanel();

        $rates = $this->refundRatesIn($this->theVendorReport());

        $this->assertEqualsCanonicalizing(
            ['50.00%', '0%'],
            $rates,
            'the 15 dinars refunded must be read against the 30 dinars sold, not against one of the two currencies arbitrarily: dividing it by '
                . 'the 100 riyal sale alone reads 15.00%, and dividing the whole period by the dinar row alone reads 50.00% twice. Printed: '
                . implode(', ', $rates),
        );
    }

    /**
     * **THE SCREEN THE EXPORT IS DOWNLOADED FROM, WHICH THE CELL CENSUS DID NOT COVER.** The census behind this work counted the money cells of
     * `resources/views/file-exports/`; `vendorReport()` renders `admin-views.report.seller-product-sale` from the SAME two sums, with the same
     * refund ratio over them. Fixing only the download would leave an operator reading 487.50SAR on the page and 30.000KD in the file they
     * just downloaded from it, for the same filter -- so the page is grouped by the same rule and read here through the real admin route.
     *
     * **WHAT IS MEASURED HERE IS THE GROUPING, AND THE PRINTING IS MEASURED ON THE EXPORT.** This case reads the rows the controller hands
     * the page rather than the page's HTML, which is the pattern {@see \Tests\Feature\StaffScope\StaffReportScreensTest} follows for every
     * admin report screen: the layout of the panel is shared at BOOT from `business_settings`, and this world creates that table in its own
     * setUp, after the providers have booted, so the page's chrome has no `web_config` to render with. The rows are what this change
     * produced; that the two cells print them with `orderMoney` is pinned below at source, and the helper itself is measured end to end by
     * the three export cases above, which render the real document.
     *
     * The page's chart calls `YEAR()` and `MONTH()`, which SQLite does not have -- hence
     * {@see \Tests\Support\TeachesSqliteTheDateFunctionsOfMysql}, the harness this application already had for its report routes, so this
     * runs on both engines rather than skipping on one.
     */
    public function test_the_vendor_report_screen_groups_each_currency_into_its_own_row(): void
    {
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->givenTheCourierTable();

        $this->vendorSold(country: 'KW', productId: self::KUWAITI_PRODUCT, commission: 3);
        $this->vendorSold(country: 'SA', productId: self::SAUDI_PRODUCT, commission: 10);
        $this->openTheAdminPanel();

        $rows = $this->theRowsTheScreenIsHanded();

        $this->assertEqualsCanonicalizing(
            [['KWD', 30.0, 3.0], [null, 100.0, 10.0]],
            array_map(
                static fn (object $row): array => [$row->currency_code ?? null, (float) $row->total_order_amount, (float) $row->total_admin_commission],
                $rows,
            ),
            'the screen is handed one row of 130 and 13 for this vendor, which it prints as 487.50SAR and 48.75SAR: the Kuwaiti sale and the '
                . 'Saudi one added together as stored numbers and converted at the riyal rate',
        );
    }

    /** That the page prints those rows in each row's own money, which is the half of this the view owns. */
    public function test_the_vendor_report_screen_prints_each_row_in_the_money_of_that_row(): void
    {
        $view = (string) file_get_contents(base_path('resources/views/admin-views/report/partials/_vendor-sales.blade.php'));

        foreach (['total_order_amount', 'total_admin_commission'] as $figure) {
            $this->assertStringContainsString(
                'orderMoney(order: $order, amount: $order->' . $figure . ')',
                $view,
                "the screen prints {$figure} through the platform's own currency again, so the page and the export it is downloaded from "
                    . 'disagree about the same filter',
            );
        }

        $this->assertStringNotContainsString(
            'usdToDefaultCurrency(amount: $order->total_order_amount)',
            $view,
            'the screen converts a period total at the rate of whichever currency is in force, which is the defect this card is about',
        );
    }

    /**
     * The rows the real admin route hands the page, captured in that request. The response is not asserted on: what this reads is the
     * controller's grouping, and the page's chrome needs a boot-time share this world has no way to make (see the case above).
     *
     * @return list<object>
     */
    private function theRowsTheScreenIsHanded(): array
    {
        $handed = [];

        View::composer('admin-views.report.seller-product-sale', static function ($view) use (&$handed): void {
            $handed = array_values(($view->getData()['orders'] ?? collect())->all());
        });

        $this->get(route('admin.report.vendor-report'));

        $this->assertNotSame([], $handed, 'the vendor report screen handed its page no rows at all, so this case is reading nothing');

        return $handed;
    }

    /**
     * The courier table, which TWO things of this class need: the courier's own order history, and the vendor report SCREEN, whose cards
     * count the couriers of the platform before the page reaches a single money cell. Guarded and local for the reason written at
     * {@see giveTheDeliveryTo}: a table put into a shared harness is an addition to every world that harness builds.
     */
    /** One delivered sale of this vendor, in the currency of the storefront it was bought from, with a commission the platform kept. */
    private function vendorSold(string $country, int $productId, float $commission): object
    {
        $order = $this->sellTheOrderToTheVendor($this->placeOrderFrom(country: $country, productId: $productId));

        DB::table('orders')->where('id', $order->id)->update([
            'order_status' => 'delivered',
            'admin_commission' => $commission,
        ]);

        return DB::table('orders')->where('id', $order->id)->first();
    }

    /** A refund the VENDOR paid, which is the row this report's third column counts: `paid_by` seller and `transaction_type` exactly `Refund`. */
    private function chargeTheVendorForARefund(object $order, float $amount): void
    {
        DB::table('refund_transactions')->insert([
            'order_id' => $order->id,
            'payment_for' => 'customer',
            'payer_id' => self::VENDOR,
            'payment_receiver_id' => $order->customer_id,
            'paid_by' => 'seller',
            'paid_to' => 'customer',
            'payment_method' => 'manual',
            'payment_status' => 'paid',
            'amount' => $amount,
            'transaction_type' => 'Refund',
            'order_details_id' => 0,
            'currency_code' => $order->currency_code,
            'currency_rate' => $order->currency_rate,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * The rows the earning screen hands its page. It captures the view's data rather than asserting the response, for the reason the vendor
     * report screen's helper gives: that page reads `$web_config`, shared at boot from `business_settings`, which this world writes in setUp.
     *
     * @return list<array<string, mixed>>
     */
    private function theRowsTheEarningScreenIsHanded(): array
    {
        $this->givenTheOrderColumnsTheEarningReportReads();
        // This page reaches the admin earning report's own machinery before it reaches a vendor row: it counts the platform's couriers
        // and charts the year, so it needs the courier table and MySQL's date functions.
        $this->givenTheCourierTable();
        $this->teachSqliteTheDateFunctionsOfMysql();

        $handed = [];

        View::composer('admin-views.report.seller-earning', static function ($view) use (&$handed): void {
            $handed = array_values($view->getData()['seller_earn_table'] ?? []);
        });

        $this->get(route('admin.report.vendor-earning'));

        // The response is deliberately NOT asserted, and the rows are: this page's layout reads `$web_config`, which AppServiceProvider
        // shares at BOOT out of `business_settings` -- a table this world creates in setUp, after boot -- so the page is handed its
        // figures and then dies in its own header for a reason that has nothing to do with currency. The data reaches the composer
        // first, which is what this case is about, and an empty capture fails here rather than asserting about nobody.
        $this->assertNotSame([], $handed, 'the earning screen handed its page no rows at all, so this case is reading nothing');

        return $handed;
    }

    /**
     * The columns the vendor earning report reads that this world's `orders` table does not have. Guarded and LOCAL for the reason written
     * at {@see givenTheCourierTable}: a column put into a shared harness is a column in every world that harness builds, and
     * `deliveryman_charge` is money, which `HarnessMoneyColumnsMatchProductionTest` has an opinion about.
     *
     * Without them the report's deliveryman-incentive statement is a 500 on this world, which is why no case here had ever driven it.
     */
    private function givenTheOrderColumnsTheEarningReportReads(): void
    {
        $missing = array_filter(
            ['delivery_type' => 'string', 'deliveryman_charge' => 'money'],
            static fn (string $type, string $column): bool => !Schema::hasColumn('orders', $column),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($missing === []) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) use ($missing): void {
            foreach ($missing as $column => $type) {
                $type === 'money'
                    ? $table->decimal($column, 24, 2)->default(0)
                    : $table->string($column)->nullable();
            }
        });
    }

    private function theVendorEarningReport(): string
    {
        $this->givenTheOrderColumnsTheEarningReportReads();

        return $this->captureRender(
            'file-exports.vendor-earning-report',
            fn () => $this->get(route('admin.report.vendor-earning-excel-export')),
        );
    }

    private function theVendorReport(): string
    {
        return $this->captureRender(
            'file-exports.vendor-report',
            fn () => $this->get(route('admin.report.vendor-report-export')),
        );
    }

    /** @return list<string> every refund rate the document printed, in the order of its rows */
    private function refundRatesIn(string $document): array
    {
        preg_match_all('/\d+\.\d\d%|\b0%/', $document, $matches);

        return $matches[0];
    }

    // ---- the admin earning report, a period at a time ------------------------------------------------------------------------------

    /**
     * Every column of this report is a PERIOD total of the shop's own money, and a platform selling in six markets has six currencies
     * inside one period. One converted line is a figure nobody can act on, so the window's currencies each get a line of their own.
     */
    public function test_the_admin_earning_export_prints_a_line_per_currency_instead_of_one_converted_total(): void
    {
        $this->inHouseSold(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->inHouseSold(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->theAdminEarningReport());

        $this->assertContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'the dinar line is the 30 dinars the shop took in Kuwait, to three decimals');
        $this->assertContains('375.00SAR', $printed, 'and the riyal line is the 100 riyal sale at 3.75');
        $this->assertNotContains(
            '487.50SAR',
            $printed,
            'before this the two were added as stored numbers -- 30 plus 100 -- and the 130 was printed as ONE riyal line at today\'s rate. '
                . 'Printed: ' . implode(', ', $printed),
        );
        $this->assertNotContains(self::KUWAITI_ORDER_AT_TODAYS_SAUDI_RATE, $printed, 'and neither line is re-converted into the platform currency');
    }

    /** The case that must not move: a window in which nothing records a currency is one pass, narrowed to nothing, printed as it always was. */
    public function test_the_admin_earning_export_prints_a_saudi_only_window_exactly_as_it_always_did(): void
    {
        $this->inHouseSold(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->openTheAdminPanel();

        $printed = $this->moneyPrintedIn($this->theAdminEarningReport());

        $this->assertContains('375.00SAR', $printed);
        $this->assertNotContains(self::KUWAITI_ORDER_IN_ITS_OWN_MONEY, $printed, 'nothing invents a currency for a window that has none');
    }

    /** The SCREEN of the same report, because a download and the page it came from must not disagree. */
    public function test_the_admin_earning_screen_hands_the_page_one_row_per_currency(): void
    {
        $this->inHouseSold(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->inHouseSold(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->openTheAdminPanel();

        $handed = $this->whatTheAdminEarningScreenIsHanded();
        $earned = array_values(array_filter(array_map(
            static fn (array $row): ?array => (float) $row['in_house_earning'] === 0.0 ? null : [$row['currency_code'], (float) $row['in_house_earning']],
            $handed['rows'],
        )));

        $this->assertSame(
            [['KWD', 30.0], [null, 100.0]],
            $earned,
            'the page was handed one row adding 30 dinars to 100 riyals as stored numbers',
        );
    }

    /**
     * The chart and the cards above the table are the owner's layout question (one series per currency, or one mixed line), and until it is
     * answered they must hold the figures they hold today. They are added back up from exactly the passes the table is built from, so this
     * asserts the sum rather than trusting that addition is associative.
     */
    public function test_the_chart_above_the_admin_earning_table_holds_the_figure_it_held_before_the_split(): void
    {
        $this->inHouseSold(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->inHouseSold(country: 'SA', productId: self::SAUDI_PRODUCT);
        // The products of this world carry no date, and this report counts the shop's own products by the YEAR they were added, so
        // without one the count it would multiply is zero and proves nothing either way.
        DB::table('products')->update(['created_at' => now()]);
        $this->openTheAdminPanel();

        $handed = $this->whatTheAdminEarningScreenIsHanded();

        $this->assertSame(130.0, (float) array_sum($handed['statistics']['total_earning_statistics']), 'the chart still charts the two markets added together');
        $this->assertSame(130.0, (float) $handed['statistics']['total_inhouse_earning'], 'and so does the card beside it');
        $this->assertSame(
            DB::table('products')->where('added_by', 'admin')->count(),
            (int) $handed['statistics']['total_in_house_products'],
            'what is COUNTED is read from one pass: summed over two currencies it would be twice the number of products that exist',
        );
    }

    /** One delivered sale of the shop's own, in the money of the storefront it was bought from. */
    private function inHouseSold(string $country, int $productId): object
    {
        $order = $this->placeOrderFrom(country: $country, productId: $productId);
        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'delivered', 'seller_is' => 'admin']);

        return DB::table('orders')->where('id', $order->id)->first();
    }

    private function theAdminEarningReport(): string
    {
        $this->givenTheAdminEarningReportWhatItReads();

        return $this->captureRender(
            'file-exports.admin-earning-report',
            fn () => $this->get(route('admin.report.admin-earning-excel-export')),
        );
    }

    /**
     * The rows and the statistics the earning screen hands its page, captured for the reason {@see theRowsTheEarningScreenIsHanded} gives:
     * that page's layout reads `$web_config`, shared at BOOT out of a table this world writes in setUp, so it is handed its figures and
     * then dies in its own header for a reason that has nothing to do with currency.
     *
     * @return array{rows: list<array<string, mixed>>, statistics: array<string, mixed>}
     */
    private function whatTheAdminEarningScreenIsHanded(): array
    {
        $this->givenTheAdminEarningReportWhatItReads();

        $handed = ['rows' => [], 'statistics' => []];

        View::composer('admin-views.report.admin-earning', static function ($view) use (&$handed): void {
            $data = $view->getData();
            $handed = [
                'rows' => array_values(collect($data['inhouse_earn'] ?? [])->all()),
                'statistics' => $data['earning_data'] ?? [],
            ];
        });

        $this->get(route('admin.report.admin-earning'));

        $this->assertNotSame([], $handed['rows'], 'the earning screen handed its page no rows at all, so this case is reading nothing');

        return $handed;
    }

    /** What this report reads that the world does not build: the courier table its incentive statement joins, and MySQL's date functions its buckets are cut with. */
    private function givenTheAdminEarningReportWhatItReads(): void
    {
        $this->givenTheOrderColumnsTheEarningReportReads();
        $this->givenTheCourierTable();
        $this->teachSqliteTheDateFunctionsOfMysql();
    }
}
