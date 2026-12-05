<?php

namespace Tests\Unit\Security;

use App\Services\Identity\OneTimeCodeBlock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * "Not blocked" is written as NULL and never as a zero date, and the two mean the same thing to every reader (A2-05).
 *
 * `ForgotPasswordController::resendPhoneOTPRequest()` wrote `'temp_block_time' => 0` into a nullable `timestamp` column. On the
 * application's own lenient connection that is stored as `0000-00-00 00:00:00`; a server enforcing `NO_ZERO_DATE` -- which is part of what
 * Laravel's own strict mode asks for, and so of `DB_STRICT_TESTS=1` -- **refuses it** with error 1292. That matters more in this method than
 * almost anywhere else in the application, because the one-time code has already been TEXTED to the customer four lines earlier: a refused
 * write leaves them holding a code the server never stored, and the reset cannot be completed.
 *
 * Measured: `tests/Feature/Security/CustomerPasswordResetWebTest::test_the_code_sent_again_by_the_website_resets_the_password` failed under
 * `DB_STRICT_TESTS=1` on MariaDB 10.11.14 and passed without it -- the resend answered 500, the message went out, and the code that arrived
 * was rejected.
 *
 * **The change is `0` to `null`, and this file is why that is not a decision about who gets locked out.** Both values mean "no block" to
 * every reader there is:
 *
 *  - `OneTimeCodeBlock::remainingSeconds()` answers 0 for `null` by its own first branch, and for a zero date because the seconds elapsed
 *    since it exceed any block length an operator can set;
 *  - the two comparisons in `ForgotPasswordController` itself (`isset($row->temp_block_time) && Carbon::parse(...)->diffInSeconds() <=
 *    $temp_block_time`) answer "not blocked" for `null` through `isset` and for a zero date through the same arithmetic.
 *
 * And `null` is what this controller's other path already writes for the same state, so the two halves of one file now agree.
 */
class ABlockTimeThatIsNotSetTest extends TestCase
{
    private const CONTROLLER = 'app/Http/Controllers/Customer/Auth/ForgotPasswordController.php';

    /** The zero date MySQL would have stored, for the reader comparison below. */
    private const THE_ZERO_DATE = '0000-00-00 00:00:00';

    /** `OneTimeCodeBlock::blockLength()` asks the operator's settings, so the world needs the one row it reads. */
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
        DB::table('business_settings')->insert(['type' => 'temporary_block_time', 'value' => 5]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('business_settings');

        parent::tearDown();
    }

    public function test_the_resend_writes_no_block_as_null_so_a_strict_server_accepts_the_row(): void
    {
        $source = (string) file_get_contents(base_path(self::CONTROLLER));

        $this->assertStringContainsString(
            "'temp_block_time' => null,",
            $source,
            'the resend must write NULL for "no block": a zero date is refused by a server enforcing NO_ZERO_DATE, and the code has '
            . 'already been texted to the customer by then',
        );
        $this->assertStringNotContainsString(
            "'temp_block_time' => 0,",
            $source,
            'a zero date is back in the resend write, which a strict server refuses after the message has gone out',
        );
    }

    /** @return array<string, array{0: mixed}> the two ways "no block" can be stored */
    public static function theTwoWaysNoBlockIsStored(): array
    {
        return [
            'null, which is what is written now' => [null],
            'the zero date, which is what the lenient server stored before' => [self::THE_ZERO_DATE],
        ];
    }

    /**
     * @dataProvider theTwoWaysNoBlockIsStored
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('theTwoWaysNoBlockIsStored')]
    public function test_both_ways_of_storing_no_block_are_read_as_not_blocked(mixed $stored): void
    {
        $row = (object) ['temp_block_time' => $stored, 'is_temp_blocked' => 0, 'otp_hit_count' => 0];

        $block = app(OneTimeCodeBlock::class);

        $this->assertSame(0, $block->remainingSeconds($row), 'neither value may read as a live block');
        $this->assertFalse($block->isBlocked($row));
    }

    /** And a row that IS blocked still is, so this file cannot be read as "the block was removed". */
    public function test_a_row_blocked_a_moment_ago_is_still_blocked(): void
    {
        $block = app(OneTimeCodeBlock::class);
        $row = (object) ['temp_block_time' => now()->toDateTimeString(), 'is_temp_blocked' => 1, 'otp_hit_count' => 5];

        $this->assertTrue($block->isBlocked($row), 'a block written now is live, whatever this file changed about the unblocked state');
        $this->assertGreaterThan(0, $block->remainingSeconds($row));
    }
}
