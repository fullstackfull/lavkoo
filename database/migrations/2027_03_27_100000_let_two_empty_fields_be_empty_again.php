<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The billing address of an order and the note on a withdrawal were made as fields that may be empty. Two old migrations widened them with `->change()` and did not say so again, which the
 * Laravel of that day kept as it was and the Laravel of today takes as "never empty". A database built since then therefore refused every sale of a panel's till to a customer who gave no
 * address, and every withdrawal a shop asked for. A database whose columns may be empty already is not touched.
 */
return new class extends Migration {
    private const FIELDS = ['orders' => 'billing_address_data', 'withdraw_requests' => 'transaction_note'];

    public function up(): void
    {
        foreach (self::FIELDS as $table => $field) {
            $column = Schema::hasTable($table) ? collect(Schema::getColumns($table))->firstWhere('name', $field) : null;
            if ($column !== null && !$column['nullable']) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->text($field)->nullable()->change());
            }
        }
    }

    /** Nothing is taken back: a sale or a withdrawal that was written empty would have to be thrown away. */
    public function down(): void
    {
    }
};
