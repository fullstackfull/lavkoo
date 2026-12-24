<?php

namespace Tests\Support;

use Closure;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the vendor panel's order edit (the real writers) and its order page read and write beyond what the panel's core tables hold, on the INFERRED minimal
 * schema of the panel tests: the installation dump that owns the store tables is not in the repository. A table or a column the test has already built is left
 * alone, so a test with a world of its own (delivery men, users) can use it too.
 */
trait BuildsPanelOrderEditTables
{
    protected function createTheTablesTheOrderEditUses(): void
    {
        $this->addColumnsThatAreMissing(table: 'orders', columns: [
            'discount_type' => 'string', 'coupon_code' => 'string', 'coupon_discount_bearer' => 'string', 'tax_type' => 'string', 'tax_model' => 'string',
            'extra_discount_type' => 'string', 'free_delivery_bearer' => 'string', 'order_group_id' => 'string',
            'admin_commission' => 'amount', 'edit_due_amount' => 'amount', 'edit_return_amount' => 'amount', 'total_tax_amount' => 'amount', 'extra_discount' => 'amount',
            'discount_amount' => 'amount', 'init_order_amount' => 'amount', 'refer_and_earn_discount' => 'amount', 'deliveryman_charge' => 'amount',
            'shipping_method_id' => 'id', 'delivery_man_id' => 'id', 'deliveryman_assigned_at' => 'dateTime', 'is_shipping_free' => 'flag', 'edited_status' => 'flag',
        ]);
        $this->addColumnsThatAreMissing(table: 'order_details', columns: [
            'discount_type' => 'string', 'digital_file_after_sell' => 'string', 'shipping_method_id' => 'id', 'refund_started_at' => 'dateTime',
            // Production defaults this one to 1 (2021_04_17_134848_add_column_to_order_details_stock): the units of a sold line ARE off the
            // shelf. Seeded 0, the order-edit writer reads "these units are already back" and skips the give-back before it takes the new
            // quantity, so an edit took the line's stock a second time.
            'is_stock_decreased' => 'flagOn',
            'refund_request' => 'amount',
        ]);

        $this->createTableUnlessItExists('users', static function (Blueprint $table): void {
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('cm_firebase_token')->nullable();
            $table->decimal('loyalty_point', 40, 20)->default(0);
        });
        $this->createTableUnlessItExists('colors', static function (Blueprint $table): void {
            $table->string('name')->nullable();
            $table->string('code')->nullable();
        });
        foreach (['order_delivery_verifications' => 'image', 'offline_payments' => null, 'order_status_histories' => null] as $tableName => $extraColumn) {
            $this->createTableUnlessItExists($tableName, static function (Blueprint $table) use ($extraColumn): void {
                $table->unsignedBigInteger('order_id');
                if ($extraColumn !== null) {
                    $table->string($extraColumn)->nullable();
                }
            });
        }
        $this->createTableUnlessItExists('order_edit_histories', static function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id');
            $table->string('edit_by')->nullable();
            $table->unsignedBigInteger('edited_user_id')->nullable();
            $table->string('edited_user_name')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('order_due_amount', 40, 20)->default(0);
            $table->string('order_due_payment_method')->nullable();
            $table->string('order_due_payment_status')->nullable();
            $table->decimal('order_return_amount', 40, 20)->default(0);
            $table->string('order_return_payment_status')->nullable();
            // The real migration (2026_01_11_211839_create_order_edit_histories_table) declares this `uuid('u_id')`, and the
            // application writes a UUID into it. Declaring it an integer here made the fixture NARROWER than production: on a lenient
            // server the UUID is silently truncated to 0 and every assertion still passed, which is why 42 tests of
            // tests/Feature/Security only fell over when the connection was put in strict mode (error 1265/1366 on `u_id`). A fixture
            // that differs from production hides exactly the defects a real-engine run exists to find.
            $table->uuid('u_id')->nullable();
        });
        $this->createTableUnlessItExists('order_transactions', static function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is')->nullable();
            foreach (['order_amount', 'seller_amount', 'admin_commission', 'delivery_charge', 'tax'] as $column) {
                $table->decimal($column, 40, 20)->default(0);
            }
        });
        $this->createTableUnlessItExists('order_details_rewards', static function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('order_details_id')->nullable();
            $table->boolean('reward_delivered')->default(false);
            $table->string('reward_type')->nullable();
            $table->json('reward_details')->nullable();
            $table->decimal('reward_amount', 40, 20)->default(0);
        });
        $this->createTableUnlessItExists('order_taxes', static function (Blueprint $table): void {
            $table->integer('order_id')->nullable();
            $table->string('tax_for')->nullable();
        });
        $this->createTableUnlessItExists('shipping_types', static function (Blueprint $table): void {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('shipping_type')->nullable();
        });
        $this->createTableUnlessItExists('shipping_methods', static function (Blueprint $table): void {
            $table->string('title')->nullable();
        });
        $this->createTableUnlessItExists('delivery_country_codes', static function (Blueprint $table): void {
            $table->string('country_code')->nullable();
        });
        $this->createTableUnlessItExists('coupons', static function (Blueprint $table): void {
            $table->string('code')->nullable();
            $table->string('coupon_type')->nullable();
            $table->string('coupon_bearer')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->date('start_date')->nullable();
            $table->date('expire_date')->nullable();
            $table->integer('status')->default(1);
        });
    }

    /** What the vendor order page reads on top of the edit: the delivery columns of the order, the drivers and the history of the expected delivery date. */
    protected function createTheTablesTheOrderDetailsPageReads(): void
    {
        $this->createTheTablesTheOrderEditUses();
        $this->addColumnsThatAreMissing(table: 'orders', columns: [
            'delivery_type' => 'string', 'delivery_service_name' => 'string', 'third_party_delivery_tracking_id' => 'string', 'expected_delivery_date' => 'string',
            'shipping_responsibility' => 'string',
        ]);
        $this->createTableUnlessItExists('delivery_men', static function (Blueprint $table): void {
            $table->unsignedBigInteger('seller_id')->default(0);
            foreach (['f_name', 'l_name', 'country_code', 'phone', 'email', 'image', 'fcm_token', 'app_language'] as $column) {
                $table->string($column)->nullable();
            }
            $table->boolean('is_active')->default(true);
        });
        $this->createTableUnlessItExists('order_expected_delivery_histories', static function (Blueprint $table): void {
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('expected_delivery_date')->nullable();
            $table->string('cause')->nullable();
        });
    }

    /** @param array<string, string> $columns the type of each column to add: string, amount, id, dateTime, flag (default off) or flagOn (default on) */
    private function addColumnsThatAreMissing(string $table, array $columns): void
    {
        foreach ($columns as $column => $type) {
            if (Schema::hasColumn($table, $column)) {
                continue;
            }

            Schema::table($table, static function (Blueprint $blueprint) use ($column, $type): void {
                match ($type) {
                    'string' => $blueprint->string($column)->nullable(),
                    'amount' => $blueprint->decimal($column, 40, 20)->default(0),
                    'id' => $blueprint->unsignedBigInteger($column)->nullable(),
                    'dateTime' => $blueprint->dateTime($column)->nullable(),
                    'flag' => $blueprint->boolean($column)->default(false),
                    'flagOn' => $blueprint->boolean($column)->default(true),
                };
            });
        }
    }

    private function createTableUnlessItExists(string $name, Closure $columns): void
    {
        if (Schema::hasTable($name)) {
            return;
        }

        Schema::create($name, static function (Blueprint $table) use ($columns): void {
            $table->id();
            $columns($table);
            $table->timestamps();
        });
    }
}
