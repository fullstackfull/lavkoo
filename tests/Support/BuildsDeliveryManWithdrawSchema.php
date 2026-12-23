<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables a delivery man's money moves in, on top of the seller withdraw schema: `withdraw_requests` already carries
 * `delivery_man_id`, so what this adds is the delivery man, the wallet a decision or a collection moves, and the ledger a cash
 * hand-over is recorded in.
 *
 * Shared by the SQLite feature tests of the decision and of the filing, and by the MySQL tests that race each of them, so all four are
 * measured against one shape.
 */
trait BuildsDeliveryManWithdrawSchema
{
    use BuildsSellerWithdrawSchema;

    private const DELIVERY_MAN_WITHDRAW_TABLES = ['delivery_men', 'deliveryman_wallets', 'delivery_man_transactions'];

    protected function buildDeliveryManWithdrawSchema(): void
    {
        $this->dropDeliveryManWithdrawTables();
        $this->buildSellerWithdrawSchema();
        $this->createDeliveryManTables();
    }

    /** The courier, the wallet and the ledger alone, for a world that has its own sellers and orders already. */
    protected function createDeliveryManTables(): void
    {
        Schema::create('delivery_men', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->default(0);
            $table->string('f_name')->nullable();
            $table->string('l_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('password')->nullable();
            $table->string('auth_token')->nullable();
            $table->string('fcm_token')->nullable();
            $table->string('app_language')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('deliveryman_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('current_balance', 40, 20)->default(0);
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('total_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('delivery_man_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->bigInteger('delivery_man_id');
            $table->bigInteger('user_id');
            $table->string('user_type', 20);
            $table->uuid('transaction_id');
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->string('transaction_type', 20);
            $table->timestamps();
        });
    }

    protected function dropDeliveryManWithdrawTables(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        // The seller trait's own guard refuses a database whose name does not say it is a test database; it is asked first, so these two
        // tables are never dropped anywhere it would refuse.
        $this->dropSellerWithdrawTables();

        foreach (self::DELIVERY_MAN_WITHDRAW_TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }
}
