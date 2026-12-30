<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use App\Traits\EmailTemplateTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/** What a shop, a visitor or a customer wrote is read by others: on a page, in a letter and in a sheet it stays words. */
final class WhatOthersWroteIsPrintedAsWordsTest extends TestCase
{
    use OpensTheWholeShop;
    use TeachesSqliteTheDateFunctionsOfMysql;

    private const WORDS = '<p class="ql-align-center">كريم</p><img src="https://lavkoo.test/a.png" onerror="written()"><script>written()</script></textarea>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        View::share('errors', new ViewErrorBag());
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['details' => self::WORDS, 'video_url' => 'javascript:written()//https://www.youtube.com/embed/abc']);
        DB::table('product_seos')->where('product_id', WholeShop::PRODUCT)->update(['description' => '"><script>written()</script>']);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_page_of_a_product_shows_its_words_and_runs_none_of_them(): void
    {
        $page = (string) $this->get('/product/' . DB::table('products')->where('id', WholeShop::PRODUCT)->value('slug'))->assertOk()->getContent();

        $this->assertStringContainsString('<p class="ql-align-center">كريم</p>', $page);
        $this->assertNothingRuns($page);
    }

    /** @return iterable<string, array{string}> */
    public static function pagesOfThePanel(): iterable
    {
        yield 'its page' => ['/admin/products/view/in-house/' . WholeShop::PRODUCT];
        yield 'its form' => ['/admin/products/update/' . WholeShop::PRODUCT];
        yield 'the gallery' => ['/admin/products/product-gallery'];
    }

    #[DataProvider('pagesOfThePanel')]
    public function test_the_panel_shows_them_and_runs_none_of_them(string $address): void
    {
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1, 'name' => 'Owner']), 'admin')->withoutMiddleware();
        $this->teachSqliteTheDateFunctionsOfMysql();

        $this->assertNothingRuns((string) $this->get($address)->assertOk()->getContent());
    }

    /** The pages of the auctions are in this repository and what saves an auction is not, so they are the place where its words are cleaned. */
    public function test_the_words_of_an_auction_are_shown_and_run_nothing(): void
    {
        $pages = resource_path('themes/default/auction/web-views/');
        $shown = View::file($pages . 'user-profile/partials/_product-details/_description-content.blade.php', ['auctionProduct' => ['details' => self::WORDS]])->render();

        $this->assertStringContainsString('<p class="ql-align-center">كريم</p>', $shown);
        $this->assertNothingRuns($shown);
        foreach (['product/_product-details', 'user-profile/partials/_product-details/_description-content', 'user-profile/_auction-update-product', 'user-profile/_auction-recreate-product'] as $page) {
            $this->assertDoesNotMatchRegularExpression('/\{!!\s*\$(auctionProduct\[.details.\]|descriptionValue)\s*!!\}/', (string) file_get_contents("$pages$page.blade.php"), $page);
        }
    }

    public function test_a_name_in_a_letter_is_a_name(): void
    {
        $letter = new class {
            use EmailTemplateTrait;

            public function body(string $name): string
            {
                return $this->textVariableFormat(value: '<p>Hello {userName}</p>', userName: $this->asWords($name));
            }
        };

        $this->assertSame('<p>Hello &lt;a href=&quot;https://prize.example&quot;&gt;Sara&lt;/a&gt;</p>', $letter->body('<a href="https://prize.example">Sara</a>'));
        $this->assertSame('<p>Hello سارة</p>', $letter->body('سارة'));
    }

    public function test_a_searched_word_is_no_formula_in_the_sheet(): void
    {
        $day = now()->toDateString();
        foreach (['=1+1', 'cream'] as $word) {
            $this->shop->row('analytics_daily', WholeShop::PLATFORM, ['day' => $day, 'date' => $day, 'dimension' => 'search_term', 'dimension_key' => $word, 'events' => 3]);
        }
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'status' => 1, 'name' => 'Owner']), 'admin')->withoutMiddleware();

        $sheet = $this->get('/admin/analytics/export/search_term?range=today')->assertOk()->streamedContent();

        $this->assertStringContainsString("'=1+1", $sheet);
        $this->assertStringContainsString("\ncream,", $sheet);
    }

    public function test_the_scripts_of_the_panels_write_names_as_text(): void
    {
        $marker = (string) file_get_contents(public_path('assets/backend/admin/js/advance-search/keyword-highlight.js'));

        $this->assertStringContainsString('mark.textContent = part', $marker);
        $this->assertStringNotContainsString('innerHTML = node.nodeValue', $marker);
        foreach (['new/back-end/js/custom_old.js', 'back-end/js/custom.js', 'front-end/js/custom.js'] as $script) {
            $this->assertDoesNotMatchRegularExpression('/\.html\(response(?:\?\.|\.)(?:title|body|product\.name)\)/', (string) file_get_contents(public_path("assets/{$script}")), $script);
        }
    }

    private function assertNothingRuns(string $page): void
    {
        foreach (['onerror="written()"', '<script>written()', 'src="javascript:', 'href="javascript:written'] as $running) {
            $this->assertStringNotContainsString($running, $page);
        }
    }
}
