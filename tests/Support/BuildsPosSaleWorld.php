<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The seller app's point-of-sale world: two products in stock for one seller, a customer with 100 in the wallet, and the wallet and sale-key
 * tables a sale writes. Its rows are committed, so a concurrency worker process sees the same store.
 *
 * The two products are the SELLER's, which is what the seller app's till and the vendor panel's sell. A case that drives the ADMIN panel's
 * till asks {@see theCountersGoodsBelongToTheShopOf()} for the shop that till may sell from, because `Pos\TillProductScope::of(Admin)` is
 * `added_by = in_house` and no row can belong to two shops at once.
 */
trait BuildsPosSaleWorld
{
    use BuildsWhatAHandedOverSaleBooks;

    /** The seller this world's goods belong to, remembered so a till can be handed its own shop's. */
    private int $theWorldsSeller = 0;

    protected function buildPosSaleWorld(int $sellerId): User
    {
        $this->theWorldsSeller = $sellerId;
        $this->createOrderPipelineTables();
        $this->createWhatAHandedOverSaleBooks();
        $this->useTaxIncludedPrices();
        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->uuid('transaction_id');
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('admin_bonus', 40, 20)->default(0);
            $table->decimal('balance', 40, 20)->default(0);
            $table->string('transaction_type', 191)->nullable();
            $table->string('reference', 191)->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });
        DB::table('business_settings')->insert(['type' => 'wallet_status', 'value' => '1']);
        Schema::create('pos_sale_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('idempotency_key', 191);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamps();
            $table->unique(['seller_id', 'idempotency_key']);
        });
        DB::table('products')->insert([
            ['id' => 1, 'name' => 'Paracetamol', 'added_by' => 'seller', 'user_id' => $sellerId, 'unit_price' => 30, 'current_stock' => 10],
            ['id' => 2, 'name' => 'Vitamin C', 'added_by' => 'seller', 'user_id' => $sellerId, 'unit_price' => 20, 'current_stock' => 10],
        ]);

        return $this->makeCustomer(['wallet_balance' => 100]);
    }

    /**
     * Whose shop the counter's two products belong to, decided by the till a case is driving.
     *
     * The admin panel's till sells the in-house shop's goods and every other till sells a seller's, so one row cannot serve both and the
     * world's rows are re-owned for the till under test. The panel is read off the controller the case was handed -- the admin panel's
     * controllers are the only ones under `Http\Controllers\Admin` -- because that class is what each of these cases' providers already
     * carries; nothing else about the world changes, and the lines, the orders and the money are the same either way.
     *
     * Without this an admin-till case is refused for want of ownership, which is a refusal of its own: no order is written, and every
     * assertion about the sale fails for a reason that has nothing to do with what the case is about.
     *
     * @param class-string $tillClass the controller the case drives
     */
    protected function theCountersGoodsBelongToTheShopOf(string $tillClass): void
    {
        $this->signInAtTheTillOf(tillClass: $tillClass, sellerId: $this->theWorldsSeller);
        DB::table('products')->whereIn('id', [1, 2])->update(
            str_contains($tillClass, '\\Admin\\')
                ? ['added_by' => 'admin', 'user_id' => 1]
                : ['added_by' => 'seller', 'user_id' => $this->theWorldsSeller],
        );
    }
}
