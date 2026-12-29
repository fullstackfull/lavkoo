<?php

namespace Tests\Feature\Web;

use App\Models\Admin;
use App\Services\Seo\PlatformSitemap;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\SitemapGenerator;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** A page is kept out of the search engines by somebody who said so, and by nothing else. */
class WhatSearchEnginesMayShowTest extends TestCase
{
    use OpensTheWholeShop;

    private const HIDDEN = ['meta_index' => 'noindex', 'meta_no_follow' => 'nofollow', 'meta_no_image_index' => '1', 'meta_no_archive' => '1', 'meta_no_snippet' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{array<string, ?string>, bool}> what a version of the seller app sends of the choice, and whether it hides the product */
    public static function whatTheSellerAppSends(): array
    {
        $noRule = ['meta_no_image_index' => '0', 'meta_no_archive' => '0', 'meta_no_snippet' => '0'];

        return [
            'a new product of the older app' => [['meta_index' => '1', 'meta_no_follow' => ''] + $noRule, false],
            'a product the older app opened and saved again' => [['meta_index' => '', 'meta_no_follow' => ''] + $noRule, false],
            'shown, in either app' => [['meta_index' => 'index', 'meta_no_follow' => 'follow'] + $noRule, false],
            'hidden, in either app' => [self::HIDDEN, true],
            'hidden on the advice of the assistant' => [['meta_index' => '0', 'meta_no_follow' => 'nofollow'] + $noRule, true],
            'an app that does not ask' => [[], false],
        ];
    }

    /** @param array<string, ?string> $sent */
    #[DataProvider('whatTheSellerAppSends')]
    public function test_a_product_of_the_seller_app_is_hidden_only_when_the_seller_said_so(array $sent, bool $isHidden): void
    {
        DB::table('product_seos')->where('product_id', WholeShop::PRODUCT)->delete();

        $this->saveInTheSellerApp(WholeShop::PRODUCT, $sent);
        $this->withToken(WholeShop::SHOP_TOKEN)->postJson('/api/v3/seller/products/add', $sent + ['images' => json_encode(['lamp.png']), 'thumbnail' => 'lamp.png'] + $this->aProduct(code: 'CODE99'))->assertOk();

        foreach ([WholeShop::PRODUCT, (int) DB::table('products')->where('code', 'CODE99')->value('id')] as $product) {
            $this->assertSame($isHidden ? 'noindex' : '', DB::table('product_seos')->where('product_id', $product)->sole()->index);
            $this->assertSame($isHidden, $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/products/edit/' . $product)->assertOk()->json('seo_info.index') === 'noindex');
        }
    }

    public function test_a_save_that_does_not_ask_leaves_the_choice_as_it_is(): void
    {
        $this->saveInTheSellerApp(WholeShop::PRODUCT, self::HIDDEN);
        $this->saveInTheSellerApp(WholeShop::PRODUCT, []);

        $kept = DB::table('product_seos')->where('product_id', WholeShop::PRODUCT)->sole();
        $this->assertSame(['noindex', 'nofollow', 'noimageindex', 'noarchive', '1'], [$kept->index, $kept->no_follow, $kept->no_image_index, $kept->no_archive, $kept->no_snippet]);
    }

    /** The forms of these pages do not ask whether a search engine may show them. */
    public function test_a_brand_a_smaller_department_and_an_offer_are_shown(): void
    {
        $this->asTheOwner();
        $named = static fn (string $name): array => ['name' => [$name], 'lang' => ['en'], 'priority' => 1];
        $picture = UploadedFile::fake()->image('picture.png');
        $this->post('/admin/brand/add-new', ['status' => 1, 'image' => $picture] + $named('Rose'))->assertSessionHasNoErrors();
        $this->post('/admin/brand/update/' . DB::table('brands')->where('name', 'Rose')->value('id'), $named('Rose'))->assertSessionHasNoErrors();
        $this->post('/admin/sub-category/store', ['parent_id' => 1, 'position' => 1] + $named('Creams'))->assertSessionHasNoErrors();
        $this->post('/admin/sub-sub-category/store', ['parent_id' => 2, 'position' => 2] + $named('Night'))->assertSessionHasNoErrors();
        $this->post('/admin/deal/flash', ['title' => ['Autumn'], 'lang' => ['en'], 'deal_type' => 'flash_deal', 'start_date' => now()->subDay(), 'end_date' => now()->addWeek(), 'image' => $picture])->assertSessionHasNoErrors();
        DB::table('flash_deals')->update(['status' => DB::raw("title = 'Autumn'")]);

        $this->withMiddleware();
        foreach (['/brand/rose', '/category/creams', '/category/night', '/flash-deals/' . DB::table('flash_deals')->where('title', 'Autumn')->value('id')] as $page) {
            $this->assertSame(['index, follow'], $this->robotsOf($page), $page);
        }
    }

    /** @return array<string, array{array<string, string>, string, bool}> a row as it is kept, what its page says to a search engine, and whether the map names the page */
    public static function rowsAsTheyAreKept(): array
    {
        $open = ['no_follow' => '', 'no_image_index' => '', 'no_archive' => '', 'no_snippet' => '0'];
        $set = ['no_follow' => 'nofollow', 'no_image_index' => 'noimageindex', 'no_archive' => 'noarchive', 'no_snippet' => '1'];

        return [
            'the word the older app left on every product' => [['index' => 'noindex'] + $open, 'index, follow', true],
            'hidden by somebody' => [['index' => 'noindex'] + $set, 'noindex, nofollow, noimageindex, noarchive, nosnippet', false],
            'shown, with rules of its own' => [['index' => '', 'max_snippet' => '1', 'max_snippet_value' => '50', 'max_image_preview' => '1', 'max_image_preview_value' => 'medium'] + $open, 'index, follow, max-snippet:50, max-image-preview:standard', true],
            'a rule without its number' => [['index' => '', 'max_video_preview' => '1', 'max_video_preview_value' => '0'] + $open, 'index, follow', true],
        ];
    }

    /** @param array<string, string> $row */
    #[DataProvider('rowsAsTheyAreKept')]
    public function test_a_product_is_hidden_where_somebody_asked_for_it_and_the_map_agrees(array $row, string $said, bool $isInTheMap): void
    {
        DB::table('product_seos')->where('product_id', WholeShop::PRODUCT)->update($row + ['max_snippet' => '0', 'max_video_preview' => '0', 'max_image_preview' => '0']);

        $this->assertSame([$said], $this->robotsOf('/product/lamp-' . WholeShop::PRODUCT));
        $this->assertSame($isInTheMap, str_contains($this->mapOfTheShop(), '/product/lamp-' . WholeShop::PRODUCT . '<'));
        $this->assertStringContainsString('/product/lamp-' . WholeShop::OTHER_PRODUCT . '<', $this->mapOfTheShop());
    }

    public function test_a_product_hidden_with_every_further_rule_left_open_stays_hidden(): void
    {
        $this->saveInTheSellerApp(WholeShop::PRODUCT, ['meta_index' => 'noindex', 'meta_no_follow' => '0', 'meta_no_image_index' => '0', 'meta_no_archive' => '0', 'meta_no_snippet' => '0']);

        $this->assertSame(['noindex, follow'], $this->robotsOf('/product/lamp-' . WholeShop::PRODUCT));
        $this->assertStringNotContainsString('/product/lamp-' . WholeShop::PRODUCT . '<', $this->mapOfTheShop());
    }

    public function test_a_brand_kept_with_the_word_nobody_asked_for_is_shown_again(): void
    {
        DB::table('seo_meta_info')->insert(['seoable_type' => 'App\Models\Brand', 'seoable_id' => 1, 'index' => 'noindex', 'no_follow' => '', 'no_image_index' => '', 'no_archive' => '', 'no_snippet' => '0']);

        $this->assertSame(['index, follow'], $this->robotsOf('/brand/brand-1'));
    }

    /** The form of a post always asked, so the word is a choice there. */
    public function test_a_post_that_was_hidden_says_so_and_stands_in_no_map(): void
    {
        $this->assertStringContainsString('/blog/a-post<', $this->mapOfTheShop());

        DB::table('blog_seos')->updateOrInsert(['blog_id' => 1], ['index' => 'noindex', 'no_follow' => '', 'no_image_index' => '', 'no_archive' => '', 'no_snippet' => '0', 'max_snippet' => '0', 'max_video_preview' => '0', 'max_image_preview' => '0']);

        $this->assertSame(['noindex, follow'], $this->robotsOf(route('frontend.blog.details', ['slug' => 'a-post'])));
        $this->assertStringNotContainsString('/blog/a-post<', $this->mapOfTheShop());
    }

    /** The map the panel writes, without the walk through the pages of the shop. */
    private function mapOfTheShop(): string
    {
        Artisan::shouldReceive('call')->with('file:permission');
        $this->app->bind(SitemapGenerator::class, fn () => new class extends SitemapGenerator {
            public function __construct()
            {
            }

            public function setUrl(string $urlToBeCrawled): static
            {
                return $this;
            }

            public function getSitemap(): Sitemap
            {
                return new Sitemap();
            }
        });
        $file = storage_path('app/public/sitemap/' . app(PlatformSitemap::class)->write(isPublished: false));
        $map = (string) file_get_contents($file);
        unlink($file);

        return $map;
    }

    /** @param array<string, ?string> $sent */
    private function saveInTheSellerApp(int $product, array $sent): void
    {
        $this->withToken(WholeShop::SHOP_TOKEN)->putJson('/api/v3/seller/products/update/' . $product, $sent + $this->aProduct(code: 'CODE12'))->assertOk();
    }

    /** @return array<string, mixed> */
    private function aProduct(string $code): array
    {
        return [
            'name' => json_encode(['Lamp']), 'description' => json_encode(['A lamp']), 'lang' => json_encode(['en']), 'code' => $code,
            'colors' => '[]', 'images' => '[]', 'color_image' => '[]', 'tags' => '[]', 'choice' => '[]', 'choice_no' => '[]', 'choice_attributes' => '[]',
            'category_id' => 1, 'brand_id' => 1, 'product_type' => 'physical', 'unit' => 'pc', 'unit_price' => 100, 'current_stock' => 50,
            'discount_type' => 'flat', 'discount' => 0, 'shipping_cost' => 0, 'minimum_order_qty' => 1,
        ];
    }

    private function asTheOwner(): void
    {
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1]), 'admin')->withoutMiddleware();
    }

    /** @return list<string> what the page says to every search engine */
    private function robotsOf(string $page): array
    {
        preg_match_all('/<meta name="robots" content="([^"]*)"/', $this->get($page)->assertOk()->getContent(), $said);

        return $said[1];
    }
}
