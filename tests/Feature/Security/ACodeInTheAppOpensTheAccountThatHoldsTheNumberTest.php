<?php

namespace Tests\Feature\Security;

use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AddsTheCustomerColumns;

/**
 * In the customer app, the one thing that opens the account a number is on is a code that was sent to that number (A2-06).
 *
 * The twin of {@see ACodeOpensTheAccountThatHoldsTheNumberTest}, over the routes the app calls. A code is sent to the canonical number and
 * kept under it, so it can be typed back beside any spelling of that number and beside no other number, and wrong codes are counted on the
 * number and not on the way it was written. What it opens is the account that holds the number; a number nobody has is answered with the
 * proof a registration needs; and a number that is written the same way in two countries is two numbers, each opened by its own code.
 */
final class ACodeInTheAppOpensTheAccountThatHoldsTheNumberTest extends CustomerPasswordResetTestCase
{
    use AddsTheCustomerColumns;

    private const AS_IT_IS_STORED = '055 123-4567';

    private const THE_NUMBER = '+966551234567';

    private const SPELLINGS = ['+966551234567', '00966551234567', '0551234567', '551234567', '966551234567', '055-123 4567', '٠٥٥١٢٣٤٥٦٧'];

    private const A_NUMBER_NOBODY_HAS = '+966559876543';

    private const VERIFY_OTP = '/api/v1/auth/verify-otp';

    private const VERIFY_PHONE = '/api/v1/auth/verify-phone';

    protected function setUp(): void
    {
        parent::setUp();

        $this->addTheCustomerColumns();
        $this->textMessagesThroughZender();
        config(['gcc.identity.canonical_phone.checked' => true]);
    }

    /** @return array<string, array{string}> the two routes a code signs in through */
    public static function theWaysToSignInWithACode(): array
    {
        return ['verify-otp' => [self::VERIFY_OTP], 'verify-phone' => [self::VERIFY_PHONE]];
    }

    // ---- the customer, and what they do in the app ----

    /** @param array<string, mixed> $attributes */
    private function theHolder(string $phone = self::AS_IT_IS_STORED, array $attributes = []): int
    {
        $customer = $this->customer($phone, 'dana@example.test', $attributes);
        $this->everyNumberIsRead();

        return $customer;
    }

    private function everyNumberIsRead(): void
    {
        Artisan::call('gcc:identity:backfill-canonical-phone', ['--write' => true]);
    }

    /** Asks for a code the way it is typed here, and answers the code after proving which number it went to. */
    private function theCodeSentTo(string $number, string $typed): string
    {
        $this->postJson('/api/v1/auth/check-phone', ['phone' => $typed])->assertOk();
        [$sentTo, $code] = $this->theLastTextMessage();
        $this->assertSame($number, $sentTo, "the code for {$typed} goes to the number");

        return $code;
    }

    /** @return array{string, string} the number it went to, and the code in it */
    private function theLastTextMessage(): array
    {
        $message = Http::recorded(static fn (HttpRequest $request): bool => str_contains($request->url(), 'zender.test'))->last()[0];
        preg_match('/\d{6}/', $message['message'], $code);

        return [$message['phone'], $code[0]];
    }

    private function entersTheCode(string $route, string $typed, string $code): TestResponse
    {
        return $this->postJson($route, ['phone' => $typed, 'token' => $code]);
    }

    /** A code that was sent before, so that a case can choose it. */
    private function aCodeKeptUnder(string $number, string $code): void
    {
        DB::table('phone_or_email_verifications')->insert(['phone_or_email' => $number, 'token' => $code, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<string> */
    private function numbersACodeIsKeptUnder(): array
    {
        return DB::table('phone_or_email_verifications')->pluck('phone_or_email')->all();
    }

    private function phoneOf(int $customer): string
    {
        return (string) DB::table('users')->where('id', $customer)->value('phone');
    }

    // ---- the code sent to the number ----

    #[DataProvider('theWaysToSignInWithACode')]
    public function test_a_code_signs_in_to_the_account_that_holds_the_number_in_every_spelling(string $route): void
    {
        $holder = $this->theHolder();

        foreach (self::SPELLINGS as $earlierSignIns => $typed) {
            $code = $this->theCodeSentTo(self::THE_NUMBER, typed: $typed);

            $this->entersTheCode($route, $typed, $code)->assertOk()->assertJsonStructure(['token']);

            $this->assertSame($earlierSignIns + 1, $this->tokensOf($holder), "{$typed} signs in to the account that holds the number");
            $this->assertSame([], $this->numbersACodeIsKeptUnder(), 'and the code is spent');
        }
        $this->assertSame(1, DB::table('users')->count());
        $this->assertSame(self::AS_IT_IS_STORED, $this->phoneOf($holder));
    }

    #[DataProvider('theWaysToSignInWithACode')]
    public function test_a_wrong_code_and_a_code_of_another_number_open_nobodys_account(string $route): void
    {
        $holder = $this->theHolder();
        $this->aCodeKeptUnder(self::THE_NUMBER, '246810');
        $this->aCodeKeptUnder(self::A_NUMBER_NOBODY_HAS, '135790');

        foreach (['000000', '135790'] as $code) {
            $this->entersTheCode($route, '0551234567', $code)->assertForbidden()->assertJsonMissingPath('token');
        }

        $this->assertSame(0, $this->tokensOf($holder));
    }

    public function test_wrong_codes_typed_beside_several_spellings_are_counted_on_the_one_number(): void
    {
        $holder = $this->theHolder();
        $this->aCodeKeptUnder(self::THE_NUMBER, '246810');

        foreach (array_slice(self::SPELLINGS, 0, 5) as $typed) {
            $this->entersTheCode(self::VERIFY_OTP, $typed, '000000')->assertForbidden();
        }

        $this->entersTheCode(self::VERIFY_OTP, '055-123 4567', '246810')->assertForbidden()->assertJsonPath('errors.0.code', 'otp_temp_blocked');
        $this->assertSame(0, $this->tokensOf($holder));
    }

    #[DataProvider('theWaysToSignInWithACode')]
    public function test_a_suspended_account_is_not_signed_in_to_by_its_code(string $route): void
    {
        $holder = $this->theHolder(attributes: ['is_active' => 0]);

        $this->entersTheCode($route, '0551234567', $this->theCodeSentTo(self::THE_NUMBER, typed: '0551234567'))
            ->assertForbidden()->assertJsonPath('errors.0.code', 'active');

        $this->assertSame(0, $this->tokensOf($holder));
    }

    public function test_a_number_nobody_has_registers_one_account_and_the_next_spelling_of_it_finds_that_one(): void
    {
        $this->theHolder();
        $code = $this->theCodeSentTo(self::A_NUMBER_NOBODY_HAS, typed: '0559876543');
        $proof = $this->entersTheCode(self::VERIFY_OTP, '0559876543', $code)->assertOk()->assertJsonMissingPath('token')->json('temporary_token');

        $this->postJson('/api/v1/auth/registration-with-otp', ['name' => 'Huda', 'phone' => '0559876543', 'temporary_token' => $proof])->assertOk();
        $opened = (int) DB::table('users')->where('canonical_phone', self::A_NUMBER_NOBODY_HAS)->sole()->id;
        $code = $this->theCodeSentTo(self::A_NUMBER_NOBODY_HAS, typed: '00966 559 876 543');
        $this->entersTheCode(self::VERIFY_OTP, '00966 559 876 543', $code)->assertOk()->assertJsonStructure(['token']);

        $this->assertSame(2, $this->tokensOf($opened));
        $this->assertSame(2, DB::table('users')->count());
    }

    /** Two accounts that share a number are in the table already. Nobody is moved from one to the other by a new rule about spelling. */
    public function test_of_two_accounts_with_one_number_a_code_opens_the_one_stored_as_it_was_typed_and_otherwise_the_oldest(): void
    {
        $oldest = $this->customer(self::AS_IT_IS_STORED, 'dana@example.test');
        $second = $this->customer(self::THE_NUMBER, 'dana.k@example.test');
        $this->everyNumberIsRead();

        foreach ([self::THE_NUMBER => $second, self::AS_IT_IS_STORED => $oldest, '00966551234567' => $oldest] as $typed => $opened) {
            $before = $this->tokensOf($opened);
            $this->entersTheCode(self::VERIFY_OTP, $typed, $this->theCodeSentTo(self::THE_NUMBER, typed: $typed))->assertOk();

            $this->assertSame($before + 1, $this->tokensOf($opened), $typed);
        }
    }

    /** A Saudi and an Emirati mobile are both written 05 and eight digits at home. */
    public function test_a_number_written_the_same_way_in_two_countries_is_opened_by_the_code_of_its_own_country_alone(): void
    {
        $saudi = $this->theHolder(phone: '0501234567');
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.AE.active' => true]);

        $this->theAppIsUsedIn('AE');
        $code = $this->theCodeSentTo('+971501234567', typed: '0501234567');
        $this->entersTheCode(self::VERIFY_OTP, '0501234567', $code)->assertOk()->assertJsonMissingPath('token')->assertJsonStructure(['temporary_token']);
        $this->assertSame(0, $this->tokensOf($saudi));

        $this->theAppIsUsedIn('SA');
        $code = $this->theCodeSentTo('+966501234567', typed: '0501234567');
        $this->entersTheCode(self::VERIFY_OTP, '0501234567', $code)->assertOk()->assertJsonStructure(['token']);
        $this->assertSame(1, $this->tokensOf($saudi));
    }

    /** An account of another country may be stored without its country code: the code for that string goes to the number the account has. */
    public function test_the_string_an_account_of_another_country_is_stored_under_sends_the_code_to_that_accounts_own_number(): void
    {
        $kuwaiti = $this->customer('55512345', 'huda@example.test');
        Artisan::call('gcc:identity:backfill-canonical-phone', ['--write' => true, '--market' => 'KW']);
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        $this->theAppIsUsedIn('SA');

        $code = $this->theCodeSentTo('+96555512345', typed: '55512345');
        $this->entersTheCode(self::VERIFY_OTP, '55512345', $code)->assertOk()->assertJsonStructure(['token']);

        $this->assertSame(1, $this->tokensOf($kuwaiti));
    }

    /** The app names its storefront in a header, and only a web request is asked for one: a test is a console process and is told instead. */
    private function theAppIsUsedIn(string $country): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->contextOfRecordedCountry($country));
    }

    // ---- the other places of the app that read a code ----

    public function test_a_code_google_accepted_signs_in_to_the_holder_and_one_it_refused_signs_in_nobody(): void
    {
        $holder = $this->theHolder();
        $this->firebaseKnows([
            'the-holders-session' => ['phone' => self::THE_NUMBER, 'code' => '246810'],
            'a-session-of-another-number' => ['phone' => self::A_NUMBER_NOBODY_HAS, 'code' => '135790'],
        ]);
        $this->postJson('/api/v1/auth/firebase-auth-token-store', ['identity' => self::THE_NUMBER, 'token' => 'the-holders-session'])->assertOk();
        $enter = fn (string $session, string $code): TestResponse => $this->postJson(
            '/api/v1/auth/firebase-auth-verify',
            ['sessionInfo' => $session, 'phoneNumber' => self::THE_NUMBER, 'code' => $code],
        );

        $enter('the-holders-session', '000000')->assertForbidden();
        $enter('a-session-of-another-number', '135790')->assertOk()->assertJsonMissingPath('token')->assertJsonStructure(['temp_token']);
        $this->assertSame(0, $this->tokensOf($holder), 'the number is the one Google names, and not the one that was typed');

        $enter('the-holders-session', '246810')->assertOk()->assertJsonStructure(['token']);
        $this->assertSame(1, $this->tokensOf($holder));
        $this->assertSame(self::AS_IT_IS_STORED, $this->phoneOf($holder));
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_a_code_for_the_profile_marks_the_holders_number_as_proved_and_nobody_elses(): void
    {
        $holder = $this->theHolder(attributes: ['is_phone_verified' => 0]);
        $somebodyElse = $this->customer('+966500000002', 'huda@example.test', ['is_phone_verified' => 0]);
        $numberAndProof = static fn (int $customer): array => array_values(
            (array) DB::table('users')->where('id', $customer)->first(['phone', 'is_phone_verified']),
        );

        foreach (self::SPELLINGS as $typed) {
            DB::table('users')->where('id', $holder)->update(['is_phone_verified' => 0]);
            $this->postJson('/api/v1/auth/verify-profile-info', [
                'type' => 'phone', 'email_or_phone' => $typed, 'token' => $this->theCodeSentTo(self::THE_NUMBER, typed: $typed), 'guest_id' => 9001,
            ])->assertOk();

            $this->assertEquals([self::AS_IT_IS_STORED, 1], $numberAndProof($holder), $typed);
        }
        $this->assertEquals(['+966500000002', 0], $numberAndProof($somebodyElse));
        $this->assertSame(2, DB::table('users')->count());
    }

    public function test_a_password_reset_also_spends_the_code_that_is_kept_under_the_number(): void
    {
        $holder = $this->theHolder(phone: '0551234567');
        $this->postJson('/api/v1/auth/forgot-password', ['email_or_phone' => '0551234567', 'type' => 'phone'])->assertOk();
        [, $code] = $this->theLastTextMessage();
        $this->assertSame([self::THE_NUMBER], $this->numbersACodeIsKeptUnder());

        $this->putJson('/api/v1/auth/reset-password', [
            'identity' => '0551234567', 'otp' => $code, 'password' => self::NEW_PASSWORD, 'confirm_password' => self::NEW_PASSWORD,
        ])->assertOk();

        $this->assertTookPassword($holder);
        $this->assertSame([], $this->numbersACodeIsKeptUnder());
        $this->entersTheCode(self::VERIFY_OTP, '0551234567', $code)->assertForbidden();
    }

    public function test_a_code_that_is_sent_again_is_kept_under_the_number_it_went_to(): void
    {
        $this->theHolder(attributes: ['temporary_token' => 'the-token-of-a-sign-in-that-waits-for-a-code']);

        $this->postJson('/api/v1/auth/resend-otp-check-phone', [
            'temporary_token' => 'the-token-of-a-sign-in-that-waits-for-a-code', 'phone' => '00966551234567',
        ])->assertOk();

        $this->assertSame([self::THE_NUMBER], $this->numbersACodeIsKeptUnder());
    }

    // ---- the switch ----

    public function test_with_the_switch_off_another_spelling_is_a_number_nobody_has_as_it_is_today(): void
    {
        config(['gcc.identity.canonical_phone.checked' => false]);
        $holder = $this->theHolder();

        $code = $this->theCodeSentTo('0551234567', typed: '0551234567');
        $this->assertSame(['0551234567'], $this->numbersACodeIsKeptUnder());
        $this->entersTheCode(self::VERIFY_OTP, '0551234567', $code)->assertOk()->assertJsonMissingPath('token')->assertJsonStructure(['temporary_token']);

        $this->assertSame(0, $this->tokensOf($holder));
    }
}
