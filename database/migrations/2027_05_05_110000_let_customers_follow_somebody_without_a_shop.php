<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which customer follows a person who has no shop. `shop_followers` cannot hold it, because each of its rows names a shop and these people have none.
 * Whoever follows a shop stays there, also where the shop has a page of its own.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_followers')) {
            Schema::create('profile_followers', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('profile_id')->constrained('public_profiles')->restrictOnDelete();
                $table->unsignedBigInteger('user_id')->index();
                $table->timestamps();
                $table->unique(['profile_id', 'user_id'], 'profile_followers_once_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('profile_followers') && DB::table('profile_followers')->exists()) {
            throw new RuntimeException('Customers follow people of this shop, and it is written nowhere else. Rolling this migration back would lose it.');
        }
        Schema::dropIfExists('profile_followers');
    }
};
