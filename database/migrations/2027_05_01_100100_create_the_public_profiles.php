<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whom a customer sees: a shop, a creator, an expert, a brand. A row of `public_profiles` points at an account or a shop and never replaces it, so it changes no
 * seller, shop, product or order. `profile_types` are rows and not a list in the code, so a shop can add its own; `profile_type_links` lets one profile be two
 * things at once; `profile_addresses` keeps every address a profile ever had, so a freed name is never taken by somebody else.
 *
 * **Additive.** Four new tables. Every shipped type arrives switched off and nothing reads a row before the shop turns the profiles on.
 */
return new class extends Migration {
    /** type => [the word of its address, its icon] */
    private const SHIPPED = [
        'vendor' => ['vendors', 'store'],
        'store' => ['stores', 'store'],
        'influencer' => ['influencers', 'star'],
        'content_creator' => ['creators', 'camera'],
        'beauty_expert' => ['experts', 'heart'],
        'brand' => ['brands', 'tag'],
        'brand_ambassador' => ['ambassadors', 'user'],
        'affiliate' => ['partners', 'share'],
        'custom' => ['people', 'user'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('profile_types')) {
            Schema::create('profile_types', static function (Blueprint $table): void {
                $table->id();
                $table->string('key', 40)->unique();
                $table->string('prefix', 40)->unique();
                $table->string('icon', 40)->nullable();
                $table->boolean('is_shipped')->default(false);
                $table->boolean('is_active')->default(false);
                $table->integer('sort')->default(0);
                $table->timestamps();
            });
        }

        $place = 0;
        foreach (self::SHIPPED as $key => [$prefix, $icon]) {
            DB::table('profile_types')->insertOrIgnore([
                'key' => $key, 'prefix' => $prefix, 'icon' => $icon, 'is_shipped' => true, 'is_active' => false, 'sort' => ++$place * 10, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        if (!Schema::hasTable('public_profiles')) {
            Schema::create('public_profiles', static function (Blueprint $table): void {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->foreignId('type_id')->constrained('profile_types')->restrictOnDelete();
                $table->unsignedBigInteger('seller_id')->nullable()->index();
                $table->unsignedBigInteger('shop_id')->nullable()->unique();
                $table->unsignedBigInteger('brand_id')->nullable()->index();
                $table->string('slug', 120)->unique();
                $table->string('name', 120)->nullable();
                $table->string('headline', 190)->nullable();
                $table->text('about')->nullable();
                $table->char('gender', 1)->nullable();
                $table->string('avatar', 191)->nullable();
                $table->string('avatar_storage_type', 20)->nullable();
                $table->string('cover', 191)->nullable();
                $table->string('cover_storage_type', 20)->nullable();
                $table->string('status', 16)->default('draft');
                $table->boolean('on_web')->default(true);
                $table->boolean('on_app')->default(true);
                $table->boolean('is_verified')->default(false);
                $table->boolean('is_featured')->default(false);
                $table->integer('sort')->default(0);
                $table->dateTime('visible_from')->nullable();
                $table->dateTime('visible_until')->nullable();
                $table->dateTime('published_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['status', 'type_id', 'sort'], 'public_profiles_of_one_list_index');
            });
        }

        if (!Schema::hasTable('profile_type_links')) {
            Schema::create('profile_type_links', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('profile_id')->constrained('public_profiles')->cascadeOnDelete();
                $table->foreignId('type_id')->constrained('profile_types')->restrictOnDelete();
                $table->unique(['profile_id', 'type_id'], 'profile_type_links_once_unique');
            });
        }

        if (!Schema::hasTable('profile_addresses')) {
            Schema::create('profile_addresses', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('profile_id')->constrained('public_profiles')->cascadeOnDelete();
                $table->string('slug', 120)->unique();
                $table->timestamps();
            });
        }
    }

    /** The people and shops written down here exist nowhere else, so a table that holds any is not dropped. */
    public function down(): void
    {
        if (Schema::hasTable('public_profiles') && DB::table('public_profiles')->exists()) {
            throw new RuntimeException('The public profiles of this shop are kept in this table. Rolling this migration back would lose them.');
        }

        foreach (['profile_addresses', 'profile_type_links', 'public_profiles', 'profile_types'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
