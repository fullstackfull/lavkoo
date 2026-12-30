<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Seller;
use App\Models\SellerStaff;
use App\Models\User;
use App\Services\CustomerPasswordResetService;
use App\Services\Identity\SignInOfAnApp;
use App\Services\VendorPasswordResetService;
use Closure;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/**
 * Whoever chooses a new password shuts out whoever knew the old one: the other browsers, the "remember me" of every browser and the apps. The browser or
 * the phone it was chosen on goes on (SEC-07). One case for each path that stores a password.
 */
final class ANewPasswordEndsTheOtherSessionsTest extends TestCase
{
    use OpensTheWholeShop;

    private const OLD = 'The-old-one-1';

    private const NEW = 'The-new-one-2!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);

        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update(['password' => bcrypt(self::OLD), 'is_active' => 1, 'remember_token' => 'remembered', 'email' => 'layla@example.test', 'phone' => '+966500000005', 'is_phone_verified' => 0]);
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['password' => bcrypt(self::OLD), 'status' => 'approved', 'remember_token' => 'remembered', 'email' => 'owner@example.test', 'auth_token' => SignInOfAnApp::digestOf('of-the-app')]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{Closure(self): void, bool}> the path, and whether the browser it is walked in is signed in */
    public static function pathsOfACustomer(): array
    {
        return [
            'the account page of the website' => [static fn (self $test) => $test->post('/user-account-update', self::customersForm())->assertSessionHasNoErrors()->assertRedirect(), true],
            'a reset by code or link' => [static fn () => app(CustomerPasswordResetService::class)->resetPassword(customer: User::query()->findOrFail(WholeShop::CUSTOMER_ID), password: self::NEW), false],
        ];
    }

    /** @param Closure(self): void $path */
    #[DataProvider('pathsOfACustomer')]
    public function test_a_new_password_of_a_customer_ends_what_was_open_under_the_old_one(Closure $path, bool $isSignedInHere): void
    {
        $this->tokenOfTheApp('of-another-phone');
        [$here, $elsewhere] = [$this->opensABrowser('customer', User::class, WholeShop::CUSTOMER_ID), $this->opensABrowser('customer', User::class, WholeShop::CUSTOMER_ID)];
        $this->inBrowser($elsewhere, fn (): TestResponse => $this->get('/user-account'))->assertOk();

        $here = $this->walks($path, in: $isSignedInHere ? $here : []);

        $this->assertTrue(Hash::check(self::NEW, DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->value('password')));
        $this->inBrowser($elsewhere, fn (): TestResponse => $this->get('/user-account'))->assertRedirect(route('customer.auth.login'));
        $this->assertNotSame('remembered', DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->value('remember_token'));
        $this->assertSame(0, DB::table('oauth_access_tokens')->where('id', 'of-another-phone')->count());
        if ($isSignedInHere) {
            $this->inBrowser($here, fn (): TestResponse => $this->get('/user-account'))->assertOk();
        }
    }

    public function test_the_phone_a_customer_chose_it_on_stays_signed_in_and_no_other_does(): void
    {
        $this->tokenOfTheApp('the-token-the-app-of-this-customer-holds');
        $this->tokenOfTheApp('of-another-phone');
        $elsewhere = $this->opensABrowser('customer', User::class, WholeShop::CUSTOMER_ID);
        $this->signIn();

        $this->putJson('/api/v1/customer/update-profile', self::customersForm(), ['Authorization' => 'Bearer of-this-customer'])->assertOk();

        $this->assertSame(['the-token-the-app-of-this-customer-holds'], DB::table('oauth_access_tokens')->whereIn('id', ['the-token-the-app-of-this-customer-holds', 'of-another-phone'])->pluck('id')->all());
        $this->inBrowser($elsewhere, fn (): TestResponse => $this->get('/user-account'))->assertRedirect(route('customer.auth.login'));
    }

    public function test_an_account_that_is_saved_without_a_new_password_ends_nothing(): void
    {
        $this->tokenOfTheApp('of-another-phone');
        [$here, $elsewhere] = [$this->opensABrowser('customer', User::class, WholeShop::CUSTOMER_ID), $this->opensABrowser('customer', User::class, WholeShop::CUSTOMER_ID)];

        $this->walks(static fn (self $test) => $test->post('/user-account-update', ['password' => null, 'confirm_password' => null, 'f_name' => 'Renamed'] + self::customersForm())->assertRedirect(), in: $here);

        $this->assertSame('Renamed', DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->value('f_name'));
        $this->inBrowser($elsewhere, fn (): TestResponse => $this->get('/user-account'))->assertOk();
        $this->assertSame(1, DB::table('oauth_access_tokens')->where('id', 'of-another-phone')->count());
    }

    /** @return array<string, array{Closure(self): void, bool}> */
    public static function pathsOfASeller(): array
    {
        $typed = ['password' => self::NEW, 'confirm_password' => self::NEW];

        return [
            'the profile of the panel' => [static fn (self $test) => $test->patch('/vendor/profile/update/' . WholeShop::SHOP_ID, $typed + ['current_password' => self::OLD])->assertOk(), true],
            'a reset by the link of the panel' => [static function (self $test) use ($typed): void {
                DB::table('password_resets')->insert(['identity' => 'owner@example.test', 'token' => 'the-link', 'user_type' => 'seller', 'created_at' => now()]);
                $test->post(route('vendor.auth.forgot-password.reset-password'), ['reset_token' => 'the-link'] + $typed)->assertRedirect();
            }, false],
            'a reset by the code of the app' => [static fn () => app(VendorPasswordResetService::class)->resetPassword(seller: Seller::query()->findOrFail(WholeShop::SHOP_ID), identity: 'owner@example.test', proof: 'p', password: self::NEW, endSessions: true), false],
        ];
    }

    /** @param Closure(self): void $path */
    #[DataProvider('pathsOfASeller')]
    public function test_a_new_password_of_a_seller_ends_what_was_open_under_the_old_one(Closure $path, bool $isSignedInHere): void
    {
        [$here, $elsewhere] = [$this->opensABrowser('seller', Seller::class, WholeShop::SHOP_ID), $this->opensABrowser('seller', Seller::class, WholeShop::SHOP_ID)];

        $here = $this->walks($path, in: $isSignedInHere ? $here : []);

        $row = DB::table('sellers')->find(WholeShop::SHOP_ID);
        $this->assertTrue(Hash::check(self::NEW, $row->password));
        $this->assertNotSame('remembered', $row->remember_token);
        $this->assertNotSame(SignInOfAnApp::digestOf('of-the-app'), $row->auth_token);
        $this->assertFalse($this->isLetInAs('seller', $elsewhere));
        if ($isSignedInHere) {
            $this->assertTrue($this->isLetInAs('seller', $here));
        }
    }

    public function test_a_new_password_in_the_app_of_a_seller_ends_the_browsers_and_hands_the_app_a_new_sign_in(): void
    {
        $elsewhere = $this->opensABrowser('seller', Seller::class, WholeShop::SHOP_ID);
        $token = str_repeat('of-the-app', 5);
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['auth_token' => SignInOfAnApp::digestOf($token)]);

        $new = $this->putJson('/api/v3/seller/seller-update', ['f_name' => 'A', 'l_name' => 'B', 'phone' => '0555555555', 'bank_name' => 'N', 'branch' => 'N', 'account_no' => '1', 'holder_name' => 'H', 'password' => self::NEW, 'current_password' => self::OLD], ['Authorization' => "Bearer $token"])->assertOk()->json('token');

        $this->assertFalse($this->isLetInAs('seller', $elsewhere));
        $this->getJson('/api/v3/seller/seller-info', ['Authorization' => "Bearer $token"])->assertUnauthorized();
        $this->getJson('/api/v3/seller/seller-info', ['Authorization' => "Bearer $new"])->assertOk();
    }

    public function test_a_new_password_of_an_employee_ends_their_browser_and_not_the_one_of_the_owner(): void
    {
        $role = DB::table('seller_roles')->insertGetId(['seller_id' => WholeShop::SHOP_ID, 'name' => 'Clerk', 'permissions' => json_encode(['orders.view'])]);
        $staff = SellerStaff::query()->create(['seller_id' => WholeShop::SHOP_ID, 'seller_role_id' => $role, 'name' => 'C', 'email' => 'clerk@example.test', 'password' => bcrypt(self::OLD), 'status' => SellerStaff::STATUS_ACTIVE]);
        $owner = $this->opensABrowser('seller', Seller::class, WholeShop::SHOP_ID);
        $clerk = $this->inBrowser([], function (): array {
            $this->post(route('vendor.staff-auth.login.submit'), ['email' => 'clerk@example.test', 'password' => self::OLD])->assertRedirect(route('vendor.dashboard.index'));

            return session()->all();
        });

        $this->inBrowser($clerk, fn (): TestResponse => $this->get(route('vendor.dashboard.index')))->assertOk();
        DB::table('seller_staff')->where('id', $staff->id)->update(['password' => bcrypt(self::NEW)]);

        $this->inBrowser($clerk, fn (): TestResponse => $this->get(route('vendor.dashboard.index')))->assertRedirect(route('vendor.staff-auth.login'));
        $this->assertTrue($this->isLetInAs('seller', $owner));
    }

    /** @return array<string, string> */
    private static function customersForm(): array
    {
        return ['f_name' => 'Layla', 'l_name' => 'A', 'phone' => '+966500000005', 'email' => 'layla@example.test', 'password' => self::NEW, 'confirm_password' => self::NEW, 'current_password' => self::OLD];
    }

    private function tokenOfTheApp(string $id): void
    {
        DB::table('oauth_access_tokens')->insert(['id' => $id, 'user_id' => WholeShop::CUSTOMER_ID, 'client_id' => 1, 'revoked' => 0, 'expires_at' => now()->addYear(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, mixed> what the session of a browser holds after somebody signed in there */
    private function opensABrowser(string $guard, string $who, int $id): array
    {
        return $this->inBrowser([], static function () use ($guard, $who, $id): array {
            Auth::guard($guard)->login($who::query()->findOrFail($id));

            return session()->all();
        });
    }

    /** @param array<string, mixed> $session */
    private function isLetInAs(string $guard, array $session): bool
    {
        return $this->inBrowser($session, static fn (): bool => Auth::guard($guard)->check());
    }

    /**
     * @param Closure(self): void $path
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    private function walks(Closure $path, array $in): array
    {
        return $this->inBrowser($in, function () use ($path): array {
            $path($this);

            return session()->all();
        });
    }

    /** @param array<string, mixed> $session */
    private function inBrowser(array $session, Closure $does): mixed
    {
        Auth::forgetGuards();
        $this->flushSession();
        $this->withSession($session);
        request()->setLaravelSession(app('session')->driver());

        return $does();
    }
}
