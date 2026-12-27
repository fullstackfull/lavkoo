<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Http\Requests\ProductAddRequest;
use App\Http\Requests\ProductUpdateRequest;
use App\Models\Product;
use App\Services\Catalogue\PostedProductFigures;
use App\Services\Catalogue\ShelfQuantity;
use App\Services\ProductService;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The six product forms agree on what a shelf is: the admin and vendor panels' add and edit, and seller API v2 and v3's add and edit.
 *
 * `049e383d` gave the four STOCK screens one answer, through `ShelfQuantity::unitsOnTheShelf()`. The six FORMS are the other half of the
 * same column, and before this they answered three more ways again. Measured on the panel's own two writers, by handing a request to
 * `ProductService::getAddProductData()` and `getUpdateProductData()` and reading the `current_stock` each returned:
 *
 *     posted      getAddProductData   getUpdateProductData
 *     'banana'    0                   0
 *     '-5'        5                   5
 *     '4.7'       4                   4
 *     ''          0                   0
 *     '1e3'       1000                1000
 *
 * `abs((int) $posted)`, so a word was an empty shelf and a posted MINUS FIVE was a shelf of FIVE. No validator on any of the six named
 * `current_stock` at all: `grep -c current_stock app/Http/Requests/` was 0, and neither seller API validator mentioned it.
 *
 * With variants the figure is the sum of the posted per-variant quantities instead, and there the posted STRING reached the arithmetic.
 * Measured on the panel's add, one attribute with two options:
 *
 *     qty_S       qty_M   posted total   getAddProductData
 *     '3'         '4'     '99'           7           the posted total is ignored, which is right
 *     '-5'        '4'     '99'           9           abs(-5) = 5, so the seller's minus five counted as plus five
 *     'banana'    '4'     '99'           TypeError: abs(): Argument #1 ($num) must be of type int|float, string given
 *     ''          '4'     '99'           TypeError, the same one
 *     '4.7'       '4'     '99'           8           the variant JSON holds 4.7 and the shelf says 8
 *
 * -- a 500 on the form, from a field the form itself invents the name of (`qty_Red-S`), which is why no static rule set could name it and
 * why `PostedProductFigures::rules()` takes the posted field names. The two seller API add paths reach the same crash one step
 * earlier, through `$stock_count += $item['qty']`: `Unsupported operand types: int + string`.
 *
 * And the two seller API EDIT paths computed that sum and threw it away, writing `$request->current_stock` raw. So one form saved twice
 * gave the shelf two definitions -- an add wrote the sum of the variants, an edit of the same product wrote whatever the top-level box
 * held. Both apps disable that box while variants exist and fill it with their own sum
 * (`addProduct/controllers/variation_controller.dart::calculateVariationQuantity()`), so a shipped client sent the same figure either way
 * and the divergence never showed; a plain POST sets the two independently.
 *
 * What this does NOT change: a fraction. Both apps' quantity boxes are `CustomTextFieldWidget(isAmount: true)`, whose formatter is
 * `FilteringTextInputFormatter.allow(RegExp(r'[0-9.]'))`, so a seller can type `4.7` on a shipped screen and the server stores 4.
 * Refusing that is a decision about what a seller may type, and `test_a_fraction_is_still_taken_and_still_stored_as_whole_units` pins
 * today's answer so the deferral is visible rather than assumed.
 */
class TheProductFormsAgreeOnWhatTheShelfIsTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** A code another product already holds, so a request of this class writes nothing whatever it says about the shelf. */
    private const CODE_ALREADY_HELD = '100001';

    /** The files that build what a product form writes into `products.current_stock`. */
    private const FILES_THAT_WRITE_A_FORMS_SHELF = [
        'app/Services/ProductService.php',
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
    ];

    /** Every panel route that hands a request to the two service builders, and the request class it is typed to. */
    private const PANEL_ROUTES_AND_THEIR_REQUEST_CLASS = [
        'app/Http/Controllers/Admin/Product/ProductController.php::add' => ProductAddRequest::class,
        'app/Http/Controllers/Admin/Product/ProductController.php::update' => ProductUpdateRequest::class,
        'app/Http/Controllers/Vendor/Product/ProductController.php::add' => ProductAddRequest::class,
        'app/Http/Controllers/Vendor/Product/ProductController.php::update' => ProductUpdateRequest::class,
    ];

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
    public static function figuresThatAreNotACountOfUnits(): array
    {
        return [
            'a word' => ['banana'],
            'a negative figure' => ['-5'],
            'a word with digits in front' => ['5abc'],
            'a negative fraction' => ['-0.5'],
        ];
    }

    // ---- the four seller API paths -------------------------------------------------------------------------------------------------

    #[DataProvider('figuresThatAreNotACountOfUnits')]
    public function test_seller_api_v2_add_refuses_a_shelf_figure_that_is_not_a_count_of_units(string $posted): void
    {
        $this->assertContains(
            'current_stock',
            $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, ['unit_price' => 10, 'current_stock' => $posted])),
            "the old app's add took `{$posted}` as a shelf",
        );
    }

    #[DataProvider('figuresThatAreNotACountOfUnits')]
    public function test_seller_api_v2_edit_refuses_a_shelf_figure_that_is_not_a_count_of_units(string $posted): void
    {
        $this->assertContains(
            'current_stock',
            $this->refusals($this->v2UpdateAnswer($this->sellersOwnProduct(), self::CODE_ALREADY_HELD, ['unit_price' => 10, 'current_stock' => $posted])),
            "the old app's edit took `{$posted}` as a shelf",
        );
    }

    #[DataProvider('figuresThatAreNotACountOfUnits')]
    public function test_seller_api_v3_add_refuses_a_shelf_figure_that_is_not_a_count_of_units(string $posted): void
    {
        $this->assertContains(
            'current_stock',
            $this->refusals($this->v3AddAnswer(self::CODE_ALREADY_HELD, [], ['unit_price' => 10, 'current_stock' => $posted])),
            "the seller app's add took `{$posted}` as a shelf",
        );
    }

    #[DataProvider('figuresThatAreNotACountOfUnits')]
    public function test_seller_api_v3_edit_refuses_a_shelf_figure_that_is_not_a_count_of_units(string $posted): void
    {
        $this->assertContains(
            'current_stock',
            $this->refusals($this->v3UpdateAnswer($this->sellersOwnProduct(), self::CODE_ALREADY_HELD, [], ['unit_price' => 10, 'current_stock' => $posted])),
            "the seller app's edit took `{$posted}` as a shelf",
        );
    }

    #[DataProvider('figuresThatAreNotACountOfUnits')]
    public function test_a_variants_own_quantity_is_refused_by_the_same_question_at_every_seller_api_path(string $posted): void
    {
        // The two versions ask for the attribute list in different shapes: v2 reads `choice_no` as a posted array, v3 reads it as a
        // JSON string (`json_decode($request['choice_no'])`, before any refusal is produced). The variant quantity fields are named
        // the same way by both, which is the subject here.
        $asPostedArrays = ['choice_no' => [1], 'choice' => ['Size']];
        $asJsonStrings = ['choice_no' => json_encode([1]), 'choice' => json_encode(['Size'])];
        $variant = ['unit_price' => 10, 'choice_options_1' => ['S,M'],
            'price_S' => 10, 'sku_S' => 'A1', 'qty_S' => $posted, 'price_M' => 10, 'sku_M' => 'A2', 'qty_M' => 4];
        $own = $this->sellersOwnProduct();

        foreach ([
            'v2 add' => fn (): array => $this->refusals($this->v2AddAnswer(self::CODE_ALREADY_HELD, $variant + $asPostedArrays)),
            'v2 edit' => fn (): array => $this->refusals($this->v2UpdateAnswer($own, self::CODE_ALREADY_HELD, $variant + $asPostedArrays)),
            'v3 add' => fn (): array => $this->refusals($this->v3AddAnswer(self::CODE_ALREADY_HELD, [], $variant + $asJsonStrings)),
            'v3 edit' => fn (): array => $this->refusals($this->v3UpdateAnswer($own, self::CODE_ALREADY_HELD, [], $variant + $asJsonStrings)),
        ] as $path => $answer) {
            $this->assertContains('qty_S', $answer(), "{$path} added `{$posted}` into the shelf total");
        }
    }

    // ---- the two panel forms -------------------------------------------------------------------------------------------------------

    #[DataProvider('figuresThatAreNotACountOfUnits')]
    public function test_both_panel_forms_refuse_a_shelf_figure_that_is_not_a_count_of_units(string $posted): void
    {
        $this->assertContains('current_stock', $this->addFormRefusals(['current_stock' => $posted]), "the panel's add form took `{$posted}` as a shelf");
        $this->assertContains('current_stock', $this->updateFormRefusals(['current_stock' => $posted]), "the panel's edit form took `{$posted}` as a shelf");
    }

    #[DataProvider('figuresThatAreNotACountOfUnits')]
    public function test_both_panel_forms_refuse_a_variants_own_quantity_by_the_same_question(string $posted): void
    {
        $variant = ['choice_no' => [1], 'choice' => ['Size'], 'choice_options_1' => ['S,M'], 'qty_S' => $posted, 'qty_M' => 4];

        $this->assertContains('qty_S', $this->addFormRefusals($variant), "the panel's add form added `{$posted}` into the shelf total");
        $this->assertContains('qty_S', $this->updateFormRefusals($variant), "the panel's edit form added `{$posted}` into the shelf total");
    }

    public function test_a_count_of_units_is_taken_by_both_panel_forms_and_lands_as_itself(): void
    {
        foreach (['0' => 0, '12' => 12, '1e3' => 1000, 24 => 24] as $posted => $onTheShelf) {
            $this->assertNotContains('current_stock', $this->addFormRefusals(['current_stock' => $posted]), "`{$posted}` is a count of units");

            $this->assertSame(
                $onTheShelf,
                $this->shelfTheAddFormWrites(['current_stock' => $posted]),
                "the panel's add form wrote something other than `{$onTheShelf}` for `{$posted}`",
            );
            $this->assertSame(
                $onTheShelf,
                $this->shelfTheUpdateFormWrites(['current_stock' => $posted]),
                "the panel's edit form wrote something other than `{$onTheShelf}` for `{$posted}`",
            );
        }
    }

    /**
     * The deferred decision, pinned. A seller can type `4.7` on both apps' quantity boxes today, and the server stores 4. Whether a shelf
     * may be a fraction is a question about the form, not about how a figure is read, and changing it would refuse something a shipped
     * screen allows. If this test is ever changed, that is the decision being taken -- not a detail being tidied.
     */
    public function test_a_fraction_is_still_taken_and_still_stored_as_whole_units(): void
    {
        $this->assertNotContains('current_stock', $this->addFormRefusals(['current_stock' => '4.7']));
        $this->assertSame(4, $this->shelfTheAddFormWrites(['current_stock' => '4.7']));
        $this->assertSame(4, $this->shelfTheUpdateFormWrites(['current_stock' => '4.7']));
    }

    // ---- the add and the edit say the same thing ------------------------------------------------------------------------------------

    public function test_a_variant_products_shelf_is_the_sum_of_its_variants_and_the_posted_total_is_ignored(): void
    {
        $variant = [
            'choice_no' => [1], 'choice' => ['Size'], 'choice_options_1' => ['S,M'],
            'price_S' => 10, 'sku_S' => 'A1', 'qty_S' => 3,
            'price_M' => 10, 'sku_M' => 'A2', 'qty_M' => 4,
            'current_stock' => 99,
        ];

        $this->assertSame(7, $this->shelfTheAddFormWrites($variant), 'the add form took the posted 99 instead of 3 + 4');
        $this->assertSame(7, $this->shelfTheUpdateFormWrites($variant), 'the edit form took the posted 99 instead of 3 + 4');
    }

    public function test_no_product_form_writes_the_posted_figure_without_counting_the_variants_first(): void
    {
        $writtenRaw = [];
        foreach (self::FILES_THAT_WRITE_A_FORMS_SHELF as $path) {
            $source = $this->sourceWithoutItsComments($path);
            preg_match_all(
                '/current_stock\'?\]?\s*(?:=>|=)\s*[^;\n]*\$request(?:->current_stock|\[\'current_stock\'\])/',
                $source,
                $found,
            );
            foreach ($found[0] as $wrote) {
                $writtenRaw[] = $path . ': ' . trim($wrote);
            }
        }

        $this->assertSame(
            [],
            $writtenRaw,
            "A product form writes the posted figure into the shelf instead of the count it works out. Both seller API edit paths did "
            . "this: they compute `\$stock_count` from the posted per-variant quantities and then wrote `\$request->current_stock`, so "
            . "the same form saved twice gave the shelf two definitions. Write `\$stock_count`, as the add paths do.",
        );
    }

    public function test_every_panel_route_that_builds_a_shelf_is_typed_to_a_request_that_asks_the_question(): void
    {
        foreach (self::PANEL_ROUTES_AND_THEIR_REQUEST_CLASS as $route => $requestClass) {
            [$path, $method] = explode('::', $route);
            $source = $this->sourceWithoutItsComments($path);
            $short = class_basename($requestClass);

            $this->assertMatchesRegularExpression(
                '/function\s+' . preg_quote($method, '/') . '\s*\(\s*' . preg_quote($short, '/') . '\s+\$request/',
                $source,
                "{$route} is not typed to {$short}, so the rules that bound the shelf are not applied to what it hands the service. "
                . "`ProductService` is reached by these four routes and no other, which is what makes the bound on them a bound on it.",
            );
        }
    }

    public function test_the_rules_name_the_total_and_every_figure_the_form_invented_a_name_for(): void
    {
        $rules = PostedProductFigures::rules(
            fields: ['name', 'current_stock', 'qty_S', 'qty_Red-XL', 'price_S', 'price_Red-XL', 'quantity', 'priceless'],
        );

        $this->assertSame(
            [
                'current_stock' => 'nullable|numeric|min:0',
                'qty_S' => 'required|numeric|min:0',
                'qty_Red-XL' => 'required|numeric|min:0',
                'price_S' => 'required|numeric|min:0',
                'price_Red-XL' => 'required|numeric|min:0',
            ],
            $rules,
            'the rules read a field they were not meant to, missed one the form invents the name of, or asked it the wrong question',
        );
    }

    /**
     * The one place the total and a variant's own figure are asked different questions, and the reason is measured, not stylistic: a
     * variant's figure goes straight into `abs()`, and `abs('')` is the same TypeError as `abs('banana')`, while the total is read as
     * `(int) '' === 0` by every writer of the column. The form agrees -- `_sku-combinations.blade.php` marks both variant inputs
     * `required` -- and a rule exists here only for a field the request carried, so a form with no variants is untouched. The
     * variant's PRICE is the same question, and is driven in `AVariantsOwnPriceIsAnAmountOfMoneyTest`.
     */
    public function test_an_empty_box_is_a_shelf_of_nothing_but_never_a_variants_own_quantity(): void
    {
        $variant = ['choice_no' => [1], 'choice' => ['Size'], 'choice_options_1' => ['S,M'], 'qty_M' => 4, 'price_M' => 10];

        $this->assertNotContains('current_stock', $this->addFormRefusals(['current_stock' => '']), 'an empty shelf box is a real answer');
        $this->assertNotContains('current_stock', $this->updateFormRefusals(['current_stock' => '']), 'an empty shelf box is a real answer');

        $this->assertContains(
            'qty_S',
            $this->addFormRefusals($variant + ['qty_S' => '']),
            "the panel's add form took an empty variant quantity and handed it to abs()",
        );
        $this->assertContains(
            'qty_S',
            $this->updateFormRefusals($variant + ['qty_S' => '']),
            "the panel's edit form took an empty variant quantity and handed it to abs()",
        );
    }

    // ---- harness -------------------------------------------------------------------------------------------------------------------

    /** The product this seller owns, so an edit request has something of its own to edit. */
    public function test_a_new_product_of_a_seller_waits_to_be_approved_only_while_the_operator_wants_it(): void
    {
        foreach ([1, 0] as $value) {
            DB::table('business_settings')->updateOrInsert(['type' => 'new_product_approval'], ['value' => $value]);
            Cache::flush();
            $request = Request::create('/vendor/products/add', 'POST', $this->panelFields([]));
            $approved[] = app(ProductService::class)->getAddProductData(request: $request, addedBy: 'seller', shopId: 1)['request_status'];
        }

        $this->assertSame([0, 1], $approved);
    }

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
    private function shelfTheAddFormWrites(array $input): mixed
    {
        $request = Request::create('/admin/products/add', 'POST', $this->panelFields($input));

        return app(ProductService::class)->getAddProductData(request: $request, addedBy: 'admin', shopId: 1)['current_stock'];
    }

    /** @param array<string, mixed> $input */
    private function shelfTheUpdateFormWrites(array $input): mixed
    {
        $product = Product::withoutGlobalScopes()->findOrFail($this->sellersOwnProduct());
        $request = Request::create('/admin/products/update/1', 'POST', $this->panelFields($input));

        return app(ProductService::class)->getUpdateProductData(request: $request, product: $product, updateBy: 'admin')['current_stock'];
    }

    /**
     * A census that reads a file's own explanation of the clause it replaced as the clause is no census, so the comments go first.
     */
    private function sourceWithoutItsComments(string $path): string
    {
        return (string) preg_replace(
            ['#/\*.*?\*/#s', '#//[^\n]*#'],
            '',
            (string) file_get_contents(base_path($path)),
        );
    }
}
