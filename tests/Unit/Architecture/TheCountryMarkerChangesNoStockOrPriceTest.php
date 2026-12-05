<?php

namespace Tests\Unit\Architecture;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * A product that existed before the country marker keeps its stock and its price, byte for byte (M3-03/M3-04).
 *
 * Both criteria were CODED for the same reason, and it was the honest one: the marker migration reads and writes no column but its own,
 * and no migration or console file of this programme names `current_stock` or a price -- but **no test held a product row from before the
 * marker and compared it afterwards**. "The migration does not mention the column" is an argument; this is a measurement.
 *
 * Why it is worth measuring rather than reasoning about. Adding a column to a large table rewrites it on some engines and versions, and a
 * rewrite is where a decimal silently changes scale, a `0.000` becomes `0`, an empty string becomes a zero, or a NULL becomes a default.
 * None of that is visible in the migration's source, because none of it is written there: it is the engine's doing. So the rows are read
 * back as the database's own TEXT, not as PHP numbers -- `(string)` of a float would hide exactly the difference this test exists to
 * catch, and `assertEquals` would call '10.00' and '10.0' the same thing.
 *
 * The products table here is built by hand. The real one comes with the installation dump, which is not in this repository, so this builds
 * the columns the two criteria are about -- the stock, the two prices, the discount (a **varchar** in production since 2021, which is
 * exactly the kind of column a rewrite mangles) -- plus the handful the model needs to be insertable. What is asserted is the general
 * fact: the marker adds its column, defaults it to SA for rows that were already there, and leaves every other value as it found it.
 */
class TheCountryMarkerChangesNoStockOrPriceTest extends TestCase
{
    private const MARKER = '2026_11_25_100000_add_storefront_country_to_products.php';

    private const COLUMN = 'storefront_country';

    /**
     * The values a product carries into the migration. Chosen to be awkward on purpose: a three-decimal stock, a price whose trailing
     * zeros a numeric cast would drop, a zero that must not become an empty string, a negative, and the varchar discount production has.
     *
     * @return list<array<string, mixed>>
     */
    private function theProductsThatExistedBefore(): array
    {
        return [
            ['id' => 1, 'name' => 'A product of the old catalogue', 'current_stock' => 7, 'unit_price' => '10.500', 'purchase_price' => '9.000', 'discount' => '2.50', 'tax' => '15.00', 'minimum_order_qty' => 1],
            ['id' => 2, 'name' => 'One with nothing left', 'current_stock' => 0, 'unit_price' => '0.000', 'purchase_price' => '0.000', 'discount' => '0', 'tax' => '0.00', 'minimum_order_qty' => 1],
            ['id' => 3, 'name' => 'One oversold', 'current_stock' => -3, 'unit_price' => '1234.567', 'purchase_price' => '1000.100', 'discount' => '', 'tax' => '5.00', 'minimum_order_qty' => 2],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('products');
        Schema::create('products', function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary();
            $table->string('name');
            $table->integer('current_stock')->default(0);
            $table->decimal('unit_price', 24, 3)->default(0);
            $table->decimal('purchase_price', 24, 3)->default(0);
            // A varchar, as production has had it since 2021. A harness that declared it a decimal could not see a rewrite change it.
            $table->string('discount')->nullable();
            $table->decimal('tax', 24, 2)->default(0);
            $table->unsignedInteger('minimum_order_qty')->default(1);
            $table->timestamps();
        });

        DB::table('products')->insert(array_map(
            fn (array $product): array => $product + ['created_at' => '2026-01-02 03:04:05', 'updated_at' => '2026-01-02 03:04:05'],
            $this->theProductsThatExistedBefore(),
        ));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('products');

        parent::tearDown();
    }

    public function test_every_stock_and_every_price_is_the_same_text_after_the_marker_as_before(): void
    {
        $before = $this->productsAsTheDatabaseHoldsThem();

        $this->runTheMarker();

        $this->assertTrue(Schema::hasColumn('products', self::COLUMN), 'the marker did not add its column, so this test measured nothing');
        $this->assertSame(
            $before,
            $this->productsAsTheDatabaseHoldsThem(),
            'a product that existed before the country marker no longer holds the same stock or the same price. The values are compared as '
            . 'the database\'s own text, so a changed scale or a dropped trailing zero fails here even where the number is equal.',
        );
    }

    public function test_a_product_that_was_already_there_reads_as_saudi(): void
    {
        $this->runTheMarker();

        $this->assertSame(
            ['SA', 'SA', 'SA'],
            DB::table('products')->orderBy('id')->pluck(self::COLUMN)->all(),
            'the products of the catalogue that existed are not Saudi after the marker, which is the one thing it is for',
        );
    }

    public function test_the_rollback_gives_back_exactly_the_table_the_marker_found(): void
    {
        $before = $this->productsAsTheDatabaseHoldsThem();
        $columns = Schema::getColumnListing('products');

        $this->runTheMarker();
        (require database_path('migrations/' . self::MARKER))->down();

        $this->assertSame($columns, Schema::getColumnListing('products'), 'the rollback left the table a different shape from the one the marker found');
        $this->assertSame($before, $this->productsAsTheDatabaseHoldsThem(), 'the rollback changed a stock or a price on the way back');
    }

    public function test_the_rollback_refuses_while_another_country_has_products_rather_than_merging_them(): void
    {
        $this->runTheMarker();
        DB::table('products')->where('id', 2)->update([self::COLUMN => 'AE']);

        try {
            (require database_path('migrations/' . self::MARKER))->down();
            $this->fail('the rollback dropped the column while another country had products, which merges that country\'s catalogue into the Saudi one and cannot be undone');
        } catch (RuntimeException $refusal) {
            $this->assertStringContainsString('another country', $refusal->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('products', self::COLUMN), 'the column went away despite the refusal');
        $this->assertSame(
            ['SA', 'AE', 'SA'],
            DB::table('products')->orderBy('id')->pluck(self::COLUMN)->all(),
            'the refused rollback changed which country a product belongs to',
        );
    }

    /**
     * The comparison has teeth, and where they are is worth knowing.
     *
     * Without this, the three tests above could pass with a comparator that compared nothing in particular. Driving it taught something
     * about the columns themselves: writing `10.5` into `unit_price` reads back `10.500`, because a `decimal(24,3)` normalises on the way
     * in -- so on that column a scale cannot drift and the first attempt at this test failed for the right reason. The columns where a
     * stored FORM can change are the text ones, which is exactly what `products.discount` is in production (a varchar since 2021), and
     * that is where the instrument is proven: `2.50` and `2.5` are the same number and a different reading. A changed stock is checked
     * beside it, so both kinds of value are known to be read.
     */
    public function test_a_value_rewritten_in_another_form_is_seen_as_a_change(): void
    {
        $before = $this->productsAsTheDatabaseHoldsThem();

        DB::table('products')->where('id', 1)->update(['discount' => '2.5']);

        $this->assertNotSame(
            $before,
            $this->productsAsTheDatabaseHoldsThem(),
            'the reading cannot tell the text 2.50 from 2.5, so the tests above would not notice a rewrite that changed a stored form',
        );

        $afterTheDiscount = $this->productsAsTheDatabaseHoldsThem();
        DB::table('products')->where('id', 1)->update(['current_stock' => 8]);

        $this->assertNotSame(
            $afterTheDiscount,
            $this->productsAsTheDatabaseHoldsThem(),
            'a changed stock is not read at all, so "every current_stock unchanged" would be a claim about nothing',
        );
    }

    /**
     * Every product as the DATABASE holds it: each value read back as text, so a scale that changed or a trailing zero that was dropped is
     * a different string even where the number compares equal.
     *
     * @return array<int, array<string, string|null>>
     */
    private function productsAsTheDatabaseHoldsThem(): array
    {
        $rows = [];

        foreach (DB::table('products')->orderBy('id')->get() as $product) {
            $row = [];

            foreach ((array) $product as $column => $value) {
                if ($column === self::COLUMN) {
                    continue;
                }

                $row[$column] = $value === null ? null : (string) $value;
            }

            $rows[(int) $product->id] = $row;
        }

        return $rows;
    }

    private function runTheMarker(): void
    {
        (require database_path('migrations/' . self::MARKER))->up();
    }
}
