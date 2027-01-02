<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a shipping company says it took, charged and gave back, line by line as it says it, and the cash it pays over. It is beside the books and not in
 * them: a cost is booked by the ledger of costs, and the cash of an order is settled on the sheets of the couriers.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('carrier_money_lines')) {
            Schema::create('carrier_money_lines', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                // wallet | shipment | expected: which of its lists told it.
                $table->string('told_by', 16);
                $table->string('external_key', 150);
                // charge | refund | top_up
                $table->string('kind', 16);
                $table->string('component', 32)->nullable();
                $table->decimal('amount', 18, 4);
                $table->string('currency', 3)->nullable();
                $table->string('order_reference', 120)->nullable();
                $table->string('shipment_reference', 120)->nullable();
                $table->string('carrier_name', 120)->nullable();
                $table->string('bill_number', 120)->nullable();
                $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->index();
                $table->unsignedBigInteger('order_id')->nullable()->index();
                $table->timestamp('happened_at')->nullable();
                $table->json('told')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'told_by', 'external_key'], 'carrier_money_lines_unique');
                $table->index(['provider', 'account_key', 'told_by', 'happened_at'], 'carrier_money_lines_day_idx');
            });
        }

        if (!Schema::hasTable('carrier_cash_movements')) {
            Schema::create('carrier_cash_movements', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                $table->string('external_key', 100);
                // report: cash it says it collected in a period. transfer: paid to the bank of the shop. to_credit: moved into its own credit.
                $table->string('kind', 16);
                $table->string('report_id', 100)->nullable();
                $table->decimal('asked', 18, 4)->nullable();
                $table->decimal('amount', 18, 4);
                $table->string('currency', 3)->nullable();
                $table->string('status', 40)->nullable();
                $table->timestamp('happened_at')->nullable();
                $table->timestamp('period_from')->nullable();
                $table->timestamp('period_until')->nullable();
                // What the bank of the shop says: a person writes it, from the statement of the bank.
                $table->string('received_reference', 120)->nullable();
                $table->decimal('received_amount', 18, 4)->nullable();
                $table->date('received_day')->nullable();
                // A difference stays open until somebody says what proves it.
                $table->string('difference_proof', 500)->nullable();
                $table->timestamp('difference_closed_at')->nullable();
                $table->unsignedBigInteger('difference_closed_by')->nullable();
                $table->json('told')->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'external_key'], 'carrier_cash_movements_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_cash_movements');
        Schema::dropIfExists('carrier_money_lines');
    }
};
