<?php

namespace Tests\Feature\Catalog;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Which kind of digital product a seller is selling, asked by every form that writes one.
 *
 * `products.digital_product_type` carries one of two words, and which one it is decides what the buyer is handed: `ready_product`
 * means the file is already on file, `ready_after_sell` means the seller uploads it once the order is in. Four of the five writers
 * have always asked for it when the product type is digital -- the panel's add (`ProductAddRequest:55`), the panel's update
 * (`ProductUpdateRequest:64`) and both halves of seller API v2 (:161, :403). Seller API v3, which is what the seller app posts to,
 * asked on NEITHER of its halves: a post of `product_type=digital` carrying no `digital_product_type` wrote null into the column
 * (v3 :696 on the add, :1085 on the update), and a `ready_product` carrying no file left `digital_file_ready` null too, because
 * the upload is guarded by `&& $request['digital_file_ready']` and was simply skipped.
 *
 * A null in that column is not a word any reader of it knows. Every branch that decides what a digital line delivers asks for one
 * of the two:
 *
 *   OrderManager:2922     the re-order, which rebuilds a cart from a past order
 *   OrderManager:1452     the committed sale, where the line's own `product_details` snapshot is written
 *   TillSaleWriter:254    a sale taken at a till
 *   OrderDetail::180      which already defends itself with `?? null`, so a null type was known to be reachable
 *
 * A null matched none of them, so the line stayed valid, was priced at `unit_price` and was sold with nothing to deliver -- and the
 * branch written to refuse exactly a fileless ready product ("This digital ready product is missing its associated file") asks for
 * `ready_product` as well, so a null never reached that either.
 *
 * Found by `LEFT=app/Http/Controllers/RestAPI/v2/seller RIGHT=app/Http/Controllers/RestAPI/v3/seller php
 * docs/gcc/tools/which_refusals_one_side_makes_alone.php`, which reported `ProductController::add_new` as making two refusals on
 * the v2 side alone.
 *
 * DELIBERATELY NOT ASKED, and pinned below: the ready FILE, on the two UPDATE halves. An edit of a ready product that already has
 * its file posts no file, and the write keeps the stored one -- there is no branch that nulls `digital_file_ready` for a
 * `ready_product` with nothing posted. v2's update asks only for the kind too; the panel's update asks the file question by hand
 * against the stored row (`ProductUpdateRequest:271`), which is a different shape from a validator rule.
 */
class EverySellerFormAsksWhichKindOfDigitalProductItIsTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** The locale the seller's app asks in, so the refusals below are read in the reader's language and not in English. */
    private const SHOP_LOCALE = 'sa';

    /** The control product an update case edits. */
    private const CODE = 'DIGI100';

    /** A second code, so a refused add can never be read for the control product. */
    private const SECOND_CODE = 'DIGI200';

    /** The kind the control product is stored under, and the one an update posts when it is not the field under test. */
    private const KIND = 'ready_after_sell';

    /** A ready file already on the stored row, for the pin that an update posting none keeps it. */
    private const STORED_FILE = 'a-file-already-on-file.zip';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createSellerTables();
        Cache::flush();
        $this->useTaxIncludedPrices();

        App::setLocale(self::SHOP_LOCALE);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{string, string}> */
    public static function theFourHalves(): array
    {
        $cases = [];
        foreach (['v3', 'v2'] as $version) {
            foreach (['add', 'update'] as $half) {
                $cases["seller API {$version}, the {$half}"] = [$version, $half];
            }
        }

        return $cases;
    }

    /** @return array<string, array{string}> */
    public static function theTwoAddHalves(): array
    {
        return ['seller API v3, the add' => ['v3'], 'seller API v2, the add' => ['v2']];
    }

    /** @return array<string, array{string}> */
    public static function theTwoUpdateHalves(): array
    {
        return ['seller API v3, the update' => ['v3'], 'seller API v2, the update' => ['v2']];
    }

    #[DataProvider('theFourHalves')]
    public function test_a_digital_product_that_names_no_kind_is_refused(string $version, string $half): void
    {
        $answer = $this->answerFor($version, $half, ['product_type' => 'digital']);

        $this->assertSame(
            [translate('digital_product_type_is_required!')],
            $this->refusalsAboutTheField($answer, 'digital_product_type'),
            "the {$version} {$half} did not ask which kind of digital product it was handed: " . json_encode($answer->getData(true)),
        );
    }

    #[DataProvider('theTwoAddHalves')]
    public function test_an_add_that_names_no_kind_of_digital_product_saves_nothing(string $version): void
    {
        $this->answerFor($version, 'add', ['product_type' => 'digital']);

        $this->assertNull(
            $this->theRowCoded(self::SECOND_CODE),
            "the {$version} add saved a digital product that names no kind",
        );
    }

    #[DataProvider('theTwoUpdateHalves')]
    public function test_an_update_that_names_no_kind_of_digital_product_leaves_the_stored_kind_alone(string $version): void
    {
        $this->answerFor($version, 'update', ['product_type' => 'digital']);

        $this->assertSame(
            self::KIND,
            (string) $this->theRowCoded(self::CODE)?->digital_product_type,
            "the {$version} update wrote over the stored kind from a post that names none",
        );
    }

    /**
     * The ready FILE, which only the add halves ask for -- see this file's own docblock for why the update halves do not.
     *
     * v2's add has always asked (`'digital_file_ready' => ['required_if:digital_product_type,==,ready_product', ...]`, :162); v3's
     * add carried the rule's other half, `new StoredFileNames()`, and nothing that made the file required at all.
     */
    #[DataProvider('theTwoAddHalves')]
    public function test_an_add_of_a_ready_product_with_no_file_is_refused(string $version): void
    {
        $answer = $this->answerFor($version, 'add', ['product_type' => 'digital', 'digital_product_type' => 'ready_product']);

        $this->assertSame(
            [translate('Ready_product_upload_is_required!')],
            $this->refusalsAboutTheField($answer, 'digital_file_ready'),
            "the {$version} add took a ready digital product with no file: " . json_encode($answer->getData(true)),
        );
        $this->assertNull($this->theRowCoded(self::SECOND_CODE), "the {$version} add saved a ready digital product with no file");
    }

    /** The control: the same post with the kind named is taken, and the column holds the word -- so the refusal is about the field and nothing else. */
    #[DataProvider('theTwoAddHalves')]
    public function test_an_add_that_names_its_kind_of_digital_product_is_saved(string $version): void
    {
        $answer = $this->answerFor($version, 'add', ['product_type' => 'digital', 'digital_product_type' => self::KIND]);

        $this->assertSame([], $this->refusals($answer), "the {$version} add refused a digital product that names its kind");
        $this->assertSame(
            self::KIND,
            (string) $this->theRowCoded(self::SECOND_CODE)?->digital_product_type,
            "the {$version} add did not store the kind of digital product it was told",
        );
    }

    /** A physical product names no kind, and is not asked for one. */
    #[DataProvider('theFourHalves')]
    public function test_a_physical_product_is_not_asked_which_kind_of_digital_product_it_is(string $version, string $half): void
    {
        $answer = $this->answerFor($version, $half, ['product_type' => 'physical']);

        $this->assertSame(
            [],
            $this->refusalsAboutTheField($answer, 'digital_product_type'),
            "the {$version} {$half} asked a physical product which kind of digital product it is",
        );
    }

    /**
     * The pin, not a fix: an update that posts no file keeps the stored one.
     *
     * This is why the update halves ask for the kind and not for the file. If the rule the add halves carry were put on the update
     * as well, every edit of a ready product that is not re-uploading its file would be refused.
     */
    #[DataProvider('theTwoUpdateHalves')]
    public function test_an_update_of_a_ready_product_that_posts_no_file_keeps_the_stored_one(string $version): void
    {
        $this->addTheControlProduct($version);
        DB::table('products')->where('code', self::CODE)
            ->update(['digital_product_type' => 'ready_product', 'digital_file_ready' => self::STORED_FILE]);

        $answer = $this->answerFor($version, 'update', ['product_type' => 'digital', 'digital_product_type' => 'ready_product'], addControl: false);

        $this->assertSame([], $this->refusals($answer), "the {$version} update refused an edit of a ready product whose file is already on file");
        $this->assertSame(
            self::STORED_FILE,
            (string) $this->theRowCoded(self::CODE)?->digital_file_ready,
            "the {$version} update lost the ready file that was already on the row",
        );
    }

    /**
     * One post, against whichever half is being asked.
     *
     * An update needs a product to update, so the control product is added first with everything each half accepts, and the fields
     * under test are posted as the edit. An add posts them under a code of its own.
     *
     * @param array<string, mixed> $under the fields of this post that are what the case is about
     */
    private function answerFor(string $version, string $half, array $under, bool $addControl = true): JsonResponse
    {
        if ($half === 'update' && $addControl) {
            $this->addTheControlProduct($version);
        }

        $fields = $this->postedWith($version) + $under;

        return match ("{$version} {$half}") {
            'v3 add' => $this->v3AddAnswer(self::SECOND_CODE, [], $fields),
            'v3 update' => $this->v3UpdateAnswer((int) $this->theRowCoded(self::CODE)?->id, self::CODE, [], $fields),
            'v2 add' => $this->v2AddAnswer(self::SECOND_CODE, $fields),
            'v2 update' => $this->v2UpdateAnswer((int) $this->theRowCoded(self::CODE)?->id, self::CODE, $fields),
        };
    }

    private function addTheControlProduct(string $version): void
    {
        $fields = $this->postedWith($version) + ['product_type' => 'digital', 'digital_product_type' => self::KIND];
        $answer = $version === 'v3'
            ? $this->v3AddAnswer(self::CODE, [], $fields)
            : $this->v2AddAnswer(self::CODE, $fields);

        $this->assertSame([], $this->refusals($answer), "the {$version} add refused the control product this file-s update cases need");
        $this->assertNotNull($this->theRowCoded(self::CODE), "the {$version} add saved no control product for this file-s update cases");
    }

    /**
     * Everything a post of either version needs, except what the case under test says.
     *
     * v3 takes the text lists as json strings and v2 as posted arrays, which is the one difference between the two shapes.
     *
     * @return array<string, mixed>
     */
    private function postedWith(string $version): array
    {
        $lists = ['lang' => [self::SHOP_LOCALE], 'name' => ['Serum'], 'description' => ['A serum']];

        return ($version === 'v3' ? array_map('json_encode', $lists) : $lists)
            + ['unit_price' => 10, 'current_stock' => 2, 'brand_id' => 1];
    }

    private function theRowCoded(string $code): ?object
    {
        return DB::table('products')->where('code', $code)->first();
    }
}
