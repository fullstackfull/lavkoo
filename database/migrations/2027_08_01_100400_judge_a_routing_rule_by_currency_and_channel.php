<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A routing rule may name the currency and the channel it governs.
 *
 * `currency_code` is there already and is something else: the currency the limits of the rule are typed in, written on every rule. So the currency a rule
 * acts in is a column of its own. Both arrive empty, which is every currency and every channel, as every rule was read before.
 */
return new class extends Migration {
    private const TABLE = 'payment_routing_rules';

    private const LENGTHS = ['for_currency' => 8, 'channel' => 16];

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        foreach (self::LENGTHS as $name => $length) {
            if (!Schema::hasColumn(self::TABLE, $name)) {
                Schema::table(self::TABLE, static function (Blueprint $table) use ($name, $length): void {
                    $column = $table->string($name, $length)->nullable();

                    if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                        $column->charset('ascii')->collation('ascii_bin');
                    }
                });
            }
        }
    }

    /** A rule that names one of them would govern everything without it. */
    public function down(): void
    {
        foreach (array_keys(self::LENGTHS) as $name) {
            if (!Schema::hasTable(self::TABLE) || !Schema::hasColumn(self::TABLE, $name)) {
                continue;
            }

            if (DB::table(self::TABLE)->whereNotNull($name)->exists()) {
                throw new RuntimeException('A payment routing rule names its currency or its channel. Rolling this migration back would let it govern all of them.');
            }

            Schema::table(self::TABLE, static fn (Blueprint $table) => $table->dropColumn($name));
        }
    }
};
