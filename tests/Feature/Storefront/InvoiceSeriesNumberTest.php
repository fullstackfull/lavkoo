<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The smallest check that the invoice series is usable and dormant (GCC-13, D1-03) — written in the code-completion phase deliberately
 * small: it covers the two things a half-built money document must not get wrong, and the full proof is the verification phase's.
 *
 *  1. **Dormant**: with the switch off, or with no format, nothing is allocated and nothing is written, so an invoice prints the order id
 *     exactly as it does today. That is what keeps Saudi Arabia unchanged.
 *  2. **One number per order, one sequence per company**: an order asked twice keeps its first number, and two companies' series do not
 *     interleave.
 *
 * Deferred to verification: two simultaneous allocations of one order on a real engine (the row lock and the unique keys are there for it),
 * the invoice rendering itself, and what an operator sees on the orders screen.
 */
class InvoiceSeriesNumberTest extends TestCase
{
    private const TABLE = 'legal_entity_invoice_numbers';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists(self::TABLE);
        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->string('series_key', 16);
            $table->unsignedBigInteger('number');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->string('formatted', 64);
            $table->timestamp('allocated_at')->nullable();
            $table->timestamps();
            $table->unique(['series_key', 'number']);
            $table->unique('order_id');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);

        parent::tearDown();
    }

    public function test_nothing_is_numbered_while_the_series_is_off_or_has_no_format(): void
    {
        $order = $this->anOrder(id: 1, series: 'SA01');

        config(['gcc.invoice.series.enabled' => false, 'gcc.invoice.series.format' => '{series}-{number:6}']);
        $this->assertNull(app(InvoiceNumberAllocator::class)->allocate($order), 'a number was allocated while the series is switched off');

        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => null]);
        $this->assertNull(app(InvoiceNumberAllocator::class)->allocate($order), 'a number was invented while the owner has chosen no format');

        config(['gcc.invoice.series.format' => 'INV-no-number-token']);
        $this->assertNull(app(InvoiceNumberAllocator::class)->allocate($order), 'a format that names no {number} is not a series');

        $this->assertSame(0, DB::table(self::TABLE)->count(), 'the dormant paths wrote a row');
    }

    public function test_an_order_with_no_company_series_is_not_numbered(): void
    {
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => '{series}-{number:6}']);

        $this->assertNull(app(InvoiceNumberAllocator::class)->allocate($this->anOrder(id: 2, series: null)));
        $this->assertSame(0, DB::table(self::TABLE)->count());
    }

    public function test_an_order_keeps_its_first_number_and_each_company_has_its_own_sequence(): void
    {
        config(['gcc.invoice.series.enabled' => true, 'gcc.invoice.series.format' => '{series}-{year}-{number:4}']);
        $allocator = app(InvoiceNumberAllocator::class);

        $first = $allocator->allocate($this->anOrder(id: 10, series: 'SA01', placedAt: '2026-03-04 05:06:07'));
        $second = $allocator->allocate($this->anOrder(id: 11, series: 'SA01', placedAt: '2026-03-04 05:06:07'));
        $other = $allocator->allocate($this->anOrder(id: 12, series: 'KW01', placedAt: '2026-03-04 05:06:07'));

        $this->assertSame('SA01-2026-0001', $first);
        $this->assertSame('SA01-2026-0002', $second, 'the second order of one company did not take the next number of its series');
        $this->assertSame('KW01-2026-0001', $other, 'a second company started from the first one\'s number instead of its own series');

        $again = $allocator->allocate($this->anOrder(id: 10, series: 'SA01', placedAt: '2026-03-04 05:06:07'));
        $this->assertSame($first, $again, 'an order was given a second invoice number');
        $this->assertSame(3, DB::table(self::TABLE)->count(), 'asking again wrote another row');

        config(['gcc.invoice.series.format' => 'CHANGED-{number}']);
        $this->assertSame(
            $first,
            $allocator->of($this->anOrder(id: 10, series: 'SA01')),
            'a number already issued changed when the format changed, which would renumber an invoice somebody already has',
        );
    }

    /** The sequence is the company's, and a company has one in its country: what two shops there sell is numbered in one series that reads the same. */
    public function test_two_shops_of_one_company_number_their_invoices_in_one_sequence_that_names_the_country(): void
    {
        config([
            'gcc.invoice.series.enabled' => true,
            'gcc.invoice.series.format' => '{country}-{number:4}',
            'gcc.storefronts.countries.XA' => ['path' => 'sa-outlet', 'currency' => 'SAR', 'active' => true, 'country' => 'SA'],
        ]);
        $allocator = app(InvoiceNumberAllocator::class);

        $numbers = array_map(
            fn (string $soldIn, int $id): ?string => $allocator->allocate($this->anOrder(id: $id, series: 'SA01', soldIn: $soldIn)),
            ['SA', 'XA', 'SA'],
            [20, 21, 22],
        );

        $this->assertSame(['SA-0001', 'SA-0002', 'SA-0003'], $numbers);
    }

    /** An order as the invoice reads one: the company frozen on it carries the series key. */
    private function anOrder(int $id, ?string $series, string $placedAt = '2026-01-02 03:04:05', string $soldIn = 'SA'): object
    {
        return (object) [
            'id' => $id,
            'legal_entity_id' => $series === null ? null : 7,
            'entity_snapshot' => json_encode($series === null ? ['legal_name' => 'A shop'] : ['legal_name' => 'A shop', 'invoice_series_key' => $series]),
            'storefront_country' => $soldIn,
            'created_at' => $placedAt,
        ];
    }
}
