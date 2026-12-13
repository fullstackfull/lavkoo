<?php

namespace Tests\Feature\Catalog;

use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The two refusals the v3 seller product forms make in the same words, and which nothing drove.
 *
 * `add_new` and `updateProduct` of `app/Http/Controllers/RestAPI/v3/seller/ProductController.php` share a 43-line block --
 * `add_new` 643-689 against `updateProduct` 1029-1081 -- that is the same code token for token apart from one comment and the
 * line-wrapping of one `errors()->add()` call. It makes FOUR refusals:
 *
 *     files          a preview file over the installation's limit, or carrying an extension no upload may carry
 *     digital_files  the same two questions of every digital file the form posts
 *     tax            a product posted with no tax where the setup in force is product-wise
 *     unit_price     a discount at or above the selling price
 *
 * The first two are driven through both endpoints by {@see EveryPathThatTakesASellersUploadRefusesWhatTheInstallationWillNotTakeTest}.
 * The last two were named by no test in `tests/Feature` at all, which is why they are driven here BEFORE the block is collapsed
 * into one method: a refusal nothing drives cannot be moved and shown to have survived the move.
 *
 * Every request posts a code another product already holds, so each is refused whatever it says about tax or the discount and
 * no row is ever written; what each case reads is only what the answer said about its own field.
 */
class BothV3ProductFormsRefuseTheSameTaxAndDiscountTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** The sentence the block adds under `unit_price`, which is the key's own English and not a translated word. */
    private const DISCOUNT_REFUSAL = 'Discount can not be more or equal to the price!';

    /**
     * What the block says under `tax`: `translate('Please_add_your_product_tax')` with the `!` the call appends.
     *
     * The underscores are gone because no locale file holds that key, so `translate()` hands back the key humanised --
     * the measured answer, not the literal the source reads. A locale that ever gains the key changes this sentence,
     * and this case is where that shows.
     */
    private const TAX_REFUSAL = 'Please add your product tax!';

    private int $sellersProductId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createSellerTables();
        Cache::flush();

        $this->insertCodedProduct(code: 'SKU100');
        $this->sellersProductId = $this->insertCodedProduct(
            code: 'SKU200',
            extra: ['added_by' => 'seller', 'user_id' => 5],
        );
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    public function test_the_add_form_refuses_a_product_that_names_no_tax_where_the_setup_is_product_wise(): void
    {
        $this->useProductWiseTax();

        $answer = $this->v3AddAnswer('SKU100', extra: ['unit_price' => 100]);

        $this->assertSame([self::TAX_REFUSAL], $this->refusalsAboutTheField($answer, 'tax'));
    }

    public function test_the_update_form_refuses_a_product_that_names_no_tax_in_the_same_words(): void
    {
        $this->useProductWiseTax();

        $answer = $this->v3UpdateAnswer($this->sellersProductId, 'SKU100', extra: ['unit_price' => 100]);

        $this->assertSame([self::TAX_REFUSAL], $this->refusalsAboutTheField($answer, 'tax'));
    }

    public function test_a_product_that_names_its_tax_is_refused_nothing_about_tax(): void
    {
        $this->useProductWiseTax();

        $answer = $this->v3AddAnswer('SKU100', extra: ['unit_price' => 100, 'tax_ids' => json_encode([1])]);

        $this->assertSame([], $this->refusalsAboutTheField($answer, 'tax'));
    }

    public function test_a_tax_setup_that_is_not_product_wise_asks_for_no_tax(): void
    {
        $this->useTaxIncludedPrices();

        $answer = $this->v3AddAnswer('SKU100', extra: ['unit_price' => 100]);

        $this->assertSame([], $this->refusalsAboutTheField($answer, 'tax'));
    }

    public function test_the_add_form_refuses_a_discount_that_equals_the_price(): void
    {
        $this->useTaxIncludedPrices();

        $answer = $this->v3AddAnswer('SKU100', extra: ['unit_price' => 100, 'discount' => 100, 'discount_type' => 'flat']);

        $this->assertSame([self::DISCOUNT_REFUSAL], $this->refusalsAboutTheField($answer, 'unit_price'));
    }

    public function test_the_update_form_refuses_a_discount_that_equals_the_price_in_the_same_words(): void
    {
        $this->useTaxIncludedPrices();

        $answer = $this->v3UpdateAnswer(
            $this->sellersProductId,
            'SKU100',
            extra: ['unit_price' => 100, 'discount' => 100, 'discount_type' => 'flat'],
        );

        $this->assertSame([self::DISCOUNT_REFUSAL], $this->refusalsAboutTheField($answer, 'unit_price'));
    }

    public function test_a_discount_above_the_price_is_refused_by_both_forms(): void
    {
        $this->useTaxIncludedPrices();
        $extra = ['unit_price' => 100, 'discount' => 150, 'discount_type' => 'flat'];

        $this->assertSame(
            [self::DISCOUNT_REFUSAL],
            $this->refusalsAboutTheField($this->v3AddAnswer('SKU100', extra: $extra), 'unit_price'),
        );
        $this->assertSame(
            [self::DISCOUNT_REFUSAL],
            $this->refusalsAboutTheField($this->v3UpdateAnswer($this->sellersProductId, 'SKU100', extra: $extra), 'unit_price'),
        );
    }

    /**
     * The one asymmetry of the pair that is correct, pinned so a later reader does not "fix" it.
     *
     * `add_new` registers `$validator->after($this->marketGuard())` and `updateProduct` does not. `marketGuard()` asks
     * `whyItMayNotCreateInAMarket()` -- whether this seller may CREATE in the market they are working in. An update has
     * already settled that question before its validator runs: the product is fetched through `productOfThisShop()`, whose
     * `where` is the seller's own pair plus the market grant, and a product outside the grant is a 404 and never reaches the
     * rules. Adding the guard to the edit form would ask a creation question of a product that exists.
     */
    public function test_only_the_add_form_asks_whether_the_seller_may_create_in_this_market(): void
    {
        $source = file_get_contents(base_path('app/Http/Controllers/RestAPI/v3/seller/ProductController.php'));
        $addForm = $this->theBodyOf($source, 'public function add_new(');
        $editForm = $this->theBodyOf($source, 'public function updateProduct(');

        $this->assertStringContainsString('$validator->after($this->marketGuard());', $addForm);
        $this->assertStringNotContainsString('marketGuard', $editForm);
        $this->assertStringContainsString('$this->productOfThisShop($request,', $editForm, 'the edit form settles the market by finding the product, which is what makes the guard unnecessary');
    }

    /** Both forms make their shared refusals through the one owner, not through a copy of their own. */
    public function test_neither_form_carries_its_own_copy_of_the_shared_refusals(): void
    {
        $source = file_get_contents(base_path('app/Http/Controllers/RestAPI/v3/seller/ProductController.php'));

        foreach (['public function add_new(', 'public function updateProduct('] as $form) {
            $body = $this->theBodyOf($source, $form);

            $this->assertStringContainsString('$this->refuseWhatBothOfThisApisProductFormsRefuse(', $body, $form . ' no longer calls the owner of its four shared refusals');
            $this->assertStringContainsString('$this->refuseAReadyDigitalFileTheInstallationWillNotTake(', $body, $form . ' no longer calls the owner of the fifth');
            $this->assertStringNotContainsString("translate('Please_add_your_product_tax')", $body, $form . ' has grown its own copy of the tax refusal again');
            $this->assertStringNotContainsString('Discount can not be more or equal to the price!', $body, $form . ' has grown its own copy of the discount refusal again');
        }
    }

    /** One method's source, from its signature to the line that closes it at the class's own indentation. */
    private function theBodyOf(string $source, string $signature): string
    {
        $start = strpos($source, $signature);
        $this->assertNotFalse($start, $signature . ' is no longer in the controller');

        $end = strpos($source, "\n    }\n", $start);
        $this->assertNotFalse($end, $signature . ' does not close where a method of this class closes');

        return substr($source, $start, $end - $start);
    }

    public function test_a_discount_below_the_price_is_refused_by_neither(): void
    {
        $this->useTaxIncludedPrices();
        $extra = ['unit_price' => 100, 'discount' => 10, 'discount_type' => 'flat'];

        $this->assertSame([], $this->refusalsAboutTheField($this->v3AddAnswer('SKU100', extra: $extra), 'unit_price'));
        $this->assertSame(
            [],
            $this->refusalsAboutTheField($this->v3UpdateAnswer($this->sellersProductId, 'SKU100', extra: $extra), 'unit_price'),
        );
    }
}
