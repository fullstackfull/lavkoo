<?php

namespace Tests\Support;

use App\Services\DeliverySyria\DeliverySyriaConfigService;
use App\Services\DeliverySyria\DeliverySyriaStatus;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The world the courier's inbound webhook writes in: the settings its middleware reads, an order, the order's timeline and the integration's own
 * parcel ledger, with what the courier sends.
 *
 * `delivery_syria_parcels` has NO migration in this repository (recorded in `docs/gcc/audits/2026-11-22-tables-guarded-but-not-migrated.md`, which
 * counts it among the tables a guard names and no migration creates), so it is declared here from the model's own `$fillable` and `$casts`. The
 * timeline table is created by RUNNING its real migration rather than by a hand-written copy, so the shape under test is production's.
 */
trait BuildsCourierWebhookWorld
{
    protected const COURIER_ADDRESS = '/api/delivery-syria/orders/update-status';

    protected const COURIER_TOKEN = 'a-webhook-token';

    protected const COURIER_INVOICE = 'DS-INV-1';

    /** A courier code whose platform status carries no stock or earnings side effect: picked up -> processing. */
    protected const SAFE_COURIER_CODE = DeliverySyriaStatus::PICKED_UP;

    /** @return array<string, string> */
    protected function courierHeaders(string $token = self::COURIER_TOKEN): array
    {
        return [
            'Authorization' => 'Bearer ' . $token,
            'X-Platform' => DeliverySyriaConfigService::INBOUND_PLATFORM,
        ];
    }

    /** @return array<string, mixed> */
    protected function courierReport(?string $reference = null, int $code = self::SAFE_COURIER_CODE, ?string $note = null): array
    {
        $report = ['product_order_id' => $reference ?? self::COURIER_INVOICE, 'status' => $code];

        return $note === null ? $report : $report + ['note' => $note];
    }

    /** @param array<string, mixed> $columns */
    protected function anOrderTheCourierCarries(string $status, array $columns = []): int
    {
        return (int) DB::table('orders')->insertGetId($columns + [
            'order_status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function aParcelDispatchedThroughUs(int $orderId, string $invoice = self::COURIER_INVOICE, string $tracking = 'TRACK-1'): void
    {
        DB::table('delivery_syria_parcels')->insert([
            'order_id' => $orderId,
            'invoice_no' => $invoice,
            'tracking_number' => $tracking,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function buildTheTablesTheCourierWebhookReads(): void
    {
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        // Only the columns this path reads or writes. `order_status` is the column under test; the tracking id is one of the four references the
        // courier may name the order by (2022_03_17_070200_add_delivery_info_to_orders_table: a nullable string).
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_status')->default('pending');
            $table->string('third_party_delivery_tracking_id')->nullable();
            $table->timestamps();
        });
    }

    /** The two tables of its own the webhook writes, beside an `orders` table a world already has. */
    protected function buildTheTablesOnlyTheCourierWebhookWrites(): void
    {
        $this->runTheTimelineMigration();

        // No migration creates this table in this repository; declared from App\Models\DeliverySyriaParcel's own $fillable and $casts.
        Schema::create('delivery_syria_parcels', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('invoice_no')->nullable();
            $table->string('parcel_id')->nullable();
            $table->string('tracking_number')->nullable();
            $table->string('wallet_status')->nullable();
            $table->decimal('delivery_charge', 40, 20)->nullable();
            $table->string('company_type')->nullable();
            $table->string('governorate')->nullable();
            $table->decimal('weight', 40, 20)->nullable();
            $table->integer('courier_status')->nullable();
            $table->string('courier_status_label')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('status_updated_at')->nullable();
            $table->timestamps();
        });
    }

    protected function switchTheCourierIntegrationOn(bool $enabled = true): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => DeliverySyriaConfigService::SETTING_KEY],
            ['value' => json_encode([
                'status' => $enabled ? 1 : 0,
                'webhook_token' => Crypt::encryptString(self::COURIER_TOKEN),
            ])],
        );
        Cache::flush();
    }

    /**
     * Creates the order timeline by running its real migration, so the shape under test is production's rather than a hand-written copy.
     *
     * It is an OLD-STYLE migration -- a named class, not the anonymous class later ones return -- so the file can be required only once in a
     * process. Each test builds its own database, so the class is loaded once and `up()` is called every time.
     */
    private function runTheTimelineMigration(): void
    {
        if (!class_exists(\CreateOrderStatusHistoriesTable::class, autoload: false)) {
            require database_path('migrations/2022_10_17_114744_create_order_status_histories_table.php');
        }

        (new \CreateOrderStatusHistoriesTable())->up();
    }
}
