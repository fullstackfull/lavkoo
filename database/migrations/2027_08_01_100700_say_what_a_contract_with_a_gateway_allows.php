<?php

use App\Services\Database\FinishedTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the contract behind a merchant account says, beside the account; how far one market uses it, beside the assignment; what was true when a payment
 * began, beside the attempt; and what each gateway can do in each country, with the source and the day it was proved.
 *
 * Every column is empty on what is stored, and empty says nothing: an account without these facts is chosen as it was. The money a contract takes, with its
 * limits, is in `agreed_currencies`, where it has always been, and its fees are with the settlements.
 */
return new class extends Migration {
    private const ABILITIES = 'payment_gateway_abilities';

    public function up(): void
    {
        $added = $this->missingIn('payment_gateway_accounts');
        if ($added !== []) {
            Schema::table('payment_gateway_accounts', self::adding($added));
        }
        $added = $this->missingIn('payment_account_assignments');
        if ($added !== []) {
            Schema::table('payment_account_assignments', self::adding($added));
        }
        $added = $this->missingIn('payment_attempts');
        if ($added !== []) {
            Schema::table('payment_attempts', self::adding($added));
        }

        if (!FinishedTable::stands(self::ABILITIES, lastKey: 'pga_gateway_country_region_version')) {
            Schema::create(self::ABILITIES, function (Blueprint $table): void {
                $table->id();
                $this->code($table->string('gateway', 64));
                $this->code($table->string('country_code', 2));
                // Empty where the provider has one address for everybody, so that the key below counts it.
                $this->code($table->string('region', 32)->default(''));
                $table->unsignedInteger('version');
                $table->json('order_countries');
                $table->json('currencies');
                $table->json('channels');
                $table->json('products')->nullable();
                $table->string('protocol', 32);
                $table->string('source', 500);
                $table->date('proved_on')->nullable();
                $table->boolean('is_withdrawn')->default(false);
                $table->unsignedBigInteger('written_by')->nullable();
                $table->timestamps();

                $table->unique(['gateway', 'country_code', 'region', 'version'], 'pga_gateway_country_region_version');
            });
        }
    }

    /** Which contract a payment was taken under is not forgotten. */
    public function down(): void
    {
        $said = [
            'payment_gateway_accounts' => ['contract_country', 'merchant_country', 'branch_code', 'contract_terms', 'contract_starts_at', 'contract_ends_at'],
            'payment_account_assignments' => ['branch_code'],
            'payment_attempts' => ['contract_country', 'merchant_country', 'branch_code', 'ability'],
        ];
        foreach ($said as $table => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $column) && DB::table($table)->whereNotNull($column)->exists()) {
                    throw new RuntimeException("{$table}.{$column} says what was agreed with a gateway. Rolling this migration back would forget it.");
                }
            }
        }
        if (Schema::hasTable(self::ABILITIES) && DB::table(self::ABILITIES)->exists()) {
            throw new RuntimeException('Somebody wrote down what a gateway can do in a country. Rolling this migration back would forget it.');
        }

        Schema::dropIfExists(self::ABILITIES);
        foreach ($this->columns() as $table => $columns) {
            $there = Schema::hasTable($table) ? array_values(array_filter(array_keys($columns), static fn (string $name): bool => Schema::hasColumn($table, $name))) : [];
            if ($there !== []) {
                Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropColumn($there));
            }
        }
    }

    /** @return array<string, Closure(Blueprint, string): Illuminate\Database\Schema\ColumnDefinition> nothing where the table is not there */
    private function missingIn(string $table): array
    {
        return Schema::hasTable($table)
            ? array_filter($this->columns()[$table], static fn (string $name): bool => !Schema::hasColumn($table, $name), ARRAY_FILTER_USE_KEY)
            : [];
    }

    /** @param array<string, Closure(Blueprint, string): Illuminate\Database\Schema\ColumnDefinition> $columns */
    private static function adding(array $columns): Closure
    {
        return static function (Blueprint $table) use ($columns): void {
            foreach ($columns as $name => $add) {
                $add($table, $name)->nullable();
            }
        };
    }

    /** @return array<string, array<string, Closure(Blueprint, string): Illuminate\Database\Schema\ColumnDefinition>> */
    private function columns(): array
    {
        $country = fn (Blueprint $table, string $name) => $this->code($table->string($name, 2));
        $text = static fn (int $length): Closure => static fn (Blueprint $table, string $name) => $table->string($name, $length);
        $json = static fn (Blueprint $table, string $name) => $table->json($name);
        $moment = static fn (Blueprint $table, string $name) => $table->dateTime($name);

        return [
            'payment_gateway_accounts' => [
                'contract_country' => $country,
                'merchant_country' => $country,
                'contract_reference' => $text(191),
                'branch_code' => $text(100),
                'contract_starts_at' => $moment,
                'contract_ends_at' => $moment,
                'contract_terms' => $json,
            ],
            'payment_account_assignments' => [
                'order_countries' => $json,
                'products' => $json,
                'closed_categories' => $json,
                'branch_code' => $text(100),
            ],
            'payment_attempts' => [
                'contract_country' => $country,
                'merchant_country' => $country,
                'contract_reference' => $text(191),
                'branch_code' => $text(100),
                'order_country' => $country,
                'products' => $json,
                'ability' => $text(64),
            ],
        ];
    }

    private function code(mixed $column): mixed
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true) ? $column->charset('ascii')->collation('ascii_bin') : $column;
    }
};
