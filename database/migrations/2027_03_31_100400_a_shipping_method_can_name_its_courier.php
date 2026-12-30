<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `shipping_methods.name` says which courier carries a method; the checkout has always read it and no installation made it. A shop whose table has it
 * keeps it as it is, with everything in it.
 */
return new class extends Migration
{
    private const TABLE = 'shipping_methods';

    private const COLUMN = 'name';

    private const MADE_HERE = 'the courier that carries it (2027_03_31_100400)';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasColumn(self::TABLE, self::COLUMN)) {
            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->string(self::COLUMN, 100)->nullable()->comment(self::MADE_HERE));
        }
    }

    /** Only a column that was made here goes, and only while no method names a courier: the version before this one reads the same column. */
    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, self::COLUMN) || !$this->wasMadeHere() || DB::table(self::TABLE)->where(self::COLUMN, '!=', '')->exists()) {
            return;
        }

        Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
    }

    /** SQLite, the database of the tests, keeps no comments. */
    private function wasMadeHere(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite' || collect(Schema::getColumns(self::TABLE))->contains(
            static fn (array $column): bool => $column['name'] === self::COLUMN && $column['comment'] === self::MADE_HERE,
        );
    }
};
