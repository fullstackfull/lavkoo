<?php

namespace Tests\Support;

use App\Models\OrderItemCommission;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `order_item_commissions`, the frozen record of what one order line actually earned the platform.
 *
 * It has NO migration in this repository -- the live table came from the installation dump -- so the columns are the ones
 * `OrderItemCommission` makes fillable and `CommissionEngine` writes. ONE declaration, shared, because two fixtures of one table that drift
 * apart are two different worlds and a test green in one of them says nothing about the other. Two copies of this block already existed, each
 * with a comment saying it matched the other deliberately; a comment is not a mechanism, and this is.
 */
trait BuildsTheCommissionLedger
{
    protected function createTheCommissionLedgerTable(bool $fresh = true): void
    {
        if ($fresh) {
            Schema::dropIfExists('order_item_commissions');
        } elseif (Schema::hasTable('order_item_commissions')) {
            return;
        }

        Schema::create('order_item_commissions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('order_details_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('seller_is', 20)->default('seller');
            $table->unsignedBigInteger('commission_rule_id')->nullable();
            $table->string('rule_scope_type', 40)->nullable();
            $table->string('rule_label')->nullable();
            $table->string('rate_type', 20)->nullable();
            $table->decimal('percentage', 12, 4)->default(0);
            $table->decimal('fixed_amount', 24, 4)->default(0);
            $table->decimal('commissionable_amount', 24, 4)->default(0);
            $table->decimal('commission_amount', 24, 4)->default(0);
            $table->decimal('seller_net_amount', 24, 4)->default(0);
            $table->string('currency', 20)->nullable();
            $table->decimal('reversed_amount', 24, 4)->default(0);
            $table->timestamps();
        });
    }

    /** What the checkout records of one sale beside its two ledger entries, which is also what the ledger believes the currency on an entry by. */
    protected function recordTheCommissionOf(int $sellerId, int $orderId, int $orderLine, ?string $currency, float $sale, float $commission): void
    {
        OrderItemCommission::create([
            'order_id' => $orderId, 'order_details_id' => $orderLine, 'seller_id' => $sellerId, 'seller_is' => 'seller', 'currency' => $currency,
            'commissionable_amount' => $sale, 'commission_amount' => $commission, 'seller_net_amount' => round($sale - $commission, 4),
        ]);
    }
}
