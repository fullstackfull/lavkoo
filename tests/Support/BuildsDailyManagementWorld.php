<?php

namespace Tests\Support;

use App\Models\ExperienceCampaign;
use App\Models\ExperiencePage;
use App\Models\InventoryLocation;
use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\ThemeManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * One market with a little of everything the daily management of the platform admin API works on (F-036, F-037, F-048): a product of the platform's own
 * with units held for an order, an order, a support issue, a banner, a coupon, an offer, a set of products, a theme with a draft and an earlier version. Built beside the world of {@see BuildsPlatformAdminWorld}, with synthetic rows only.
 */
trait BuildsDailyManagementWorld
{
    use BuildsAuditLogTable;
    use BuildsInventoryHolds;
    use BuildsPlatformStaffWorld;
    use BuildsThemeWorld;

    protected const MANAGED_MARKET = 'KW';

    protected const OWN_PRODUCT = 700;

    protected const ORDER = 7000;

    protected const BANNER = 70;

    /** What the shop's own shelf holds of the product, and how much of it is promised to an order. */
    protected const STOCK = 20;

    protected const HELD = 4;

    protected const COUPON = 80;

    protected const OFFER = 90;

    protected const PRODUCT_SET = 95;

    protected int $issue;

    protected Theme $theme;

    protected ThemeVersion $draft;

    protected ThemeSection $hero;

    protected ThemeBlock $slide;

    protected function buildDailyManagementWorld(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true]);
        $this->openEveryStorefront();
        $this->switchStorefrontThemesOn();
        $this->buildStaffCountryTable();
        $this->buildAuditLogTable();
        $this->buildManagedTables();
        $this->buildThemeWorld();
        StorefrontVisibility::flush();

        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'Saudi riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1],
            ['id' => 2, 'name' => 'Kuwaiti dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 0.082, 'status' => 1],
        ]);
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '1']);
        DB::table('categories')->insert(['id' => 5, 'name' => 'Serums', 'slug' => 'serums', 'position' => 0]);
        DB::table('products')->insert([
            'id' => self::OWN_PRODUCT, 'name' => 'Rose serum', 'slug' => 'rose-serum', 'code' => 'ROSE700', 'added_by' => 'admin', 'user_id' => 1, 'status' => 0, 'request_status' => 1,
            'details' => 'Made of roses', 'unit_price' => 5, 'discount' => 0, 'discount_type' => 'flat', 'current_stock' => self::STOCK, 'unit' => 'pc', 'minimum_order_qty' => 1, 'category_id' => 5, 'images' => json_encode([['image_name' => 'a.webp', 'storage' => 'public']]), 'thumbnail' => 'main.webp',
            'storefront_country' => self::MANAGED_MARKET, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('orders')->insert([
            'id' => self::ORDER, 'customer_id' => 1, 'is_guest' => true, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery', 'storefront_country' => self::MANAGED_MARKET,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_details')->insert(['order_id' => self::ORDER, 'product_id' => self::OWN_PRODUCT, 'qty' => 1, 'price' => 5, 'product_details' => json_encode(['product_type' => 'physical'])]);
        $this->issue = (int) DB::table('support_tickets')->insertGetId([
            'customer_id' => 1, 'subject' => 'Late', 'type' => 'delivery', 'priority' => 'medium', 'description' => 'Written by the customer', 'status' => 'open',
            'storefront_country' => self::MANAGED_MARKET, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->giveBanner(id: self::BANNER, markets: [self::MANAGED_MARKET]);
        $this->giveManagedTheme();
        $this->givePromotions();
        $this->holdStock();
    }

    private function givePromotions(): void
    {
        DB::table('coupons')->insert([
            'id' => self::COUPON, 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'inhouse', 'seller_id' => null, 'customer_id' => 0, 'title' => 'Winter', 'code' => 'WINTER5',
            'start_date' => now()->toDateString(), 'expire_date' => now()->addMonth()->toDateString(), 'min_purchase' => 5, 'max_discount' => 2, 'discount' => 5, 'discount_type' => 'percentage',
            'limit' => 1, 'storefront_country' => self::MANAGED_MARKET, 'added_by' => 'admin', 'status' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->giveOffer(id: self::OFFER, markets: [self::MANAGED_MARKET], products: [self::OWN_PRODUCT]);
        DB::table('product_collections')->insert([
            'id' => self::PRODUCT_SET, 'name' => 'Gentle care', 'slug' => 'gentle-care', 'status' => 0, 'rules' => json_encode([['field' => 'price', 'operator' => 'greater_than', 'value' => 1]]), 'sort_by' => 'newest',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @param list<string> $markets none for every market
     * @param list<int> $products
     */
    protected function giveOffer(int $id, array $markets, array $products = [], string $kind = 'flash_deal', bool $isOn = false): void
    {
        DB::table('flash_deals')->insert([
            'id' => $id, 'title' => "Offer {$id}", 'slug' => "offer-{$id}", 'deal_type' => $kind, 'status' => $isOn ? 1 : 0, 'featured' => 0, 'banner' => 'def.webp',
            'start_date' => now()->toDateString(), 'end_date' => now()->addWeek()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($products as $product) {
            DB::table('flash_deal_products')->insert(['flash_deal_id' => $id, 'product_id' => $product, 'discount' => 0, 'discount_type' => 'flat', 'created_at' => now(), 'updated_at' => now()]);
        }
        StorefrontVisibility::set(entityType: StorefrontVisibility::FLASH_DEAL, entityId: $id, countries: $markets);
    }

    private function holdStock(): void
    {
        $this->buildInventoryTables();
        (require database_path('migrations/2026_12_27_100000_add_market_and_company_to_inventory_locations.php'))->up();
        DB::table('inventory_locations')->where('id', 1)->delete();
        DB::table('inventory_locations')->insert([
            'id' => 1, 'code' => 'OWN-KW', 'name' => 'Our shelf', 'type' => InventoryLocation::TYPE_OWN, 'source_of_truth' => InventoryLocation::TRUTH_PLATFORM, 'storefront_country' => self::MANAGED_MARKET,
            'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->hold(product: self::OWN_PRODUCT, quantity: self::HELD);
    }

    /** @param list<string> $markets none for every market */
    protected function giveBanner(int $id, array $markets, string $type = 'Main Banner', bool $published = false): void
    {
        DB::table('banners')->insert([
            'id' => $id, 'title' => "Banner {$id}", 'banner_type' => $type, 'theme' => theme_root_path(), 'published' => $published, 'resource_type' => 'custom', 'url' => 'https://example.test/offer',
            'photo' => 'old-picture.webp', 'created_at' => now(), 'updated_at' => now(),
        ]);
        StorefrontVisibility::set(entityType: StorefrontVisibility::BANNER, entityId: $id, countries: $markets);
    }

    protected function giveManagedTheme(): void
    {
        $this->theme = $this->giveTheme(name: 'Kuwait look', country: self::MANAGED_MARKET, active: true);
        foreach (ExperiencePage::SYSTEM_SLUGS as $slug) {
            ExperiencePage::query()->create(['theme_id' => $this->theme->id, 'slug' => $slug, 'title' => $slug, 'kind' => ExperiencePage::KIND_SYSTEM, 'is_enabled' => true]);
        }
        $published = $this->givePublishedVersion(theme: $this->theme, revision: 1, spacerHeight: 40);
        $published->update(['settings' => ['experience' => ['preset' => 'forest']]]);
        $hero = ThemeSection::query()->create(['theme_version_id' => $published->id, 'page' => 'home', 'type' => 'hero_banner', 'sort_order' => 2, 'settings' => []]);
        ThemeBlock::query()->create(['theme_section_id' => $hero->id, 'type' => 'slide', 'sort_order' => 1, 'settings' => ['title' => 'Glow']]);

        $this->draft = app(ThemeManager::class)->createDraftFrom(source: $published->refresh());
        $this->hero = ThemeSection::query()->where('theme_version_id', $this->draft->id)->where('type', 'hero_banner')->firstOrFail();
        $this->slide = $this->hero->blocks()->firstOrFail();
    }

    /** The market as it is before it has a theme of its own. */
    protected function takeTheManagedThemeAway(): void
    {
        $versions = ThemeVersion::query()->where('theme_id', $this->theme->id)->pluck('id');
        $sections = ThemeSection::query()->whereIn('theme_version_id', $versions)->pluck('id');
        DB::table('theme_blocks')->whereIn('theme_section_id', $sections)->delete();
        DB::table('theme_sections')->whereIn('id', $sections)->delete();
        DB::table('theme_versions')->whereIn('id', $versions)->delete();
        DB::table('experience_pages')->where('theme_id', $this->theme->id)->delete();
        DB::table('themes')->where('id', $this->theme->id)->delete();
    }

    /** The id each route of a row is asked about, or the one a walk uses for the rest. */
    protected function rowBehind(string $route, string $otherwise): string
    {
        return (string) match (true) {
            str_starts_with($route, 'platform_admin.own_products.') => self::OWN_PRODUCT,
            str_starts_with($route, 'platform_admin.coupons.') => self::COUPON,
            str_starts_with($route, 'platform_admin.offers.') => self::OFFER,
            str_starts_with($route, 'platform_admin.product_sets.') => self::PRODUCT_SET,
            Str::startsWith($route, ['platform_admin.order_steps.', 'platform_admin.order_delivery.', 'platform_admin.order_cancellation.', 'platform_admin.order_rider.', 'platform_admin.offline_payment.']) => self::ORDER,
            str_starts_with($route, 'platform_admin.customer_answers.') => $this->issue,
            str_starts_with($route, 'platform_admin.theme_section.') => $this->hero->id,
            default => $otherwise,
        };
    }

    private function buildManagedTables(): void
    {
        $this->widen(table: 'products', columns: [
            'bought_together_ids', 'preview_file', 'preview_file_storage_type', 'digital_file_ready_storage_type', 'meta_description', 'meta_image', 'denied_note', 'refundable', 'free_shipping', 'discount', 'discount_type', 'unit', 'minimum_order_qty', 'sub_category_id', 'sub_sub_category_id', 'variation', 'category_ids',
        ]);
        $this->widen(table: 'reviews', columns: ['rating', 'comment']);
        $this->widen(table: 'categories', columns: ['priority', 'home_status', 'icon']);
        $this->widen(table: 'orders', columns: ['delivery_man_id', 'edit_due_amount', 'edit_return_amount', 'cause', 'third_party_delivery_tracking_id', 'storefront_country', 'currency_code', 'transaction_ref']);
        $this->widen(table: 'order_details', columns: ['is_stock_decreased', 'refund_started_at', 'digital_file_after_sell']);

        foreach (['banners', 'coupons', 'experience_campaigns', 'product_seos', 'tags', 'product_tag', 'theme_assets', 'order_edit_histories', 'users', 'delivery_men', 'order_status_histories', 'order_transactions', 'brands',
            'flash_deals', 'flash_deal_products', 'product_collections', 'product_price_changes', 'stock_movements', 'digital_product_variations', 'stock_clearance_products', 'stock_clearance_setups', 'seo_meta_info'] as $table) {
            Schema::dropIfExists($table);
        }
        $this->tableOf('banners', ['theme', 'photo', 'mobile_photo', 'url', 'title', 'sub_title', 'button_text', 'background_color', 'layout', 'priority', 'resource_type', 'resource_id', 'banner_type'], static function (Blueprint $table): void {
            $table->boolean('published')->default(true);
        });
        $this->tableOf('coupons', [
            'coupon_type', 'coupon_bearer', 'seller_id', 'customer_id', 'title', 'code', 'start_date', 'expire_date', 'min_purchase', 'max_discount', 'discount', 'discount_type', 'limit', 'storefront_country',
        ], static function (Blueprint $table): void {
            $table->string('added_by')->default('admin');
            $table->boolean('status')->default(true);
        });
        $this->tableOf('experience_campaigns', ['name', 'page', 'starts_at', 'ends_at', 'overrides'], static function (Blueprint $table): void {
            $table->string('status')->default(ExperienceCampaign::STATUS_DRAFT);
            $table->integer('priority')->default(0);
        });
        $this->tableOf('flash_deals', ['title', 'slug', 'start_date', 'end_date', 'background_color', 'text_color', 'banner', 'deal_type', 'product_id'], static function (Blueprint $table): void {
            $table->boolean('status')->default(false);
            $table->boolean('featured')->default(false);
        });
        $this->tableOf('flash_deal_products', ['discount', 'discount_type'], static function (Blueprint $table): void {
            $table->unsignedBigInteger('flash_deal_id');
            $table->unsignedBigInteger('product_id');
        });
        $this->tableOf('product_metrics', ['product_id']);
        $this->tableOf('product_collections', ['name', 'slug', 'rules', 'sort_by', 'merchandising'], static function (Blueprint $table): void {
            $table->boolean('status')->default(true);
        });
        $this->tableOf('product_price_changes', ['product_id', 'seller_id', 'previous_price', 'new_price', 'previous_discount', 'new_discount', 'previous_discount_type', 'new_discount_type', 'source', 'reason', 'actor_type', 'actor_id', 'actor_name']);
        $this->tableOf('stock_movements', ['product_id', 'seller_id', 'type', 'qty_change', 'balance_after', 'reason', 'reference_type', 'reference_id', 'note', 'created_by', 'created_by_type']);
        $this->tableOf('digital_product_variations', ['product_id', 'variant_key', 'sku', 'price', 'file']);
        $this->tableOf('stock_clearance_setups', ['setup_by', 'user_id', 'shop_id', 'is_active', 'discount_type', 'discount_amount']);
        $this->tableOf('stock_clearance_products', ['added_by', 'product_id', 'user_id', 'shop_id', 'setup_id', 'is_active', 'discount_type', 'discount_amount']);
        $this->tableOf('seo_meta_info', ['seoable_type', 'seoable_id', 'title', 'description', 'image']);
        $this->tableOf('product_seos', [
            'product_id', 'title', 'description', 'index', 'no_follow', 'no_image_index', 'no_archive', 'no_snippet', 'max_snippet', 'max_snippet_value', 'max_video_preview', 'max_video_preview_value',
            'max_image_preview', 'max_image_preview_value', 'image',
        ]);
        $this->tableOf('brands', ['name', 'slug', 'image', 'status']);
        $this->tableOf('tags', ['tag', 'visit_count']);
        $this->tableOf('product_tag', ['product_id', 'tag_id']);
        $this->tableOf('theme_assets', ['theme_id', 'label', 'path', 'disk', 'mime_type', 'size_bytes', 'uploaded_by_type', 'uploaded_by_id']);
        $this->tableOf('order_edit_histories', ['order_id', 'order_due_amount', 'order_return_amount', 'order_due_payment_method', 'order_due_payment_status', 'order_return_payment_status']);
        $this->tableOf('users', ['f_name', 'l_name', 'email', 'phone', 'cm_firebase_token', 'app_language']);
        $this->tableOf('delivery_men', ['seller_id', 'is_active', 'f_name', 'l_name', 'fcm_token', 'app_language']);
        $this->widen(table: 'orders', columns: ['seller_id', 'seller_is', 'shipping_responsibility', 'delivery_type', 'payment_note']);
        $this->widen(table: 'support_tickets', columns: ['attachment']);
        Schema::hasTable('offline_payments') || $this->tableOf('offline_payments', ['order_id', 'payment_info']);
        Schema::hasTable('support_ticket_convs') || $this->tableOf('support_ticket_convs', ['support_ticket_id', 'admin_id', 'customer_message', 'admin_message', 'position', 'attachment']);
        $this->tableOf('order_status_histories', ['order_id', 'user_id', 'user_type', 'status', 'cause']);
        $this->tableOf('order_transactions', ['order_id', 'status', 'seller_is', 'seller_id', 'customer_id', 'transaction_id']);
        Schema::dropIfExists('storefront_entity_visibility');
        (require database_path('migrations/2026_12_08_100000_create_storefront_entity_visibility_table.php'))->up();
    }

    /** @param list<string> $columns */
    private function widen(string $table, array $columns): void
    {
        Schema::table($table, static function (Blueprint $definition) use ($table, $columns): void {
            foreach ($columns as $column) {
                Schema::hasColumn($table, $column) || $definition->text($column)->nullable();
            }
        });
    }

    /** @param list<string> $columns */
    private function tableOf(string $name, array $columns, ?callable $also = null): void
    {
        Schema::create($name, static function (Blueprint $table) use ($columns, $also): void {
            $table->id();
            foreach ($columns as $column) {
                $table->text($column)->nullable();
            }
            $also === null || $also($table);
            $table->timestamps();
        });
    }
}
