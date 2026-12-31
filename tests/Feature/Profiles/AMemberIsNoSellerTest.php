<?php

namespace Tests\Feature\Profiles;

use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\Seller;
use App\Services\Identity\SignInOfAnApp;
use App\Services\Marketplace\SellerPermissionService;
use App\Services\Vendor\ShopsByTheirDoor;
use App\Services\VendorService;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as Address;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\PublicAnswers\WholeShop;

/** A member holds a row among the sellers and nothing of a seller: no page of the panel, no address of the seller APIs and no money opens to them. */
class AMemberIsNoSellerTest extends ProfilesOfTheWholeShopTestCase
{
    private const PASSWORD = 'Quiet-Scents-1!';

    private const TOKEN = 'the-token-a-member-would-hold-if-an-app-had-given-them-one-0123456789';

    /** What stands at the door of a seller, one of which every address of a seller carries. */
    private const DOORS = ['seller', 'seller_api_auth', 'legacy_seller_approved'];

    /** What opens before anybody signed in, for everybody alike: the ways in, the names of the brands, and the sheet of labels, which its signed link opens. */
    private const BEFORE_THE_DOOR = '#^(vendor/(staff-)?auth/|api/v[23]/seller/(auth|registration)|api/v2/seller/brands$|api/v3/seller/products/barcode/sheet$)#';

    private Seller $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = Seller::query()->create([
            'f_name' => 'Noor', 'l_name' => 'S', 'phone' => '+966500000099', 'email' => 'noor@example.com', 'password' => bcrypt(self::PASSWORD), 'status' => Seller::MEMBER,
        ]);
        $this->member->forceFill(['auth_token' => SignInOfAnApp::digestOf(self::TOKEN)])->save();
        $this->withoutMiddleware([VerifyCsrfToken::class, ThrottleRequests::class]);
    }

    public function test_no_address_of_a_seller_opens_to_a_member_by_session_or_by_token(): void
    {
        $addresses = collect(Route::getRoutes())->filter(static fn (Address $route): bool => array_intersect(self::DOORS, array_filter($route->gatherMiddleware(), is_string(...))) !== []
            || (preg_match('#^(vendor|api/v[23]/seller)/#', $route->uri()) === 1 && preg_match(self::BEFORE_THE_DOOR, $route->uri()) !== 1));
        $this->assertGreaterThan(400, $addresses->count());

        $money = DB::table('seller_wallets')->get()->toJson() . DB::table('withdraw_requests')->get()->toJson();
        $opened = [];
        foreach ($addresses as $route) {
            $method = $route->methods()[0];
            $this->app->forgetScopedInstances();
            Auth::forgetGuards();
            $answer = $this->actingAs($this->member, 'member')->withHeader('Authorization', 'Bearer ' . self::TOKEN)
                ->call($method, '/' . preg_replace('/\{[^}]+\}/', '1', $route->uri()), ['id' => 1, 'order_id' => 1, 'delivery_man_id' => 1, 'quantity' => 1], server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN]);
            $isRefused = in_array($answer->status(), [401, 403], true) || $answer->isRedirect(route('vendor.auth.login'));
            if (!$isRefused || Auth::guard('seller')->check()) {
                $opened[] = "$method {$route->uri()} {$answer->status()}";
            }
        }

        $this->assertSame([], $opened);
        $this->assertSame($money, DB::table('seller_wallets')->get()->toJson() . DB::table('withdraw_requests')->get()->toJson());
        $this->assertDatabaseMissing('seller_wallets', ['seller_id' => $this->member->id]);
    }

    public function test_the_doors_of_the_sellers_refuse_the_right_password_of_a_member(): void
    {
        $this->post(route('vendor.auth.login'), ['email' => 'noor@example.com', 'password' => self::PASSWORD]);
        $this->assertGuest('seller');
        $this->assertGuest('member');
        $this->assertFalse(app(VendorService::class)->isLoginSuccessful('noor@example.com', self::PASSWORD, true));

        foreach (['api/v2/seller/auth/login', 'api/v3/seller/auth/login'] as $door) {
            $this->postJson($door, ['email' => 'noor@example.com', 'password' => self::PASSWORD])->assertUnauthorized();
        }
        $this->assertNull(app(SellerPermissionService::class)->principalFor(self::TOKEN));
    }

    public function test_nobody_makes_a_seller_of_a_member_by_a_press(): void
    {
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
        foreach (['approved', 'pending', 'suspended'] as $status) {
            $this->post(route('admin.vendors.updateStatus'), ['id' => $this->member->id, 'status' => $status]);
            $this->assertSame(Seller::MEMBER, $this->member->fresh()->status);
        }

        $this->expectException(\LogicException::class);
        $this->member->update(['status' => 'approved']);
    }

    public function test_a_member_stands_in_no_list_and_no_count_of_the_vendors(): void
    {
        $vendors = app(VendorRepositoryInterface::class);
        $isThere = fn (iterable $list): bool => collect($list)->contains('id', $this->member->id);

        $this->assertFalse($isThere($vendors->getListWhere(dataLimit: 'all')));
        $this->assertFalse($isThere($vendors->getByStatusExcept(status: 'pending')));
        $this->assertSame(Seller::query()->count() - 1, ShopsByTheirDoor::count()['all']);
        $this->assertSame(Seller::query()->count() - 1, $vendors->getCountForDashboard(null, null));
    }

    public function test_a_seller_signs_in_and_works_as_before(): void
    {
        $seller = Seller::query()->findOrFail(WholeShop::SHOP_ID);
        $seller->update(['password' => bcrypt(self::PASSWORD), 'email' => 'seller@example.com']);

        $this->post(route('vendor.auth.login'), ['email' => 'seller@example.com', 'password' => self::PASSWORD])->assertRedirect(route('vendor.dashboard.index'));
        $this->assertAuthenticatedAs($seller->fresh(), 'seller');
        $this->assertGuest('member');
        $this->get(route('vendor.coupon.index'))->assertOk();
        $this->postJson('api/v3/seller/auth/login', ['email' => 'seller@example.com', 'password' => self::PASSWORD])->assertOk()->assertJsonStructure(['token']);

        $seller->update(['status' => 'suspended']);
        $seller->update(['status' => 'approved']);
        $this->assertSame('approved', $seller->fresh()->status);
    }
}
