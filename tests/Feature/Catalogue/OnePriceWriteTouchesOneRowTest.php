<?php

namespace Tests\Feature\Catalogue;

use App\Models\Product;
use App\Models\Seller;
use App\Services\Marketplace\Bulk\BulkPriceOperation;
use App\Services\Marketplace\SellerPrincipal;
use App\Services\SellerAutomation\Actions\SetDiscountAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A price write changes the row it names and no other (B-02).
 *
 * Two copies of one product in two countries are two SEPARATE ROWS with no link column and no sync
 * job: that is the whole mechanism by which one market's price is independent of another's. So the
 * property that makes it true is narrower and stronger than "countries are independent" -- it is that
 * EVERY writer of a price, a discount or a stock figure touches exactly one row.
 *
 * That property does not need a country column to be tested. What is proved here is the row isolation itself; the country label is
 * what the column puts on the rows. Said plainly rather than left to look like more than it is.
 *
 * **The sentence 'this branch is off `main`, which has none' stood here until round 25-U and is false.** `products.storefront_country`
 * has been on `main` since the round-14 merge (`2026_11_25_100000_add_storefront_country_to_products.php`), and a world holding copies
 * of one product in two and three countries is `tests/Support/BuildsStorefrontCatalog::insertCatalogProduct(..., country:)`, which
 * `StorefrontCatalogTest` uses to drive a repricing and assert both other markets' whole rows unchanged. The isolation this class
 * proves structurally is therefore ALSO proved behaviourally there, through the model. The writes themselves, each driven from the form,
 * the route or the command it starts at, over a world of two markets, are in {@see EveryPriceWriterChangesOnlyTheRowItNamesTest}.
 *
 * TWO HALVES, because "every writer" cannot be shown by driving two of them:
 *
 *   1. BEHAVIOUR, for the two writers that work over a SET of products and are therefore where an
 *      unscoped write would actually live: the bulk price job and the automation action.
 *   2. STRUCTURE, over every price and stock write in the application at once, so a writer added
 *      tomorrow is covered without anyone remembering to come back here.
 */
class OnePriceWriteTouchesOneRowTest extends TestCase
{
    /** The columns whose write must never be unscoped. `variation` holds a price and a quantity for each size of a product. */
    private const MONEY_AND_STOCK = ['unit_price', 'discount', 'discount_type', 'current_stock', 'variation'];

    /** The statements on a product, or on several. */
    private const ON_PRODUCTS = "/(Product::|\\\$product->|\\\$products->|DB::table\('products'\))[^;]{0,400};/s";

    /** The statements on the files of digital products, which stand in a table of their own with a price in each row. */
    private const ON_DIGITAL_FILES = "/(?:DigitalProductVariation::|->digitalProductVariationRepo->|DB::table\('digital_product_variations'\))[^;]*;/s";

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('products');
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('added_by')->default('seller');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('product_type')->default('physical');
            $table->decimal('unit_price', 16, 2)->default(0);
            $table->decimal('discount', 16, 2)->default(0);
            $table->string('discount_type')->nullable();
            $table->integer('current_stock')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        /*
         * The Product model eager-loads a chain of its own relations -- translations, reviews and the
         * rest -- and the price writers read the store's settings on the way through, so those tables
         * have to exist for the REAL writer to run at all. Each arrives empty: nothing here depends on
         * a translated name, a review or a particular setting.
         */
        foreach (['translations' => function (Blueprint $table) {
            $table->id();
            $table->string('translationable_type')->nullable();
            $table->unsignedBigInteger('translationable_id')->nullable();
            $table->string('locale', 8)->nullable();
            $table->string('key')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        }, 'reviews' => function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->integer('rating')->default(5);
            $table->integer('status')->default(1);
            $table->timestamps();
        }] as $name => $definition) {
            Schema::dropIfExists($name);
            Schema::create($name, $definition);
        }

        // The settings table the writers read.
        Schema::dropIfExists('business_settings');
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('sellers');
        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->string('f_name')->nullable();
            $table->string('status')->default('approved');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /** Two rows of the same product: what a second country's copy is, structurally. */
    private function twoCopiesOfOneProduct(): array
    {
        foreach ([1, 2] as $id) {
            DB::table('products')->insert([
                'id' => $id, 'name' => 'Paracetamol', 'added_by' => 'seller', 'user_id' => 9,
                'product_type' => 'physical', 'unit_price' => 100.00, 'discount' => 5.00,
                'discount_type' => 'amount', 'current_stock' => 40, 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [Product::find(1), Product::find(2)];
    }

    private function rowOf(int $id): array
    {
        return (array) DB::table('products')->where('id', $id)->first();
    }

    private function aSellerPrincipal(): SellerPrincipal
    {
        DB::table('sellers')->insert(['id' => 9, 'f_name' => 'Vendor', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);

        return SellerPrincipal::owner(Seller::find(9));
    }

    public function test_the_bulk_price_job_changes_the_product_it_was_given_and_no_other(): void
    {
        [$first] = $this->twoCopiesOfOneProduct();
        $untouched = $this->rowOf(2);

        $result = app(BulkPriceOperation::class)->apply(
            product: $first,
            settings: ['mode' => BulkPriceOperation::MODE_INCREASE_PERCENT, 'value' => 10],
            principal: $this->aSellerPrincipal(),
        );

        $this->assertTrue($result['ok']);
        $this->assertSame('110.00', number_format((float) $this->rowOf(1)['unit_price'], 2, '.', ''), 'the product it was given did not change');
        $this->assertSame($untouched, $this->rowOf(2), 'the other copy moved when one copy was repriced');
    }

    public function test_the_automation_action_changes_the_product_it_was_given_and_no_other(): void
    {
        [$first] = $this->twoCopiesOfOneProduct();
        $untouched = $this->rowOf(2);

        app(SetDiscountAction::class)->apply(
            subject: $first,
            settings: ['discount_type' => 'percent', 'discount_value' => 20, 'min_price_after_discount' => 1],
            principal: $this->aSellerPrincipal(),
        );

        $this->assertNotSame($untouched['discount'], $this->rowOf(1)['discount'], 'the product it was given did not change');
        $this->assertSame($untouched, $this->rowOf(2), 'the other copy moved when one copy was discounted');
    }

    public function test_the_returns_restock_names_its_row_and_locks_it_before_reading_the_balance(): void
    {
        // The returns restock. The scan above CAN see it now -- it follows the variable the column list is built in -- so this case no
        // longer exists to cover a blind spot. It stays because it asserts something the scan does not and cannot: that the row was LOCKED
        // before the balance being added to was read. A restock that reads an unlocked balance loses a concurrent movement, which is a
        // stock defect the row-keying check would call perfectly scoped.
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/app/Services/Marketplace/ReturnLogisticsService.php');

        $this->assertStringContainsString(
            "DB::table('products')->where('id', \$rma->product_id)->update(\$restock);",
            $source,
            'the returns restock no longer names the row it changes',
        );
        $this->assertStringContainsString(
            "DB::table('products')->where('id', \$rma->product_id)->lockForUpdate()->first()",
            $source,
            'the returns restock reads the balance it adds to without locking the row first',
        );
        $this->assertStringContainsString(
            "\$restock = ['current_stock' => \$balanceAfter",
            $source,
            'the shape this test covers has changed: re-read the write and this test together',
        );
    }

    public function test_no_price_or_stock_write_in_the_application_is_unscoped_except_the_one_already_known(): void
    {
        $writes = $this->priceAndStockWrites();

        /*
         * THIRTY statements write one of these five columns, and TWENTY-EIGHT of them name the row they change.
         *
         * The figure has been 12, then 9, then 11, then 20, and is now 27. Not one of those moves was the application changing: each was
         * this scan learning to see writes it had been blind to all along. SEVEN arrived when `variation` joined the list, because a size
         * of a product has a price of its own in that column: two in OrderManager, two in seller API v2's product controller, and one each
         * in OrderEditManager, InventoryService and M5aznProductImporter, the last of which rewrites the price of a size and not only its
         * quantity. NINE had arrived at once before them, every one on a surface axis-b:52 names by name as a price writer:
         *
         *   - EIGHT in seller API v2's product add and edit (`$product->unit_price = ...;` at lines 312 and 563, with `discount`,
         *     `discount_type` and `current_stock` beside each), where the write is performed by a `$product->save()` twenty-three and
         *     thirty-seven lines later whose own statement names no column. Neither half of that shape satisfied the old test -- the
         *     assignment names a column but writes nothing, the save writes but names nothing -- so both were read as not existing.
         *   - ONE in seller API v3's `updateProduct` (`Product::where('id', $id)->update($productArray);`), which the follower of
         *     column lists built earlier SHOULD have caught and did not: its `$productArray += [...]` block is 1,460 characters and the
         *     follower's class was capped at 800, so it reached no money column for that variable at all.
         *
         * All nine name their row -- the v2 eight through the model instance, the v3 one by `where('id', ...)` -- so no price or stock
         * has ever been written unscoped. What was wrong is the census, not the application: it said "every statement in app/ and
         * Modules/" and had never read the product writers of either seller API, which between them are how a seller changes a price.
         *
         * It is 29 since the application did change: TWO came with the price a platform operator sets from the phone (F-048), in
         * PlatformProductFigures, the price of the product and the prices of its sizes. Both are of the one model it locked by its id.
         * It is 30 with the units a shop counted by hand, ShelfCountedByHand, on the one product it holds.
         *
         * The twenty-eight that name their row: OrderManager (three), M5aznProductImporter (two), InventorySyncService,
         * ProductProviderAssignmentService, BulkPriceOperation, ReturnLogisticsService, PurchaseOrderService, InventoryService (two),
         * OrderEditManager (two), PlatformProductFigures (two), ShelfCountedByHand, seller API v2's product controller (ten) and seller API v3's (one). The two that do not are one statement
         * in UpdateClass, written twice.
         *
         * The figure is asserted so a write that appears without being read here cannot pass unnoticed.
         */
        $this->assertCount(30, $writes, 'the number of price and stock writes moved; each new one wants reading');

        $unscoped = array_values(array_filter($writes, static fn (array $w): bool => !$w['scoped']));

        /*
         * THE ONLY UNSCOPED WRITE, and it is not a price writer: app/Traits/UpdateClass.php sets EVERY
         * digital product's stock to a sentinel, as part of the software-update routine, because a
         * digital product has no finite stock. It is global on purpose. It appears twice because the
         * trait carries the statement twice.
         *
         * It is named here rather than excluded quietly: a digital product existing in two countries
         * would have both rows written by it. That is a question for whoever adds the country column,
         * and it is recorded, not fixed.
         */
        $this->assertCount(2, $unscoped, 'a new unscoped price or stock write was added');
        foreach ($unscoped as $write) {
            $this->assertSame('app/Traits/UpdateClass.php', $write['file']);
            $this->assertStringContainsString("'product_type' => 'digital'", $write['statement']);
            $this->assertStringContainsString('current_stock', $write['statement']);
            $this->assertStringNotContainsString('unit_price', $write['statement'], 'the known unscoped write now moves a PRICE');
            $this->assertStringNotContainsString('discount', $write['statement'], 'the known unscoped write now moves a DISCOUNT');
        }
    }

    public function test_every_other_price_or_stock_write_names_its_row(): void
    {
        foreach ($this->priceAndStockWrites() as $write) {
            if ($write['file'] === 'app/Traits/UpdateClass.php') {
                continue;
            }

            $this->assertTrue(
                $write['scoped'],
                "{$write['file']} writes a price or stock figure without naming the row it changes:\n    {$write['statement']}"
            );
        }
    }

    /**
     * The other table a price stands in. A digital product has a row for each file, with a price of its own, and the forms of both panels and
     * of the seller app rewrite them. Such a row belongs to a product, so a statement that changes one has to say which product it is, or
     * name the row itself.
     */
    public function test_the_price_of_a_digital_file_is_written_to_the_files_of_one_product(): void
    {
        $writes = $this->writesOfDigitalFiles();

        $repricing = array_count_values(array_column(array_filter($writes, static fn (array $write): bool => $write['reprices']), 'file'));
        ksort($repricing);
        $this->assertSame([
            'app/Http/Controllers/Admin/Product/ProductController.php' => 1,
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => 1,
            'app/Http/Controllers/Vendor/Product/ProductController.php' => 1,
        ], $repricing, 'the writers of a digital file\'s price moved; each new one wants reading');

        foreach ($writes as $write) {
            $this->assertTrue(
                $write['scoped'],
                "{$write['file']} changes digital files without naming the product they belong to:\n    {$write['statement']}"
            );
        }
    }

    /**
     * Does this statement name the row it writes?
     *
     * Two shapes count, and nothing else does:
     *
     *   - a write THROUGH A MODEL INSTANCE (`$product->forceFill(...)->save()`), which is one row by
     *     construction because the instance is one row;
     *   - a query keyed BY ID (`where('id', ...)`, `whereKey`, `find`).
     *
     * A query-builder write keyed by anything else -- a seller, a type, a category -- is NOT scoped,
     * however many single rows it happens to hit today.
     *
     * THIS METHOD IS A CORRECTION OF MY OWN FIRST VERSION, and my own mutation is what caught it. The
     * first version looked for `$product->` ANYWHERE in the statement, so
     * `Product::where('user_id', $product->user_id)->update([...])` read as scoped because the words
     * `$product->` appeared inside it. A guard that can be satisfied by a mention rather than by a
     * structure is worse than none, because it reports safety it has not checked.
     */
    private function namesItsRow(string $statement): bool
    {
        $statement = ltrim($statement);

        // Through an instance: the statement BEGINS with the variable it writes.
        if (preg_match('/^\$(product|subject)\b/', $statement) === 1) {
            return true;
        }

        return preg_match("/where\\(\\s*\\[?\\s*'id'\\s*(,|=)|whereKey\\(|->find\\(|->findOrFail\\(/", $statement) === 1;
    }

    /** Does this statement spell one of the columns out? */
    private function namesAMoneyColumn(string $text): bool
    {
        foreach (self::MONEY_AND_STOCK as $column) {
            if (str_contains($text, "'" . $column . "'")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does this statement write one of the columns through a column list built EARLIER?
     *
     * `DB::table('products')->where(...)->update($restock);` names no column, so a scan reading one statement at a time is blind to it --
     * and two writes in this application are in exactly that shape. The first version of this scan could not see either. One was known and
     * read by name in a case of its own so that the count could not quietly drop; the other was named nowhere at all.
     *
     * Naming one site by hand is not a guard: the SECOND write in that shape is invisible, and a write made invisible is reported as safe.
     * So the variable is followed instead. Every assignment to it in the same file is read -- `$x = [...]`, `$x['col'] = ...`, `$x += [...]`
     * -- and the statement counts as a money write when any of them names one of the columns. The row-keying check still reads the
     * update statement itself, which is where the row is named.
     */
    private function namesAMoneyColumnThroughAVariable(string $statement, string $source): bool
    {
        if (preg_match('/->(?:update|forceFill)\(\s*(\$[A-Za-z_][A-Za-z0-9_]*)\s*\)/', $statement, $passed) !== 1) {
            return false;
        }

        $variable = preg_quote($passed[1], '/');

        // Every assignment to that variable in this file, whole-array and per-key alike, with the assigned expression after it.
        //
        // `[^;]{0,800};` stood here and made the LARGEST product writer in the application invisible. The `$productArray += [...]` block
        // of seller API v3's `updateProduct` is 1,460 characters, so the capped class could not reach its closing `;` and the follower
        // found NO money-naming assignment for that variable at all -- not a partial reading, nothing. `[^;]*` is unbounded and still
        // cannot cross a `;`, so it reaches any literal's end without the backtracking a bounded greedy class risks.
        preg_match_all('/' . $variable . '\s*(?:\[[^\]]*\])?\s*(?:=|\+=|\[\]\s*=)[^;]*;/s', $source, $assignments);

        foreach ($assignments[0] as $assignment) {
            if ($this->namesAMoneyColumn($assignment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does this statement write one of the columns by ASSIGNING IT AS A PROPERTY, to be saved further down the same method?
     *
     * The third shape this scan has had to learn, and the one that hid the most. `$product->unit_price = ...;` writes nothing by itself:
     * the write happens at a `$product->save()` twenty or thirty lines later, whose own statement names no column. A scan that asks of
     * each statement "does it name a column AND perform a write" therefore sees neither half -- and that is how seller API v2's product
     * add and edit, eight assignments of `unit_price`, `discount`, `discount_type` and `current_stock`, were read as not existing.
     *
     * The save has to be IN THE SAME METHOD, which is what the window below is for, and it is not a detail: the same file assigns
     * `$product->current_stock` in a READ endpoint (`theShopsOwnCatalogue`, v3) purely to shape an answer, with no save anywhere in the
     * method, and `Admin/Order/OrderEditController::getSearchEditOrderProductsView` does the same. A file-wide search for a save would
     * count both as writes and report a figure nobody can act on.
     */
    private function assignedThenSavedInTheSameMethod(string $statement, string $source, int $offset): bool
    {
        if (preg_match('/^(\$[A-Za-z_][A-Za-z0-9_]*)->(' . implode('|', self::MONEY_AND_STOCK) . ')\s*=[^=]/', ltrim($statement), $assigned) !== 1) {
            return false;
        }

        $afterTheStatement = substr($source, $offset + strlen($statement));
        $nextMethod = preg_match('/\n\s*(?:public|private|protected|static)\s+function\s/', $afterTheStatement, $found, PREG_OFFSET_CAPTURE) === 1
            ? $found[0][1]
            : strlen($afterTheStatement);

        return preg_match('/' . preg_quote($assigned[1], '/') . '->(?:save|update)\(/', substr($afterTheStatement, 0, $nextMethod)) === 1;
    }

    /**
     * Every statement in app/ and Modules/ that writes one of the columns, and whether it names
     * its row.
     *
     * @return list<array{file: string, scoped: bool, statement: string}>
     */
    private function priceAndStockWrites(): array
    {
        $found = [];

        foreach ($this->statementsLike(self::ON_PRODUCTS) as [$file, $source, $statement, $offset]) {
            $assignedThenSaved = $this->assignedThenSavedInTheSameMethod($statement, $source, $offset);
            $touchesMoney = $this->namesAMoneyColumn($statement)
                || $this->namesAMoneyColumnThroughAVariable($statement, $source)
                || $assignedThenSaved;
            $writes = $assignedThenSaved
                || str_contains($statement, '->update(')
                || str_contains($statement, '->forceFill(')
                || str_contains($statement, '->save()');

            if (!$touchesMoney || !$writes) {
                continue;
            }

            $found[] = [
                'file' => $file,
                'scoped' => $this->namesItsRow($statement),
                'statement' => trim(preg_replace('/\s+/', ' ', $statement)),
            ];
        }

        return $found;
    }

    /**
     * Every statement in app/ and Modules/ that changes or deletes a row of a digital file, whether it moves the price, and whether the row
     * is found by itself or by its product. A statement that only adds a row changes none that exists.
     *
     * @return list<array{file: string, reprices: bool, scoped: bool, statement: string}>
     */
    private function writesOfDigitalFiles(): array
    {
        $found = [];

        foreach ($this->statementsLike(self::ON_DIGITAL_FILES) as [$file, , $statement]) {
            if (preg_match('/->(?:update|updateByParams|delete)\(/', $statement) !== 1) {
                continue;
            }

            $found[] = [
                'file' => $file,
                'reprices' => str_contains($statement, "'price'"),
                'scoped' => preg_match("/(?:where\(|params:)\s*\[\s*'(?:product_id|id)'\s*=>/", $statement) === 1,
                'statement' => trim(preg_replace('/\s+/', ' ', $statement)),
            ];
        }

        return $found;
    }

    /**
     * Every statement in app/ and Modules/ this pattern finds: its file, the source of that file, the statement and where it stands in it.
     *
     * @return iterable<array{0: string, 1: string, 2: string, 3: int}>
     */
    private function statementsLike(string $pattern): iterable
    {
        $root = dirname(__DIR__, 3);

        foreach (['app', 'Modules'] as $tree) {
            $directory = $root . '/' . $tree;
            if (!is_dir($directory)) {
                continue;
            }

            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory)) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $source = (string) file_get_contents($file->getPathname());
                preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE);
                foreach ($matches[0] as [$statement, $offset]) {
                    yield [str_replace($root . '/', '', $file->getPathname()), $source, $statement, $offset];
                }
            }
        }
    }
}
