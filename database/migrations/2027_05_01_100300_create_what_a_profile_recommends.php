<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The goods a person picked: `profile_collections` is a list with a name (their picks, a routine, a set) and `profile_collection_products` one product of it with
 * what they say about it. Only the number of the product is kept. Its name, price, stock and seller are read from the product each time, so a sale lowers one
 * stock and every page that recommends it says so.
 *
 * **Additive.** Two new tables, empty.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('profile_collections')) {
            Schema::create('profile_collections', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('profile_id')->constrained('public_profiles')->cascadeOnDelete();
                $table->string('kind', 16)->default('picks');
                $table->string('title', 120)->nullable();
                $table->string('intro', 300)->nullable();
                $table->boolean('is_shown')->default(true);
                $table->integer('sort')->default(0);
                $table->timestamps();
                $table->index(['profile_id', 'is_shown', 'sort'], 'profile_collections_of_one_index');
            });
        }

        if (!Schema::hasTable('profile_collection_products')) {
            Schema::create('profile_collection_products', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('collection_id')->constrained('profile_collections')->cascadeOnDelete();
                $table->unsignedBigInteger('product_id')->index();
                $table->string('says', 300)->nullable();
                $table->string('step', 60)->nullable();
                $table->integer('sort')->default(0);
                $table->timestamps();
                $table->unique(['collection_id', 'product_id'], 'profile_collection_products_once_unique');
            });
        }
    }

    /** What somebody picked and said exists nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        if (Schema::hasTable('profile_collections') && DB::table('profile_collections')->exists()) {
            throw new RuntimeException('What the people of this shop recommend is kept in this table. Rolling this migration back would lose it.');
        }

        Schema::dropIfExists('profile_collection_products');
        Schema::dropIfExists('profile_collections');
    }
};
