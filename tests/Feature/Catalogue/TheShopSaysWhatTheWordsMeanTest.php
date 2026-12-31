<?php

namespace Tests\Feature\Catalogue;

use App\Services\Analytics\AnalyticsPermissionService;
use App\Services\Search\EqualWords;
use App\Services\Search\NearWords;
use App\Services\Search\ProductSearchIndexer;
use App\Services\Search\ProductSearchService;
use App\Services\Search\WordsOfTheSearch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** The page of the searches takes what a word that found nothing means, and from then on it finds. */
class TheShopSaysWhatTheWordsMeanTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Cache::flush();
        $this->buildCatalogTables();
        (require database_path('migrations/2027_05_05_100000_let_a_search_ask_for_more_than_the_name.php'))->up();
        $this->insertProduct(id: 1, name: 'Serum', subCategory: null);
        app(ProductSearchIndexer::class)->rebuild();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function send(array $words, bool $isAllowed = true): TestResponse
    {
        $this->mock(AnalyticsPermissionService::class)->shouldReceive('can')->with(AnalyticsPermissionService::SETTINGS)->andReturn($isAllowed);

        return $this->withoutMiddleware()->post(route('admin.analytics.search-words'), $words);
    }

    private function written(string $setting): ?string
    {
        return DB::table('business_settings')->where('type', $setting)->value('value');
    }

    public function test_a_word_that_found_nothing_finds_once_the_shop_says_what_it_means(): void
    {
        $this->assertSame([], app(ProductSearchService::class)->found('elixir'));

        $this->send(['equal_words' => "tonic = toner\r\n\r\ntonic = toner", 'same' => [['word' => 'eli=xir', 'as' => null], ['word' => 'elixir', 'as' => 'serum']], 'forgives_a_letter' => '1'])
            ->assertRedirect(route('admin.analytics.section', ['section' => 'search']));

        $this->assertSame("tonic = toner\nelixir = serum", $this->written(EqualWords::SETTING));
        $this->app->forgetInstance(EqualWords::class);
        $this->assertSame([1], app(ProductSearchService::class)->found('elixir'));
    }

    public function test_the_shop_can_ask_for_the_exact_word_and_for_the_near_one_again(): void
    {
        $this->assertSame([1], app(ProductSearchService::class)->found('serrum'));
        $this->send(['equal_words' => '', 'forgives_a_letter' => '0']);
        $this->assertSame([], app(ProductSearchService::class)->found('serrum'));
        $this->send(['equal_words' => '', 'forgives_a_letter' => '1']);
        $this->assertSame([1], app(ProductSearchService::class)->found('serrum'));
    }

    public function test_who_may_not_change_the_settings_changes_nothing(): void
    {
        $this->send(words: ['equal_words' => 'elixir = serum'], isAllowed: false)->assertForbidden();
        $this->assertNull($this->written(EqualWords::SETTING));
    }

    public function test_the_page_asks_only_about_the_words_that_still_find_nothing(): void
    {
        $words = app(WordsOfTheSearch::class)->toShow(unanswered: ['<b>elixir</b>', 'serum', 'balm']);
        $this->assertSame(['equal_words' => '', 'forgives_a_letter' => true, 'unanswered' => ['<b>elixir</b>', 'balm']], $words);

        $none = ['state' => 'no_traffic', 'rows' => []];
        $draw = fn (?array $words): string => view('admin-views.analytics.sections.search', ['data' => ['terms' => $none, 'no_results' => $none, 'words' => $words]])->withErrors([])->render();
        $page = $draw($words);
        $this->assertStringContainsString('name="same[1][word]" value="balm"', $page);
        $this->assertStringContainsString('value="&lt;b&gt;elixir&lt;/b&gt;"', $page);
        $this->assertStringNotContainsString('<b>elixir', $page);
        $this->assertStringNotContainsString('name="equal_words"', $draw(null), 'who may only read is not asked');
    }
}
