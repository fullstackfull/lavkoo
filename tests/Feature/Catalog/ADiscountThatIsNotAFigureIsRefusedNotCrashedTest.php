<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Http\Requests\ProductAddRequest;
use App\Http\Requests\ProductUpdateRequest;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\TestCase;

/**
 * A1 to A4: a product form answers a discount that is not a figure with its own refusal, and never with a 500.
 *
 * Both panel forms pass the posted discount straight into `CalculatorTrait::getDiscountAmount(float $price, float $discount,
 * string $discountType)`, whose parameters are not nullable, at six call sites between them. A post that leaves `discount` out, or sends a
 * word in it, or omits the `discount_type` the two selects always send, is therefore a TypeError before any refusal is produced -- and
 * `after()` callbacks run whether or not the rules already failed, so `'discount' => 'required'` does not save it.
 *
 * `gt:-1` is no bound on a word either: Laravel sizes a string by its length, so `discount=abc` is 3, which is greater than -1, and the
 * post passes validation and crashes afterwards. The seller API v3 twin of these two forms already bounds both fields
 * (`'discount' => 'required|gt:-1'` with `'discount_type' => 'required|in:percent,flat'`); the panel bounded neither, which is the
 * one-side-bounds-alone family again.
 *
 * The figure is now read in one place, `App\Http\Requests\Concerns\ReadsThePostedDiscount`, asked by both forms: the two `after()` methods
 * are the duplicate net's largest remaining pair, and this line was six of their shared runs.
 */
class ADiscountThatIsNotAFigureIsRefusedNotCrashedTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use BuildsTaxModuleWorld;

    private int $productId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createTaxModuleTables();

        $this->productId = $this->insertCodedProduct(code: 'SKU100', extra: ['images' => json_encode(['a.png'])]);

        // The edit form reads the product with its `digitalVariation` relation before it judges the price, so the table has to be there
        // for the form to be driven at all; nothing in these statements depends on a row in it.
        if (!Schema::hasTable('digital_product_variations')) {
            Schema::create('digital_product_variations', function (Blueprint $table) {
                $table->id();
                $table->integer('product_id');
                $table->string('variant_key')->nullable();
                $table->string('sku')->nullable();
                $table->decimal('price', 40, 20)->nullable();
                $table->string('file')->nullable();
                $table->timestamps();
            });
        }
    }

    /** @return array<string, array{array<string, mixed>}> the posts whose discount is not a figure */
    public static function postsWhoseDiscountIsNotAFigure(): array
    {
        return [
            'no discount at all' => [['product_type' => 'physical', 'unit_price' => '100']],
            'a word where the figure goes' => [['product_type' => 'physical', 'unit_price' => '100', 'discount' => 'abc', 'discount_type' => 'flat']],
            'a figure with no type' => [['product_type' => 'physical', 'unit_price' => '100', 'discount' => '5']],
            'a type with no figure' => [['product_type' => 'physical', 'unit_price' => '100', 'discount_type' => 'percent']],
            'an empty discount' => [['product_type' => 'physical', 'unit_price' => '100', 'discount' => '', 'discount_type' => '']],
        ];
    }

    #[DataProvider('postsWhoseDiscountIsNotAFigure')]
    public function test_the_add_form_answers_a_discount_that_is_not_a_figure_rather_than_crashing(array $input): void
    {
        $this->assertIsArray($this->whatTheAddFormSays(input: $input), 'the add form crashed on a discount it was meant to refuse');
    }

    #[DataProvider('postsWhoseDiscountIsNotAFigure')]
    public function test_the_edit_form_answers_a_discount_that_is_not_a_figure_rather_than_crashing(array $input): void
    {
        $this->assertIsArray($this->whatTheEditFormSays(input: $input), 'the edit form crashed on a discount it was meant to refuse');
    }

    public function test_a_variation_price_is_judged_against_a_discount_that_is_a_figure(): void
    {
        $said = $this->whatTheAddFormSays(input: [
            'product_type' => 'physical',
            'unit_price' => '100',
            'colors' => ['#000000'],
            'price_1' => '50',
        ]);

        $this->assertIsArray($said, 'the variation branch crashed on a post with no discount');
    }

    public function test_a_digital_variation_price_is_judged_against_a_discount_that_is_a_figure(): void
    {
        $said = $this->whatTheAddFormSays(input: [
            'product_type' => 'digital',
            'unit_price' => '100',
            'extensions_type' => ['pdf'],
            'extensions_options_pdf' => ['a4'],
            'digital_product_price' => ['50'],
        ]);

        $this->assertIsArray($said, 'the digital variation branch crashed on a post with no discount');
    }

    public function test_the_discount_a_form_does_send_is_still_what_the_price_is_judged_against(): void
    {
        $this->assertContains('unit_price', $this->whatTheAddFormSays(input: [
            'product_type' => 'physical',
            'unit_price' => '100',
            'discount' => '100',
            'discount_type' => 'flat',
        ]), 'a flat discount equal to the price is still refused');

        $this->assertNotContains('unit_price', $this->whatTheAddFormSays(input: [
            'product_type' => 'physical',
            'unit_price' => '100',
            'discount' => '10',
            'discount_type' => 'percent',
        ]), 'ten percent off a hundred is still accepted');
    }

    // ---- the refusal itself, which the rules make ----------------------------------------------------------------------------------

    public function test_both_forms_refuse_a_discount_that_is_not_a_number(): void
    {
        $this->assertContains('discount', $this->addRules(['discount' => 'abc', 'discount_type' => 'flat']));
        $this->assertContains('discount', $this->updateRules(['discount' => 'abc', 'discount_type' => 'flat']));
    }

    public function test_both_forms_refuse_a_discount_type_neither_select_offers(): void
    {
        $this->assertContains('discount_type', $this->addRules(['discount' => '5', 'discount_type' => 'gift']));
        $this->assertContains('discount_type', $this->updateRules(['discount' => '5', 'discount_type' => 'gift']));
    }

    public function test_both_forms_accept_the_two_types_their_selects_offer(): void
    {
        foreach (['flat', 'percent'] as $type) {
            $this->assertNotContains('discount_type', $this->addRules(['discount' => '5', 'discount_type' => $type]), $type);
            $this->assertNotContains('discount', $this->addRules(['discount' => '5', 'discount_type' => $type]), $type);
            $this->assertNotContains('discount_type', $this->updateRules(['discount' => '5', 'discount_type' => $type]), $type);
        }
    }

    public function test_a_negative_discount_is_still_refused(): void
    {
        $this->assertContains('discount', $this->addRules(['discount' => '-5', 'discount_type' => 'flat']));
        $this->assertContains('discount', $this->updateRules(['discount' => '-5', 'discount_type' => 'flat']));
    }

    /**
     * The files that make up one form's `after()`: the form itself and the concern that now holds the eleven refusals both forms
     * make in the same words. Four of the six call sites this class is about moved into that concern when the duplicate pair was
     * collapsed, so the question is still asked by both forms -- through a trait they both use -- and asking only the form file
     * would report a reader that went missing when nothing had.
     */
    private const WHAT_ONE_FORM_IS_MADE_OF = [
        'ProductAddRequest' => ['app/Http/Requests/ProductAddRequest.php', self::SHARED_REFUSALS],
        'ProductUpdateRequest' => ['app/Http/Requests/ProductUpdateRequest.php', self::SHARED_REFUSALS],
    ];

    private const SHARED_REFUSALS = 'app/Http/Requests/Concerns/RefusesWhatBothProductFormsRefuse.php';

    public function test_both_forms_ask_the_one_reader_and_neither_still_passes_the_post_on_untouched(): void
    {
        foreach (self::WHAT_ONE_FORM_IS_MADE_OF as $form => $files) {
            $asksTheReader = false;

            foreach ($files as $file) {
                $source = file_get_contents(base_path($file));

                $this->assertIsString($source, $file . ' is not in the tree');
                $this->assertStringNotContainsString(
                    "discount: \$this['discount']",
                    $source,
                    $form . ' passes the post on untouched again, in ' . $file,
                );

                $asksTheReader = $asksTheReader || str_contains($source, 'theDiscountOff');
            }

            $this->assertTrue($asksTheReader, $form . ' no longer asks the one reader, in any of the files it is made of');
        }
    }

    /** @param array<string, mixed> $input */
    private function whatTheAddFormSays(array $input): array
    {
        $request = ProductAddRequest::create(uri: '/admin/products/add', method: 'POST', parameters: $input);
        $validator = Validator::make($request->all(), []);

        foreach ($request->after() as $check) {
            $check($validator);
        }

        return $validator->errors()->keys();
    }

    /** @param array<string, mixed> $input */
    private function whatTheEditFormSays(array $input): array
    {
        $request = $this->editForm($input);
        $validator = Validator::make($request->all(), []);

        foreach ($request->after() as $check) {
            $check($validator);
        }

        return $validator->errors()->keys();
    }

    /** @param array<string, mixed> $input */
    private function addRules(array $input): array
    {
        $request = ProductAddRequest::create(uri: '/admin/products/add', method: 'POST', parameters: $input);

        return Validator::make($request->all(), $request->rules())->errors()->keys();
    }

    /** @param array<string, mixed> $input */
    private function updateRules(array $input): array
    {
        $request = $this->editForm($input);

        return Validator::make($request->all(), $request->rules())->errors()->keys();
    }

    /** @param array<string, mixed> $input */
    private function editForm(array $input): ProductUpdateRequest
    {
        $base = Request::create("/admin/products/update/{$this->productId}", 'POST', $input);
        $request = ProductUpdateRequest::createFrom($base, new ProductUpdateRequest(app(ProductRepositoryInterface::class)));
        $request->setRouteResolver(fn () => new class($this->productId) {
            public function __construct(private readonly int $id)
            {
            }

            /** The real route carries `id` and nothing else, and a form request reads an absent key off the route. */
            public function parameter(string $name, mixed $default = null): mixed
            {
                return $name === 'id' ? $this->id : $default;
            }

            /** `offsetExists` on a form request reads the route's parameters beside the post, so the stub answers both. */
            public function parameters(): array
            {
                return ['id' => $this->id];
            }
        });

        return $request;
    }
}
