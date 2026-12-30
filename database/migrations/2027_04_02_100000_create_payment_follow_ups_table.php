<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What is still to be done about a payment after its customer left: asked at its gateway whether it was paid, its order built again, or looked at by the
 * administration. One row a payment, and one more for each further transaction that paid for it again; written by {@see \App\Services\Payments\PaymentFollowUps} and by nothing else.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('payment_follow_ups')) {
            Schema::create('payment_follow_ups', function (Blueprint $table): void {
                $table->id();
                // 36 because a `payment_requests` id is a UUID.
                $table->string('payment_id', 36);
                // The gateway's own name of a further transaction that took money for the same payment. Empty on the row of the payment itself.
                $table->string('second_reference', 191)->default('');
                $table->string('state', 16);
                $table->string('reason', 100)->nullable();

                $table->unsignedSmallInteger('times_asked')->default(0);
                $table->timestamp('next_ask_at')->nullable();
                $table->unsignedSmallInteger('build_attempts')->default(0);
                $table->timestamp('next_build_at')->nullable();

                // For an order that costs more or less than was paid for it: which order, and both amounts in the money the gateway took.
                $table->string('order_group_id', 191)->nullable()->index();
                $table->decimal('paid_amount', 40, 20)->nullable();
                $table->decimal('ordered_amount', 40, 20)->nullable();
                $table->string('currency_code', 8)->nullable();

                // What the further transaction took, as the gateway says it.
                $table->decimal('second_amount', 40, 20)->nullable();
                $table->string('second_currency', 8)->nullable();

                $table->timestamp('customer_told_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();

                $table->unique(['payment_id', 'second_reference']);
                $table->index(['state', 'updated_at']);
            });
        }
    }

    /** What was decided about a payment is not known anywhere else, so a table that holds it is not dropped. */
    public function down(): void
    {
        if (Schema::hasTable('payment_follow_ups')) {
            if (DB::table('payment_follow_ups')->exists()) {
                throw new RuntimeException('Payments that need a person are listed here. Rolling this migration back would forget them.');
            }

            Schema::drop('payment_follow_ups');
        }
    }
};
