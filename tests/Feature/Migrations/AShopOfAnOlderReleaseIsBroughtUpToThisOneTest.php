<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Structure\TheInstallation;
use Tests\TestCase;

/**
 * One shop of the family was installed from the release before the others. The ten migrations of the releases between were not in its tree, because no other shop ever ran
 * them, and the code of today reads what they add. They run there now, and pass over a shop that has it already, whether or not its list of migrations says so.
 */
class AShopOfAnOlderReleaseIsBroughtUpToThisOneTest extends TestCase
{
    private const ONE_ROW_FOR_A_SUBJECT = '2026_03_29_140000_add_unique_index_to_seo_meta_info_table';

    /** The migrations of the releases between, each with what it adds. */
    private const BETWEEN = [
        self::ONE_ROW_FOR_A_SUBJECT => [],
        '2026_04_04_000001_add_customer_generate_limit_to_ai_settings_table' => ['ai_settings.customer_generate_limit'],
        '2026_04_04_120000_add_auction_home_status_to_categories_table' => ['categories.auction_home_status'],
        '2026_04_16_100020_add_added_by_index_to_products_table' => [],
        '2026_04_28_000001_add_vendor_customer_status_to_withdrawal_methods_table' => ['withdrawal_methods.vendor_status', 'withdrawal_methods.customer_status'],
        '2026_05_05_000001_add_active_scope_indexes_to_products_sellers_brands_table' => [],
        '2026_05_07_152641_add_cm_firebase_token_web_to_users_table' => ['users.cm_firebase_token_web'],
        '2026_05_10_000001_add_cm_firebase_token_web_to_sellers_table' => ['sellers.cm_firebase_token_web'],
        '2026_05_17_120000_add_tax_for_column_to_tax_tables' => ['taxables.tax_for', 'order_taxes.tax_for'],
        '2026_06_08_000001_add_customer_image_upload_limit_to_ai_settings_table' => ['ai_settings.customer_image_upload_limit'],
    ];

    private const KEYS = ['products' => ['idx_products_added_by', 'idx_products_type_status_request', 'idx_products_user_id'], 'sellers' => ['idx_sellers_status'], 'brands' => ['idx_brands_status']];

    protected function tearDown(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            Schema::dropAllTables();
        }

        parent::tearDown();
    }

    public function test_it_gets_what_the_releases_between_added(): void
    {
        TheInstallation::ofTheFamily()->without(migrations: array_keys(self::BETWEEN), columns: array_merge(...array_values(self::BETWEEN)))->migrated();

        $this->assertHasAllOfIt();
    }

    public function test_a_shop_that_has_it_and_does_not_say_so_is_passed_over(): void
    {
        TheInstallation::ofTheFamily()->without(migrations: array_keys(self::BETWEEN))->migrated();

        $this->assertHasAllOfIt();
    }

    public function test_the_row_a_page_reads_is_the_one_that_stays(): void
    {
        Schema::dropIfExists('seo_meta_info');
        Schema::create('seo_meta_info', static function (Blueprint $table): void {
            $table->id();
            $table->string('seoable_type');
            $table->unsignedBigInteger('seoable_id');
            $table->string('title')->nullable();
        });
        foreach ([['Product', 1, 'read'], ['Brand', 1, 'read'], ['Product', 1, 'never read'], ['Product', 2, 'read'], ['Product', 1, 'never read'], ['Brand', 1, 'never read']] as [$type, $id, $title]) {
            DB::table('seo_meta_info')->insert(['seoable_type' => $type, 'seoable_id' => $id, 'title' => $title]);
        }

        $file = require database_path('migrations/' . self::ONE_ROW_FOR_A_SUBJECT . '.php');
        $file->up();
        $file->up();

        $this->assertSame([1 => 'read', 2 => 'read', 4 => 'read'], DB::table('seo_meta_info')->orderBy('id')->pluck('title', 'id')->all());
        $this->assertTrue(Schema::hasIndex('seo_meta_info', ['seoable_type', 'seoable_id'], 'unique'));
    }

    private function assertHasAllOfIt(): void
    {
        $missing = [];
        foreach (array_merge(...array_values(self::BETWEEN)) as $column) {
            [$table, $name] = explode('.', $column);
            if (!Schema::hasColumn($table, $name)) {
                $missing[] = $column;
            }
        }
        foreach (self::KEYS as $table => $names) {
            array_push($missing, ...array_diff($names, Schema::getIndexListing($table)));
        }

        $this->assertSame([], $missing);
        $this->assertSame([], array_values(array_diff(array_keys(self::BETWEEN), DB::table('migrations')->pluck('migration')->all())));
    }
}
