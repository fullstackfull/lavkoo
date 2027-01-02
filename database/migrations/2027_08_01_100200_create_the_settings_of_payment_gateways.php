<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How a gateway is offered, and the versions its settings are published in (docs/payments/PROGRAM.md, rules 10 and 11).
 *
 * `payment_gateway_offers`: on or off, name, order and default of a gateway. An empty market, currency or channel means every one, and the row that names
 * more wins, except that an off anywhere is off. The mode, test or live, is said by the row of the market.
 *
 * `payment_settings_versions`: assignments and offers as one document. `number` is unique, so of two people who publish on the same version one is told.
 *
 * `payment_gateway_moves`: since when the new way governs a gateway in a market, and what was made of its old settings, so that it can be taken back.
 *
 * `payment_gateway_stops`: new attempts end at once, outside the versions; what was started is followed as before.
 */
return new class extends Migration {
    private const TABLES = ['payment_gateway_stops', 'payment_gateway_moves', 'payment_settings_versions', 'payment_gateway_offers'];

    public function up(): void
    {
        if (!FinishedTable::stands('payment_gateway_offers', lastKey: 'pgo_market_gateway_currency_channel')) {
            Schema::create('payment_gateway_offers', function (Blueprint $table): void {
                $table->id();
                $this->code($table->string('gateway', 64));
                $this->code($table->string('market', 8)->default(''));
                $this->code($table->string('currency', 8)->default(''));
                $this->code($table->string('channel', 16)->default(''));
                $table->boolean('is_on')->default(false);
                $this->code($table->string('environment', 8)->nullable());
                $table->json('names')->nullable();
                $table->unsignedInteger('position')->nullable();
                $table->boolean('is_default')->default(false);
                $table->timestamps();

                $table->unique(['market', 'gateway', 'currency', 'channel'], 'pgo_market_gateway_currency_channel');
            });
        }

        if (!FinishedTable::stands('payment_settings_versions', lastKey: 'psv_number')) {
            Schema::create('payment_settings_versions', function (Blueprint $table): void {
                $table->id();
                // Given when it is published. A draft has none.
                $table->unsignedInteger('number')->nullable()->unique('psv_number');
                $table->string('state', 16);
                $table->unsignedInteger('based_on')->default(0);
                $table->unsignedInteger('revision')->default(1);
                $table->json('document');
                $table->unsignedInteger('back_to')->nullable();
                $table->string('note', 500)->nullable();
                $table->unsignedBigInteger('written_by')->nullable();
                $table->unsignedBigInteger('published_by')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->index(['state', 'id'], 'psv_state');
            });
        }

        if (!FinishedTable::stands('payment_gateway_moves', lastKey: 'pgm_gateway_market')) {
            Schema::create('payment_gateway_moves', function (Blueprint $table): void {
                $table->id();
                $this->code($table->string('gateway', 64));
                $this->code($table->string('market', 8));
                $table->boolean('is_governed')->default(true);
                $table->json('made')->nullable();
                $table->unsignedBigInteger('moved_by')->nullable();
                $table->timestamp('moved_at')->nullable();
                $table->unsignedBigInteger('taken_back_by')->nullable();
                $table->timestamp('taken_back_at')->nullable();
                $table->timestamps();

                $table->unique(['gateway', 'market'], 'pgm_gateway_market');
            });
        }

        if (!FinishedTable::stands('payment_gateway_stops', lastKey: 'pgs_gateway_lifted')) {
            Schema::create('payment_gateway_stops', function (Blueprint $table): void {
                $table->id();
                $this->code($table->string('gateway', 64));
                $this->code($table->string('market', 8)->default(''));
                $table->string('reason', 500);
                $table->unsignedBigInteger('stopped_by')->nullable();
                $table->timestamp('stopped_at')->nullable();
                $table->unsignedBigInteger('lifted_by')->nullable();
                $table->timestamp('lifted_at')->nullable();
                $table->timestamps();

                $table->index(['gateway', 'lifted_at'], 'pgs_gateway_lifted');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("{$table} holds the settings payments are chosen by. Rolling this migration back would forget them.");
            }

            Schema::dropIfExists($table);
        }
    }

    private function code(mixed $column): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $column->charset('ascii')->collation('ascii_bin');
        }
    }
};
