<?php

namespace Tests\Support;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Providers\AppServiceProvider;
use App\Services\Storefront\StorefrontCatalog;
use CreateGuestUsersTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use ReflectionProperty;

/**
 * The website as a visitor opens it: the real route table, the real middleware, the real controllers and the real pages in their REAL shell, over
 * the tables such a page reads. Every other fixture that renders a page renders it in a stand-in shell, and a stand-in cannot say what is in a
 * page's head: the canonical link is written by the shell's own partial, after whatever the page pushed.
 *
 * What the shell is handed is not made up here either. `AppServiceProvider` builds it when a WEB request boots, which a test process never does, so
 * {@see bootTheWebsite()} runs that very boot, the way {@see \Tests\Feature\Security\StorefrontCacheFillTest} does, and fails when the boot could
 * not read something, because a boot that stopped half way would hand every page an array with half its keys.
 *
 * The tables are the catalogue's ({@see BuildsProductCatalog}), the blog's ({@see BuildsBlogSchema}), the coupons and orders the home page counts
 * ({@see BuildsStorefrontCouponWorld}) and the shipped migrations'; the few no migration creates are declared as the fixtures that already build
 * them declare them. The help page is the one page this cannot open on SQLite: it asks a setting's JSON, and there the engine answers through a
 * table function the guard over undeclared columns takes for a column ({@see RefusesASilentColumnRead}).
 */
trait OpensRealWebsitePages
{
    use BuildsBlogSchema;
    use BuildsProductCatalog;
    use BuildsStorefrontCouponWorld;
    use KeepsTranslateOffLanguageFiles;

    /** The tables a page reads that a migration of this repository creates, in the order the columns need. */
    private const MIGRATIONS_OF_A_WEBSITE_PAGE = [
        'guest_users' => ['2023_08_12_215346_create_guest_users_table'],
        'robots_meta_contents' => ['2024_06_10_174952_create_robots_meta_contents_table', '2027_02_09_100000_add_storefront_country_to_robots_meta_contents_table'],
        'login_setups' => ['2024_07_31_133306_create_login_setups_table'],
        'analytic_scripts' => ['2024_11_04_162929_create_analytic_scripts_table'],
        'business_pages' => ['2025_03_08_201607_create_business_pages_table'],
        'attachments' => ['2025_03_08_204555_create_attachments_table'],
    ];

    private const TABLES_NO_MIGRATION_CREATES = ['addon_settings', 'social_medias', 'deal_of_the_days'];

    protected function buildTheWebsite(): void
    {
        $this->dropTheWebsite();
        $this->buildCatalogTables();
        $this->buildBlogSchema();
        $this->buildStorefrontCouponWorld();

        // The home page counts the orders of the platform's own shop, which nothing about a coupon has to.
        Schema::table('orders', static fn (Blueprint $table) => $table->string('seller_is')->nullable());
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        StorefrontCatalog::flush();

        foreach (array_merge(...array_values(self::MIGRATIONS_OF_A_WEBSITE_PAGE)) as $migration) {
            $this->shippedMigration($migration)->up();
        }
        $this->createTheTablesNoMigrationCreates();
        $this->installTheStore();
    }

    protected function dropTheWebsite(): void
    {
        $this->dropBlogSchema();
        $this->dropStorefrontCouponWorld();

        foreach ([...self::CATALOG_TABLES, ...array_keys(self::MIGRATIONS_OF_A_WEBSITE_PAGE), ...self::TABLES_NO_MIGRATION_CREATES] as $table) {
            Schema::dropIfExists($table);
        }
        StorefrontCatalog::flush();
    }

    /**
     * What every page is handed, built by the application's own boot for a web request. To be called when the world is complete, because the boot
     * reads it; the console flag goes back up at once, since the framework asks the same flag whether a request of a test may skip the CSRF check.
     *
     * The visitor then reads the shop in a language that has no files. A page asks for some two hundred texts and each of them reads the two files
     * of its language, so this is nine tenths of the time a page takes, and an unknown text would be written into the tracked files. A test about a
     * language chooses one, as a visitor does.
     */
    protected function bootTheWebsite(): void
    {
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::addLocation(resource_path('themes/default'));
        $this->withoutMiddleware([ActivationCheckMiddleware::class]);
        Http::preventStrayRequests();
        Cache::flush();

        $said = [];
        Log::listen(static function (MessageLogged $event) use (&$said): void {
            $said[] = $event->message;
        });

        $console = new ReflectionProperty($this->app, 'isRunningInConsole');
        $wasRunningInConsole = $console->getValue($this->app);
        $console->setValue($this->app, false);
        $this->app->instance('request', Request::create('/'));
        Facade::clearResolvedInstance('request');

        try {
            (new AppServiceProvider($this->app))->boot();
        } finally {
            $console->setValue($this->app, $wasRunningInConsole);
        }

        $this->assertSame([], $said, 'the website could not boot over the tables of this test, so its pages would be handed half of what they read');
        $this->keepTranslateOffLanguageFiles();
    }

    private function shippedMigration(string $name): Migration
    {
        $path = database_path("migrations/{$name}.php");

        if ($name === '2023_08_12_215346_create_guest_users_table') {
            require_once $path;

            return new CreateGuestUsersTable();
        }

        return require $path;
    }

    private function createTheTablesNoMigrationCreates(): void
    {
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
        Schema::create('social_medias', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('link')->nullable();
            $table->string('icon')->nullable();
            $table->boolean('active_status')->default(true);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });
        Schema::create('deal_of_the_days', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->decimal('discount', 40, 20)->default(0);
            $table->string('discount_type')->default('flat');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
    }

    /** The settings, the currency and the shop of its own that the installer leaves behind, which every page reads and none can do without. */
    private function installTheStore(): void
    {
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('shops')->insert(['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'Lavkoo', 'slug' => 'lavkoo']);

        foreach ([
            'currency_model' => 'single_currency',
            'system_default_currency' => '1',
            'decimal_point_settings' => '2',
            'currency_symbol_position' => 'left',
            'business_mode' => 'multi',
            'product_brand' => '1',
            'digital_product' => '0',
            'company_name' => 'Lavkoo',
            'guest_checkout' => '1',
            'blog_feature_active_status' => '1',
            'colors' => ['primary' => '#1455ac', 'secondary' => '#f5b301', 'primary_light' => '#cfdfe2', 'panel-sidebar' => '#073b74'],
            'language' => [
                ['id' => 1, 'name' => 'english', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true],
                ['id' => 2, 'name' => 'Arabic', 'direction' => 'rtl', 'code' => 'sa', 'status' => 1, 'default' => false],
            ],
        ] as $type => $value) {
            $this->setBusinessSetting(type: $type, value: $value);
        }
    }
}
