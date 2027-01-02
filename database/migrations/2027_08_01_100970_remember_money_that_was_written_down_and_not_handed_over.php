<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Money an order has on record as given back in cash, by transfer or by hand, and of which a person said that nobody handed it over, so that it goes back
 * through the gateway that took it. One row for each record that was corrected, with what it said before. Empty until somebody corrects one.
 */
return new class extends Migration
{
    private const TABLE = 'money_not_handed_over';

    public function up(): void
    {
        if (!FinishedTable::stands(self::TABLE, lastKey: 'money_not_handed_over_order_index')) {
            Schema::create(self::TABLE, static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->index('money_not_handed_over_order_index');
                // Which record it was: a refund of the desk, the return of an edit, or the cancellation of the order.
                $table->string('source_type', 20);
                $table->unsignedBigInteger('source_id');
                $table->string('way', 30);
                $table->decimal('amount', 40, 20);
                $table->string('payment_id', 64);
                $table->string('reason', 500);
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
                $table->index(['source_type', 'source_id'], 'money_not_handed_over_source_index');
            });
        }
    }

    /** What the records said before they were corrected is known nowhere else. */
    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('Records of money that was never handed over were corrected. Rolling this migration back would forget what they said.');
        }
        Schema::dropIfExists(self::TABLE);
    }
};
