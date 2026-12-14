<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Admin\SystemSetup\SystemLoginSetupController;
use App\Http\Requests\Admin\OtpSetupRequest;
use App\Services\Identity\OneTimeCodeBlock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The five figures that throttle one-time codes and sign-in attempts are checked before they are stored (A2-05).
 *
 * `SystemLoginSetupController::updateOtpSetup` wrote `maximum_otp_hit`, `otp_resend_time`, `temporary_block_time`,
 * `maximum_login_hit` and `temporary_login_block_time` straight from a plain `Request`, with no FormRequest and no inline check,
 * while its own form declared `required` and `min="0"` on every one of them and carried a `data-required-msg` for each. The screen
 * named four refusals and applied none -- the same shape as the login-URL screen (#175) and the two product forms (#199, #207).
 *
 * What the gap let through is not cosmetic. A WORD was stored as the figure, and the verify path then compares
 * `$verificationData['otp_hit_count'] >= $maxOTPHit` with `$maxOTPHit` holding `'abc'`: PHP 8 settles integer-against-non-numeric-string
 * as a string comparison, `'1' >= 'abc'` is false, and the attempt block stops being reached. A NEGATIVE was stored as a length, so
 * `temporary_block_time = -5` is a block that had already run out when it was written. An absent field was the one safe case, writing
 * NULL, on which every read falls back to its own documented default.
 *
 * The bounds asserted here are the form's own, deliberately. `min:0` is what each input declares, so **zero is still accepted**, and
 * the last test is why that is a decision and not an oversight.
 */
class TheOtpThrottleFiguresAreCheckedTest extends TestCase
{
    use RestoresLanguageFiles;

    /** The five settings this screen writes, with the operator's own figure for each. */
    private const THE_OPERATORS_FIGURES = [
        'maximum_otp_hit' => '5',
        'otp_resend_time' => '60',
        'temporary_block_time' => '600',
        'maximum_login_hit' => '5',
        'temporary_login_block_time' => '300',
    ];

    /** The key each field's `required` refusal must carry, as the form renders it in `data-required-msg`. */
    private const THE_FORMS_OWN_MESSAGE_KEYS = [
        'maximum_otp_hit' => 'maximum_otp_hit_is_required',
        'otp_resend_time' => 'otp_resend_time_is_required',
        'temporary_block_time' => 'temporary_Block_Time_is_required',
        'maximum_login_hit' => 'maximum_login_hit_is_required',
        'temporary_login_block_time' => 'temporary_login_block_time_is_required',
    ];

    /**
     * `translate()` asks `business_settings` which language the reader is on, so the table has to be there before `messages()` is
     * asked for a sentence. Every test here builds its own database, so this builds the one table these cases read.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();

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
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> one case per figure the screen writes */
    public static function theFiveFigures(): array
    {
        $cases = [];
        foreach (array_keys(self::THE_OPERATORS_FIGURES) as $field) {
            $cases[$field] = [$field];
        }

        return $cases;
    }

    /** The posted form with one field replaced, so each case changes exactly one thing. */
    private function theFormWith(string $field, mixed $value): array
    {
        return array_merge(self::THE_OPERATORS_FIGURES, [$field => $value]);
    }

    private function fails(array $posted): bool
    {
        $rules = (new OtpSetupRequest())->rules();

        return Validator::make($posted, $rules)->fails();
    }

    public function test_the_screen_that_stores_the_five_figures_asks_for_the_request_that_checks_them(): void
    {
        $parameters = (new ReflectionMethod(SystemLoginSetupController::class, 'updateOtpSetup'))->getParameters();

        $this->assertCount(1, $parameters);
        $this->assertSame(
            OtpSetupRequest::class,
            (string) $parameters[0]->getType(),
            'the screen must take the request that checks these five figures: a plain Request applies none of the bounds its own form '
            . 'declares, and a word stored in any of them stops the block being reached',
        );
    }

    #[DataProvider('theFiveFigures')]
    public function test_a_word_is_refused_for_every_one_of_the_five_figures(string $field): void
    {
        $this->assertTrue(
            $this->fails($this->theFormWith($field, 'abc')),
            "a word stored in {$field} is read back as the figure and compared as a string, which is how the block stops being reached",
        );
    }

    #[DataProvider('theFiveFigures')]
    public function test_a_negative_is_refused_for_every_one_of_the_five_figures(string $field): void
    {
        $this->assertTrue($this->fails($this->theFormWith($field, '-5')), "{$field} may not be negative: the form declares min=0");
    }

    #[DataProvider('theFiveFigures')]
    public function test_each_of_the_five_figures_is_required_as_the_form_says_it_is(string $field): void
    {
        $posted = self::THE_OPERATORS_FIGURES;
        unset($posted[$field]);

        $this->assertTrue($this->fails($posted), "{$field} is required by the form and must be required by the screen");
    }

    #[DataProvider('theFiveFigures')]
    public function test_each_refusal_carries_the_sentence_the_form_already_declares(string $field): void
    {
        $messages = (new OtpSetupRequest())->messages();

        $this->assertArrayHasKey("{$field}.required", $messages);
        $this->assertSame(
            translate(self::THE_FORMS_OWN_MESSAGE_KEYS[$field]),
            $messages["{$field}.required"],
            'the server and the browser must say the same sentence about the same empty box',
        );
    }

    public function test_the_operators_own_figures_are_accepted(): void
    {
        $this->assertFalse($this->fails(self::THE_OPERATORS_FIGURES), 'a screenful of ordinary figures must save');
    }

    /** `step="0.01"` on the three time fields, so a part-second figure is the form's own shape and not a mistake. */
    public function test_a_time_given_to_two_decimal_places_is_accepted_as_the_form_offers_it(): void
    {
        $this->assertFalse($this->fails($this->theFormWith('otp_resend_time', '60.50')));
        $this->assertFalse($this->fails($this->theFormWith('temporary_block_time', '600.25')));
    }

    /** A count is attempts, not a fraction of one: the form gives the two time fields `step="0.01"` and these fields none. */
    public function test_a_fraction_of_an_attempt_is_refused_where_the_form_offers_whole_ones(): void
    {
        $this->assertTrue($this->fails($this->theFormWith('maximum_otp_hit', '2.5')));
        $this->assertTrue($this->fails($this->theFormWith('maximum_login_hit', '2.5')));
    }

    /**
     * CHARACTERISATION, not endorsed, and the reason `min:0` above is the form's bound and not a corrected one.
     *
     * Zero is storable, and zero is what `UpdateClass` seeds for all five at version 14.0 and what `getOtpSetupView`'s `?? 0` posts
     * back when an operator opens the screen and presses Save without changing anything. On zero, `OneTimeCodeBlock::blockLength()`
     * does NOT fall back to its default -- it falls back on NULL and on the empty string, and `(int) 0` is neither -- so the resend
     * gate that service exists to close reads every row as unblocked.
     *
     * It is pinned as it stands rather than changed here, for the reason `OneTimeCodeResendBlockTest` pins the block length as it
     * stands: making zero mean "use the default" changes which requests are refused on a live installation, and that is a decision to
     * be taken where it can be seen, not a detail of adding the check this screen was missing.
     */
    public function test_current_behaviour_a_stored_zero_leaves_the_resend_gate_reading_every_row_as_unblocked(): void
    {
        DB::table('business_settings')->insert(['type' => 'temporary_block_time', 'value' => 0]);
        clearWebConfigCacheKeys();

        $blockedAMomentAgo = (object) ['temp_block_time' => now()->toDateTimeString(), 'is_temp_blocked' => 1, 'otp_hit_count' => 9];

        $this->assertSame(0, app(OneTimeCodeBlock::class)->blockLength(), 'a stored zero is not the absent value, so the default does not apply to it');
        $this->assertFalse(
            app(OneTimeCodeBlock::class)->isBlocked($blockedAMomentAgo),
            'pinned as it stands: with the figure at zero a row blocked a moment ago reads as unblocked',
        );

        DB::table('business_settings')->where('type', 'temporary_block_time')->update(['value' => 600]);
        clearWebConfigCacheKeys();

        $this->assertTrue(
            app(OneTimeCodeBlock::class)->isBlocked($blockedAMomentAgo),
            'and the operator\'s own figure still blocks, so this case cannot be read as "the block was removed"',
        );
    }
}
