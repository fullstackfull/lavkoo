<?php

namespace Tests\Feature\Security;

use App\Models\DeliveryMan;
use App\Models\Seller;
use App\Models\SellerStaff;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Platform\Policy;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The sign-in of a seller, of an employee and of a rider: nobody is signed out by the change, and what the row keeps opens nothing (SEC-09). */
final class TheSignInOfAnAppIsKeptAsADigestTest extends TestCase
{
    use OpensTheWholeShop;

    private const FROM_BEFORE = 'a-token-a-phone-has-held-since-before-the-change-of-this-shop';

    private int $staffId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware(ThrottleRequests::class);

        $role = DB::table('seller_roles')->insertGetId(['seller_id' => WholeShop::SHOP_ID, 'name' => 'Clerk', 'permissions' => json_encode(['orders.view']), 'created_at' => now(), 'updated_at' => now()]);
        $this->staffId = DB::table('seller_staff')->insertGetId(['seller_id' => WholeShop::SHOP_ID, 'seller_role_id' => $role, 'name' => 'Clerk', 'email' => 'clerk@example.test', 'password' => bcrypt('12345678'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('delivery_men')->where('id', WholeShop::RIDER_ID)->update(['is_active' => 1]);
        DB::table('sellers')->where('id', WholeShop::SHOP_ID)->update(['status' => 'approved', 'email' => 'owner@example.test', 'password' => bcrypt('12345678')]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{class-string, string}> */
    public static function people(): array
    {
        return [
            'a seller' => [Seller::class, '/api/v3/seller/seller-info'],
            'an employee of a shop' => [SellerStaff::class, '/api/v3/seller/messages/list/customer?limit=5&offset=1'],
            'a seller on an old app' => [Seller::class, '/api/v2/seller/seller-info'],
            'a rider' => [DeliveryMan::class, '/api/v2/delivery-man/info'],
        ];
    }

    #[DataProvider('people')]
    public function test_a_sign_in_from_before_goes_on_and_its_token_is_nowhere_from_then_on(string $who, string $address): void
    {
        $this->holds($who, [SignInOfAnApp::USED_AT => null]);

        $this->asks($address, self::FROM_BEFORE)->assertOk();
        $kept = $this->person($who)->auth_token;
        $this->assertStringNotContainsString(self::FROM_BEFORE, $kept);
        $this->asks($address, self::FROM_BEFORE)->assertOk();
        $this->asks($address, $kept)->assertUnauthorized();
    }

    #[DataProvider('people')]
    public function test_a_sign_in_nobody_used_for_the_days_of_the_owner_is_over_and_one_that_is_used_is_not(string $who, string $address): void
    {
        $days = app(Policy::class)->int(SignInOfAnApp::DAYS_UNUSED);
        $this->holds($who, [SignInOfAnApp::USED_AT => now()]);

        foreach ([$days - 1, $days - 1] as $quiet) {
            $this->travel($quiet)->days();
            $this->asks($address, self::FROM_BEFORE)->assertOk();
        }

        $this->travel($days + 1)->days();
        $this->asks($address, self::FROM_BEFORE)->assertUnauthorized();
    }

    public function test_the_app_is_given_a_token_that_works_and_the_row_does_not_keep_it(): void
    {
        foreach ([['owner@example.test', Seller::class], ['clerk@example.test', SellerStaff::class]] as [$email, $who]) {
            $token = $this->postJson('/api/v3/seller/auth/login', ['email' => $email, 'password' => '12345678'])->assertOk()->json('token');

            $this->assertSame(50, strlen($token));
            $this->assertSame(SignInOfAnApp::digestOf($token), $this->person($who)->auth_token);
            $this->asks(self::people()[$who === Seller::class ? 'a seller' : 'an employee of a shop'][1], $token)->assertOk();
        }
    }

    public function test_a_rider_who_never_signed_in_holds_no_sign_in(): void
    {
        DB::table('delivery_men')->update(['auth_token' => self::FROM_BEFORE]);
        $this->assertGreaterThan(1, DB::table('delivery_men')->count());

        (require database_path('migrations/2027_03_31_120000_keep_the_sign_ins_of_the_apps_as_digests.php'))->up();

        $this->assertSame([''], DB::table('delivery_men')->distinct()->pluck('auth_token')->all());
        $this->asks('/api/v2/delivery-man/info', self::FROM_BEFORE)->assertUnauthorized();

        $new = DeliveryMan::query()->create(['f_name' => 'New', 'l_name' => 'Rider', 'phone' => '0555000999', 'identity_number' => '1', 'identity_type' => 'id', 'identity_image' => '[]', 'password' => 'x', 'is_active' => 1]);
        $this->assertSame('', DB::table('delivery_men')->where('id', $new->id)->value('auth_token'));
    }

    public function test_the_tokens_that_are_there_become_digests_and_still_open(): void
    {
        foreach (array_column(self::people(), 0) as $who) {
            $this->holds($who, [SignInOfAnApp::USED_AT => null]);
        }

        $migration = require database_path('migrations/2027_03_31_120000_keep_the_sign_ins_of_the_apps_as_digests.php');
        $migration->up();
        $migration->up();

        foreach (self::people() as [$who, $address]) {
            $this->assertSame(SignInOfAnApp::digestOf(self::FROM_BEFORE), $this->person($who)->auth_token);
            $this->asks($address, self::FROM_BEFORE)->assertOk();
        }

        $migration->down();
        foreach (self::people() as [$who, $address]) {
            $this->assertFalse(Schema::hasColumn((new $who())->getTable(), SignInOfAnApp::USED_AT));
            $this->assertSame(SignInOfAnApp::digestOf(self::FROM_BEFORE), $this->person($who)->auth_token);
        }

        $migration->up();
        foreach (self::people() as [$who, $address]) {
            $this->asks($address, self::FROM_BEFORE)->assertOk();
        }
    }

    /** @param array<string, mixed> $values */
    private function holds(string $who, array $values): void
    {
        DB::table((new $who())->getTable())->where('id', $this->idOf($who))->update(['auth_token' => self::FROM_BEFORE] + $values);
    }

    private function person(string $who): object
    {
        return DB::table((new $who())->getTable())->find($this->idOf($who));
    }

    private function idOf(string $who): int
    {
        return [Seller::class => WholeShop::SHOP_ID, SellerStaff::class => $this->staffId, DeliveryMan::class => WholeShop::RIDER_ID][$who];
    }

    private function asks(string $address, string $token): TestResponse
    {
        return $this->getJson($address, ['Authorization' => "Bearer $token"]);
    }
}
