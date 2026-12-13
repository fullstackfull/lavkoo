<?php

namespace Tests\Feature\Catalog;

use App\Services\Storefront\StorefrontCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use Illuminate\Support\Facades\Cache;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A5 to A8: the seller apps (API v2 and v3) add and edit a product. Each request here is made to fail on a field that has nothing to do with
 * the code (no price), so what is read is only whether the code was one of the refusals: nothing is ever created.
 */
class SellerProductCodeGatesTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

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

    // ---- A5, A6: the seller app v2 ---------------------------------------------------------------------------------------------

    public function test_v2_add_refuses_a_code_held_by_any_country_while_the_switch_is_off(): void
    {
        $this->insertCodedProduct(code: '100001', country: 'KW');

        $this->assertContains('code', $this->v2Add('100001'));
    }

    public function test_v2_add_is_checked_in_the_table_default_country_with_the_switch_on(): void
    {
        $this->scopeCodesByCountry();
        $this->insertCodedProduct(code: '100001', country: 'SA');
        $this->insertCodedProduct(code: '100002', country: 'KW');

        $this->assertContains('code', $this->v2Add('100001'));
        $this->assertNotContains('code', $this->v2Add('100002'));
    }

    public function test_v2_edit_keeps_its_own_code_and_is_checked_in_the_products_country(): void
    {
        $this->scopeCodesByCountry();
        $own = $this->insertCodedProduct(code: '100001', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
        $this->insertCodedProduct(code: '100002', country: 'KW');
        $this->insertCodedProduct(code: '100003', country: 'SA');

        $this->assertNotContains('code', $this->v2Update($own, '100001'));
        $this->assertNotContains('code', $this->v2Update($own, '100002'));
        $this->assertContains('code', $this->v2Update($own, '100003'));
    }

    public function test_v2_edit_refuses_a_code_held_by_another_product_in_any_country_while_the_switch_is_off(): void
    {
        $own = $this->insertCodedProduct(code: '100001', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
        $this->insertCodedProduct(code: '100002', country: 'KW');

        $this->assertContains('code', $this->v2Update($own, '100002'));
        $this->assertNotContains('code', $this->v2Update($own, '100001'));
    }

    public function test_v2_is_global_again_when_the_column_is_missing(): void
    {
        $own = $this->insertCodedProduct(code: '100001', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
        $this->insertCodedProduct(code: '100002', country: 'KW');
        $this->scopeCodesByCountry();
        $this->dropStorefrontCountryColumn();

        $this->assertContains('code', $this->v2Add('100002'));
        $this->assertContains('code', $this->v2Update($own, '100002'));
    }

    // ---- A7, A8: the seller app v3 ---------------------------------------------------------------------------------------------

    public function test_v3_add_refuses_a_code_held_by_any_country_while_the_switch_is_off(): void
    {
        $this->insertCodedProduct(code: 'SKU100', country: 'KW');

        $this->assertContains('code', $this->v3Add('SKU100'));
    }

    public function test_v3_add_is_checked_in_the_table_default_country_with_the_switch_on(): void
    {
        $this->scopeCodesByCountry();
        $this->insertCodedProduct(code: 'SKU100', country: 'SA');
        $this->insertCodedProduct(code: 'SKU200', country: 'KW');

        $this->assertContains('code', $this->v3Add('SKU100'), 'a duplicate inside the country the seller product is saved in');
        $this->assertNotContains('code', $this->v3Add('SKU200'), 'the same code in another country is allowed on create');
    }

    public function test_v3_edit_keeps_its_own_code_and_is_checked_in_the_products_country(): void
    {
        $this->scopeCodesByCountry();
        $own = $this->insertCodedProduct(code: 'SKU100', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
        $this->insertCodedProduct(code: 'SKU200', country: 'KW');
        $this->insertCodedProduct(code: 'SKU300', country: 'SA');

        $this->assertNotContains('code', $this->v3Update($own, 'SKU100'), 'an update keeps its own code valid');
        $this->assertNotContains('code', $this->v3Update($own, 'SKU200'), 'the same code in another country is allowed on update');
        $this->assertContains('code', $this->v3Update($own, 'SKU300'));
    }

    public function test_v3_edit_refuses_a_code_held_by_another_product_in_any_country_while_the_switch_is_off(): void
    {
        $own = $this->insertCodedProduct(code: 'SKU100', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
        $this->insertCodedProduct(code: 'SKU200', country: 'KW');

        $this->assertContains('code', $this->v3Update($own, 'SKU200'));
        $this->assertNotContains('code', $this->v3Update($own, 'SKU100'));
    }

    public function test_v3_is_global_again_when_the_column_is_missing(): void
    {
        $own = $this->insertCodedProduct(code: 'SKU100', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
        $this->insertCodedProduct(code: 'SKU200', country: 'KW');
        $this->scopeCodesByCountry();
        $this->dropStorefrontCountryColumn();

        $this->assertContains('code', $this->v3Add('SKU200'));
        $this->assertContains('code', $this->v3Update($own, 'SKU200'));
    }

    // ---- the length and shape of a code, which only four of these five paths asked for ------------------------------------------

    /** @return array<string, array{0: string}> every code outside the six-to-twenty alphanumeric window the other paths ask for */
    public static function codesOutsideTheWindow(): array
    {
        return [
            'one character' => ['A'],
            'five characters, one short of the minimum' => ['SKU10'],
            'twenty-one characters, one past the maximum' => ['SKU111111111111111111'],
            'a code with a space' => ['SKU 100'],
            'a code with a dash' => ['SKU-100'],
        ];
    }

    /**
     * The old app's add asked for uniqueness and nothing else.
     *
     * The panel's add form, the panel's edit form and seller API v3's add and update all ask for six to twenty alphanumeric
     * characters. This one asked for none of it, so a one-character code, a three-hundred-character one or `SKU 100` with a space
     * in it went into the table -- and the panel's edit form deliberately keeps no minimum, so that row could never be corrected
     * (ProductFormGatesTest records the reason: a row written before the bound existed has to stay editable somewhere). This path
     * was the last door that let a new one in.
     */
    #[DataProvider('codesOutsideTheWindow')]
    public function test_v2_add_refuses_a_code_outside_the_window_its_four_twins_ask_for(string $code): void
    {
        $this->assertContains('code', $this->v2Add($code), "a code of " . strlen($code) . " characters, or one with a character the regex refuses, was taken by the old app's add");
    }

    /** The same window on seller API v3's add, which already asked for it: a regression guard, not a change. */
    #[DataProvider('codesOutsideTheWindow')]
    public function test_v3_add_goes_on_refusing_a_code_outside_the_window(string $code): void
    {
        $this->assertContains('code', $this->v3Add($code));
    }

    public function test_v2_add_takes_a_code_at_either_end_of_the_window(): void
    {
        $this->assertNotContains('code', $this->v2Add('SKU100'), 'six characters is the minimum and is inside it');
        $this->assertNotContains('code', $this->v2Add('SKU11111111111111111'), 'twenty characters is the maximum and is inside it');
    }

    /**
     * The old app's edit asked for DIGITS, where every other path takes letters too.
     *
     * `numeric` with `digits_between:6,20` meant a product the panel and seller API v3 both save as `SKU100` could not be edited
     * from the old app at all, and the refusal landed on a field the seller was not changing. The length window is the one it had.
     */
    public function test_v2_edit_no_longer_asks_a_products_code_to_be_digits(): void
    {
        $own = $this->insertCodedProduct(code: 'SKU100', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);

        $this->assertNotContains('code', $this->v2Update($own, 'SKU100'), 'a code the panel saved cannot be uneditable from the app that reads it');
    }

    public function test_v2_edit_keeps_the_length_window_it_had(): void
    {
        $own = $this->insertCodedProduct(code: 'SKU100', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);

        $this->assertContains('code', $this->v2Update($own, 'SKU10'));
        $this->assertContains('code', $this->v2Update($own, 'SKU111111111111111111'));
    }

    /**
     * What a seller reads when a code is too short is about its length.
     *
     * Three of the four seller paths named the wrong sentence or none: v3's add declared no `code.min` or `code.max` message at
     * all, so Laravel answered in its own English whatever the reader's language; v3's update and v2's update both declared
     * `code.min` as "The code must be positive!", a sentence about a number for a rule about a length, and both declared
     * `code.digits_between` for a rule v3 does not apply. The sentence they now name is the one the panel's two forms have always
     * named, already translated in all seven locales, so no new wording is invented here.
     */
    public function test_the_sentence_every_seller_path_gives_for_a_short_code_is_about_its_length(): void
    {
        $own = $this->insertCodedProduct(code: 'SKU100', country: 'SA', extra: ['added_by' => 'seller', 'user_id' => 5]);
        $length = translate('code_with_a_minimum_length_requirement_of_6_characters');

        $said = [
            "v2's add" => $this->refusalsAboutTheField($this->v2AddAnswer('SKU10'), 'code'),
            "v2's update" => $this->refusalsAboutTheField($this->v2UpdateAnswer($own, 'SKU10'), 'code'),
            "v3's add" => $this->refusalsAboutTheField($this->v3AddAnswer('SKU10'), 'code'),
            "v3's update" => $this->refusalsAboutTheField($this->v3UpdateAnswer($own, 'SKU10'), 'code'),
        ];

        foreach ($said as $path => $refusals) {
            $this->assertContains($length, $refusals, "{$path} does not say what is wrong with a five-character code: " . implode(' | ', $refusals));
            $this->assertNotContains(translate('The code must be positive!'), $refusals, "{$path} answers a length rule with a sentence about a number");
            $this->assertNotContains('The code must be at least 6 characters.', $refusals, "{$path} falls back to Laravel's own English, which no reader's language reaches");
        }
    }
}
