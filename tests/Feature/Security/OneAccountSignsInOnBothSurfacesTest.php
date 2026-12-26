<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\LoadsPassportKeys;

/**
 * One account, one password, two front doors: the website's sign-in and the app's both authenticate THE SAME `users` row (A-05).
 *
 * The tracker row for this criterion named the two controllers and then said `no test of either login endpoint`, which is the whole
 * difficulty: the claim is about two code paths agreeing, and reading each of them separately is exactly how you fail to notice that they
 * do not. `CustomerAuthController::loginByEmailOrPhone()` attempts on the `customer` guard; `CustomerAPIAuthController::login()` attempts
 * on the DEFAULT guard, which is `web`. Two guards, two session drivers, one sentence in the criterion -- so the question is whether they
 * reach one provider, and the only honest way to ask is to sign the same person in through both doors and compare the id that comes back.
 *
 * **Why the id and not the outcome.** Both endpoints answering 200 proves nothing: two guards over two providers would also both answer
 * 200, each having signed in a different person. What the criterion is about is the row, so the row is what is asserted -- the website's
 * authenticated id, the id the app's token was minted for, and the one row that exists, all the same number.
 *
 * Driven through the real endpoints with real credentials, not through the guards, because the guard a controller picks is the thing that
 * could be wrong. The app's half ends at a Passport token, so this suite carries Passport's own tables and a throwaway key pair.
 */
class OneAccountSignsInOnBothSurfacesTest extends CustomerAuthTestCase
{
    use LoadsPassportKeys;

    private const PASSPORT_MIGRATIONS = [
        '2016_06_01_000001_create_oauth_auth_codes_table.php',
        '2016_06_01_000002_create_oauth_access_tokens_table.php',
        '2016_06_01_000003_create_oauth_refresh_tokens_table.php',
        '2016_06_01_000004_create_oauth_clients_table.php',
        '2016_06_01_000005_create_oauth_personal_access_clients_table.php',
    ];

    /** The admin's login settings as the installation stores them: ONE `login_options` row holding JSON, plus the verification switches. */
    private const LOGIN_OPTIONS = [
        'login_options' => ['manual_login' => true, 'otp_login' => false],
        'phone_verification' => 0,
        'email_verification' => 0,
    ];

    private const EMAIL = 'one.account@example.test';

    private const PHONE = '0500000077';

    private const PASSWORD = 'One1!password';

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildPassportTables();
        $this->loadPassportKeys();
        $this->configureLogin(self::LOGIN_OPTIONS);

        $this->customer = $this->makeCustomer([
            'email' => self::EMAIL,
            'phone' => self::PHONE,
            'password' => bcrypt(self::PASSWORD),
        ]);
    }

    protected function tearDown(): void
    {
        $this->removePassportKeys();

        parent::tearDown();
    }

    private function buildPassportTables(): void
    {
        foreach (self::PASSPORT_MIGRATIONS as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        DB::table('oauth_clients')->insert([
            'id' => 1, 'user_id' => null, 'name' => 'Personal Access Client', 'secret' => 'throwaway-secret', 'provider' => 'users',
            'redirect' => 'http://localhost', 'personal_access_client' => 1, 'password_client' => 0, 'revoked' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('oauth_personal_access_clients')->insert(['client_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The website's sign-in, as a person fills it in. */
    private function signInOnTheWebsite(string $identity, string $password = self::PASSWORD): \Illuminate\Testing\TestResponse
    {
        return $this->post('/customer/auth/login', [
            'login_type' => 'manual-login',
            'user_identity' => $identity,
            'password' => $password,
        ]);
    }

    /** The app's sign-in, as the app sends it. */
    private function signInOnTheApp(string $identity, string $password = self::PASSWORD, string $type = 'email'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/login', [
            'email_or_phone' => $identity,
            'password' => $password,
            'type' => $type,
        ]);
    }

    // ---- the criterion ----------------------------------------------------------------------------------------------

    public function test_the_same_credentials_sign_the_same_row_in_on_the_website_and_through_the_app(): void
    {
        $this->signInOnTheWebsite(self::EMAIL);

        $this->assertTrue(auth('customer')->check(), 'the website did not sign the customer in, so there is nothing to compare');
        $websiteId = (int) auth('customer')->id();

        auth('customer')->logout();
        $this->flushSession();

        $this->signInOnTheApp(self::EMAIL)->assertOk();

        $appId = (int) DB::table('oauth_access_tokens')->orderByDesc('created_at')->value('user_id');

        $this->assertSame($this->customer->id, $websiteId, 'the website signed in a row that is not this customer');
        $this->assertSame($this->customer->id, $appId, 'the app minted its token for a row that is not this customer');
        $this->assertSame($websiteId, $appId, 'the two front doors signed in different rows for one set of credentials');
        $this->assertSame(1, DB::table('users')->count(), 'a second row exists, so the two ids could agree by there being only one path');
    }

    /** The phone is the other identity the same row carries, and it reaches the same row through both doors too. */
    public function test_the_phone_signs_the_same_row_in_on_both_surfaces(): void
    {
        $this->signInOnTheWebsite(self::PHONE);
        $websiteId = (int) auth('customer')->id();

        auth('customer')->logout();
        $this->flushSession();

        $this->signInOnTheApp(self::PHONE, type: 'phone')->assertOk();

        $this->assertSame($this->customer->id, $websiteId);
        $this->assertSame($this->customer->id, (int) DB::table('oauth_access_tokens')->orderByDesc('created_at')->value('user_id'));
    }

    // ---- and the wrong password gets in through neither --------------------------------------------------------------

    /** A test that only ever sends the right password cannot tell a login from a redirect, so both doors are shown a wrong one. */
    public function test_a_wrong_password_signs_nobody_in_on_either_surface(): void
    {
        $this->signInOnTheWebsite(self::EMAIL, password: 'not-the-password');

        $this->assertFalse(auth('customer')->check(), 'the website let a wrong password through');

        $this->signInOnTheApp(self::EMAIL, password: 'not-the-password')->assertForbidden();

        $this->assertSame(0, DB::table('oauth_access_tokens')->count(), 'the app minted a token for a wrong password');
    }

    /**
     * The defect this suite found while being written, pinned: with no `login_options` row saved, the website's sign-in used to answer 500.
     *
     * `loginSubmit()` read that row with `?? []` and handed the array to `json_decode()`, which on PHP 8 is an uncaught TypeError -- so an
     * installation where the admin has never saved the login settings refused nobody and signed nobody in, it broke. The else branch below
     * it already says what should happen when neither login option is on: redirect, sign nobody in. Until somebody chooses, a shop is entered with
     * a password (`LoginSetup::WAYS_UNTIL_SOMEBODY_CHOOSES`), so the right one signs in and a wrong one still signs nobody in.
     */
    public function test_a_sign_in_attempt_with_no_login_options_saved_answers_rather_than_breaking(): void
    {
        DB::table('login_setups')->delete();
        cache()->flush();

        $this->signInOnTheWebsite(self::EMAIL, password: 'not-the-password');
        $this->assertFalse(auth('customer')->check(), 'a shop that never chose its login options let a wrong password through');

        $this->signInOnTheWebsite(self::EMAIL)->assertRedirect();
        $this->assertSame($this->customer->id, auth('customer')->id());
    }

    public function test_a_shop_that_turned_every_login_option_off_signs_nobody_in(): void
    {
        DB::table('login_setups')->where('key', 'login_options')->update(['value' => json_encode(['manual_login' => 0, 'otp_login' => 0, 'social_login' => 0])]);
        cache()->flush();

        $this->signInOnTheWebsite(self::EMAIL)->assertRedirect();

        $this->assertFalse(auth('customer')->check(), 'with every login option off, neither branch may sign anyone in');
    }

    // ---- the structural half: why they can agree ---------------------------------------------------------------------

    /**
     * The three guards a customer is ever authenticated by resolve ONE provider.
     *
     * This is what makes the behaviour above hold for every path and not only the two driven here: the website's `customer`, the API's
     * default `web`, and the `api` guard that then reads the token. Point any one of them at another provider and the same credentials
     * would sign a different row in -- or the token minted against one table would be checked against another.
     */
    public function test_the_website_the_api_and_the_token_guard_all_read_one_provider(): void
    {
        $providers = array_map(
            static fn (string $guard): ?string => config("auth.guards.{$guard}.provider"),
            ['customer', config('auth.defaults.guard'), 'api'],
        );

        $this->assertSame(['users', 'users', 'users'], $providers);
        // `App\User`, not `App\Models\User`: this installation carries both classes over the one `users` table, and the guards read the
        // former. A test naming the wrong one would pass while the guards read something else.
        $this->assertSame(\App\User::class, config('auth.providers.users.model'));
        $this->assertSame('users', (new \App\User())->getTable());
        $this->assertSame('users', (new User())->getTable(), 'the two User classes must name one table, or one surface writes where the other does not read');
    }
}
