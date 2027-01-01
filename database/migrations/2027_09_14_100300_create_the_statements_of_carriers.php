<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The files a shipping company settles by. What they say goes to the money and the cash that are kept already (`carrier_money_lines`, `carrier_cash_movements`). Those hold what counts; a file that only waits to be looked at, a line set aside and a transfer shared by parcels have no place in them. */
return new class extends Migration {
    private const OF_THE_DESK = ['fees_in_package', 'paid_through'];

    public function up(): void
    {
        if (!Schema::hasTable('carrier_statements')) {
            Schema::create('carrier_statements', static function (Blueprint $table): void {
                $table->id();
                $table->string('provider', 32);
                $table->string('account_key', 20)->default('');
                $table->string('file_name', 190);
                $table->char('fingerprint', 64)->index();
                // The fingerprint while the statement counts, so that one file counts once.
                $table->char('in_force', 64)->nullable();
                $table->string('state', 16);
                $table->boolean('fees_are_kept_from_the_cash')->default(false);
                $table->date('first_day')->nullable();
                $table->date('last_day')->nullable();
                $table->json('names')->nullable();
                $table->unsignedBigInteger('brought_by')->nullable();
                $table->timestamp('taken_at')->nullable();
                $table->unsignedBigInteger('taken_by')->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->unsignedBigInteger('taken_back_by')->nullable();
                $table->string('taken_back_because', 500)->nullable();
                $table->timestamps();
                $table->unique(['provider', 'account_key', 'in_force'], 'carrier_statements_in_force_unique');
            });
        }

        if (!Schema::hasTable('carrier_statement_lines')) {
            Schema::create('carrier_statement_lines', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_statement_id');
                $table->unsignedInteger('row_number');
                $table->string('kind', 16);
                $table->string('component', 32)->nullable();
                $table->decimal('amount', 18, 4);
                $table->string('currency', 3);
                $table->string('order_reference', 120)->nullable();
                $table->string('shipment_reference', 120)->nullable();
                $table->string('transfer_reference', 80)->nullable();
                $table->date('day')->nullable();
                $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->index();
                $table->string('state', 16);
                $table->char('identity', 64)->index();
                $table->string('counted_key', 90)->nullable()->unique();
                $table->unsignedBigInteger('repeats_line_id')->nullable()->index();
                $table->string('difference_proof', 500)->nullable();
                $table->timestamp('difference_closed_at')->nullable();
                $table->unsignedBigInteger('difference_closed_by')->nullable();
                $table->timestamps();
                $table->index(['carrier_statement_id', 'row_number'], 'carrier_statement_lines_row_idx');
            });
        }

        if (!Schema::hasTable('carrier_transfer_parts')) {
            Schema::create('carrier_transfer_parts', static function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('carrier_cash_movement_id')->index();
                $table->unsignedBigInteger('carrier_statement_id');
                $table->unsignedInteger('row_number');
                $table->unsignedBigInteger('provider_fulfillment_id')->nullable()->index();
                $table->decimal('cash', 18, 4);
                $table->decimal('net', 18, 4);
                $table->string('currency', 3);
                $table->timestamps();
                $table->unique(['carrier_statement_id', 'row_number', 'currency'], 'carrier_transfer_parts_row_unique');
            });
        }

        if (Schema::hasTable('carrier_desks') && !Schema::hasColumn('carrier_desks', 'paid_through')) {
            Schema::table('carrier_desks', static function (Blueprint $table): void {
                $table->json('fees_in_package')->nullable();
                $table->string('paid_through', 32)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::OF_THE_DESK as $column) {
            if (Schema::hasTable('carrier_desks') && Schema::hasColumn('carrier_desks', $column)) {
                Schema::table('carrier_desks', static fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        foreach (['carrier_transfer_parts', 'carrier_statement_lines', 'carrier_statements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
