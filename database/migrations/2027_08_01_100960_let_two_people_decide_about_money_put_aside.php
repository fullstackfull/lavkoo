<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What one person read at a provider about money that did not fit its payment, and who agreed to it. payment_attempts holds what the provider said and
 * payment_attempt_events each time it said it; neither has room for a word of a person that waits for another and changes nothing until then. Empty until
 * somebody writes one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!FinishedTable::stands('payment_attempt_decisions', lastKey: 'payment_attempt_decisions_waiting_index')) {
            Schema::create('payment_attempt_decisions', static function (Blueprint $table): void {
                $table->id();
                $table->uuid('attempt_id');
                $table->boolean('is_its_money');
                // Why the money stood aside when it was written: it is agreed to only while that is still the reason.
                $table->string('based_on', 60);
                $table->string('reference', 191)->nullable();
                $table->string('amount', 40)->nullable();
                $table->char('currency', 3)->nullable();
                $table->string('evidence', 500);
                $table->unsignedBigInteger('written_by');
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->boolean('is_approved')->nullable();
                $table->timestamps();
                $table->index(['attempt_id', 'decided_at'], 'payment_attempt_decisions_waiting_index');
            });
        }
    }

    /** Without it nobody knows why an order without the word of its provider was paid. */
    public function down(): void
    {
        if (Schema::hasTable('payment_attempt_decisions') && DB::table('payment_attempt_decisions')->where('is_approved', true)->exists()) {
            throw new RuntimeException('Two people decided about money that was put aside. Rolling this migration back would forget who, and why.');
        }
        Schema::dropIfExists('payment_attempt_decisions');
    }
};
