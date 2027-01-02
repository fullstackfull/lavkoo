<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which ways, programmes and plans an account carries in a shop, each with switches, limits and a place of its own, and where a customer finds them
 * (docs/payments/egypt.md). Beside every attempt stands the way it was begun with, what the customer was shown to pay with and, until the provider was
 * asked, where a request to pay is sent.
 *
 * All of it ships empty: an assignment without a row opens its ways as it did before.
 */
return new class extends Migration {
    private const WAYS = 'payment_account_ways';

    private const PLACES = 'payment_way_places';

    private const ATTEMPTS = 'payment_attempts';

    private const OF_AN_ATTEMPT = ['way', 'programme', 'plan', 'integration', 'shown', 'shown_until', 'pays_from', 'payer_mark'];

    public function up(): void
    {
        if (!FinishedTable::stands(self::WAYS, lastKey: 'paw_market')) {
            Schema::create(self::WAYS, function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $this->code($table->string('market', 8));
                $table->unsignedBigInteger('company_id')->default(0);
                $this->code($table->string('currency', 8));
                $this->way($table);
                // Empty for the whole programme, so that the key below counts it.
                $this->code($table->string('plan', 64)->default(''));
                $table->boolean('pays')->default(false);
                $table->boolean('shows')->default(false);
                $table->boolean('refunds')->default(true);
                $table->decimal('min_amount', 24, 3)->nullable();
                $table->decimal('max_amount', 24, 3)->nullable();
                $table->unsignedInteger('priority')->default(100);
                $table->string('integration', 64)->nullable();
                $table->timestamps();

                $table->unique(['account_id', 'market', 'company_id', 'currency', 'kind', 'programme', 'plan'], 'paw_assignment_way');
                $table->index('market', 'paw_market');
            });
        }

        if (!FinishedTable::stands(self::PLACES, lastKey: 'pwp_market_way')) {
            Schema::create(self::PLACES, function (Blueprint $table): void {
                $table->id();
                // Empty for every shop.
                $this->code($table->string('market', 8)->default(''));
                $this->way($table);
                $table->unsignedInteger('position');
                $table->timestamps();

                $table->unique(['market', 'kind', 'programme'], 'pwp_market_way');
            });
        }

        $missing = Schema::hasTable(self::ATTEMPTS)
            ? array_filter(self::OF_AN_ATTEMPT, static fn (string $column): bool => !Schema::hasColumn(self::ATTEMPTS, $column))
            : [];
        if ($missing !== []) {
            Schema::table(self::ATTEMPTS, function (Blueprint $table) use ($missing): void {
                foreach ($missing as $column) {
                    match ($column) {
                        'way' => $this->code($table->string($column, 32)->nullable()),
                        'shown' => $table->json($column)->nullable(),
                        'shown_until' => $table->dateTime($column)->nullable(),
                        'plan' => $table->string($column, 191)->nullable(),
                        // Encrypted, and emptied as soon as the provider was asked.
                        'pays_from' => $table->text($column)->nullable(),
                        default => $table->string($column, 64)->nullable(),
                    };
                }
            });
        }
    }

    public function down(): void
    {
        $isNamed = Schema::hasTable(self::ATTEMPTS) && Schema::hasColumn(self::ATTEMPTS, 'way') && DB::table(self::ATTEMPTS)->whereNotNull('way')->exists();
        if ($isNamed || (Schema::hasTable(self::WAYS) && DB::table(self::WAYS)->exists())) {
            throw new RuntimeException('Payments were begun with a way of their own, or a shop switched ways on. Rolling this migration back would forget it.');
        }
        Schema::dropIfExists(self::PLACES);
        Schema::dropIfExists(self::WAYS);
        $there = Schema::hasTable(self::ATTEMPTS)
            ? array_values(array_filter(self::OF_AN_ATTEMPT, static fn (string $column): bool => Schema::hasColumn(self::ATTEMPTS, $column)))
            : [];
        if ($there !== []) {
            Schema::table(self::ATTEMPTS, static fn (Blueprint $table) => $table->dropColumn($there));
        }
    }

    private function way(Blueprint $table): void
    {
        $this->code($table->string('kind', 32));
        $this->code($table->string('programme', 64)->default(''));
    }

    private function code(mixed $column): mixed
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) ? $column->charset('ascii')->collation('ascii_bin') : $column;
    }
};
