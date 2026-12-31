<?php

namespace Tests\Feature\Storefront;

use App\Services\Search\ProductSearchIndexer;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\TestCase;

/** The keyboard reaches the page behind the header in one step, a screen reader finds its beginning, and the suggestions of the search are told to it. */
class APageCanBeReadWithoutSeeingItTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->openTheWholeShop();
        app(ProductSearchIndexer::class)->rebuild();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();

        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return ['the home' => ['/'], 'a department' => ['/category/category-1'], 'a page of the shop' => ['/business-page/about-us'], 'an article' => ['/blog/a-post']];
    }

    #[DataProvider('pages')]
    public function test_the_first_stop_leads_past_the_header_to_the_page(string $address): void
    {
        $page = $this->read((string) $this->get($address)->assertOk()->getContent());

        $first = $page->query('(//body//a[@href] | //body//button | //body//input[not(@type="hidden")])[1]')->item(0);
        $this->assertSame('#lk-page', $first?->getAttribute('href'));
        $this->assertCount(1, $page->query('//main'));
        $this->assertCount(1, $page->query('//main[@id="lk-page" and @tabindex="-1"]//h1'), 'the heading of the page stands in it, once');
        $this->assertCount(0, $page->query('//main//input[@role="combobox"] | //main//*[contains(concat(" ", @class, " "), " lk-top ")]'));
    }

    public function test_the_field_of_the_search_names_the_list_it_opens(): void
    {
        $page = $this->read((string) $this->get('/')->getContent());
        $field = $page->query('//input[@role="combobox"]')->item(0);

        $this->assertSame(['list', 'false'], [$field?->getAttribute('aria-autocomplete'), $field?->getAttribute('aria-expanded')]);
        $this->assertCount(1, $page->query('//*[@id="' . $field?->getAttribute('aria-controls') . '"]'));
        $this->assertCount(1, $page->query('//form[@role="search"]//*[@role="status" and @data-words!=""]'));
    }

    public function test_each_suggestion_is_a_choice_of_that_list(): void
    {
        $found = $this->read((string) $this->getJson('/searched-products?name=Lamp')->assertOk()->json('result'));

        $choices = $found->query('//ul[@role="listbox" and @aria-label!=""]/li[@role="option" and @aria-selected="false" and a[@href]]');
        $this->assertGreaterThan(1, $choices->length);
        $ids = array_map(static fn ($choice): string => $choice->getAttribute('id'), iterator_to_array($choices));
        $this->assertSame($ids, array_unique(array_filter($ids)));
    }

    private function read(string $html): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $html);

        return new DOMXPath($document);
    }
}
