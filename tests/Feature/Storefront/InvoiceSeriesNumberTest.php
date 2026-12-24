<?php

namespace Tests\Feature\Storefront;

use App\Models\LegalEntity;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\NumbersInvoicesPerCompany;
use Tests\TestCase;

/**
 * When, from which day and in which shape an order takes an invoice number of the company that sold it (GCC-13, D1-03; the owner's decision 1 of 2026-12-24).
 *
 * What the number looks like on the papers is InvoiceSeriesNumberOnTheScreenTest's, what happens to a sale whose paper nobody opens is
 * TheInvoicesNobodyOpensAreNumberedTest's, and what holds when several are numbered at one instant is InvoiceNumberConcurrencyTest's, on a real engine.
 */
class InvoiceSeriesNumberTest extends TestCase
{
    use NumbersInvoicesPerCompany;

    private const TABLE = 'legal_entity_invoice_numbers';

    private LegalEntity $saudi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTheTablesOfInvoiceNumbers();
        $this->runTheMigrationsOfInvoiceNumbers();
        $this->saudi = $this->aCompanyThatNumbersItsInvoices(country: 'SA', series: 'SA01', from: '2026-01-01');
        config(['gcc.invoice.series.enabled' => true]);
    }

    protected function tearDown(): void
    {
        $this->dropTheTablesOfInvoiceNumbers();

        parent::tearDown();
    }

    public function test_it_ships_off_with_the_shape_every_company_numbers_in(): void
    {
        $this->assertSame(['enabled' => false, 'format' => '{series}-{number:6}'], (require config_path('gcc.php'))['invoice']['series']);

        config(['gcc.invoice.series.enabled' => false]);

        $this->assertNull($this->numberOf($this->anOrder(id: 1)));
        $this->assertSame(0, DB::table(self::TABLE)->count(), 'nothing is written while it is off');
    }

    public function test_an_order_keeps_its_first_number_and_each_company_has_its_own_sequence(): void
    {
        $kuwaiti = $this->aCompanyThatNumbersItsInvoices(country: 'KW', series: 'KW01', from: '2026-01-01');

        $this->assertSame('SA01-000001', $this->numberOf($this->anOrder(id: 10)));
        $this->assertSame('SA01-000002', $this->numberOf($this->anOrder(id: 11)), 'the next invoice of a company takes the next number of its series');
        $this->assertSame('KW01-000001', $this->numberOf($this->anOrder(id: 12, company: $kuwaiti)), 'and another company starts from one');
        $this->assertSame('SA01-000001', $this->numberOf($this->anOrder(id: 10)), 'an invoice opened again has the number it was given');
        $this->assertSame(3, DB::table(self::TABLE)->count());
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> what became of the order, of its money, and whether it is a sale */
    public static function whatBecameOfAnOrder(): array
    {
        return [
            'placed and not paid' => ['pending', 'unpaid', false],
            'on its way and not paid' => ['out_for_delivery', 'unpaid', false],
            'cancelled before anybody paid' => ['canceled', 'unpaid', false],
            'that could not be delivered' => ['failed', 'unpaid', false],
            'placed and paid' => ['pending', 'paid', true],
            'delivered, its money still to be collected' => ['delivered', 'unpaid', true],
            'delivered and paid' => ['delivered', 'paid', true],
            'paid and cancelled' => ['canceled', 'paid', true],
            'paid and returned' => ['returned', 'paid', true],
        ];
    }

    #[DataProvider('whatBecameOfAnOrder')]
    public function test_an_order_takes_its_number_when_it_is_paid_or_delivered_and_not_before(string $orderStatus, string $paymentStatus, bool $isASale): void
    {
        $order = $this->anOrder(id: 20, orderStatus: $orderStatus, paymentStatus: $paymentStatus);

        $this->assertSame($isASale ? 'SA01-000001' : null, $this->numberOf($order));
        $this->assertSame($isASale ? 1 : 0, DB::table(self::TABLE)->count(), 'looking at an order that is no sale takes nothing out of the series');
    }

    /** A number that a customer holds is not taken back: not when the sale is undone, not when the company starts later, and not when the shape changes. */
    public function test_a_number_that_was_given_stays_whatever_changes_after_it(): void
    {
        $given = $this->numberOf($this->anOrder(id: 30));

        $this->saudi->update(['invoices_numbered_from' => '2030-01-01', 'invoice_number_format' => 'CHANGED-{number}']);
        config(['gcc.invoice.series.format' => 'ALSO-{number}']);
        $undone = $this->anOrder(id: 30, orderStatus: 'returned', paymentStatus: 'unpaid');

        $this->assertSame($given, $this->numberOf($this->anOrder(id: 30)));
        $this->assertSame($given, $this->numberOf($undone));
        $this->assertSame($given, app(InvoiceNumberAllocator::class)->of($undone));
    }

    /** An invoice handed out before the company numbered its own keeps the order number it carries, however often it is opened. */
    public function test_an_order_placed_before_its_company_numbered_its_invoices_keeps_the_invoice_it_has(): void
    {
        $this->saudi->update(['invoices_numbered_from' => '2026-07-01']);

        $this->assertNull($this->numberOf($this->anOrder(id: 40, placedAt: '2026-06-30 23:59:59')));
        $this->assertSame('SA01-000001', $this->numberOf($this->anOrder(id: 41, placedAt: '2026-07-01 00:00:00')), 'the first order of that day is the first invoice');

        $this->saudi->update(['invoices_numbered_from' => null]);
        $this->assertNull($this->numberOf($this->anOrder(id: 42, placedAt: '2026-08-01 00:00:00')), 'a company that names no day numbers nothing');
        $this->assertSame(1, DB::table(self::TABLE)->count());
    }

    public function test_an_order_that_records_no_company_or_a_company_without_a_series_is_not_numbered(): void
    {
        $this->assertNull($this->numberOf($this->anOrder(id: 50, series: null)));

        $ofNobody = $this->anOrder(id: 51);
        $ofNobody->legal_entity_id = null;

        $this->assertNull($this->numberOf($ofNobody));
        $this->assertSame(0, DB::table(self::TABLE)->count());
    }

    public function test_a_company_numbers_in_the_shape_its_country_asks_for_and_the_others_in_the_platforms(): void
    {
        $emirati = $this->aCompanyThatNumbersItsInvoices(country: 'AE', series: 'AE01', from: '2026-01-01', format: '{country}/{year}/{series}/{number:4}');

        $this->assertSame('AE/2026/AE01/0001', $this->numberOf($this->anOrder(id: 60, company: $emirati, soldIn: 'AE')));
        $this->assertSame('SA01-000001', $this->numberOf($this->anOrder(id: 61)));
    }

    /** @return array<string, array{0: string}> */
    public static function shapesNoPaperCanBeNumberedIn(): array
    {
        return [
            'it names no number' => ['INV-{series}'],
            'it holds a token there is none of' => ['{series}-{month}-{number}'],
            'a brace is left open' => ['{series}-{number'],
            'it prints more than a paper has room for' => ['{number:70}'],
        ];
    }

    /** A number nobody can read is worse on a tax paper than none, and a shape that was typed wrong is not quietly replaced by another. */
    #[DataProvider('shapesNoPaperCanBeNumberedIn')]
    public function test_a_shape_that_cannot_be_drawn_numbers_nothing(string $format): void
    {
        config(['gcc.invoice.series.format' => $format]);
        $this->assertNull($this->numberOf($this->anOrder(id: 70)), 'the shape of the platform');

        config(['gcc.invoice.series.format' => '{series}-{number:6}']);
        $this->saudi->update(['invoice_number_format' => $format]);
        $this->assertNull($this->numberOf($this->anOrder(id: 71)), 'the shape of the company');

        $this->assertNull(app(InvoiceNumberAllocator::class)->firstNumberOf($this->saudi->fresh()));
        $this->assertSame(0, DB::table(self::TABLE)->count());
    }

    /** The sequence is the company's, and a company has one in its country: what two shops there sell is numbered in one series that reads the same. */
    public function test_two_shops_of_one_company_number_their_invoices_in_one_sequence_that_names_the_country(): void
    {
        config([
            'gcc.invoice.series.format' => '{country}-{number:4}',
            'gcc.storefronts.countries.XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA'],
        ]);

        $numbers = array_map(
            fn (string $soldIn, int $id): ?string => $this->numberOf($this->anOrder(id: $id, soldIn: $soldIn)),
            ['SA', 'XA', 'SA'],
            [80, 81, 82],
        );

        $this->assertSame(['SA-0001', 'SA-0002', 'SA-0003'], $numbers);
    }

    public function test_the_day_an_invoice_was_issued_is_the_day_its_number_was_given(): void
    {
        $order = $this->anOrder(id: 90, placedAt: '2026-03-04 05:06:07');
        $this->assertNull(app(InvoiceNumberAllocator::class)->issuedAt($order));

        Carbon::setTestNow('2026-03-09 10:00:00');
        $this->numberOf($order);
        Carbon::setTestNow('2026-05-01 10:00:00');

        $this->assertSame('2026-03-09', app(InvoiceNumberAllocator::class)->issuedAt($order)?->toDateString());
        Carbon::setTestNow();
    }

    /** Rolling back would forget which numbers customers hold, and the company would hand them out a second time. */
    public function test_the_numbers_and_the_day_they_began_are_not_rolled_back_once_a_company_uses_them(): void
    {
        $this->numberOf($this->anOrder(id: 95));

        foreach (['2027_02_02_100000_create_legal_entity_invoice_numbers_table', '2027_03_22_100000_say_from_which_day_a_company_numbers_its_invoices'] as $migration) {
            try {
                (require database_path("migrations/{$migration}.php"))->down();
                $this->fail("{$migration} was rolled back");
            } catch (RuntimeException $refused) {
                $this->assertStringContainsString('Rolling this migration back would', $refused->getMessage());
            }
        }

        DB::table(self::TABLE)->delete();
        $this->saudi->update(['invoices_numbered_from' => null]);
        (require database_path('migrations/2027_02_02_100000_create_legal_entity_invoice_numbers_table.php'))->down();
        (require database_path('migrations/2027_03_22_100000_say_from_which_day_a_company_numbers_its_invoices.php'))->down();

        $this->assertFalse(DB::getSchemaBuilder()->hasTable(self::TABLE));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumns('legal_entities', ['invoices_numbered_from']));
        $this->assertFalse(DB::getSchemaBuilder()->hasColumns('legal_entities', ['invoice_number_format']));
    }

    private function numberOf(object $order): ?string
    {
        return app(InvoiceNumberAllocator::class)->allocate($order);
    }

    /** An order as the invoice reads one: the company it was sold by, and the key of its series, are frozen on it. */
    private function anOrder(
        int $id,
        ?LegalEntity $company = null,
        ?string $series = 'its company\'s',
        string $placedAt = '2026-03-04 05:06:07',
        string $soldIn = 'SA',
        string $orderStatus = 'delivered',
        string $paymentStatus = 'paid',
    ): object {
        $company ??= $this->saudi;

        return (object) [
            'id' => $id,
            'legal_entity_id' => $company->id,
            'entity_snapshot' => json_encode(['legal_name' => $company->legal_name, 'invoice_series_key' => $series === null ? null : $company->invoice_series_key]),
            'storefront_country' => $soldIn,
            'order_status' => $orderStatus,
            'payment_status' => $paymentStatus,
            'created_at' => $placedAt,
        ];
    }
}
