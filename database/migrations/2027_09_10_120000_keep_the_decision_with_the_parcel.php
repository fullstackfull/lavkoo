<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What was decided for each parcel of an order, by which version of the rules and with what reasons, with the goods in it and the place they lay in. Once the
 * parcel is booked the row is not changed. The shipments could not hold it: a parcel is decided before any of them is there, and where nobody may carry it none
 * ever is.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('who_ships_decisions')) {
            return;
        }

        Schema::create('who_ships_decisions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('parcel', 60);
            $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->index();
            $table->string('outcome', 20);
            $table->string('provider', 40)->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('service', 40)->nullable();
            $table->unsignedInteger('rule_id')->nullable();
            $table->unsignedInteger('version')->nullable();
            $table->longText('decision');
            $table->text('goods');
            $table->string('channel', 20)->nullable();
            $table->string('choice', 200)->nullable();
            $table->unsignedBigInteger('chosen_by')->nullable();
            $table->unsignedInteger('chosen_by_role')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->unique(['order_id', 'parcel'], 'who_ships_decisions_once');
            $table->index(['provider', 'account_id', 'rule_id', 'decided_at'], 'who_ships_decisions_of_a_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('who_ships_decisions');
    }
};
