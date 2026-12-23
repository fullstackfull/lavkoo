<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The payments that were received for the commission of an auction product: the one that settled it, and any that paid it again.
 *
 * `settled_product_id` names the product on the row of the payment that settled its commission and is null on every other, so its unique key lets one
 * payment settle a product and no second one (App\Services\Payments\AuctionCommissionRegister). Until this migration has run, the add-on's own mark on the
 * product decides, as it did.
 */
return new class extends Migration {
    private const TABLE = 'auction_commission_receipts';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('auction_product_id')->index();
            $table->unsignedBigInteger('settled_product_id')->nullable()->unique();
            $table->char('payment_request_id', 36)->unique();
            $table->string('payer_id', 64);
            $table->string('state', 20)->index();
            $table->decimal('amount', 24, 3);
            $table->string('currency_code', 20)->nullable();
            $table->decimal('commission', 24, 3);
            $table->string('payment_method', 100)->nullable();
            $table->string('transaction_ref', 100)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    /** A row is the only record of a payment that paid a commission again, and the only thing that keeps one from being credited twice. */
    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->exists()) {
            throw new RuntimeException('The table holds commissions that were paid. Copy its rows before removing it.');
        }

        Schema::dropIfExists(self::TABLE);
    }
};
