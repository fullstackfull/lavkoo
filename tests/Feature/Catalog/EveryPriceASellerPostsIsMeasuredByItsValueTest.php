<?php

namespace Tests\Feature\Catalog;

use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A price a seller posts is measured by what it is worth, at every path that takes one.
 *
 * `'unit_price' => 'required|min:1'` reads as "a price of at least one" and is not. Laravel measures an attribute numerically
 * only when the rule set names a numeric TYPE; otherwise `min:` measures the STRING'S LENGTH. Measured in this application's
 * own validator before the fix:
 *
 *     min:1 given 'abc'    PASSES      three characters
 *     min:1 given '-7'     PASSES      two characters
 *     min:1 given '0'      PASSES      one character
 *     min:1 given '0.5'    PASSES      three characters, and below the minimum the rule states
 *     numeric|min:1 'abc'  refused
 *     numeric|gt:0 'abc'   refused
 *
 * So all four seller API paths -- v2's add and update, v3's add and update -- took `abc`, `-7` and `0` as the selling price of
 * a product, while the panel's two forms have always asked `required|numeric|gt:0`. v2 asked the same unTYPED question of a
 * purchase price and of tax.
 *
 * Each request here is refused on the CODE, which is posted as one another product already holds, so the row is never written
 * and what is read is only whether the price was among the refusals.
 */
class EveryPriceASellerPostsIsMeasuredByItsValueTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** A code another product already holds, so every request of this class is refused whatever it says about the price. */
    private const CODE_ALREADY_HELD = '100001';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createSellerTables();
        Cache::flush();
        $this->useTaxIncludedPrices();
        $this->insertCodedProduct(code: self::CODE_ALREADY_HELD, country: 'SA');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function pricesNoPathMayTake(): array
    {
        return [
            'a word'             => ['abc'],
            'a negative figure'  => ['-7'],
            'nothing at all'     => ['0'],
            'a word with digits' => ['12abc'],
        ];
    }

    #[DataProvider('pricesNoPathMayTake')]
    public function test_v2_add_refuses_a_selling_price_that_is_not_a_positive_number(string $price): void
    {
        $this->assertContains(
            'unit_price',
            $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, ['unit_price' => $price])),
            "the old app's add took `{$price}` as the selling price of a product",
        );
    }

    #[DataProvider('pricesNoPathMayTake')]
    public function test_v2_update_refuses_a_selling_price_that_is_not_a_positive_number(string $price): void
    {
        $own = $this->sellersOwnProduct();

        $this->assertContains(
            'unit_price',
            $this->refusals($this->v2UpdateAnswer($own, self::CODE_ALREADY_HELD, ['unit_price' => $price])),
            "the old app's edit took `{$price}` as the selling price of a product",
        );
    }

    #[DataProvider('pricesNoPathMayTake')]
    public function test_v3_add_refuses_a_selling_price_that_is_not_a_positive_number(string $price): void
    {
        $this->assertContains(
            'unit_price',
            $this->refusals($this->v3AddAnswer(self::CODE_ALREADY_HELD, [], ['unit_price' => $price])),
            "the seller app's add took `{$price}` as the selling price of a product",
        );
    }

    #[DataProvider('pricesNoPathMayTake')]
    public function test_v3_update_refuses_a_selling_price_that_is_not_a_positive_number(string $price): void
    {
        $own = $this->sellersOwnProduct();

        $this->assertContains(
            'unit_price',
            $this->refusals($this->v3UpdateAnswer($own, self::CODE_ALREADY_HELD, [], ['unit_price' => $price])),
            "the seller app's edit took `{$price}` as the selling price of a product",
        );
    }

    /**
     * A price below one is a price, and the rule that reads as `min:1` must not start refusing it.
     *
     * This is the half a careless fix breaks: typing the figure while keeping `min:1` would refuse every price under a whole
     * unit -- 0.50 of a currency -- which is what a great deal of this catalogue is sold at. The panel asks `gt:0`, and that
     * is the rule the four paths now ask.
     */
    public function test_every_seller_path_takes_a_price_below_one(): void
    {
        $own = $this->sellersOwnProduct();

        $took = [
            "v2's add"    => $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, ['unit_price' => '0.50'])),
            "v2's edit"   => $this->refusals($this->v2UpdateAnswer($own, self::CODE_ALREADY_HELD, ['unit_price' => '0.50'])),
            "v3's add"    => $this->refusals($this->v3AddAnswer(self::CODE_ALREADY_HELD, [], ['unit_price' => '0.50'])),
            "v3's edit"   => $this->refusals($this->v3UpdateAnswer($own, self::CODE_ALREADY_HELD, [], ['unit_price' => '0.50'])),
        ];

        foreach ($took as $path => $refusals) {
            $this->assertNotContains('unit_price', $refusals, "{$path} refuses a price of 0.50, which is a price");
            $this->assertContains('code', $refusals, "{$path} has to be refused on the code, or this class is writing rows");
        }
    }

    /** @return array<string, array{string}> */
    public static function figuresNoPathMayTake(): array
    {
        return [
            'a word'            => ['abc'],
            'a negative figure' => ['-7'],
        ];
    }

    #[DataProvider('figuresNoPathMayTake')]
    public function test_the_old_apps_purchase_price_is_a_number_or_it_is_refused(string $figure): void
    {
        $this->assertContains(
            'purchase_price',
            $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, ['purchase_price' => $figure])),
            "a purchase price of `{$figure}` was taken",
        );
    }

    #[DataProvider('figuresNoPathMayTake')]
    public function test_the_old_apps_tax_is_a_number_or_it_is_refused(string $figure): void
    {
        $this->assertContains(
            'tax',
            $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, ['tax' => $figure])),
            "a tax of `{$figure}` was taken",
        );
    }

    /** Both keep the zero they have always taken: a cost of nothing and no tax are real answers, and nothing is tightened here. */
    public function test_the_old_app_goes_on_taking_a_cost_of_nothing_and_no_tax(): void
    {
        $refusals = $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, ['purchase_price' => '0', 'tax' => '0']));

        $this->assertNotContains('purchase_price', $refusals);
        $this->assertNotContains('tax', $refusals);
    }

    /**
     * A word in the price with a percentage discount was a 500, and typing the rule does not close it on its own.
     *
     * The order is what matters. All four paths work the discount out where the validator is being ASSEMBLED -- v2's add at the
     * `$dis = ...` above its refusals, v3's add and edit the same -- and the refusals are only returned afterwards. So
     * `'abc' / 100` ran before any rule was consulted and PHP 8 raised a TypeError: the seller got a 500 from the very check
     * that exists to tell them the discount is too big, and `'unit_price' => 'required|numeric|gt:0'` cannot stop it, because
     * the arithmetic happens first.
     *
     * What closes it is reading the figure as a figure before using it as one, in the one place that now owns the question:
     * `App\Services\Catalog\TheDiscountAProductFormPosts`, which the panel's two forms already reached through
     * `ReadsThePostedDiscount` and which the two seller controllers now reach as well. A word is nothing off, the rules refuse
     * the word, and the seller reads the refusal.
     */
    public function test_a_word_in_the_price_is_refused_rather_than_divided_by_a_hundred(): void
    {
        $own = $this->sellersOwnProduct();
        $percentage = ['unit_price' => 'abc', 'discount_type' => 'percent', 'discount' => 10];

        $answers = [
            "v2's add"  => $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, $percentage)),
            "v2's edit" => $this->refusals($this->v2UpdateAnswer($own, self::CODE_ALREADY_HELD, $percentage)),
            "v3's add"  => $this->refusals($this->v3AddAnswer(self::CODE_ALREADY_HELD, [], $percentage)),
            "v3's edit" => $this->refusals($this->v3UpdateAnswer($own, self::CODE_ALREADY_HELD, [], $percentage)),
        ];

        foreach ($answers as $path => $refusals) {
            $this->assertContains('unit_price', $refusals, "{$path} took a word as a selling price");
        }
    }

    /** The four paths and the panel's six call sites now read the posted discount through one owner. */
    public function test_one_owner_reads_the_posted_discount_for_every_product_form(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
            'app/Http/Requests/Concerns/ReadsThePostedDiscount.php',
        ] as $path) {
            $source = file_get_contents(base_path($path));

            $this->assertStringContainsString(
                'TheDiscountAProductFormPosts',
                $source,
                "{$path} works a posted discount out without the owner of that question",
            );
            $this->assertDoesNotMatchRegularExpression(
                "/\\\$request\\['unit_price'\\]\s*\/\s*100/",
                $source,
                "{$path} still divides a posted price by a hundred by hand, which is the 500 this test is about",
            );
        }
    }

    /**
     * The census that holds this family closed reads rule LINES, so the four sites have to name the type on their own line.
     *
     * `tests/Unit/Ci/EveryFigureBoundedByItsLengthIsAccountedForTest` is the register; this is the statement a reader of the
     * seller API finds in the test that drove it.
     */
    public function test_each_of_the_four_paths_names_a_numeric_type_beside_its_bound(): void
    {
        $sites = [
            'app/Http/Controllers/RestAPI/v2/seller/ProductController.php' => ['unit_price', 'purchase_price', 'tax'],
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => ['unit_price'],
        ];

        foreach ($sites as $path => $fields) {
            $source = file_get_contents(base_path($path));

            foreach ($fields as $field) {
                preg_match_all("/'" . $field . "'\s*=>\s*'([^']*)'/", $source, $matches);

                $this->assertNotEmpty($matches[1], "{$path} no longer asks for {$field} on a line of its own");

                foreach ($matches[1] as $rules) {
                    $this->assertMatchesRegularExpression(
                        '/\b(numeric|integer|decimal|digits)\b/',
                        $rules,
                        "{$path} bounds {$field} with `{$rules}`, which measures how many characters it is",
                    );
                }
            }
        }
    }

    /** A product of this seller's own, so the edit paths reach their validator rather than refusing the caller. */
    private function sellersOwnProduct(): int
    {
        return $this->insertCodedProduct(code: 'SKU900', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
    }
}
