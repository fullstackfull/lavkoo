<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things only a person can say: the country a supplier or a seller is in, which decides whether a tax is withheld from what they are paid, and that
 * a kind of sale without a rate has no tax line in a set of books in Odoo. Both tables are empty until somebody writes, and empty means that it is not known.
 */
return new class extends Migration {
    private const TABLES = ['odoo_tax_party_seats', 'odoo_tax_kinds_without_a_line'];

    public function up(): void
    {
        if (!Schema::hasTable('odoo_tax_party_seats')) {
            Schema::create('odoo_tax_party_seats', static function (Blueprint $table): void {
                $table->id();
                $table->string('party', 24);
                $table->unsignedBigInteger('party_id');
                $table->string('country', 2);
                $table->unsignedBigInteger('written_by');
                $table->timestamps();
                $table->unique(['party', 'party_id'], 'otps_party_unique');
            });
        }

        if (!Schema::hasTable('odoo_tax_kinds_without_a_line')) {
            Schema::create('odoo_tax_kinds_without_a_line', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('scope_id');
                $table->unsignedBigInteger('legal_entity_id');
                $table->string('side', 16)->comment('sale or purchase');
                $table->string('treatment', 32);
                $table->unsignedBigInteger('confirmed_by');
                $table->timestamps();
                $table->unique(['scope_id', 'side', 'treatment'], 'otkl_scope_kind_unique');
            });
        }
    }

    /** Refused while anything was said: a person wrote it, and it cannot be worked out again. */
    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && DB::table($name)->exists()) {
                throw new RuntimeException("{$name} holds what a person said. Taking this migration back would lose it.");
            }
        }
        foreach (self::TABLES as $name) {
            Schema::dropIfExists($name);
        }
    }
};
