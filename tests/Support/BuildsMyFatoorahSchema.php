<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The tables the MyFatoorah integration touches, built for an in-memory database.
 *
 * `payment_requests`, `addon_settings`, `orders` and `currencies` live in the installed SQL dump rather
 * than in migrations, so they are inferred here with the columns this feature actually reads. The
 * feature's own four tables come from their real migrations, so a test failing because a migration is
 * wrong is a test doing its job.
 */
trait BuildsMyFatoorahSchema
{
    use BuildsPaymentRequestsTable;

    use RefusesToTouchALiveDatabase;

    protected function buildMyFatoorahSchema(): void
    {
        $this->startFromCleanMyFatoorahTables();
        $this->createTheGatewaySettingsTable();
        $this->createPaymentRequestsTable(fresh: true);

        if (!Schema::hasTable('currencies')) {
            Schema::create('currencies', function (Blueprint $t): void {
                $t->id();
                $t->string('name')->nullable();
                $t->string('symbol')->nullable();
                $t->string('code', 8);
                $t->string('exchange_rate')->default(1);
                $t->boolean('status')->default(true);
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('business_settings')) {
            Schema::create('business_settings', function (Blueprint $t): void {
                $t->id();
                $t->string('type')->nullable();
                $t->longText('value')->nullable();
                $t->timestamps();
            });
        }

        // Only the columns the settlement path reads. `transaction_ref` is the one that matters: it is
        // the idempotency boundary — an order carrying it proves the success hook already ran.
        if (!Schema::hasTable('orders')) {
            Schema::create('orders', function (Blueprint $t): void {
                $t->unsignedBigInteger('id')->primary();
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('order_status')->default('pending');
                $t->string('payment_status')->default('unpaid');
                $t->string('payment_method')->nullable();
                $t->string('transaction_ref')->nullable();
                $t->decimal('order_amount', 40, 20)->default(0);
                $t->string('seller_is')->default('admin');
                // The checkout an order belongs to: a multi-vendor basket becomes one order per vendor under one group, which is what a
                // gateway refund of such a payment is filed against (decision 7A). A string with that default, exactly as
                // 2021_10_04_153201_add_col_to_order_table declares it -- NOT an integer, and the default is a value every ordinary order
                // really carries, which is why the reader refuses to record it.
                $t->string('order_group_id')->default('def-order-group');
                $t->timestamps();
            });
        } else {
            if (!Schema::hasColumn('orders', 'transaction_ref')) {
                Schema::table('orders', function (Blueprint $t): void {
                    $t->string('transaction_ref')->nullable();
                });
            }

            if (!Schema::hasColumn('orders', 'order_group_id')) {
                Schema::table('orders', function (Blueprint $t): void {
                    $t->string('order_group_id')->default('def-order-group');
                });
            }
        }

        $this->runMyFatoorahMigrations();
    }

    /**
     * Shared gateway settings table. `live_values`/`test_values` are JSON text; the Setting model casts them to arrays.
     *
     * On its own so that a case which built its shop another way can add this gateway to it, together with
     * `runMyFatoorahMigrations()`, without the rest of that shop being dropped.
     */
    protected function createTheGatewaySettingsTable(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $t): void {
            $t->string('id', 36)->primary();
            $t->string('key_name')->nullable();
            $t->text('live_values')->nullable();
            $t->text('test_values')->nullable();
            $t->string('settings_type')->nullable();
            $t->string('mode')->default('test');
            $t->integer('is_active')->default(0);
            $t->text('additional_data')->nullable();
            $t->timestamps();
        });
    }

    /**
     * On a real database the schema and its rows outlive the test, so everything is dropped and rebuilt.
     * In-memory SQLite needs none of this — each test gets a brand new database because the application
     * is rebuilt per test, which is also why none of the problems this prevents ever showed there.
     *
     * Dropping everything rather than only this feature's tables, because the rows of the shared ones
     * are what bite:
     *
     *   - `orders` persists from whichever suite ran before, with its own columns, and the success hook
     *     inserts into it — so the hook threw and settlement looked broken;
     *   - `currencies` kept SAR switched off after the test that deliberately switches it off, which
     *     made every later test see an unusable gateway.
     *
     * Guarded by RefusesToTouchALiveDatabase: a database whose name does not say "test", or an
     * environment that is not `testing`, is refused outright.
     */
    private function startFromCleanMyFatoorahTables(): void
    {
        $this->refuseUnlessTheDatabaseIsThrowaway();

        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::dropAllTables();
    }

    protected function runMyFatoorahMigrations(): void
    {
        foreach ([
            '2026_11_08_100001_create_myfatoorah_payment_attempts_table.php',
            '2026_11_08_100002_create_myfatoorah_webhook_events_table.php',
            '2026_11_08_100003_create_myfatoorah_refunds_table.php',
            '2026_11_08_100004_register_myfatoorah_payment_gateway.php',
            '2026_11_08_100005_add_hook_lease_to_myfatoorah_attempts.php',
            '2026_11_08_100006_add_hook_lease_token_to_myfatoorah_attempts.php',
            '2026_11_08_100007_add_live_slot_to_myfatoorah_attempts.php',
            // The money columns carry a third decimal, so a fils refund is not rounded away by the column (D2-10).
            '2026_12_15_100000_carry_three_decimals_on_myfatoorah_refund_money.php',
            // The order GROUP a refund belongs to, so a multi-vendor payment's refund is findable from the purchase (D2-15, 7A).
            '2026_12_21_100000_carry_the_order_group_on_a_gateway_refund.php',
            // Whose merchant account an attempt was made through, and the payment number unique within it.
            '2027_02_21_143800_number_myfatoorah_payments_per_merchant_account.php',
        ] as $file) {
            (require database_path('migrations/' . $file))->up();
        }
    }

    /**
     * SAR, switched ON.
     *
     * updateOrInsert, not insertOrIgnore: on a real database the schema and its rows outlive the test,
     * so a test that deliberately switches SAR off (there is one, for the checkout visibility rule)
     * would leave it off for every test that ran after it. SQLite never showed this because each test
     * gets a brand new in-memory database.
     */
    protected function sarIsActive(): void
    {
        DB::table('currencies')->updateOrInsert(
            ['code' => 'SAR'],
            [
                'name' => 'Saudi Riyal',
                'symbol' => 'SAR',
                'exchange_rate' => 1,
                'status' => 1,
                'updated_at' => now(),
            ],
        );
    }

    /** The store-wide digital-payment switch that gates every gateway. */
    protected function digitalPaymentOn(bool $on = true): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => 'digital_payment'],
            ['value' => json_encode(['status' => $on ? 1 : 0]), 'updated_at' => now()],
        );
    }

    /**
     * A payment_requests row, as the checkout would have written it: the amount already computed on the
     * server from the cart.
     */
    protected function makePaymentRequest(array $overrides = []): string
    {
        $id = (string) ($overrides['id'] ?? Str::uuid());

        DB::table('payment_requests')->insert(array_merge([
            'id' => $id,
            'payer_id' => '7',
            'receiver_id' => '100',
            'payment_amount' => 150.00,
            'currency_code' => 'SAR',
            'payment_method' => 'fatoorah',
            'success_hook' => 'myfatoorah_test_success_hook',
            'failure_hook' => 'myfatoorah_test_failure_hook',
            'additional_data' => json_encode(['customer_id' => 7, 'order_note' => null]),
            'payer_information' => json_encode(['name' => 'Test Customer', 'email' => 'c@example.com', 'phone' => '0551234567']),
            'receiver_information' => json_encode(['name' => 'receiver']),
            'external_redirect_link' => null,
            'attribute' => 'order',
            'attribute_id' => '12345',
            'payment_platform' => 'web',
            'is_paid' => false,
            'transaction_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return $id;
    }
}
