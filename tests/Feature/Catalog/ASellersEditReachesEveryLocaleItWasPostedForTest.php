<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Which locale lives in the product row, and which in a translation row, asked of both halves of the seller product resource.
 *
 * Every write of the row's own `name` and `details` -- in BOTH halves of BOTH api versions -- takes the text at the
 * `Helpers::default_lang()` index of the posted `lang` list (v3 :674, :686, :1029, :1063; v2 :230, :261, :453, :484). On an api
 * request `Helpers::default_lang()` is `App::getLocale()`, the locale the seller's app asked in: `RequestArea::isApi()` is true for
 * every path whose first segment is `api`, and `Helpers::default_lang()` takes that branch first.
 *
 * So the loop that writes every OTHER locale into `translations` has to skip that same locale, or the row's own text is written
 * twice over and one other locale's text is not written at all. The add halves do skip it. The update halves skipped the literal
 * `'en'` instead, which is the same locale only on an installation whose sellers ask in English.
 *
 * The harm is on the read side, and it is not cosmetic. Product's `translate` global scope (Product.php:532) eager-loads
 * translations for the asked locale ONLY, and `getNameAttribute` / `getDetailsAttribute` (:446, :455) return
 * `$this->translations[0]->value ?? $name` -- the translation row WINS, and the column is only the fallback for a locale that has
 * no row. A seller whose app asks in `sa` therefore:
 *
 *   - adds a product: the row carries the Arabic text, and `en` gets a translation row. A reader in `en` is served that row.
 *   - edits it: the row carries the new Arabic text, a redundant `sa` translation row appears, and the `en` row is NOT touched.
 *     The answer is `successfully product updated`. The reader in `en` keeps the text of the very first save, through any number
 *     of edits, and nothing anywhere says so.
 *
 * The locale codes here are `sa` and `en` and the text of both is plain ascii. What is under test is which INDEX of the posted
 * lists each half reads; a word in Arabic script would put this file on the Arabic reviewer's list and prove nothing extra.
 *
 * Left alone, with the reason: `TranslationRepository::add`/`update` (:20, :40), the two Blog traits and
 * `PushNotificationSettingsController:159` also name the literal `'en'`, but their add and update halves agree WITH EACH OTHER, so
 * no edit is lost through them. Changing those would move admin-panel behaviour with no measured defect behind it.
 */
class ASellersEditReachesEveryLocaleItWasPostedForTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** The locale the seller's app asks in: its text belongs in the row's own columns. */
    private const SHOP_LOCALE = 'sa';

    /** A locale the seller also typed: its text belongs in a translation row, and must still be there after an edit. */
    private const READER_LOCALE = 'en';

    private const CODE = 'LOC100';

    private const SHOP_NAME = 'Serum as the shop types it';
    private const SHOP_DETAILS = 'A serum, described as the shop types it';
    private const READER_NAME = 'Serum';
    private const READER_DETAILS = 'A serum';
    private const READER_NAME_EDITED = 'Vitamin C Serum';
    private const READER_DETAILS_EDITED = 'A serum, with the ingredient the seller forgot to name';

    private ?int $ownProductId = null;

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

    #[DataProvider('theTwoSellerApiVersions')]
    public function test_the_add_puts_the_asked_locale_in_the_row_itself(string $version): void
    {
        $this->addInBothLocales($version);

        $this->assertSame(self::SHOP_NAME, $this->theRawRow()->name, 'the row does not carry the name of the locale the app asked in');
        $this->assertSame(self::SHOP_DETAILS, $this->theRawRow()->details, 'the row does not carry the description of the locale the app asked in');
    }

    #[DataProvider('theTwoSellerApiVersions')]
    public function test_the_add_puts_the_other_locale_in_a_translation_row(string $version): void
    {
        $this->addInBothLocales($version);

        $this->assertSame(self::READER_NAME, $this->theTranslation(self::READER_LOCALE, 'name'), 'the add wrote no name for the other locale');
        $this->assertSame(self::READER_DETAILS, $this->theTranslation(self::READER_LOCALE, 'description'), 'the add wrote no description for the other locale');
    }

    #[DataProvider('theTwoSellerApiVersions')]
    public function test_the_add_writes_no_translation_row_for_the_locale_the_row_itself_holds(string $version): void
    {
        $this->addInBothLocales($version);

        $this->assertNull($this->theTranslation(self::SHOP_LOCALE, 'name'), 'the add duplicated the row-s own name into a translation row');
        $this->assertNull($this->theTranslation(self::SHOP_LOCALE, 'description'), 'the add duplicated the row-s own description into a translation row');
    }

    #[DataProvider('theTwoSellerApiVersions')]
    public function test_the_edit_puts_the_asked_locale_in_the_row_itself(string $version): void
    {
        $this->addInBothLocales($version);
        $this->editInBothLocales($version);

        $this->assertSame(self::SHOP_NAME, $this->theRawRow()->name, 'the edit moved which locale the row itself holds');
        $this->assertSame(self::SHOP_DETAILS, $this->theRawRow()->details, 'the edit moved which locale the row itself holds');
    }

    /** @return array<string, array{string, string, string}> */
    public static function theTwoTranslatedFieldsOfBothVersions(): array
    {
        $cases = [];
        foreach (['v2', 'v3'] as $version) {
            $cases["seller API {$version}, the name"] = [$version, 'name', self::READER_NAME_EDITED];
            $cases["seller API {$version}, the description"] = [$version, 'description', self::READER_DETAILS_EDITED];
        }

        return $cases;
    }

    #[DataProvider('theTwoTranslatedFieldsOfBothVersions')]
    public function test_an_edit_of_the_other_locale_is_what_a_reader_of_that_locale_then_gets(string $version, string $key, string $edited): void
    {
        $this->addInBothLocales($version);
        $this->editInBothLocales($version);

        $this->assertSame(
            $edited,
            $this->theTranslation(self::READER_LOCALE, $key),
            "the {$version} edit to {$key} in the other locale was answered as saved and then discarded",
        );
    }

    #[DataProvider('theTwoSellerApiVersions')]
    public function test_the_edit_writes_no_translation_row_for_the_locale_the_row_itself_holds(string $version): void
    {
        $this->addInBothLocales($version);
        $this->editInBothLocales($version);

        $this->assertNull($this->theTranslation(self::SHOP_LOCALE, 'name'), 'the edit duplicated the row-s own name into a translation row');
        $this->assertNull($this->theTranslation(self::SHOP_LOCALE, 'description'), 'the edit duplicated the row-s own description into a translation row');
    }

    /**
     * What a reader of the other locale is actually served, rather than what the table holds.
     *
     * The relation is loaded here exactly as the `translate` global scope loads it -- one locale, nothing else -- so the accessor's
     * own assumption that `translations[0]` is the name and `translations[1]` the description is under test too.
     */
    #[DataProvider('theTwoSellerApiVersions')]
    public function test_a_reader_of_the_other_locale_is_served_the_translation_row_and_not_the_column(string $version): void
    {
        $this->addInBothLocales($version);
        $this->editInBothLocales($version);

        $asTheReaderGetsIt = Product::withoutGlobalScopes()
            ->with(['translations' => static fn ($query) => $query->where('locale', self::READER_LOCALE)])
            ->where('code', self::CODE)
            ->firstOrFail();

        $this->assertSame(self::READER_NAME_EDITED, $asTheReaderGetsIt->name, 'a reader of the other locale is not served that locale-s edited name');
        $this->assertSame(self::READER_DETAILS_EDITED, $asTheReaderGetsIt->details, 'a reader of the other locale is not served that locale-s edited description');
    }

    /**
     * The regression guard: four halves, one question.
     *
     * Four per file -- a name and a description in the add half, and the same two in the update half. A literal in any of them is
     * the defect this file exists for, whichever direction it is reintroduced from.
     */
    public function test_neither_seller_api_decides_the_rows_locale_by_a_literal(): void
    {
        foreach (['v2', 'v3'] as $version) {
            $path = base_path("app/Http/Controllers/RestAPI/{$version}/seller/ProductController.php");
            $source = (string) file_get_contents($path);

            $this->assertStringNotContainsString(
                "\$key != 'en'",
                $source,
                "seller API {$version} decides which locale the product row holds by a literal, and its own write of that row does not",
            );
            $this->assertSame(
                4,
                substr_count($source, "\$key != Helpers::default_lang()"),
                "seller API {$version} does not ask for the asked locale in all four places: a name and a description, in the add half and the update half",
            );
        }
    }

    /**
     * The three lists every one of these posts carries, in the order the locales were typed.
     *
     * v3 takes them as json strings and v2 as posted arrays -- the same lists, read through `json_decode($request[...])` on one
     * version and `$request->name[$index]` on the other, which is why the encoding is the only thing that differs here.
     *
     * @return array<string, mixed>
     */
    private function postedInBothLocales(string $version, string $readerName, string $readerDetails): array
    {
        $lists = [
            'lang' => [self::SHOP_LOCALE, self::READER_LOCALE],
            'name' => [self::SHOP_NAME, $readerName],
            'description' => [self::SHOP_DETAILS, $readerDetails],
        ];

        return ($version === 'v3' ? array_map('json_encode', $lists) : $lists)
            + ['unit_price' => 10, 'current_stock' => 2, 'brand_id' => 1];
    }

    private function addInBothLocales(string $version): void
    {
        $posted = $this->postedInBothLocales($version, self::READER_NAME, self::READER_DETAILS);
        $answer = $version === 'v3'
            ? $this->v3AddAnswer(self::CODE, [], $posted)
            : $this->v2AddAnswer(self::CODE, $posted);

        $this->assertNotSame(500, $answer->getStatusCode(), "the {$version} add did not save at all: " . json_encode($answer->getData(true)));
        $this->assertSame([], $this->refusals($answer), "the {$version} add refused the post this file is built on");
    }

    private function editInBothLocales(string $version): void
    {
        $posted = $this->postedInBothLocales($version, self::READER_NAME_EDITED, self::READER_DETAILS_EDITED);
        $own = $this->theSavedProductId();
        $answer = $version === 'v3'
            ? $this->v3UpdateAnswer($own, self::CODE, [], $posted)
            : $this->v2UpdateAnswer($own, self::CODE, $posted);

        $this->assertNotSame(500, $answer->getStatusCode(), "the {$version} edit did not save at all: " . json_encode($answer->getData(true)));
        $this->assertSame([], $this->refusals($answer), "the {$version} edit refused the post this file is built on");
    }

    /** @return array<string, array{string}> */
    public static function theTwoSellerApiVersions(): array
    {
        return ['seller API v2' => ['v2'], 'seller API v3' => ['v3']];
    }

    private function theSavedProductId(): int
    {
        return (int) $this->theRawRow()->id;
    }

    /** The row as the table holds it, read past the accessors: `$product->name` is the translated one, which is the other half of this. */
    private function theRawRow(): object
    {
        $row = DB::table('products')->where('code', self::CODE)->first();
        $this->assertNotNull($row, 'no product carries the code every post of this file names');

        return $row;
    }

    private function theTranslation(string $locale, string $key): ?string
    {
        $row = DB::table('translations')
            ->where('translationable_type', 'App\Models\Product')
            ->where('translationable_id', $this->theSavedProductId())
            ->where('locale', $locale)
            ->where('key', $key)
            ->first();

        return $row === null ? null : (string) $row->value;
    }
}
