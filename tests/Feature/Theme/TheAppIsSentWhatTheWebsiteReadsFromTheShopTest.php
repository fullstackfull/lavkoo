<?php

namespace Tests\Feature\Theme;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\Shop;
use App\Models\SocialMedia;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\ThemeDelivery;
use App\Services\Theme\ThemeSourceMap;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Mockery;
use Modules\Blog\app\Models\Blog;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/** Some sections are drawn by the website from the shop itself: approved reviews, the accounts of the shop, a brand, a category. An app draws what it is sent, so it is sent them. */
class TheAppIsSentWhatTheWebsiteReadsFromTheShopTest extends TestCase
{
    use BuildsThemeWorld;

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
    private function delivered(string $type, array $settings = [], array $blocks = [], array $shop = []): array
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

        $sections = $this->getJson('/api/v1/theme/home', ['X-UI-Components' => $type, 'X-UI-Engine' => '3', 'X-Platform' => 'android'])->assertOk()->json('sections');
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
}
