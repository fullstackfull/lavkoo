<?php

namespace Tests\Feature\Storefront;

use App\Services\Seo\StorefrontSeo;
use App\Services\Theme\LocalisedSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Blog\app\Models\Blog;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\ReadsTheHeadOfAPage;
use Tests\TestCase;

/** The head of a page as a search engine and a shared link read it: one title, one sentence of its own, one address, and the same page in the other languages. */
class EveryPageSaysOnceWhatItIsTest extends TestCase
{
    use OpensTheWholeShop;
    use ReadsTheHeadOfAPage;

    private const HOST = 'http://localhost';

    private const ONCE = ['title', 'description', 'og:title', 'og:description', 'og:url', 'og:image', 'og:type', 'twitter:title', 'twitter:description', 'twitter:url', 'twitter:image', 'twitter:card'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->openTheWholeShop();
        DB::table('business_pages')->insert(['id' => 2, 'title' => 'How we ship', 'slug' => 'how-we-ship', 'description' => '<h2>By hand</h2><p>We carry every lamp to its door.</p>', 'status' => 1, 'default_status' => 0]);
        $this->theShopShows([['en', 'ltr'], ['sa', 'rtl']]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();

        parent::tearDown();
    }

    /** @param list<array{0: string, 1: string}> $languages code and direction, the first one is the shop's own */
    private function theShopShows(array $languages): void
    {
        $listed = array_map(static fn (array $language, int $place): array => ['id' => $place + 1, 'name' => $language[0], 'code' => $language[0], 'direction' => $language[1], 'status' => 1, 'default' => $place === 0], $languages, array_keys($languages));
        DB::table('business_settings')->where('type', 'language')->update(['value' => json_encode($listed)]);
        $this->openAgain();
    }

    private function openAgain(): void
    {
        Cache::flush();
        LocalisedSettings::forget();
        $this->flushSession();
        $this->bootForAWebRequestAt(self::HOST . '/');
    }

    /** @return array<string, array{0: string}> */
    public static function pagesOfTheShop(): array
    {
        return [
            'the home' => ['/'], 'every product' => ['/products'], 'a department' => ['/category/category-1'], 'a brand' => ['/brand/brand-1'], 'the departments' => ['/categories'],
            'the brands' => ['/brands'], 'the shops' => ['/vendors'], 'a shop' => ['/vendor-shop/the-shop'], 'a page of the shop' => ['/business-page/how-we-ship'],
            'the way to the shop' => ['/contacts'],
        ];
    }

    #[DataProvider('pagesOfTheShop')]
    public function test_a_page_of_the_shop_says_each_thing_once_and_names_itself_in_every_language(string $page): void
    {
        $html = $this->get($page)->assertOk();
        foreach (self::ONCE as $word) {
            $this->assertCount(1, $this->saidInTheHead($html, $word), $word);
        }

        $bare = self::HOST . $page;
        $this->assertSame(['en' => $bare, 'x-default' => $bare, 'ar' => $bare . '?language=sa'], $this->alternatesOf($html));
        $this->assertSame(1, preg_match_all('/<h1[\s>]/', (string) $html->getContent()), 'one main heading');

        $this->assertSame([$bare . '?language=sa'], $this->canonicalsOf($this->get($page . '?language=sa')));
        $this->assertSame([rtrim($bare, '/')], array_map(static fn (string $address): string => rtrim($address, '/'), $this->canonicalsOf($this->get($page . '?language=en'))), 'the first language is read at the bare address');
    }

    public function test_a_post_sends_a_reader_of_any_other_language_to_its_bare_address(): void
    {
        $bare = self::HOST . '/blog/a-post';

        DB::table('blog_translations')->insert([
            'translation_type' => Blog::class, 'translation_id' => DB::table('blogs')->where('slug', 'a-post')->value('id'), 'locale' => 'sa', 'key' => 'title', 'value' => 'مقال', 'is_draft' => 0,
        ]);

        $this->assertSame($bare, $this->alternatesOf($this->get('/blog/a-post')->assertOk())['x-default'] ?? null);
    }

    public function test_no_two_pages_share_a_title_or_a_sentence(): void
    {
        $said = [];
        foreach (self::pagesOfTheShop() as [$page]) {
            $html = $this->get($page);
            $said['title'][] = $this->saidInTheHead($html, 'og:title')[0];
            $said['description'][] = $this->saidInTheHead($html, 'description')[0];
        }

        $this->assertSame($said['title'], array_values(array_unique($said['title'])));
        $this->assertSame($said['description'], array_values(array_unique($said['description'])));
    }

    public function test_a_department_and_a_page_begin_with_their_own_words(): void
    {
        $this->assertSame(['Category 1 — Category 2'], $this->saidInTheHead($this->get('/category/category-1'), 'description'));
        $this->assertSame(['By hand We carry every lamp to its door.'], $this->saidInTheHead($this->get('/business-page/how-we-ship'), 'description'));
    }

    public function test_the_second_page_of_a_list_is_a_page_of_its_own_and_a_sorted_one_is_not(): void
    {
        foreach (['/products?page=2' => '/products?page=2', '/products?sort_by=low-high&max_price=90' => '/products', '/vendors?order_by=asc&page=2' => '/vendors?page=2'] as $asked => $own) {
            $this->assertSame([self::HOST . $own], $this->canonicalsOf($this->get($asked)), $asked);
        }
        $this->assertSame(self::HOST . '/products?language=sa&page=2', $this->alternatesOf($this->get('/products?page=2'))['ar']);
    }

    /** @return array<string, array{0: string}> */
    public static function pagesOfOneVisitor(): array
    {
        return ['a search' => ['/products?name=lamp&data_from=search'], 'a search of the brands' => ['/brands?search=care'], 'the basket' => ['/shop-cart'], 'signing in' => ['/customer/auth/login'], 'where an order is' => ['/track-order']];
    }

    #[DataProvider('pagesOfOneVisitor')]
    public function test_a_page_of_one_visitor_is_walked_through_and_not_shown(string $page): void
    {
        $html = $this->get($page)->assertOk();

        $this->assertSame(['noindex, follow'], $this->saidInTheHead($html, 'robots'));
        $this->assertSame([], $this->alternatesOf($html));
        $this->assertNotContains('noindex, follow', $this->saidInTheHead($this->get('/products'), 'robots'));
    }

    public function test_the_address_typed_for_the_home_is_not_the_address_of_every_page(): void
    {
        DB::table('robots_meta_contents')->insert(['page_name' => 'default', 'canonicals_url' => self::HOST . '/start']);
        $this->openAgain();

        $this->assertSame([self::HOST . '/start'], $this->canonicalsOf($this->get('/')));
        $this->assertSame([], $this->canonicalsOf($this->get('/contacts')));
    }

    public function test_the_window_of_the_languages_leads_to_this_page_in_each(): void
    {
        $html = $this->get('/products?sort_by=low-high');
        preg_match_all('/<a\s+href="([^"]*)"[^>]*data-language-code="(\w+)"/', (string) $html->getContent(), $links);

        $this->assertSame(['en' => self::HOST . '/products?language=en&sort_by=low-high', 'sa' => self::HOST . '/products?language=sa&sort_by=low-high'], array_combine($links[2], array_map(html_entity_decode(...), $links[1])));
    }

    public function test_a_shop_of_one_language_names_no_other(): void
    {
        $this->theShopShows([['en', 'ltr']]);

        $this->assertSame([], $this->alternatesOf($this->get('/contacts')));
        $this->assertSame([], app(StorefrontSeo::class)->alternatesOfAPageOfTheShop(url: self::HOST . '/contacts', request: request()));
    }
}
