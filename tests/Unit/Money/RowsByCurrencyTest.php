<?php

namespace Tests\Unit\Money;

use App\Services\Reports\RowsByCurrency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * {@see RowsByCurrency::groupsOf()} — which rows may be added into one number (owner-register decision §3.7).
 *
 * A group is printed with the pair it carries, so two rows belong together exactly when the money helpers would print them in the same money: whatever case and
 * spaces a code was written with, and never across two rates.
 */
class RowsByCurrencyTest extends TestCase
{
    /** @return array<string, array{0: list<array<string, mixed>>, 1: list<array{0: ?string, 1: list<int>}>}> the rows, and the groups they fall into */
    public static function rowsAndTheirGroups(): array
    {
        return [
            'no row at all is one group that names no currency' => [[], [[null, []]]],
            'rows that record nothing are one group' => [
                [['amount' => 1], ['amount' => 2, 'currency_code' => null], ['amount' => 3, 'currency_code' => ' ']],
                [[null, [1, 2, 3]]],
            ],
            'one currency however it was written' => [
                [['amount' => 1, 'currency_code' => 'SAR', 'currency_rate' => 1], ['amount' => 2, 'currency_code' => ' sar ', 'currency_rate' => '1.00000000']],
                [['SAR', [1, 2]]],
            ],
            'the recorded currencies by code and what records none last' => [
                [
                    ['amount' => 1],
                    ['amount' => 2, 'currency_code' => 'SAR', 'currency_rate' => 1],
                    ['amount' => 3, 'currency_code' => 'KWD', 'currency_rate' => 1],
                    ['amount' => 4, 'currency_code' => 'SAR', 'currency_rate' => 1],
                ],
                [['KWD', [3]], ['SAR', [2, 4]], [null, [1]]],
            ],
            'one currency at two rates is not one money' => [
                [['amount' => 1, 'currency_code' => 'USD', 'currency_rate' => 3.75], ['amount' => 2, 'currency_code' => 'USD', 'currency_rate' => 1]],
                [['USD', [2]], ['USD', [1]]],
            ],
            'a currency without a rate is not the one with a rate' => [
                [['amount' => 1, 'currency_code' => 'KWD', 'currency_rate' => 1], ['amount' => 2, 'currency_code' => 'KWD']],
                [['KWD', [2]], ['KWD', [1]]],
            ],
        ];
    }

    #[DataProvider('rowsAndTheirGroups')]
    public function test_rows_are_added_together_only_when_they_are_printed_in_one_money(array $rows, array $groups): void
    {
        $this->assertSame($groups, array_map(
            static fn (array $group): array => [$group['currency_code'], array_column($group['rows'], 'amount')],
            RowsByCurrency::groupsOf(rows: $rows),
        ));
    }
}
