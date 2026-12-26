<?php

namespace Tests\Unit\Theme;

use App\Services\BannerService;
use App\Services\Media\MediaSpecification;
use App\Services\Media\MediaSpecifications;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** config/media-specifications.php is the one place these figures stand, so a figure that cannot be true must not get past it. */
class EveryPurposeHasOneSpecificationTest extends TestCase
{
    /** The sizes the owner asked for, section 10 of the directive on a complete beauty platform. */
    private const ASKED_FOR = [
        'hero_desktop' => [1920, 720], 'hero_mobile' => [1080, 1350], 'app_slider' => [1080, 720], 'wide_banner' => [1440, 480], 'half_banner' => [960, 720],
        'square_banner' => [1080, 1080], 'portrait_banner' => [1080, 1350], 'product' => [1200, 1200], 'category' => [800, 800], 'brand_logo' => [600, 300],
        'vendor_avatar' => [800, 800], 'vendor_cover' => [1600, 600], 'app_icon' => [1024, 1024], 'favicon' => [512, 512], 'social_sharing' => [1200, 630],
    ];

    public function test_every_entry_is_read_and_holds(): void
    {
        $specifications = app(MediaSpecifications::class)->all();

        $this->assertGreaterThan(50, count($specifications));
        foreach ($specifications as $key => $specification) {
            $this->assertSame($key, $specification->key);
            foreach (array_filter([$specification->phone, $specification->app]) as $other) {
                $this->assertArrayHasKey($other, $specifications, "{$key} points at {$other}");
            }
            if ($specification->aim !== null) {
                $this->assertLessThanOrEqual($specification->largest, $specification->aim, $key);
            }
            if ($specification->isDrawn() && !$specification->freeShape) {
                $this->assertEqualsWithDelta($specification->width / $specification->height, $specification->leastWidth / $specification->leastHeight, 0.06, "{$key}: the smallest size has another shape");
            }
            $this->assertFalse(in_array('svg', $specification->formats, true) && $key !== 'theme_picture', "{$key}: only the theme library keeps a drawing in lines, after reading it");
        }
    }

    public function test_the_sizes_the_owner_asked_for_are_the_ones_given(): void
    {
        foreach (self::ASKED_FOR as $purpose => [$width, $height]) {
            $specification = app(MediaSpecifications::class)->for($purpose);
            $this->assertSame([$width, $height], [$specification->width, $specification->height], $purpose);
        }
    }

    public function test_the_shape_is_said_the_way_people_say_it(): void
    {
        $ratio = static fn(string $purpose): ?string => app(MediaSpecifications::class)->for($purpose)->ratio();

        $this->assertSame(['8:3', '4:5', '1:1', '1.9:1', null, null], [$ratio('hero_desktop'), $ratio('hero_mobile'), $ratio('product'), $ratio('social_sharing'), $ratio('review_photo'), $ratio('archive')]);
    }

    public function test_the_words_and_the_accept_of_a_field_come_from_the_same_formats(): void
    {
        $product = app(MediaSpecifications::class)->for('product');

        $this->assertSame('WEBP, JPG, PNG, GIF', $product->formatsWords());
        $this->assertSame('.webp,.jpg,.jpeg,.png,.gif', $product->accept());
        $this->assertSame('1200 × 1200', $product->size());
    }

    public function test_a_picture_of_the_catalogue_and_of_a_banner_is_cropped_beside_its_field_and_a_film_never_is(): void
    {
        $specifications = app(MediaSpecifications::class);
        $banners = collect(array_keys(BannerService::PLACEMENT_TAGS))->flatMap(static fn (string $type): array => [$specifications->forBannerType($type)->key, $specifications->forBannerType($type)->phone])->filter();

        foreach (['product', 'product_color', 'category', 'category_phone', 'brand_logo', 'brand_logo_phone', ...$banners->unique()] as $purpose) {
            $this->assertTrue($specifications->for($purpose)->crop, $purpose);
        }
        $this->assertFalse($specifications->for('theme_film')->crop);
        $this->assertArrayNotHasKey('crop', $specifications->for('product')->toArray(), 'the apps are told what fits, not what a panel can do');
        $this->expectException(InvalidArgumentException::class);
        MediaSpecification::fromEntry('film', ['kind' => 'film', 'crop' => true] + config('media-specifications.theme_film'), 100);
    }

    public function test_a_place_nobody_described_is_refused_by_name(): void
    {
        $this->expectExceptionMessage('No media specification is written for "nowhere".');

        app(MediaSpecifications::class)->for('nowhere');
    }

    public function test_every_type_of_banner_has_its_own_figures(): void
    {
        $specifications = app(MediaSpecifications::class);

        foreach (['Main Banner' => 'main_banner', 'Popup Banner' => 'popup_banner', 'Footer Banner' => 'footer_banner', 'Main Section Banner' => 'section_banner', 'Home Promo Banner' => 'section_banner', 'Category Section Banner' => 'section_banner', 'Category Banner' => 'page_top_banner', 'Brand Banner' => 'page_top_banner', 'Theme Banner' => 'free_banner'] as $type => $purpose) {
            $this->assertSame($purpose, $specifications->forBannerType($type)->key);
        }
    }

    #[DataProvider('figuresThatCannotBeTrue')]
    public function test_a_figure_that_cannot_be_true_is_refused_where_it_is_written(array $wrong): void
    {
        $this->expectException(InvalidArgumentException::class);

        MediaSpecification::fromEntry(key: 'x', entry: [...['for' => 'x', 'size' => [100, 100], 'least' => [50, 50], 'formats' => ['png']], ...$wrong], largest: $wrong['limit'] ?? 100);
    }

    public static function figuresThatCannotBeTrue(): array
    {
        return [
            'no purpose' => [['for' => '']],
            'no format' => [['formats' => []]],
            'nothing is small enough' => [['limit' => 0]],
            'a smallest size above the recommended one' => [['least' => [200, 50]]],
            'no size for a picture' => [['size' => null]],
            'an unknown fit' => [['fit' => 'stretch']],
            'an unknown transparency' => [['transparent' => 'maybe']],
            'more than the whole picture is safe' => [['safe' => [120, 50]]],
        ];
    }
}
