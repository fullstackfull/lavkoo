<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The long lists the people of the panels asked for and fetch once they are written: what was asked, with which rights, and where the file waits.
 * No table held it: a job of the queue is gone once it ran and tells its asker nothing, and the bulk jobs of the sellers change products and belong to a shop.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('long_sheets')) {
            return;
        }

        Schema::create('long_sheets', function (Blueprint $table): void {
            $table->id();
            $table->string('panel', 10);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('address', 2000);
            $table->char('address_hash', 64);
            $table->longText('asked_with')->nullable();
            $table->unsignedInteger('lines')->default(0);
            $table->string('status', 10)->index();
            $table->string('name')->nullable();
            $table->string('path')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
            $table->index(['panel', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('long_sheets');
    }
};
