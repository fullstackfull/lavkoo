<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Admin\Marketplace\BrandRegistryController;
use App\Models\Product;
use App\Services\Marketplace\ProductModerationService;
use App\Services\Marketplace\ProductsToLookAt;
use App\Services\Marketplace\ShopsByName;
use App\Services\Staff\StaffCountryScope;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\TestCase;

/**
 * Whoever decides about a product, or about the money of a shop, sees which one it is: the product that waited longest lies first, an employee of some countries
 * finds the products of those countries and no other, and a shop is called by its name. A decision keeps who took it.
 */
class ThePageOfADecisionShowsWhatIsDecidedAboutTest extends TestCase
{
    use BuildsStaffScopeWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->runStaffScopeMigration();
        Schema::table('sellers', function (Blueprint $table): void {
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
        });
        Schema::table('shops', function (Blueprint $table): void {
            $table->string('image')->nullable();
            $table->string('image_storage_type')->nullable();
        });
        foreach (['product_moderation_events', 'brand_claim_documents', 'brand_claims'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('product_moderation_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('action');
            $table->text('reason_codes')->nullable();
            $table->text('note')->nullable();
            $table->integer('previous_request_status')->nullable();
            $table->integer('new_request_status')->nullable();
            $table->string('moderator_type')->nullable();
            $table->unsignedBigInteger('moderator_id')->nullable();
            $table->string('moderator_name')->nullable();
            $table->timestamps();
        });

        $this->insertStaffProduct(id: 10, country: 'KW', extra: ['added_by' => 'seller', 'request_status' => 0]);
        $this->insertStaffProduct(id: 20, country: 'SA', extra: ['added_by' => 'seller', 'request_status' => 0]);
        $this->insertStaffProduct(id: 30, country: 'KW', extra: ['added_by' => 'seller', 'request_status' => 0]);
        $this->insertStaffProduct(id: 40, country: 'KW', extra: ['added_by' => 'seller']);
        $this->insertStaffProduct(id: 50, country: 'KW', extra: ['added_by' => 'admin', 'request_status' => 0]);
    }

    protected function tearDown(): void
    {
        foreach (['product_moderation_events', 'brand_claim_documents', 'brand_claims'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    /** @return array{shown: ?Product, waiting: list<int>, howMany: int} */
    private function read(?int $askedFor = null): array
    {
        $read = app(ProductsToLookAt::class)->for(askedFor: $askedFor);

        return ['shown' => $read['shown']?->id, 'waiting' => $read['waiting']->pluck('id')->all(), 'howMany' => $read['howMany']];
    }

    public function test_the_product_that_waited_longest_lies_first_and_only_those_nobody_decided_about_wait(): void
    {
        $this->assertSame(['shown' => 10, 'waiting' => [10, 20, 30], 'howMany' => 3], $this->read());
        $this->assertSame(40, $this->read(askedFor: 40)['shown'], 'any product can be called by its number');
        $this->assertNull($this->read(askedFor: 999)['shown']);
    }

    public function test_an_employee_of_one_country_finds_the_products_of_that_country_and_no_other(): void
    {
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 5, countries: ['KW']);
        $this->signInAsStaff(adminId: 5);
        app(StaffCountryScope::class)->bind(request: tap(request(), fn (Request $request) => app()->instance('request', $request)), admin: auth('admin')->user());

        $this->assertSame(['shown' => 10, 'waiting' => [10, 30], 'howMany' => 2], $this->read());
        $this->assertNull($this->read(askedFor: 20)['shown'], 'a product of another country is answered like one that does not exist');
    }

    public function test_a_decision_keeps_who_took_it_and_takes_the_product_from_those_that_wait(): void
    {
        $this->signInAsStaff(adminId: 1);
        app(ProductModerationService::class)->needsChanges(productId: 10, reasonCodes: ['missing_image'], note: 'One more picture');

        $read = app(ProductsToLookAt::class)->for(askedFor: 10);
        $this->assertSame([20, 30], $read['waiting']->pluck('id')->all());
        $this->assertSame(['needs_changes', 'Master', 1], [$read['decisions']->first()->action, $read['decisions']->first()->moderator_name, (int) $read['decisions']->first()->moderator_id]);
    }

    public function test_a_claim_on_a_brand_says_how_many_listings_it_touches(): void
    {
        Schema::create('brand_claims', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('brand_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('status');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
        });
        Schema::create('brand_claim_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('brand_claim_id');
        });
        DB::table('brand_claims')->insert(['id' => 7, 'brand_id' => 3, 'seller_id' => 1, 'status' => 'submitted']);
        foreach ([[10, 1], [20, 1], [30, 2]] as [$product, $seller]) {
            DB::table('products')->where('id', $product)->update(['brand_id' => 3, 'user_id' => $seller]);
        }

        $page = app(BrandRegistryController::class)->index(request())->getData();

        $this->assertSame([7 => ['own' => 2, 'others' => 1]], $page['exposure'], 'the figures are read of the claims of the page, not of the page about them');
        $this->assertSame([1], array_keys($page['shops']));
    }

    public function test_a_shop_is_called_by_its_name_then_by_its_owner_then_by_its_number(): void
    {
        DB::table('sellers')->insert([
            ['id' => 1, 'f_name' => 'Test', 'l_name' => 'Owner', 'deleted_at' => null],
            ['id' => 2, 'f_name' => 'Closed', 'l_name' => 'Owner', 'deleted_at' => now()],
        ]);
        DB::table('shops')->insert(['seller_id' => 1, 'name' => 'Test shop']);

        $this->assertSame(['Test shop', 'Closed Owner', '#3'], array_column(ShopsByName::of(sellerIds: [1, '2', 3, null, 1]), 'name'));
    }
}
