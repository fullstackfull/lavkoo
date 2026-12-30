<?php

namespace Tests\Feature\Web;

use App\Services\Seo\BeginningOfAText;
use App\Services\Storefront\StorefrontContext;
use App\Services\Theme\StorefrontBrand;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** The words of the page About us stand in the foot of every page and under the name of the shop in a search and on a shared link. */
class WhatTheShopSaysOfItselfTest extends TestCase
{
    use OpensRealWebsitePages;

    private const ABOUT = '<style>.a > b { color: red }</style><h2>من نحن</h2><p>متجر متخصص في <b>العناية بالبشرة</b> &amp; العطور، نختار لك كل ما هو أصلي ونضمنه.</p><p>نوصل طلبك إلى باب بيتك في كل المدن خلال يومين، ونرد على أسئلتك في كل يوم من أيام الأسبوع، وتعيد إلينا ما لم يعجبك.</p>';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    public function test_the_beginning_of_a_long_text_ends_where_a_word_ends(): void
    {
        $page = $this->homeOfAShopThatWrote(self::ABOUT);

        $said = $this->saidInTheFoot($page);
        $this->assertSame('من نحن متجر متخصص في العناية بالبشرة & العطور، نختار لك كل ما هو أصلي ونضمنه. نوصل طلبك إلى باب بيتك في كل المدن خلال يومين، ونرد على أسئلتك في كل يوم من أيام…', $said);
        $this->assertLessThanOrEqual(161, mb_strlen($said));
        $this->assertSame([$said, $said, $said], $this->descriptionsOf($page));
    }

    public function test_no_comma_or_dash_stands_before_the_three_dots(): void
    {
        $words = str_repeat('كلمات ', 25) . 'كلمة';

        foreach (['،', '؛', ',', ' -', '...'] as $mark) {
            $this->assertSame($words . '…', BeginningOfAText::inPlainWords($words . $mark . str_repeat(' بعدها', 10)), $mark);
        }
    }

    /** On an English page the three dots of an Arabic sentence would otherwise stand before its last line, and not behind its last word. */
    public function test_the_sentence_in_the_foot_reads_in_the_direction_of_its_own_words(): void
    {
        $this->assertStringContainsString('<p class="lk-foot__about" dir="auto">من نحن', $this->homeOfAShopThatWrote(self::ABOUT));
    }

    public function test_a_short_text_stands_as_it_was_written(): void
    {
        $page = $this->homeOfAShopThatWrote('<p>Perfumes&nbsp;and care,</p><p>chosen by hand &lt;since 1998&gt;.</p>');

        $this->assertSame('Perfumes and care, chosen by hand <since 1998>.', $this->saidInTheFoot($page));
    }

    #[DataProvider('pagesNobodyWrote')]
    public function test_a_shop_whose_owner_has_not_written_the_page_says_nothing_in_its_place(?string $aboutUs): void
    {
        $page = $this->homeOfAShopThatWrote($aboutUs);

        $this->assertNull($this->saidInTheFoot($page));
        $this->assertSame(['', '', ''], $this->descriptionsOf($page));
    }

    public static function pagesNobodyWrote(): array
    {
        return [
            'the sentence of the installer' => ['<p>this is about us page. hello and hi from about page description..</p>'],
            'the same without its markup' => ['This is about us page. Hello and hi from about page description'],
            'an empty page' => ['<p><br></p>'],
            'no words at all' => [null],
        ];
    }

    public function test_what_the_owner_wrote_beside_that_sentence_is_said(): void
    {
        $page = $this->homeOfAShopThatWrote('<p>this is about us page. hello and hi from about page description.. We mix our perfumes ourselves.</p>');

        $this->assertStringContainsString('We mix our perfumes ourselves.', (string) $this->saidInTheFoot($page));
    }

    public function test_the_name_of_the_shop_stands_once_in_the_tab_and_on_a_shared_link(): void
    {
        $page = $this->homeOfAShopThatWrote(null);

        $this->assertSame('Lavkoo', $this->nameOfTheTab($page));
        $this->assertSame(['Lavkoo', 'Lavkoo', 'Lavkoo'], $this->titlesOf($page));
    }

    public function test_the_words_the_owner_wrote_for_a_search_come_first(): void
    {
        DB::table('robots_meta_contents')->insert(['page_name' => 'default', 'meta_title' => 'Perfumes "made" by hand', 'meta_description' => 'From Riyadh to your door.']);
        $page = $this->homeOfAShopThatWrote(self::ABOUT);

        $this->assertSame('Perfumes "made" by hand', $this->nameOfTheTab($page));
        $this->assertSame(array_fill(0, 3, 'Perfumes "made" by hand'), $this->titlesOf($page));
        $this->assertSame(array_fill(0, 3, 'From Riyadh to your door.'), $this->descriptionsOf($page));
    }

    public function test_an_owner_who_wrote_only_a_picture_or_a_rule_keeps_the_name_and_the_words_of_the_shop(): void
    {
        DB::table('robots_meta_contents')->insert(['page_name' => 'default', 'meta_title' => null, 'meta_description' => null, 'no_archive' => 'noarchive']);
        $page = $this->homeOfAShopThatWrote('<p>Perfumes and care.</p>');

        $this->assertSame('Lavkoo', $this->nameOfTheTab($page));
        $this->assertSame(['Lavkoo', 'Lavkoo', 'Lavkoo'], $this->titlesOf($page));
        $this->assertSame(array_fill(0, 3, 'Perfumes and care.'), $this->descriptionsOf($page));
    }

    public function test_a_market_with_a_name_of_its_own_wears_it_once(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        $this->setBusinessSetting(type: StorefrontBrand::SETTING_PREFIX . 'KW', value: ['company_name' => 'Lavkoo Kuwait']);
        $this->bootTheWebsite();

        $inKuwait = new StorefrontContext(country: 'KW', currency: 'KWD', storefrontsEnabled: true);

        $this->assertSame('Lavkoo Kuwait', $inKuwait->serve(static fn (): string => app(StorefrontBrand::class)->dress(webConfig: ['meta_title' => 'Lavkoo'])['meta_title']));
    }

    public function test_a_page_carries_one_title_and_the_words_written_for_it_come_before_its_name(): void
    {
        DB::table('robots_meta_contents')->insert([
            ['page_name' => 'default', 'meta_title' => 'Perfumes made by hand'],
            ['page_name' => 'brands', 'meta_title' => 'The "houses" we sell'],
        ]);
        DB::table('categories')->insert(['id' => 90, 'name' => 'Night creams', 'slug' => 'night-creams', 'parent_id' => 0, 'position' => 0]);
        DB::table('seo_meta_info')->insert(['seoable_type' => 'App\\Models\\Category', 'seoable_id' => 90, 'title' => 'Creams for the night']);
        $this->bootTheWebsite();

        foreach (['/' => 'Perfumes made by hand', '/brands' => 'The "houses" we sell', '/category/night-creams' => 'Creams for the night', '/categories' => 'All Categories', '/contacts' => 'Contact us'] as $address => $title) {
            $page = (string) $this->get($address)->assertOk()->getContent();

            $this->assertSame($title, $this->nameOfTheTab($page), $address);
            $this->assertSame(1, preg_match_all('#<title>#', strstr($page, '</head>', true)), $address);
        }
    }

    private function homeOfAShopThatWrote(?string $aboutUs): string
    {
        DB::table('business_pages')->insert(['title' => 'About us', 'slug' => 'about-us', 'description' => $aboutUs, 'status' => 1, 'default_status' => 1]);
        $this->bootTheWebsite();

        return (string) $this->get('/')->assertOk()->getContent();
    }

    private function saidInTheFoot(string $page): ?string
    {
        preg_match('#<p class="lk-foot__about"[^>]*>(.*?)</p>#s', $page, $said);

        return isset($said[1]) ? html_entity_decode($said[1], ENT_QUOTES) : null;
    }

    /** The browser takes the first title it meets. */
    private function nameOfTheTab(string $page): ?string
    {
        preg_match('#<title>(.*?)</title>#s', $page, $said);

        return isset($said[1]) ? html_entity_decode($said[1], ENT_QUOTES) : null;
    }

    /** @return list<string> what a search, a shared link and X are told */
    private function titlesOf(string $page): array
    {
        return array_map(fn (string $kind): ?string => $this->saidInTheHead(page: $page, kind: $kind), ['title', 'og:title', 'twitter:title']);
    }

    /** @return list<string> */
    private function descriptionsOf(string $page): array
    {
        return array_map(fn (string $kind): ?string => $this->saidInTheHead(page: $page, kind: $kind), ['description', 'og:description', 'twitter:description']);
    }

    private function saidInTheHead(string $page, string $kind): ?string
    {
        preg_match('#<meta (?:name|property)="' . $kind . '" content="([^"]*)"#', $page, $said);

        return isset($said[1]) ? html_entity_decode($said[1], ENT_QUOTES) : null;
    }
}
