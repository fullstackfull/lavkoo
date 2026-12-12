<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\RestAPI\v3\seller\ProductController as SellerProductControllerV3;
use App\Http\Controllers\Vendor\Product\ProductController as VendorProductController;
use App\Models\Seller;
use App\Services\Catalogue\ShelfQuantity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Four doors write `products.current_stock` from a figure a caller posted, and they gave four different answers to the same figure.
 * Measured on this tree against one product whose shelf stood at 10, before the change this test drives:
 *
 *     posted      v3 updateProductQuantity   v3 updateRestockQuantity   vendor panel     admin panel
 *     'banana'    200, wrote 'banana'        200, wrote 'banana'        wrote 'banana'   wrote 'banana'
 *     '-5'        200, wrote -5              403, shelf unchanged       refused          refused
 *     '4.7'       200, wrote 4.7             200, wrote 4.7             wrote 4.7        wrote 4.7
 *     ''          200, wrote ''              403, shelf unchanged       refused          refused
 *     '0'         200, wrote 0               200, wrote 0               wrote 0          wrote 0
 *
 * Three of the four asked `$posted >= 0`. That comparison refuses a negative and nothing else, because `'banana' >= 0` is TRUE in PHP 8,
 * and `'4.7' >= 0` is true as well. `updateProductQuantity` asked nothing at all, which is why it alone stored -5: a shelf of minus five
 * units, which every `current_stock > 0` clause in the catalogue reads as out of stock while the restock screens display a figure no
 * stocktake can produce.
 *
 * What a word does to the row is an ENGINE question. `products.current_stock` is an INTEGER column. SQLite stores the string as it stands,
 * so the row reads back as 'banana' and the model's `integer` cast turns it into 0 -- a silent emptying of the shelf. MySQL and MariaDB in
 * strict mode refuse the UPDATE, which the operator sees as HTTP 500 and the seller app as an unhandled error. One posted figure, three
 * outcomes, chosen by which database an installation happens to run. That is why this is driven at the doors and not only reasoned about.
 *
 * All four now ask `ShelfQuantity::unitsOnTheShelf()`, which is `filter_var($value, FILTER_VALIDATE_INT)` with a floor of 0 -- the same
 * function `CartManager::wholeUnitsACustomerMayOrder()` asks of a cart line and `ProductBarcodeSheetService::isAllowedQuantity()` asks of
 * a sheet of labels, so the tree now has one way of asking whether something is a number of units. The floor is 0 and not 1 because an
 * empty shelf is a real answer where an order of nothing is not. What a door DOES about a refusal is unchanged: the API pair answer the
 * 403 `update_fail` they already answered, the panels show the toast they already showed.
 *
 * Two things this deliberately does not do.
 *
 * The refusal the panels show is `product_quantity_can_not_be_less_than_0_`, and it now stands for a word and a fraction as well as for a
 * negative, so it names one of three reasons. That key has no text in ANY of the seven locales (`ae`, `bd`, `en`, `es`, `in`, `ks`, `sa`),
 * so every reader already gets the humanised English key; it is one of the 1,198 the branch measured and left, because the wording of an
 * untranslated key is the owner's to choose and not a session's. The rule is a defect and is fixed here; the sentence is not.
 *
 * A fifth group of sites answers differently again and is left for its own commit: `ProductService::getAddProductData` and
 * `getUpdateProductData`, and the add paths of seller API v2 and v3, cast to `(int)` and then take `abs()`. `abs((int) 'banana')` is 0, so
 * a word empties the shelf silently; `abs((int) '-5')` is 5, so a posted -5 becomes a shelf of FIVE units -- the opposite sign, stored as
 * a fact. Those are the product add and edit forms rather than the stock screens, they have validators of their own to be named in, and a
 * seller who posts a negative there is currently told nothing at all. The last test here pins that they still do it, so the commit that
 * changes them has to change this test and say so.
 */
class AShelfFigureIsAWholeNumberOfUnitsTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    private const SELLER = 9;

    /** Product 5 of the seeded catalogue: added by seller 9, which is what the vendor panel and the seller API both scope to. */
    private const OWN_PRODUCT = 5;

    private const SHELF_BEFORE = 10;

    /** Every file that writes `current_stock` from a figure a caller posted. */
    private const FILES_THAT_WRITE_THE_SHELF = [
        'app/Http/Controllers/Admin/Product/ProductController.php',
        'app/Http/Controllers/Vendor/Product/ProductController.php',
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
        'app/Services/ProductService.php',
    ];

    /** The four stock screens: each asks the judge and each is driven above. */
    private const JUDGED = [
        'app/Http/Controllers/Admin/Product/ProductController.php::updateQuantity',
        'app/Http/Controllers/Vendor/Product/ProductController.php::updateQuantity',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php::updateProductQuantity',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php::updateRestockQuantity',
    ];

    /** The product forms, left for their own commit: four take `abs()`, two write the posted figure raw. */
    private const THE_FORMS_STILL_TO_READ = [
        'app/Services/ProductService.php::getAddProductData' => 'abs',
        'app/Services/ProductService.php::getUpdateProductData' => 'abs',
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php::add_new' => 'abs',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php::add_new' => 'abs',
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php::update' => 'raw',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php::updateProduct' => 'raw',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
        $this->putTheShelfBack();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function putTheShelfBack(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['current_stock' => self::SHELF_BEFORE, 'variation' => '[]']);
    }

    private function shelf(): mixed
    {
        return DB::table('products')->where('id', self::OWN_PRODUCT)->value('current_stock');
    }

    private function sellerRequest(mixed $posted): Request
    {
        $request = Request::create('/api/v3/seller/products/quantity', 'POST', [
            'product_id' => self::OWN_PRODUCT,
            'current_stock' => $posted,
            'variation' => '[]',
        ]);
        $request['seller'] = (new Seller())->forceFill(['id' => self::SELLER]);
        $this->app->instance('request', $request);

        return $request;
    }

    private function panelRequest(mixed $posted): Request
    {
        return Request::create('/panel/product/quantity', 'POST', [
            'product_id' => self::OWN_PRODUCT,
            'current_stock' => $posted,
        ]);
    }

    /** @return list<string> the messages the panel put in front of the operator */
    private function toasts(): array
    {
        return array_map(
            static fn (array $message): string => (string) $message['message'],
            session('laravel-toaster-magic::messages', []),
        );
    }

    /** @return array<string, list<mixed>> */
    public static function figuresThatAreNotUnits(): array
    {
        return [
            'a word' => ['banana'],
            'a negative' => ['-5'],
            'a fraction' => ['4.7'],
            'nothing at all' => [''],
            'a word that starts with a digit' => ['5abc'],
            'exponent notation' => ['1e3'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function figuresThatAreUnits(): array
    {
        return [
            'an empty shelf' => ['0', 0],
            'a full one' => ['12', 12],
            'spaces around it' => [' 12 ', 12],
            'a signed figure' => ['+7', 7],
            'an integer rather than a string' => [24, 24],
        ];
    }

    #[DataProvider('figuresThatAreNotUnits')]
    public function test_the_seller_apis_two_stock_doors_refuse_a_figure_that_is_not_units(mixed $posted): void
    {
        foreach (['updateProductQuantity', 'updateRestockQuantity'] as $door) {
            $this->putTheShelfBack();

            $answer = app(SellerProductControllerV3::class)->{$door}($this->sellerRequest($posted));

            $this->assertSame(403, $answer->getStatusCode(), $door . ' accepted ' . var_export($posted, true) . ' as a number of units');
            $this->assertSame(
                self::SHELF_BEFORE,
                (int) $this->shelf(),
                $door . ' wrote ' . var_export($this->shelf(), true) . ' into an integer column from ' . var_export($posted, true),
            );
        }
    }

    #[DataProvider('figuresThatAreNotUnits')]
    public function test_both_panels_refuse_a_figure_that_is_not_units_and_say_so(mixed $posted): void
    {
        foreach ([AdminProductController::class, VendorProductController::class] as $panel) {
            $this->putTheShelfBack();
            $this->actingAs((new Seller())->forceFill(['id' => self::SELLER]), 'seller');

            app($panel)->updateQuantity($this->panelRequest($posted));

            $this->assertSame(
                self::SHELF_BEFORE,
                (int) $this->shelf(),
                $panel . ' wrote ' . var_export($this->shelf(), true) . ' from ' . var_export($posted, true),
            );
            $this->assertContains(
                translate('product_quantity_can_not_be_less_than_0_'),
                $this->toasts(),
                $panel . ' refused ' . var_export($posted, true) . ' without telling the operator anything',
            );
        }
    }

    #[DataProvider('figuresThatAreUnits')]
    public function test_every_door_writes_the_same_whole_number_of_units(mixed $posted, int $expected): void
    {
        foreach (['updateProductQuantity', 'updateRestockQuantity'] as $door) {
            $this->putTheShelfBack();

            $answer = app(SellerProductControllerV3::class)->{$door}($this->sellerRequest($posted));

            $this->assertSame(200, $answer->getStatusCode(), $door . ' refused ' . var_export($posted, true));
            $this->assertSame($expected, (int) $this->shelf(), $door . ' stored ' . var_export($this->shelf(), true));
        }

        foreach ([AdminProductController::class, VendorProductController::class] as $panel) {
            $this->putTheShelfBack();
            $this->actingAs((new Seller())->forceFill(['id' => self::SELLER]), 'seller');

            app($panel)->updateQuantity($this->panelRequest($posted));

            $this->assertSame($expected, (int) $this->shelf(), $panel . ' stored ' . var_export($this->shelf(), true));
        }
    }

    public function test_an_empty_shelf_is_a_real_answer_and_is_not_confused_with_no_answer(): void
    {
        $this->assertSame(0, ShelfQuantity::unitsOnTheShelf('0'));
        $this->assertSame(0, ShelfQuantity::unitsOnTheShelf(0));
        $this->assertNull(ShelfQuantity::unitsOnTheShelf(''));
        $this->assertNull(ShelfQuantity::unitsOnTheShelf(null));
    }

    public function test_the_judge_answers_the_number_a_figure_names_and_null_for_everything_else(): void
    {
        $this->assertSame(270, ShelfQuantity::unitsOnTheShelf('270'));
        $this->assertSame(7, ShelfQuantity::unitsOnTheShelf(' 7 '));
        $this->assertNull(ShelfQuantity::unitsOnTheShelf('-1'));
        $this->assertNull(ShelfQuantity::unitsOnTheShelf('012'));
        $this->assertNull(ShelfQuantity::unitsOnTheShelf('2.0'));
        $this->assertNull(ShelfQuantity::unitsOnTheShelf([]));

        // Recorded rather than relied on: `filter_var` reads a boolean true as 1 and a boolean false as not an integer at all, so
        // the judge is asymmetric about a type no HTTP form can post. A JSON body could carry one; the first cut of this test
        // asserted null for `true` and was wrong about the tool rather than about the shelf.
        $this->assertSame(1, ShelfQuantity::unitsOnTheShelf(true));
        $this->assertNull(ShelfQuantity::unitsOnTheShelf(false));
    }

    /**
     * Read per METHOD, not per file, and over every file that writes the column -- a partition, so that a new writer cannot appear
     * unread.
     *
     * The first cut read whole files and failed twice, on two sites that write nothing.
     * `Vendor\Product\ProductController::update()` holds `if ($request['current_stock'] > 0)`, which is the test for whether there
     * is now stock to tell the waiting customers about; its figure reaches the column through `ProductService`. And
     * `Admin\Product\ProductController::getStockLimitList()` holds `$orderBy = ['current_stock' => 'desc']`, which sorts a list.
     * A census that cannot tell a write from a notification or a sort reports the wrong site, so a method counts here only if it
     * both writes the column AND reads the figure from the request.
     */
    public function test_every_method_that_writes_a_posted_shelf_figure_is_accounted_for(): void
    {
        $found = [];
        foreach (self::FILES_THAT_WRITE_THE_SHELF as $file) {
            foreach (array_keys($this->methodsThatWriteTheShelf($file)) as $method) {
                $found[] = $file . '::' . $method;
            }
        }
        sort($found);

        $accounted = [...self::JUDGED, ...array_keys(self::THE_FORMS_STILL_TO_READ)];
        sort($accounted);

        $this->assertSame(
            $accounted,
            $found,
            'a method writes products.current_stock from a posted figure and is in neither list: either it asks'
            . ' ShelfQuantity::unitsOnTheShelf() and belongs in JUDGED, or it is a product form and belongs in'
            . ' THE_FORMS_STILL_TO_READ with what it currently does to the figure',
        );
        $this->assertCount(10, $found, 'ten methods write this one column from a figure a caller posted');
    }

    public function test_no_stock_screen_judges_the_shelf_by_a_bare_comparison(): void
    {
        foreach (self::JUDGED as $door) {
            [$file, $method] = explode('::', $door);
            $code = $this->methodsThatWriteTheShelf($file)[$method] ?? '';

            $this->assertNotSame('', $code, $door . ' is no longer a method that writes the shelf from a posted figure');
            $this->assertSame(
                0,
                preg_match_all('/(?:\$stockCount|\$request(?:\[\'current_stock\'\]|->current_stock))\s*>=?\s*0\b/', $code),
                $door . ' decides whether a posted shelf figure is units by comparing it with 0, which lets a word through',
            );
            $this->assertStringContainsString(
                'ShelfQuantity::unitsOnTheShelf(',
                $code,
                $door . ' writes current_stock without asking the one judge for it',
            );
        }
    }

    /**
     * The product forms, pinned so that changing them is a decision and not a drift.
     *
     * Four take `abs((int) $posted)`: a word becomes 0, so the shelf empties silently, and a posted -5 becomes a shelf of FIVE --
     * the opposite sign, stored as a fact. The other two write the posted figure with nothing asked of it at all, exactly as
     * `updateProductQuantity` did before this commit. Both of those are the EDIT paths, and they hold a second defect worth its own
     * reading: `$stock_count` is computed above the write (summing the variation quantities, or casting the posted figure) and then
     * never read, while the write takes `$request->current_stock` raw -- so editing a product with variations throws the variation
     * total away, where the matching ADD path uses it.
     */
    public function test_the_product_forms_still_answer_the_figure_their_own_way(): void
    {
        $this->assertSame(0, abs((int) 'banana'), 'a word cast to an integer is 0, so abs() cannot tell it from an empty shelf');
        $this->assertSame(5, abs((int) '-5'), 'abs() turns a posted -5 into a shelf of five units');

        foreach (self::THE_FORMS_STILL_TO_READ as $form => $shape) {
            [$file, $method] = explode('::', $form);
            $code = $this->methodsThatWriteTheShelf($file)[$method] ?? '';

            $this->assertNotSame('', $code, $form . ' is no longer a method that writes the shelf from a posted figure');
            $this->assertStringNotContainsString(
                'ShelfQuantity::unitsOnTheShelf(',
                $code,
                $form . ' now asks the judge, which is the right answer -- move it into JUDGED and drive it',
            );
            $this->assertSame(
                $shape === 'abs' ? 1 : 0,
                preg_match_all('/abs\(\$stock_?[Cc]ount\)/', $code),
                $form . ' no longer handles the figure the way this test records (' . $shape . ')',
            );
        }
    }

    /**
     * The methods of one file that write `current_stock` from the request, with their comments stripped -- a statement about what
     * code does has to read code, and each judged method now explains, in a comment that quotes it, the comparison it replaced.
     *
     * @return array<string, string> method name => its code
     */
    private function methodsThatWriteTheShelf(string $path): array
    {
        $source = (string) preg_replace(
            ['#/\*.*?\*/#s', '#//[^\n]*#'],
            '',
            (string) file_get_contents(base_path($path)),
        );
        $pieces = preg_split('/(?=\n    (?:public|protected|private|static)?\s*function\s)/', $source) ?: [];

        $writers = [];
        foreach ($pieces as $piece) {
            $writesTheColumn = str_contains($piece, "'current_stock' =>") || preg_match('/->current_stock\s*=[^=]/', $piece) === 1;
            $fromThePostedFigure = preg_match('/\$request(?:\[\'current_stock\'\]|->current_stock)|\$stock_?[Cc]ount/', $piece) === 1;
            if (!$writesTheColumn || !$fromThePostedFigure) {
                continue;
            }
            preg_match('/function\s+(\w+)/', $piece, $named);
            $writers[$named[1] ?? 'unknown'] = $piece;
        }

        return $writers;
    }
}
