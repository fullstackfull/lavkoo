<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;

/**
 * The world the storefront's track-order page needs: the theme's view names, the tables the page reads beyond the order itself, and the
 * three payment switches it asks about. Shared by the tests of the two ways in -- by order number and telephone number with nobody signed
 * in (Tests\Feature\Security\TrackOrderByCustomerPhoneTest), and as the signed-in customer whose order it is
 * (Tests\Feature\Security\SignedInCustomerTracksOnlyTheirOwnOrderTest).
 *
 * Every column here is production's own type where a migration declares one, and the type the other shared fixtures declare where none does:
 * moving this world out of one feature test made it a SHARED fixture, which the three harness-fidelity guards hold to production
 * (Tests\Unit\Architecture\HarnessColumnTypesMatchProductionTest, HarnessMoneyColumnsMatchProductionTest and
 * HarnessFixturesAgreeWhereProductionIsSilentTest). As an inline world it had drifted: `orders.billing_address_data` was longText where
 * production has text, the two `order_edit_histories` money columns were decimal(16,2) where the 40,20 sweep gives them decimal(40,20),
 * and the four `addon_settings` columns disagreed with the four fixtures that already build that table.
 *
 * `order_details` is NOT given a `customer_id` column here, because production has none: nothing in the application writes one, and the two
 * builders that mirror that table (Tests\Support\Refund\RefundTables, Tests\Support\BuildsStaffOrderWorld) declare none either. A fixture
 * that invented the column made the controllers' `whereHas('details', ...->where('customer_id'))` read as a question about the lines when,
 * on the real schema, SQL resolves that name outwards to `orders.customer_id`.
 */
trait BuildsTrackOrderPage
{
    protected function buildTrackOrderPage(): void
    {
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', ['firebase_otp_verification' => null]);

        Schema::table('orders', function (Blueprint $table) {
            $table->text('billing_address_data')->nullable();
        });
        Schema::create('guest_users', function (Blueprint $table) {
            $table->id();
            $table->string('ip_address')->nullable();
            $table->string('fcm_token')->nullable();
            $table->timestamps();
        });
        Schema::create('order_edit_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->decimal('order_due_amount', 40, 20)->default(0);
            $table->string('order_due_payment_status')->nullable();
            $table->decimal('order_return_amount', 40, 20)->default(0);
            $table->string('order_return_payment_status')->nullable();
            $table->timestamps();
        });
        Schema::create('offline_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('addon_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key_name')->nullable();
            $table->text('live_values')->nullable();
            $table->text('test_values')->nullable();
            $table->string('settings_type')->nullable();
            $table->string('mode')->default('live');
            $table->integer('is_active')->default(1);
            $table->text('additional_data')->nullable();
            $table->timestamps();
        });
        foreach (['digital_payment', 'cash_on_delivery', 'offline_payment'] as $payment) {
            DB::table('business_settings')->insert(['type' => $payment, 'value' => json_encode(['status' => 0])]);
        }
    }
}
