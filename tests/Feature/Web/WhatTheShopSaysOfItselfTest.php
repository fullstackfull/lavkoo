<?php

namespace Tests\Feature\Web;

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

    /** @return list<string> what a search, a shared link and X are told */
    private function descriptionsOf(string $page): array
    {
        return array_map(static function (string $kind) use ($page): ?string {
            preg_match('#<meta (?:name|property)="' . $kind . '" content="([^"]*)"#', $page, $said);

            return isset($said[1]) ? html_entity_decode($said[1], ENT_QUOTES) : null;
        }, ['description', 'og:description', 'twitter:description']);
    }
}
