<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What is still to be done about a payment after its customer left: asked at its gateway whether it was paid, its order built again, or looked at by the
 * administration. One row a payment, written by {@see \App\Services\Payments\PaymentFollowUps} and by nothing else.
 *
 * With it, two indexes on `payment_requests`, whose rows the scheduled run finds by their state and age and an order's page finds by their reference.
 * Additive: an equal index under another name is left as it is.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('payment_follow_ups')) {
            Schema::create('payment_follow_ups', function (Blueprint $table): void {
                $table->id();
                // 36 because a `payment_requests` id is a UUID.
                $table->string('payment_id', 36)->unique();
                $table->string('state', 16);
                $table->string('reason', 100)->nullable();

                $table->unsignedSmallInteger('times_asked')->default(0);
                $table->timestamp('next_ask_at')->nullable();
                $table->unsignedSmallInteger('build_attempts')->default(0);
                $table->timestamp('next_build_at')->nullable();

                // For an order that costs more than was paid for it: which order, and both amounts in the money the gateway took.
                $table->string('order_group_id', 191)->nullable()->index();
                $table->decimal('paid_amount', 40, 20)->nullable();
                $table->decimal('ordered_amount', 40, 20)->nullable();
                $table->string('currency_code', 8)->nullable();

                $table->timestamp('customer_told_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->unsignedBigInteger('closed_by')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();

                $table->index(['state', 'updated_at']);
            });
        }

        if (Schema::hasColumns('payment_requests', ['is_paid', 'created_at', 'transaction_id'])) {
            Schema::table('payment_requests', static function (Blueprint $table): void {
                if (!self::isFoundBy(['is_paid', 'created_at'])) {
                    $table->index(['is_paid', 'created_at'], 'payment_requests_paid_since_index');
                }
                if (!self::isFoundBy(['transaction_id'])) {
                    $table->index(['transaction_id'], 'payment_requests_transaction_index');
                }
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

        foreach (['payment_requests_paid_since_index', 'payment_requests_transaction_index'] as $index) {
            if (Schema::hasTable('payment_requests') && Schema::hasIndex('payment_requests', $index)) {
                Schema::table('payment_requests', static fn (Blueprint $table) => $table->dropIndex($index));
            }
        }
    }

    /** @param list<string> $columns */
    private static function isFoundBy(array $columns): bool
    {
        return array_any(Schema::getIndexes('payment_requests'), static fn (array $index): bool => array_slice($index['columns'], 0, count($columns)) === $columns);
    }
};
