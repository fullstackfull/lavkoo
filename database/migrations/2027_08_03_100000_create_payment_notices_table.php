<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a payment provider told this shop about one payment, kept so that it can be heard again after a cut. Ships empty, and is written only for an account of
 * a company with a notification address of its own. No body of a delivery is stored, and nothing of a customer.
 */
return new class extends Migration {
    public function up(): void
    {
        if (FinishedTable::stands('payment_notices', lastKey: 'payment_notices_fingerprint')) {
            return;
        }

        Schema::create('payment_notices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('payment_gateway_account_id');
            $table->string('gateway', 64);
            $table->char('fingerprint', 64)->unique('payment_notices_fingerprint');
            $table->string('event', 191);
            $table->string('event_id', 191)->nullable();
            $table->string('provider_reference', 191)->nullable();
            $table->string('our_reference', 191)->nullable();
            $table->string('refund_reference', 191)->nullable();
            $table->json('says')->nullable();
            $table->string('state', 32);
            $table->string('waits_for', 64)->nullable();
            $table->unsignedInteger('deliveries')->default(1);
            $table->unsignedInteger('tries')->default(0);
            $table->timestamps();

            $table->index(['state', 'id'], 'payment_notices_state');
            $table->index(['payment_gateway_account_id', 'provider_reference'], 'payment_notices_account_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_notices');
    }
};
