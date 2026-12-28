<?php

namespace Tests\Feature\OperationalCosts;

use App\Models\OperationalCostReconciliation;
use App\Services\OperationalCosts\Invoices\InvoiceBesideOurs;
use PHPUnit\Framework\TestCase;

/** The two sides of the scales on the page of an invoice: only what found its counterpart is weighed, and the beam leans to the heavier side within its limit. */
class InvoiceBesideOursTest extends TestCase
{
    private function row(?string $counted, ?string $asked, string $currency = 'SAR'): OperationalCostReconciliation
    {
        $row = new OperationalCostReconciliation();
        $row->setRawAttributes(['currency' => $currency, 'estimated_amount' => $counted, 'actual_amount' => $asked]);

        return $row;
    }

    public function test_only_the_lines_that_found_something_of_ours_are_weighed(): void
    {
        $beside = InvoiceBesideOurs::of([$this->row('12.500000', '16.000000'), $this->row('12.500000', '11.000000'), $this->row(null, '27.000000'), $this->row('5.000000', '5.000000', 'USD')], 'SAR');

        $this->assertSame('27.00', $beside->asked->toDisplay());
        $this->assertSame('25.00', $beside->counted->toDisplay());
        $this->assertSame('2.00', $beside->difference()->toDisplay());
        $this->assertSame('8.00', $beside->percent()->toDisplay());
        $this->assertSame(2, $beside->compared);
        $this->assertSame('27.00', $beside->notFound->toDisplay(), 'It is on neither side and is named apart.');
        $this->assertSame(1, $beside->notFoundLines);
    }

    public function test_the_beam_leans_to_the_heavier_side_and_never_falls_over(): void
    {
        $this->assertSame('3.20', InvoiceBesideOurs::of([$this->row('25', '27')], 'SAR')->lean());
        $this->assertSame('-4.00', InvoiceBesideOurs::of([$this->row('100', '90')], 'SAR')->lean());
        $this->assertSame('0.00', InvoiceBesideOurs::of([$this->row('100', '100')], 'SAR')->lean());
        $this->assertSame('11.00', InvoiceBesideOurs::of([$this->row('1', '500')], 'SAR')->lean());
        $this->assertSame('-11.00', InvoiceBesideOurs::of([$this->row('100', '-500')], 'SAR')->lean());
    }

    public function test_nothing_counted_has_no_percentage(): void
    {
        $this->assertNull(InvoiceBesideOurs::of([$this->row('0', '10')], 'SAR')->percent());
        $this->assertSame(0, InvoiceBesideOurs::of([], 'SAR')->compared);
    }
}
