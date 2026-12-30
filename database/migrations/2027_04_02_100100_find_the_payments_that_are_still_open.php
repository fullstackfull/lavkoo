<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The scheduled run finds the payments that are still open by their state and age, and the page of an order finds its payment by the reference; both read every
 * payment the shop ever took. Additive: an equal index under another name is left as it is, and no row changes.
 */
return new class extends Migration {
    public function up(): void
    {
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

    public function down(): void
    {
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
