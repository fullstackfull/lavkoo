<?php

namespace Tests\Feature\Reports;

use App\Exports\CustomerTransactionsExport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OpensASheet;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The database keeps points with twenty decimals and answers a sum with all of them, so the head of the sheet said "Total Credit: 310.00000000000000000000". */
final class TheTotalsOfTheLoyaltyPointsArePlainNumbersTest extends TestCase
{
    use OpensASheet;
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operatingRule(key: 'language', value: []);
        $this->plainTable(name: 'currencies', columns: 'id code symbol exchange_rate status');
    }

    /** @return array<string, array{0: ?string, 1: ?string, 2: string, 3: string}> what the database answers and what the sheet says */
    public static function sums(): array
    {
        return [
            'whole points' => ['310.00000000000000000000', '45.00000000000000000000', 'Total Credit: 310', 'Total Debit: 45'],
            'a part of a point' => ['12.50000000000000000000', '0.00000000000000000000', 'Total Credit: 12.5', 'Total Debit: 0'],
            'nothing to add up' => [null, null, 'Total Credit: 0', 'Total Debit: 0'],
        ];
    }

    #[DataProvider('sums')]
    public function test_the_head_of_the_sheet_says_them_as_a_person_counts(?string $credit, ?string $debit, string $creditIsSaid, string $debitIsSaid): void
    {
        $sheet = $this->opened(new CustomerTransactionsExport(['type' => 'loyalty', 'transactions' => collect(), 'credit' => $credit, 'debit' => $debit]));

        $this->assertSame([$debitIsSaid, $creditIsSaid], [$this->shownIn(sheet: $sheet, cell: 'C3'), $this->shownIn(sheet: $sheet, cell: 'F3')]);
    }
}
