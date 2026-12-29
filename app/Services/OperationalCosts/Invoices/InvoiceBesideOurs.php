<?php

namespace App\Services\OperationalCosts\Invoices;

use App\Models\OperationalCostReconciliation;
use App\Services\OperationalCosts\Support\Money;

/**
 * What a company asks for, beside what was counted for the same services: the lines of an invoice that found something to be compared with, added up on both sides.
 *
 * It adds up figures the reconciliation already wrote and compares nothing itself. A line that found nothing of ours stands on neither side: it is counted apart.
 */
final readonly class InvoiceBesideOurs
{
    /** How far the beam of the scales leans at most, in degrees, and by how much for each percent of difference. */
    private const MOST = 11;

    private const DEGREES_PER_PERCENT = '0.4';

    private function __construct(public Money $asked, public Money $counted, public int $compared, public Money $notFound, public int $notFoundLines)
    {
    }

    /** @param iterable<OperationalCostReconciliation> $rows those of one invoice; a row in another currency than the invoice's is not added to it */
    public static function of(iterable $rows, string $currency): self
    {
        $asked = $counted = $notFound = Money::zero();
        $compared = $notFoundLines = 0;

        foreach ($rows as $row) {
            if ($row->currency !== $currency) {
                continue;
            }
            if ($row->estimated_amount === null) {
                $notFound = $notFound->plus((string) ($row->actual_amount ?? '0'));
                $notFoundLines++;

                continue;
            }
            $asked = $asked->plus((string) ($row->actual_amount ?? '0'));
            $counted = $counted->plus((string) $row->estimated_amount);
            $compared++;
        }

        return new self(asked: $asked, counted: $counted, compared: $compared, notFound: $notFound, notFoundLines: $notFoundLines);
    }

    public function difference(): Money
    {
        return $this->asked->minus($this->counted);
    }

    /** By how much more (or, below nothing, less) is asked than was counted, in percent of what was counted; null when nothing was counted. */
    public function percent(): ?Money
    {
        return $this->counted->isZero() ? null : $this->difference()->times(100)->dividedBy($this->counted->abs());
    }

    /** The lean of the scales in degrees, towards what is asked when it is the heavier. */
    public function lean(): string
    {
        $most = Money::of(self::MOST);

        return ($this->percent() ?? $most)->times(self::DEGREES_PER_PERCENT)->min($most)->max($most->negated())->toDisplay();
    }
}
