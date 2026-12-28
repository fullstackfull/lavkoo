<?php

namespace Tests\Feature\Security;

use App\Exports\CouponListExport;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Models\Seller;
use App\Services\Coupon\CouponsOfAShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsThePeopleOfAShop;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * With `gcc.seller.sees_only_its_own_coupons` on, a shop views, edits, switches and deletes its own coupons only (i:261).
 *
 * Both surfaces are asked through their real routes, for the owner and for a member of the staff who may manage the shop's promotions. What
 * they answer with the setting off, which is how it ships, is in {@see VendorPanelCouponOwnershipTest} and {@see SellerAppCouponOwnershipTest}.
 */
class AShopsCouponScreensHoldItsOwnCouponsTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use BuildsThePeopleOfAShop;
    use RestoresLanguageFiles;

    /** The platform's coupons that apply to the shop, and who pays for each. */
    private const OF_THE_PLATFORM = [
        'ADMINFORME' => 'seller', 'ALLHOUSE' => 'inhouse', 'ALLVENDORS' => 'seller', 'OWNHOUSE' => 'inhouse', 'REPOINTED' => 'seller',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutTheShellMiddleware(also: [MaintenanceModeMiddleware::class]);
        $this->actingAs(Seller::findOrFail(self::VENDOR), 'seller');
        config([CouponsOfAShop::SETTING => true]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function whoAsks(): array
    {
        return ['the owner' => ['owner'], 'a member of the staff' => ['staff']];
    }

    private function askAs(string $who): void
    {
        $this->app['auth']->guard('seller')->setUser(Seller::findOrFail(self::VENDOR));
        $session = self::VENDOR_TOKEN;
        if ($who === 'staff') {
            $this->buildTheStaffTables();
            ['id' => $staffId, 'session' => $session] = $this->staffWhoMay(permissions: ['promotions.manage'], sellerId: self::VENDOR);
            $this->withSession(['seller_staff_id' => $staffId]);
        }
        $this->withHeader('Authorization', 'Bearer ' . $session);
    }

    private function appList(string $search = ''): TestResponse
    {
        return $this->getJson('/api/v3/seller/coupon/list?limit=50&offset=1&search=' . $search)->assertOk();
    }

    #[DataProvider('whoAsks')]
    public function test_the_panels_list_search_export_and_quick_view_hold_the_shops_own_coupon_alone(string $who): void
    {
        $this->askAs($who);
        Excel::fake();

        $page = $this->get(route('vendor.coupon.index'))->assertOk();
        $search = $this->get(route('vendor.coupon.index', ['searchValue' => 'offer']))->assertOk();
        $this->get(route('vendor.coupon.export'))->assertOk();
        $opens = fn (string $code): int => $this->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('vendor.coupon.quick-view', ['id' => $this->couponId($code)]))->getStatusCode();

        $this->assertSame([['MINE'], ['MINE']], [$this->codesOf($page->viewData('coupons')), $this->codesOf($search->viewData('coupons'))]);
        Excel::assertDownloaded('Coupon-list.xlsx', fn (CouponListExport $export): bool => $this->codesOf($export->view()->getData()['data']['coupon']) === ['MINE']);
        $this->assertSame([200, 404, 404], [$opens('MINE'), $opens('ALLVENDORS'), $opens('THEIRS')]);
    }

    /** The shop may be the one who pays for a coupon of the platform, so it is shown them, with nothing to press. */
    public function test_the_platforms_coupons_stand_apart_on_the_panel_with_who_pays_and_nothing_to_press(): void
    {
        DB::table('coupons')->insert(['code' => 'OVER', 'title' => 'Ended', 'seller_id' => 0, 'status' => 1, 'expire_date' => today()->subDay()->toDateString()]);
        DB::table('coupons')->insert(['code' => 'PAUSED', 'title' => 'Paused', 'seller_id' => 0, 'status' => 0, 'expire_date' => today()->addDay()->toDateString()]);

        $page = $this->get(route('vendor.coupon.index'))->assertOk();
        $html = $page->getContent();
        $block = substr($html, strpos($html, 'id="platform-coupons"'), strpos($html, 'id="quick-view"') - strpos($html, 'id="platform-coupons"'));

        $this->assertSame(array_keys(self::OF_THE_PLATFORM), $this->codesOf($page->viewData('platformCoupons')));
        foreach (self::OF_THE_PLATFORM as $code => $bearer) {
            $this->assertMatchesRegularExpression('#' . $code . '</code>(?:(?!</li>).)*: ' . ($bearer === 'seller' ? translate('your_shop') : translate('admin')) . '</span>\s*</li>#s', $block);
        }
        $this->assertStringNotContainsString('<button', $block);
        $this->assertStringNotContainsString('<a ', $block);
        $this->assertStringNotContainsString('<form', $block);
        foreach (array_keys(self::OF_THE_PLATFORM) as $code) {
            $this->assertStringNotContainsString(route('vendor.coupon.delete', [$this->couponId($code)]), $html);
            $this->assertStringNotContainsString('coupon_status' . $this->couponId($code) . '-form', $html);
        }
        $this->assertStringContainsString(route('vendor.coupon.delete', [$this->couponId('MINE')]), $html);
    }

    #[DataProvider('whoAsks')]
    public function test_the_app_is_answered_the_shops_own_coupon_and_the_platforms_under_a_key_of_their_own(string $who): void
    {
        $this->askAs($who);

        $answer = $this->appList();

        $this->assertSame([['MINE'], 1], [$this->codesOf($answer->json('coupons')), $answer->json('total_size')]);
        $this->assertSame([true], array_column($answer->json('coupons'), 'may_change'));
        $this->assertSame(array_keys(self::OF_THE_PLATFORM), $this->codesOf($answer->json('platform_coupons')));
        $this->assertSame([false], array_values(array_unique(array_column($answer->json('platform_coupons'), 'may_change'))));
        $this->assertEquals(self::OF_THE_PLATFORM, array_column($answer->json('platform_coupons'), 'coupon_bearer', 'code'));
        $this->assertSame(['MINE'], $this->codesOf($this->appList(search: 'offer')->json('coupons')));
    }

    /** Every coupon of the world but the shop's own is refused by both surfaces in all three ways, and nothing of it moves. */
    #[DataProvider('whoAsks')]
    public function test_neither_surface_edits_switches_or_deletes_a_coupon_that_is_not_the_shops_own(string $who): void
    {
        $this->askAs($who);
        $before = $this->storedCoupons();

        foreach (array_diff(array_keys($before), ['MINE']) as $code) {
            $id = $this->couponId($code);
            $this->get(route('vendor.coupon.update', ['id' => $id]))->assertNotFound();
            $this->post(route('vendor.coupon.update', ['id' => $id]), $this->editOf($code));
            $this->post(route('vendor.coupon.update-status', ['id' => $id, 'status' => 0]))->assertNotFound();
            $this->delete(route('vendor.coupon.delete', ['id' => $id]));
            $this->putJson('/api/v3/seller/coupon/update/' . $id, $this->editOf($code))->assertStatus(403);
            $this->putJson('/api/v3/seller/coupon/status-update/' . $id, ['status' => 0])->assertStatus(403);
            $this->deleteJson('/api/v3/seller/coupon/delete/' . $id)->assertStatus(403);
        }

        $this->assertSame($before, $this->storedCoupons());
    }

    #[DataProvider('whoAsks')]
    public function test_the_shop_still_edits_switches_and_deletes_its_own_on_both_surfaces(string $who): void
    {
        $this->askAs($who);
        $id = $this->couponId('MINE');

        $this->get(route('vendor.coupon.update', ['id' => $id]))->assertOk();
        $this->post(route('vendor.coupon.update', ['id' => $id]), $this->editOf('MINE'))->assertRedirect(route('vendor.coupon.index'));
        $this->assertSame(self::EDITED_TITLE, $this->storedCoupons()['MINE']['title']);
        $this->putJson('/api/v3/seller/coupon/status-update/' . $id, ['status' => 0])->assertOk();
        $this->post(route('vendor.coupon.update-status', ['id' => $id, 'status' => 1]))->assertOk();
        $this->putJson('/api/v3/seller/coupon/update/' . $id, $this->editOf('MINE'))->assertOk();
        $this->deleteJson('/api/v3/seller/coupon/delete/' . $id)->assertOk();
        $this->assertArrayNotHasKey('MINE', $this->storedCoupons());
    }

    public function test_a_refused_coupon_is_told_in_the_words_of_its_form(): void
    {
        $this->from(route('vendor.coupon.index'))->post(route('vendor.coupon.add'), ['title' => 'Test', 'code' => ''])
            ->assertRedirect(route('vendor.coupon.index'))->assertSessionHasErrors('code');

        $this->assertStringContainsString(translate('coupon_code'), session('errors')->first('code'));
    }

    /** With the setting off the answer has neither the flag nor the second list: an installed app reads what it has always read. */
    public function test_off_the_app_is_answered_as_it_always_was(): void
    {
        config([CouponsOfAShop::SETTING => false]);
        $this->askAs('owner');

        $answer = $this->appList();

        $this->assertSame(['total_size', 'limit', 'offset', 'coupons'], array_keys($answer->json()));
        $this->assertSame(self::LISTED_TO_THE_VENDOR, $this->codesOf($answer->json('coupons')));
        $this->assertArrayNotHasKey('may_change', $answer->json('coupons.0'));
    }
}
