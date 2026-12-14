<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\RestAPI\v2\seller\ProductController as ProductControllerV2;
use App\Http\Controllers\RestAPI\v3\seller\ProductController as ProductControllerV3;
use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A refusal the seller product forms declare is the refusal a seller is shown, and one refusal says one thing on both halves of a form.
 *
 * Two findings, both in the message arrays of the four seller API product halves (v2 and v3, add and update):
 *
 *  - **A key that named a field the validator has not got.** Both ADD halves declared `image.required => Product thumbnail is required!`
 *    while their rule is `'thumbnail' => ['required', new StoredFileNames()]`. Laravel matches a custom message by `<field>.<rule>`
 *    exactly, so the key matched nothing and the sentence written for this refusal was never shown: a seller who posted no thumbnail got
 *    `The thumbnail field is required.`, Laravel's own English, in every market. The name came from the panel's add form, whose message
 *    array both halves were copied from and whose field really IS called `image` ({@see \App\Http\Requests\ProductAddRequest}, where
 *    `$rules['image'] = 'required'` and the message key is built as `'image' . '.' . 'required'`).
 *  - **One refusal with two sentences.** `code.required` asked for `Code is required!` on add and `Product code sku is required!` on
 *    update, in both versions. `translate()` looks a key up as `str_replace(' ', '_', $key)`, so the update's key is
 *    `Product_code_sku_is_required!` -- held by no language file in any of the seven locales. It was therefore manufactured from its own
 *    key (`Code sku is required`, no stop, English) and filed into that locale's `new-messages.php` on the first refusal, which is the
 *    write `scripts/ci/language-files-unchanged.php` exists to catch. The add's key is held in five locales, so settling both halves on
 *    it is a sentence a translator wrote rather than one a branch invented -- and `en` and `ae`, which held the words under the
 *    unreachable spelling `"Code is required!"` (`resources/lang/en/messages.php`, with spaces, which `translate()` can never ask for),
 *    were given the key in the spelling the call asks for.
 *
 * The census below is the ratchet: a message key in either controller names a field that call's own rules declare. It reads the source
 * because the defect is invisible at runtime -- a dead key does not fail, it falls back.
 */
class EverySellerProductFormRefusalIsTheOneItDeclaresTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const CONTROLLERS = [
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php',
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php',
    ];

    /** The fields `PostedProductFigures::rules()` adds at runtime, which no literal rules array declares. */
    private const FIELDS_A_RULE_SET_ADDS_AT_RUNTIME = ['current_stock'];

    /** @var list<string> the prefixes of a variant's own posted figures, named after the combination they belong to */
    private const PREFIXES_A_RULE_SET_ADDS_AT_RUNTIME = ['qty_', 'price_'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCoreSchema();
        foreach (['with_vat', 'no_vat'] as $kind) {
            Cache::put('tax_system_type_vendor_' . $kind, ['SystemTaxVat' => null, 'SystemTaxVatType' => 'order_wise', 'is_included' => 0, 'productWiseTax' => false, 'categoryWiseTax' => false, 'taxVats' => collect()], 60);
        }
        $this->seedSellerOfTheToken();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_seller_app_v2_add_says_what_it_declares_when_no_thumbnail_is_posted(): void
    {
        $response = app(ProductControllerV2::class)->add_new($this->v2Request(['thumbnail' => null]));

        $this->assertStringContainsString('Product thumbnail is required!', $response->getContent());
        $this->assertSame(0, DB::table('products')->count(), 'nothing was stored');
    }

    public function test_the_seller_app_v3_add_says_what_it_declares_when_no_thumbnail_is_posted(): void
    {
        $response = app(ProductControllerV3::class)->add_new(Request::create('/api/v3/seller/products/add', 'POST', $this->v3Fields(['thumbnail' => null])));

        $this->assertStringContainsString('Product thumbnail is required!', $response->getContent());
        $this->assertSame(0, DB::table('products')->count(), 'nothing was stored');
    }

    public function test_the_seller_app_v2_add_refuses_a_missing_code_in_the_sentence_its_own_update_half_uses(): void
    {
        $response = app(ProductControllerV2::class)->add_new($this->v2Request(['code' => null]));

        $this->assertStringContainsString('Code is required!', $response->getContent());
        $this->assertStringNotContainsString('code sku', $response->getContent());
    }

    public function test_the_seller_app_v2_update_refuses_a_missing_code_in_the_sentence_its_own_add_half_uses(): void
    {
        $this->seedTheProductBeingEdited();

        $response = app(ProductControllerV2::class)->update($this->v2Request(['code' => null]), 5);

        $this->assertStringContainsString('Code is required!', $response->getContent());
        $this->assertStringNotContainsString('code sku', $response->getContent());
    }

    public function test_the_seller_app_v3_add_refuses_a_missing_code_in_the_sentence_its_own_update_half_uses(): void
    {
        $response = app(ProductControllerV3::class)->add_new(Request::create('/api/v3/seller/products/add', 'POST', $this->v3Fields(['code' => null])));

        $this->assertStringContainsString('Code is required!', $response->getContent());
        $this->assertStringNotContainsString('code sku', $response->getContent());
    }

    public function test_the_seller_app_v3_update_refuses_a_missing_code_in_the_sentence_its_own_add_half_uses(): void
    {
        $this->seedTheProductBeingEdited();

        $response = app(ProductControllerV3::class)->updateProduct(Request::create('/api/v3/seller/products/update/5', 'PUT', $this->v3Fields(['code' => null])), 5);

        $this->assertStringContainsString('Code is required!', $response->getContent());
        $this->assertStringNotContainsString('code sku', $response->getContent());
    }

    public function test_the_sentence_both_halves_now_ask_for_is_held_by_the_three_locales_this_platform_owns(): void
    {
        foreach (['en', 'sa', 'ae'] as $locale) {
            $held = array_merge(
                include base_path('resources/lang/' . $locale . '/messages.php'),
                include base_path('resources/lang/' . $locale . '/new-messages.php'),
            );

            $this->assertArrayHasKey('Code_is_required!', $held, "the key `Code_is_required!` has no text in `{$locale}`, so translate()"
                . ' would manufacture one from the key and write it into that locale\'s new-messages.php on the first refusal');
            $this->assertNotSame('', trim((string) $held['Code_is_required!']), "the key is empty in `{$locale}`");
        }
    }

    /** @return array<string, array{0: string}> */
    public static function theTwoSellerProductControllers(): array
    {
        return array_combine(
            array_map(static fn (string $path): string => 'seller API ' . explode('/', $path)[4], self::CONTROLLERS),
            array_map(static fn (string $path): array => [$path], self::CONTROLLERS),
        );
    }

    #[DataProvider('theTwoSellerProductControllers')]
    public function test_every_message_key_names_a_field_its_own_rules_declare(string $path): void
    {
        $dead = [];
        foreach ($this->validatorCallsIn(base_path($path)) as $call) {
            foreach ($this->keysOf($call['messages']) as $key) {
                $field = substr($key, 0, (int) strrpos($key, '.'));
                if ($field === '' || $this->aRuleSetNamesIt($field, $this->keysOf($call['rules']))) {
                    continue;
                }
                $dead[] = $path . ':' . $call['line'] . " declares `{$key}`, and that call's rules name no `{$field}`";
            }
        }

        $this->assertSame([], $dead, "a custom message is matched by `<field>.<rule>` exactly, so a key naming a field the call has not"
            . " got is never shown and the refusal falls back to Laravel's own English:\n" . implode("\n", $dead));
    }

    public function test_the_census_reads_the_message_arrays_it_claims_to(): void
    {
        $calls = [];
        foreach (self::CONTROLLERS as $path) {
            $calls = array_merge($calls, $this->validatorCallsIn(base_path($path)));
        }

        $this->assertGreaterThanOrEqual(9, count($calls), 'the census found fewer Validator::make calls than the two controllers hold,'
            . ' so it is reading them wrongly and would pass whatever the source said');
        $declared = [];
        foreach ($calls as $call) {
            $declared = array_merge($declared, $this->keysOf($call['messages']));
        }

        $this->assertGreaterThanOrEqual(40, count($declared), 'the four product halves declare 41 messages between them; the census sees'
            . ' fewer, so it is not reading the argument it reports on');
        $this->assertContains('thumbnail.required', $declared, 'the key this test turned on is declared nowhere; if the forms were'
            . ' rewritten, name the new key here');
        $this->assertNotContains('image.required', $declared, 'the dead key is back: these validators name their field `thumbnail`');
    }

    /**
     * Every `Validator::make(...)` call in a file, with its second and third arguments as source text.
     *
     * Read by bracket depth rather than by a pattern, because the two files write the same call in four layouts -- one line, one
     * argument a line, a rules array built with `+`, and a closing `]);` at two indents -- and a pattern that matches three of them
     * reports the fourth as having no messages at all, which is exactly the shape this census is looking for.
     *
     * @return list<array{line: int, rules: string, messages: string}>
     */
    private function validatorCallsIn(string $path): array
    {
        $source = (string) file_get_contents($path);
        $calls = [];
        $offset = 0;
        while (($at = strpos($source, 'Validator::make(', $offset)) !== false) {
            $arguments = $this->argumentsAt($source, $at + strlen('Validator::make('));
            $offset = $at + 1;
            if ($arguments === null) {
                continue;
            }
            $calls[] = [
                'line' => substr_count(substr($source, 0, $at), "\n") + 1,
                'rules' => $arguments[1] ?? '',
                'messages' => $arguments[2] ?? '',
            ];
        }

        return $calls;
    }

    /**
     * The comma-separated arguments that begin at `$from`, split at depth zero and ending at the call's own closing bracket.
     *
     * @return list<string>|null null when the call is not closed in this file, which no parsable PHP does
     */
    private function argumentsAt(string $source, int $from): ?array
    {
        $depth = 0;
        $arguments = [];
        $current = '';
        for ($i = $from, $length = strlen($source); $i < $length; $i++) {
            $character = $source[$i];
            if ($character === ')' && $depth === 0) {
                $arguments[] = $current;

                return $arguments;
            }
            if (in_array($character, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($character, [')', ']', '}'], true)) {
                $depth--;
            } elseif ($character === ',' && $depth === 0) {
                $arguments[] = $current;
                $current = '';

                continue;
            }
            $current .= $character;
        }

        return null;
    }

    /** @return list<string> the quoted keys of an array written out in source */
    private function keysOf(string $array): array
    {
        preg_match_all("/'([^']+)'\s*=>/", $array, $keys);

        return $keys[1];
    }

    /** @param list<string> $rules */
    private function aRuleSetNamesIt(string $field, array $rules): bool
    {
        if (in_array($field, $rules, true) || in_array($field, self::FIELDS_A_RULE_SET_ADDS_AT_RUNTIME, true)) {
            return true;
        }
        foreach (self::PREFIXES_A_RULE_SET_ADDS_AT_RUNTIME as $prefix) {
            if (str_starts_with($field, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** The fields of the seller app v3, which sends its lists as JSON text. */
    private function v3Fields(array $overrides): array
    {
        $seller = new Seller();
        $seller->id = 7;

        return $overrides + [
            'seller' => $seller,
            'name' => json_encode(['Guide']), 'description' => json_encode(['A guide']), 'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc', 'lang' => json_encode(['en']),
            'images' => json_encode([['image_name' => '2026-11-16-a.webp', 'storage' => 'public']]),
            'thumbnail' => '2026-11-16-thumb.webp',
            'discount_type' => 'percent', 'unit_price' => 10, 'discount' => 0, 'shipping_cost' => 0,
            'code' => 'GUIDE123', 'minimum_order_qty' => 1,
            'colors' => '[]', 'color_image' => '[]', 'tags' => '[]', 'choice' => '[]', 'choice_no' => '[]', 'choice_attributes' => '[]',
        ];
    }

    /** The fields of the seller app v2, which sends its lists as arrays and is known by a bearer token. */
    private function v2Request(array $overrides): Request
    {
        $request = Request::create('/api/v2/seller/products/add', 'POST', $overrides + [
            'name' => ['Guide'], 'description' => ['A guide'], 'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc', 'lang' => ['en'],
            'images' => ['2026-11-16-a.webp'], 'thumbnail' => '2026-11-16-thumb.webp', 'tax' => 0,
            'discount_type' => 'percent', 'unit_price' => 10, 'purchase_price' => 5, 'discount' => 0, 'shipping_cost' => 0,
            'code' => '123456789', 'minimum_order_qty' => 1,
        ]);
        $request->headers->set('authorization', 'Bearer ' . self::TOKEN);

        return $request;
    }

    private function seedSellerOfTheToken(): void
    {
        Schema::create('sellers', function ($table) {
            $table->id();
            $table->string('auth_token')->nullable();
            $table->string('status')->nullable();
            $table->softDeletes();
        });
        DB::table('sellers')->insert(['id' => 7, 'auth_token' => self::TOKEN, 'status' => 'approved']);
        DB::table('business_settings')->insert(['type' => 'product_brand', 'value' => '0']);
    }

    private function seedTheProductBeingEdited(): void
    {
        foreach (['digital_product_variations', 'product_seos'] as $relatedTable) {
            if (!Schema::hasTable($relatedTable)) {
                Schema::create($relatedTable, function ($table) {
                    $table->id();
                    $table->unsignedBigInteger('product_id')->nullable();
                });
            }
        }
        DB::table('products')->insert(['id' => 5, 'user_id' => 7, 'added_by' => 'seller', 'code' => '123456789', 'name' => 'Guide', 'thumbnail' => 'a.webp', 'images' => '[]']);
    }
}
