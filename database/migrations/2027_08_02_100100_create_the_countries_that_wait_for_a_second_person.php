<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A country of a payment provider that one person wrote with its source, and another person has not agreed to yet.
 *
 * It cannot stand in payment_gateway_abilities: the newest row there is the one in force, so a word that waits would close a country that is proved.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!FinishedTable::stands('payment_country_proposals', lastKey: 'payment_country_proposals_waiting_index')) {
            Schema::create('payment_country_proposals', static function (Blueprint $table): void {
                $table->id();
                $table->string('gateway', 60);
                $table->char('country_code', 2);
                $table->string('region', 32)->default('');
                // The version in force when it was written: it is agreed to only while that one still stands.
                $table->unsignedInteger('based_on')->default(0);
                $table->text('said');
                $table->unsignedBigInteger('written_by')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->timestamp('decided_at')->nullable();
                $table->boolean('is_approved')->nullable();
                $table->timestamps();
                $table->index(['gateway', 'decided_at'], 'payment_country_proposals_waiting_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_country_proposals');
    }
};
