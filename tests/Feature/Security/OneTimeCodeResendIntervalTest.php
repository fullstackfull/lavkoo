<?php

namespace Tests\Feature\Security;

use App\Services\Identity\OneTimeCodeResendInterval;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One reader for how soon after a one-time code the next may be asked for, answering the same figure the apps are told (A2-05).
 *
 * `otp_resend_time` was read at 46 sites in `app/`, with **three different fallbacks for the one setting**: `?? 60` at fifteen reads,
 * `getWebConfig(...) > 0 ? getWebConfig(...) : 0` at twelve, and `?? 1` at seven. The fifteen include
 * `RestAPI/v1/ConfigController`, which is the figure a mobile app is TOLD to count down from, and five of the seven are the server
 * paths that decide whether a resend is refused. So on an installation with no row of its own the app showed a customer sixty
 * seconds while the server would have let the next code be asked for after ONE -- advertised against enforced, in the same feature.
 *
 * `OneTimeCodeResendInterval::seconds()` is now the one answer, and `WHAT_THE_APPS_ARE_TOLD` is sixty, which is the figure
 * `ConfigController` already published and the one the operator's own screen suggests. On a row that exists -- which `UpdateClass`
 * has seeded since version 14.0 -- every site already read the same stored figure and still does, so the change lands on the no-row
 * case alone and lands in the stricter direction.
 *
 * Three of these cases are CHARACTERISATIONS and are named so: a stored zero, a stored word and a stored fraction. They record what
 * the application does with a row it should never have been given, not what it ought to do. The zero is the one
 * `TheOtpThrottleFiguresAreCheckedTest` already pinned and handed to the owner as a decision; this file does not take it either.
 */
class OneTimeCodeResendIntervalTest extends TestCase
{
    /** `getWebConfig()` reads `business_settings`, so the one table these cases turn on is built here. */
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        clearWebConfigCacheKeys();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');
        clearWebConfigCacheKeys();

        parent::tearDown();
    }

    /** The operator's stored figure, written as the settings screen writes it. */
    private function stored(string $value): void
    {
        DB::table('business_settings')->insert([
            'type' => 'otp_resend_time', 'value' => $value, 'created_at' => now(), 'updated_at' => now(),
        ]);
        clearWebConfigCacheKeys();
    }

    private function interval(): OneTimeCodeResendInterval
    {
        return app(OneTimeCodeResendInterval::class);
    }

    public function test_an_installation_with_no_row_gets_the_figure_the_apps_are_told(): void
    {
        $this->assertSame(0, DB::table('business_settings')->where('type', 'otp_resend_time')->count());

        $this->assertSame(
            OneTimeCodeResendInterval::WHAT_THE_APPS_ARE_TOLD,
            $this->interval()->seconds(),
            'an installation with no row of its own no longer gets the interval its apps count down from',
        );
    }

    public function test_the_figure_the_apps_are_told_is_sixty_seconds(): void
    {
        $this->assertSame(
            60,
            OneTimeCodeResendInterval::WHAT_THE_APPS_ARE_TOLD,
            'the published default has moved, so what the apps show and what the server enforces are two numbers again',
        );
    }

    public function test_an_empty_value_is_read_as_no_figure_at_all(): void
    {
        $this->stored('');

        $this->assertSame(
            OneTimeCodeResendInterval::WHAT_THE_APPS_ARE_TOLD,
            $this->interval()->seconds(),
            'a row holding an empty string is a row with no figure in it, and must answer as if it were absent',
        );
    }

    #[DataProvider('theOperatorsFigures')]
    public function test_the_operators_own_figure_is_answered_as_stored(string $stored, int $expected): void
    {
        $this->stored($stored);

        $this->assertSame($expected, $this->interval()->seconds());
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function theOperatorsFigures(): array
    {
        return [
            'the figure the screen suggests' => ['60', 60],
            'a longer interval' => ['120', 120],
            'the shortest interval that is still a wait' => ['1', 1],
            'an interval of minutes' => ['600', 600],
        ];
    }

    /**
     * A stored negative is floored at nought rather than answered as stored.
     *
     * This is what the twelve `getWebConfig(...) > 0 ? ... : 0` sites did and what the fifteen `?? 60` sites did not. A negative
     * interval makes `$interval - $elapsed` a countdown that has already run out at every gate, and makes `resend_time` a negative
     * number in the configuration three clients read. `OtpSetupRequest` refuses one now, but a row written before it cannot be.
     */
    #[DataProvider('theNegativeFigures')]
    public function test_a_stored_negative_is_floored_at_nought(string $stored): void
    {
        $this->stored($stored);

        $this->assertSame(0, $this->interval()->seconds());
    }

    /** @return array<string, array{0: string}> */
    public static function theNegativeFigures(): array
    {
        return [
            'a negative interval' => ['-5'],
            'a large negative interval' => ['-600'],
        ];
    }

    /**
     * A stored zero is answered as zero, not as "use the published figure".
     *
     * Whether nought should mean "no wait at all" or be refused outright is the decision
     * `TheOtpThrottleFiguresAreCheckedTest` named and left with the owner. Until it is taken, this reader answers what is stored,
     * so that the decision is made in one place and not inherited from a fallback.
     */
    public function test_current_behaviour_a_stored_zero_is_an_interval_of_nought_and_not_the_published_figure(): void
    {
        $this->stored('0');

        $this->assertSame(
            0,
            $this->interval()->seconds(),
            'a stored zero has started reading as the published default, which takes the owner\'s decision for them',
        );
        $this->assertNotSame(OneTimeCodeResendInterval::WHAT_THE_APPS_ARE_TOLD, $this->interval()->seconds());
    }

    /**
     * A word stored in the figure's place reads as no interval at all.
     *
     * `(int) 'abc'` is nought, so a row a screen with no validator once accepted leaves the resend gate open. The screen is checked
     * now (`OtpSetupRequest`), so this records the state of an installation whose row predates that, and it is deliberately NOT
     * rewritten into the published figure: a reader that silently repairs a nonsense row hides it from the operator who stored it.
     */
    public function test_current_behaviour_a_word_stored_as_the_interval_reads_as_no_interval(): void
    {
        $this->stored('abc');

        $this->assertSame(0, $this->interval()->seconds());
    }

    /** A fraction of a second is truncated, as the three `step="0.01"` boxes on the operator's screen allow one to be stored. */
    public function test_current_behaviour_a_fractional_interval_is_truncated_towards_nought(): void
    {
        $this->stored('90.5');

        $this->assertSame(90, $this->interval()->seconds());
    }

    /** The reader is resolved once per request, so a page that asks a dozen times pays for one read of the settings table. */
    public function test_the_reader_is_resolved_once(): void
    {
        $this->assertSame(
            $this->interval(),
            $this->interval(),
            'the reader is built again on every call, so each of the 34 sites that asks it costs its own resolution',
        );
    }
}
