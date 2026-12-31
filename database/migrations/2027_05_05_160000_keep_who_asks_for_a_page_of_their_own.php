<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Somebody who asks the shop for a page of their own, until the shop says yes or no: then the row is gone, and what was written lives on only in the page that was made of
 * it. `sellers` cannot hold it, because each of its rows is an account that applied to sell, with a password and a shop, and nobody opens an account here by themselves.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_applications')) {
            Schema::create('profile_applications', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('type_id')->constrained('profile_types')->cascadeOnDelete();
                $table->string('f_name', 30);
                $table->string('l_name', 30);
                $table->string('email', 80)->unique('profile_applications_email_unique');
                $table->json('networks')->nullable();
                $table->string('says', 1000)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_applications');
    }
};
