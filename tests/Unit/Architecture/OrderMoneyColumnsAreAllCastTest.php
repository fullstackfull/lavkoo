<?php

namespace Tests\Unit\Architecture;

use App\Models\Order;
use PHPUnit\Framework\TestCase;
use Tests\Support\MoneyColumnPrecisionScanner;

/**
 * Every money column of `orders` that the model exposes is cast, so none of them reaches an API response as the raw
 * DECIMAL string the driver hands back.
 *
 * ## The defect this was written for
 *
 * `edit_due_amount` and `edit_return_amount` were in `$fillable` and absent from `$casts`, while all eleven of their
 * money siblings — `order_amount`, `init_order_amount`, `total_tax_amount`, `paid_amount`, `admin_commission`,
 * `shipping_cost`, `discount_amount`, `extra_discount`, `deliveryman_charge`, `bring_change_amount`,
 * `refer_and_earn_discount` — are cast to `float`, and so is `edited_status`, which the same migration added.
 *
 * Without a cast, PDO returns a DECIMAL as a string and Eloquent passes it through, so one row of the seller order
 * list answered `"order_amount": 201.0` beside `"edit_due_amount": "0.000000000000"` — and the number of decimals in
 * that string depends on whether `2026_05_07_000001` (DECIMAL(18,12) → DECIMAL(40,20)) has been run on the database
 * being read. An API whose JSON types depend on a migration is a cross-repo problem: both Flutter apps parse these
 * fields.
 *
 * It stayed invisible because **SQLite declares no scale**. The test fixture had declared the column `integer`, which
 * answers `0` on every engine; round 6 corrected it to the production `decimal`, and the recorded golden answers of
 * `SellerOrderMarketTest` then disagreed on MariaDB and agreed on SQLite. The goldens were right about the VALUE all
 * along — the API was inconsistent about the REPRESENTATION.
 *
 * ## What this guard does and does not do
 *
 * It reads the migrations rather than a live schema, so it asks about the shape production is given and not about
 * whichever fixture a suite happened to build, and it needs no database at all. It is about the PRESENCE of a cast,
 * not its precision: `float` loses digits on a DECIMAL(40,20), which is true of all eleven siblings and is this
 * model's settled convention, not something this test is the place to change.
 */
class OrderMoneyColumnsAreAllCastTest extends TestCase
{
    /** Columns a migration declares DECIMAL on `orders` but which the model deliberately does not expose. */
    private const NOT_EXPOSED_BY_THE_MODEL = [];

    public function test_every_decimal_column_of_orders_that_the_model_exposes_is_cast(): void
    {
        $declared = $this->decimalColumnsOfOrders();

        $this->assertNotEmpty($declared, 'no DECIMAL column of `orders` was found, so this guard would pass by proving nothing');
        $this->assertContains('edit_due_amount', $declared, 'the column this guard was written for must be among them');

        $model = new Order();
        $fillable = $model->getFillable();
        $casts = $model->getCasts();

        $uncast = [];
        foreach ($declared as $column) {
            if (in_array($column, self::NOT_EXPOSED_BY_THE_MODEL, true)) {
                continue;
            }
            if (in_array($column, $fillable, true) && !array_key_exists($column, $casts)) {
                $uncast[] = $column;
            }
        }

        $this->assertSame([], $uncast, 'these money columns of `orders` are fillable and uncast, so they answer as the driver\'s raw DECIMAL string');
    }

    /** Cast to a number, specifically: a string cast would keep the very representation this is about. */
    public function test_the_two_edit_amounts_are_cast_to_a_number(): void
    {
        $casts = (new Order())->getCasts();

        foreach (['edit_due_amount', 'edit_return_amount'] as $column) {
            $this->assertArrayHasKey($column, $casts);
            $this->assertContains($casts[$column], ['float', 'double', 'integer', 'decimal:2'], $column . ' must be cast to a number, not to a string');
        }
    }

    /**
     * Every DECIMAL column any migration declares on `orders`, from the migrations themselves.
     *
     * @return list<string>
     */
    private function decimalColumnsOfOrders(): array
    {
        $scanner = new MoneyColumnPrecisionScanner();
        $columns = [];

        foreach (glob(dirname(__DIR__, 3) . '/database/migrations/*.php') ?: [] as $file) {
            foreach ($scanner->declarationsIn((string) file_get_contents($file), $file) as $declaration) {
                if (($declaration['table'] ?? null) === 'orders' && ($declaration['column'] ?? null) !== null) {
                    $columns[] = (string) $declaration['column'];
                }
            }
        }

        return array_values(array_unique($columns));
    }
}
