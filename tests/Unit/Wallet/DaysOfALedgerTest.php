<?php

namespace Tests\Unit\Wallet;

use App\Services\Wallet\DaysOfALedger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The range a customer asks his wallet and his points for is read as the page writes it, day before month, and whatever is no range asks for nothing. */
final class DaysOfALedgerTest extends TestCase
{
    public function test_two_days_are_a_range_from_the_first_moment_to_the_last(): void
    {
        [$from, $until] = DaysOfALedger::between('01/06/2026 - 30/06/2026');

        $this->assertSame('2026-06-01 00:00:00', $from->toDateTimeString());
        $this->assertSame('2026-06-30 23:59:59', $until->toDateTimeString());
    }

    public function test_two_days_the_wrong_way_round_are_the_same_range(): void
    {
        [$from, $until] = DaysOfALedger::between('30/06/2026 - 01/06/2026');

        $this->assertSame(['2026-06-01', '2026-06-30'], [$from->toDateString(), $until->toDateString()]);
    }

    /** @return array<string, array{mixed}> */
    public static function whatIsNoRange(): array
    {
        return ['nothing' => [null], 'empty' => [''], 'words' => ['nonsense'], 'one day' => ['01/06/2026'], 'a day no month has' => ['31/02/2026 - 01/03/2026'], 'a list' => [['01/06/2026 - 30/06/2026']], 'month first' => ['06/30/2026 - 07/31/2026']];
    }

    #[DataProvider('whatIsNoRange')]
    public function test_what_is_no_range_is_no_range(mixed $asked): void
    {
        $this->assertNull(DaysOfALedger::between($asked));
    }
}
