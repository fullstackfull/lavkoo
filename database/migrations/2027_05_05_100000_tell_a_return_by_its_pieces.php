<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a request for a return may say beside its line: how many pieces, which reason of the shop's list, whether another one is wanted in the place of the money, and
 * whether a guest asks. A request without a number of pieces is of the whole line, as every one before this is.
 *
 * Beside it the two things that belong to such a request and had no place: the customer's word against a refusal, and the money of a cancelled order that a person gave
 * back by hand.
 */
return new class extends Migration {
    private const REQUESTS = 'refund_requests';

    private const COLUMNS = ['quantity', 'reason_code', 'wanted', 'wanted_variant', 'exchange_order_id', 'is_guest'];

    public function up(): void
    {
        if (Schema::hasTable(self::REQUESTS)) {
            Schema::table(self::REQUESTS, static function (Blueprint $table): void {
                $isMissing = static fn (string $column): bool => !Schema::hasColumn(self::REQUESTS, $column);

                if ($isMissing('quantity')) {
                    $table->unsignedInteger('quantity')->nullable();
                }
                if ($isMissing('reason_code')) {
                    $table->string('reason_code', 60)->nullable();
                }
                if ($isMissing('wanted')) {
                    $table->string('wanted', 20)->nullable();
                }
                if ($isMissing('wanted_variant')) {
                    $table->string('wanted_variant', 255)->nullable();
                }
                if ($isMissing('exchange_order_id')) {
                    $table->unsignedBigInteger('exchange_order_id')->nullable();
                }
                if ($isMissing('is_guest')) {
                    $table->boolean('is_guest')->default(false);
                }
            });
        }

        if (!Schema::hasTable('refund_objections')) {
            Schema::create('refund_objections', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('refund_request_id')->unique();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('against', 20);
                $table->text('message');
                $table->text('images')->nullable();
                $table->text('shop_answer')->nullable();
                $table->text('shop_images')->nullable();
                $table->timestamp('shop_answered_at')->nullable();
                $table->string('state', 20)->default('open')->index();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('cancellation_returns')) {
            Schema::create('cancellation_returns', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->unique();
                $table->string('way', 30);
                $table->decimal('amount', 40, 20)->default(0);
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->timestamps();
            });
            $this->writeDownWhatTheWalletGaveBackBefore();
        }
    }

    /** An order whose cancellation paid its customer's wallet before there was a place to say so owes nothing and does not come on the list. */
    private function writeDownWhatTheWalletGaveBackBefore(): void
    {
        if (!Schema::hasTable('wallet_transactions') || !Schema::hasTable('orders')) {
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

    /** Money that was given back and what a customer wrote are known nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        foreach (['cancellation_returns', 'refund_objections'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("The table {$table} holds what is written nowhere else. Rolling this migration back would forget it.");
            }

            Schema::dropIfExists($table);
        }

        $there = array_values(array_filter(self::COLUMNS, static fn (string $column): bool => Schema::hasTable(self::REQUESTS) && Schema::hasColumn(self::REQUESTS, $column)));
        if ($there !== []) {
            Schema::table(self::REQUESTS, static fn (Blueprint $table) => $table->dropColumn($there));
        }
    }
};
