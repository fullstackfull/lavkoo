<?php

namespace Tests\Feature\Coupon;

use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\SellerMiddleware;
use App\Http\Middleware\SellerStaffAccessMiddleware;
use App\Models\Admin;
use App\Models\Seller;
use App\Services\CouponService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A coupon of a type that names NO customer is stored as the platform's own "anyone", 0, by every surface that writes one.
 *
 * THE DECISION THIS PINS is "Owner-register decision §3.19" in docs/gcc/DECISIONS.md, taken under the owner's delegation of list C on
 * 2026-12-20. `coupons.customer_id` is nullable and its own migration -- 2022_12_17_035723_few_field_add_to_coupons_table, line 20 --
 * carries the comment `0 = all customer`. So 0 is the platform's answer for everybody and NULL is a third state the two readers of the
 * column disagree about: the three customer lists use `whereIn('customer_id', [$customer_id, '0'])` and never match NULL, so they offer
 * such a coupon to NOBODY, while `OrderManager::getTotalCouponAmount()` asks `$coupon['customer_id'] != 0 && ... != $user['id']` and in PHP
 * `null != 0` is false, so the checkout treats it as EVERYBODY's and deducts. Invisible to all, spendable by all.
 *
 * Option (أ) was taken -- every write path stores 0 -- and option (ب), widening the three lists to read NULL as everybody, was refused: it
 * would write the looser reading into three further places and keep two meanings for one column. The test that would have had to move under
 * (ب) is {@see \Tests\Feature\Storefront\StorefrontCouponCustomerViewTest::test_no_list_offers_a_coupon_whose_customer_is_unset}, and it
 * stands untouched; the checkout's opposite reading is pinned by
 * {@see \Tests\Feature\Storefront\StorefrontCouponRedemptionTest} in the same way. Neither is this file's to restate.
 *
 * WHAT WAS ALREADY BUILT WHEN THE DECISION WAS TAKEN, and is pinned here so it cannot quietly go back: all four ADD paths already wrote 0.
 * The one path left was the seller API's own `update()`, which assigned `customer_id` inside its `discount_on_purchase` and `free_delivery`
 * branches only -- so an edit that CHANGED a coupon's type to `first_order` left the previous type's customer id in place, and the result
 * claimed to be everybody's first-order coupon while being scoped to one person. The two panels never had that hole:
 * `CouponService::getUpdateData()` builds its array with `+=`, which does not overwrite a key already set, and then ends with a direct
 * `customer_id = 0` for `first_order` -- so the apparent triple assignment in that method is correct and is not to be "tidied".
 *
 * THE EXISTING NULL ROWS ARE NOT TOUCHED BY ANY OF THIS. Nothing in this repository back-fills them; the decision writes that step out and
 * forbids running it, because it is a write to production data. The only way one changes under this commit is the last case below: a seller
 * edits the coupon, and the write path that used to leave the column alone now answers it.
 */
class AFirstOrderCouponIsEveryonesOnEverySurfaceTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /** The seeded customer of the coupon world, used as the customer a `discount_on_purchase` coupon is scoped to. */
    private const A_CUSTOMER = 1;

    /** The types whose own form asks for no customer, so nothing is posted for the column and each writer must answer it itself. */
    private const TYPES_THAT_NAME_NO_CUSTOMER = ['first_order'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutTheShellMiddleware(also: [MaintenanceModeMiddleware::class]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_seller_app_stores_a_first_order_coupon_as_everybodys(): void
    {
        $this->asTheVendor()
            ->postJson('/api/v3/seller/coupon/store', $this->fieldsOfAFirstOrderCoupon(code: 'APPFIRST'))
            ->assertOk();

        $this->assertSame(
            '0',
            (string) DB::table('coupons')->where('code', 'APPFIRST')->value('customer_id'),
            'the seller app wrote a first-order coupon whose customer is not 0, which is the state no list offers and the checkout gives '
            . 'to everybody',
        );
    }

    /**
     * THE ONE PATH THIS COMMIT CHANGES.
     *
     * The coupon starts as a `discount_on_purchase` scoped to one customer -- which is a legitimate coupon, written through this same
     * route -- and the seller then changes its type to `first_order`. Before this commit the route's two type branches were the only
     * writers of the column, neither of them covered the new type, and the customer id of the OLD type survived the edit.
     */
    public function test_changing_a_coupon_to_first_order_through_the_seller_app_does_not_leave_the_previous_customer_behind(): void
    {
        $couponId = $this->couponId('MINE');
        DB::table('coupons')->where('id', $couponId)->update(['customer_id' => self::A_CUSTOMER]);

        $this->editThroughTheApp($couponId, ['coupon_type' => 'first_order']);

        $this->assertSame(
            '0',
            (string) DB::table('coupons')->where('id', $couponId)->value('customer_id'),
            'the seller changed the type to first_order and customer ' . self::A_CUSTOMER . ' stayed on the row, so the coupon claims to '
            . 'be everybody\'s and is in fact one person\'s -- which is the asymmetry Owner-register decision §3.19 closes',
        );
    }

    /**
     * The teeth of the case above. Answering the column unconditionally would be wrong if it answered it with 0 for every type: a
     * `discount_on_purchase` or `free_delivery` coupon is the seller's to scope, and the customer they chose has to reach the row.
     */
    #[DataProvider('theTypesThatNameACustomer')]
    public function test_an_edit_of_a_type_that_names_a_customer_still_stores_the_customer_the_seller_chose(string $type): void
    {
        $couponId = $this->couponId('MINE');

        $this->editThroughTheApp($couponId, ['coupon_type' => $type, 'customer_id' => self::A_CUSTOMER]);

        $this->assertSame(
            (string) self::A_CUSTOMER,
            (string) DB::table('coupons')->where('id', $couponId)->value('customer_id'),
            'a ' . $type . ' coupon names its customer and the seller named ' . self::A_CUSTOMER . ', so writing 0 here would hand a '
            . 'private coupon to the whole market',
        );
    }

    /** @return array<string, array{string}> */
    public static function theTypesThatNameACustomer(): array
    {
        return ['discount_on_purchase' => ['discount_on_purchase'], 'free_delivery' => ['free_delivery']];
    }

    /** The vendor panel's own add, which offers no first-order option in its form -- so this is the hand-made POST the register names. */
    public function test_the_vendor_panel_stores_a_first_order_coupon_as_everybodys(): void
    {
        $this->actAsTheVendorInThePanel();
        $this->post(route('vendor.coupon.add'), $this->fieldsOfAFirstOrderCoupon(code: 'PANELFIRST'));

        $this->assertSame(
            '0',
            (string) DB::table('coupons')->where('code', 'PANELFIRST')->value('customer_id'),
            'the vendor panel wrote a first-order coupon whose customer is not 0',
        );
    }

    /** The vendor panel's edit goes through the same builder as its add, so this proves the pair and not one of them twice. */
    public function test_the_vendor_panels_edit_to_first_order_stores_everybodys_answer(): void
    {
        $couponId = $this->couponId('MINE');
        DB::table('coupons')->where('id', $couponId)->update(['customer_id' => self::A_CUSTOMER]);

        $this->actAsTheVendorInThePanel();
        $this->post(route('vendor.coupon.update', ['id' => $couponId]), $this->fieldsOfAFirstOrderCoupon(code: 'MINE'));

        $this->assertSame(
            '0',
            (string) DB::table('coupons')->where('id', $couponId)->value('customer_id'),
            'the vendor panel changed the type to first_order and left customer ' . self::A_CUSTOMER . ' on the row',
        );
    }

    public function test_the_admin_panel_stores_a_first_order_coupon_as_everybodys(): void
    {
        $this->actAsTheAdmin();
        $this->postJson(route('admin.coupon.add'), $this->fieldsOfAFirstOrderCoupon(code: 'ADMINFIRST', alsoTheAdmins: true))
            ->assertOk();

        $this->assertSame(
            '0',
            (string) DB::table('coupons')->where('code', 'ADMINFIRST')->value('customer_id'),
            'the admin panel wrote a first-order coupon whose customer is not 0 -- this is the path whose answer the other three adopted',
        );
    }

    /**
     * The admin edit, whose builder sets the column THREE times for this type and lands 0 because of how `+=` behaves. Driven rather than
     * read, so that a later tidying of `getUpdateData()` which looks harmless shows up here instead of in production.
     */
    public function test_the_admin_panels_edit_to_first_order_stores_everybodys_answer(): void
    {
        $couponId = $this->couponId('PLATFORM');
        DB::table('coupons')->where('id', $couponId)->update(['customer_id' => self::A_CUSTOMER]);

        $this->actAsTheAdmin();
        $this->postJson(
            route('admin.coupon.update', ['id' => $couponId]),
            $this->fieldsOfAFirstOrderCoupon(code: 'PLATFORM', alsoTheAdmins: true),
        )->assertOk();

        $this->assertSame(
            '0',
            (string) DB::table('coupons')->where('id', $couponId)->value('customer_id'),
            'the admin panel changed the type to first_order and left customer ' . self::A_CUSTOMER . ' on the row',
        );
    }

    /**
     * An existing row holding NULL is changed by one thing only: its own seller editing it. No back-fill runs anywhere in this repository
     * and none is authorised, so this is the whole of the migration path for the rows already written, and it is worth stating as such.
     */
    public function test_an_existing_unset_customer_is_answered_the_next_time_its_seller_edits_the_coupon(): void
    {
        $couponId = $this->couponId('MINE');
        DB::table('coupons')->where('id', $couponId)->update(['coupon_type' => 'first_order', 'customer_id' => null]);
        $this->assertNull(
            DB::table('coupons')->where('id', $couponId)->value('customer_id'),
            'the row really holds an unset customer, so what follows is about NULL and not about a 0 written in its place',
        );

        $this->editThroughTheApp($couponId, ['coupon_type' => 'first_order']);

        $this->assertSame(
            '0',
            (string) DB::table('coupons')->where('id', $couponId)->value('customer_id'),
            'an edit left the unset customer unset, so a row written before this decision stays invisible to every list for as long as '
            . 'nobody touches it AND a back-fill stays forbidden',
        );
    }

    /**
     * One place answers the question, and the seller API asks it rather than repeating the rule.
     *
     * Structural, because what it protects is not a value but the shape: the inline ternary this replaced lived in `store()` while
     * `update()` had none, which is exactly how the two halves of one surface came to disagree. A seventh copy would be free to drift the
     * same way, so the API's own halves must name the reader.
     */
    public function test_the_seller_api_asks_the_one_reader_rather_than_repeating_the_rule(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/RestAPI/v3/seller/CouponController.php'));

        $this->assertSame(
            2,
            substr_count($source, 'CouponService::customerOfACouponOfType('),
            'the seller API has two coupon write halves -- store() and update() -- and each must ask the one reader, so that the rule '
            . 'cannot be written twice and drift',
        );
        $this->assertStringNotContainsString(
            "in_array(\$request->coupon_type, ['discount_on_purchase', 'free_delivery'], true) ? \$request->customer_id : 0",
            $source,
            'the inline copy of the rule is back in the seller API, which is where the two halves disagreed before',
        );
    }

    /**
     * The reader itself, asked directly for the types the three surfaces can send. A route answers one type per request; this answers the
     * set, so adding a type to `TYPES_THAT_NAME_A_CUSTOMER` without a surface to drive it is still caught.
     */
    public function test_the_reader_answers_everybody_for_every_type_that_names_no_customer(): void
    {
        foreach (self::TYPES_THAT_NAME_NO_CUSTOMER as $type) {
            $this->assertSame(
                0,
                CouponService::customerOfACouponOfType(request: ['coupon_type' => $type, 'customer_id' => self::A_CUSTOMER]),
                'the reader handed the posted customer through for ' . $type . ', whose form asks for no customer at all',
            );
        }
    }

    /**
     * A complete, valid first-order coupon as each form sends one. `customer_id` is deliberately ABSENT: that is the whole point -- the
     * field is `required_if:coupon_type,discount_on_purchase,free_delivery` on all three surfaces, so for this type nothing is posted and
     * each writer has to answer the column itself.
     *
     * @return array<string, mixed>
     */
    private function fieldsOfAFirstOrderCoupon(string $code, bool $alsoTheAdmins = false): array
    {
        $fields = [
            'coupon_type' => 'first_order',
            'code' => $code,
            'title' => 'First order offer',
            'discount_type' => 'amount',
            'discount' => 5,
            'min_purchase' => 50,
            'max_discount' => 5,
            'limit' => 1,
            'start_date' => now()->toDateString(),
            'expire_date' => now()->addDays(30)->toDateString(),
        ];

        return $alsoTheAdmins ? $fields + ['coupon_bearer' => 'inhouse', 'seller_id' => 0] : $fields;
    }

    /**
     * The seller app's edit of its own coupon: a complete payload, as the app sends one, with the fields under test overridden.
     *
     * @param array<string, mixed> $changes
     */
    private function editThroughTheApp(int $couponId, array $changes): void
    {
        $this->asTheVendor()->putJson('/api/v3/seller/coupon/update/' . $couponId, $changes + [
            'coupon_type' => 'discount_on_purchase',
            'discount_type' => 'amount',
            'discount' => 5,
            'min_purchase' => 50,
            'max_discount' => 5,
            'limit' => 3,
            'code' => 'MINE',
            'title' => 'Edited offer',
            'start_date' => now()->toDateString(),
            'expire_date' => now()->addDays(30)->toDateString(),
        ])->assertOk();
    }

    private function asTheVendor(): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . self::VENDOR_TOKEN);
    }

    private function actAsTheVendorInThePanel(): void
    {
        $this->withoutMiddleware([SellerMiddleware::class, SellerStaffAccessMiddleware::class]);
        $this->actingAs((new Seller())->forceFill(['id' => self::VENDOR, 'f_name' => 'Vendor']), 'seller');
    }

    private function actAsTheAdmin(): void
    {
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
    }
}
