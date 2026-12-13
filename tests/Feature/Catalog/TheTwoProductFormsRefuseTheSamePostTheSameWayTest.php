<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Http\Requests\ProductAddRequest;
use App\Http\Requests\ProductUpdateRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\TestCase;

/**
 * The two panel product forms answer one post the same way, and differ only where the stored row decides.
 *
 * `ProductAddRequest::after()` and `ProductUpdateRequest::after()` were the duplicate net's largest remaining pair -- 1,192 shared runs as
 * the pass that last measured them recorded it, ahead of the two seller API product pairs at 1,078 and 1,027; the move this class makes
 * provable takes them to 116, out of the tool's top 40. The pair is NOT one method twice, and collapsing it into one would be
 * wrong: the edit form reads the stored product (`getFirstWhere(['id' => $this->route('id')], relations: ['digitalVariation'])`) and judges
 * the post against what is already there -- the stored `images` in place of the add form's `existing_images`, a `color_image` JSON diff in
 * place of a plain tally, and `variant_key` set arithmetic so only a NEW digital combination is asked for a file.
 *
 * ELEVEN blocks are the same question asked twice, and this class is what makes moving them provable: the description read through
 * `strip_tags`, the thumbnail's extension, the product-wise tax, the unit price against its own discount, the `sku_` / `choice_attributes`
 * / `price_` loop over the whole post, the `digital_files` loop, the `digital_product_sku` loop, the `digital_file_ready` upload check, the
 * `preview_file` block, the `video_url` check and the `digital_product_price` loop. Ten were read by hand; the eleventh was found only
 * afterwards, by a longest-common-run comparison of what was left.
 *
 * Eight of the eleven are answered by a post below. The remaining three -- the thumbnail, the ready file and the preview file -- each need
 * a real upload to say anything, and they are driven by `EveryPathThatTakesASellersUploadRefusesWhatTheInstallationWillNotTakeTest` and
 * `AnOversizedReadyFileIsRefusedByOneLimitTest`, which name these two forms among the paths they drive. What this class adds for those
 * three is the source census's half: `TheTwoProductFormsRefusalsHaveOneOwnerTest` asserts each of the eleven lives in the concern and in
 * neither form.
 *
 * The test is a CHARACTERIZATION, written before the blocks moved and left unchanged by the move: for each post it asserts the two forms
 * raise the SAME keys, and it pins WHICH keys, so an extraction that quietly drops a refusal or renames a key fails here rather than in
 * a seller's browser. The two posts in the second provider are the control: where the stored row is what decides, the forms are MEANT to
 * differ, and the test says so rather than leaving the reader to wonder whether that difference is the bug.
 *
 * The world is built tax-module-first on purpose. Both `BuildsTaxModuleWorld` and `BuildsProductCatalog` create `system_tax_setups` behind
 * a `hasTable` guard, and the catalog's copy declares three of production's eight columns -- so whichever runs first decides the shape, and
 * the catalog's shape has no `tax_type`, which is the column that decides the product-wise branch both forms check. Built this way round
 * the shape is production's.
 */
class TheTwoProductFormsRefuseTheSamePostTheSameWayTest extends TestCase
{
    use BuildsProductCatalog;
    use BuildsTaxModuleWorld;

    /** A product with no pictures of its own, so the stored row adds nothing to what the post says. */
    private const PRODUCT = 77;

    /** A product that already has a picture and a colour's picture, which is what the edit form is allowed to count. */
    private const STOCKED = 78;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTaxModuleTables();
        $this->buildCatalogTables();
        $this->insertProduct(id: self::PRODUCT, name: 'A lamp with no pictures yet');
        $this->insertProduct(id: self::STOCKED, name: 'A lamp that already has its pictures', extra: [
            'images' => json_encode(['already-here.png']),
            'color_image' => json_encode([['color' => '000000', 'image_name' => 'already-here.png']]),
        ]);
    }

    /** The post every one of the shared blocks starts from: a physical product with a price and no discount off it. */
    private const A_PRICED_PHYSICAL_PRODUCT = [
        'product_type' => 'physical',
        'unit_price' => '100',
        'discount' => '0',
        'discount_type' => 'flat',
        'description' => 'A real description',
    ];

    /**
     * One post per shared block, with the keys BOTH forms raise for it, measured before the blocks moved.
     *
     * `name` is in every row because no post here carries the English name the two forms agree to require, and `images` is in every row
     * because the product the edit form loads for these has none stored and none is posted -- both are shared refusals too, so they
     * belong in the pin rather than being filtered out of it.
     *
     * @return array<string, array{array<string, mixed>, array<int, string>}>
     */
    public static function theSharedPostsAndWhatBothFormsSay(): array
    {
        $priced = self::A_PRICED_PHYSICAL_PRODUCT;

        return [
            'nothing at all' => [[], ['description', 'images', 'name']],
            'a description that is only tags' => [['description' => '<p> </p>'] + $priced, ['description', 'images', 'name']],
            'a description posted as an array' => [['description' => ['<b>a real one</b>']] + $priced, ['images', 'name']],
            'a flat discount equal to the price' => [['discount' => '100'] + $priced, ['images', 'name', 'unit_price']],
            'a colour with no picture for it' => [['colors_active' => '1', 'colors' => ['#000000']] + $priced, ['images', 'name']],
            'a variation whose sku is empty' => [['colors' => ['#000000'], 'sku_1' => ''] + $priced, ['images', 'name', 'sku_error']],
            'a variation whose price is empty' => [['colors' => ['#000000'], 'price_1' => ''] + $priced, ['images', 'name', 'variation_price']],
            'a variation whose price is negative' => [['colors' => ['#000000'], 'price_1' => '-5'] + $priced, ['images', 'name', 'variation_price']],
            'a variation priced at its own discount' => [['colors' => ['#000000'], 'price_1' => '50', 'discount' => '50'] + $priced, ['images', 'name', 'variation_price']],
            'an attribute with no options chosen' => [['choice_attributes' => ['3'], 'choice_options_3' => []] + $priced, ['choice_attributes_error', 'images', 'name']],
            'a digital product with no variations' => [['product_type' => 'digital', 'digital_product_type' => 'ready_product'] + $priced, ['files', 'images', 'name']],
            'a digital variation whose sku is empty' => [[
                'product_type' => 'digital',
                'digital_product_type' => 'ready_product',
                'extensions_type' => ['pdf'],
                'extensions_options_pdf' => ['a4'],
                'digital_product_sku' => [''],
            ] + $priced, ['files', 'images', 'name', 'sku_error']],
            'a video link that is not a youtube embed' => [['video_url' => 'https://example.com/clip'] + $priced, ['images', 'name', 'video_url']],
            'a youtube embed link' => [['video_url' => 'https://youtube.com/embed/abc'] + $priced, ['images', 'name']],
        ];
    }

    /**
     * @param array<string, mixed> $post
     * @param array<int, string> $both
     */
    #[DataProvider('theSharedPostsAndWhatBothFormsSay')]
    public function test_both_forms_answer_a_post_the_shared_blocks_judge_with_the_same_refusals(array $post, array $both): void
    {
        $this->assertSame($both, $this->whatTheAddFormSays(post: $post), 'the add form no longer says what it said');
        $this->assertSame($both, $this->whatTheEditFormSays(post: $post), 'the edit form no longer says what the add form says');
    }

    public function test_neither_form_crashes_on_a_post_that_carries_nothing_at_all(): void
    {
        foreach ([$this->whatTheAddFormSays(post: []), $this->whatTheEditFormSays(post: [])] as $said) {
            $this->assertNotEmpty($said, 'a form answered an empty post with no refusal at all');

            foreach ($said as $key) {
                $this->assertStringStartsNotWith('CRASH:', $key, 'a form crashed where it should have refused');
            }
        }
    }

    // ---- the control: where the stored row decides, the two forms are MEANT to differ ----------------------------------------------

    public function test_the_edit_form_counts_the_picture_the_product_already_has_and_the_add_form_cannot(): void
    {
        $post = ['name' => ['en' => 'A lamp']] + self::A_PRICED_PHYSICAL_PRODUCT;

        $this->assertContains('images', $this->whatTheAddFormSays(post: $post),
            'a new product with no picture posted is still refused for want of one');
        $this->assertNotContains('images', $this->whatTheEditFormSays(post: $post, product: self::STOCKED),
            'an edit that posts no new picture is refused although the product already has one');
    }

    public function test_the_edit_form_counts_the_colours_picture_the_product_already_has(): void
    {
        $post = ['name' => ['en' => 'A lamp'], 'colors_active' => '1', 'colors' => ['#000000']] + self::A_PRICED_PHYSICAL_PRODUCT;

        $this->assertContains('images', $this->whatTheAddFormSays(post: $post),
            'a new product whose colour has no picture is still refused');
        $this->assertNotContains('images', $this->whatTheEditFormSays(post: $post, product: self::STOCKED),
            "an edit is refused although the colour's picture is already stored");
    }

    /**
     * @param array<string, mixed> $post
     * @return array<int, string>
     */
    private function whatTheAddFormSays(array $post): array
    {
        return $this->keysTheClosuresAdd(
            request: ProductAddRequest::create(uri: '/admin/products/add', method: 'POST', parameters: $post),
        );
    }

    /**
     * @param array<string, mixed> $post
     * @return array<int, string>
     */
    private function whatTheEditFormSays(array $post, int $product = self::PRODUCT): array
    {
        $base = Request::create('/admin/products/update/' . $product, 'POST', $post);
        $request = ProductUpdateRequest::createFrom($base, new ProductUpdateRequest(app(ProductRepositoryInterface::class)));
        $request->setRouteResolver(fn () => new class($product) {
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

        return $this->keysTheClosuresAdd(request: $request);
    }

    /**
     * The keys the form's own `after()` closures add, sorted so the assertion is about WHICH refusals were made and not about the order
     * two different method bodies happen to make them in. A crash is returned as a key rather than thrown, so the one post that crashes
     * names itself in the failure instead of ending the test.
     *
     * @return array<int, string>
     */
    private function keysTheClosuresAdd(ProductAddRequest|ProductUpdateRequest $request): array
    {
        $validator = Validator::make($request->all(), []);

        try {
            foreach ($request->after() as $check) {
                $check($validator);
            }
        } catch (\Throwable $crash) {
            return ['CRASH:' . $crash::class . ': ' . $crash->getMessage()];
        }

        $keys = $validator->errors()->keys();
        sort($keys);

        return $keys;
    }
}
