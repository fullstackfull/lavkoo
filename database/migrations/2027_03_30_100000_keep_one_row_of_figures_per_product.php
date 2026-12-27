<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `commerce:metrics-refresh` writes one row of figures per product by `upsert()`, which needs a unique key to find the row by. Where the table has none, every run
 * added a row for each product: a collection then showed a product once per run, and read all of them for every product. The figures are counted anew
 * by the next run, so the newest row of each product is kept and the older ones go. A table with the key already is left as it is.
 */
return new class extends Migration {
    private const TABLE = 'product_metrics';

    private const INDEX = 'product_metrics_product_id_unique';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE) || $this->isKeyed()) {
            return;
        }

        // A run writes every product, so what came before the oldest of the newest rows goes by the primary key, and few are left to be asked for one by one.
        $newest = DB::query()->fromSub(static fn (Builder $query): Builder => $query->from(self::TABLE)->selectRaw('MAX(id) as id')->groupBy('product_id'), 'newest');
        DB::table(self::TABLE)->where('id', '<', (int) (clone $newest)->min('id'))->delete();
        DB::table(self::TABLE)->whereIn('id', DB::table(self::TABLE)->whereNotIn('id', $newest->select('id'))->pluck('id'))->delete();

        Schema::table(self::TABLE, static fn (Blueprint $table) => $table->unique('product_id', self::INDEX));
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropUnique(self::INDEX));
        }
    }

    private function isKeyed(): bool
    {
        return collect(Schema::getIndexes(self::TABLE))->contains(static fn (array $index): bool => $index['unique'] && $index['columns'] === ['product_id']);
    }
};
