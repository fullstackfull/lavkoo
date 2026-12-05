<?php

namespace Tests\Feature\SellerV3;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\RecordsAnswerShapes;
use Tests\TestCase;

/**
 * `sla.hours_left` reaches the seller app as a JSON **int** when the countdown lands on a whole hour and as a
 * **float** when it does not, and the app has to read both.
 *
 * This is the server's real behaviour, not a defect being pinned so it cannot be fixed, and it is written down
 * because it cost a red job nobody could explain. `SlaService::hoursUntilDeadline()` answers
 * `round($minutesToTheDeadline / 60, 2)`, which is always a PHP float -- but `json_encode` writes the float `22.0`
 * as `22`, because Laravel's responses do not carry `JSON_PRESERVE_ZERO_FRACTION`. So the TYPE of that leaf is
 * decided by its VALUE, and an order whose deadline is a whole number of hours away is answered `"hours_left": 22`
 * where the next second answers `"hours_left": 21.99`.
 *
 * What it cost: `AnswerShapesTest` records the leaf as `float`, and the recorded world dates order 101 on the hour
 * with a 24-hour window, so the deadline falls on an hour too. Every run of that suite within eighteen seconds of
 * an hour boundary -- about 36 seconds in every hour -- read `int` and reddened, whatever the branch was about.
 * It happened on `9449798e` (`gcc/r13-the-limiter-test-says-which-way-it-failed`, a rate limiter branch that touches
 * no SLA code) in `Strict-mode tests, MariaDB 11.4.2`, and the diff printed was
 * `-'sla.hours_left: float' +'sla.hours_left: int'`. The suite now holds the clock 23 minutes and 7 seconds past the
 * hour, which no whole number of hours divides into, so its recorded `float` is a property of the fixture. **That
 * makes the suite deterministic and would also hide the int for good, which is why this file exists.**
 *
 * The app survives both: `lib/features/order_details/domain/models/order_breakdown_model.dart` reads it through
 * `OrderBreakdownModel._double`, which widens any `num`. A reader written as `json['hours_left'] as double` would
 * throw on the int, in Dart, on a device, for 36 seconds an hour. That is the reason to keep this measured rather
 * than to leave it as folklore about a flaky test.
 *
 * It does not ask for the shape to be changed to `int|float`: a contract file records one answer, and the honest
 * place for a leaf whose type moves with its value is a test that drives both values. Whether the platform should
 * instead always answer a fraction here -- a cast, or `JSON_PRESERVE_ZERO_FRACTION` on this API -- is a change to
 * what every seller build receives and is not one to make inside a CI repair.
 */
class TheSlaCountdownIsWholeOrFractionalByValueTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;
    use RecordsAnswerShapes;

    /** The order the recorded contract is taken of, which `buildSellerMarketWorld()` dates `2026-11-01 10:00:00`. */
    private const ORDER = 101;

    /** The processing window, in hours: `SlaService::thresholds()`'s declared default, which this world does not override. */
    private const WINDOW_HOURS = 24;

    private const BREAKDOWN = 'orders/101/breakdown';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->createTheMarketGrantTable();
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_a_countdown_of_whole_hours_reaches_the_app_as_an_int(): void
    {
        $this->travelTo($this->deadline()->copy()->subHours(5));

        $this->assertSame('int', $this->typeOfTheCountdown(), 'a whole number of hours left is written without a fraction');
        $this->assertSame(5.0, (float) $this->countdown(), 'and the number itself is the five hours that are left');
    }

    public function test_a_countdown_of_part_of_an_hour_reaches_the_app_as_a_float(): void
    {
        $this->travelTo($this->deadline()->copy()->subHours(5)->subMinutes(30));

        $this->assertSame('float', $this->typeOfTheCountdown(), 'half an hour more than five keeps its fraction');
        $this->assertSame(5.5, (float) $this->countdown(), 'and the number itself is five and a half hours');
    }

    /**
     * The raw bytes, because this is a question about the JSON text and not about what PHP makes of it.
     *
     * `json_decode` would answer the same two types, but through a second implementation's rules; what a Dart
     * `jsonDecode` sees is the text, so the text is what is read.
     */
    public function test_the_two_values_are_written_differently_in_the_json_itself(): void
    {
        $this->travelTo($this->deadline()->copy()->subHours(5));
        $whole = $this->breakdown()->getContent();

        $this->travelTo($this->deadline()->copy()->subHours(5)->subMinutes(30));
        $fractional = $this->breakdown()->getContent();

        $this->assertStringContainsString('"hours_left":5,', (string) $whole,
            'the whole countdown is written with no decimal point at all, which is what a Dart `as double` throws on');
        $this->assertStringContainsString('"hours_left":5.5,', (string) $fractional, 'the fractional one keeps its point');
    }

    /**
     * And the moment the recorded contract is taken at never lands on a whole hour, which is what makes that
     * contract's `float` reproducible.
     *
     * Asked of the offset `AnswerShapesTest` holds its clock at, over every hour of the day, so the guard is of the
     * choice of offset and not of the hour this job happens to run in.
     */
    public function test_the_offset_the_recorded_contract_is_taken_at_can_never_be_a_whole_number_of_hours(): void
    {
        $minutesPastTheHour = 23;
        $secondsPastTheMinute = 7;

        for ($hour = 0; $hour < 24; $hour++) {
            $at = $this->deadline()->copy()->startOfDay()->addHours($hour)
                ->addMinutes($minutesPastTheHour)->addSeconds($secondsPastTheMinute);
            $hoursLeft = round($at->diffInMinutes($this->deadline(), false) / 60, 2);

            $this->assertNotSame($hoursLeft, (float) (int) $hoursLeft,
                "at {$at} the countdown is the whole number {$hoursLeft}, so the recorded shape would read int");
        }
    }

    private function deadline(): Carbon
    {
        return Carbon::parse('2026-11-01 10:00:00')->addHours(self::WINDOW_HOURS);
    }

    private function breakdown(): TestResponse
    {
        $answer = $this->sellerApi('get', self::BREAKDOWN);
        $this->assertSame(200, $answer->status(), 'the breakdown must answer before its countdown means anything');

        return $answer;
    }

    private function countdown(): mixed
    {
        return $this->breakdown()->json('sla.hours_left');
    }

    private function typeOfTheCountdown(): string
    {
        return (string) $this->shapeOf($this->countdown());
    }
}
