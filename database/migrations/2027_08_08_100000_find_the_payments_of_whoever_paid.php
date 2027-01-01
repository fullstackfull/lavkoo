<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The payment page asks whether its reader has a payment that is still undecided, and finds it by who pays. Additive: no row changes. */
return new class extends Migration {
    private const INDEX = 'payment_requests_payer_since_index';

    public function up(): void
    {
        if (Schema::hasColumns('payment_requests', ['payer_id', 'created_at']) && !Schema::hasIndex('payment_requests', self::INDEX)) {
            Schema::table('payment_requests', static fn (Blueprint $table) => $table->index(['payer_id', 'created_at'], self::INDEX));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_requests') && Schema::hasIndex('payment_requests', self::INDEX)) {
            Schema::table('payment_requests', static fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }
};
