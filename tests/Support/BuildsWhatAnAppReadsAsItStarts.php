<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** For a served world that a whole app is started against: what `/api/v1/config` and the first pages read, and no checkout or list needs. */
trait BuildsWhatAnAppReadsAsItStarts
{
    use BorrowsTablesOfAnotherWorld;

    /** The rows an installation is never without, and the app reads as it starts. */
    protected function addWhatTheInstallerWrites(): void
    {
        $firstPage = $this->tablesOfTheFirstPage();
        $this->borrowTheTablesOf(fn () => $firstPage->catalogue());
        $this->borrowTheTablesOf(fn () => $firstPage->offers());
        DB::table('shops')->updateOrInsert(['author_type' => 'admin'], ['seller_id' => 0, 'name' => 'The shop', 'slug' => 'the-shop', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        DB::table('admins')->insert(['id' => 1, 'name' => 'Owner', 'email' => 'owner@example.test', 'admin_role_id' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['country_code' => 'SA', 'company_name' => 'The shop', 'company_phone' => '+966500000000', 'company_email' => 'shop@example.test', 'company_fav_icon' => 'x.png', 'shipping_method' => 'inhouse_shipping'] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        foreach ([
            'language' => [
                ['id' => 1, 'name' => 'English', 'code' => 'en', 'direction' => 'ltr', 'status' => 1, 'default' => true],
                ['id' => 2, 'name' => 'Arabic', 'code' => 'sa', 'direction' => 'rtl', 'status' => 1, 'default' => false],
            ],
            'maintenance_system_setup' => ['user_app' => 0, 'user_website' => 0, 'vendor_app' => 0, 'deliveryman_app' => 0, 'vendor_panel' => 0],
            'maintenance_duration_setup' => ['maintenance_duration' => 'until_change', 'start_date' => null, 'end_date' => null],
            'maintenance_message_setup' => ['business_number' => 1, 'business_email' => 1, 'maintenance_message' => 'We are working on it', 'message_body' => ''],
        ] as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => json_encode($value)]);
        }
    }

    /** Tables a world of a checkout or of a seller's catalogue has no use for, and the first page of an app reads. */
    private function tablesOfTheFirstPage(): object
    {
        return new class {
            use BuildsGuestUsersTable;
            use BuildsNotificationsTable;
            use BuildsProductCatalog;
            use BuildsStaffScopeWorld;

            public function catalogue(): void
            {
                $this->buildCatalogTables();
                $this->createTheNotificationsTableOnce();
                Schema::create('chattings', static function (Blueprint $table): void {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->unsignedBigInteger('seller_id')->nullable();
                    $table->unsignedBigInteger('admin_id')->nullable();
                    $table->unsignedBigInteger('delivery_man_id')->nullable();
                    $table->text('message')->nullable();
                    $table->boolean('sent_by_customer')->default(0);
                    $table->boolean('seen_by_customer')->default(1);
                    $table->timestamps();
                });
                Schema::create('social_medias', static function (Blueprint $table): void {
                    $table->id();
                    $table->string('name', 100);
                    $table->string('link', 100);
                    $table->string('icon', 100)->nullable();
                    $table->boolean('active_status')->default(1);
                    $table->tinyInteger('status')->default(1);
                    $table->timestamps();
                });
                $this->createGuestUsersTable();
                foreach (['2025_03_08_201607_create_business_pages_table', '2025_03_08_204555_create_attachments_table', '2024_06_10_174952_create_robots_meta_contents_table', '2024_11_04_162929_create_analytic_scripts_table'] as $migration) {
                    (require database_path("migrations/{$migration}.php"))->up();
                }
                class_exists(\CreateNotificationSeensTable::class, false) || require database_path('migrations/2023_08_20_230911_create_notification_seens_table.php');
                (new \CreateNotificationSeensTable())->up();
            }

            public function offers(): void
            {
                $this->buildStaffAdminTables();
                $this->buildStaffProductTables();
                $this->buildStaffPromotionTables();
            }
        };
    }
}
