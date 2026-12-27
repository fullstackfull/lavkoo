<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;

/**
 * A2-05: wrong one-time codes are counted AGAINST THE NUMBER they were tried against, and the number is blocked once the operator's
 * `maximum_otp_hit` is reached.
 *
 * The three criteria beside this one are proved: the code is random in live mode, it has a lifetime, and a resend cannot lift a live
 * block ({@see OneTimeCodeResendBlockTest}). What none of them asks is whether the block is ever REACHED by guessing, and that is the
 * one a guesser meets first. The resend test starts from a row that is already blocked, because its subject is the resend; here the
 * block is built the way an attacker would build it, one wrong code at a time through the real `POST api/v1/auth/verify-phone`.
 *
 * Two clauses, and the second is the one with teeth. The maximum is the OPERATOR's number, so it is set to three rather than left at
 * the shipped five -- a counter that blocks at a hard-coded five would pass a test written against five and ignore the setting. And
 * the counter belongs to the number: a platform-wide counter would let one guesser lock every customer out of their own sign-in, which
 * is a denial of service wearing the clothes of a security control, so the second number is asserted untouched and still able to try.
 *
 * TEETH, each measured by breaking the gate and restoring it: making `$maxOTPHit` a hard-coded 5 instead of the operator's
 * `maximum_otp_hit` fails 3 of these cases; making the counter charge every row instead of the identity's fails the per-number one and
 * nothing else, which is exactly the one it should.
 *
 * The last test is a CHARACTERISATION and is not endorsed. `checkCustomerOTPBlockTimeOrInvalid` only blocks while the row's
 * `updated_at` is newer than `otp_resend_time`, so a guesser who waits longer than that window between attempts raises the count for
 * ever and is never blocked. It is pinned as it stands and reported, because closing it changes which requests are refused.
 */
class OneTimeCodeAttemptLimitTest extends CustomerAuthTestCase
{
    private const PHONE = '0500000007';

    private const ANOTHER_PHONE = '0500000008';

    private const VERIFY_PHONE = '/api/v1/auth/verify-phone';

    /** The operator's own numbers, deliberately not the shipped ones: the gate must read the setting and not a constant. */
    private const MAXIMUM_ATTEMPTS = 3;

    private const RESEND_WINDOW_SECONDS = 60;

    private const BLOCK_LENGTH_SECONDS = 600;

    protected function setUp(): void
    {
        parent::setUp();

        // Unverified on purpose: the base case makes a customer whose phone is already verified, and asserting that a blocked
        // attempt verified nothing would then be asserting a value that was there before the request.
        $this->makeCustomer(['phone' => self::PHONE, 'is_phone_verified' => 0]);
        DB::table('business_settings')->insert([
            ['type' => 'maximum_otp_hit', 'value' => (string) self::MAXIMUM_ATTEMPTS],
            ['type' => 'otp_resend_time', 'value' => (string) self::RESEND_WINDOW_SECONDS],
            ['type' => 'temporary_block_time', 'value' => (string) self::BLOCK_LENGTH_SECONDS],
            // The per-IP throttle on this route is a SECOND control and a real one -- it answers 429 after three attempts from one
            // address, which is why these cases first read as broken. It is lifted here, as the other tests of this suite lift it, so
            // that the subject is the per-NUMBER counter and not the per-address one: an attacker with a thousand addresses meets only
            // the counter, and the counter is what this criterion is about.
            ['type' => 'auth_attempts_per_minute', 'value' => '600'],
        ]);
        clearWebConfigCacheKeys();

        $this->aCodeWaitingFor(self::PHONE);
    }

    /** A code the platform has texted and is waiting to be used, as the check-phone path leaves it. */
    private function aCodeWaitingFor(string $phone): void
    {
        DB::table('phone_or_email_verifications')->insert([
            'phone_or_email' => $phone, 'token' => self::OTP, 'otp_hit_count' => 0, 'is_temp_blocked' => 0,
            'temp_block_time' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function tryCode(string $phone, string $code): array
    {
        $response = $this->postJson(self::VERIFY_PHONE, ['phone' => $phone, 'token' => $code]);
        $response->assertStatus(403);

        return (array) $response->json('errors.0');
    }

    private function rowOf(string $phone): object
    {
        return DB::table('phone_or_email_verifications')->where('phone_or_email', $phone)->first();
    }

    public function test_each_wrong_code_counts_against_the_number_it_was_tried_against(): void
    {
        foreach (range(1, self::MAXIMUM_ATTEMPTS) as $attempt) {
            $answer = $this->tryCode(self::PHONE, '000000');

            $this->assertSame('token', $answer['code'] ?? null, "attempt {$attempt} is refused for the code and not yet for the count");
            $this->assertSame($attempt, (int) $this->rowOf(self::PHONE)->otp_hit_count, "attempt {$attempt} is counted once");
            $this->assertSame(0, (int) $this->rowOf(self::PHONE)->is_temp_blocked, "attempt {$attempt} is within the operator's maximum");
        }
    }

    public function test_the_number_is_blocked_on_the_attempt_after_the_operators_maximum(): void
    {
        foreach (range(1, self::MAXIMUM_ATTEMPTS) as $ignored) {
            $this->tryCode(self::PHONE, '000000');
        }

        $answer = $this->tryCode(self::PHONE, '000000');

        $this->assertSame('otp_temp_blocked', $answer['code'] ?? null, 'the refusal says it is the count and not the code');
        $row = $this->rowOf(self::PHONE);
        $this->assertSame(1, (int) $row->is_temp_blocked);
        $this->assertNotNull($row->temp_block_time, 'a block with no moment is a block nothing can ever lift');
    }

    public function test_a_smaller_maximum_blocks_the_number_sooner(): void
    {
        DB::table('business_settings')->where('type', 'maximum_otp_hit')->update(['value' => '1']);
        clearWebConfigCacheKeys();

        $this->assertSame(['token', 'otp_temp_blocked'], [$this->tryCode(self::PHONE, '000000')['code'], $this->tryCode(self::PHONE, '000000')['code']]);
    }

    public function test_a_blocked_number_is_refused_even_when_the_right_code_is_given(): void
    {
        foreach (range(1, self::MAXIMUM_ATTEMPTS + 1) as $ignored) {
            $this->tryCode(self::PHONE, '000000');
        }

        $answer = $this->tryCode(self::PHONE, self::OTP);

        $this->assertSame('otp_block_time', $answer['code'] ?? null, 'the right code during a block is still refused, which is what makes the block worth having');
        $this->assertSame(0, (int) DB::table('users')->where('phone', self::PHONE)->value('is_phone_verified'), 'and nothing was verified');
        $this->assertNotNull($this->rowOf(self::PHONE), 'the code row is not consumed by a blocked attempt');
    }

    public function test_the_counter_belongs_to_the_number_it_counts_and_not_to_the_platform(): void
    {
        $this->aCodeWaitingFor(self::ANOTHER_PHONE);

        foreach (range(1, self::MAXIMUM_ATTEMPTS + 1) as $ignored) {
            $this->tryCode(self::PHONE, '000000');
        }

        $this->assertSame(1, (int) $this->rowOf(self::PHONE)->is_temp_blocked, 'the number that was guessed at is blocked');

        $untouched = $this->rowOf(self::ANOTHER_PHONE);
        $this->assertSame(0, (int) $untouched->otp_hit_count, 'the other customer was charged nothing for somebody else\'s guessing');
        $this->assertSame(0, (int) $untouched->is_temp_blocked);
        $this->assertNull($untouched->temp_block_time);

        $answer = $this->tryCode(self::ANOTHER_PHONE, '000000');
        $this->assertSame('token', $answer['code'] ?? null, 'and may still try: a platform-wide counter would be a denial of service in the clothes of a security control');
    }

    /**
     * TODAY'S BEHAVIOUR, pinned under a name that says it is not a decision.
     *
     * The block is only applied while the row's `updated_at` is newer than `otp_resend_time`
     * (`CustomerTrait::checkCustomerOTPBlockTimeOrInvalid`), so a guesser who leaves longer than that window between attempts raises
     * `otp_hit_count` without bound and is never blocked. Here the row is aged past the window between attempts, the count passes the
     * maximum, and the answer is still the ordinary wrong-code refusal.
     *
     * Not changed: removing the window would start refusing requests this platform accepts today, which is the owner's. Reported in
     * docs/gcc/tracker/owner-decisions.md with the recommendation.
     */
    public function test_current_behaviour_attempts_spread_wider_than_the_resend_window_never_reach_the_block(): void
    {
        foreach (range(1, self::MAXIMUM_ATTEMPTS + 2) as $ignored) {
            $this->tryCode(self::PHONE, '000000');
            DB::table('phone_or_email_verifications')
                ->where('phone_or_email', self::PHONE)
                ->update(['updated_at' => now()->subSeconds(self::RESEND_WINDOW_SECONDS + 1)]);
        }

        $row = $this->rowOf(self::PHONE);
        $this->assertGreaterThan(self::MAXIMUM_ATTEMPTS, (int) $row->otp_hit_count, 'the count passed the operator\'s maximum');
        $this->assertSame(0, (int) $row->is_temp_blocked, 'and the number is not blocked: the slow guesser is the one this gate does not catch');
    }
}
