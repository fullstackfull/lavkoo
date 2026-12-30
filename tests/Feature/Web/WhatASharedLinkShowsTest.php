<?php

namespace Tests\Feature\Web;

use App\Services\Theme\UploadedLogos;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A link that is sent to somebody opens as a card in the conversation: a picture, a name and a sentence, each about the page it leads to. */
class WhatASharedLinkShowsTest extends TestCase
{
    use OpensTheWholeShop;

    private const PRODUCT = '/product/lamp-' . WholeShop::PRODUCT;

    private const POST = '/blog/a-post';

    private const TOLD = '<h3>Brass &amp; linen</h3><p>Made by hand,</p><p>it lights a desk or a shelf and never grows hot, so a child can touch it while it burns through the night beside the bed where stories are read.</p>';

    private const HOW_IT_BEGINS = 'Brass & linen Made by hand, it lights a desk or a shelf and never grows hot, so a child can touch it while it burns through the night beside the bed where…';

    /** Stands in for public/, so that a test says itself whether the look of the shop has a picture for shared links. */
    private string $servedFolder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->servedFolder = storage_path('framework/testing/a-look-' . uniqid());
        $this->app->usePublicPath($this->servedFolder);
        Storage::fake('public');
        Storage::disk('public')->put('company/logo.png', 'a picture');
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        File::deleteDirectory($this->servedFolder);
        parent::tearDown();
    }

    /** @return array<string, array{string, list<string>}> a page, and its pictures up to the best one */
    public static function pagesWithPicturesOfTheirOwn(): array
    {
        return [
            'a product' => [self::PRODUCT, ['product/thumbnail/lamp.png', 'product/meta/chosen.png']],
            'a post' => [self::POST, ['blog/image/blog.png', 'blog/meta/chosen.png']],
            'the shop of a seller' => ['/vendor-shop/shop-' . WholeShop::SHOP_ID, ['shop/chosen.png']],
            'the shop of the house' => ['/vendor-shop/the-shop', ['shop/chosen.png']],
            'a page without a picture, where the owner chose one for all pages' => ['/contacts', ['robots-meta-content/chosen.png']],
        ];
    }

    /** @param list<string> $pictures */
    #[DataProvider('pagesWithPicturesOfTheirOwn')]
    public function test_a_card_shows_the_best_picture_that_is_really_there(string $page, array $pictures): void
    {
        DB::table('product_seos')->update(['image' => 'chosen.png']);
        DB::table('blog_seos')->updateOrInsert(['blog_id' => 1], ['image' => 'chosen.png']);
        DB::table('shops')->update(['image' => 'chosen.png', 'image_storage_type' => 'public']);
        DB::table('robots_meta_contents')->insert(['page_name' => 'default', 'meta_title' => 'Lamps', 'meta_image' => 'chosen.png']);
        Cache::flush();
        $this->bootForAWebRequestAt('http://localhost/');

        $this->assertPictureOf($page, 'storage/app/public/company/logo.png');

        foreach ($pictures as $picture) {
            Storage::disk('public')->put($picture, 'a picture');

            $this->assertPictureOf($page, 'storage/app/public/' . $picture);
        }
    }

    public function test_the_picture_the_look_has_for_shared_links_stands_in_until_the_owner_wears_a_logo_of_his_own(): void
    {
        File::ensureDirectoryExists($this->servedFolder . '/assets/lavkoo/brand');
        File::put($this->servedFolder . '/assets/lavkoo/brand/share-1200x630.png', 'a picture');

        $this->assertSame([dynamicAsset('public/assets/lavkoo/brand/share-1200x630.png')], $this->saidOf(self::PRODUCT, 'og:image'));

        DB::table('business_settings')->insert(['type' => UploadedLogos::SETTING, 'value' => '1']);
        $this->assertPictureOf(self::PRODUCT, 'storage/app/public/company/logo.png');
    }

    /** @return array<string, array{string}> */
    public static function pagesWithoutAPictureOfTheirOwn(): array
    {
        return self::lists() + ['the home page' => ['/'], 'the way to the shop' => ['/contacts'], 'where an order is' => ['/track-order'], 'the basket' => ['/shop-cart']];
    }

    #[DataProvider('pagesWithoutAPictureOfTheirOwn')]
    public function test_a_page_without_a_picture_shows_the_one_the_shop_wears_where_the_owner_chose_none(string $page): void
    {
        $this->assertSame(0, DB::table('robots_meta_contents')->where('page_name', 'default')->count());
        $this->assertPictureOf($page, 'storage/app/public/company/logo.png');

        File::ensureDirectoryExists($this->servedFolder . '/assets/lavkoo/brand');
        File::put($this->servedFolder . '/assets/lavkoo/brand/share-1200x630.png', 'a picture');
        $drawn = dynamicAsset('public/assets/lavkoo/brand/share-1200x630.png');
        $this->assertSame([$drawn, $drawn], $this->saidOf($page, 'og:image', 'twitter:image'));

        DB::table('business_settings')->insert(['type' => UploadedLogos::SETTING, 'value' => '1']);
        $this->assertPictureOf($page, 'storage/app/public/company/logo.png');

        Storage::disk('public')->delete('company/logo.png');
        $this->bootForAWebRequestAt('http://localhost/');
        $this->assertSame([$drawn, $drawn], $this->saidOf($page, 'og:image', 'twitter:image'), 'and where the owner uploaded no logo');
    }

    /** @return array<string, array{string, array{string, int, string, string, ?string}, array{string, array<string, int|string|null>}|null}> a page, where its words stand and what stands there when it has no text, and its row for the search engines */
    public static function pagesNobodyWroteWordsFor(): array
    {
        $product = ['products', WholeShop::PRODUCT, 'name', 'details', null];
        $post = ['blogs', 1, 'title', 'description', ''];

        return [
            'a product that was brought in by a file' => [self::PRODUCT, $product, null],
            'a product whose row holds no words' => [self::PRODUCT, $product, ['product_seos', ['product_id' => WholeShop::PRODUCT, 'title' => null, 'description' => '']]],
            'a post without a row' => [self::POST, $post, null],
            'a post whose row holds no words' => [self::POST, $post, ['blog_seos', ['blog_id' => 1, 'title' => '', 'description' => null]]],
        ];
    }

    /**
     * @param array{string, int, string, string, ?string} $words
     * @param array{string, array<string, int|string|null>}|null $row
     */
    #[DataProvider('pagesNobodyWroteWordsFor')]
    public function test_a_page_nobody_wrote_words_for_speaks_of_what_it_shows(string $page, array $words, ?array $row): void
    {
        [$table, $id, $name, $told, $noText] = $words;
        DB::table('product_seos')->delete();
        DB::table('blog_seos')->delete();
        $row === null || DB::table($row[0])->insert($row[1]);
        DB::table($table)->where('id', $id)->update([$name => 'Desk "lamp"', $told => self::TOLD]);

        $this->assertSame(array_fill(0, 3, 'Desk "lamp"'), $this->saidOf($page, 'title', 'og:title', 'twitter:title'));
        $this->assertSame(array_fill(0, 3, self::HOW_IT_BEGINS), $this->saidOf($page, 'description', 'og:description', 'twitter:description'));
        $this->assertSame(1, substr_count((string) $this->get($page)->getContent(), 'property="og:title"'), 'the shop speaks of itself on the same page');

        DB::table($table)->where('id', $id)->update([$told => $noText]);
        $this->assertSame(['Desk "lamp"'], $this->saidOf($page, 'description'));
    }

    public function test_the_words_somebody_wrote_for_the_search_come_first(): void
    {
        DB::table('product_seos')->where('product_id', WholeShop::PRODUCT)->update(['title' => 'A lamp for <reading>', 'description' => 'Brass, made by hand.']);

        $this->assertSame(['A lamp for <reading>', 'Brass, made by hand.'], $this->saidOf(self::PRODUCT, 'og:title', 'og:description'));
    }

    /** @return array<string, array{string, array{string, int, string}, array{string, string}, array<string, string>}> a page, where its name stands, where the title for the search stands, and the table and the kind its names in other languages are kept under */
    public static function pagesWithATitleForTheSearch(): array
    {
        return [
            'a product' => [self::PRODUCT, ['products', WholeShop::PRODUCT, 'name'], ['product_seos', 'product_id'], ['translations', 'translationable', 'App\Models\Product']],
            'a post' => [self::POST, ['blogs', 1, 'title'], ['blog_seos', 'blog_id'], ['blog_translations', 'translation', 'Modules\Blog\app\Models\Blog']],
        ];
    }

    /**
     * @param array{string, int, string} $named
     * @param array{string, string} $kept
     */
    #[DataProvider('pagesWithATitleForTheSearch')]
    public function test_the_tab_carries_the_title_written_for_the_search(string $page, array $named, array $kept): void
    {
        DB::table($kept[0])->updateOrInsert([$kept[1] => $named[1]], ['title' => 'Written for "the search"']);

        $this->assertSame('Written for "the search"', $this->nameOfTheTab($page));
        $this->assertSame(1, substr_count((string) strstr((string) $this->get($page)->getContent(), '</head>', true), '<title>'));
    }

    /**
     * The form of a product puts the name into the field of that title while it is typed.
     *
     * @param array{string, int, string} $named
     * @param array{string, string} $kept
     * @param array{string, string, string} $translated
     */
    #[DataProvider('pagesWithATitleForTheSearch')]
    public function test_a_title_that_is_only_a_copy_of_the_name_is_told_in_the_language_of_the_reader(string $page, array $named, array $kept, array $translated): void
    {
        [$table, $id, $name] = $named;
        [$names, $of, $kind] = $translated;
        DB::table($table)->where('id', $id)->update([$name => 'Desk lamp']);
        DB::table($names)->insert([$of . '_type' => $kind, $of . '_id' => $id, 'locale' => 'sa', 'key' => $name, 'value' => 'مصباح مكتب']);

        foreach (['Desk lamp', 'مصباح مكتب'] as $copied) {
            DB::table($kept[0])->updateOrInsert([$kept[1] => $id], ['title' => $copied]);

            foreach (['en' => 'Desk lamp', 'sa' => 'مصباح مكتب'] as $language => $told) {
                $this->withSession(['local' => $language]);

                $this->assertSame($told, $this->nameOfTheTab($page), $copied . ' in ' . $language);
                $this->assertSame([$told, $told], $this->saidOf($page, 'og:title', 'twitter:title'), $copied . ' in ' . $language);
            }
        }
    }

    /** @return array<string, array{string}> */
    public static function lists(): array
    {
        return [
            'a department' => ['/category/category-1'],
            'a brand' => ['/brand/brand-1'],
            'every product' => ['/products'],
            'the departments' => ['/categories'],
            'the brands' => ['/brands'],
            'an offer that ends soon' => ['/flash-deals/1'],
            'the shops' => ['/vendors'],
        ];
    }

    #[DataProvider('lists')]
    public function test_the_link_of_a_list_names_the_list_in_the_language_of_the_reader(string $page): void
    {
        DB::table('flash_deals')->update(['title' => 'عروض "الخريف"']);

        $this->withSession(['local' => 'sa', 'direction' => 'rtl']);
        $name = $this->nameOfTheTab($page);

        $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $name);
        $this->assertSame([$name, $name], $this->saidOf($page, 'og:title', 'twitter:title'));
    }

    /** @return array<string, array{string, string, array<string, int|string>, string}> a list, where the panel keeps what is written for it, and the folder of its picture */
    public static function listsWithWordsOfTheirOwn(): array
    {
        return [
            'a department' => ['/category/category-1', 'seo_meta_info', ['seoable_type' => 'App\Models\Category', 'seoable_id' => 1, 'title' => 'Creams & oils', 'description' => 'For every skin.', 'image' => 'chosen.png'], 'seo-meta-info'],
            'the brands' => ['/brands', 'robots_meta_contents', ['page_name' => 'brands', 'meta_title' => 'Creams & oils', 'meta_description' => 'For every skin.', 'meta_image' => 'chosen.png'], 'robots-meta-content'],
        ];
    }

    /** @param array<string, int|string> $row */
    #[DataProvider('listsWithWordsOfTheirOwn')]
    public function test_the_link_of_a_list_shows_what_the_owner_wrote_and_chose_for_it(string $page, string $table, array $row, string $folder): void
    {
        DB::table($table)->insert($row);
        Storage::disk('public')->put($folder . '/chosen.png', 'a picture');

        $this->assertSame(array_fill(0, 2, 'Creams & oils'), $this->saidOf($page, 'og:title', 'twitter:title'));
        $this->assertSame(array_fill(0, 2, 'For every skin.'), $this->saidOf($page, 'og:description', 'twitter:description'));
        $this->assertPictureOf($page, 'storage/app/public/' . $folder . '/chosen.png');
    }

    private function nameOfTheTab(string $page): string
    {
        preg_match('#<title>(.*?)</title>#s', (string) $this->get($page)->assertOk()->getContent(), $said);

        return html_entity_decode($said[1] ?? '', ENT_QUOTES);
    }

    private function assertPictureOf(string $page, string $picture): void
    {
        $this->assertSame(array_fill(0, 2, dynamicStorage($picture)), $this->saidOf($page, 'og:image', 'twitter:image'), $page);
    }

    /** @return list<string|null> the first of each kind, which is the one a card is drawn from */
    private function saidOf(string $page, string ...$kinds): array
    {
        Cache::flush();
        $head = (string) strstr($this->get($page)->assertOk()->getContent(), '</head>', true);

        return array_map(static function (string $kind) use ($head): ?string {
            preg_match('/<meta (?:name|property)="' . $kind . '" content="([^"]*)"/', $head, $said);

            return isset($said[1]) ? html_entity_decode($said[1], ENT_QUOTES) : null;
        }, $kinds);
    }
}
