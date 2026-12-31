<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A shop (`shops`) is found by its slug and its followers (`shop_followers`) by shop and customer, and none of these had an index. Two shops could carry the same
 * slug: the address opened the older one, and the younger had no page. The younger is given a slug of its own; the older keeps the address everybody knows.
 * Additive: indexes only. Going back drops them and leaves the slugs, because giving a shop somebody else's address again helps nobody.
 */
return new class extends Migration {
    private const INDEXES = [
        'shops_of_one_slug_index' => ['shops', ['slug']],
        'shop_followers_of_one_shop_index' => ['shop_followers', ['shop_id', 'user_id']],
        'shop_followers_of_one_customer_index' => ['shop_followers', ['user_id']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => [$table, $columns]) {
            if (Schema::hasColumns($table, $columns) && !self::isFoundBy($table, $columns)) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
            }
        }

        if (Schema::hasColumns('shops', ['slug', 'name'])) {
            foreach (DB::table('shops')->select('slug')->whereNotNull('slug')->groupBy('slug')->havingRaw('count(*) > 1')->pluck('slug') as $slug) {
                foreach (DB::table('shops')->where('slug', $slug)->orderBy('id')->get(['id', 'name'])->skip(1) as $shop) {
                    DB::table('shops')->where('id', $shop->id)->update(['slug' => (Str::slug((string) $shop->name) ?: 'shop') . '-' . Str::lower(Str::random(6)) . $shop->id]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $name => [$table]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
            }
        }
    }

    /** @param list<string> $columns */
    private static function isFoundBy(string $table, array $columns): bool
    {
        return array_any(Schema::getIndexes($table), static fn (array $index): bool => array_slice($index['columns'], 0, count($columns)) === $columns);
    }
};
