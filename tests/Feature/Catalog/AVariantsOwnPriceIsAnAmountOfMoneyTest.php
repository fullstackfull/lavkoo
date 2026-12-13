<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Http\Requests\ProductAddRequest;
use App\Http\Requests\ProductUpdateRequest;
use App\Models\Product;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A variant's own price is an amount of money, at all six product forms and at the two panel stock screens.
 *
 * `634457c7` bound the quantity a form posts per variant. The price sits one line above it in the same loop and was bound by nothing,
 * at seven sites: `ProductService::getVariations()`, which both panel forms reach, the add and edit paths of seller API v2 and v3, and
 * the two panel stock screens, which rebuild the same variation array in a loop of their own. Measured by handing a request to the two
 * panel writers with one attribute and one option posted:
 *
 *     posted price_S   stored variant price
 *     'banana'         TypeError: abs(): Argument #1 ($num) must be of type int|float, string given -- 500
 *     ''               the same TypeError
 *     '5abc'           the same TypeError
 *     '-5'             5          the opposite sign, converted and stored as the variant's price
 *     '-0.5'           0.5        likewise
 *     '4.7'            4.7
 *     '12.50'          12.5
 *     '1e3'            1000
 *     '0'              0
 *
 * So a seller who typed a minus sign sold at the positive price, and anything that was not a number at all was a 500 rather than a
 * refusal. A TypeError is an `Error` and not an `Exception`, so no `catch (Exception)` on any of those paths saw it.
 *
 * The bound is `PostedProductFigures::rules()`, the same rule set the quantity uses, extended to the `price_` prefix. The floor is the
 * one the form itself declares: `_sku-combinations.blade.php` writes the variant price as `<input type="number" min="0" step="0.01">`
 * and marks it `required`. So zero stays a price the screen offers -- a free variant -- where `unit_price` is `gt:0` as of `d9404bfc`,
 * and a fraction stays, because money is fractional and `step="0.01"` says so. What changes is a word, an empty box and a minus sign.
 */
class AVariantsOwnPriceIsAnAmountOfMoneyTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** A code the seeded catalogue already holds, so the API paths refuse for the figure and not for the code. */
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

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function figuresThatAreNotAnAmountOfMoney(): array
    {
        return [
            'a word' => ['banana'],
            'an empty box' => [''],
            'a negative figure' => ['-5'],
            'a word with digits in front' => ['5abc'],
            'a negative fraction' => ['-0.5'],
        ];
    }

    /** @return array<string, array{string, float}> */
    public static function pricesAVariantMayCarry(): array
    {
        return [
            'a whole number' => ['12', 12.0],
            'a free variant' => ['0', 0.0],
            'two decimal places, as the form declares' => ['12.50', 12.5],
            'a fraction' => ['4.7', 4.7],
            'exponent notation' => ['1e3', 1000.0],
        ];
    }

    #[DataProvider('figuresThatAreNotAnAmountOfMoney')]
    public function test_a_variants_own_price_is_refused_at_every_seller_api_path(string $posted): void
    {
        // v2 reads the attribute list as a posted array, v3 as a JSON string (`json_decode($request['choice_no'])`, before any refusal
        // is produced). The price fields are named the same way by both, which is the subject here.
        $asPostedArrays = ['choice_no' => [1], 'choice' => ['Size']];
        $asJsonStrings = ['choice_no' => json_encode([1]), 'choice' => json_encode(['Size'])];
        $variant = ['unit_price' => 10, 'choice_options_1' => ['S,M'],
            'price_S' => $posted, 'sku_S' => 'A1', 'qty_S' => 3, 'price_M' => 10, 'sku_M' => 'A2', 'qty_M' => 4];
        $own = $this->sellersOwnProduct();

        foreach ([
            'v2 add' => fn (): array => $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, $variant + $asPostedArrays)),
            'v2 edit' => fn (): array => $this->refusals($this->v2UpdateAnswer($own, self::CODE_ALREADY_HELD, $variant + $asPostedArrays)),
            'v3 add' => fn (): array => $this->refusals($this->v3AddAnswer(self::CODE_ALREADY_HELD, [], $variant + $asJsonStrings)),
            'v3 edit' => fn (): array => $this->refusals($this->v3UpdateAnswer($own, self::CODE_ALREADY_HELD, [], $variant + $asJsonStrings)),
        ] as $path => $answer) {
            $this->assertContains('price_S', $answer(), "{$path} took `{$posted}` as the price of a variant");
        }
    }

    #[DataProvider('figuresThatAreNotAnAmountOfMoney')]
    public function test_both_panel_forms_refuse_a_variants_own_price(string $posted): void
    {
        $variant = ['choice_no' => [1], 'choice' => ['Size'], 'choice_options_1' => ['S,M'],
            'price_S' => $posted, 'qty_S' => 3, 'price_M' => 10, 'qty_M' => 4];

        $this->assertContains('price_S', $this->addFormRefusals($variant), "the panel's add form took `{$posted}` as a variant's price");
        $this->assertContains('price_S', $this->updateFormRefusals($variant), "the panel's edit form took `{$posted}` as a variant's price");
    }

    #[DataProvider('pricesAVariantMayCarry')]
    public function test_a_price_a_variant_may_carry_is_taken_by_both_panel_forms_and_stored_as_itself(
        string $posted,
        float $stored,
    ): void {
        $variant = ['choice_no' => [1], 'choice' => ['Size'], 'choice_options_1' => ['S'], 'price_S' => $posted, 'qty_S' => 3];

        $this->assertNotContains('price_S', $this->addFormRefusals($variant), "`{$posted}` is an amount of money");
        $this->assertNotContains('price_S', $this->updateFormRefusals($variant), "`{$posted}` is an amount of money");

        $this->assertSame($stored, (float) $this->variantPriceTheAddFormWrites($variant), "the add form stored something else for `{$posted}`");
        $this->assertSame(
            $stored,
            (float) $this->variantPriceTheUpdateFormWrites($variant),
            "the edit form stored something else for `{$posted}`",
        );
    }

    public function test_a_minus_sign_no_longer_sells_the_variant_at_the_positive_price(): void
    {
        $this->assertSame(5, abs((int) '-5'), 'abs() is what turned a posted -5 into a price of five');

        $variant = ['choice_no' => [1], 'choice' => ['Size'], 'choice_options_1' => ['S'], 'price_S' => '-5', 'qty_S' => 3];

        $this->assertContains('price_S', $this->addFormRefusals($variant), 'the add form still flips the sign of a variant price');
        $this->assertContains('price_S', $this->updateFormRefusals($variant), 'the edit form still flips the sign of a variant price');
    }

    public function test_the_rules_ask_a_variants_price_and_its_quantity_the_same_question(): void
    {
        $rules = PostedProductFigures::rules(fields: ['price_S', 'qty_S']);

        $this->assertSame($rules['qty_S'], $rules['price_S'], 'one of the two figures a variant carries is asked a weaker question');
        $this->assertSame('required|numeric|min:0', $rules['price_S']);
    }

    /**
     * Every site that writes a variant's price from a posted figure, with its comments stripped, so that a new one cannot appear
     * unbound. `abs()` is left in the two panel stock screens' own loop until that pair is bound in its own commit; here the census
     * only pins that the list of sites has not grown.
     *
     * Seven until 2026-12-13, four since. The four seller API writers' copies of the combination loop -- two in v2, two in v3 --
     * became one, `App\Services\Catalog\TheVariantsASellerFormPosts::variantsPostedFor()`, so the two seller controllers are
     * kept in this list at ZERO: a copy reappearing in either of them is what that entry catches.
     */
    public function test_the_sites_that_price_a_variant_from_a_posted_figure_are_the_four_that_were_measured(): void
    {
        $measured = [
            'app/Http/Controllers/Admin/Product/ProductController.php' => 1,
            'app/Http/Controllers/Vendor/Product/ProductController.php' => 1,
            'app/Http/Controllers/RestAPI/v2/seller/ProductController.php' => 0,
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => 0,
            'app/Services/Catalog/TheVariantsASellerFormPosts.php' => 1,
            'app/Services/ProductService.php' => 1,
        ];

        foreach ($measured as $path => $sites) {
            $this->assertSame(
                $sites,
                preg_match_all(
                    // Not `. str_replace` as it read until 2026-12-13: the owner computes the field name one line above the
                    // read, so the pattern that matched the inline shape matched the owner at zero and said the site was gone.
                    '/\$request\[\'price_\' \. /',
                    (string) preg_replace(
                        ['#/\*.*?\*/#s', '#//[^\n]*#'],
                        '',
                        (string) file_get_contents(base_path($path)),
                    ),
                ),
                $path . ' prices a variant from a posted figure in a different number of places than the four that were measured',
            );
        }
    }

    // ---- harness -------------------------------------------------------------------------------------------------------------------

    /** The product this seller owns, so an edit request has something of its own to edit. */
    private function sellersOwnProduct(): int
    {
        return $this->insertCodedProduct(code: 'OWN100', country: 'SA', extra: ['user_id' => 5, 'added_by' => 'seller']);
    }

    /** @param array<string, mixed> $input */
    private function panelFields(array $input): array
    {
        return $input + [
            'name' => ['Serum'], 'lang' => ['en'], 'description' => ['A serum'], 'code' => 'SER12345', 'category_id' => 1,
            'product_type' => 'physical', 'unit' => 'pc', 'unit_price' => 10, 'tax' => 0, 'tax_type' => 'percent',
            'tax_model' => 'exclude', 'discount' => 0, 'discount_type' => 'percent', 'current_stock' => 5,
            'minimum_order_qty' => 1, 'shipping_cost' => 0, 'existing_thumbnail' => 'existing.webp',
        ];
    }

    /** @param array<string, mixed> $input */
    private function addFormRefusals(array $input): array
    {
        $request = ProductAddRequest::create('/admin/products/add', 'POST', $this->panelFields($input));

        return Validator::make($request->all(), $request->rules())->errors()->keys();
    }

    /** @param array<string, mixed> $input */
    private function updateFormRefusals(array $input): array
    {
        $productId = $this->sellersOwnProduct();
        $base = Request::create("/admin/products/update/{$productId}", 'POST', $this->panelFields($input));
        $request = ProductUpdateRequest::createFrom($base, new ProductUpdateRequest(app(ProductRepositoryInterface::class)));
        $request->setRouteResolver(static fn () => new class($productId) {
            public function __construct(private readonly int $id)
            {
            }

            public function parameter(string $name, mixed $default = null): int
            {
                return $this->id;
            }
        });

        return Validator::make($request->all(), $request->rules())->errors()->keys();
    }

    /** @param array<string, mixed> $input */
    private function variantPriceTheAddFormWrites(array $input): mixed
    {
        $request = Request::create('/admin/products/add', 'POST', $this->panelFields($input));
        $data = app(ProductService::class)->getAddProductData(request: $request, addedBy: 'admin', shopId: 1);

        return (json_decode((string) $data['variation'], true)[0] ?? [])['price'] ?? null;
    }

    /** @param array<string, mixed> $input */
    private function variantPriceTheUpdateFormWrites(array $input): mixed
    {
        $product = Product::withoutGlobalScopes()->findOrFail($this->sellersOwnProduct());
        $request = Request::create('/admin/products/update/1', 'POST', $this->panelFields($input));
        $data = app(ProductService::class)->getUpdateProductData(request: $request, product: $product, updateBy: 'admin');

        return (json_decode((string) $data['variation'], true)[0] ?? [])['price'] ?? null;
    }
}
