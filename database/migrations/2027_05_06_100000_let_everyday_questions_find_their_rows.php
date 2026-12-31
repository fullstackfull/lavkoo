<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The columns the shop asks by on every visit, each with an index, so that a question reads its own rows and not the whole table. Nothing stored changes. */
return new class extends Migration
{
    /** For each table its indexes, divided by commas, each the columns it holds. */
    private const INDEXES = [
        'users' => 'phone',
        'coupons' => 'code',
        'wishlists' => 'customer_id',
        'categories' => 'parent_id',
        'stock_clearance_products' => 'product_id',
        'flash_deal_products' => 'flash_deal_id product_id, product_id',
        'wallet_transactions' => 'user_id',
        'loyalty_point_transactions' => 'user_id',
        'refund_requests' => 'order_details_id, order_id, customer_id',
        'shipping_addresses' => 'customer_id',
        'chattings' => 'user_id, seller_id, admin_id, delivery_man_id',
        'payment_requests' => 'transaction_id',
        'business_settings' => 'type',
        'product_seos' => 'product_id',
        'digital_product_variations' => 'product_id',
        'product_compares' => 'user_id',
    ];

    /** A token is a TEXT, of which MySQL and MariaDB index the first letters. */
    private const TOKENS = ['sellers' => 'sellers_asked_by_token_index', 'delivery_men' => 'delivery_men_asked_by_token_index'];

    private const LETTERS_OF_A_TOKEN = 40;

    public function up(): void
    {
        foreach ($this->indexes() as $table => $indexes) {
            foreach (Schema::hasTable($table) ? $indexes : [] as $columns) {
                if (Schema::hasColumns($table, $columns) && !Schema::hasIndex($table, $columns)) {
                    $name = $this->nameOf(table: $table, columns: $columns);
                    Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->index($columns, $name));
                }
            }
        }

        $isShortened = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
        foreach (self::TOKENS as $table => $name) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'auth_token') && !Schema::hasIndex($table, $name)) {
                Schema::table($table, static function (Blueprint $blueprint) use ($isShortened, $name): void {
                    $blueprint->rawIndex($isShortened ? 'auth_token(' . self::LETTERS_OF_A_TOKEN . ')' : 'auth_token', $name);
                });
            }
        }
    }

    public function down(): void
    {
        $names = array_map(static fn (string $name): array => [$name], self::TOKENS);
        foreach ($this->indexes() as $table => $indexes) {
            $names[$table] = array_map(fn (array $columns): string => $this->nameOf(table: $table, columns: $columns), $indexes);
        }
        foreach ($names as $table => $itsNames) {
            foreach (Schema::hasTable($table) ? $itsNames : [] as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, static fn (Blueprint $blueprint) => $blueprint->dropIndex($name));
                }
            }
        }
    }

    /** @return array<string, list<list<string>>> */
    private function indexes(): array
    {
        return array_map(static fn (string $indexes): array => array_map(static fn (string $columns): array => explode(' ', $columns), explode(', ', $indexes)), self::INDEXES);
    }

    /** @param list<string> $columns */
    private function nameOf(string $table, array $columns): string
    {
        return $table . '_asked_by_' . implode('_', $columns) . '_index';
    }
};
