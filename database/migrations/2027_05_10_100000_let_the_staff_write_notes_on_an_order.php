<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the staff say to each other about an order: a word, or that the customer confirmed it by phone or did not answer.
 *
 * **Additive.** One new table, empty. Nothing a customer or a shop is answered reads it.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('order_staff_notes')) {
            Schema::create('order_staff_notes', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->string('kind', 24)->default('note');
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('admin_id')->nullable();
                $table->string('admin_name', 120)->nullable();
                $table->timestamps();
                $table->index(['order_id', 'kind'], 'order_staff_notes_of_an_order_index');
            });
        }
    }

    /** What was written exists nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        if (Schema::hasTable('order_staff_notes') && DB::table('order_staff_notes')->exists()) {
            throw new RuntimeException('The notes of the staff are kept in order_staff_notes. Rolling this migration back would lose them.');
        }

        Schema::dropIfExists('order_staff_notes');
    }
};
