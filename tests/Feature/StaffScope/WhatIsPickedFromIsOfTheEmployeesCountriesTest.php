<?php

namespace Tests\Feature\StaffScope;

use App\Http\Controllers\Admin\AdvertisingController;
use App\Http\Controllers\Admin\Marketplace\BatchController;
use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Services\Advertising\AdvertisedGoods;
use App\Services\CustomerMessages\MessageKind;
use App\Services\Staff\StaffCountryScope;
use App\Services\Staff\StaffMarketplaceRoutes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** Pages that belong to no country name goods beside what they are about: an employee of some countries is told only those of theirs, and everybody else all of them. */
class WhatIsPickedFromIsOfTheEmployeesCountriesTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use RestoresLanguageFiles;

    private const OF_KUWAIT = 92;

    private const OF_EVERY_COUNTRY = 93;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, Localization::class, DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class,
            RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        foreach ([1 => 'SA', 2 => 'KW', 9 => 'SA'] as $id => $country) {
            $this->insertStaffProduct(id: $id, country: $country, extra: ['unit_price' => 10]);
        }

        DB::table('admin_roles')->insert(['id' => 63, 'name' => 'Marketing', 'module_access' => json_encode(['marketing']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => self::OF_KUWAIT, 'name' => 'Of Kuwait', 'email' => 'ninetytwo@example.test', 'admin_role_id' => 63],
            ['id' => self::OF_EVERY_COUNTRY, 'name' => 'Of every country', 'email' => 'ninetythree@example.test', 'admin_role_id' => 63],
        ]);
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: self::OF_KUWAIT, countries: ['KW']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_goods_a_person_of_the_shop_recommends_are_picked_from_the_employees_countries(): void
    {
        $picked = fn (int $adminId): array => array_column($this->signInAsStaff(adminId: $adminId)->getJson('/admin/profiles/find-goods?q=Product')->assertOk()->json('goods'), 'id');

        $this->assertSame([2], $picked(self::OF_KUWAIT));
        $this->assertSame([9, 2, 1], $picked(self::OF_EVERY_COUNTRY));
    }

    public function test_the_example_of_a_letter_is_a_product_of_the_employees_countries(): void
    {
        Schema::dropIfExists('social_medias');
        Schema::create('social_medias', static function (Blueprint $table): void {
            $table->id();
            $table->boolean('active_status')->default(true)->nullable();
        });
        $address = '/admin/customer-messages/' . MessageKind::BackInStock->value . '/letter';

        $this->signInAsStaff(adminId: self::OF_KUWAIT)->get($address)->assertOk()->assertSee('Product 2 of KW')->assertDontSee('of SA');
        $this->signInAsStaff(adminId: self::OF_EVERY_COUNTRY)->get($address)->assertOk()->assertSee('Product 9 of SA');
    }

    public function test_the_goods_kept_out_of_adverts_are_named_for_the_employees_countries(): void
    {
        DB::table('business_settings')->insert(['type' => AdvertisedGoods::SETTING, 'value' => json_encode(['categories' => [], 'products' => [1, 2]])]);
        Schema::dropIfExists('analytic_scripts');
        Schema::create('analytic_scripts', static function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
        });
        $named = function (int $adminId): array {
            $this->signInAsStaff(adminId: $adminId);
            $request = Request::create('/admin/advertising');
            $this->app->instance('request', $request);

            return $this->app->call([$this->app->make(AdvertisingController::class), 'index'], ['request' => $request])->getData()['productsKeptOut']->pluck('id')->all();
        };

        $this->assertSame([2], $named(self::OF_KUWAIT));
        $this->assertSame([1, 2], $named(self::OF_EVERY_COUNTRY));
    }

    public function test_the_orders_of_a_batch_are_read_as_the_employees_own(): void
    {
        $this->assertSame([StaffCountryScope::SUBJECT_ORDERS], StaffMarketplaceRoutes::subjectsOf(rule: StaffMarketplaceRoutes::ruleOf(controller: BatchController::class, method: 'show')));
    }
}
