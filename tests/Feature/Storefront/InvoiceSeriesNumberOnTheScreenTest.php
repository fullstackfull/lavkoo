<?php

namespace Tests\Feature\Storefront;

use App\Events\OrderPlacedEvent;
use App\Models\LegalEntity;
use App\Services\Storefront\InvoiceNumberAllocator;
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
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;

/**
 * The second and third of d:75's three deferrals: THE RENDERED INVOICE and THE OPERATOR'S SCREENS (GCC-13, D1-03). The first -- two
 * simultaneous allocations of one order on a real engine -- was driven in round 11 by Tests\Feature\Concurrency\InvoiceNumberConcurrencyTest,
 * which found and fixed a deadlock; this drives the two that were left, and leaves the row's residual as the owner's decision alone.
 *
 * Every figure here is read out of the template a real route renders, inside that request, through the panel's own `generate-invoice` route
 * and the vendor panel's. Nothing calls the allocator directly: InvoiceSeriesNumberTest already asks it what it answers, and what was never
 * asked is what an operator SEES -- whether the number reaches the page, whether it stands beside the order id or in place of it, and whether
 * two operators looking at one invoice quote one number.
 *
 * **What this says about the moment of assignment, which is the OWNER'S and not this test's.** The partial allocates while it renders, so
 * OPENING AN INVOICE IS WHAT ISSUES ITS NUMBER -- on a GET, from the panel or from the vendor's own copy, whoever gets there first. The
 * allocator's docblock states that reading ("this allocates at issuance -- the first time an invoice of that order is rendered") and the
 * criterion reserves the choice to the owner. So the case below pins the behaviour and names it rather than approving it: if the owner wants
 * a number issued when an invoice is SENT and not when it is looked at, this test is the one that has to change, and it says so.
 *
 * Saudi Arabia is unchanged throughout, which is the first two cases: with the switch off, or with no format chosen, the page prints the order
 * id exactly as it prints today and the series table stays empty.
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
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const TABLE = 'legal_entity_invoice_numbers';

    private const SAUDI_PRODUCT = 1;

    private const KUWAITI_PRODUCT = 3;

    private const VENDOR = 1;

    /** The Kuwaiti company's series, as the registry freezes it onto an order it sold. */
    private const SERIES = 'KW';

    /** A shape with one of every token, so that what prints is the owner's format and not an invented one. */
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
        $this->runShippedMigration('2027_02_02_100000_create_legal_entity_invoice_numbers_table');
    }

    private function runShippedMigration(string $name): void
    {
        (require database_path('migrations/' . $name . '.php'))->up();
    }

    /** The company that sold this order, frozen onto it the way the registry freezes it: the series key is read from the order and never from the registry as it stands today. */
    private function soldByACompanyWithASeries(object $order, ?string $series = self::SERIES): void
    {
        DB::table('orders')->where('id', $order->id)->update([
            'legal_entity_id' => $series === null ? null : 7,
            'entity_snapshot' => json_encode(
                $series === null ? ['legal_name' => 'Lavkoo Kuwait'] : ['legal_name' => 'Lavkoo Kuwait', 'invoice_series_key' => $series],
            ),
        ]);
    }

    /** The owner's two decisions, as config: whether the series runs at all, and what an invoice number looks like. Neither has a default that numbers anything. */
    private function theOwnerSwitchesTheSeriesOn(?string $format = self::FORMAT): void
    {
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => $format]);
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

    private function aKuwaitiOrderSoldByTheKuwaitiCompany(?string $series = self::SERIES): object
    {
        $order = $this->placeOrderFrom(country: 'KW', productId: self::KUWAITI_PRODUCT);
        $this->soldByACompanyWithASeries($order, $series);
        $this->sellTheOrderToTheVendor($order, vendorId: self::VENDOR);

        return (object) ((array) DB::table('orders')->where('id', $order->id)->first() + ['customer' => $order->customer]);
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

        $this->assertStringContainsString('#' . $order->id, $document, 'the order id is what the invoice has always printed and it still prints it');
        $this->assertSame([], $this->theSeriesRows(), 'and with the switch off nothing was allocated: rendering an invoice wrote no row');
        $this->assertStringNotContainsString(
            $this->theNumberThisOrderShouldPrint($order),
            $document,
            'no number reached the page, which is what keeps every invoice byte for byte what it was',
        );
    }

    /**
     * The format has no default, on purpose: an invoice number's shape is a legal and fiscal choice and a made-up one would be a made-up
     * identifier on a tax document. So the switch on its own numbers nothing, and the page is unchanged.
     */
    public function test_with_the_switch_on_but_no_format_chosen_the_invoice_is_still_unchanged(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theOwnerSwitchesTheSeriesOn(format: null);

        $document = $this->thePanelInvoiceOf($order);

        $this->assertStringContainsString('#' . $order->id, $document);
        $this->assertSame([], $this->theSeriesRows(), 'a switch with no format allocates nothing, so an operator cannot turn numbering on by halves');
    }

    /** A format that names no number is not a series, so it is ignored as completely as no format at all. */
    public function test_a_format_that_names_no_number_is_not_a_series(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theOwnerSwitchesTheSeriesOn(format: 'INV-{year}-{country}');

        $this->assertStringContainsString('#' . $order->id, $this->thePanelInvoiceOf($order));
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
        $this->theOwnerSwitchesTheSeriesOn();
        $expected = $this->theNumberThisOrderShouldPrint($order);

        $document = $this->thePanelInvoiceOf($order);

        $this->assertStringContainsString($expected, $document, 'the number the owner\'s format produces reaches the rendered page');
        $this->assertStringContainsString('#' . $order->id, $document, 'and the order id is still on it');
        $this->assertLessThan(
            strpos($document, $expected),
            strpos($document, '#' . $order->id),
            'the order id comes first and the number is a row beneath it: a page that prints the number where the id was has replaced it, '
            . 'whatever both strings being present would suggest',
        );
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
        $this->theOwnerSwitchesTheSeriesOn();

        $this->thePanelInvoiceOf($order);
        $rows = $this->theSeriesRows();

        $this->assertCount(1, $rows);
        $this->assertSame($this->theNumberThisOrderShouldPrint($order), $rows[0]['formatted']);
        $this->assertSame(self::SERIES, $rows[0]['series_key'], 'the series is the company\'s, frozen on the order');
        $this->assertSame(1, (int) $rows[0]['number'], 'and a company\'s own series starts at one, whatever the order id happens to be');
        $this->assertNotSame((int) $order->id, (int) $rows[0]['number'], 'which is the whole point: the number is not the order id again');
    }

    /**
     * WHAT ISSUES THE NUMBER IS THE RENDER, and that is the owner's decision to move, not this test's to approve. Before anybody opens the
     * invoice the order has no number; one GET of the panel's invoice route gives it one, with the moment recorded.
     *
     * Written down because it is a consequence an operator can feel: a number is spent by LOOKING at an invoice, so an invoice opened and
     * never sent has taken a number out of a company's series, and the series stays gapless only because the number stays with that order.
     * If the owner rules that assignment belongs at sending, or at payment, this case is the one that fails and the one to rewrite.
     */
    public function test_the_render_is_what_issues_the_number_which_is_the_owners_decision_to_move(): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        $this->theOwnerSwitchesTheSeriesOn();

        $this->assertNull(app(InvoiceNumberAllocator::class)->of($order), 'an order nobody has looked at has no number');
        $this->assertSame([], $this->theSeriesRows());

        $this->thePanelInvoiceOf($order);

        $rows = $this->theSeriesRows();
        $this->assertCount(1, $rows, 'one render, one number');
        $this->assertSame((int) $order->id, (int) $rows[0]['order_id']);
        $this->assertNotNull($rows[0]['allocated_at'], 'and the moment it was issued is recorded, because a tax document\'s number has one');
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
        $this->theOwnerSwitchesTheSeriesOn();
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
        $this->theOwnerSwitchesTheSeriesOn();

        $document = $this->thePanelInvoiceOf($order);

        $this->assertStringContainsString('#' . $order->id, $document);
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
        $this->theOwnerSwitchesTheSeriesOn();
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
        $this->theOwnerSwitchesTheSeriesOn();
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
        $this->theOwnerSwitchesTheSeriesOn();
        $this->runShippedMigration('2027_03_18_100000_create_legal_entity_credit_notes_table');
        $this->oneRefundWasPaidOn($order, amount: 1.234);

        $this->assertStringNotContainsString('Credit note', $this->{$open}($order), 'credit notes ship off, and the paper is the invoice alone');

        config(['gcc.invoice.credit_notes' => ['enabled' => true, 'format' => '{series}-CN-{number:4}']]);
        foreach (['first', 'second'] as $opening) {
            $document = $this->{$open}($order);
            $note = strip_tags(substr($document, (int) strrpos($document, 'page-break-before')));

            foreach (['Credit note', self::SERIES . '-CN-0001', $this->theNumberThisOrderShouldPrint($order), '#' . $order->id, $this->moneyOfThatOrder($order, 1.234)] as $printed) {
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

    private function assertNumberedBesideItsOrderId(string $expected, object $order, string $document, string $copy): void
    {
        $this->assertMatchesRegularExpression(
            '~#' . $order->id . '</span></td>\s*</tr>\s*<tr>\s*<td[^>]*>Invoice number</td>\s*<td[^>]*>: <span[^>]*>' . preg_quote($expected, '~') . '</span>~',
            $document,
            "{$copy} copy does not print the number on a row of its own under the order id",
        );
    }

    /**
     * The customer's copy while the series is off, byte for byte where the number would stand, and with the series table not so much as asked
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

        $this->assertStringContainsString(<<<HTML
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">Order ID</td>
                                        <td class="px-2 pt-1 pb-1">: <span class="text-dark">#{$order->id}</span></td>
                                    </tr>
                                    <tr>
                                        <td class="px-2 pt-1 pb-1">Status</td>
                HTML, $document);
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => str_contains($query, self::TABLE)));
    }

    /**
     * The one copy nobody opens: the order e-mail's is made by the checkout itself, and it is made once the order is committed. While it was made
     * inside the transaction that writes the order, the series stayed locked until the whole checkout committed, and orders of one company placed
     * at one instant were refused with a deadlock.
     */
    public function test_the_order_mails_copy_is_made_after_the_order_is_committed_and_carries_its_number(): void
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
        $this->assertNumberedBesideItsOrderId(expected: $this->theNumberThisOrderShouldPrint($order), order: $order, document: $document, copy: "the e-mail's");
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
        $this->runShippedMigration('2026_11_27_100000_create_legal_entities_table');
        app(LegalEntityRegistry::class)->flush();
        LegalEntity::query()->create(['country' => 'KW', 'legal_name' => 'Kuwaiti company', 'invoice_series_key' => self::SERIES, 'status' => true]);
        config(['gcc.storefronts.legal_entities.enabled' => true]);
        $this->theOwnerSwitchesTheSeriesOn();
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
        $this->theOwnerSwitchesTheSeriesOn();

        $withoutACompany = $this->theWebsitesCopyOf($order);
        $this->soldByACompanyWithASeries($order, series: 'SA');
        $withACompany = $this->theWebsitesCopyOf($order);

        $this->assertStringNotContainsString('Invoice number', $withoutACompany);
        $this->assertStringContainsString('Invoice number', $withACompany);
        $this->assertSame(
            $withoutACompany,
            preg_replace('~<tr>\s*<td class="px-2 pt-1 pb-1">Invoice number</td>.*?</tr>\n~s', '', $withACompany),
            'the number is a row that was added: take it out and every other byte is the invoice without a company',
        );
    }

    /**
     * WHAT AN ORDER'S STATE HAS TO DO WITH IT TODAY: nothing. The number is given when a copy is rendered and no copy asks what became of the
     * order, so an order that is still pending, one that was cancelled before anybody paid for it and one that failed each take a number the
     * first time anybody opens their invoice, the customer included. Said here and not approved: the moment is the owner's.
     */
    #[DataProvider('statesOfAnOrder')]
    public function test_an_order_takes_a_number_for_being_looked_at_whatever_became_of_it(string $orderStatus, string $paymentStatus): void
    {
        $order = $this->aKuwaitiOrderSoldByTheKuwaitiCompany();
        DB::table('orders')->where('id', $order->id)->update(['order_status' => $orderStatus, 'payment_status' => $paymentStatus]);
        $this->theOwnerSwitchesTheSeriesOn();

        $this->theWebsitesCopyOf($order);

        $this->assertSame([(int) $order->id], array_map(static fn (array $row): int => (int) $row['order_id'], $this->theSeriesRows()));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function statesOfAnOrder(): array
    {
        return [
            'pending and not paid' => ['pending', 'unpaid'],
            'cancelled before it was paid' => ['canceled', 'unpaid'],
            'failed to deliver' => ['failed', 'unpaid'],
            'returned' => ['returned', 'paid'],
        ];
    }
}
