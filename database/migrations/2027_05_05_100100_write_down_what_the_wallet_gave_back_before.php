<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** An order whose cancellation paid its customer's wallet before there was a place to say so owes nothing and does not come on the list. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('cancellation_returns') || !Schema::hasTable('wallet_transactions') || !Schema::hasTable('orders')) {
            return;
        }

        DB::table('wallet_transactions')->where('transaction_type', 'order_refund')
            ->where(static fn ($reference) => $reference->where('reference', 'like', 'order\_cancel\_%')->orWhere('reference', 'like', 'pos\_order\_cancel\_%'))
            ->orderBy('id')->chunk(500, static function ($credits): void {
                foreach ($credits as $credit) {
                    $order = DB::table('orders')->where('id', (int) preg_replace('/^\D+/', '', $credit->reference))->first(['id', 'order_status', 'order_amount']);

                    if ($order !== null && $order->order_status === 'canceled' && (float) $credit->credit >= (float) $order->order_amount - 0.01) {
                        DB::table('cancellation_returns')->insertOrIgnore([
                            'order_id' => $order->id, 'way' => 'into_the_wallet', 'amount' => $credit->credit, 'created_at' => $credit->created_at, 'updated_at' => $credit->created_at,
                        ]);
                    }
                }
            });
    }

    /** What is written here goes with its table, which the migration before this one takes away. */
    public function down(): void
    {
    }
};
