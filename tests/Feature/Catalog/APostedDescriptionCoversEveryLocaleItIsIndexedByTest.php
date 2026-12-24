<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\TheLocaleListAProductFormPosts;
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
 * Seller API v2 refuses a `description` that does not cover the locale list it is indexed by.
 *
 * **The defect.** Both halves write the row's own text with
 * `$request->description[array_search(Helpers::default_lang(), $request->lang)]`, and the translation loop then indexes
 * `$request->description[$index]` once per posted locale. Neither validator declared `description` at all: `'name'` and `'lang'`
 * were `required` and the field the same lines index was not. So a post without it reached `null[...]`, which PHP 8 raises
 * through `HandleExceptions::handleError` as an `ErrorException` -- a 500 -- and one SHORTER than the locale list was the same
 * 500 at the index it did not reach, inside the loop, after the product row had already been written.
 *
 * **It is the twin's own refusal.** Both panel product forms already refuse a product posted with no description
 * ({@see \App\Http\Requests\Concerns\RefusesWhatBothProductFormsRefuse::refuseADescriptionThatIsOnlyMarkup}), under the key
 * `Product_description_is_required`. The API now says the same sentence, so a seller refused by the API reads what the panel
 * would have shown them rather than a new wording, and no locale gains a key.
 *
 * The rule lives beside the one for the locale list itself, in {@see TheLocaleListAProductFormPosts}, because it is the same
 * reading error one field on: a value indexed by a position has to reach that position.
 */
class APostedDescriptionCoversEveryLocaleItIsIndexedByTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    private const SHOP_LOCALE = 'sa';

    private const CODE = 'DESC100';

    /** A second code, so an add that must be refused cannot collide with the control product an update case needs. */
    private const SECOND_CODE = 'DESC200';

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
     * Every shape that is not a text list reaching every position of the posted locale list.
     *
     * @return array<string, array{mixed}>
     */
    public static function everyShapeThatDoesNotCoverTheList(): array
    {
        return [
            'nothing posted at all' => [null],
            'one string, not a list' => ['A serum'],
            'shorter than the locale list' => [['A serum']],
            'a map rather than a list' => [['sa' => 'A serum', 'en' => 'A serum']],
            'a list of one where two locales were posted' => [['A serum']],
        ];
    }

    #[DataProvider('everyShapeThatDoesNotCoverTheList')]
    public function test_an_add_whose_description_does_not_cover_the_locale_list_is_refused(mixed $posted): void
    {
        $answer = $this->v2AddAnswer(self::SECOND_CODE, $this->postedWith($posted));

        $this->assertNotSame(
            [],
            $this->refusalsAboutTheField($answer, 'description'),
            'the v2 add did not refuse a description that does not cover the locale list: ' . json_encode($answer->getData(true)),
        );
        $this->assertNull($this->theRowCoded(self::SECOND_CODE), 'a refused add must write no product');
    }

    #[DataProvider('everyShapeThatDoesNotCoverTheList')]
    public function test_an_update_whose_description_does_not_cover_the_locale_list_is_refused(mixed $posted): void
    {
        $this->addTheControlProduct();

        $answer = $this->v2UpdateAnswer((int) $this->theRowCoded(self::CODE)?->id, self::CODE, $this->postedWith($posted));

        $this->assertNotSame(
            [],
            $this->refusalsAboutTheField($answer, 'description'),
            'the v2 update did not refuse a description that does not cover the locale list: ' . json_encode($answer->getData(true)),
        );
    }

    /**
     * The sentence is the panel's own, so a seller reads what the panel would have shown them.
     *
     * Asked of a list ONE ENTRY SHORT, and not of an absent description: `Helpers::validationErrorProcessor()` answers the FIRST
     * message a field holds, and an absent or non-array value is refused above this by the `required|array` rule, in Laravel's
     * own words. Both are refusals and neither is a 500, which is what this change is for; the sentence this programme chose is
     * the one on the shape only this programme's rule can see.
     */
    public function test_the_refusal_is_the_sentence_both_panel_forms_already_give(): void
    {
        $answer = $this->v2AddAnswer(self::SECOND_CODE, $this->postedWith(['As the shop types it']));

        $this->assertSame(
            [app(TheLocaleListAProductFormPosts::class)->theRefusalForADescriptionThatDoesNotCoverIt()],
            $this->refusalsAboutTheField($answer, 'description'),
        );
    }

    /** A description that DOES cover the list is still saved, so the refusal refuses nothing legitimate. */
    public function test_a_description_that_covers_the_locale_list_is_still_saved(): void
    {
        $answer = $this->v2AddAnswer(self::SECOND_CODE, $this->postedWith(['As the shop types it', 'A serum']));

        $this->assertSame([], $this->refusalsAboutTheField($answer, 'description'), json_encode($answer->getData(true)));
        $this->assertNotNull($this->theRowCoded(self::SECOND_CODE), 'a complete post must still write the product');
    }

    /** An entry may be EMPTY: the translation loop asks whether there is one before writing it, so a locale with nothing is real. */
    public function test_an_empty_entry_is_not_a_missing_one(): void
    {
        $answer = $this->v2AddAnswer(self::SECOND_CODE, $this->postedWith(['As the shop types it', '']));

        $this->assertSame([], $this->refusalsAboutTheField($answer, 'description'), json_encode($answer->getData(true)));
        $this->assertNotNull($this->theRowCoded(self::SECOND_CODE));
    }

    /**
     * ANTI-VACUITY: the rule itself answers true for a list that covers the positions and false for each shape above.
     *
     * Without this the cases could all be passing on the `required|array` rule alone, and a list one entry short -- the shape
     * that was a 500 inside the loop rather than on the first line -- would be the one nobody measured.
     */
    public function test_the_rule_reads_a_short_list_as_not_covering_the_list(): void
    {
        $rule = app(TheLocaleListAProductFormPosts::class);
        $twoLocales = [self::SHOP_LOCALE, 'en'];

        $this->assertTrue($rule->coversEveryLocale(['one', 'two'], $twoLocales));
        $this->assertTrue($rule->coversEveryLocale(['one', 'two', 'three'], $twoLocales), 'a longer list reaches every position');
        $this->assertFalse($rule->coversEveryLocale(['one'], $twoLocales), 'a list one entry short is the 500 inside the loop');
        $this->assertFalse($rule->coversEveryLocale('one', $twoLocales));
        $this->assertFalse($rule->coversEveryLocale(null, $twoLocales));
        $this->assertFalse($rule->coversEveryLocale(['sa' => 'one', 'en' => 'two'], $twoLocales), 'a map is not a list');
    }

    /** @return array<string, mixed> the fields of a post in two locales, with the description under test */
    private function postedWith(mixed $description): array
    {
        // `v2Fields()` leaves the price out on purpose, so a request about the code creates nothing; a case that must SAVE has to
        // put it back, exactly as the sibling test of the locale list does.
        return [
            'lang' => [self::SHOP_LOCALE, 'en'],
            'name' => ['As the shop types it', 'Serum'],
            'description' => $description,
            'unit_price' => 10,
            'current_stock' => 2,
            'brand_id' => 1,
        ];
    }

    private function theRowCoded(string $code): ?object
    {
        return DB::table('products')->where('code', $code)->first();
    }

    private function addTheControlProduct(): void
    {
        $answer = $this->v2AddAnswer(self::CODE, $this->postedWith(['As the shop types it', 'A serum']));

        $this->assertSame([], $this->refusalsAboutTheField($answer, 'description'), 'the control product itself was refused');
        $this->assertNotNull($this->theRowCoded(self::CODE), 'the update cases need a product to edit');
    }
}
