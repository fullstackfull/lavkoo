<?php

namespace Tests\Feature\Storefront;

use App\Models\LegalEntity;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\BuildsLegalEntityWorld;
use Tests\Support\NumbersInvoicesPerCompany;
use Tests\TestCase;

/**
 * A sale is invoiced whether anybody opens its paper or not (GCC-13, D1-03): `gcc:invoice-numbers:issue` gives each one a number of the company that sold it.
 */
class TheInvoicesNobodyOpensAreNumberedTest extends TestCase
{
    use BuildsLegalEntityWorld;
    use NumbersInvoicesPerCompany;

    private const TABLE = 'legal_entity_invoice_numbers';

    private LegalEntity $saudi;

    private LegalEntity $kuwaiti;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTheTablesOfInvoiceNumbers();
        $this->buildLegalEntityWorld();
        $this->runTheMigrationsOfInvoiceNumbers();
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('order_status')->default('pending');
            $table->string('payment_status')->default('unpaid');
        });

        $this->saudi = $this->aCompanyThatNumbersItsInvoices(country: 'SA', series: 'SA01', from: '2026-01-01');
        $this->kuwaiti = $this->aCompanyThatNumbersItsInvoices(country: 'KW', series: 'KW01', from: '2026-07-01');
        config(['gcc.invoice.series.enabled' => true]);
    }

    protected function tearDown(): void
    {
        $this->dropTheTablesOfInvoiceNumbers();
        $this->tearDownLegalEntityWorld();

        parent::tearDown();
    }

    public function test_each_sale_takes_the_next_number_of_its_company_in_the_order_they_were_placed(): void
    {
        $this->anOrderIsPlaced(id: 1, company: $this->saudi);
        $this->anOrderIsPlaced(id: 2, company: $this->kuwaiti);
        $this->anOrderIsPlaced(id: 3, company: $this->saudi, status: ['payment_status' => 'unpaid', 'order_status' => 'delivered']);

        $this->assertSame("Numbered 3 invoice(s).\n", $this->issueTheNumbers());
        $this->assertSame([1 => 'SA01-000001', 2 => 'KW01-000001', 3 => 'SA01-000002'], $this->numbers());

        $this->anOrderIsPlaced(id: 4, company: $this->saudi);
        $this->assertSame("Numbered 1 invoice(s).\n", $this->issueTheNumbers(), 'a second run numbers what was sold since and nothing twice');
        $this->assertSame('SA01-000003', $this->numbers()[4]);
    }

    public function test_an_order_that_is_no_sale_or_was_placed_before_its_companys_day_or_records_no_company_waits(): void
    {
        $this->anOrderIsPlaced(id: 1, company: $this->saudi, status: ['payment_status' => 'unpaid']);
        $this->anOrderIsPlaced(id: 2, company: $this->kuwaiti, placedAt: '2026-06-30 23:59:59');
        $this->anOrderIsPlaced(id: 3, company: null);
        $this->anOrderIsPlaced(id: 4, company: $this->aCompanyThatNumbersItsInvoices(country: 'QA', series: 'QA01', from: null));

        $this->assertSame("Numbered 0 invoice(s).\n", $this->issueTheNumbers());
        $this->assertSame([], $this->numbers());

        DB::table('orders')->where('id', 1)->update(['payment_status' => 'paid']);
        $this->issueTheNumbers();
        $this->assertSame([1 => 'SA01-000001'], $this->numbers(), 'the order that was paid since is a sale now');
    }

    /** The run finds its sales with a query and the paper asks the order: one rule, written twice, that has to say the same of every state. */
    public function test_the_run_numbers_exactly_what_opening_the_paper_would(): void
    {
        $states = [];
        foreach (['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered', 'returned', 'failed', 'canceled'] as $orderStatus) {
            foreach (['paid', 'unpaid'] as $paymentStatus) {
                $states[count($states) + 1] = ['order_status' => $orderStatus, 'payment_status' => $paymentStatus];
            }
        }
        foreach ($states as $id => $status) {
            $this->anOrderIsPlaced(id: $id, company: $this->saudi, status: $status);
        }

        $this->issueTheNumbers();

        $this->assertSame(array_keys(array_filter($states, InvoiceNumberAllocator::isDue(...))), array_keys($this->numbers()));
        $this->assertCount(9, $this->numbers(), 'the eight that were paid and the one that was delivered');
    }

    /** One sale whose number cannot be given is reported and asked about again, and the sales behind it do not wait for it. */
    public function test_a_number_that_cannot_be_given_leaves_the_others_theirs(): void
    {
        Exceptions::fake();
        foreach ([11, 12, 13] as $id) {
            $this->anOrderIsPlaced(id: $id, company: $this->saudi);
        }
        $theSecondIsRefused = true;
        DB::connection()->beforeExecuting(static function (string $query, array $bindings) use (&$theSecondIsRefused): void {
            if ($theSecondIsRefused && str_contains($query, 'insert into') && str_contains($query, self::TABLE) && in_array(12, $bindings, true)) {
                throw new RuntimeException('this number cannot be given now');
            }
        });

        $this->assertSame("Numbered 2 invoice(s).\n", $this->issueTheNumbers());
        $this->assertSame([11 => 'SA01-000001', 13 => 'SA01-000002'], $this->numbers(), 'and the series has no gap');
        Exceptions::assertReportedCount(1);

        $theSecondIsRefused = false;
        $this->issueTheNumbers();
        $this->assertSame('SA01-000003', $this->numbers()[12]);
    }

    public function test_it_says_so_and_writes_nothing_while_the_numbers_are_switched_off(): void
    {
        config(['gcc.invoice.series.enabled' => false]);
        $this->anOrderIsPlaced(id: 1, company: $this->saudi);

        $this->assertStringContainsString('GCC_INVOICE_SERIES_ENABLED', $this->issueTheNumbers());
        $this->assertSame([], app(InvoiceNumberAllocator::class)->allocateWhatIsDue());
        $this->assertSame([], $this->numbers());

        config(['gcc.invoice.series.enabled' => true]);
        Schema::drop(self::TABLE);
        $this->assertSame("Numbered 0 invoice(s).\n", $this->issueTheNumbers(), 'nor before the migration that makes its table');
    }

    private function issueTheNumbers(): string
    {
        $this->assertSame(0, Artisan::call('gcc:invoice-numbers:issue'));

        return Artisan::output();
    }

    /** @return array<int, string> the number of each order that has one */
    private function numbers(): array
    {
        return DB::table(self::TABLE)->orderBy('order_id')->pluck('formatted', 'order_id')->all();
    }

    /** @param array{payment_status?: string, order_status?: string} $status */
    private function anOrderIsPlaced(int $id, ?LegalEntity $company, array $status = [], string $placedAt = '2026-08-01 10:00:00'): void
    {
        DB::table('orders')->insert($status + [
            'id' => $id,
            'payment_status' => 'paid',
            'order_status' => 'pending',
            'legal_entity_id' => $company?->id,
            'entity_snapshot' => $company === null ? null : json_encode(['invoice_series_key' => $company->invoice_series_key]),
            'storefront_country' => $company?->country ?? 'SA',
            'created_at' => $placedAt,
            'updated_at' => $placedAt,
        ]);
    }
}
