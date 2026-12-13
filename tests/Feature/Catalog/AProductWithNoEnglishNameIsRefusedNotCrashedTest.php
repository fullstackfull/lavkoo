<?php

namespace Tests\Feature\Catalog;

use App\Http\Requests\ProductAddRequest;
use Illuminate\Support\Facades\Validator;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\TestCase;

/**
 * A product form answers a post with no English name with its own refusal, and never with a 500 (A1, A4).
 *
 * Both forms read the English name as `is_null($this['name'][array_search('EN', $this['lang'])])`, which carried two defects. Nothing in
 * `rules()` requires `lang`, and a post without it handed `array_search()` a null haystack -- a TypeError in PHP 8, so the seller got a 500
 * from the very check that exists to tell them the name is missing. And `is_null()` accepted a name that was sent and left blank, which
 * `'name' => 'required'` also accepts because the array is not empty, so a product could be saved with no name at all and shown as a blank
 * line on every screen that lists it.
 *
 * The question now lives in one place, `App\Http\Requests\Concerns\ChecksTheEnglishProductName`, asked by both forms, because the two
 * copies of this line were found by the duplicate net putting the two `after()` methods together -- the same measurement that found the
 * case-mismatched key and the doubled file-size refusal.
 */
class AProductWithNoEnglishNameIsRefusedNotCrashedTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use BuildsTaxModuleWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createTaxModuleTables();
    }

    public function test_a_post_that_carries_no_languages_is_answered_rather_than_crashing(): void
    {
        $this->assertSame([], $this->whatTheAddFormSaysAboutTheName(input: ['name' => ['Paracetamol']]),
            'a post with no `lang` is read at position 0, which is what `$array[false]` already did wherever the English column was'
            . ' absent; before this it was a TypeError and the seller got a 500');
    }

    public function test_a_post_that_carries_no_name_at_all_is_refused(): void
    {
        $this->assertContains(translate('name_field_is_required') . '!', $this->whatTheAddFormSaysAboutTheName(input: []));
    }

    public function test_an_english_name_that_was_sent_blank_is_refused(): void
    {
        $this->assertContains(
            translate('name_field_is_required') . '!',
            $this->whatTheAddFormSaysAboutTheName(input: ['lang' => ['EN'], 'name' => ['   ']]),
        );
    }

    public function test_an_english_name_that_is_there_is_accepted(): void
    {
        $this->assertSame([], $this->whatTheAddFormSaysAboutTheName(input: ['lang' => ['EN'], 'name' => ['Paracetamol']]));
    }

    public function test_the_english_name_is_read_from_its_own_position_and_not_the_first(): void
    {
        $this->assertSame([], $this->whatTheAddFormSaysAboutTheName(input: [
            'lang' => ['AR', 'EN'],
            'name' => ['', 'Paracetamol'],
        ]));
        $this->assertContains(
            translate('name_field_is_required') . '!',
            $this->whatTheAddFormSaysAboutTheName(input: ['lang' => ['AR', 'EN'], 'name' => ['Paracetamol', '']]),
        );
    }

    public function test_a_form_that_sends_no_english_column_is_read_as_it_was_before(): void
    {
        $this->assertSame([], $this->whatTheAddFormSaysAboutTheName(input: ['lang' => ['AR'], 'name' => ['دواء']]));
    }

    public function test_both_product_forms_ask_the_one_reader_and_neither_still_reads_the_name_itself(): void
    {
        foreach (['ProductAddRequest', 'ProductUpdateRequest'] as $form) {
            $source = file_get_contents(base_path("app/Http/Requests/{$form}.php"));

            $this->assertStringContainsString('refuseAProductWithNoEnglishName', $source, "{$form} no longer asks the one reader");
            $this->assertStringNotContainsString("array_search('EN'", $source, "{$form} reads the English name itself again");
        }
    }

    /**
     * @param array<string, mixed> $input
     * @return list<string> what the add form says about `name`, in the order it says it
     */
    private function whatTheAddFormSaysAboutTheName(array $input): array
    {
        $request = ProductAddRequest::create(uri: '/admin/products/add', method: 'POST', parameters: $input);

        $validator = Validator::make($request->all(), []);
        foreach ($request->after() as $check) {
            $check($validator);
        }

        return array_values($validator->errors()->get('name'));
    }
}
