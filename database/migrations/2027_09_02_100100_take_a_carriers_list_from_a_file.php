<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A carrier that cannot be asked for its list sends it as a file: which one is read, and when the needed places of a scope were last looked at. */
return new class extends Migration {
    private const TABLE = 'carrier_place_scopes';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::table(self::TABLE, static function (Blueprint $table): void {
            if (!Schema::hasColumn(self::TABLE, 'list_file')) {
                $table->json('list_file')->nullable()->comment('the file its list comes from and what its columns mean; null: the carrier is asked');
            }
            if (!Schema::hasColumn(self::TABLE, 'looked_at')) {
                $table->timestamp('looked_at')->nullable()->comment('when its needed places were last looked at, with a reading or without one');
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter(['list_file', 'looked_at'], static fn (string $column): bool => Schema::hasColumn(self::TABLE, $column)));
        if ($columns !== []) {
            Schema::table(self::TABLE, static function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
