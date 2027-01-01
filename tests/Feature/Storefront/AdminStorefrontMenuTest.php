<?php

namespace Tests\Feature\Storefront;

use App\Services\Odoo\Contracts\StandsInTheSidebar;
use App\Services\Odoo\Data\SidebarLine;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Platform\Policy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The menu of the admin panel shows the storefront entry to an admin whose role holds a storefront permission, and to no other: the section of the sales channels opens for it in the side bar
 * and its button is on the rail. A role that holds none of them sees neither, as before.
 */
class AdminStorefrontMenuTest extends AdminStorefrontScreenTestCase
{
    /** @return array<string, array{int, bool}> */
    public static function adminsAndTheirMenu(): array
    {
        return [
            'the master admin' => [self::MASTER, true],
            'the lifecycle role' => [self::LIFECYCLE_ADMIN, true],
            'a legal writer' => [self::LEGAL_WRITER, true],
            'a legal approver' => [self::LEGAL_APPROVER, true],
            'a role that holds another module' => [self::CATALOG_ADMIN, false],
            'a role that holds all three but is switched off' => [self::ADMIN_OF_A_SWITCHED_OFF_ROLE, false],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('The side bar reads tables of the whole panel: this test builds minimal ones in the throwaway SQLite database, and no real server keeps them.');
        }

        // What the side bar reads besides the role: the setup guide counts categories, brands and products, and a product brings its translations and reviews.
        Schema::create('categories', static fn (Blueprint $table) => $table->id());
        Schema::create('brands', static fn (Blueprint $table) => $table->id());
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->boolean('request_status')->default(1);
            $table->integer('status')->default(1);
            $table->string('added_by')->default('admin');
            $table->boolean('is_shipping_cost_updated')->nullable();
        });
        Schema::create('translations', static function (Blueprint $table): void {
            $table->id();
            $table->string('translationable_type')->nullable();
            $table->unsignedBigInteger('translationable_id')->nullable();
            $table->string('locale')->nullable();
            $table->string('key')->nullable();
            $table->longText('value')->nullable();
        });
        Schema::create('reviews', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->integer('status')->default(1);
        });
    }

    #[DataProvider('adminsAndTheirMenu')]
    public function test_the_storefront_entry_is_in_the_side_bar_and_on_the_rail_only_for_a_role_that_holds_a_permission(int $admin, bool $isShown): void
    {
        $this->signInAs($admin);

        $sideBar = view('layouts.admin.partials.v2._side-bar')->render();
        $rail = view('layouts.admin.partials.v2._rail')->render();

        $this->assertSame($isShown, str_contains($sideBar, route('admin.storefronts.index')), 'the side bar');
        $this->assertSame($isShown, str_contains($rail, 'data-section="channels"'), 'the rail');
    }

    /** D2-09: as shipped there is no such payment and no such page, so the menu is the one it was. */
    public function test_the_pay_later_payments_that_wait_for_a_person_are_in_the_side_bar_while_paying_later_is_on(): void
    {
        $this->signInAs(self::MASTER);

        foreach ([BnplMode::OFF => false, BnplMode::PREPARED => true] as $mode => $isShown) {
            config(['gcc.payments.bnpl.mode' => $mode]);
            $sideBar = view('layouts.admin.partials.v2._side-bar')->render();

            $this->assertSame($isShown, str_contains($sideBar, 'href="' . route('admin.orders.pay-later-promises.index') . '"'), $mode);
        }
    }

    /** A part of Odoo adds its page from its own provider. What is not a route of the panel is left out, as with every other line. */
    public function test_the_lines_of_the_parts_of_odoo_are_in_the_side_bar(): void
    {
        $this->signInAs(self::MASTER);
        $this->app->instance('test.sidebar', new class implements StandsInTheSidebar {
            public function lines(): array
            {
                return [
                    new SidebarLine(slug: 'a-part-of-odoo', label: 'Odoo_Accounting', route: 'admin.accounting.odoo.index', pattern: 'admin/a-part*'),
                    new SidebarLine(slug: 'a-page-not-there', label: 'Odoo_Accounting', route: 'admin.no-such-page', pattern: 'admin/none*'),
                ];
            }
        });
        $this->app->tag(['test.sidebar'], StandsInTheSidebar::TAG);
        $sideBar = view('layouts.admin.partials.v2._side-bar')->render();

        $this->assertStringContainsString('data-item="a-part-of-odoo"', $sideBar);
        $this->assertStringNotContainsString('a-page-not-there', $sideBar);
    }

    /** A line may stand for several addresses. The page that is open is marked at the line that says the most of its address. */
    public function test_the_settlements_of_the_gateways_are_in_the_side_bar_and_the_open_page_is_marked(): void
    {
        $this->signInAs(self::MASTER);
        DB::table('business_settings')->updateOrInsert(['type' => SettlementSwitches::KEPT], ['value' => '1']);
        clearWebConfigCacheKeys();
        $this->app->forgetInstance(Policy::class);
        Schema::create('payment_settlement_items', static fn (Blueprint $table) => $table->string('programme')->nullable());

        foreach (['payments/5' => 'gateway-settlements', 'differences' => 'gateway-settlement-differences', 'rules/3' => 'gateway-settlement-accounts'] as $page => $line) {
            $this->app->instance('request', Request::create(uri: '/admin/payment-settlements/' . $page));
            Facade::clearResolvedInstance('request');
            $sideBar = view('layouts.admin.partials.v2._side-bar')->render();

            $this->assertStringContainsString('v2-is-active" data-item="' . $line . '"', $sideBar, $page);
        }
    }
}
