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
            'a post' => ['/blog/a-post', ['blog/image/blog.png', 'blog/meta/chosen.png']],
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
