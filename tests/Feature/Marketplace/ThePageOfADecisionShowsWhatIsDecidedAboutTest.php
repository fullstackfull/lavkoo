<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Admin\Marketplace\BrandRegistryController;
use App\Http\Controllers\Admin\Marketplace\CommissionRuleController;
use App\Models\AuditLog;
use App\Models\Product;
use App\Services\Marketplace\ExchangeRateService;
use App\Services\Marketplace\ProductModerationService;
use App\Services\Marketplace\ProductsToLookAt;
use App\Services\Marketplace\ShopsByName;
use App\Services\Marketplace\TheTrailAsAStory;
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
        foreach (['product_moderation_events', 'brand_claim_documents', 'brand_claims', 'commission_rules', 'exchange_rate_logs'] as $table) {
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
        foreach (['product_moderation_events', 'brand_claim_documents', 'brand_claims', 'commission_rules', 'exchange_rate_logs'] as $table) {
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

    public function test_a_sale_that_is_tried_on_the_commission_rules_is_the_sale_of_a_shop(): void
    {
        Schema::create('commission_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_type');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('rate_type');
            foreach (['percentage', 'fixed_amount', 'min_amount', 'max_amount'] as $figure) {
                $table->decimal($figure, 24, 8)->nullable();
            }
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('label')->nullable();
            $table->timestamps();
        });
        $rule = ['scope_id' => null, 'rate_type' => 'percentage', 'fixed_amount' => 0, 'is_active' => 1, 'ends_at' => null];
        DB::table('commission_rules')->insert([
            ['id' => 1, 'scope_type' => 'global', 'percentage' => 10, 'priority' => 1] + $rule,
            ['id' => 2, 'scope_type' => 'vendor', 'scope_id' => 9, 'percentage' => 8, 'priority' => 5] + $rule,
            ['id' => 3, 'scope_type' => 'global', 'percentage' => 50, 'priority' => 90, 'ends_at' => now()->subDay()] + $rule,
        ]);
        DB::table('products')->where('id', 10)->update(['user_id' => 9]);

        $page = app(CommissionRuleController::class)->index(Request::create('/', 'GET', ['preview_amount' => 200, 'preview_product_id' => 10]))->getData();

        $this->assertSame([2, 1], $page['running']->pluck('id')->all(), 'the rule that is asked first lies on top');
        $this->assertSame([3], $page['resting']->pluck('id')->all(), 'a rule whose days are over rests');
        $this->assertSame([2, 16.0], [$page['preview']['result']['rule_id'], (float) $page['preview']['result']['commission_amount']], 'the product brings its shop with it');
    }

    public function test_a_currency_shows_the_day_and_the_way_of_its_rate(): void
    {
        Schema::create('exchange_rate_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('currency_id');
            $table->string('code')->nullable();
            $table->decimal('old_rate', 20, 6)->nullable();
            $table->decimal('new_rate', 20, 6);
            $table->string('source')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamps();
        });
        DB::table('exchange_rate_logs')->insert([
            ['currency_id' => 3, 'old_rate' => 1, 'new_rate' => 3, 'created_at' => '2026-01-01 10:00:00'],
            ['currency_id' => 3, 'old_rate' => 3, 'new_rate' => 2, 'created_at' => '2026-02-01 10:00:00'],
        ]);

        $seen = app(ExchangeRateService::class)->whatEachHasSeen();

        $this->assertSame('2026-02-01', $seen['since'][3]->toDateString());
        $this->assertSame([3 => '0,22 50,2 100,12'], $seen['trails'], 'up to three and half the way back');
    }

    public function test_the_trail_tells_each_day_once_what_one_hand_did_and_which_field_became_what(): void
    {
        $line = static fn (int $id, string $at, string $action, int $who, array $extra = []): AuditLog => (new AuditLog())->forceFill($extra + [
            'id' => $id, 'action' => $action, 'actor_type' => 'admin', 'actor_id' => $who, 'actor_name' => 'Test hand', 'subject_type' => null, 'subject_id' => null, 'created_at' => $at,
        ]);

        $days = TheTrailAsAStory::of(lines: [
            $line(5, '2026-03-02 09:03:00', 'theme.section_reordered', 1),
            $line(4, '2026-03-02 09:02:00', 'auth.signed_in', 1),
            $line(3, '2026-03-02 09:01:00', 'auth.signed_in', 1),
            $line(2, '2026-03-02 09:00:00', 'auth.signed_in', 2),
            $line(1, '2026-03-01 09:00:00', 'settings.business_updated', 2, [
                'subject_type' => 'App\\Models\\BusinessSetting', 'subject_id' => 7,
                'before' => ['value' => '{"status":1,"note":[redacted]}'], 'after' => ['value' => '{"status":0,"note":[redacted]}'],
            ]),
        ]);

        $this->assertSame(['2026-03-02' => [[5, 0], [4, 1], [2, 0]], '2026-03-01' => [[1, 0]]], array_map(
            static fn (array $told): array => array_map(static fn (array $deed): array => [$deed['first']['line']->id, count($deed['more'])], $told),
            $days,
        ));
        $this->assertSame(['value.status' => ['before' => 1, 'after' => 0]], $days['2026-03-01'][0]['first']['changes'], 'the field inside the setting, and not the whole setting');
        $this->assertSame('#7', $days['2026-03-01'][0]['first']['thing']);
        $this->assertNull($days['2026-03-02'][1]['first']['kind'], 'whoever signs in does it to nothing');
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
