<?php

namespace Tests\Feature\Security;

use App\Services\Marketplace\OpenDoors;
use App\Services\Marketplace\SellerPermissionService;
use App\Services\SellerCenter\Shell;
use PHPUnit\Framework\Attributes\DataProvider;

/** What the menu of a shop draws for an employee is what the guard at the door lets them open: asked of the same map, page by page. */
class TheMenuOfAShopLeadsToNoRefusalTest extends VendorPanelTestCase
{
    private const DOORS = [
        'orders.view' => ['vendor/orders/list/all', 'vendor/orders/details/1'],
        'orders.manage' => ['vendor/refund/index/pending', 'vendor/delivery-man/list'],
        'products.view' => ['vendor/products/list/all', 'vendor/inventory', 'vendor/opportunities', 'vendor/automation'],
        'reviews.view' => ['vendor/reviews/index'],
        'promotions.manage' => ['vendor/coupon/index', 'vendor/clearance-sale', 'vendor/platform-offers'],
        'finance.view' => ['vendor/transaction/order-list', 'vendor/report/all-product', 'vendor/analytics'],
        'payouts.request' => ['vendor/business-settings/withdraw/index', 'vendor/profile/index', 'vendor/shop/payment-information'],
        'staff.manage' => ['vendor/business-settings/staff', 'vendor/audit'],
        'shop_settings.manage' => ['vendor/business-settings/shipping-method/index'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStaffTables();
    }

    /** @return array<string, array{string}> */
    public static function rights(): array
    {
        return array_map(static fn (string $right): array => [$right], array_combine(array_keys(self::DOORS), array_keys(self::DOORS)));
    }

    #[DataProvider('rights')]
    public function test_an_employee_with_one_right_is_shown_its_doors_and_no_other(string $right): void
    {
        $doors = $this->doorsOf([$right]);

        foreach (self::DOORS as $needed => $pages) {
            foreach ($pages as $page) {
                $this->assertSame($needed === $right, $doors->open(url($page)), "{$page} for somebody who may only {$right}");
            }
        }
        $this->assertTrue($doors->open(url('vendor/dashboard')));
        $this->assertFalse($doors->open(url('vendor/no-such-page')));
    }

    public function test_the_doors_that_are_shown_closed_refuse(): void
    {
        $staffId = $this->insertStaffMember(name: 'Test packer', permissions: ['orders.view']);

        foreach (['vendor/coupon/index', 'vendor/products/list/all', 'vendor/dashboard/earning-statistics'] as $page) {
            $this->signInAsStaff($staffId)->getJson("/{$page}")->assertForbidden();
        }
    }

    public function test_a_page_of_the_centre_that_is_closed_has_no_address_and_a_form_that_writes_asks_for_more_than_a_page_that_reads(): void
    {
        $this->doorsOf(['products.view']);

        $this->assertNull(Shell::route('seller.orders.index'));
        $this->assertNotNull(Shell::route('seller.automation.index'));
        $this->assertNull(Shell::route('seller.automation.store'));
        $this->assertNull(Shell::page('vendor/refund/index/pending'));
    }

    public function test_the_ways_of_the_settings_are_drawn_only_when_they_lead_somewhere(): void
    {
        $this->doorsOf(['orders.view']);
        $this->assertStringNotContainsString('<a ', view('vendor-views.shop.inline-menu')->render());

        $this->doorsOf(['shop_settings.manage']);
        $ways = view('vendor-views.shop.inline-menu')->render();
        $this->assertStringContainsString('vendor/shop/other-setup', $ways);
        $this->assertStringNotContainsString('vendor/shop/payment-information', $ways);
    }

    public function test_the_owner_and_an_employee_with_every_right_find_every_door_open(): void
    {
        $this->signInAs(self::SELLER);
        $everything = fn (OpenDoors $doors): bool => collect(self::DOORS)->flatten()->every(fn (string $page): bool => $doors->open(url($page)));
        $this->assertTrue($everything(app(OpenDoors::class)));

        $this->assertTrue($everything($this->doorsOf(app(SellerPermissionService::class)->allKeys())));
    }

    /** @param list<string> $rights */
    private function doorsOf(array $rights): OpenDoors
    {
        $staffId = $this->insertStaffMember(name: 'Test employee', permissions: $rights);
        $this->signInAsStaff($staffId);
        session(['seller_staff_id' => $staffId]);
        request()->attributes->remove(OpenDoors::class);

        return app(OpenDoors::class);
    }
}
