<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The coupon writes of the admin panel (/admin/coupon/*) for the master employee, through the real `admin` guard and the real middleware of the group.
 *
 * Every read of that screen already asks whose coupon it is: the list, the export and the quick view all filter `added_by` = 'admin', and the bulk
 * switch looks each id up under that filter and says in its own docblock that "vendor coupons cannot be flipped from this screen no matter what ids
 * arrive". Three of the four single-coupon writes did not ask:
 *
 *   update        wrote by id alone -- `update() { return $this->coupon->where('id', $id)->update($data); }` -- so a posted id belonging to a vendor
 *                 rewrote that vendor's coupon from the operator's screen, and an id no row matched updated nothing and was still answered
 *                 `coupon_updated_successfully`.
 *   updateStatus  the same, for the one column the switch writes: a vendor's coupon was flipped on or off by its number, and a number with no row
 *                 behind it was answered `coupon_status_updated`.
 *   getUpdateView looked the coupon up and refused a number with no row (`invalid_coupon`), but under no owner filter, so the edit form opened a
 *                 vendor's coupon and filled its fields.
 *   delete        was already scoped (`['id' => $id, 'added_by' => 'admin']`), and that is the half this round does not change: what it did do was
 *                 report `Coupon_deleted_successfully` whether or not the delete matched a row.
 *
 * The vendor twin refuses all three by reading the row first (Vendor\Coupon\CouponController, `getOwnCoupon()`), which is where the shape of the fix
 * comes from. The word is the admin screen's own: `invalid_coupon`, which `getUpdateView` has always used for this and which has text in all seven
 * locales, rather than the twin's `coupon_not_found`, which has text only in English.
 *
 * `update` refuses with 200 and `status` 0 and not with a 404, because that is what the screen can show: public/assets/backend/admin/js/promotion-
 * management/coupon.js shows `response.message` for any answer it gets, and prints the hard-coded "Something went wrong!" for any status but 200 and
 * 422. The switch is a plain GET form, so its own refusal is a toast and a redirect back; the `$request->ajax()` arm no view in the tree reaches
 * answers 404, as the vendor twin does.
 *
 * Measured and deliberately left alone: the switch's route declares `status/{id}/{status}` and the controller never reads that parameter -- it takes
 * the value from `$request->get('status', 0)`, which reads the query and not the route. The list builds the action with the new status in the path AND
 * submits a checkbox named `status` that carries 1 only when the coupon is being turned on, so the two always agree for every click; a hand-typed URL
 * that says 1 writes 0. That is a separate defect of a separate kind and is filed, not fixed here.
 */
class TheAdminCouponWritesSayWhenThereIsNoSuchCouponTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    /** The coupons the admin screen's own list, export, quick view and bulk switch already scope themselves to. */
    private const THE_ADMINS_OWN = ['PLATFORM', 'ALLVENDORS', 'ALLHOUSE', 'ADMINFORME'];

    /** The coupons a vendor added, which that screen never lists and now never writes either. */
    private const NOT_THE_ADMINS = ['MINE', 'THEIRS', 'REPOINTED', 'ORPHANED', 'OWNHOUSE'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutTheShellMiddleware(also: [MaintenanceModeMiddleware::class]);
        $this->actingAs(Admin::query()->findOrFail(1), 'admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function couponsTheAdminAdded(): array
    {
        return self::datasetOf(self::THE_ADMINS_OWN);
    }

    /** @return array<string, array{string}> */
    public static function couponsTheAdminDidNotAdd(): array
    {
        return self::datasetOf(self::NOT_THE_ADMINS);
    }

    /** The edit form, as the pencil button of the list opens it. */
    private function editForm(int $couponId): TestResponse
    {
        return $this->from(route('admin.coupon.add'))->get(route('admin.coupon.update', ['id' => $couponId]));
    }

    /** The request the save button of the edit form sends: the form is posted by ajax, so a refusal of its own is JSON. */
    private function save(int $couponId, string $code): TestResponse
    {
        return $this->postJson(route('admin.coupon.update', ['id' => $couponId]), $this->theAdminsEditOf($code));
    }

    /**
     * The request the switch of the list sends: a GET form whose action carries the new status in the path and whose checkbox carries it again,
     * as `status=1`, only when the coupon is being turned on.
     */
    private function switchTo(int $couponId, int $status): TestResponse
    {
        return $this->from(route('admin.coupon.add'))
            ->get(route('admin.coupon.status', [$couponId, $status]) . ($status === 1 ? '?status=1' : ''));
    }

    /** The request the bin button of the list sends. */
    private function deleteFromTheList(int $couponId): TestResponse
    {
        return $this->from(route('admin.coupon.add'))->delete(route('admin.coupon.delete', ['id' => $couponId]));
    }

    /**
     * A complete, valid edit as the admin form sends it: the vendor form's fields plus the two the admin request also requires.
     *
     * @return array<string, mixed>
     */
    private function theAdminsEditOf(string $code): array
    {
        return $this->editOf($code) + ['coupon_bearer' => 'inhouse', 'seller_id' => 0];
    }

    private function statusOf(string $code): int
    {
        return (int) DB::table('coupons')->where('code', $code)->value('status');
    }

    #[DataProvider('couponsTheAdminDidNotAdd')]
    public function test_the_edit_form_refuses_a_coupon_the_admin_did_not_add(string $code): void
    {
        $this->editForm($this->couponId($code))->assertRedirect(route('admin.coupon.add'));

        $this->assertSame(expected: ['error'], actual: $this->toastTypes());
    }

    #[DataProvider('couponsTheAdminAdded')]
    public function test_the_edit_form_opens_a_coupon_the_admin_added(string $code): void
    {
        $response = $this->editForm($this->couponId($code))->assertOk();

        $this->assertSame(expected: $code, actual: $response->viewData('coupon')['code']);
        $this->assertSame(expected: [], actual: $this->toastTypes());
    }

    #[DataProvider('couponsTheAdminDidNotAdd')]
    public function test_the_save_refuses_a_coupon_the_admin_did_not_add(string $code): void
    {
        $before = $this->storedCoupons();

        $this->save($this->couponId($code), $code)
            ->assertOk()->assertExactJson(['status' => 0, 'message' => translate('invalid_coupon')]);

        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    #[DataProvider('couponsTheAdminAdded')]
    public function test_the_save_writes_a_coupon_the_admin_added(string $code): void
    {
        $this->save($this->couponId($code), $code)->assertOk()->assertJsonPath('status', 1);

        $this->assertSame(expected: self::EDITED_TITLE, actual: DB::table('coupons')->where('code', $code)->value('title'));
    }

    #[DataProvider('couponsTheAdminDidNotAdd')]
    public function test_the_switch_refuses_a_coupon_the_admin_did_not_add(string $code): void
    {
        $before = $this->storedCoupons();

        $this->switchTo($this->couponId($code), 0)->assertRedirect(route('admin.coupon.add'));

        $this->assertSame(expected: ['error'], actual: $this->toastTypes());
        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    #[DataProvider('couponsTheAdminAdded')]
    public function test_the_switch_flips_a_coupon_the_admin_added(string $code): void
    {
        $couponId = $this->couponId($code);

        $this->switchTo($couponId, 0)->assertRedirect(route('admin.coupon.add'));
        $this->assertSame(expected: 0, actual: $this->statusOf($code));

        $this->switchTo($couponId, 1)->assertRedirect(route('admin.coupon.add'));
        $this->assertSame(expected: 1, actual: $this->statusOf($code));
        $this->assertSame(expected: ['success', 'success'], actual: $this->toastTypes());
    }

    #[DataProvider('couponsTheAdminDidNotAdd')]
    public function test_the_delete_says_so_for_a_coupon_the_admin_did_not_add(string $code): void
    {
        $before = $this->storedCoupons();

        $this->deleteFromTheList($this->couponId($code))->assertRedirect(route('admin.coupon.add'));

        $this->assertSame(expected: ['error'], actual: $this->toastTypes());
        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    #[DataProvider('couponsTheAdminAdded')]
    public function test_the_delete_removes_a_coupon_the_admin_added(string $code): void
    {
        $before = $this->storedCoupons();

        $this->deleteFromTheList($this->couponId($code))->assertRedirect(route('admin.coupon.add'));

        $this->assertSame(expected: ['success'], actual: $this->toastTypes());
        $this->assertSame(expected: $this->withoutCode($before, $code), actual: $this->storedCoupons());
    }

    public function test_the_edit_form_refuses_a_coupon_that_is_not_there(): void
    {
        $this->editForm(self::MISSING_COUPON)->assertRedirect(route('admin.coupon.add'));

        $this->assertSame(expected: ['error'], actual: $this->toastTypes());
    }

    public function test_the_save_refuses_a_coupon_that_is_not_there(): void
    {
        $before = $this->storedCoupons();

        $this->save(self::MISSING_COUPON, 'NOSUCHCODE')
            ->assertOk()->assertExactJson(['status' => 0, 'message' => translate('invalid_coupon')]);

        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    public function test_the_switch_refuses_a_coupon_that_is_not_there(): void
    {
        $before = $this->storedCoupons();

        $this->switchTo(self::MISSING_COUPON, 0)->assertRedirect(route('admin.coupon.add'));

        $this->assertSame(expected: ['error'], actual: $this->toastTypes());
        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    public function test_the_switch_answers_a_machine_caller_that_there_is_no_such_coupon(): void
    {
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('admin.coupon.status', [self::MISSING_COUPON, 0]))
            ->assertNotFound()->assertExactJson(['status' => 0, 'message' => translate('invalid_coupon')]);
    }

    public function test_the_delete_says_so_for_a_coupon_that_is_not_there(): void
    {
        $before = $this->storedCoupons();

        $this->deleteFromTheList(self::MISSING_COUPON)->assertRedirect(route('admin.coupon.add'));

        $this->assertSame(expected: ['error'], actual: $this->toastTypes());
        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }
}
