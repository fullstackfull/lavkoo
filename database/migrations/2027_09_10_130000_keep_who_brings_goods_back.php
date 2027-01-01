<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What was decided for goods that come back or are exchanged, beside the decisions of the parcels that go out and not among them: a parcel that goes out is
 * one of the order, and every part that reads those makes a shipment of them. Once the company was asked the row is not changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('who_ships_returns')) {
            return;
        }

        Schema::create('who_ships_returns', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('provider_fulfillment_id');
            $table->string('reference', 64);
            $table->string('job', 20);
            $table->string('outcome', 20);
            $table->string('provider', 40)->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('service', 40)->nullable();
            $table->unsignedInteger('rule_id')->nullable();
            $table->unsignedInteger('version')->nullable();
            $table->longText('decision');
            $table->text('units');
            $table->string('choice', 200)->nullable();
            $table->unsignedBigInteger('chosen_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('asked_at')->nullable();
            $table->unique(['provider_fulfillment_id', 'reference'], 'who_ships_returns_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('who_ships_returns');
    }
};
