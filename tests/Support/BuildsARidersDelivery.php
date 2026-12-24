<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tables a delivery writes when a rider hands an order over, on top of the seller world (BuildsSellerMarketWorld): the rider's wallet and the ledger it is
 * recorded in, and the wallets and records the delivered step touches on every surface that marks a delivery.
 */
trait BuildsARidersDelivery
{
    /**
     * Tables the delivered step writes on BOTH versions of the seller API. Scaffolding, not subject: a controller that answers 500 on a missing table says
     * nothing about which figure it credited.
     *
     * @var list<string>
     */
    private array $tablesTheDeliveredStepTouches = [
        'admin_wallets', 'seller_wallets', 'transactions', 'order_transactions',
        'referral_customers', 'loyalty_point_transactions', 'wallet_transactions', 'order_status_histories',
    ];

    protected function dropTheTablesOfARidersDelivery(): void
    {
        foreach ([...$this->tablesTheDeliveredStepTouches, 'delivery_man_transactions', 'deliveryman_wallets'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    protected function createTheRidersWalletAndItsLedger(): void
    {
        Schema::dropIfExists('deliveryman_wallets');
        Schema::dropIfExists('delivery_man_transactions');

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
            $table->unsignedBigInteger('delivery_man_id');
            $table->unsignedBigInteger('user_id')->default(0);
            $table->string('user_type')->nullable();
            $table->string('transaction_id')->nullable();
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->string('transaction_type')->nullable();
            $table->timestamps();
        });
    }

    /**
     * `OrderManager::getWalletManageOnOrderStatusChange` runs on a delivery on BOTH versions, so these are shared scaffolding and not
     * part of what is being measured: a controller that answers 500 on a missing table says nothing about which figure it credited.
     */
    protected function createTheWalletsTheDeliveredStepTouches(): void
    {
        foreach ($this->tablesTheDeliveredStepTouches as $table) {
            Schema::dropIfExists($table);
        }

        // `shops.author_type` -- the column the step's shop lookup filters on -- was added here because the shared world did not have it.
        // It does now (BuildsSellerMarketWorld declares the table from `Shop::$fillable` and every migration that touches it), and adding
        // it a second time is `duplicate column name: author_type`, which is what the branches meeting made of it. The reason it has to be
        // there is kept, because it is not obvious: SQLite reads an unresolvable quoted identifier as a string literal rather than
        // failing, so without the column the lookup matched nothing and the step died on a null shop -- the shape of a missing scaffold,
        // not of a credit.

        // The current version clears the pause flag and stamps the refund window as it records a status; the legacy one does neither.
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('is_pause', 20)->default(0);   // 2022_10_29_182930: a string of 20, cast to boolean by App\Models\Order
        });

        Schema::table('order_details', static function (Blueprint $table): void {
            $table->timestamp('refund_started_at')->nullable();
        });

        DB::table('shops')->update(['author_type' => 'vendor']);

        Schema::create('admin_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->decimal('inhouse_earning', 40, 20)->default(0);
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_earned', 40, 20)->default(0);
            $table->decimal('delivery_charge_earned', 40, 20)->default(0);
            $table->decimal('pending_amount', 40, 20)->default(0);
            $table->decimal('total_tax_collected', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('seller_wallets', static function (Blueprint $table): void {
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

        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->string('received_by')->nullable();
            $table->string('status')->nullable();
            $table->decimal('delivery_charge', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->string('delivered_by')->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });

        Schema::create('referral_customers', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('delivered_notify')->default(false);
            $table->timestamps();
        });

        Schema::create('loyalty_point_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('transaction_type', 191)->nullable();
            $table->string('reference', 191)->nullable();
            $table->decimal('balance', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('wallet_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('transaction_id')->nullable();
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('admin_bonus', 40, 20)->default(0);
            $table->decimal('balance', 40, 20)->default(0);
            $table->string('transaction_type')->nullable();
            $table->string('reference')->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });

        Schema::create('order_status_histories', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('status')->nullable();
            $table->string('cause')->nullable();   // 2022_10_17_114744_create_order_status_histories_table declares it string
            $table->timestamps();
        });

        Schema::create('transactions', static function (Blueprint $table): void {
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
}
