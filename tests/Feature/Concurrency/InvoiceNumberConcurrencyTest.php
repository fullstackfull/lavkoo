<?php

namespace Tests\Feature\Concurrency;

use App\Services\Refund\CreditNotes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\NumbersInvoicesPerCompany;
use Tests\TestCase;

/**
 * The verification D1-03's card deferred: several invoices of one company numbered at the same instant, in separate PHP processes, against
 * a real MySQL or MariaDB.
 *
 * A tax authority reads a company's invoice series as the company's own -- unbroken, gapless, each number used once. Everything that makes
 * that true under load is engine behaviour and INVISIBLE on SQLite: `lockForUpdate` compiles to nothing there, in-memory SQLite is private
 * to one process, and the two unique keys are the floor under the lock rather than the lock itself. So this is the only place the series
 * can be shown to hold:
 *
 *  - four orders of one company, numbered at once, take 1, 2, 3 and 4 -- not two 1s and no 5;
 *  - one order asked for by four processes at once gets ONE number and one row, which is what the unique key on `order_id` is for, and two different papers of
 *    it opened at once print that one number;
 *  - two companies do not wait for each other: each series starts at 1, and a Kuwaiti invoice is not numbered after a Saudi one.
 *
 * The table is made by the shipped migration and not by a hand-written schema, because the unique keys being tested are the migration's.
 */
class InvoiceNumberConcurrencyTest extends TestCase
{
    use NumbersInvoicesPerCompany;

    private const TABLE = 'legal_entity_invoice_numbers';

    private const FORMAT = '{series}-{year}-{number:4}';

    /** What every copy of an invoice includes for its number, and what the two receipts of the till do. */
    private const LINE_OF_AN_INVOICE = 'partials.invoice._series-number';

    private const LINE_OF_A_RECEIPT = 'partials.invoice._receipt-series-number';

    /** @var array<string, int> the company that numbers its invoices in each series */
    private array $companyOf = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process and lockForUpdate is a no-op there.');
        }

        $this->dropTheTablesOfInvoiceNumbers();
        $this->runTheMigrationsOfInvoiceNumbers();
        foreach (['SA', 'KW', 'AE', 'BH'] as $country) {
            $this->companyOf["{$country}01"] = $this->aCompanyThatNumbersItsInvoices(country: $country, series: "{$country}01")->id;
        }
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => self::FORMAT]);
    }

    protected function tearDown(): void
    {
        $this->dropTheTablesOfInvoiceNumbers();

        parent::tearDown();
    }

    /** @return array<string, mixed> what a worker is told of an order that one company sold */
    private function anOrderOf(string $series, int $order, array $andAlso = []): array
    {
        return ['order' => $order, 'series' => $series, 'entity' => $this->companyOf[$series], 'format' => self::FORMAT] + $andAlso;
    }

    /** @param list<array<string, mixed>> $reports */
    private function assertEveryWorkerSucceeded(array $reports): void
    {
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "worker {$index} failed: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }
    }

    /** @param list<array<string,mixed>> $arguments @return list<array<string, mixed>> */
    private function allocateAtOnce(array $arguments, string $operation = 'invoice.allocate'): array
    {
        $reports = ConcurrentRunner::run($operation, $arguments);
        $this->assertEveryWorkerSucceeded($reports);
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes did not overlap, so nothing was raced');

        return $reports;
    }

    /** @param list<array<string, mixed>> $reports @return list<string> what each worker reported as the number it printed */
    private function numbersPrinted(array $reports): array
    {
        $printed = array_values(array_map('strval', array_column(array_column($reports, 'result'), 'formatted')));
        sort($printed);

        return $printed;
    }

    public function test_four_invoices_of_one_company_numbered_at_once_take_four_numbers_in_sequence(): void
    {
        $reports = $this->allocateAtOnce(array_map(
            fn (int $order): array => $this->anOrderOf(series: 'SA01', order: $order),
            [101, 102, 103, 104],
        ));

        $this->assertSame(
            ['SA01-2026-0001', 'SA01-2026-0002', 'SA01-2026-0003', 'SA01-2026-0004'],
            $this->numbersPrinted($reports),
            'two invoices of one company took the same number, or the series skipped one',
        );
        $this->assertSame([1, 2, 3, 4], DB::table(self::TABLE)->orderBy('number')->pluck('number')->map(static fn (mixed $n): int => (int) $n)->all());
        $this->assertSame(4, DB::table(self::TABLE)->distinct()->count('order_id'), 'the four numbers were not given to four different orders');
    }

    public function test_one_order_asked_for_by_four_processes_at_once_gets_one_number(): void
    {
        $reports = $this->allocateAtOnce(array_fill(0, 4, $this->anOrderOf(series: 'SA01', order: 201)));

        $this->assertSame(['SA01-2026-0001'], array_values(array_unique($this->numbersPrinted($reports))), 'one order was given more than one invoice number');
        $this->assertSame(1, DB::table(self::TABLE)->count(), 'one order left more than one row in the series');
    }

    /** Two people open two papers of one order: a customer downloads their copy of the invoice while the counter prints the receipt. */
    public function test_two_papers_of_one_order_opened_at_once_print_one_number(): void
    {
        $reports = $this->allocateAtOnce(
            arguments: array_map(
                fn (string $paper): array => $this->anOrderOf(series: 'SA01', order: 211, andAlso: ['paper' => $paper]),
                [self::LINE_OF_AN_INVOICE, self::LINE_OF_A_RECEIPT, self::LINE_OF_AN_INVOICE, self::LINE_OF_A_RECEIPT],
            ),
            operation: 'invoice.print',
        );

        $this->assertSame(array_fill(0, 4, 'SA01-2026-0001'), $this->numbersPrinted($reports), 'two papers of one order print two numbers');
        $this->assertSame(1, DB::table(self::TABLE)->count(), 'one order left more than one row in the series');
    }

    public function test_two_companies_are_numbered_without_waiting_for_each_other_and_each_series_starts_at_one(): void
    {
        $reports = $this->allocateAtOnce([
            $this->anOrderOf(series: 'SA01', order: 301),
            $this->anOrderOf(series: 'KW01', order: 302),
            $this->anOrderOf(series: 'SA01', order: 303),
            $this->anOrderOf(series: 'KW01', order: 304),
        ]);

        $this->assertSame(
            ['KW01-2026-0001', 'KW01-2026-0002', 'SA01-2026-0001', 'SA01-2026-0002'],
            $this->numbersPrinted($reports),
            'a company\'s series is its own: it starts at 1 and is not interleaved with another company\'s',
        );
    }

    /**
     * The shape CI failed on, amplified: FOUR companies issuing their FIRST invoice at the same instant, two orders each.
     *
     * Run 46874463062 failed the four-worker case above on MariaDB 11.4.2 with SQLSTATE 40001 on the insert of `KW01`'s first number,
     * which means the allocator's five IMMEDIATE retries were all collisions rather than five chances. Eight local runs of that case on
     * MariaDB 10.11.14 passed, so the budget was adequate for one engine's timing and not the other's -- which is not a property a money
     * path may depend on. The allocator now pauses a short random time between tries, which is what breaks the lockstep, and this case is
     * the one that would have caught the old behaviour sooner: eight workers over four empty series are eight first numbers whose gap
     * locks are all adjacent in the unique key.
     *
     * What it asserts is what the criterion asks: every worker succeeded, each series starts at 1 and runs without a gap, and no two
     * orders share a number.
     */
    public function test_four_companies_issuing_their_first_invoice_at_once_each_get_their_own_series(): void
    {
        $series = ['SA01', 'KW01', 'AE01', 'BH01'];
        $arguments = [];
        $order = 400;
        foreach ($series as $key) {
            foreach ([1, 2] as $ignored) {
                $arguments[] = $this->anOrderOf(series: $key, order: ++$order);
            }
        }

        $reports = $this->allocateAtOnce($arguments);

        $expected = [];
        foreach ($series as $key) {
            $expected[] = $key . '-2026-0001';
            $expected[] = $key . '-2026-0002';
        }
        sort($expected);

        $this->assertSame($expected, $this->numbersPrinted($reports), 'eight invoices of four companies did not come out as four series of two');
        $this->assertSame(8, DB::table(self::TABLE)->distinct()->count('order_id'), 'eight orders did not get eight rows');
        $this->assertSame(
            [1, 1, 1, 1, 2, 2, 2, 2],
            DB::table(self::TABLE)->orderBy('number')->pluck('number')->map(static fn (mixed $n): int => (int) $n)->all(),
            'a series skipped a number or started somewhere other than 1',
        );
    }

    /** i:859: two refunds of one company paid at once take two notes, and one refund asked about by two processes takes one. */
    public function test_credit_notes_issued_at_once_are_one_for_each_refund_and_skip_no_number(): void
    {
        Schema::dropIfExists(CreditNotes::TABLE);
        (require database_path('migrations/2027_03_18_100000_create_legal_entity_credit_notes_table.php'))->up();

        try {
            $reports = $this->allocateAtOnce(
                arguments: array_map(
                    fn (int $refund): array => $this->anOrderOf(series: 'KW01', order: 500 + $refund, andAlso: ['refund' => $refund]),
                    [1, 1, 2, 3],
                ),
                operation: 'invoice.credit_note',
            );

            $this->assertSame(['KW01-2026-0001', 'KW01-2026-0002', 'KW01-2026-0003'], array_values(array_unique($this->numbersPrinted($reports))));
            $this->assertSame(3, DB::table(CreditNotes::TABLE)->count());
            $this->assertSame(0, DB::table(self::TABLE)->count(), 'a note took a number of the invoices');
        } finally {
            Schema::dropIfExists(CreditNotes::TABLE);
        }
    }
}
