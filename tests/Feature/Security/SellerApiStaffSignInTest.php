<?php

namespace Tests\Feature\Security;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * A staff member signs in to the seller app with their own credentials, and an owner's address is never shadowed by a staff row (K-08).
 *
 * `LoginController::staffToken` has been on main throughout this plan and the tracker said of this criterion "no staff login test found".
 * It is the route that decides WHO a seller-app session belongs to, and three of its rules are the kind that break quietly:
 *
 *   * the staff lookup runs only when NO seller row holds that address, which is what keeps an owner from being signed in as somebody's
 *     employee. Reverse the two lookups and an owner who also works in another shop loses their own shop, with no error anywhere;
 *   * a staff address is unique per shop and not per platform, so the same address may belong to two employers. Taking the first row
 *     locked one of them out and, if both used the same password, minted a token on the WRONG shop's row -- the controller's own comment
 *     records that defect, and nothing tested the fix;
 *   * a staff account is only ever a way into someone else's shop, so an inactive member and a member of a shop that is not approved are
 *     refused. A staff token that outlives its employer's standing is a way into a shop the platform has stopped.
 *
 * Every sign-in here is a real POST to `/api/v3/seller/auth/login` and every token is then spent on a real route -- the who-am-I of the
 * seller API, which answers `principal_type`, the shop and the permissions -- so what a token IS, and not only that one was issued, is
 * what the assertions read. Nothing is assembled by hand.
 */
class SellerApiStaffSignInTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const LOGIN = '/api/v3/seller/auth/login';

    private const ME = 'seller-center/security/me';

    private const OWNER_PASSWORD = 'owner-password-that-is-long-enough';

    private const STAFF_PASSWORD = 'staff-password-that-is-long-enough';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        // The sign-in counts the shop's own products to fill a setup guide, and the seller-market world's `products` has the one column
        // its own tests need. On SQLite a read of a missing column is not an error -- the grammar double-quotes the identifier and SQLite
        // reads an unresolvable one as a STRING LITERAL, so the count silently answered zero; on MariaDB it is a 1054 and the route 500s.
        // Found exactly that way here, which is why this runs on both.
        $this->giveProductsTheirStockColumns(withTheMarketColumn: false);
        $this->giveTheWorldWhatASignInNeeds();

        DB::table('sellers')->where('id', self::SELLER)->update([
            'email' => 'owner-of-the-first-shop@example.test',
            'password' => Hash::make(self::OWNER_PASSWORD),
        ]);
        DB::table('sellers')->where('id', self::OTHER_SELLER)->update([
            'email' => 'owner-of-the-second-shop@example.test',
            'password' => Hash::make(self::OWNER_PASSWORD),
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('seller_wallets');
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    /**
     * What the sign-in route reads and writes beyond the token, which the seller-market world does not build because nothing else in it
     * signs in: the credentials themselves, and the wallet row it opens for an owner who has none. Inferred from the route, like the
     * rest of that world's schema.
     *
     * `setup_guide_app`, which the route also fills, used to be added here as a `longText` -- a guess, made when the shared world
     * declared five columns of `shops` and this was the only place that needed a sixth. It is now declared by `BuildsSellerMarketWorld`
     * as the `json` that 2025_05_19_125200 actually creates, so adding it again here is a duplicate column and the guess was wrong.
     */
    private function giveTheWorldWhatASignInNeeds(): void
    {
        Schema::table('sellers', function (Blueprint $table): void {
            $table->string('email')->nullable();
            $table->string('password')->nullable();
        });

        Schema::create('seller_wallets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_given', 40, 20)->default(0);
            $table->decimal('total_earning', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('delivery_charge_earned', 40, 20)->default(0);
            $table->decimal('collected_cash', 40, 20)->default(0);
            $table->timestamps();
        });
    }

    /** @param array<string, mixed> $overrides columns of seller_staff */
    private function employ(int $sellerId, string $email, string $password = self::STAFF_PASSWORD, array $overrides = []): int
    {
        $role = $this->insertRole(sellerId: $sellerId, name: 'Order clerk', permissions: ['orders.view']);
        $id = $this->insertStaff(sellerId: $sellerId, roleId: $role, token: 'unused-' . substr(sha1($email . $sellerId), 0, 20) . '-token-longer-than-thirty');

        // The token is cleared as the row is employed, so that "no token was written" can be read as the absence of one. `insertStaff`
        // gives every row a token because the tests that use it sign in WITH one; these tests are about the route that mints it.
        DB::table('seller_staff')->where('id', $id)->update(array_merge([
            'email' => $email,
            'password' => Hash::make($password),
            'auth_token' => null,
        ], $overrides));

        return $id;
    }

    /** @param array<string, mixed> $credentials */
    private function signIn(array $credentials): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Accept' => 'application/json'])->postJson(self::LOGIN, $credentials);
    }

    public function test_a_staff_member_signs_in_with_their_own_credentials_and_the_token_is_theirs_and_not_the_owners(): void
    {
        $staffId = $this->employ(sellerId: self::SELLER, email: 'clerk@example.test');

        $answer = $this->signIn(['email' => 'clerk@example.test', 'password' => self::STAFF_PASSWORD]);

        $answer->assertOk();
        $token = $answer->json('token');
        $this->assertIsString($token, 'a staff member who signs in is given a token');
        $this->assertSame(50, strlen($token));

        $stored = DB::table('seller_staff')->where('id', $staffId)->first();
        $this->assertSame($token, $stored->auth_token, 'the token is written on the staff row, and on no other');
        $this->assertNotNull($stored->last_login_at, 'the sign-in is recorded on the row that signed in');
        $this->assertNotSame($token, DB::table('sellers')->where('id', self::SELLER)->value('auth_token'), 'it is not the owner token');

        $me = $this->sellerApi('GET', self::ME, token: $token);
        $me->assertOk();
        $this->assertSame('staff', $me->json('principal_type'), 'the token resolves to the employee and not to the shop');
        $this->assertSame(self::SELLER, $me->json('seller_id'), 'inside their employer\'s shop');
        $this->assertSame($staffId, $me->json('staff_id'));
        $this->assertSame(['orders.view'], $me->json('permissions'), 'holding what their role lists and nothing more');
    }

    public function test_an_owners_own_address_is_never_shadowed_by_a_staff_row_that_carries_it(): void
    {
        // The same address on both: the owner of the first shop, and an employee of the second. The controller looks for a seller first
        // for exactly this case, and the lookup order is the whole of the rule.
        $this->employ(sellerId: self::OTHER_SELLER, email: 'owner-of-the-first-shop@example.test');

        $answer = $this->signIn([
            'email' => 'owner-of-the-first-shop@example.test',
            'password' => self::OWNER_PASSWORD,
        ]);

        $answer->assertOk();
        $token = $answer->json('token');

        $this->assertSame(
            $token,
            DB::table('sellers')->where('id', self::SELLER)->value('auth_token'),
            'the owner signed in as themselves',
        );
        $this->assertNull(
            DB::table('seller_staff')->where('email', 'owner-of-the-first-shop@example.test')->value('last_login_at'),
            'and the staff row that carries their address was not signed in at all',
        );

        $me = $this->sellerApi('GET', self::ME, token: $token);
        $me->assertOk();
        $this->assertSame('owner', $me->json('principal_type'));
        $this->assertSame(self::SELLER, $me->json('seller_id'), 'their own shop, not the one they are employed by');
        $this->assertNull($me->json('staff_id'));
    }

    public function test_one_address_employed_by_two_shops_signs_in_at_the_shop_whose_password_it_gave(): void
    {
        $first = $this->employ(sellerId: self::SELLER, email: 'shared@example.test', password: 'the-first-shops-password');
        $second = $this->employ(sellerId: self::OTHER_SELLER, email: 'shared@example.test', password: 'the-second-shops-password');

        $answer = $this->signIn(['email' => 'shared@example.test', 'password' => 'the-second-shops-password']);

        $answer->assertOk();
        $token = $answer->json('token');

        $this->assertSame($token, DB::table('seller_staff')->where('id', $second)->value('auth_token'));
        $this->assertNull(DB::table('seller_staff')->where('id', $first)->value('auth_token'), 'the other employer\'s row was not touched');

        $me = $this->sellerApi('GET', self::ME, token: $token);
        $me->assertOk();
        $this->assertSame(self::OTHER_SELLER, $me->json('seller_id'), 'the session is in the shop whose password was given');
    }

    public function test_an_inactive_member_and_one_whose_employer_is_not_approved_are_refused_and_no_token_is_written(): void
    {
        $inactive = $this->employ(sellerId: self::SELLER, email: 'left@example.test', overrides: ['status' => 'inactive']);
        $this->signIn(['email' => 'left@example.test', 'password' => self::STAFF_PASSWORD])->assertStatus(401);
        $this->assertNull(DB::table('seller_staff')->where('id', $inactive)->value('auth_token'));

        $employed = $this->employ(sellerId: self::OTHER_SELLER, email: 'stopped-shop@example.test');
        DB::table('sellers')->where('id', self::OTHER_SELLER)->update(['status' => 'pending']);

        $this->signIn(['email' => 'stopped-shop@example.test', 'password' => self::STAFF_PASSWORD])->assertStatus(401);
        $this->assertNull(
            DB::table('seller_staff')->where('id', $employed)->value('auth_token'),
            'a staff account is a way into someone else\'s shop and cannot outlive that shop\'s standing',
        );
    }

    public function test_a_wrong_password_gives_no_token_to_either_kind_of_principal(): void
    {
        $staffId = $this->employ(sellerId: self::SELLER, email: 'clerk@example.test');

        $this->signIn(['email' => 'clerk@example.test', 'password' => 'not the password'])->assertStatus(401);
        $this->assertNull(DB::table('seller_staff')->where('id', $staffId)->value('auth_token'));

        $this->signIn(['email' => 'owner-of-the-first-shop@example.test', 'password' => 'not the password'])->assertStatus(401);
        $this->assertSame(
            self::SELLER_TOKEN,
            DB::table('sellers')->where('id', self::SELLER)->value('auth_token'),
            'a refused sign-in rewrites no token',
        );
    }
}
