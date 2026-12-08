<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The three tables the settlement of a delivered order reads and writes beside the order pipeline's own.
 *
 * `seller_wallets` and `transactions` have no `create` migration in this repository -- they come from the installation dump -- so their
 * shape is declared here from what the settlement itself reads and writes.
 *
 * `order_edit_histories` carries the three columns the settlement asks of a paid cash due, and the two the relation it asks them
 * through names in its own `where` ({@see \App\Models\Order::latestEditHistory()}). The return pair is read by nothing here, and was
 * left out until a MariaDB run refused the query for it: SQLite quotes an identifier it cannot resolve as a string and compares that
 * word with 0, so the clause was silently false and the suite was green on a column the table had not got.
 *
 * Shared rather than inline because two suites need exactly these tables: the chain the platform's wallet is keyed by
 * ({@see \Tests\Feature\Marketplace\PlatformWalletChainTest}) and the figures the settlement moves
 * ({@see \Tests\Feature\Money\TheSettlementOfADeliveryTest}).
 */
trait BuildsTheSettlementTables
{
    protected function createTheSettlementTables(): void
    {
        if (!Schema::hasTable('seller_wallets')) {
            Schema::create('seller_wallets', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('seller_id');
                $table->decimal('withdrawn', 40, 20)->default(0);
                $table->decimal('commission_given', 40, 20)->default(0);
                $table->decimal('total_earning', 40, 20)->default(0);
                $table->decimal('pending_withdraw', 40, 20)->default(0);
                $table->decimal('delivery_charge_earned', 40, 20)->default(0);
                $table->decimal('collected_cash', 40, 20)->default(0);
                $table->decimal('total_tax_collected', 40, 20)->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('transactions')) {
            Schema::create('transactions', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id')->nullable();
                $table->string('payment_for')->nullable();
                $table->unsignedBigInteger('payer_id')->nullable();
                $table->unsignedBigInteger('payment_receiver_id')->nullable();
                $table->string('paid_by')->nullable();
                $table->string('paid_to')->nullable();
                $table->string('payment_status')->nullable();
                $table->decimal('amount', 40, 20)->default(0);
                $table->string('transaction_type')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('order_edit_histories')) {
            Schema::create('order_edit_histories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->decimal('order_due_amount', 40, 20)->default(0);
                $table->string('order_due_payment_status')->nullable();
                $table->string('order_due_payment_method')->nullable();
                $table->decimal('order_return_amount', 40, 20)->default(0);
                $table->string('order_return_payment_status')->nullable();
                $table->timestamps();
            });
        }
    }
}
