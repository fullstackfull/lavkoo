<?php

namespace Tests\Feature\Marketplace;

use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\RestAPI\v2\seller\ProductController as SellerApiV2ProductController;
use App\Http\Controllers\RestAPI\v3\seller\ProductController as SellerApiV3ProductController;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerAutomationAction;
use App\Services\Marketplace\ProductModerationService;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\SellerAutomation\Actions\PublishListingAction;
use App\Services\SellerAutomation\AutomationEngine;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Security\VendorPanelTestCase;
use Tests\Support\BuildsAuditLogTable;

/**
 * A product the platform took off sale stays off whichever way its shop tries to show it, the shop is told why, and the administration puts it back.
 */
class ASuspendedProductIsPutBackByThePlatformAloneTest extends VendorPanelTestCase
{
    use BuildsAuditLogTable;

    private const TOKEN = 'a-token-of-a-shop-that-is-longer-than-thirty-letters';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildAuditLogTable();
        Schema::table('sellers', static fn (Blueprint $table) => $table->text('auth_token')->nullable());
        DB::table('sellers')->where('id', self::SELLER)->update(['auth_token' => self::TOKEN]);
        if (!Schema::hasTable('product_moderation_events')) {
            (require database_path('installation-tables/2026_08_09_500003_create_product_moderation_events_table.php'))->up();
        }
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2027_03_31_100100_a_product_says_that_the_platform_suspended_it.php');
    }

    private function theAdministrationSuspends(int $productId = self::OWN_PRODUCT): void
    {
        $this->migration()->up();
        app(ProductModerationService::class)->suspend(productId: $productId, reasonCodes: ['invalid_claims'], note: 'It claims to heal.');
    }

    private function isOnSale(int $productId = self::OWN_PRODUCT): bool
    {
        return (int) DB::table('products')->where('id', $productId)->value('status') === 1;
    }

    /** @return array<string, array{string}> */
    public static function waysOfAShop(): array
    {
        return [
            'the switch of the panel' => ['panel'], 'the older app' => ['v2'], 'the app' => ['v3'], 'a rule of its own' => ['rule'], 'taking a rule back' => ['undo'],
            'a write of its product by any code' => ['model'],
        ];
    }

    /** @return string|null what the shop is told */
    private function theShopShowsItsProductBy(string $way): ?string
    {
        $seller = Seller::findOrFail(self::SELLER);
        $sent = ['id' => self::OWN_PRODUCT, 'status' => 1];
        if ($way === 'model') {
            Product::findOrFail(self::OWN_PRODUCT)->update(['status' => 1]);

            return null;
        }
        $byTheApp = Request::create('/', 'PUT', $sent, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN]);
        $byTheApp->merge(['seller' => $seller]);

        return match ($way) {
            'panel' => $this->signInAs(self::SELLER)->postJson('/vendor/products/status-update', $sent)->assertOk()->json('message'),
            'v2' => app(SellerApiV2ProductController::class)->status_update($byTheApp)->getData(true)['message'] ?? null,
            'v3' => app(SellerApiV3ProductController::class)->status_update($byTheApp)->getData(true)['message'] ?? null,
            'rule' => app(PublishListingAction::class)->apply(subject: Product::findOrFail(self::OWN_PRODUCT), settings: [], principal: SellerPrincipal::owner($seller))['reason'] ?? null,
            'undo' => app(AutomationEngine::class)->revert(record: $this->aRuleThatHidTheProduct(), principal: SellerPrincipal::owner($seller))['reason'] ?? null,
        };
    }

    private function aRuleThatHidTheProduct(): SellerAutomationAction
    {
        return new class(['action' => 'hide_listing', 'subject_type' => SellerAutomationAction::SUBJECT_PRODUCT, 'subject_id' => self::OWN_PRODUCT, 'before' => ['status' => 1], 'after' => ['status' => 0]]) extends SellerAutomationAction {
            protected $guarded = [];

            public function isRevertible(): bool
            {
                return true;
            }

            public function save(array $options = []): bool
            {
                return true;
            }
        };
    }

    #[DataProvider('waysOfAShop')]
    public function test_a_shop_cannot_show_a_product_the_platform_suspended(string $way): void
    {
        $this->theAdministrationSuspends();
        $this->assertFalse($this->isOnSale());

        $said = $this->theShopShowsItsProductBy($way);

        $this->assertFalse($this->isOnSale());
        if (in_array($way, ['panel', 'v2', 'v3'], true)) {
            $this->assertSame(translate('the_administration_suspended_this_product_and_only_it_can_put_it_back_on_sale') . ' (' . translate('invalid_claims') . ' - It claims to heal.)', $said);
        }
        if (in_array($way, ['rule', 'undo'], true)) {
            $this->assertSame('automation_reason_suspended_by_the_platform', $said);
        }
    }

    #[DataProvider('waysOfAShop')]
    public function test_a_shop_still_shows_a_product_it_hid_itself(string $way): void
    {
        $this->migration()->up();
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['status' => 0]);

        $this->theShopShowsItsProductBy($way);

        $this->assertTrue($this->isOnSale());
    }

    public function test_a_shop_that_has_not_migrated_yet_works_as_before(): void
    {
        app(ProductModerationService::class)->suspend(productId: self::OWN_PRODUCT);
        $this->assertFalse($this->isOnSale());

        $this->signInAs(self::SELLER)->postJson('/vendor/products/status-update', ['id' => self::OWN_PRODUCT, 'status' => 1])->assertJson(['success' => 1]);
        $this->assertTrue($this->isOnSale());
    }

    public function test_the_administration_puts_it_back_with_its_own_switch_and_the_shop_may_use_its_own_again(): void
    {
        $this->theAdministrationSuspends();

        $answer = app(AdminProductController::class)->updateStatus(new Request(['id' => self::OWN_PRODUCT, 'status' => 1]))->getData(true);

        $this->assertSame([1, true], [$answer['status'], $this->isOnSale()]);
        $this->assertSame(['suspended', 'suspension_lifted'], DB::table('product_moderation_events')->orderBy('id')->pluck('action')->all());
        $this->assertSame(['product.suspended', 'product.suspension_lifted'], DB::table('audit_logs')->orderBy('id')->pluck('action')->all());

        foreach ([0, 1] as $status) {
            $this->signInAs(self::SELLER)->postJson('/vendor/products/status-update', ['id' => self::OWN_PRODUCT, 'status' => $status])->assertJson(['success' => 1]);
        }
        $this->assertTrue($this->isOnSale());
    }

    public function test_an_approval_ends_a_suspension_and_a_shop_may_still_hide_a_suspended_product(): void
    {
        $this->theAdministrationSuspends();
        $this->signInAs(self::SELLER)->postJson('/vendor/products/status-update', ['id' => self::OWN_PRODUCT, 'status' => 0])->assertJson(['success' => 1]);

        app(ProductModerationService::class)->approve(productId: self::OWN_PRODUCT);
        $this->signInAs(self::SELLER)->postJson('/vendor/products/status-update', ['id' => self::OWN_PRODUCT, 'status' => 1])->assertJson(['success' => 1]);

        $this->assertTrue($this->isOnSale());
    }

    public function test_the_approval_of_the_products_own_page_ends_a_suspension_too(): void
    {
        $this->theAdministrationSuspends();
        app(ProductModerationService::class)->reject(productId: self::OWN_PRODUCT);
        // The shop sends it in again.
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['request_status' => 0]);

        app(AdminProductController::class)->approveStatus(new Request(['id' => self::OWN_PRODUCT]));

        $this->assertSame(1, (int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('request_status'));
        $this->assertSame('approved', DB::table('product_moderation_events')->latest('id')->value('action'));
        $this->signInAs(self::SELLER)->postJson('/vendor/products/status-update', ['id' => self::OWN_PRODUCT, 'status' => 1])->assertJson(['success' => 1]);
        $this->assertTrue($this->isOnSale());
    }

    public function test_the_approval_of_the_products_own_page_works_without_the_table_of_decisions(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['request_status' => 0]);
        Schema::drop('product_moderation_events');

        app(AdminProductController::class)->approveStatus(new Request(['id' => self::OWN_PRODUCT]));

        $this->assertSame(1, (int) DB::table('products')->where('id', self::OWN_PRODUCT)->value('request_status'));
    }

    public function test_the_suspension_is_told_to_nobody_who_reads_the_product(): void
    {
        $this->theAdministrationSuspends();

        $this->assertArrayNotHasKey('suspended_at', Product::findOrFail(self::OWN_PRODUCT)->toArray());
    }

    public function test_the_migration_marks_what_was_suspended_before_and_is_still_off_sale(): void
    {
        $service = app(ProductModerationService::class);
        foreach ([self::OWN_PRODUCT, self::OTHER_SELLERS_PRODUCT, self::IN_HOUSE_PRODUCT] as $productId) {
            $service->suspend(productId: $productId);
        }
        $service->approve(productId: self::OTHER_SELLERS_PRODUCT);
        DB::table('products')->where('id', self::IN_HOUSE_PRODUCT)->update(['status' => 1]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame([self::OWN_PRODUCT], DB::table('products')->whereNotNull('suspended_at')->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());

        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('products', 'suspended_at'));
    }
}
