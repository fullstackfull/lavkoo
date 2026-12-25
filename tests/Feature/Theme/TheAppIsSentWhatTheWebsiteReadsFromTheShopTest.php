<?php

namespace Tests\Feature\Theme;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\DealOfTheDay;
use App\Models\ExperiencePage;
use App\Models\Product;
use App\Models\Review;
use App\Models\Shop;
use App\Models\SocialMedia;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Services\Theme\ExperiencePageService;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\ThemeDelivery;
use App\Services\Theme\ThemeSourceMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Mockery;
use Modules\Blog\app\Models\Blog;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/** Some sections are drawn by the website from the shop itself: approved reviews, the accounts of the shop, a brand, a category. An app draws what it is sent, so it is sent them. */
class TheAppIsSentWhatTheWebsiteReadsFromTheShopTest extends TestCase
{
    use BuildsThemeWorld;

    private const ITS_OWN_SCREENS = ',' . ShopScreens::THE_PAGE;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildThemeWorld();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    /**
     * The section as an app of today is sent it, with the shop answering as `$shop` says.
     *
     * @param array<string, mixed> $settings
     * @param list<array{type: string, settings: array<string, mixed>}> $blocks
     * @param array<string, mixed> $shop
     * @return array<string, mixed>
     */
    private function delivered(string $type, array $settings = [], array $blocks = [], array $shop = [], string $alsoDraws = ''): array
    {
        if ($shop !== []) {
            $resolver = Mockery::mock(SectionDataResolver::class)->makePartial();
            foreach ($shop as $question => $answer) {
                $resolver->shouldReceive($question)->andReturn($answer);
            }
            $this->app->instance(SectionDataResolver::class, $resolver);
            $this->app->forgetInstance(ThemeDelivery::class);
        }

        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Saudi', active: true), revision: 4, spacerHeight: 41);
        $section = ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => $type, 'sort_order' => 2, 'settings' => $settings]);
        foreach ($blocks as $position => $block) {
            ThemeBlock::query()->create(['theme_section_id' => $section->id, 'sort_order' => $position, 'is_visible' => true, ...$block]);
        }

        $sections = $this->getJson('/api/v1/theme/home', ['X-UI-Components' => $type . $alsoDraws, 'X-UI-Engine' => '3', 'X-Platform' => 'android'])->assertOk()->json('sections');
        $sent = array_values(array_filter($sections, static fn (array $sent): bool => $sent['type'] === $type));
        $this->assertCount(1, $sent, "{$type} was not sent");

        return $sent[0];
    }

    /** @param array<string, mixed> $attributes */
    private function named(Model $model, array $attributes): Model
    {
        return $model->forceFill($attributes)->setRelation('translations', collect())->setRelation('storage', collect());
    }

    public function test_reviews_arrive_as_cards_every_installed_app_can_read(): void
    {
        $review = (new Review())->forceFill(['id' => 7, 'rating' => 5, 'comment' => 'Arrived cold and well packed.']);
        $review->setRelation('customer', null);
        $review->setRelation('product', $this->named(new Product(), ['id' => 3, 'name' => 'Face serum']));

        $section = $this->delivered(type: 'testimonials', shop: ['testimonials' => collect([$review])]);

        $this->assertSame([['id' => 7, 'type' => 'review', 'settings' => [
            'title' => translate('a_customer'), 'body' => 'Arrived cold and well packed.', 'subtitle' => 'Face serum', 'rating' => 5,
        ]]], $section['blocks']);
    }

    public function test_no_review_is_made_up_for_a_shop_that_has_none(): void
    {
        $this->assertSame([], $this->delivered(type: 'testimonials', shop: ['testimonials' => collect()])['blocks']);
    }

    public function test_a_question_is_sent_under_its_own_names_and_under_those_installed_apps_read(): void
    {
        $settings = $this->delivered(type: 'faq', blocks: [['type' => 'qa', 'settings' => ['question' => 'When does it arrive?', 'answer' => 'In two days.']]])['blocks'][0]['settings'];

        $this->assertSame(['When does it arrive?', 'In two days.'], [$settings['question'], $settings['answer']]);
        $this->assertSame(['When does it arrive?', 'In two days.'], [$settings['title'], $settings['body']]);
    }

    public function test_the_accounts_of_the_shop_travel_with_the_section_that_shows_them(): void
    {
        $account = (new SocialMedia())->forceFill(['name' => 'instagram', 'link' => 'https://www.instagram.com/lavkoo', 'icon' => 'fa fa-instagram']);

        $this->assertSame([['name' => 'instagram', 'link' => 'https://www.instagram.com/lavkoo']],
            $this->delivered(type: 'social_links', shop: ['socialAccounts' => collect([$account])])['settings']['accounts']);
    }

    public function test_a_brand_travels_with_its_story(): void
    {
        $brand = $this->named(new Brand(), ['id' => 5, 'name' => 'Lavkoo Care', 'slug' => 'lavkoo-care']);
        $sent = $this->delivered(type: 'brand_story', settings: ['brand_id' => 5, 'title' => 'Our story'], shop: ['brand' => $brand])['settings']['brand'];

        $this->assertSame(['id' => 5, 'name' => 'Lavkoo Care', 'slug' => 'lavkoo-care'], array_diff_key($sent, ['image' => null]));
        $this->assertStringStartsWith('http', $sent['image']);
    }

    public function test_a_story_of_no_brand_names_none(): void
    {
        $this->assertArrayNotHasKey('brand', $this->delivered(type: 'brand_story', settings: ['title' => 'Our story'])['settings']);
    }

    public function test_a_category_arrives_with_its_banner_and_the_ways_into_it(): void
    {
        $banner = ['image' => 'https://shop.test/b.webp', 'image_mobile' => null, 'title' => 'Skin', 'subtitle' => null, 'link' => '/products', 'button_text' => 'See all'];
        $entrance = [
            'category' => $this->named(new Category(), ['id' => 2, 'name' => 'Skin', 'slug' => 'skin']),
            'banner' => $banner,
            'sub_categories' => collect([$this->named(new Category(), ['id' => 9, 'name' => 'Serums', 'slug' => 'serums'])]),
        ];

        $this->assertSame(['banner' => $banner, 'sub_categories' => [['id' => 9, 'name' => 'Serums', 'slug' => 'serums']]],
            $this->delivered(type: 'category_showcase', settings: ['category_id' => 2], shop: ['categoryEntrance' => $entrance])['settings']['showcase']);
    }

    public function test_the_strip_carries_its_own_picture_for_a_phone_and_for_the_dark_and_how_it_is_framed(): void
    {
        $card = $this->delivered(type: 'banner_strip', settings: [
            'image' => '/storage/wide.webp', 'image_mobile' => '/storage/tall.webp', 'image_dark' => '/storage/night.webp', 'image_fit' => 'contain',
        ])['cards'][0];

        $this->assertSame([url('/storage/tall.webp'), url('/storage/night.webp'), 'contain'],
            [$card['image_mobile'], $card['image_dark'], $card['image_fit']]);
    }

    public function test_a_block_is_sent_with_the_picture_kept_for_the_app_and_without_those_of_other_markets(): void
    {
        $settings = $this->delivered(type: 'image_gallery', blocks: [['type' => 'picture', 'settings' => [
            'image' => '/storage/web.webp', 'image_app' => '/storage/app.webp', 'image_market_QA' => '/storage/qatar.webp',
        ]]])['blocks'][0]['settings'];

        $this->assertSame(url('/storage/app.webp'), $settings['image']);
        $this->assertArrayNotHasKey('image_market_QA', $settings);
    }

    public function test_a_shop_that_cannot_be_read_costs_the_section_its_content_and_not_the_page(): void
    {
        $unreadable = (new Review())->forceFill(['id' => 7, 'rating' => 5, 'comment' => ['not', 'a', 'text']])->setRelation('customer', null)->setRelation('product', null);

        $this->assertSame([], $this->delivered(type: 'testimonials', shop: ['testimonials' => collect([$unreadable])])['blocks']);
    }

    public function test_the_posts_of_the_blog_travel_with_their_picture_their_day_and_where_they_open(): void
    {
        $untranslated = new class extends Blog {
            public function getTitleAttribute($title): ?string
            {
                return $title;
            }
        };
        $post = $this->named($untranslated, ['title' => 'How to layer a serum', 'slug' => 'layer-a-serum', 'publish_date' => '2026-12-01 09:00:00', 'thumbnail' => 'serum.webp']);

        $posts = $this->delivered(type: 'blog_posts', shop: ['blogPosts' => collect([$post])])['settings']['posts'];

        $this->assertCount(1, $posts);
        $this->assertSame('How to layer a serum', $posts[0]['title']);
        $this->assertStringStartsWith('http', $posts[0]['image']);
        $this->assertStringStartsWith('2026-12-01T09:00:00', $posts[0]['published_at']);
        $this->assertStringContainsString('layer-a-serum', (string) $posts[0]['action']['url']);
    }

    public function test_the_searches_people_make_travel_with_the_section_that_shows_them(): void
    {
        $terms = collect([(object) ['term' => 'sunscreen', 'searches' => '12'], (object) ['term' => 'kohl', 'searches' => '3']]);

        $this->assertSame([['term' => 'sunscreen', 'searches' => 12], ['term' => 'kohl', 'searches' => 3]],
            $this->delivered(type: 'trending_searches', shop: ['trendingSearches' => $terms])['settings']['terms']);
    }

    public function test_one_seller_travels_as_a_shopper_may_see_them(): void
    {
        $shop = (new Shop())->forceFill(['id' => 4, 'seller_id' => 9, 'author_type' => 'seller', 'name' => 'Rose House', 'slug' => 'rose-house', 'image' => 'a.webp', 'banner' => 'b.webp']);
        $shop->setRelation('storage', collect());

        $sent = $this->delivered(type: 'vendor_showcase', settings: ['shop_id' => 4], shop: ['vendorShowcase' => ['shop' => $shop, 'products' => collect()]])['settings']['shop'];

        $this->assertSame(['Rose House', 'rose-house', 9], [$sent['name'], $sent['slug'], $sent['seller_id']]);
        $this->assertArrayNotHasKey('bank_name', $sent);
    }

    public function test_what_a_phone_remembers_and_what_it_writes_are_named_by_the_section(): void
    {
        $this->assertSame(['kind' => 'device', 'endpoint' => '/api/v1/products/by-ids', 'params' => ['guest_id' => 1]], $this->delivered(type: 'recently_viewed')['source']);
        $this->assertSame(['kind' => 'form', 'endpoint' => '/api/v1/newsletter', 'params' => []], app(ThemeSourceMap::class)->for('newsletter', [], []));
        $this->assertTrue(collect(Route::getRoutes()->get('POST'))->contains(static fn ($route): bool => $route->uri() === 'api/v1/newsletter'));
    }

    public function test_an_app_of_today_asks_for_a_shelf_where_the_website_reads_it_and_an_older_one_where_it_always_did(): void
    {
        $settings = ['source' => 'best_selling', 'limit' => 8];

        $this->assertSame(['kind' => 'api', 'endpoint' => '/api/v1/products/theme-shelf', 'params' => ['source' => 'best_selling', 'limit' => 8, 'guest_id' => 1]],
            $this->delivered(type: 'product_slider', settings: $settings, alsoDraws: self::ITS_OWN_SCREENS)['source']);

        $this->dropThemeWorld();
        $this->buildThemeWorld();
        $this->forgetWhatTheThemeResolverLearnt();
        $this->assertSame('/api/v1/products/best-sellings', $this->delivered(type: 'product_slider', settings: $settings)['source']['endpoint']);
    }

    public function test_every_shelf_is_asked_for_as_the_website_counts_it(): void
    {
        $sources = app(ThemeSourceMap::class);
        $asked = static fn (string $type, array $settings, array $blocks = []): array => $sources->for($type, $settings, $blocks, shelvesOfTheWebsite: true);

        $tabs = $asked('product_tabs', ['limit' => 4], [['type' => 'tab', 'settings' => ['source' => 'category', 'source_id' => 7]], ['type' => 'tab', 'settings' => ['source' => 'manual', 'product_ids' => '3,1']]])['tabs'];
        $this->assertSame(['source' => 'category', 'source_id' => 7, 'limit' => 4, 'guest_id' => 1], $tabs[0]['params']);
        $this->assertSame(['/api/v1/products/by-ids', '3,1'], [$tabs[1]['endpoint'], $tabs[1]['params']['ids']]);
        $this->assertSame(['source' => 'brand', 'source_id' => 5, 'limit' => 6, 'guest_id' => 1], $asked('brand_showcase', ['brand_id' => 5, 'limit' => 6])['params']);
        $this->assertTrue(collect(Route::getRoutes()->get('GET'))->contains(static fn ($route): bool => $route->uri() === 'api/v1/products/theme-shelf'));
    }

    public function test_a_flash_deal_is_the_one_the_website_counts_down_to_the_end_of_its_last_day(): void
    {
        $ends = now()->addDays(3)->endOfDay();
        $deal = ['id' => 3, 'title' => 'Three days of care', 'end_timestamp' => $ends->getTimestamp(), 'products_count' => 1, 'url' => null];

        $sent = $this->delivered(type: 'flash_deal', settings: ['limit' => 6], shop: ['flashDeal' => $deal], alsoDraws: self::ITS_OWN_SCREENS)['source'];

        $this->assertSame(['source' => 'flash_deal', 'source_id' => 3, 'limit' => 6, 'guest_id' => 1], $sent['params']);
        $this->assertSame(['Three days of care', $ends->getTimestamp()], [$sent['title'], Carbon::parse($sent['deal_ends_at'])->getTimestamp()]);
    }

    public function test_the_deal_of_the_day_is_called_what_the_website_calls_it(): void
    {
        $deal = $this->named(new DealOfTheDay(), ['title' => 'A cleanser for less, today']);

        $sent = $this->delivered(type: 'deal_of_the_day', shop: ['dealOfTheDay' => ['deal' => $deal, 'product' => new Product()]])['source'];
        $this->assertSame(['/api/v1/dealsoftheday/deal-of-the-day', 'A cleanser for less, today'], [$sent['endpoint'], $sent['title']]);

        $resolver = Mockery::mock(SectionDataResolver::class)->makePartial();
        $resolver->shouldReceive('dealOfTheDay')->andReturn(null);
        $this->app->instance(SectionDataResolver::class, $resolver);
        $this->assertArrayNotHasKey('title', app(ThemeSourceMap::class)->for('deal_of_the_day', [], []));
    }

    public function test_a_flash_deal_that_does_not_run_is_said_to_be_none(): void
    {
        $resolver = Mockery::mock(SectionDataResolver::class)->makePartial();
        $resolver->shouldReceive('flashDeal')->andReturn(null);
        $this->app->instance(SectionDataResolver::class, $resolver);

        $this->assertSame('none', app(ThemeSourceMap::class)->for('flash_deal', [], [], shelvesOfTheWebsite: true)['kind']);
    }

    public function test_a_promotion_is_answered_by_the_query_of_the_website(): void
    {
        $sources = app(ThemeSourceMap::class);
        foreach (['featured_deal' => 'featuredDealProducts', 'clearance_sale' => 'clearanceProducts'] as $promotion => $query) {
            $this->assertSame($promotion, $sources->for($promotion, ['limit' => 5], [], shelvesOfTheWebsite: true)['params']['source']);

            $resolver = Mockery::mock(SectionDataResolver::class)->makePartial();
            $resolver->shouldReceive($query)->once()->with(5)->andReturn(collect());
            $this->app->instance(SectionDataResolver::class, $resolver);
            $this->getJson("/api/v1/products/theme-shelf?source={$promotion}&limit=5&guest_id=1")->assertOk()->assertJsonPath('total_size', 0);
        }
    }

    public function test_the_coupons_of_the_strip_travel_with_it_for_a_guest_as_well(): void
    {
        $coupon = (new Coupon())->forceFill(['id' => 3, 'title' => 'Ten off', 'code' => 'TEN', 'coupon_type' => 'discount_on_purchase', 'discount_type' => 'percentage',
            'discount' => 10, 'min_purchase' => 100, 'max_discount' => 50, 'expire_date' => '2027-01-14', 'customer_id' => 0, 'seller_id' => 8]);

        $sent = $this->delivered(type: 'coupon_strip', shop: ['coupons' => collect([$coupon])], alsoDraws: self::ITS_OWN_SCREENS);

        $this->assertSame(['kind' => 'inline'], $sent['source']);
        $this->assertSame(['TEN', '2027-01-14'], [$sent['settings']['coupons'][0]['code'], $sent['settings']['coupons'][0]['expire_date']]);
        $this->assertArrayNotHasKey('seller_id', $sent['settings']['coupons'][0]);
    }

    public function test_a_page_of_the_theme_arrives_with_its_name(): void
    {
        $theme = $this->giveTheme(name: 'Saudi', active: true);
        $version = $this->givePublishedVersion(theme: $theme, revision: 4, spacerHeight: 41);
        app(ExperiencePageService::class)->ensureSystemPages(theme: $theme);
        ExperiencePage::query()->create(['theme_id' => $theme->id, 'channel' => ExperiencePage::CHANNEL_SHARED, 'slug' => 'skin-care', 'title' => 'العناية بالبشرة', 'kind' => ExperiencePage::KIND_CUSTOM, 'is_enabled' => true, 'sort_order' => 1]);
        ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'skin-care', 'type' => 'spacer', 'sort_order' => 1, 'settings' => []]);
        $headers = ['X-UI-Components' => 'spacer' . self::ITS_OWN_SCREENS, 'X-UI-Engine' => '3', 'X-Platform' => 'android'];

        $this->assertSame('العناية بالبشرة', $this->getJson('/api/v1/theme/home?page=skin-care', $headers)->assertOk()->json('title'));
        $this->assertNull($this->getJson('/api/v1/theme/home', $headers)->assertOk()->json('title'));
        $this->assertSame(translate(ShopScreens::titleOf(slug: 'shop-products')), $this->getJson('/api/v1/theme/home?page=shop-products', $headers)->assertOk()->json('title'));
    }
}
