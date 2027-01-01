<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The places customers could not find in the lists. A name and how often it was named; nobody who named it. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('address_place_proposals')) {
            return;
        }

        Schema::create('address_place_proposals', function (Blueprint $table) {
            $table->id();
            $table->string('country_code', 2);
            // 0 is the country itself, so that the unique key holds.
            $table->unsignedBigInteger('parent_place_id')->default(0);
            $table->string('parent_name', 191)->nullable();
            $table->string('name', 191);
            $table->string('name_key', 191);
            $table->unsignedInteger('times')->default(0);
            $table->string('status', 16)->default('waiting');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['country_code', 'parent_place_id', 'name_key'], 'address_place_proposals_once');
            $table->index(['status', 'times'], 'address_place_proposals_waiting');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('address_place_proposals');
    }
};
