<?php

namespace Tests\Feature\SellerCenter;

use App\Models\Seller;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\SellerCenter\Counts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * The returns, the statement, the brand claims, the prices and the bulk changes of a shop on the web: only of the own shop, only for whoever may, and only of the
 * markets a person works in.
 */
final class TheToolsOfTheAppAreOnTheWebTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use GrantsSellerMarkets;

    private const MINE = 955;

    private const OF_ANOTHER_MARKET = 977;

    private const OF_ANOTHER_SHOP = 988;

    private const OTHER_SHOPS_ORDER = 201;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        Schema::table('sellers', static fn (Blueprint $table) => $table->decimal('sales_commission_percentage', 40, 20)->nullable());
        $this->createTheMarketGrantTable();
        $this->giveProductsTheirStockColumns();
        $this->createTheSellerLedger();
        $this->createTheDigitalCatalogueTables();
        $this->createTheSellerCentreTables();
        $this->createTheTablesOfTheBrandsAndThePrices();

        $this->insertSellerProduct(id: self::MINE, sellerId: self::SELLER, market: 'SA', stock: 5, unitPrice: 10);
        $this->insertSellerProduct(id: self::OF_ANOTHER_MARKET, sellerId: self::SELLER, market: 'AE', stock: 5, unitPrice: 10);
        $this->insertSellerProduct(id: self::OF_ANOTHER_SHOP, sellerId: self::OTHER_SELLER, market: 'SA', stock: 5, unitPrice: 10);
        $this->insertReturnShipment(id: 41, sellerId: self::SELLER, orderId: 101, productId: self::MINE);
        $this->insertReturnShipment(id: 42, sellerId: self::SELLER, orderId: 102, productId: self::OF_ANOTHER_MARKET);
        $this->insertReturnShipment(id: 43, sellerId: self::OTHER_SELLER, orderId: self::OTHER_SHOPS_ORDER, productId: self::OF_ANOTHER_SHOP);
        $this->insertLedgerEntry(sellerId: self::SELLER, currency: 'SAR', credit: 321.5, debit: 0, description: 'Mine');
        $this->insertLedgerEntry(sellerId: self::OTHER_SELLER, currency: 'SAR', credit: 987.25, debit: 0, description: 'Of the other shop');

        $this->actingAs(Seller::query()->findOrFail(self::SELLER), 'seller');
    }

    protected function tearDown(): void
    {
        foreach (['brand_claim_documents', 'brand_claims', 'product_price_changes', 'seller_pricing_policies', 'stock_movements'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->dropTheSellerCentreTables();
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_a_return_that_arrives_in_order_goes_back_on_the_shelf_and_the_menu_counts_what_is_still_open(): void
    {
        $this->get('/vendor/returns')->assertOk()->assertSee('RMA-41')->assertSee('RMA-42')->assertDontSee('RMA-43');
        $this->assertSame(2, $this->openReturns());

        $this->get('/vendor/returns/41')->assertOk()->assertSee('/vendor/returns/41/receive');
        $this->post('/vendor/returns/41/in-transit', ['carrier' => 'A van', 'tracking_number' => 'T-1'])->assertSessionHas('success');
        $this->post('/vendor/returns/41/receive', ['is_fit_for_sale' => 1])->assertSessionHas('success');

        $this->assertSame('restocked', DB::table('return_shipments')->where('id', 41)->value('status'));
        $this->assertSame(6, (int) DB::table('products')->where('id', self::MINE)->value('current_stock'));
        $this->get('/vendor/returns')->assertOk()->assertDontSee('RMA-41')->assertSee('RMA-42');
        $this->get('/vendor/returns?ids=41')->assertOk()->assertSee('RMA-41')->assertDontSee('RMA-42');
        $this->assertSame(1, $this->openReturns());
    }

    public function test_nothing_goes_on_the_shelf_before_somebody_says_whether_it_can_be_sold(): void
    {
        $this->post('/vendor/returns/41/receive')->assertSessionHasErrors('is_fit_for_sale');
        $this->assertSame('authorized', DB::table('return_shipments')->where('id', 41)->value('status'));

        $this->post('/vendor/returns/41/receive', ['is_fit_for_sale' => 0])->assertSessionHas('success');
        $this->assertSame('received', DB::table('return_shipments')->where('id', 41)->value('status'));
        $this->assertSame(5, (int) DB::table('products')->where('id', self::MINE)->value('current_stock'));

        $this->post('/vendor/returns/42/reject')->assertSessionHasErrors('reason');
        $this->post('/vendor/returns/42/reject', ['reason' => 'Worn'])->assertSessionHas('success');
        $this->assertSame('rejected', DB::table('return_shipments')->where('id', 42)->value('status'));
    }

    public function test_the_statement_and_its_file_hold_the_own_account_alone(): void
    {
        $this->get('/vendor/finance/statements')->assertOk()->assertSee('Mine')->assertDontSee('Of the other shop');
        $this->get('/vendor/finance/statements?entry_type=refund')->assertOk()->assertDontSee('Mine');

        $file = $this->get('/vendor/finance/statements/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('321.5', $file);
        $this->assertStringNotContainsString('987.25', $file);
        $this->get('/vendor/finance/reconciliation')->assertOk();
        $this->get('/vendor/finance/fees?unit_price=100&quantity=2')->assertOk()->assertSee('200');
        $this->get('/vendor/finance/fees?product_id=' . self::OF_ANOTHER_SHOP)->assertOk()->assertDontSee('Product ' . self::OF_ANOTHER_SHOP);
    }

    public function test_a_brand_is_claimed_with_a_paper_and_sent(): void
    {
        Storage::fake('local');
        $this->post('/vendor/brands', ['brand_id' => 5, 'claim_type' => 'owner', 'statement' => 'It is ours'])->assertSessionHas('success');
        $claim = DB::table('brand_claims')->where('seller_id', self::SELLER)->value('id');
        $this->post("/vendor/brands/{$claim}/submit")->assertSessionHas('error');

        $this->post("/vendor/brands/{$claim}/documents", ['document_type' => 'invoice', 'file' => UploadedFile::fake()->create('paper.exe', 5)])->assertSessionHasErrors('file');
        $this->post("/vendor/brands/{$claim}/documents", ['document_type' => 'invoice', 'file' => UploadedFile::fake()->create('paper.pdf', 5, 'application/pdf')])->assertSessionHas('success');
        $paper = DB::table('brand_claim_documents')->value('id');
        $this->get('/vendor/brands')->assertOk()->assertSee('paper.pdf')->assertSee("/vendor/brands/{$claim}/submit");
        $this->get("/vendor/brands/{$claim}/documents/{$paper}")->assertOk();

        $this->post("/vendor/brands/{$claim}/submit")->assertSessionHas('success');
        $this->assertSame('submitted', DB::table('brand_claims')->where('id', $claim)->value('status'));

        $this->actingAs(Seller::query()->findOrFail(self::OTHER_SELLER), 'seller');
        $this->get('/vendor/brands')->assertOk()->assertDontSee('paper.pdf');
        $this->get("/vendor/brands/{$claim}/documents/{$paper}")->assertNotFound();
        $this->delete("/vendor/brands/{$claim}/documents/{$paper}")->assertNotFound();
        $this->post("/vendor/brands/{$claim}/withdraw")->assertNotFound();
        $this->assertSame('submitted', DB::table('brand_claims')->where('id', $claim)->value('status'));
    }

    public function test_the_floor_of_the_prices_is_kept_and_the_history_is_of_the_own_goods(): void
    {
        foreach ([self::MINE => 'My reason', self::OF_ANOTHER_SHOP => 'Their reason'] as $product => $reason) {
            DB::table('product_price_changes')->insert(['product_id' => $product, 'seller_id' => self::SELLER, 'previous_price' => 10, 'new_price' => 12, 'source' => 'seller_ui', 'reason' => $reason, 'created_at' => now()]);
        }

        $this->put('/vendor/pricing', ['min_margin_percent' => 20, 'enforce' => 1])->assertSessionHas('success');
        $this->assertSame([self::SELLER], DB::table('seller_pricing_policies')->pluck('seller_id')->map('intval')->all());
        $this->get('/vendor/pricing')->assertOk()->assertSee('value="20', escape: false);
        $this->get('/vendor/pricing/history')->assertOk()->assertSee('My reason')->assertDontSee('Their reason');
    }

    public function test_a_change_of_many_goods_is_read_by_the_shop_that_asked_for_it(): void
    {
        $this->insertBulkJob(id: 61, sellerId: self::SELLER, productIds: [self::MINE]);
        $this->insertBulkJob(id: 62, sellerId: self::OTHER_SELLER, productIds: [self::OF_ANOTHER_SHOP]);

        $this->get('/vendor/bulk-jobs')->assertOk()->assertSee('/vendor/bulk-jobs/61')->assertDontSee('/vendor/bulk-jobs/62');
        $this->get('/vendor/bulk-jobs/61')->assertOk();
        $this->get('/vendor/bulk-jobs/62')->assertNotFound();
    }

    /** @return array<string, array{string, string}> */
    public static function whatIsDoneToAReturn(): array
    {
        return ['read' => ['get', ''], 'on its way' => ['post', '/in-transit'], 'received' => ['post', '/receive'], 'refused' => ['post', '/reject']];
    }

    #[DataProvider('whatIsDoneToAReturn')]
    public function test_the_return_of_another_shop_does_not_exist(string $method, string $way): void
    {
        $this->{$method}('/vendor/returns/43' . $way, ['is_fit_for_sale' => 1, 'reason' => 'Mine now'])->assertNotFound();
        $this->assertSame('authorized', DB::table('return_shipments')->where('id', 43)->value('status'));
    }

    /** @return array<string, array{string, string, string}> */
    public static function rights(): array
    {
        return [
            'returns are read' => ['get', 'returns', 'orders.view'],
            'returns are received' => ['post', 'returns/41/receive', 'orders.manage'],
            'the statement' => ['get', 'finance/statements', 'finance.view'],
            'its file' => ['get', 'finance/statements/export', 'finance.view'],
            'reconciliation' => ['get', 'finance/reconciliation', 'finance.view'],
            'fees' => ['get', 'finance/fees', 'finance.view'],
            'brands are read' => ['get', 'brands', 'products.view'],
            'brands are claimed' => ['post', 'brands', 'products.manage'],
            'the floor is read' => ['get', 'pricing', 'products.view'],
            'the floor is set' => ['put', 'pricing', 'products.manage'],
            'the history' => ['get', 'pricing/history', 'products.view'],
            'bulk changes' => ['get', 'bulk-jobs', 'products.view'],
        ];
    }

    #[DataProvider('rights')]
    public function test_an_employee_needs_the_right_the_app_asks_for(string $method, string $page, string $right): void
    {
        $others = array_values(array_diff(['orders.view', 'finance.view', 'products.view', 'reviews.view'], [$right]));
        $this->workAs(permissions: $others)->{$method . 'Json'}("/vendor/{$page}")->assertForbidden();

        $answer = $this->workAs(permissions: [$right])->{$method . 'Json'}("/vendor/{$page}");
        $this->assertContains($answer->getStatusCode(), [200, 302, 422], "{$page} with {$right}");
    }

    public function test_an_employee_of_one_market_sees_and_touches_that_market_alone(): void
    {
        $this->switchMarketScopesOn();
        $this->insertBulkJob(id: 61, sellerId: self::SELLER, productIds: [self::OF_ANOTHER_MARKET]);
        DB::table('product_price_changes')->insert(['product_id' => self::OF_ANOTHER_MARKET, 'seller_id' => self::SELLER, 'previous_price' => 10, 'new_price' => 12, 'source' => 'seller_ui', 'reason' => 'Elsewhere', 'created_at' => now()]);
        $this->workAs(permissions: ['orders.manage', 'orders.view', 'products.view', 'products.manage'], market: 'SA');

        $this->get('/vendor/orders')->assertOk()->assertSee('/vendor/orders/101')->assertDontSee('/vendor/orders/102');
        $this->get('/vendor/returns')->assertOk()->assertSee('RMA-41')->assertDontSee('RMA-42');
        $this->get('/vendor/returns/42')->assertNotFound();
        $this->post('/vendor/returns/42/reject', ['reason' => 'Not mine'])->assertNotFound();
        $this->post('/vendor/orders/returned-goods/42/receive', ['is_fit_for_sale' => 1]);
        $this->assertSame('authorized', DB::table('return_shipments')->where('id', 42)->value('status'), 'from the page of the order');
        $this->get('/vendor/bulk-jobs/61')->assertNotFound();
        $this->get('/vendor/pricing/history')->assertOk()->assertDontSee('Elsewhere');
        $this->put('/vendor/pricing', ['min_price' => 1]);
        $this->assertSame(0, DB::table('seller_pricing_policies')->count());
    }

    private function openReturns(): int
    {
        Counts::forget(self::SELLER);

        return app(Counts::class)->for(SellerPrincipal::owner(seller: Seller::query()->findOrFail(self::SELLER)))['returns_open'] ?? 0;
    }

    /** @param list<string> $permissions */
    private function workAs(array $permissions, ?string $market = null): static
    {
        $token = 'a-token-of-staff-' . implode('-', $permissions);
        $staffId = $this->insertStaff(sellerId: self::SELLER, roleId: $this->insertRole(self::SELLER, 'Role ' . count($permissions), $permissions), token: $token);
        if ($market !== null) {
            $this->grantMarket(sellerId: self::SELLER, market: $market, staffId: $staffId);
        }

        return $this->withSession(['seller_staff_id' => $staffId]);
    }

    private function createTheTablesOfTheBrandsAndThePrices(): void
    {
        foreach (['brand_claim_documents', 'brand_claims', 'product_price_changes', 'seller_pricing_policies', 'stock_movements', 'brands'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('brands', static function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('image')->nullable();
            $table->string('image_storage_type')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        DB::table('brands')->insert(['id' => 5, 'name' => 'A brand']);
        Schema::create('brand_claims', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('brand_id');
            $table->unsignedBigInteger('seller_id');
            $table->string('claim_type');
            $table->string('status')->default('draft');
            $table->text('statement')->nullable();
            $table->text('review_note')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            foreach (['expires_at', 'submitted_at', 'reviewed_at'] as $moment) {
                $table->timestamp($moment)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('brand_claim_documents', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('brand_claim_id');
            $table->unsignedBigInteger('seller_id');
            foreach (['document_type', 'file_path', 'original_name'] as $column) {
                $table->string($column)->nullable();
            }
            $table->string('reference')->nullable();
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });
        Schema::create('product_price_changes', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('seller_id')->nullable();
            foreach (['previous_price', 'new_price', 'previous_discount', 'new_discount'] as $figure) {
                $table->decimal($figure, 24, 3)->nullable();
            }
            foreach (['previous_discount_type', 'new_discount_type', 'source', 'reason', 'actor_type', 'actor_name'] as $word) {
                $table->string($word)->nullable();
            }
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('seller_pricing_policies', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('min_margin_percent', 8, 2)->nullable();
            $table->decimal('min_price', 24, 3)->nullable();
            $table->boolean('enforce')->default(false);
            $table->unsignedBigInteger('updated_by_staff_id')->nullable();
            $table->timestamps();
        });
        Schema::create('stock_movements', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            foreach (['type', 'reason', 'reference_type', 'created_by_type', 'note', 'variant'] as $column) {
                $table->string($column)->nullable();
            }
            $table->integer('qty_change')->default(0);
            $table->integer('balance_after')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }
}
