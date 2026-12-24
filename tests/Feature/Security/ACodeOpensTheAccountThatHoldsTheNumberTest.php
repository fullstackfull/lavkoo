<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Customer\Auth\CustomerAuthController;
use App\Models\User;
use App\Rules\OneAccountPerPhone;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\AddsTheCustomerColumns;

/**
 * On the website, the one thing that opens the account a number is on is a code that was sent to that number (A2-06).
 *
 * The sign-in by code asks for a number, sends a code to it, and signs in whoever types it back. The number is one number from the first
 * step to the last: the code goes to the canonical number and is kept under it, and the account it opens is the one that holds the number,
 * however it is stored. So a customer who types their number another way finds the account they have, with everything in it as it was,
 * instead of being given a second one. A number nobody has still opens an account, one, and it is stored under its canonical number.
 *
 * What proves a number is the code and nothing else. A code sent to one number opens nobody else's account; the wrong code opens none; and a
 * number typed beside a provider's sign-in, which says nothing about phones, is refused when somebody holds it, before any code is sent.
 */
final class ACodeOpensTheAccountThatHoldsTheNumberTest extends CustomerAuthTestCase
{
    use AddsTheCustomerColumns;

    private const AS_IT_IS_STORED = '055 123-4567';

    private const THE_NUMBER = '+966551234567';

    private const SPELLINGS = ['+966551234567', '00966551234567', '0551234567', '551234567', '966551234567', '055-123 4567', '٠٥٥١٢٣٤٥٦٧'];

    private const A_NUMBER_NOBODY_HAS = '+966559876543';

    protected function setUp(): void
    {
        parent::setUp();

        $this->addTheCustomerColumns();
        DB::table('business_settings')->insert(['type' => 'auth_attempts_per_minute', 'value' => '600']);
        $this->configureLogin(['login_options' => ['otp_login' => 1, 'manual_login' => 1, 'social_login' => 1]]);
        config(['gcc.identity.canonical_phone.checked' => true]);
    }

    // ---- the customer, and what they do on the page ----

    /** @param array<string, mixed> $attributes */
    private function theHolder(array $attributes = []): User
    {
        $customer = $this->makeCustomer($attributes + ['phone' => self::AS_IT_IS_STORED, 'name' => 'Dana Khalil', 'email' => 'dana@example.test']);
        Artisan::call('gcc:identity:backfill-canonical-phone', ['--write' => true]);

        return $customer->refresh();
    }

    /** Asks for a code and answers the identity the next page posts back with it, which is what the browser carries from page to page. */
    private function asksForACode(string $typed): string
    {
        $answer = $this->post('/customer/auth/login', ['login_type' => 'otp-login', 'phone' => $typed])->assertRedirect();
        parse_str((string) parse_url((string) $answer->headers->get('location'), PHP_URL_QUERY), $query);

        return (string) ($query['identity'] ?? '');
    }

    private function entersTheCode(string $identity, string $code = self::OTP): TestResponse
    {
        return $this->post('/customer/auth/login/verify-account/submit', [
            'identity' => $identity, 'type' => base64_encode('phone_verification'), 'token' => $code,
        ]);
    }

    /** @param array<string, string> $profile */
    private function sendsTheProfile(string $identity, array $profile): TestResponse
    {
        return $this->post('/customer/auth/login/update-info', ['identity' => $identity] + $profile);
    }

    private function leavesTheSite(): void
    {
        auth('customer')->logout();
        $this->flushSession();
    }

    /** @return list<string> what a code is remembered under, which is where it was sent */
    private function numbersACodeWasSentTo(): array
    {
        return DB::table('phone_or_email_verifications')->pluck('phone_or_email')->all();
    }

    /** @return list<int> */
    private function accounts(): array
    {
        return DB::table('users')->orderBy('id')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    /** @return array<string, mixed> the row without the two things every sign-in moves */
    private function rowOf(User $customer): array
    {
        return array_diff_key((array) DB::table('users')->where('id', $customer->id)->first(), array_flip(['remember_token', 'updated_at']));
    }

    // ---- the code sent to the number ----

    public function test_a_code_signs_in_to_the_account_that_holds_the_number_in_every_spelling(): void
    {
        $holder = $this->theHolder();
        $asItWas = $this->rowOf($holder);

        foreach (self::SPELLINGS as $typed) {
            $identity = $this->asksForACode($typed);
            $this->assertSame([self::THE_NUMBER], $this->numbersACodeWasSentTo(), "the code for {$typed} goes to the number");

            $this->entersTheCode($identity);

            $this->assertAuthenticatedAs($holder, 'customer');
            $this->assertSame([$holder->id], $this->accounts(), "{$typed} opened a second account");
            $this->assertSame($asItWas, $this->rowOf($holder), "{$typed} changed the account it signed in to");
            $this->leavesTheSite();
        }
    }

    public function test_a_wrong_code_and_a_code_of_another_number_open_nobodys_account(): void
    {
        $holder = $this->theHolder();

        $this->entersTheCode($this->asksForACode(self::THE_NUMBER), code: '000000');
        $this->assertGuest('customer');

        $this->leavesTheSite();
        $this->asksForACode(self::A_NUMBER_NOBODY_HAS);
        DB::table('phone_or_email_verifications')->where('phone_or_email', self::THE_NUMBER)->delete();
        foreach ([self::THE_NUMBER, self::AS_IT_IS_STORED] as $theHoldersNumber) {
            $this->entersTheCode(base64_encode($theHoldersNumber));
            $this->assertGuest('customer');
        }
        $this->entersTheCode(base64_encode(self::A_NUMBER_NOBODY_HAS));
        $this->sendsTheProfile(base64_encode(self::THE_NUMBER), ['name' => 'Mallory Attacker', 'email' => 'mallory@example.test']);

        $this->assertGuest('customer');
        $this->assertSame('Dana Khalil', $holder->refresh()->name);
        $this->assertSame([$holder->id], $this->accounts());
    }

    public function test_a_number_nobody_has_opens_one_account_and_the_next_spelling_of_it_finds_that_one(): void
    {
        $identity = $this->asksForACode('0559876543');
        $this->entersTheCode($identity);
        $this->sendsTheProfile($identity, ['name' => 'Huda Alqahtani', 'email' => 'huda@example.test']);

        $opened = User::query()->sole();
        $this->assertAuthenticatedAs($opened, 'customer');
        $this->assertSame([self::A_NUMBER_NOBODY_HAS, self::A_NUMBER_NOBODY_HAS], [$opened->phone, $opened->canonical_phone]);

        $this->leavesTheSite();
        $this->entersTheCode($this->asksForACode('00966 559 876 543'));

        $this->assertAuthenticatedAs($opened, 'customer');
        $this->assertSame([$opened->id], $this->accounts());
    }

    /** An account the shop's staff opened has a first and a last name and no `name`, which is what the page after the code asks for. */
    public function test_an_account_that_has_no_name_yet_is_completed_and_keeps_its_number_its_password_and_its_address(): void
    {
        $holder = $this->theHolder(['name' => null]);

        $identity = $this->asksForACode('0551234567');
        $this->entersTheCode($identity)->assertRedirect(route('customer.auth.login.update-info', ['identity' => $identity]));
        $this->assertGuest('customer');
        $this->sendsTheProfile($identity, ['name' => 'Dana Khalil', 'email' => '']);

        $this->assertAuthenticatedAs($holder, 'customer');
        $this->assertSame([$holder->id], $this->accounts());
        $completed = $holder->fresh();
        $this->assertSame('Dana Khalil', $completed->name);
        $this->assertSame(
            [self::AS_IT_IS_STORED, $holder->password, 'dana@example.test'],
            [$completed->phone, $completed->password, $completed->email],
        );
    }

    /** The shop's staff add the customer while the customer is between the code and the form: the form completes that account. */
    public function test_an_account_opened_for_the_number_between_the_code_and_the_form_keeps_its_number_and_its_password(): void
    {
        $identity = $this->asksForACode('0551234567');
        $this->entersTheCode($identity);
        $opened = $this->theHolder(['name' => null]);

        $this->sendsTheProfile($identity, ['name' => 'Dana Khalil', 'email' => '']);

        $this->assertAuthenticatedAs($opened, 'customer');
        $completed = $opened->fresh();
        $this->assertSame(
            ['Dana Khalil', self::AS_IT_IS_STORED, $opened->password],
            [$completed->name, $completed->phone, $completed->password],
        );
        $this->assertSame([$opened->id], $this->accounts());
    }

    /** The customer registers in the app while the form is open on the website: the form signs in to that account and changes nothing in it. */
    public function test_an_account_registered_between_the_code_and_the_form_is_signed_in_to_and_left_as_it_is(): void
    {
        $identity = $this->asksForACode('0551234567');
        $this->entersTheCode($identity);
        $registered = $this->theHolder();
        $asItWas = $this->rowOf($registered);

        $this->sendsTheProfile($identity, ['name' => 'Somebody Else', 'email' => 'another@example.test']);

        $this->assertAuthenticatedAs($registered, 'customer');
        $this->assertSame($asItWas, $this->rowOf($registered));
        $this->assertSame([$registered->id], $this->accounts());
    }

    /** Eight digits are a number in Kuwait and none in Saudi Arabia: a code sent to them as they stand was not sent to the Kuwaiti number. */
    public function test_a_code_asked_for_in_one_country_opens_nobodys_account_in_another(): void
    {
        $kuwaiti = $this->theHolder(['phone' => '+96555512345', 'name' => 'Huda Alsabah', 'email' => 'huda@example.test']);
        $asItWas = $this->rowOf($kuwaiti);
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        $identity = $this->withHeader(StorefrontResolver::HEADER, 'SA')->asksForACode('55512345');
        $this->assertSame(['55512345'], $this->numbersACodeWasSentTo());

        $this->withHeader(StorefrontResolver::HEADER, 'KW')->entersTheCode($identity)
            ->assertRedirect(route('customer.auth.login.update-info', ['identity' => $identity]));
        $this->assertGuest('customer');
        $this->sendsTheProfile($identity, ['name' => 'Somebody Else', 'email' => 'another@example.test']);

        $this->assertGuest('customer');
        $this->assertSame([$kuwaiti->id], $this->accounts());
        $this->assertSame($asItWas, $this->rowOf($kuwaiti));
    }

    public function test_a_code_that_firebase_sent_signs_in_to_the_holder_as_well(): void
    {
        $holder = $this->theHolder();
        $this->useFirebase();
        Http::fake([
            '*accounts:sendVerificationCode*' => Http::response(['sessionInfo' => 'a-session']),
            '*accounts:signInWithPhoneNumber*' => Http::response(['phoneNumber' => self::THE_NUMBER]),
        ]);

        $this->entersTheCode($this->asksForACode('0551234567'));

        $this->assertAuthenticatedAs($holder, 'customer');
        $this->assertSame([$holder->id], $this->accounts());
        Http::assertSentCount(2);
        Http::assertNotSent(static fn (Request $sent): bool => $sent['phoneNumber'] !== self::THE_NUMBER);
    }

    /**
     * The other half of the Firebase sign-in takes a code that a page asked Google for itself. No route leads to it today, so this case gives
     * it one: the rule stands in it for the day a page posts there, and what it goes by is the number Google says the code was sent to.
     */
    public function test_a_code_a_page_asked_firebase_for_signs_in_to_the_holder_and_one_it_does_not_accept_signs_in_nobody(): void
    {
        Route::middleware('web')->post('/a-page-that-asked-firebase', [CustomerAuthController::class, 'firebaseAuthVerifySubmit']);
        $holder = $this->theHolder();
        $this->useFirebase();
        Http::fake(['*accounts:signInWithPhoneNumber*' => Http::sequence()
            ->push(['error' => ['message' => 'INVALID_CODE']], 400)
            ->push(['phoneNumber' => self::THE_NUMBER])]);
        $code = ['phone' => '966551234567', 'session' => 'a-session', 'code' => self::OTP];

        $this->post('/a-page-that-asked-firebase', $code);
        $this->assertGuest('customer');

        $this->post('/a-page-that-asked-firebase', $code);
        $this->assertAuthenticatedAs($holder, 'customer');
        $this->assertSame([$holder->id], $this->accounts());
        $this->assertSame(self::AS_IT_IS_STORED, $holder->refresh()->phone);
    }

    private function useFirebase(): void
    {
        DB::table('business_settings')->insert([
            ['type' => 'fcm_credentials', 'value' => json_encode(['apiKey' => 'throwaway'])],
            ['type' => 'firebase_otp_verification', 'value' => json_encode(['status' => 1, 'web_api_key' => 'throwaway'])],
        ]);
        cache()->flush();
    }

    // ---- what is no proof ----

    /** With the phone check on, a free number is sent a code and a number that is held is refused before one is sent. */
    public function test_a_number_typed_beside_a_providers_sign_in_opens_nobodys_account_and_is_sent_no_code(): void
    {
        $holder = $this->theHolder();
        $asItWas = $this->rowOf($holder);
        $this->configureLogin(['login_options' => ['otp_login' => 1, 'social_login' => 1], 'phone_verification' => 1]);

        foreach (self::SPELLINGS as $typed) {
            $this->leavesTheSite();
            $this->typesANumberAfterAProvider($typed);

            $this->assertStringContainsString(OneAccountPerPhone::alreadyRegistered(), (string) json_encode(session('toastr::messages')));
            $this->assertGuest('customer');
            $this->assertSame([], $this->numbersACodeWasSentTo(), "a code was sent to {$typed}");
            $this->assertSame([$holder->id], $this->accounts());
        }
        $this->assertSame($asItWas, $this->rowOf($holder));

        $this->leavesTheSite();
        $this->typesANumberAfterAProvider(self::A_NUMBER_NOBODY_HAS);

        $this->assertSame([self::A_NUMBER_NOBODY_HAS], $this->numbersACodeWasSentTo());
    }

    private function typesANumberAfterAProvider(string $typed): void
    {
        $pending = [
            'name' => 'Huda', 'f_name' => 'Huda', 'l_name' => '', 'email' => 'huda@example.test', 'phone' => '',
            'login_medium' => 'google', 'social_id' => 'google-uid-1',
        ];

        $this->withSession(['social_login_new_customer' => $pending])->from('/')->post(
            route('customer.auth.social-login-confirmation.update'),
            ['identity' => base64_encode('huda@example.test'), 'phone' => $typed, 'name' => 'Huda'],
        );
    }

    // ---- the switch ----

    public function test_with_the_switch_off_another_spelling_opens_a_second_account_as_it_does_today(): void
    {
        config(['gcc.identity.canonical_phone.checked' => false]);
        $holder = $this->theHolder();

        $identity = $this->asksForACode('0551234567');
        $this->assertSame(['0551234567'], $this->numbersACodeWasSentTo(), 'the code goes to the string that was typed');
        $this->entersTheCode($identity);
        $this->sendsTheProfile($identity, ['name' => 'Dana Khalil', 'email' => 'another@example.test']);

        $this->assertCount(2, $this->accounts());
        $this->assertFalse($holder->is(auth('customer')->user()));
    }

    /** The switch is turned on while somebody is between the code and the form that follows it: the form asks who holds the number as well. */
    public function test_a_number_whose_code_was_entered_before_the_switch_was_on_opens_no_second_account_after_it(): void
    {
        config(['gcc.identity.canonical_phone.checked' => false]);
        $holder = $this->theHolder();
        $identity = $this->asksForACode('0551234567');
        $this->entersTheCode($identity)->assertRedirect(route('customer.auth.login.update-info', ['identity' => $identity]));

        config(['gcc.identity.canonical_phone.checked' => true]);
        $this->sendsTheProfile($identity, ['name' => 'Dana Khalil', 'email' => 'another@example.test']);

        $this->assertStringContainsString(OneAccountPerPhone::alreadyRegistered(), (string) json_encode(session('toastr::messages')));
        $this->assertGuest('customer');
        $this->assertSame([$holder->id], $this->accounts());
    }
}
