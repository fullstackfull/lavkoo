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
 * What every seller product form does with a posted `lang` that is not a list of language codes.
 *
 * All four halves of the seller product resource -- v3 add, v3 update, v2 add, v2 update -- index the posted text lists by the
 * position of the asked locale inside the posted `lang` list:
 *
 *     $request->name[array_search(Helpers::default_lang(), $request->lang)]
 *
 * (v3 :674, :686, :1029, :1063; v2 :230, :261, :453, :484). `array_search()`'s second argument is declared `array`, so a `lang`
 * that is not one reaches it as a word, a number or null and PHP raises a TypeError inside the controller. The validator above
 * asks only `'lang' => 'required'` (v3 :616, v2 :168), which a word satisfies.
 *
 * The seller app always posts a list, so this is not a path a seller walks; it is what the api does with a post nobody checked,
 * and a TypeError inside a controller is a 500 with a stack trace, not an answer a client can act on. Every other shape this
 * programme has taken in hand -- the discount, the installation's uploads -- answers the same kind of post with a refusal that
 * names the field, so this one does too.
 *
 * Pinned here and DELIBERATELY NOT CHANGED: a `lang` list that IS a list but does not carry the asked locale. `array_search()`
 * answers `false`, PHP reads `false` as the index `0`, and the row takes the FIRST posted locale's text. The seller is answered
 * `successfully product updated` either way. That is the behaviour on every installation today, the fallback is harmless where
 * the first locale is the shop's own, and nothing measured says which locale such a post should land in -- so this file holds it
 * still rather than moving it.
 */
class APostedLanguageListIsAListInEverySellerFormTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    /** The locale the seller's app asks in, and so the one the row's own columns are written from. */
    private const SHOP_LOCALE = 'sa';

    private const CODE = 'LANG100';

    /** A second code, so an add that must be refused cannot collide with the control product a update case needs. */
    private const SECOND_CODE = 'LANG200';

    private const SHOP_NAME = 'Serum as the shop types it';
    private const OTHER_NAME = 'Serum';

    /** What a refused edit must NOT leave in the row. */
    private const EDITED_NAME = 'Vitamin C Serum, as the shop retypes it';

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

    /**
     * The four halves, each against each shape of `lang` that is not a list of language codes.
     *
     * @return array<string, array{string, string, mixed}>
     */
    public static function theFourHalvesAgainstEveryShapeThatIsNotAList(): array
    {
        $shapes = [
            'a single language code rather than a list of them' => 'sa',
            'a list with nothing in it' => [],
            'a map of codes rather than a list' => ['first' => 'sa', 'second' => 'en'],
            'a list with an empty code in it' => ['sa', ''],
            'a list with something that is not a code in it' => ['sa', ['en']],
        ];

        $cases = [];
        foreach (['v3', 'v2'] as $version) {
            foreach (['add', 'update'] as $half) {
                foreach ($shapes as $saidAbout => $posted) {
                    $cases["seller API {$version}, the {$half}, {$saidAbout}"] = [$version, $half, $posted];
                }
            }
        }

        return $cases;
    }

    /** @return array<string, array{string, mixed}> */
    public static function theTwoAddHalvesAgainstEveryShapeThatIsNotAList(): array
    {
        return self::theHalvesNamed('add');
    }

    /** @return array<string, array{string, mixed}> */
    public static function theTwoUpdateHalvesAgainstEveryShapeThatIsNotAList(): array
    {
        return self::theHalvesNamed('update');
    }

    /** @return array<string, array{string, mixed}> */
    private static function theHalvesNamed(string $half): array
    {
        $cases = [];
        foreach (self::theFourHalvesAgainstEveryShapeThatIsNotAList() as $saidAbout => $case) {
            if ($case[1] === $half) {
                $cases[$saidAbout] = [$case[0], $case[2]];
            }
        }

        return $cases;
    }

    #[DataProvider('theFourHalvesAgainstEveryShapeThatIsNotAList')]
    public function test_a_posted_lang_that_is_not_a_list_of_codes_is_refused_and_not_indexed(string $version, string $half, mixed $posted): void
    {
        $answer = $this->answerFor($version, $half, $posted);

        $this->assertSame(
            [$this->theRefusalEachVersionGivesFor($version, $posted)],
            $this->refusalsAboutTheField($answer, 'lang'),
            "the {$version} {$half} did not refuse a lang that is not a list of language codes: " . json_encode($answer->getData(true)),
        );
    }

    /**
     * Which refusal the field carries, which is not this programme's own sentence in one measured case.
     *
     * `Helpers::validationErrorProcessor()` answers the FIRST message a field holds, and v2 takes `lang` as a posted array, so an
     * empty one fails the `'lang' => 'required'` rule that stands above everything here and is answered with Laravel's own
     * sentence. v3 takes the same post as the json string `"[]"`, which `required` passes, so there the sentence is this one.
     * Left that way on purpose: the empty list IS refused on both versions, and rewording a refusal an existing rule already
     * makes is not what this change is for.
     */
    private function theRefusalEachVersionGivesFor(string $version, mixed $posted): string
    {
        return $version === 'v2' && $posted === []
            ? trans('validation.required', ['attribute' => trans('validation.attributes.lang')])
            : $this->theRefusalThisProgrammeGives();
    }

    #[DataProvider('theTwoAddHalvesAgainstEveryShapeThatIsNotAList')]
    public function test_an_add_whose_lang_is_not_a_list_of_codes_saves_no_product(string $version, mixed $posted): void
    {
        $this->answerFor($version, 'add', $posted);

        $this->assertNull(
            $this->theRowCoded(self::SECOND_CODE),
            "the {$version} add saved a product from a post whose lang is not a list of language codes",
        );
    }

    #[DataProvider('theTwoUpdateHalvesAgainstEveryShapeThatIsNotAList')]
    public function test_an_update_whose_lang_is_not_a_list_of_codes_leaves_the_product_as_it_was(string $version, mixed $posted): void
    {
        $this->answerFor($version, 'update', $posted, self::EDITED_NAME);

        $this->assertSame(
            self::SHOP_NAME,
            (string) $this->theRowCoded(self::CODE)?->name,
            "the {$version} update wrote text from a post whose lang is not a list of language codes",
        );
    }

    /** The control: the very same post with a real list of codes in it is saved, so the refusal above is about the list and nothing else. */
    #[DataProvider('theTwoSellerApiVersions')]
    public function test_a_posted_lang_that_is_a_list_of_codes_is_still_saved(string $version): void
    {
        $answer = $this->answerFor($version, 'add', [self::SHOP_LOCALE, 'en']);

        $this->assertSame([], $this->refusals($answer), "the {$version} add refused a lang that is a list of language codes");
        $this->assertSame(
            self::SHOP_NAME,
            (string) $this->theRowCoded(self::SECOND_CODE)?->name,
            "the {$version} add did not write the asked locale-s text from a lang that is a list of language codes",
        );
    }

    /**
     * The pin, not a fix: a list without the asked locale in it takes the FIRST posted locale's text.
     *
     * `array_search()` answers `false`, PHP reads that as the index `0`, and the seller is told the product saved. Left exactly as
     * it is -- see this file's own docblock for why.
     */
    #[DataProvider('theTwoSellerApiVersions')]
    public function test_a_list_without_the_asked_locale_in_it_still_takes_the_first_locales_text(string $version): void
    {
        $answer = $this->answerFor($version, 'add', ['en', 'ae']);

        $this->assertSame([], $this->refusals($answer), "the {$version} add refused a list of codes that does not carry the asked locale");
        $this->assertSame(
            self::SHOP_NAME,
            (string) $this->theRowCoded(self::SECOND_CODE)?->name,
            "the {$version} add no longer takes the first posted locale-s text for a list that does not carry the asked locale",
        );
    }

    /** @return array<string, array{string}> */
    public static function theTwoSellerApiVersions(): array
    {
        return ['seller API v2' => ['v2'], 'seller API v3' => ['v3']];
    }

    /**
     * One post, against whichever half is being asked.
     *
     * An update needs a product to update, so the control product is added first with a list every half accepts, and the shape
     * under test is posted as the edit. An add posts it under a code of its own, so the refused add and the control product can
     * never be read for one another.
     */
    private function answerFor(string $version, string $half, mixed $posted, string $name = self::SHOP_NAME): JsonResponse
    {
        if ($half === 'update') {
            $this->addTheControlProduct($version);
        }

        $fields = $this->postedWith($version, $posted, $name);

        return match ("{$version} {$half}") {
            'v3 add' => $this->v3AddAnswer(self::SECOND_CODE, [], $fields),
            'v3 update' => $this->v3UpdateAnswer((int) $this->theRowCoded(self::CODE)?->id, self::CODE, [], $fields),
            'v2 add' => $this->v2AddAnswer(self::SECOND_CODE, $fields),
            'v2 update' => $this->v2UpdateAnswer((int) $this->theRowCoded(self::CODE)?->id, self::CODE, $fields),
        };
    }

    private function addTheControlProduct(string $version): void
    {
        $fields = $this->postedWith($version, [self::SHOP_LOCALE, 'en']);
        $answer = $version === 'v3'
            ? $this->v3AddAnswer(self::CODE, [], $fields)
            : $this->v2AddAnswer(self::CODE, $fields);

        $this->assertSame([], $this->refusals($answer), "the {$version} add refused the control product this file-s update cases need");
        $this->assertNotNull($this->theRowCoded(self::CODE), "the {$version} add saved no control product for this file-s update cases");
    }

    /**
     * The three lists of one of these posts, with `lang` replaced by whatever shape is under test.
     *
     * v3 takes the lists as json strings and v2 as posted arrays, so a shape that is not a list is encoded the same way: what v3
     * reads back out of `json_decode` is the shape the provider named, exactly as v2 reads it straight off the request.
     *
     * @return array<string, mixed>
     */
    private function postedWith(string $version, mixed $lang, string $name = self::SHOP_NAME): array
    {
        $lists = [
            'lang' => $lang,
            'name' => [$name, self::OTHER_NAME],
            'description' => [$name, self::OTHER_NAME],
        ];

        return ($version === 'v3' ? array_map('json_encode', $lists) : $lists)
            + ['unit_price' => 10, 'current_stock' => 2, 'brand_id' => 1];
    }

    private function theRowCoded(string $code): ?object
    {
        return DB::table('products')->where('code', $code)->first();
    }

    private function theRefusalThisProgrammeGives(): string
    {
        return translate('The_languages_a_product_is_posted_in_must_be_a_list_of_language_codes') . '!';
    }
}
