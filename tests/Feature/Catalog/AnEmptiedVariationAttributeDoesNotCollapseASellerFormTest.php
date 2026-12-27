<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Services\Catalog\TheVariantsASellerFormPosts;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * An attribute a seller emptied before saving does not collapse the product, at either seller API version.
 *
 * The four seller API product writers -- v2 `add_new` and `update`, v3 `add_new` and `updateProduct` -- each carry the SAME forty-odd
 * lines that turn the posted attributes into the variation list. Measured mechanically on the stripped source: v2's two copies are
 * byte-identical to each other, v3's two differ only by `$variations[] =` against `array_push($variations, ...)` and a blank line, and
 * v2 differs from v3 in exactly two ways -- where the colour and attribute lists come from (v2 reads them as posted arrays, v3 decodes
 * them from JSON strings), and the empty-attribute skip, which **v3 has and v2 has not**.
 *
 * That skip is not cosmetic. `Helpers::combinations()` multiplies the factors, so one empty factor makes the product of them empty --
 * measured rather than assumed: `Helpers::combinations([['S', 'M'], []])` returns `[]`, and `isset($r[0])` on it is false. The line
 * after the call is `count($combinations[0]) > 0` with no `isset`, so on v2 a save that posts an attribute whose options were all
 * removed is:
 *
 *     Undefined array key 0
 *
 * -- a PHP warning that Laravel's `HandleExceptions` promotes to an `ErrorException`, in production as well as in tests, and it is
 * thrown while the argument is being evaluated, so `count()` is never reached. (The first draft of this docblock named the TypeError
 * from `count(null)` instead and reasoned that an `Error` escapes a `catch (Exception)`. Both halves were wrong: the warning fires
 * first, an `ErrorException` IS an `Exception`, and neither v2 path has a `try`/`catch` over this block in any case. The stack trace of
 * the red run named `v2/ProductController.php:309`, which is the `count($combinations[0])` line.) A seller who deleted the last option
 * of "Size" and pressed save got a 500 from the old app, and the same post on the new app saves the remaining attributes' variants. Seven lines above, v2's `choice_options` assembly has no skip either, so where it does not crash it persists an
 * attribute with an empty option list -- the "silently unusable attribute" the web form's own fix names.
 *
 * `TheVariantsASellerFormPosts` is now the one owner of that block for all four paths, and the two seller API versions answer the same
 * way. Nothing else about the four paths changes: the owner keeps the seller forms' own arithmetic verbatim (`Convert::usd(abs(...))`
 * for a variant price, the posted quantity as posted, the colour name or an empty string), which is NOT the web form's
 * `ProductService::getVariations()` -- that one converts with `currencyConverter()`, splits a comma-joined option list, takes `abs()` of
 * the quantity and falls back to the raw colour code. Those four differences between the web form and the seller forms are measured by
 * `test_the_web_forms_own_variation_builder_is_still_a_different_one` and left as they are.
 */
class AnEmptiedVariationAttributeDoesNotCollapseASellerFormTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** A code no product of the seeded catalogue holds, so each of the four saves goes through and can be read back. */
    private const CODE_THE_SAVE_USES = 'VAR900';

    /** Two attributes, the second of which the seller emptied before saving. */
    private const ONE_ATTRIBUTE_EMPTIED = [
        'unit_price' => 10, 'current_stock' => 2, 'brand_id' => 1,
        'choice_options_1' => ['S', 'M'], 'choice_options_2' => [],
        'price_S' => 10, 'sku_S' => 'A1', 'qty_S' => 3,
        'price_M' => 12, 'sku_M' => 'A2', 'qty_M' => 4,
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
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function theFourSellerApiProductWriters(): array
    {
        return [
            'seller API v2 add' => ['v2 add'],
            'seller API v2 edit' => ['v2 edit'],
            'seller API v3 add' => ['v3 add'],
            'seller API v3 edit' => ['v3 edit'],
        ];
    }

    #[DataProvider('theFourSellerApiProductWriters')]
    public function test_a_save_whose_last_option_was_removed_is_answered_and_not_crashed(string $path): void
    {
        $answer = $this->answerOf($path, self::ONE_ATTRIBUTE_EMPTIED);

        $this->assertInstanceOf(JsonResponse::class, $answer, "{$path} did not answer the save at all");
        $this->assertNotSame(500, $answer->getStatusCode(), "{$path} answered the save with a server error");
    }

    #[DataProvider('theFourSellerApiProductWriters')]
    public function test_the_variants_of_the_attributes_that_still_have_options_survive(string $path): void
    {
        $this->answerOf($path, self::ONE_ATTRIBUTE_EMPTIED);

        $this->assertSame(
            ['S' => 3, 'M' => 4],
            $this->storedVariantQuantities(),
            "{$path} did not store the variants of the attribute that still had its options",
        );
    }

    #[DataProvider('theFourSellerApiProductWriters')]
    public function test_an_attribute_with_no_options_left_is_not_stored_as_an_attribute(string $path): void
    {
        $this->answerOf($path, self::ONE_ATTRIBUTE_EMPTIED);

        $this->assertSame(
            ['choice_1'],
            $this->storedAttributeNames(),
            "{$path} stored an attribute whose option list is empty",
        );
    }

    #[DataProvider('theFourSellerApiProductWriters')]
    public function test_the_shelf_is_the_sum_of_the_variants_that_survived(string $path): void
    {
        $this->answerOf($path, self::ONE_ATTRIBUTE_EMPTIED);

        $this->assertSame(7, (int) $this->theSavedProduct()->current_stock, "{$path} did not count the surviving variants onto the shelf");
    }

    // ---- the owner on its own -----------------------------------------------------------------------------------------------------

    public function test_the_owner_leaves_out_an_attribute_whose_options_were_removed(): void
    {
        $posted = $this->postWith(['choice_no' => [1, 2], 'choice' => ['Size', 'Scent'], 'choice_options_1' => ['S'], 'choice_options_2' => []]);

        $this->assertSame(
            [['name' => 'choice_1', 'title' => 'Size', 'options' => ['S']]],
            $this->owner()->attributesPostedFor(request: $posted, attributeNumbers: [1, 2], titles: ['Size', 'Scent']),
            'an attribute with no options left was kept',
        );
    }

    public function test_the_owner_multiplies_only_the_attributes_that_remain(): void
    {
        $posted = $this->postWith([
            'choice_no' => [1, 2, 3], 'choice_options_1' => ['S', 'M'], 'choice_options_2' => [], 'choice_options_3' => ['Red'],
            // The form names a multi-factor variant with a hyphen -- `S-Red` -- and only a DOT in a factor becomes an underscore.
            'price_S-Red' => 10, 'sku_S-Red' => 'A1', 'qty_S-Red' => 2,
            'price_M-Red' => 11, 'sku_M-Red' => 'A2', 'qty_M-Red' => 5,
        ]);

        $answer = $this->owner()->variantsPostedFor(request: $posted, colors: [], attributeNumbers: [1, 2, 3]);

        $this->assertSame(['S-Red', 'M-Red'], array_column($answer['variations'], 'type'), 'the surviving attributes did not multiply out');
        $this->assertSame(7, $answer['stock_count'], 'the shelf is not the sum of the surviving variants');
    }

    public function test_with_no_attribute_left_the_shelf_is_the_posted_figure_and_there_are_no_variants(): void
    {
        $posted = $this->postWith(['choice_no' => [1], 'choice_options_1' => [], 'current_stock' => '12']);

        $answer = $this->owner()->variantsPostedFor(request: $posted, colors: [], attributeNumbers: [1]);

        $this->assertSame([], $answer['variations'], 'a save with no attribute left still produced variants');
        $this->assertSame(12, $answer['stock_count'], 'the shelf is not the posted figure');
    }

    public function test_a_colour_is_named_by_its_name_and_a_code_no_colour_carries_by_nothing(): void
    {
        $this->createColoursTable();
        DB::table('colors')->insert(['name' => 'Scarlet', 'code' => '#ff0000']);
        $posted = $this->postWith([
            'colors_active' => 'on', 'colors' => ['#ff0000', '#00ff00'],
            'price_Scarlet' => 10, 'sku_Scarlet' => 'A1', 'qty_Scarlet' => 1,
            'price_' => 10, 'sku_' => 'A2', 'qty_' => 1,
        ]);

        $answer = $this->owner()->variantsPostedFor(request: $posted, colors: ['#ff0000', '#00ff00'], attributeNumbers: []);

        $this->assertSame(['Scarlet', ''], array_column($answer['variations'], 'type'), 'a colour code was not shown by its name, or an unknown code was not left empty');
    }

    /** The released seller app names the field after the size as the seller typed it, `price_75 ml`; the variant itself is `75ml`. */
    public function test_a_size_with_a_space_keeps_the_price_that_was_typed_for_it(): void
    {
        foreach (['75 ml', '75_ml', '75ml'] as $spelling) {
            $answer = $this->owner()->variantsPostedFor(
                request: $this->postWith(['choice_no' => [1], 'choice_options_1' => ['75 ml'], "price_{$spelling}" => 12, "sku_{$spelling}" => 'A1', "qty_{$spelling}" => 3]),
                colors: [],
                attributeNumbers: [1],
            );

            $this->assertSame('75ml', $answer['variations'][0]['type']);
            $this->assertEquals(12, $answer['variations'][0]['price'], $spelling);
            $this->assertEquals(3, $answer['stock_count'], $spelling);
        }
    }

    public function test_an_option_nobody_typed_a_price_for_is_refused_and_not_sold_for_nothing(): void
    {
        try {
            $this->owner()->variantsPostedFor(request: $this->postWith(['choice_no' => [1], 'choice_options_1' => ['S', 'M'], 'price_S' => 12, 'qty_S' => 3]), colors: [], attributeNumbers: [1]);
            $this->fail('an option without a price was kept');
        } catch (HttpResponseException $refused) {
            $this->assertSame(403, $refused->getResponse()->getStatusCode());
            $this->assertSame('price_M', $refused->getResponse()->getData(true)['errors'][0]['code']);
        }
    }

    public function test_a_posted_quantity_is_summed_as_posted_so_a_fraction_is_still_a_fraction(): void
    {
        $posted = $this->postWith([
            'choice_no' => [1], 'choice_options_1' => ['S', 'M'],
            'price_S' => 10, 'sku_S' => 'A1', 'qty_S' => '4.5',
            'price_M' => 10, 'sku_M' => 'A2', 'qty_M' => '2',
        ]);

        $this->assertSame(
            6.5,
            $this->owner()->variantsPostedFor(request: $posted, colors: [], attributeNumbers: [1])['stock_count'],
            'the posted quantities are no longer summed as posted',
        );
    }

    public function test_the_owner_is_the_only_place_the_seller_forms_build_a_variation_list(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
        ] as $path) {
            $this->assertFalse(
                str_contains($this->sourceWithoutItsComments($path), 'Helpers::combinations($options)'),
                "{$path} still builds a variation list of its own instead of asking " . TheVariantsASellerFormPosts::class,
            );
        }
    }

    public function test_every_one_of_the_four_seller_api_writers_asks_the_owner_for_both(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v2/seller/ProductController.php' => ['add_new', 'update'],
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => ['add_new', 'updateProduct'],
        ] as $path => $methods) {
            $source = $this->sourceWithoutItsComments($path);
            foreach ($methods as $method) {
                $body = $this->bodyOf(source: $source, method: $method);
                $this->assertNotNull($body, "{$path}::{$method} is not in that file any more");
                foreach (['attributesPostedFor(', 'variantsPostedFor('] as $call) {
                    $this->assertTrue(str_contains($body, $call), "{$path}::{$method} does not ask the owner for {$call}");
                }
            }
        }
    }

    public function test_no_seller_api_writer_keeps_a_copy_of_the_attribute_assembly(): void
    {
        foreach ([
            'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
            'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
        ] as $path) {
            $this->assertFalse(
                str_contains($this->sourceWithoutItsComments($path), "'choice_options_' . \$no"),
                "{$path} still assembles the posted attributes itself",
            );
        }
    }

    public function test_the_web_forms_own_variation_builder_is_still_a_different_one(): void
    {
        $web = $this->sourceWithoutItsComments('app/Services/ProductService.php');

        foreach ([
            'amountAsStored(typed: abs(' => 'the web form hands a variant price to its own converter',
            'currencyConverter(amount: $typed)' => 'the web form converts a variant price with currencyConverter(), the seller forms with Convert::usd()',
            "abs(\$request['qty_" => 'the web form takes abs() of a posted variant quantity, the seller forms take it as posted',
            "explode(',', \$myString)" => 'the web form splits a comma-joined option list, the seller forms take the posted array as the factor',
            'str_replace(\' \', \'\', (string)$item)' => 'the web form falls back to the raw colour code, the seller forms to an empty string',
        ] as $clause => $difference) {
            $this->assertStringContainsString($clause, $web, "ProductService no longer differs from the seller forms: {$difference}");
        }
    }

    // ---- harness -------------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $variant
     */
    private function answerOf(string $path, array $variant): JsonResponse
    {
        $asPostedArrays = $variant + ['choice_no' => [1, 2], 'choice' => ['Size', 'Scent']];
        $asJsonStrings = $variant + ['choice_no' => json_encode([1, 2]), 'choice' => json_encode(['Size', 'Scent'])];
        $own = $this->theSellersOwnProduct();

        return match ($path) {
            'v2 add' => $this->v2AddAnswer(self::CODE_THE_SAVE_USES, $asPostedArrays),
            'v2 edit' => $this->v2UpdateAnswer($own, self::CODE_THE_SAVE_USES, $asPostedArrays),
            'v3 add' => $this->v3AddAnswer(self::CODE_THE_SAVE_USES, [], $asJsonStrings),
            'v3 edit' => $this->v3UpdateAnswer($own, self::CODE_THE_SAVE_USES, [], $asJsonStrings),
        };
    }

    /** The product this seller owns, inserted once per test so an edit has something of its own to edit. */
    private function theSellersOwnProduct(): int
    {
        return $this->ownProductId ??= $this->insertCodedProduct(
            code: 'OWN100',
            country: 'SA',
            extra: ['user_id' => 5, 'added_by' => 'seller'],
        );
    }

    private ?int $ownProductId = null;

    /** The row the save wrote: the one carrying the code every one of the four posts names, whether it was created or edited. */
    private function theSavedProduct(): Product
    {
        return Product::withoutGlobalScopes()->where('code', self::CODE_THE_SAVE_USES)->firstOrFail();
    }

    /** @return array<string, int> the stored variation list as type => quantity */
    private function storedVariantQuantities(): array
    {
        $stored = json_decode((string) $this->theSavedProduct()->variation, true);
        $quantities = [];
        foreach (is_array($stored) ? $stored : [] as $variant) {
            $quantities[(string) ($variant['type'] ?? '')] = (int) ($variant['qty'] ?? 0);
        }

        return $quantities;
    }

    /** @return list<string> the names of the stored attributes, in the order they are stored */
    private function storedAttributeNames(): array
    {
        $stored = json_decode((string) $this->theSavedProduct()->choice_options, true);

        return array_values(array_map(
            static fn (array $attribute): string => (string) ($attribute['name'] ?? ''),
            array_filter(is_array($stored) ? $stored : [], 'is_array'),
        ));
    }

    private function owner(): TheVariantsASellerFormPosts
    {
        return app(TheVariantsASellerFormPosts::class);
    }

    /** @param array<string, mixed> $input */
    private function postWith(array $input): Request
    {
        return Request::create('/api/v3/seller/products/add', 'POST', $input);
    }

    /** `colors` is not in `database/migrations`: it arrives with the installation's own SQL, so its shape is declared here as two other fixtures declare it. */
    private function createColoursTable(): void
    {
        Schema::dropIfExists('colors');
        Schema::create('colors', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->timestamps();
        });
    }

    /** One method's body, read out of comment-free source by its own indentation, so a later method cannot be read as part of it. */
    private function bodyOf(string $source, string $method): ?string
    {
        $lines = explode("\n", $source);
        $body = null;
        foreach ($lines as $line) {
            if (preg_match('/^    (?:public|protected|private)?\s*(?:static\s+)?function\s+(\w+)\s*\(/', $line, $named) === 1) {
                if ($body !== null) {
                    return $body;
                }
                $body = $named[1] === $method ? '' : null;
                continue;
            }
            if ($body !== null) {
                $body .= $line . "\n";
            }
        }

        return $body;
    }

    private function sourceWithoutItsComments(string $path): string
    {
        $code = '';
        foreach (token_get_all((string) file_get_contents(base_path($path))) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= str_repeat("\n", substr_count($token[1], "\n"));
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
