<?php

namespace Tests\Support;

use App\Models\ExperienceCampaign;
use App\Models\ExperiencePage;
use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\ThemeManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One market with a little of everything the daily management of the platform admin API works on (F-036, F-037): a product of the platform's own, an
 * order, a support issue, a banner, a theme with a draft. Built beside the world of {@see BuildsPlatformAdminWorld}, with synthetic rows only.
 */
trait BuildsDailyManagementWorld
{
    use BuildsAuditLogTable;
    use BuildsPlatformStaffWorld;
    use BuildsThemeWorld;

    protected const MANAGED_MARKET = 'KW';

    protected const OWN_PRODUCT = 700;

    protected const ORDER = 7000;

    protected const BANNER = 70;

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
            'details' => 'Made of roses', 'unit_price' => 5, 'images' => json_encode([['image_name' => 'a.webp', 'storage' => 'public']]), 'thumbnail' => 'main.webp',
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
    }

    /** @param list<string> $markets none for every market */
    protected function giveBanner(int $id, array $markets, string $type = 'Main Banner', bool $published = false): void
    {
        DB::table('banners')->insert([
            'id' => $id, 'title' => "Banner {$id}", 'banner_type' => $type, 'theme' => theme_root_path(), 'published' => $published, 'resource_type' => 'custom', 'url' => 'https://example.test/offer',
            'photo' => 'b.webp', 'created_at' => now(), 'updated_at' => now(),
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
            str_starts_with($route, 'platform_admin.order_steps.') => self::ORDER,
            str_starts_with($route, 'platform_admin.theme_section.') => $this->hero->id,
            default => $otherwise,
        };
    }

    private function buildManagedTables(): void
    {
        $this->widen(table: 'products', columns: [
            'bought_together_ids', 'preview_file', 'preview_file_storage_type', 'digital_file_ready_storage_type', 'meta_description', 'meta_image', 'denied_note', 'refundable', 'free_shipping',
        ]);
        $this->widen(table: 'reviews', columns: ['rating', 'comment']);
        $this->widen(table: 'categories', columns: ['priority', 'home_status', 'icon']);
        $this->widen(table: 'orders', columns: ['delivery_man_id', 'edit_due_amount', 'edit_return_amount', 'cause', 'third_party_delivery_tracking_id', 'storefront_country', 'currency_code', 'transaction_ref']);
        $this->widen(table: 'order_details', columns: ['is_stock_decreased', 'refund_started_at', 'digital_file_after_sell']);

        foreach (['banners', 'coupons', 'experience_campaigns', 'product_seos', 'tags', 'product_tag', 'theme_assets', 'order_edit_histories', 'users', 'delivery_men', 'order_status_histories', 'order_transactions', 'brands'] as $table) {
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
        $this->tableOf('delivery_men', ['seller_id', 'f_name', 'fcm_token', 'app_language']);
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
