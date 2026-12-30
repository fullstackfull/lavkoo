<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How far the sending of a parcel to the courier Delivery Syria is.
 *
 * The call to the courier left the checkout: the parcel is written down first and sent afterwards, so the row says whether it waits for its
 * payment, stands in the queue, is being sent, was sent, or failed and why. A row from before has no state and is left as it is.
 */
return new class extends Migration
{
    private const TABLE = 'delivery_syria_parcels';

    private const COLUMNS = ['dispatch_state', 'attempts', 'last_error', 'claimed_at', 'next_attempt_at'];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, 'dispatch_state')) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->string('dispatch_state', 30)->nullable()->after('weight');
            $table->unsignedSmallInteger('attempts')->default(0)->after('dispatch_state');
            $table->string('last_error', 255)->nullable()->after('attempts');
            $table->timestamp('claimed_at')->nullable()->after('last_error');
            $table->timestamp('next_attempt_at')->nullable()->after('claimed_at');
            $table->index(['dispatch_state', 'next_attempt_at'], 'delivery_syria_parcels_to_send_index');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, 'dispatch_state')) {
            return;
        }

        Schema::table(self::TABLE, static function (Blueprint $table): void {
            $table->dropIndex('delivery_syria_parcels_to_send_index');
            $table->dropColumn(self::COLUMNS);
        });
    }
};
