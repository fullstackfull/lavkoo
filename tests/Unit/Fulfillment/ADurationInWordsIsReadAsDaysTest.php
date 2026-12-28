<?php

namespace Tests\Unit\Fulfillment;

use App\Services\Shipping\DaysOnTheRoad;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The panel draws a way of sending as long as it takes, and all it has is what somebody wrote about it. */
class ADurationInWordsIsReadAsDaysTest extends TestCase
{
    /** @return array<string, array{0: string|null, 1: float|null, 2: float|null}> */
    public static function durations(): array
    {
        return [
            'a span' => ['2 to 4 days', 2.0, 4.0],
            'one figure' => ['3 days', 3.0, 3.0],
            'Arabic figures' => ['٣ - ٥ أيام', 3.0, 5.0],
            'weeks' => ['1-2 weeks', 7.0, 14.0],
            'an Arabic week' => ['خلال 1 أسبوع', 7.0, 7.0],
            'hours' => ['12 hours', 0.5, 0.5],
            'the later written first' => ['5 to 2 days', 2.0, 5.0],
            'no figure' => ['Same day', null, null],
            'nothing' => [null, null, null],
        ];
    }

    #[DataProvider('durations')]
    public function test_the_first_and_the_last_day_are_read(?string $written, ?float $earliest, ?float $latest): void
    {
        $read = DaysOnTheRoad::readFrom(duration: $written);

        $this->assertSame([$earliest, $latest], [$read?->earliest, $read?->latest]);
    }
}
