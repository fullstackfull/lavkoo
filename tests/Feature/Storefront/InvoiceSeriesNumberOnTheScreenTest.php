<?php

namespace Tests\Feature\Storefront;

use App\Events\OrderPlacedEvent;
use App\Services\Storefront\LegalEntityRegistry;
use App\Utils\OrderManager;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\AssertsNoLanguageFileWasWritten;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\NumbersInvoicesPerCompany;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;

/**
 * The invoice number of the company that sold, on the papers and the screens (GCC-13, D1-03). What the allocator answers is InvoiceSeriesNumberTest's, and
 * several numbered at one instant on a real engine is InvoiceNumberConcurrencyTest's.
 *
 * Every figure here is read out of the template a real route renders, inside that request, through the panel's own `generate-invoice` route
 * and the vendor panel's. What is asked is what an operator SEES -- whether the number reaches the page, whether it stands beside the order id
 * or in place of it, and whether two operators looking at one invoice quote one number.
 *
 * A number belongs to a sale (the owner's decision 1 of 2026-12-24): opening the invoice of an order that is neither paid nor delivered prints
 * the order id alone and takes nothing out of a company's series.
 *
 * Saudi Arabia is unchanged throughout, which is the first two cases: with the switch off, or with a company that names no day, the page prints
 * the order id exactly as it prints today and the series table stays empty.
 *
 * The six copies one order's invoice has are the last cases: the website's, the customer app's, the one the order e-mail carries, the seller
 * app's, the panel's and the vendor's own. The first three are one template, and it printed no number at all, so the company's series reached
 * the operator and never the customer it was issued to.
 */
class InvoiceSeriesNumberOnTheScreenTest extends ApiAddressTestCase
{
    use AssertsNoLanguageFileWasWritten;
    use BuildsOrderCurrencySurfaces;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use NumbersInvoicesPerCompany;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const TABLE = 'legal_entity_invoice_numbers';

    private const SAUDI_PRODUCT = 1;

    private const KUWAITI_PRODUCT = 3;

    private const VENDOR = 1;

    /** The Kuwaiti company's series, as the registry freezes it onto an order it sold. */
    private const SERIES = 'KW';

    /** A shape with one of every token, so that what prints is the configured one and not the shipped one. */
    private const FORMAT = '{series}/{country}/{year}-{number:4}';

    private const ADMIN_TEMPLATE = 'admin-views.order.invoice';

    private const VENDOR_TEMPLATE = 'vendor-views.order.invoice';

    protected function setUp(): void
    {
        parent::setUp();

        $this->guardAgainstWrittenLanguageFiles();
        $this->buildOrderCurrencySurfaceWorld();

        // The shipped migrations, not a hand-made copy of them: the unique keys that stop a second number reaching an order are the
        // migration's own, and so is the json column the series key is frozen in. Both are additive and guarded, so running them here is
        // what running them on the server does.
        $this->runShippedMigration('2026_11_27_100100_add_legal_entity_to_orders_table');
        $this->runTheMigrationsOfInvoiceNumbers();
    }

    private function runShippedMigration(string $name): void
    {
        (require database_path('migrations/' . $name . '.php'))->up();
    }

    /** The company that sold this order, frozen onto it the way the registry freezes it: the series key is read from the order and never from the registry as it stands today. */
    private function soldByACompanyWithASeries(object $order, ?string $series = self::SERIES, ?string $from = '2020-01-01'): void
    {
        $company = $series === null ? null : $this->aCompanyThatNumbersItsInvoices(country: $order->storefront_country, series: $series, from: $from);

        DB::table('orders')->where('id', $order->id)->update([
            'legal_entity_id' => $company?->id,
            'entity_snapshot' => json_encode(
                $series === null ? ['legal_name' => 'Lavkoo Kuwait'] : ['legal_name' => 'Lavkoo Kuwait', 'invoice_series_key' => $series],
            ),
        ]);
    }

    private function theSeriesIsSwitchedOn(): void
    {
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => self::FORMAT]);
    }

    private function thePanelInvoiceOf(object $order): string
    {
        $this->openTheAdminPanel();

        return $this->captureRender(self::ADMIN_TEMPLATE, fn () => $this->get(route('admin.orders.generate-invoice', ['id' => $order->id])));
    }

    private function theVendorsInvoiceOf(object $order): string
    {
        $this->openTheVendorPanel(vendorId: self::VENDOR);

        return $this->captureRender(self::VENDOR_TEMPLATE, fn () => $this->get(route('vendor.orders.generate-invoice', ['id' => $order->id])));
    }

    /** @return list<array<string, mixed>> every row of the series, as arrays, in the order they were allocated */
    private function theSeriesRows(): array
    {
        return array_map(static fn (object $row): array => (array) $row, DB::table(self::TABLE)->orderBy('id')->get()->all());
    }

    private function aKuwaitiOrderSoldByTheKuwaitiCompany(?string $series = self::SERIES, ?string $from = '2020-01-01'): object
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->soldByACompanyWithASeries($order, $series, $from);
        $this->itIsDeliveredAndPaid($order);
        $this->sellTheOrderToTheVendor($order, vendorId: self::VENDOR);

        return (object) ((array) DB::table('orders')->where('id', $order->id)->first() + ['customer' => $order->customer]);
    }

    private function itIsDeliveredAndPaid(object $order): void
    {
        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'delivered', 'payment_status' => 'paid']);
    }

    /** The number the configured format produces for this order, worked out from the ORDER's own record rather than from the format's text. */
    private function theNumberThisOrderShouldPrint(object $order, int $number = 1): string
    {
        return self::SERIES
            . '/' . strtoupper((string) ($order->storefront_country ?? ''))
            . '/' . date('Y', strtotime((string) $order->created_at))
            . '-' . str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    /**
     * The switch ships off, so this is the invoice of today and of every day until the owner turns the series on: the order id, and no
     * number beside it. The format is configured here deliberately -- the switch alone has to be enough to keep Saudi Arabia unchanged.
     */
    public function test_with_the_series_switched_off_the_panel_invoice_prints_the_order_id_and_nothing_is_written(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        config(['gcc.invoice.series.format' => self::FORMAT]);

        $document = $this->thePanelInvoiceOf($order);

        $this->assertTheOrderIdIsOn($order, $document);
        $this->assertSame([], $this->theSeriesRows(), 'and with the switch off nothing was allocated: rendering an invoice wrote no row');
        $this->assertStringNotContainsString(
            $this->theNumberThisOrderShouldPrint($order),
            $document,
            'no number reached the page, which is what keeps every invoice byte for byte what it was',
        );
    }

    /** Switching the series on numbers nothing by itself: a company names the day its numbers begin, and until then its invoices are what they were. */
    public function test_with_the_switch_on_a_company_that_names_no_day_still_prints_the_order_id_alone(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany(from: null);
        $this->theSeriesIsSwitchedOn();

        $document = $this->thePanelInvoiceOf($order);

        $this->assertTheOrderIdIsOn($order, $document);
        $this->assertSame((string) $order->id, $this->theNumberUnderItsName($document));
        $this->assertSame([], $this->theSeriesRows());
    }

    /**
     * The clause of the criterion that this file exists for: the number is printed as A ROW OF ITS OWN BESIDE the order id, never in place
     * of it. The order id is what a customer, a courier and the support screens quote, so an invoice that replaced it would break every
     * conversation about an order to gain a tax identifier.
     */
    public function test_the_number_prints_beside_the_order_id_and_never_instead_of_it(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theSeriesIsSwitchedOn();
        $expected = $this->theNumberThisOrderShouldPrint($order);

        $document = $this->thePanelInvoiceOf($order);

        $this->assertStringContainsString($expected, $document, 'the number the configured format produces reaches the rendered page');
        $this->assertTheOrderIdIsOn($order, $document);
    }

    /**
     * Every token of the format is read off THIS ORDER: its own series key, the market it was sold in, and the year it was PLACED -- not
     * today's year, which is the one a reader would expect and the wrong one for an invoice reissued in January.
     *
     * Asserted against the order's own columns rather than against a literal, so that a year rolling over cannot make this case lie.
     */
    public function test_the_tokens_are_read_off_the_order_and_not_invented(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theSeriesIsSwitchedOn();

        $this->thePanelInvoiceOf($order);
        $rows = $this->theSeriesRows();

        $this->assertCount(1, $rows);
        $this->assertSame($this->theNumberThisOrderShouldPrint($order), $rows[0]['formatted']);
        $this->assertSame(self::SERIES, $rows[0]['series_key'], 'the series is the company\'s, frozen on the order');
        $this->assertSame(1, (int) $rows[0]['number'], 'and a company\'s own series starts at one, whatever the order id happens to be');
        $this->assertNotSame((int) $order->id, (int) $rows[0]['number'], 'which is the whole point: the number is not the order id again');
    }

    /**
     * The paper of an order that is no sale yet carries the order id alone, however often it is opened; once the order is delivered the same page carries its
     * number and the day the invoice was issued, which stays that day when the page is opened again later.
     */
    public function test_an_invoice_is_issued_at_the_sale_and_not_by_whoever_looks_at_the_order_first(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        DB::table('orders')->where('id', $order->id)->update(['order_status' => 'pending', 'payment_status' => 'unpaid']);
        $this->theSeriesIsSwitchedOn();

        foreach (['thePanelInvoiceOf', 'theVendorsInvoiceOf', 'theWebsitesCopyOf'] as $open) {
            $document = $this->{$open}($order);
            $this->assertTheOrderIdIsOn($order, $document);
            $this->assertSame((string) $order->id, $this->theNumberUnderItsName($document));
            $this->assertStringNotContainsString('Issued on', $document);
        }
        $this->assertSame([], $this->theSeriesRows(), 'nothing was taken out of the series by looking');

        $this->itIsDeliveredAndPaid($order);
        $this->travelTo('2031-02-03 10:00:00');
        $this->thePanelInvoiceOf($order);
        $this->travelTo('2031-04-05 10:00:00');
        $openedAgain = $this->thePanelInvoiceOf($order);

        $this->assertMatchesRegularExpression('~>Issued on</span><br><span[^>]*>3 February 2031</span>~', $openedAgain);
        $this->assertStringContainsString($this->theNumberThisOrderShouldPrint($order), $openedAgain);
        $this->assertCount(1, $this->theSeriesRows());
    }

    /**
     * Two operators, one invoice, one number. The vendor's own copy of the invoice renders the same partial, so whichever of them opens it
     * first is the one whose request allocates -- and the other must then be shown THAT number, not a second one.
     *
     * This is the idempotence the unique key on order_id exists for, asked where it matters: a vendor quoting a different invoice number
     * from the panel's would be two tax identifiers for one sale.
     */
    public function test_the_vendors_copy_quotes_the_same_number_as_the_panels(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theSeriesIsSwitchedOn();
        $expected = $this->theNumberThisOrderShouldPrint($order);

        $vendorsCopy = $this->theVendorsInvoiceOf($order);
        $this->assertStringContainsString($expected, $vendorsCopy, 'the vendor sees the number, and the vendor\'s request is what issued it');

        $panelsCopy = $this->thePanelInvoiceOf($order);
        $this->assertStringContainsString($expected, $panelsCopy, 'and the panel is shown the same one');
        $this->assertCount(1, $this->theSeriesRows(), 'two renders of one invoice take one number, not two');
    }

    /**
     * An order sold by a company that has no series key keeps the invoice it has today, with the switch on and a format chosen. That is
     * every order of today's platform, and it is what makes the whole mechanism dormant rather than merely switched off.
     */
    public function test_an_order_whose_company_has_no_series_prints_the_order_id_alone(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany(series: null);
        $this->theSeriesIsSwitchedOn();

        $document = $this->thePanelInvoiceOf($order);

        $this->assertTheOrderIdIsOn($order, $document);
        $this->assertSame([], $this->theSeriesRows(), 'no series key, no series: nothing is allocated and nothing is printed');
    }

    /** @return array<string, array{0: string}> the six places one order's invoice is opened, each named by the method that opens it */
    public static function copiesOfAnInvoice(): array
    {
        return [
            "the website's" => ['theWebsitesCopyOf'],
            "the customer app's" => ['theCustomerAppsCopyOf'],
            "the order e-mail's" => ['theOrderMailsCopyOf'],
            "the seller app's" => ['theSellerAppsCopyOf'],
            "the panel's" => ['thePanelInvoiceOf'],
            "the vendor's" => ['theVendorsInvoiceOf'],
        ];
    }

    private function theWebsitesCopyOf(object $order): string
    {
        $this->asTheCustomerOnTheWebsite($order->customer);

        return $this->captureRender(VIEW_FILE_NAMES['order_invoice'], fn () => $this->get(route('generate-invoice', ['id' => $order->id])));
    }

    private function theCustomerAppsCopyOf(object $order): string
    {
        $this->asTheCustomerOnTheWebsite($order->customer)->asCustomer($order->customer);

        return $this->captureRender(VIEW_FILE_NAMES['order_invoice'], fn () => $this->getJson('/api/v1/customer/order/generate-invoice?order_id=' . $order->id)->assertOk());
    }

    /** The file the order e-mail carries, written by the method that writes it. */
    private function theOrderMailsCopyOf(object $order): string
    {
        $this->asAQueueWorker();
        Storage::fake('public');

        return $this->captureRender(VIEW_FILE_NAMES['order_invoice'], fn () => OrderManager::storeInvoice($order->id));
    }

    private function theSellerAppsCopyOf(object $order): string
    {
        if (!Schema::hasColumn('sellers', 'auth_token')) {
            Schema::table('sellers', fn ($table) => $table->text('auth_token')->nullable());
        }
        $token = str_repeat('seller-token-', 4);
        DB::table('sellers')->where('id', self::VENDOR)->update(['auth_token' => $token]);
        $this->asAFreshVisitor();

        return $this->captureRender(self::VENDOR_TEMPLATE, fn () => $this->withHeader('Authorization', "Bearer {$token}")->getJson("/api/v3/seller/orders/{$order->id}/invoice")->assertOk());
    }

    /** Whichever copy is opened first issues the number, and opening it a second time takes no other. */
    #[DataProvider('copiesOfAnInvoice')]
    public function test_the_copy_that_is_opened_first_issues_the_number_once(string $open): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theSeriesIsSwitchedOn();
        $expected = $this->theNumberThisOrderShouldPrint($order);

        foreach (['first', 'second'] as $opening) {
            $this->assertNumberedBesideItsOrderId(expected: $expected, order: $order, document: $this->{$open}($order), copy: "the {$opening}");
            $this->assertCount(1, $this->theSeriesRows(), "the {$opening} opening left the order with the one number it was given");
        }
    }

    /** One order, one number: the customer who downloads the invoice, the e-mail that carried it and the seller who prints it quote the same one. */
    public function test_the_six_copies_of_one_invoice_print_one_number(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theSeriesIsSwitchedOn();
        $expected = $this->theNumberThisOrderShouldPrint($order);

        foreach (self::copiesOfAnInvoice() as $copy => [$open]) {
            $this->assertNumberedBesideItsOrderId(expected: $expected, order: $order, document: $this->{$open}($order), copy: $copy);
        }
        $this->assertCount(1, $this->theSeriesRows());
    }

    /** Everybody who holds the invoice holds the credit notes behind it, and all of them hold one note for one refund (i:859). */
    #[DataProvider('copiesOfAnInvoice')]
    public function test_a_refund_puts_its_credit_note_behind_every_copy_of_the_invoice(string $open): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theSeriesIsSwitchedOn();
        $this->runShippedMigration('2027_03_18_100000_create_legal_entity_credit_notes_table');
        $this->oneRefundWasPaidOn($order, amount: 1.234);

        $this->assertStringNotContainsString('Credit note', $this->{$open}($order), 'credit notes ship off, and the paper is the invoice alone');

        config(['gcc.invoice.credit_notes' => ['enabled' => true, 'format' => '{series}-CN-{number:4}']]);
        foreach (['first', 'second'] as $opening) {
            $document = $this->{$open}($order);
            $note = strip_tags(substr($document, (int) strrpos($document, '<pagebreak')));

            foreach (['Credit note', self::SERIES . '-CN-0001', $this->theNumberThisOrderShouldPrint($order), (string) $order->id, $this->moneyOfThatOrder($order, 1.234)] as $printed) {
                $this->assertStringContainsString($printed, $note, "the {$opening} opening");
            }
            $this->assertSame(1, DB::table('legal_entity_credit_notes')->count());
        }
    }

    private function oneRefundWasPaidOn(object $order, float $amount): void
    {
        $whatIsRead = [
            'refund_requests' => ['order_id', 'status', 'amount'],
            'refund_transactions' => ['refund_id', 'payment_method'],
            'wallet_transactions' => ['user_id', 'transaction_type', 'reference', 'credit'],
        ];
        foreach ($whatIsRead as $table => $columns) {
            if (!Schema::hasTable($table)) {
                Schema::create($table, static function ($blueprint) use ($columns): void {
                    $blueprint->id();
                    array_map(static fn (string $column) => $blueprint->string($column)->nullable(), $columns);
                    $blueprint->timestamps();
                });
            }
        }
        $line = DB::table('order_details')->where('order_id', $order->id)->value('id');
        $refund = ['order_id' => $order->id, 'status' => 'refunded', 'amount' => $amount, 'order_details_id' => $line, 'customer_id' => $order->customer->id];
        DB::table('refund_requests')->insert(array_intersect_key($refund, array_flip(Schema::getColumnListing('refund_requests'))));
    }

    /** The order id stands under its own name whatever the number of the invoice is: the first fact of the strip. */
    private function assertTheOrderIdIsOn(object $order, string $document): void
    {
        $this->assertMatchesRegularExpression('~Order ID</span><br><span[^>]*>' . $order->id . '</span>~', $document, 'the order id is what a customer, a courier and the support screens quote');
    }

    private function assertNumberedBesideItsOrderId(string $expected, object $order, string $document, string $copy): void
    {
        $this->assertTheOrderIdIsOn($order, $document);
        $this->assertSame($expected, $this->theNumberUnderItsName($document), "{$copy} copy does not carry the number under its title");
    }

    private function theNumberUnderItsName(string $document): ?string
    {
        return preg_match('~<span class="deed-number"[^>]*>([^<]*)</span>~', $document, $found) === 1 ? $found[1] : null;
    }

    /** @return list<string> the names in the strip under the title, in their order; the currency beside the total is not one of them */
    private function theFactsOfItsStrip(string $document): array
    {
        preg_match('~<table class="deed-strip".*?</table>~s', $document, $strip);
        preg_match_all('~<span class="deed-quiet">([^<]*)</span>~', $strip[0], $names);

        return array_map(static fn (string $name): string => trim((string) preg_replace('~ [A-Z]{3}$~', '', $name)), $names[1]);
    }

    /**
     * The customer's copy while the series is off, as it was where the number would stand, and with the series table not so much as asked
     * for: it does not exist here, and a copy that read it would be an error page instead of an invoice.
     */
    #[DataProvider('customersCopies')]
    public function test_the_customers_copy_is_what_it_was_while_the_series_is_off(string $open): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        config(['gcc.invoice.series.format' => self::FORMAT]);
        Schema::drop(self::TABLE);
        DB::enableQueryLog();

        $document = $this->{$open}($order);

        $this->assertSame((string) $order->id, $this->theNumberUnderItsName($document));
        $this->assertSame(['Order ID', 'Order date', 'Status', 'Invoice total'], $this->theFactsOfItsStrip($document));
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => str_contains($query, self::TABLE)));
    }

    /**
     * The one copy nobody opens: the order e-mail's is made by the checkout itself, and it is made once the order is committed. While it was made
     * inside the transaction that writes the order, the series stayed locked until the whole checkout committed, and orders of one company placed
     * at one instant were refused with a deadlock.
     *
     * This order is to be paid at the door, so what the customer is sent is the copy of an order and no invoice: it carries no number, and none was taken.
     */
    public function test_the_order_mails_copy_is_made_after_the_order_is_committed(): void
    {
        $this->aCheckoutWritesTheOrderMail();
        $transactionsOpenAtEachCopy = [];
        View::composer(VIEW_FILE_NAMES['order_invoice'], function () use (&$transactionsOpenAtEachCopy): void {
            $transactionsOpenAtEachCopy[] = DB::transactionLevel();
        });

        $order = null;
        $document = $this->captureRender(VIEW_FILE_NAMES['order_invoice'], function () use (&$order): void {
            $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        });

        $this->assertSame([0], array_unique($transactionsOpenAtEachCopy), 'a copy was made while the checkout still held its locks');
        $this->assertTheOrderIdIsOn($order, $document);
        $this->assertSame((string) $order->id, $this->theNumberUnderItsName($document));
        $this->assertSame([], $this->theSeriesRows());
        $this->assertCount(1, array_filter(array_column($this->theMailsOfTheCheckout(), 'attachmentPath')), 'the customer\'s mail carries the copy and the shop\'s does not');
    }

    /** An order that is already placed is not lost to a paper: the e-mail goes without its attachment, and the checkout answers as it always does. */
    public function test_a_copy_that_cannot_be_made_costs_the_mail_its_attachment_and_not_the_order(): void
    {
        $this->aCheckoutWritesTheOrderMail();
        View::composer(VIEW_FILE_NAMES['order_invoice'], static fn () => throw new RuntimeException('the paper cannot be made'));

        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);

        $this->assertSame(1, DB::table('orders')->where('id', $order->id)->count());
        $this->assertCount(2, $this->theMailsOfTheCheckout(), 'the customer is told and so is the shop');
        $this->assertSame([], array_column($this->theMailsOfTheCheckout(), 'attachmentPath'));
    }

    /** A checkout that sends its mails, of a market whose company has a series: the sale itself records the company it was made by. */
    private function aCheckoutWritesTheOrderMail(): void
    {
        $this->openTheAdminPanel();
        $this->switchTheOrderMailOn();
        app(LegalEntityRegistry::class)->flush();
        $this->aCompanyThatNumbersItsInvoices(country: 'KW', series: self::SERIES);
        config(['gcc.storefronts.legal_entities.enabled' => true]);
        $this->theSeriesIsSwitchedOn();
        Storage::fake('public');
        Queue::fake();
    }

    /** @return list<array<string, mixed>> what each e-mail the checkout queued is written from: the customer's and the shop's */
    private function theMailsOfTheCheckout(): array
    {
        $events = array_map(static fn (array $queued): object => $queued['job']->data[0], Queue::pushedJobs()[CallQueuedListener::class] ?? []);

        return array_values(array_map(
            static fn (object $event): array => $event->data,
            array_filter($events, static fn (object $event): bool => $event instanceof OrderPlacedEvent && $event->email !== null),
        ));
    }

    /** @return array<string, array{0: string}> the three places a customer's own copy comes from */
    public static function customersCopies(): array
    {
        return array_slice(self::copiesOfAnInvoice(), 0, 3);
    }

    /**
     * A Saudi order of a Saudi company with a series: its order number stands where it always stood, as it always read, and the company's number
     * is a second fact beside it. A Saudi order that records no company, which is every one of today's, prints its order number and nothing else.
     */
    public function test_a_saudi_order_keeps_its_order_number_with_a_company_and_without_one(): void
    {
        $order = $this->placeOrderFrom(country: 'SA', productId: self::SAUDI_PRODUCT);
        $this->itIsDeliveredAndPaid($order);
        $this->theSeriesIsSwitchedOn();

        $withoutACompany = $this->theWebsitesCopyOf($order);
        $this->soldByACompanyWithASeries($order, series: 'SA');
        $withACompany = $this->theWebsitesCopyOf($order);

        $fromThePartiesOn = static fn (string $document): string => strstr($document, '<table class="deed-parties">');

        $this->assertSame((string) $order->id, $this->theNumberUnderItsName($withoutACompany));
        $this->assertSame('SA', substr((string) $this->theNumberUnderItsName($withACompany), 0, 2));
        $this->assertTheOrderIdIsOn($order, $withACompany);
        $this->assertSame(['Issued on'], array_values(array_diff($this->theFactsOfItsStrip($withACompany), $this->theFactsOfItsStrip($withoutACompany))));
        $this->assertSame(
            $fromThePartiesOn($withoutACompany),
            $fromThePartiesOn($withACompany),
            'the number and its day stand at the head: from the parties to the last line every byte is the invoice without a company',
        );
    }
}
