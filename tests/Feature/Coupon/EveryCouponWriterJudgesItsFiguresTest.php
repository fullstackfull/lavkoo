<?php

namespace Tests\Feature\Coupon;

use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Http\Middleware\ScopeMoneyToMarket;
use App\Models\Admin;
use App\Models\Coupon;
use App\Models\Seller;
use App\Services\Coupon\CouponFigures;
use App\Services\CouponService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Every screen that writes a coupon's discount asks the same two questions of it ({@see CouponFigures}), driven through the real route of
 * each of the six.
 *
 * Before this, the two rules lived in `CouponService::checkConditions` and the VENDOR panel's two writers were the only ones that asked
 * them. The admin panel kept an inline copy of the AMOUNT rule and no ceiling on a percentage at all, and the seller API's two writers
 * asked neither -- so `discount_type=percentage, discount=150` was written by four of the six screens, and
 * {@see \App\Services\Coupon\CouponDiscount::of} then hands the checkout `eligibleTotal * 1.5` capped only by the coupon's own maximum
 * discount, which on a cart of 200 is a discount of 300.
 *
 * `Coupon::MONEY_FIGURE_RULES` already bounds all six (`nullable|numeric|min:0`) and names no maximum, which is why a validator could not
 * be the answer: what the figure may hold depends on what `discount_type` says it IS.
 *
 * The seller app asks both questions on its own screen (`add_new_coupon_screen.dart`, the `> 100` and `> minimumPurchase` branches), so
 * the API behind it was the server half of a check only the client made -- and the app's ceiling is `> 100` where the panel's is `>= 100`,
 * so a coupon of exactly a hundred per cent passed the app's own form as well.
 *
 * Each surface is asked for the same two refusals and the same acceptance, and each is read where that surface answers: a redirect and an
 * unwritten row for the vendor panel, `status => 0` for the admin panel's JSON, a 403 for the API.
 */
class EveryCouponWriterJudgesItsFiguresTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const DECIDING_ADMIN = 9;

    /** The coupon the admin screens own, from the world this builds: added by the platform, borne by the platform. */
    private const PLATFORM_COUPON = 'PLATFORM';

    /** The coupon the vendor owns and its own panel may edit. */
    private const VENDORS_COUPON = 'MINE';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutTheShellMiddleware(also: [
            MaintenanceModeMiddleware::class, ModulePermissionMiddleware::class, ScopeMoneyToMarket::class,
        ]);
        $this->signInAsTheAdmin();
        $this->actingAs(Seller::findOrFail(self::VENDOR), 'seller');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /**
     * A percentage that is not a share: the figure no writer of the six may store, in both spellings of it.
     *
     * @return array<string, array{array<string, mixed>}>
     */
    public static function percentagesThatAreNotAShare(): array
    {
        return [
            'a percentage of exactly a hundred' => [['discount_type' => 'percentage', 'discount' => 100, 'min_purchase' => 10, 'max_discount' => 50]],
            'a percentage above a hundred' => [['discount_type' => 'percentage', 'discount' => 150, 'min_purchase' => 10, 'max_discount' => 50]],
        ];
    }

    /**
     * An amount above the minimum purchase: the figure the four PANEL writers refuse, and the seller API deliberately does not.
     *
     * @return array<string, mixed>
     */
    private static function anAmountAboveTheMinimum(): array
    {
        return ['discount_type' => 'amount', 'discount' => 101, 'min_purchase' => 100, 'max_discount' => 101];
    }

    /**
     * @param array<string, mixed> $figures
     */
    #[DataProvider('percentagesThatAreNotAShare')]
    public function test_no_screen_of_the_six_writes_a_new_coupon_with_a_percentage_that_is_not_a_share(array $figures): void
    {
        $before = DB::table('coupons')->count();
        $key = CouponFigures::PERCENTAGE_NOT_UNDER_A_HUNDRED;

        $this->assertRefusedByThePanel($this->vendorAdds($figures));
        $this->assertRefusedByTheAdminScreen($this->adminAdds($figures), $key);
        $this->assertRefusedByTheApi($this->appStores($figures), $key);

        $this->assertSame($before, DB::table('coupons')->count(), 'a refused coupon was written all the same');
    }

    /**
     * @param array<string, mixed> $figures
     */
    #[DataProvider('percentagesThatAreNotAShare')]
    public function test_no_screen_of_the_six_edits_a_coupon_into_a_percentage_that_is_not_a_share(array $figures): void
    {
        $vendors = $this->figuresOf(self::VENDORS_COUPON);
        $platforms = $this->figuresOf(self::PLATFORM_COUPON);
        $key = CouponFigures::PERCENTAGE_NOT_UNDER_A_HUNDRED;

        $this->assertRefusedByThePanel($this->vendorEdits(self::VENDORS_COUPON, $figures));
        $this->assertRefusedByTheAdminScreen($this->adminEdits(self::PLATFORM_COUPON, $figures), $key);
        $this->assertRefusedByTheApi($this->appEdits(self::VENDORS_COUPON, $figures), $key);

        $this->assertSame($vendors, $this->figuresOf(self::VENDORS_COUPON), 'the vendor coupon was edited by a refused request');
        $this->assertSame($platforms, $this->figuresOf(self::PLATFORM_COUPON), 'the platform coupon was edited by a refused request');
    }

    /** The amount rule each panel screen already applied, pinned on all four so that collapsing them into one judge changed neither. */
    public function test_no_panel_screen_writes_an_amount_above_the_minimum_purchase(): void
    {
        $figures = self::anAmountAboveTheMinimum();
        $key = CouponFigures::DISCOUNT_ABOVE_THE_MINIMUM;
        $before = DB::table('coupons')->count();
        $platforms = $this->figuresOf(self::PLATFORM_COUPON);

        $this->assertRefusedByThePanel($this->vendorAdds($figures));
        $this->assertRefusedByThePanel($this->vendorEdits(self::VENDORS_COUPON, $figures));
        $this->assertRefusedByTheAdminScreen($this->adminAdds($figures), $key);
        $this->assertRefusedByTheAdminScreen($this->adminEdits(self::PLATFORM_COUPON, $figures), $key);

        $this->assertSame($before, DB::table('coupons')->count(), 'a refused coupon was written all the same');
        $this->assertSame($platforms, $this->figuresOf(self::PLATFORM_COUPON), 'the platform coupon was edited by a refused request');
    }

    /**
     * And the seller API still takes that same coupon, which is the divergence round 15 pinned rather than closed.
     *
     * Its cost is a coupon nobody can spend, not money: `OrderManager::getTotalCouponAmount` refuses an amount coupon larger than the lines
     * it applies to on every cart. Which surface is right is the owner's question, so this asserts the state as it is -- the companion of
     * `SellerCouponIsStoredAtFaceValueTest::test_the_app_takes_a_flat_discount_above_the_minimum_purchase_that_the_panel_refuses`, here so
     * that the judge this round introduced cannot be read as having taken that question.
     */
    public function test_the_seller_api_still_takes_an_amount_above_the_minimum_purchase(): void
    {
        $this->appStores(self::anAmountAboveTheMinimum(), code: 'APPUPSIDEDOWN')->assertOk();

        $this->assertSame(
            101.0,
            (float) DB::table('coupons')->where('code', 'APPUPSIDEDOWN')->value('discount'),
            'the seller API refused a figure its own round-15 pin says it stores, so that pinned question has been taken by this change',
        );
    }

    /** The figures either rule allows: a percentage under a hundred, and an amount no larger than the minimum purchase. */
    public function test_the_figures_each_rule_allows_are_still_written_by_every_screen(): void
    {
        $allowed = ['discount_type' => 'percentage', 'discount' => 99, 'min_purchase' => 10, 'max_discount' => 50];

        $this->vendorAdds($allowed, code: 'VENDORNEW')->assertRedirect();
        $this->adminAdds($allowed, code: 'ADMINNEW')->assertOk()->assertJsonPath('status', 1);
        $this->appStores($allowed, code: 'APPNEW')->assertOk();

        foreach (['VENDORNEW', 'ADMINNEW', 'APPNEW'] as $code) {
            $this->assertSame(1, DB::table('coupons')->where('code', $code)->count(), "{$code} was refused");
        }

        $atTheMinimum = ['discount_type' => 'amount', 'discount' => 100, 'min_purchase' => 100, 'max_discount' => 100];

        $this->appStores($atTheMinimum, code: 'ATTHEMINIMUM')->assertOk();
        $this->assertSame(1, DB::table('coupons')->where('code', 'ATTHEMINIMUM')->count(), 'an amount equal to the minimum purchase was refused');
    }

    /**
     * A free-delivery coupon names no discount, and none of the six asked anything of its figures before or asks anything now.
     *
     * The seller app sends `discount: 0` for every type but `discount_on_purchase`, and the panels' forms post no `discount_type` at all,
     * so this is the input that would show a judge reading more than the rules it was given.
     */
    public function test_a_free_delivery_coupon_is_judged_by_neither_rule(): void
    {
        $this->assertNull(CouponFigures::refusalFor(discountType: null, discount: null, minimumPurchase: 500));
        $this->assertNull(CouponFigures::refusalFor(discountType: 'percentage', discount: 0, minimumPurchase: 500));
        $this->assertNull(CouponFigures::refusalFor(discountType: 'amount', discount: 0, minimumPurchase: 500));

        $delivery = ['coupon_type' => 'free_delivery', 'discount_type' => 'percentage', 'discount' => 0, 'min_purchase' => 500, 'max_discount' => 0];

        $this->appStores($delivery, code: 'FREEDELIVERY')->assertOk();
        $this->assertSame(1, DB::table('coupons')->where('code', 'FREEDELIVERY')->count(), 'a free-delivery coupon was refused by a discount rule');
        $this->assertSame(
            'free_delivery',
            DB::table('coupons')->where('code', 'FREEDELIVERY')->value('coupon_type'),
            'the row this case is named for is not of the type it names: the form builder discarded the override again',
        );
    }

    /**
     * Pressing Update on a paused coupon does not publish it, on any of the three screens that edit one.
     *
     * `CouponService::getUpdateData` carried `'status' => 1`, and unlike the identical key in `getAddData` -- which `create()` drops,
     * since `status` is not in `Coupon::$fillable` -- that one LANDED: `CouponRepository::update()` is a query-builder update, which
     * `$fillable` does not filter. Neither edit form carries a status field. So the admin screen republished a paused coupon silently,
     * its vendor twin did not (`getCouponData` has no status key), and the seller API's update did not either (it names the columns it
     * sets). One screen of three, and nothing pinned any of them.
     *
     * The vendor panel answers a refusal and a success with the same redirect, so the edit is read as having happened from the row.
     */
    public function test_no_edit_screen_publishes_a_coupon_that_was_paused(): void
    {
        $allowed = ['discount_type' => 'percentage', 'discount' => 99, 'min_purchase' => 10, 'max_discount' => 50];
        $this->pause(self::PLATFORM_COUPON);
        $this->pause(self::VENDORS_COUPON);

        $this->adminEdits(self::PLATFORM_COUPON, $allowed)->assertOk()->assertJsonPath('status', 1);
        $this->assertSame(0, $this->statusOf(self::PLATFORM_COUPON), 'the admin screen published a coupon the shop had paused');

        $this->vendorEdits(self::VENDORS_COUPON, $allowed)->assertRedirect();
        $this->assertSame(0, $this->statusOf(self::VENDORS_COUPON), 'the vendor panel published a coupon the shop had paused');
        $this->assertSame(
            99.0,
            (float) $this->figuresOf(self::VENDORS_COUPON)['discount'],
            'the vendor edit did not happen, so the status it left alone proves nothing',
        );

        $this->appEdits(self::VENDORS_COUPON, $allowed)->assertOk();
        $this->assertSame(0, $this->statusOf(self::VENDORS_COUPON), 'the seller app published a coupon the shop had paused');
    }

    /**
     * No form of a new coupon asks whether it is on, and it is: every screen lists it so. Two of the three writers left that to the default of the column, and
     * no migration here says what that is, so where it has none the coupon was saved neither on nor off and no customer was offered it.
     */
    public function test_a_new_coupon_is_on_whatever_the_column_says_of_itself(): void
    {
        Schema::table('coupons', static fn (Blueprint $table) => $table->dropColumn('status'));
        Schema::table('coupons', static fn (Blueprint $table) => $table->integer('status')->nullable());
        $figures = ['discount_type' => 'percentage', 'discount' => 20, 'min_purchase' => 10, 'max_discount' => 50];

        $this->vendorAdds($figures, code: 'VENDORNEW')->assertRedirect();
        $this->adminAdds($figures, code: 'ADMINNEW')->assertOk()->assertJsonPath('status', 1);
        $this->appStores($figures, code: 'APPNEW')->assertOk();

        $status = DB::table('coupons')->whereIn('code', ['VENDORNEW', 'ADMINNEW', 'APPNEW'])->pluck('status', 'code')->all();
        $this->assertEquals(['VENDORNEW' => 1, 'ADMINNEW' => 1, 'APPNEW' => 1], $status);
    }

    /**
     * A coupon of a type whose form asks for no customer stores 0, and only the platform makes one.
     *
     * `customer_id` is `required_if:coupon_type,discount_on_purchase,free_delivery`, so a `first_order` coupon posts none. The column is
     * cast to `integer` and its migration comment reads `0 = all customer`. No form of a shop offers this type, and a hand-made request for
     * one was accepted and stored a discount of 0, or kept the figure of the type before it: the four ways a shop has now refuse it (i:282).
     *
     * An absent field and an explicitly null one are the same value here (`$request['customer_id']` is null for both, and
     * ConvertEmptyStringsToNull makes an empty box null as well), so the forms below post it as null rather than omitting it, which the
     * builder's defaults would otherwise fill in.
     *
     * What existing NULL rows MEAN, and whether the three list reads should widen to accept them, is the owner's open question and is not
     * touched: both pins of that reading insert NULL through the fixture rather than through a writer, so they are unaffected by this.
     */
    public function test_a_first_order_coupon_names_no_customer_and_is_the_platforms_alone_to_make(): void
    {
        $firstOrder = [
            'coupon_type' => 'first_order', 'customer_id' => null,
            'discount_type' => 'amount', 'discount' => 10, 'min_purchase' => 100, 'max_discount' => 10,
        ];

        $this->adminAdds($firstOrder, code: 'ADMINFIRST')->assertOk()->assertJsonPath('status', 1);
        $this->assertSame(0, $this->customerOf('ADMINFIRST'), "a first-order coupon's customer is the platform's 0");

        $before = DB::table('coupons')->get()->toArray();
        $this->vendorAdds($firstOrder, code: 'VENDORFIRST')->assertSessionHasErrors('coupon_type');
        $this->vendorEdits(self::VENDORS_COUPON, $firstOrder)->assertSessionHasErrors('coupon_type');
        $this->appStores($firstOrder, code: 'APPFIRST')->assertStatus(403);
        $this->appEdits(self::VENDORS_COUPON, $firstOrder)->assertStatus(422);
        $this->assertEquals($before, DB::table('coupons')->get()->toArray(), 'a shop made or changed a coupon of a type its forms do not offer');
    }

    /**
     * The add path cannot write a status, and that is why removing its `'status' => 1` changed nothing.
     *
     * `CouponRepository::add()` goes through `create()`, which filters by `Coupon::$fillable`; `status` is not in it, so the key was
     * dropped before it reached the table. There is no behavioural case for that removal -- a fixture's own column default hides it, and
     * no migration in this repository creates `coupons` -- so what is pinned instead is the pair of facts the removal rests on. Either
     * putting the key back or adding `status` to `$fillable` reddens this.
     */
    public function test_the_add_path_can_write_no_status_at_all(): void
    {
        $this->assertNotContains(
            'status',
            (new Coupon())->getFillable(),
            'status is mass-assignable now, so an array key named status WOULD reach the table and the add path must say what it means',
        );
        $this->assertArrayNotHasKey(
            'status',
            (new CouponService())->getAddData(request: new Request($this->adminsForm(
                ['discount_type' => 'percentage', 'discount' => 99, 'min_purchase' => 10, 'max_discount' => 50],
                'FILLABLEPIN',
            ))),
            'the add path names a status again, which create() drops, so the screen and the table disagree in silence',
        );
    }

    private function pause(string $code): void
    {
        DB::table('coupons')->where('code', $code)->update(['status' => 0]);
    }

    private function statusOf(string $code): int
    {
        return (int) DB::table('coupons')->where('code', $code)->value('status');
    }

    /** The stored customer as the column holds it, so that NULL and 0 are told apart rather than both read as zero. */
    private function customerOf(string $code): ?int
    {
        $stored = DB::table('coupons')->where('code', $code)->value('customer_id');

        return $stored === null ? null : (int) $stored;
    }

    private function assertRefusedByThePanel(TestResponse $response): void
    {
        $response->assertRedirect();
    }

    private function assertRefusedByTheAdminScreen(TestResponse $response, string $key): void
    {
        $response->assertOk()->assertExactJson(['status' => 0, 'message' => translate($key)]);
    }

    private function assertRefusedByTheApi(TestResponse $response, string $key): void
    {
        $response->assertStatus(403)->assertExactJson(['message' => translate($key)]);
    }

    /** @param array<string, mixed> $figures */
    private function vendorAdds(array $figures, string $code = 'VENDORSNEW'): TestResponse
    {
        return $this->from(route('vendor.coupon.index'))->post(route('vendor.coupon.add'), $this->vendorsForm($figures, $code));
    }

    /** @param array<string, mixed> $figures */
    private function vendorEdits(string $code, array $figures): TestResponse
    {
        return $this->from(route('vendor.coupon.index'))
            ->post(route('vendor.coupon.update', ['id' => $this->couponId($code)]), $this->vendorsForm($figures, $code));
    }

    /** @param array<string, mixed> $figures */
    private function adminAdds(array $figures, string $code = 'ADMINSNEW'): TestResponse
    {
        return $this->postJson('/admin/coupon/add', $this->adminsForm($figures, $code));
    }

    /** @param array<string, mixed> $figures */
    private function adminEdits(string $code, array $figures): TestResponse
    {
        return $this->postJson('/admin/coupon/update/' . $this->couponId($code), $this->adminsForm($figures, $code));
    }

    /** @param array<string, mixed> $figures */
    private function appStores(array $figures, string $code = 'APPSNEW'): TestResponse
    {
        return $this->asTheVendorsApp()->postJson('/api/v3/seller/coupon/store', $this->appsForm($figures, $code));
    }

    /** @param array<string, mixed> $figures */
    private function appEdits(string $code, array $figures): TestResponse
    {
        return $this->asTheVendorsApp()->putJson('/api/v3/seller/coupon/update/' . $this->couponId($code), $this->appsForm($figures, $code));
    }

    private function asTheVendorsApp(): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . self::VENDOR_TOKEN);
    }

    /**
     * @param array<string, mixed> $figures
     * @return array<string, mixed>
     */
    private function vendorsForm(array $figures, string $code): array
    {
        // `$figures` FIRST: PHP's `+` keeps the left operand's value for a key both hold, so with the defaults on the left a caller's
        // override was discarded. That is how `test_a_free_delivery_coupon_is_judged_by_neither_rule` stored a `discount_on_purchase`
        // coupon -- measured, round 23 -- and how the difference between the types stayed invisible to this class.
        return $figures + [
            'coupon_type' => 'discount_on_purchase', 'customer_id' => 0, 'limit' => 5, 'code' => $code, 'title' => 'A coupon',
            'start_date' => now()->toDateString(), 'expire_date' => now()->addDays(30)->toDateString(),
        ];
    }

    /**
     * @param array<string, mixed> $figures
     * @return array<string, mixed>
     */
    private function adminsForm(array $figures, string $code): array
    {
        return $this->vendorsForm($figures, $code) + ['coupon_bearer' => 'inhouse', 'seller_id' => 'inhouse'];
    }

    /**
     * @param array<string, mixed> $figures
     * @return array<string, mixed>
     */
    private function appsForm(array $figures, string $code): array
    {
        return $this->vendorsForm($figures, $code);
    }

    /** @return array<string, string> the three figures as the table holds them */
    private function figuresOf(string $code): array
    {
        $row = DB::table('coupons')->where('code', $code)->first(['discount_type', 'discount', 'min_purchase', 'max_discount']);

        return array_map(static fn (mixed $value): string => (string) $value, (array) $row);
    }

    private function signInAsTheAdmin(): void
    {
        if (!Schema::hasTable('admins')) {
            Schema::create('admins', static function ($table): void {
                $table->id();
                $table->string('name')->nullable();
                $table->string('email')->nullable();
                $table->timestamps();
            });
        }

        DB::table('admins')->updateOrInsert(['id' => self::DECIDING_ADMIN], ['name' => 'The promotions desk', 'email' => 'promos@example.test']);

        $this->actingAs(Admin::query()->findOrFail(self::DECIDING_ADMIN), 'admin');
    }
}
