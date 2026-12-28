<?php

namespace Tests\Feature\PlatformAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The three money statements of the platform summary group by the NAMES their select gives, and the premise that makes that safe (M2-15).
 *
 * `PlatformMarketFigures::sales()`, `paymentsOfMarket()` and `taxOfMarket()` used to repeat their grouped expressions in the GROUP BY, and
 * MariaDB's `ONLY_FULL_GROUP_BY` check matches a selected expression to a grouped one STRUCTURALLY rather than by what it computes. Measured
 * on MariaDB 10.11.14: it matches a `CASE` whose `WHEN` is one comparison, and fails as soon as that `WHEN` has an `AND`. The currency rule
 * is three conditions ("a currency recorded, not blank, and a rate of exactly one"), so all three statements answered error 1055 on
 * `orders.currency_code` and the platform overview, the sales-per-company screen, the payments screen and the tax screen were each a 500
 * under strict mode -- 23 failures and 13 errors in this directory, which is how they were found.
 *
 * Grouping by the name the select gives needs no matcher and is the same grouping on both engines. **It rests on one premise**, and this
 * file is here for the premise rather than for the repair: an identifier in a GROUP BY resolves to a column of the FROM clause BEFORE a
 * select alias, so if `orders` ever gained a column called `market`, `entity_id`, `currency`, `method` or `moment` (which the sales are grouped
 * by for a line of them), these statements would silently group by that column instead and the figures would change with nothing failing. The
 * order's own names are `storefront_country`, `legal_entity_id`, `currency_code`, `currency_rate` and `payment_method`; no migration in this
 * repository adds any of the five; and the schema these tests build has none. A real installation can be checked the same way, read-only, with `SHOW COLUMNS FROM orders`.
 */
class MarketFiguresGroupByOutputNamesTest extends PlatformAdminTestCase
{
    private const FIGURES = 'app/Services/PlatformAdmin/PlatformMarketFigures.php';

    /** The output names the three statements group by, which therefore may not become columns of `orders`. */
    private const NAMES_THAT_MAY_NOT_BECOME_COLUMNS = ['market', 'entity_id', 'currency', 'method', 'moment'];

    public function test_the_three_money_statements_group_by_the_names_their_select_gives(): void
    {
        $source = (string) file_get_contents(base_path(self::FIGURES));

        foreach (["->groupBy('market', 'entity_id', 'currency')", "->groupBy('method', 'currency')", "->groupBy('entity_id', 'currency')"] as $grouping) {
            $this->assertStringContainsString(
                $grouping,
                $source,
                'the sales, payments and tax statements group by their output names; repeating the expressions is error 1055 on MariaDB',
            );
        }

        $this->assertStringNotContainsString(
            '->groupBy(DB::raw($currency))',
            $source,
            'a statement is repeating the currency expression in its GROUP BY again, which a strict MariaDB refuses',
        );
    }

    public function test_the_orders_table_has_none_of_those_names_as_a_column(): void
    {
        $this->assertTrue(Schema::hasTable('orders'), 'no orders table was built, so this proves nothing about its columns');

        $colliding = array_values(array_filter(
            self::NAMES_THAT_MAY_NOT_BECOME_COLUMNS,
            static fn (string $name): bool => Schema::hasColumn('orders', $name),
        ));

        $this->assertSame(
            [],
            $colliding,
            "These are the names the money statements group by, and `orders` now has a column of the same name, so the GROUP BY resolves to "
            . "the COLUMN and the figures are grouped by something else:\n  " . implode("\n  ", $colliding)
            . "\n\nGroup by a derived table's own columns instead, or rename the output.",
        );
    }

    /** The other half of the premise, which a test schema cannot carry: no migration of this repository adds one of those names to `orders`. */
    public function test_no_migration_adds_one_of_those_names_to_the_orders_table(): void
    {
        $adding = [];

        foreach (glob(base_path('database/migrations/*.php')) ?: [] as $migration) {
            $source = (string) file_get_contents($migration);

            if (!str_contains($source, "Schema::table('orders'") && !str_contains($source, "Schema::create('orders'")) {
                continue;
            }

            foreach (self::NAMES_THAT_MAY_NOT_BECOME_COLUMNS as $name) {
                if (preg_match("/->[a-zA-Z]+\\('" . $name . "'[,)]/", $source) === 1) {
                    $adding[] = basename($migration) . ' adds ' . $name;
                }
            }
        }

        $this->assertSame([], $adding, "A migration gives `orders` a column named like an output the money statements group by:\n  " . implode("\n  ", $adding));
    }

    /** And the figures themselves, so this file is not only a reading of source: one market, one company, two currencies, two rows. */
    public function test_two_currencies_of_one_company_are_two_rows_and_neither_is_the_others_sum(): void
    {
        if (!in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('the grouping hazard this file is about is a MySQL-family one; SQLite has no ONLY_FULL_GROUP_BY');
        }

        // The snapshot columns from their REAL migrations, as SalesPerCompanyAndCurrencyTest does: the platform-admin world builds `orders`
        // by hand, so without this the columns are absent and `sales()` answers nothing at all.
        (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        (require database_path('migrations/2026_11_27_100100_add_legal_entity_to_orders_table.php'))->up();

        DB::table('orders')->insert([
            // The world's `orders.id` is not an auto-increment, so each row names its own.
            $this->anOrderWorth(id: 9001, amount: 100.00, currency: 'SAR'),
            $this->anOrderWorth(id: 9002, amount: 250.00, currency: 'KWD'),
            $this->anOrderWorth(id: 9003, amount: 75.00, currency: 'SAR'),
        ]);

        $rows = collect(app(\App\Services\PlatformAdmin\PlatformMarketFigures::class)->sales(
            from: now()->subDay(),
            before: now()->addDay(),
        ))->where('market', 'SA');

        $this->assertSame(
            ['KWD' => '250.00', 'SAR' => '175.00'],
            $rows->sortBy('currency')->mapWithKeys(fn (array $row): array => [$row['currency'] => number_format((float) $row['gross'], 2, '.', '')])->all(),
            'each currency is its own row and the two Saudi-riyal orders are one figure; no row is the sum of two currencies',
        );
    }

    /** @return array<string, mixed> */
    private function anOrderWorth(int $id, float $amount, string $currency): array
    {
        return [
            'id' => $id,
            'order_status' => 'delivered',
            'payment_status' => 'paid',
            'payment_method' => 'cash_on_delivery',
            'order_amount' => $amount,
            'paid_amount' => $amount,
            'currency_code' => $currency,
            'currency_rate' => 1,
            'storefront_country' => 'SA',
            'legal_entity_id' => 1,
            'seller_is' => 'admin',
            'seller_id' => 1,
            'created_at' => now()->format('Y-m-d H:i:s'),
            'updated_at' => now()->format('Y-m-d H:i:s'),
        ];
    }
}
