<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A delivery adds to the wallet of one shop and of one courier and writes the books of one order, and none of these tables could be searched by
 * that owner: every such write read, and held, the rows of all the others, so two deliveries at the same moment stood in each other's way.
 * Additive: a table that has such an index already under any name is left as it is, and no row changes.
 */
return new class extends Migration {
    private const OWNER_OF = [
        'seller_wallets' => 'seller_id',
        'deliveryman_wallets' => 'delivery_man_id',
        'order_transactions' => 'order_id',
    ];

    private const INDEX = '_of_one_owner_index';

    public function up(): void
    {
        foreach (self::OWNER_OF as $table => $owner) {
            if (!Schema::hasColumn($table, $owner)) {
                continue;
            }

            if (!array_any(Schema::getIndexes($table), static fn (array $index): bool => $index['columns'][0] === $owner)) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->index($owner, $table . self::INDEX));
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::OWNER_OF) as $table) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $table . self::INDEX)) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropIndex($table . self::INDEX));
            }
        }
    }
};
