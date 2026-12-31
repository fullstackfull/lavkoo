<?php

namespace Tests\Support;

use App\Models\Admin;
use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tables a sale over the counter is booked in as it is written ({@see \App\Services\Pos\GoodsHandedOver}): the settlement's own, the order's transaction,
 * the platform's wallet, and the line that says who closed the order.
 */
trait BuildsWhatAHandedOverSaleBooks
{
    use BuildsTheSettlementTables;

    /**
     * Who sells at this till: a sale is booked to the account that is signed in there, and neither panel opens without one.
     *
     * @param class-string $tillClass the controller the case drives
     */
    protected function signInAtTheTillOf(string $tillClass, int $sellerId): void
    {
        str_contains($tillClass, '\\Admin\\')
            ? auth('admin')->setUser((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]))
            : auth('seller')->setUser((new Seller())->forceFill(['id' => $sellerId]));
    }

    protected function createWhatAHandedOverSaleBooks(): void
    {
        $this->createTheSettlementTables();

        if (!Schema::hasTable('order_transactions')) {
            Schema::create('order_transactions', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('seller_id');
                $table->unsignedBigInteger('shop_id')->nullable();
                $table->unsignedBigInteger('order_id');
                $table->decimal('order_amount', 40, 20)->default(0);
                $table->decimal('seller_amount', 40, 20)->default(0);
                $table->decimal('admin_commission', 40, 20)->default(0);
                $table->string('received_by');
                $table->string('status')->nullable();
                $table->decimal('delivery_charge', 40, 20)->default(0);
                $table->decimal('tax', 40, 20)->default(0);
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->string('seller_is')->nullable();
                $table->string('delivered_by')->default('admin');
                $table->string('payment_method')->nullable();
                $table->string('transaction_id')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('admin_wallets')) {
            Schema::create('admin_wallets', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->decimal('inhouse_earning', 40, 20)->default(0);
                $table->decimal('withdrawn', 40, 20)->default(0);
                $table->decimal('commission_earned', 40, 20)->default(0);
                $table->decimal('delivery_charge_earned', 40, 20)->default(0);
                $table->decimal('pending_amount', 40, 20)->default(0);
                $table->decimal('total_tax_collected', 40, 20)->default(0);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('order_status_histories')) {
            Schema::create('order_status_histories', function (Blueprint $table): void {
                $table->id();
                $table->bigInteger('order_id');
                $table->bigInteger('user_id');
                $table->string('user_type');
                $table->string('status');
                $table->string('cause')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasColumn('order_details', 'refund_started_at')) {
            Schema::table('order_details', static fn (Blueprint $table) => $table->timestamp('refund_started_at')->nullable());
        }
    }
}
