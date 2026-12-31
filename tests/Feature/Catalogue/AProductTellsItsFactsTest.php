<?php

namespace Tests\Feature\Catalogue;

use App\Models\Product;
use App\Models\ProductFact;
use App\Models\ProductFactValue;
use App\Services\Catalog\ProductSheet;
use App\Services\Catalogue\ProductFactForm;
use App\Services\Catalogue\ProductFacts;
use App\Services\Catalogue\ProductFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** Ingredients, how to use, skin type: each in a field of its own, asked for by department, told on the page and in the app, and narrowed by. */
class AProductTellsItsFactsTest extends TestCase
{
    use BuildsProductCatalog;

    private ProductFacts $facts;

    private ProductFact $skin;

    private ProductFact $use;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->buildCatalogTables();
        $migration = require database_path('migrations/2027_05_07_100000_let_a_product_tell_its_facts.php');
        $migration->down();
        $migration->up();
        DB::table('business_settings')->updateOrInsert(['type' => 'pnc_language'], ['value' => json_encode(['en', 'sa'])]);
        $this->turn(on: true);
        $this->insertProduct(id: 1, name: 'A cream', subCategory: null);
        $this->insertProduct(id: 2, name: 'A serum', subCategory: null);
        $this->insertProduct(id: 3, name: 'A lamp', subCategory: null, extra: ['category_id' => self::OTHER_CATEGORY]);

        $this->facts = app(ProductFacts::class);
        $form = app(ProductFactForm::class);
        $this->skin = $form->save(written: ['names' => ['en' => 'Skin type', 'sa' => 'نوع البشرة'], 'kind' => ProductFact::CHOICES, 'category_ids' => [self::CATEGORY], 'may_narrow' => true, 'is_on' => true, 'choices' => [
            'new-1' => ['en' => 'Dry', 'sa' => 'جافة'], 'new-2' => ['en' => 'Oily', 'sa' => ''], 'new-3' => ['en' => '', 'sa' => ''],
        ]]);
        $this->use = $form->save(written: ['names' => ['en' => 'How to use', 'sa' => null], 'kind' => ProductFact::WORDS, 'is_on' => true, 'place' => 2]);
    }

    private function turn(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => ProductFacts::SETTING], ['value' => $on ? '1' : '0']);
        Cache::flush();
        app(ProductFacts::class)->forget();
    }

    private function choice(string $name): int
    {
        return $this->skin->choices()->get()->first(static fn ($choice): bool => $choice->names['en'] === $name)->id;
    }

    private function write(int $productId, array $facts, bool $isAsked = true): void
    {
        $this->facts->keepWhatWasPosted(request: Request::create('/', 'POST', ($isAsked ? [ProductFacts::ASKED => 1] : []) + [ProductFacts::FIELD => $facts]), productId: $productId);
    }

    /** @return list<array<string, mixed>> */
    private function told(int $productId): array
    {
        return $this->facts->of(product: Product::withoutGlobalScopes()->findOrFail($productId));
    }

    public function test_what_was_written_is_told_in_the_language_of_the_reader(): void
    {
        $this->write(productId: 1, facts: [$this->skin->id => ['choices' => [$this->choice('Dry')]], $this->use->id => ['words' => ['en' => ' Morning and evening ', 'sa' => 'صباحًا ومساءً']]]);

        session()->put('local', 'en');
        $this->assertSame([['Skin type', 'Dry', ''], ['How to use', '', 'Morning and evening']], array_map(static fn (array $fact): array => [$fact['name'], implode(',', array_column($fact['choices'], 'name')), $fact['text']], $this->told(productId: 1)));

        session()->put('local', 'sa');
        $this->assertSame([['نوع البشرة', 'جافة', ''], ['How to use', '', 'صباحًا ومساءً']], array_map(static fn (array $fact): array => [$fact['name'], implode(',', array_column($fact['choices'], 'name')), $fact['text']], $this->told(productId: 1)));
    }

    public function test_a_field_of_another_department_is_not_told(): void
    {
        $this->write(productId: 3, facts: [$this->skin->id => ['choices' => [$this->choice('Dry')]], $this->use->id => ['words' => ['en' => 'Plug it in']]]);

        $this->assertSame(['How to use'], array_column($this->told(productId: 3), 'name'));
    }

    public function test_a_form_that_does_not_know_of_the_facts_changes_none(): void
    {
        $this->write(productId: 1, facts: [$this->use->id => ['words' => ['en' => 'Every evening']]]);
        $this->write(productId: 1, facts: [], isAsked: false);
        $this->assertCount(1, $this->told(productId: 1));

        $this->write(productId: 1, facts: [$this->use->id => ['words' => ['en' => '', 'sa' => '']]]);
        $this->assertSame([], $this->told(productId: 1));
    }

    public function test_off_nothing_is_asked_told_or_narrowed_and_what_was_written_stays(): void
    {
        $this->write(productId: 1, facts: [$this->skin->id => ['choices' => [$this->choice('Dry')]]]);
        $this->turn(on: false);

        $this->assertSame([], $this->told(productId: 1));
        $this->assertSame([], $this->facts->columns());
        $this->write(productId: 1, facts: []);
        $this->assertSame(1, ProductFactValue::query()->count());
        $this->assertSame([1, 2, 3], $this->narrowed(choices: [$this->choice('Dry')]));
    }

    public function test_several_answers_of_one_field_widen_a_list_and_a_foreign_number_narrows_nothing(): void
    {
        $this->write(productId: 1, facts: [$this->skin->id => ['choices' => [$this->choice('Dry')]]]);
        $this->write(productId: 2, facts: [$this->skin->id => ['choices' => [$this->choice('Oily')]]]);

        $this->assertSame([1], $this->narrowed(choices: [$this->choice('Dry')]));
        $this->assertSame([1, 2], $this->narrowed(choices: [$this->choice('Dry'), $this->choice('Oily')]));
        $this->assertSame([1, 2, 3], $this->narrowed(choices: [999, 'x']));
        $this->assertSame(['Dry'], array_column($this->facts->choicesIn(products: Product::withoutGlobalScopes()->where('id', 1))[0]['choices'], 'name'));
        $this->assertSame([], $this->facts->choicesIn(products: Product::withoutGlobalScopes()->where('id', 3)));
    }

    /** @return list<int> */
    private function narrowed(array $choices): array
    {
        return ProductFilters::narrow(products: Product::withoutGlobalScopes(), request: Request::create('/', 'GET', ['fact_choices' => $choices]))->whereIn('products.id', [1, 2, 3])->orderBy('products.id')->pluck('products.id')->all();
    }

    public function test_a_sheet_brings_the_facts_in_columns_it_may_leave_out(): void
    {
        $this->assertSame(['fact: Skin type' => 'Dry|Oily', 'fact: How to use (en)' => '', 'fact: How to use (sa)' => ''], $this->facts->columns());

        $line = array_map(static fn (string $example): string => $example === '' ? '1' : $example, ProductSheet::COLUMNS);
        $row = $line + ['fact: Skin type' => 'oily | جافة', 'fact: How to use (sa)' => 'مساءً'];
        $this->assertSame([], ProductSheet::faults(rows: [$row], more: array_keys($this->facts->columns())));
        $this->assertSame([], ProductSheet::faults(rows: [$line], more: array_keys($this->facts->columns())));
        $this->assertCount(2, ProductSheet::faults(rows: [$row]));

        $this->facts->keepWhatASheetBrought(productIds: [2], rows: [$this->facts->readFromASheet(row: $row)]);
        $this->assertSame(['Dry', 'Oily'], array_column($this->told(productId: 2)[0]['choices'], 'name'));
        $this->assertSame('مساءً', $this->told(productId: 2)[1]['text']);
    }

    public function test_a_choice_that_is_emptied_leaves_the_products_too(): void
    {
        $this->write(productId: 1, facts: [$this->skin->id => ['choices' => [$this->choice('Dry'), $this->choice('Oily')]]]);
        app(ProductFactForm::class)->save(written: ['names' => ['en' => 'Skin'], 'is_on' => true, 'choices' => [$this->choice('Dry') => ['en' => ''], $this->choice('Oily') => ['en' => 'Greasy']]], fact: $this->skin);

        $this->assertSame([['Skin', 'Greasy']], array_map(static fn (array $fact): array => [$fact['name'], implode(',', array_column($fact['choices'], 'name'))], $this->told(productId: 1)));

        app(ProductFactForm::class)->remove(fact: $this->skin);
        $this->assertSame(0, ProductFactValue::query()->count());
    }
}
