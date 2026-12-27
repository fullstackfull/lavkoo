<?php

namespace Tests\Feature\Theme;

use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\Components\ComponentSamples;
use App\Services\Theme\PublishValidator;
use App\Services\Theme\Studio\DemoPictures;
use App\Services\Theme\Studio\PictureSizes;
use App\Services\Theme\Studio\ReadyPictures;
use App\Services\Theme\Studio\ThemeMedia;
use App\Services\Theme\ThemeAssetService;
use App\Services\Theme\ThemeManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/** The media manager of Theme Studio: what is taken in, the smaller copies beside it, a crop, an exchange in a draft, and what is never deleted. */
class ThePicturesOfAThemeAreManagedTest extends TestCase
{
    use BuildsThemeWorld;

    private Theme $theme;

    private ThemeVersion $published;

    private ThemeVersion $draft;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildThemeWorld();
        $this->createTheThemeAssetsTable();
        $this->originals()->up();
        $this->theme = $this->giveTheme(name: 'Signature', country: null, active: true);
        $this->published = $this->givePublishedVersion(theme: $this->theme, revision: 1, spacerHeight: 40);
        $this->draft = app(ThemeManager::class)->createDraftFrom($this->published);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('theme_assets');
        $this->dropThemeWorld();

        parent::tearDown();
    }

    public function test_a_wide_picture_gets_smaller_copies_its_own_name_tells_about(): void
    {
        $asset = $this->upload(width: 1920, height: 700);

        $this->assertStringEndsWith('-1920x700.jpg', $asset->path);
        $copies = PictureSizes::copiesOf($asset->path);
        $this->assertCount(3, $copies);
        foreach ($copies as $index => $copy) {
            $size = getimagesizefromstring((string) Storage::disk('public')->get($copy));
            $this->assertSame([PictureSizes::LADDER[$index], 'image/webp'], [$size[0], $size['mime']]);
        }

        $drawn = view('theme-sections.partials.picture', ['card' => ['image' => $asset->url], 'section' => []])->render();
        $this->assertStringContainsString('width="1920" height="700"', $drawn);
        $this->assertStringContainsString('.w480.webp 480w', $drawn);
        $this->assertStringContainsString("{$asset->url} 1920w", $drawn);
        $this->assertStringContainsString('loading="lazy"', $drawn);
        $this->assertStringNotContainsString('srcset', view('theme-sections.partials.picture', ['card' => ['image' => 'https://elsewhere.test/a-1920x700.jpg'], 'section' => []])->render());
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function whatIsNoPicture(): array
    {
        return [
            'a script named like a picture' => ['x.png', '<?php echo 1;', 'only_image_files_are_allowed'],
            'a page named like a picture' => ['x.jpg', '<html><script>alert(1)</script></html>', 'only_image_files_are_allowed'],
            'a drawing that carries a script' => ['x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'this_svg_contains_scripting_and_was_rejected'],
        ];
    }

    #[DataProvider('whatIsNoPicture')]
    public function test_what_is_no_picture_is_refused_and_leaves_nothing_behind(string $name, string $bytes, string $reason): void
    {
        $result = app(ThemeAssetService::class)->upload($this->theme, UploadedFile::fake()->createWithContent($name, $bytes));

        $this->assertSame([null, $reason], [$result['asset'], $result['error']]);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_picture_over_the_limit_is_refused(): void
    {
        $file = UploadedFile::fake()->image('big.jpg', 10, 10)->size(ThemeAssetService::maxBytes() / 1024 + 1);

        $this->assertSame('the_file_is_larger_than_5mb', app(ThemeAssetService::class)->upload($this->theme, $file)['error']);
    }

    public function test_a_crop_is_a_new_picture_and_the_first_one_stays(): void
    {
        $asset = $this->upload(width: 1000, height: 500);
        $media = app(ThemeMedia::class);

        $cropped = $media->crop(asset: $asset, part: ['left' => 250, 'top' => 0, 'width' => 500, 'height' => 1000], adminId: 1)['asset'];

        $this->assertSame([500, 500], array_slice(getimagesizefromstring((string) Storage::disk('public')->get($cropped->path)), 0, 2));
        $this->assertTrue(Storage::disk('public')->exists($asset->path));
        $this->assertSame('this_picture_cannot_be_cropped_here', $media->crop(asset: $asset, part: ['left' => 600, 'top' => 0, 'width' => 500, 'height' => 1000], adminId: 1)['error']);
    }

    public function test_a_crop_knows_its_original_which_stays_while_the_crop_does(): void
    {
        $asset = $this->upload(width: 1000, height: 500);
        $media = app(ThemeMedia::class);
        $media->describe(asset: $asset, words: 'A bottle');
        $cropped = $media->crop(asset: $asset, part: ['left' => 0, 'top' => 0, 'width' => 500, 'height' => 1000], adminId: 1)['asset'];

        [$described, $original] = $media->library(theme: $this->theme)['items'];
        $this->assertSame(['id' => $asset->id, 'url' => $asset->url, 'label' => 'A bottle'], $described['original']);
        $this->assertArrayNotHasKey('original', $original);

        $this->assertSame('the_original_of_a_cropped_picture_is_kept', $media->reasonToKeep($asset));
        $this->assertFalse($media->remove($asset));
        $this->assertTrue(Storage::disk('public')->exists($asset->path));

        $this->assertTrue($media->remove($cropped));
        $this->assertTrue($media->remove($asset));
    }

    public function test_without_the_column_pictures_are_cropped_and_removed_as_before(): void
    {
        $this->originals()->down();
        app()->forgetInstance(ThemeAssetService::class);
        $asset = $this->upload(width: 1000, height: 500);
        $media = app(ThemeMedia::class);

        $this->assertNotNull($media->crop(asset: $asset, part: ['left' => 0, 'top' => 0, 'width' => 500, 'height' => 1000], adminId: 1)['asset']);
        $this->assertArrayNotHasKey('original', $media->library(theme: $this->theme)['items'][0]);
        $this->assertTrue($media->remove($asset));
    }

    public function test_an_exchange_changes_the_address_in_the_draft_and_nothing_beside_it(): void
    {
        [$old, $new] = [$this->upload(width: 100, height: 50), $this->upload(width: 90, height: 90)];
        $shown = ['image' => $old->url, 'image_mobile' => $old->url, 'image_fit' => 'contain', 'image_focal' => '20,30', 'title' => 'Ivory'];
        [$inDraft, $live] = array_map(fn (ThemeVersion $version): ThemeBlock => $this->slideOn($version, $shown), [$this->draft, $this->published]);

        $this->assertSame(1, app(ThemeMedia::class)->exchange(draft: $this->draft, old: '/' . $old->path, new: $new->url));

        $this->assertEquals(['image' => $new->url, 'image_mobile' => $new->url] + $shown, $inDraft->fresh()->settings);
        $this->assertEquals($shown, $live->fresh()->settings);
    }

    public function test_a_picture_that_is_shown_anywhere_is_kept_and_one_that_is_not_goes_with_its_copies(): void
    {
        $asset = $this->upload(width: 700, height: 300);
        $slide = $this->slideOn($this->published, ['image' => $asset->url]);
        $media = app(ThemeMedia::class);

        $this->assertFalse($media->remove($asset));
        $this->assertTrue(Storage::disk('public')->exists($asset->path));

        $slide->update(['settings' => []]);
        $this->assertTrue($media->remove($asset));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_pictures_that_come_with_the_shop_are_a_shelf_of_their_own_and_take_the_place_of_another(): void
    {
        $shelf = ReadyPictures::shelf(words: '', inArabic: true);

        $this->assertCount(array_sum(array_map(static fn (array $scene): int => count($scene['cuts']), ReadyPictures::scenes())), $shelf);
        $this->assertSame(['ready:fragrance-desktop', 'ready:fragrance-phone', 'ready:fragrance-app', 'ready:fragrance-square'], array_slice(array_column(ReadyPictures::shelf(words: 'perfume bottles on deep', inArabic: false), 'id'), 0, 4));
        foreach (['ready:nothing-desktop', 'ready:silk-square', '../silk-desktop', 'ready:silk-desktop/../../.env', 7, null] as $id) {
            $this->assertNull(ReadyPictures::find(id: $id, inArabic: false));
        }

        $own = $this->upload(width: 100, height: 50);
        $slide = $this->slideOn($this->draft, ['image' => $own->url]);
        $ready = ReadyPictures::address(scene: 'makeup');
        $this->assertSame(1, app(ThemeMedia::class)->exchange(draft: $this->draft, old: '/' . $own->path, new: $ready));
        $this->assertSame($ready, $slide->fresh()->settings['image']);
    }

    public function test_a_picture_that_came_with_the_shop_is_copied_to_the_theme_to_be_cropped_and_stays_where_it_was(): void
    {
        $copied = app(ThemeMedia::class)->adopt(theme: $this->theme, id: 'ready:skincare-desktop', inArabic: false, adminId: 1);

        $this->assertNull($copied['error']);
        $this->assertSame('Skin care bottles on a stone base among green leaves', $copied['asset']->label);
        $this->assertStringEndsWith('-1920x720.webp', $copied['asset']->path);
        $this->assertTrue(Storage::disk('public')->exists($copied['asset']->path));
        $this->assertNull(app(ThemeMedia::class)->crop(asset: $copied['asset'], part: ['left' => 0, 'top' => 0, 'width' => 500, 'height' => 500], adminId: 1)['error']);
        $this->assertFileExists(ReadyPictures::file(ReadyPictures::address(scene: 'skincare')));
        $this->assertSame('the_image_was_not_found', app(ThemeMedia::class)->adopt(theme: $this->theme, id: 'ready:nothing-desktop', inArabic: false, adminId: 1)['error']);
    }

    public function test_a_picture_that_came_with_the_shop_is_marked_wherever_a_copy_or_a_crop_of_it_goes_and_whatever_it_is_called(): void
    {
        $media = app(ThemeMedia::class);
        $copy = $media->adopt(theme: $this->theme, id: 'ready:skincare-desktop', inArabic: false, adminId: 1)['asset'];
        $media->describe(asset: $copy, words: 'Our own bottles');
        $crop = app(ThemeMedia::class)->crop(asset: $copy, part: ['left' => 0, 'top' => 0, 'width' => 500, 'height' => 500], adminId: 1)['asset'];
        $own = $this->upload(width: 1920, height: 720);
        app(ThemeMedia::class)->describe(asset: $own, words: ReadyPictures::scenes()['skincare']['en']);

        $marked = array_column(app(ThemeMedia::class)->library(theme: $this->theme)['items'], 'isDemo', 'id');

        $this->assertSame([$copy->id => true, $crop->id => true, $own->id => false], [$copy->id => $marked[$copy->id], $crop->id => $marked[$crop->id], $own->id => $marked[$own->id]]);
        $this->assertSame([true], array_values(array_unique(array_column(ReadyPictures::shelf(words: '', inArabic: false), 'isDemo'))));
        $this->assertEqualsCanonicalizing([basename($copy->path), basename($crop->path)], app(DemoPictures::class)->copiesIn(themeId: $this->theme->id));
    }

    public function test_publishing_says_where_demonstration_pictures_are_still_shown_and_waits_for_nothing(): void
    {
        $said = fn (): array => array_values(array_filter(app(PublishValidator::class)->inspect($this->draft->fresh())['warnings'], static fn (array $finding): bool => $finding['reason_key'] === PublishValidator::SHOWS_DEMO_PICTURES));
        $own = $this->upload(width: 1920, height: 720);
        $slide = $this->slideOn($this->draft, ['image' => $own->url, 'title' => 'Ours']);
        $this->assertSame([], $said());

        $copy = app(ThemeMedia::class)->adopt(theme: $this->theme, id: 'ready:skincare-phone', inArabic: false, adminId: 1)['asset'];
        $slide->update(['settings' => ['image' => ReadyPictures::address(scene: 'makeup'), 'image_mobile' => $copy->url, 'image_app' => ComponentSamples::picture('tall-sage'), 'title' => 'Demo']]);

        $this->assertSame([['hero_banner', 'home', 3]], array_map(static fn (array $finding): array => [$finding['type'], $finding['page'], $finding['pictures']], $said()));
        $this->assertTrue(app(PublishValidator::class)->passes($this->draft->fresh()));

        $slide->update(['is_visible' => false]);
        $this->assertSame([], $said());
    }

    public function test_the_library_is_searched_by_the_words_of_a_picture(): void
    {
        $asset = $this->upload(width: 100, height: 50);
        $this->upload(width: 100, height: 50);
        $media = app(ThemeMedia::class);

        $this->assertSame('A bottle on sand', $media->describe(asset: $asset, words: ' <b>A bottle</b> on sand ')->label);
        $this->assertSame([$asset->id], array_column($media->library(theme: $this->theme, search: 'bottle')['items'], 'id'));
        $this->assertCount(2, $media->library(theme: $this->theme)['items']);
        $this->assertSame([], $media->library(theme: $this->theme, search: '%')['items']);
    }

    public function test_a_long_library_shows_every_picture_once_page_after_page(): void
    {
        $theme = $this->draft->theme;
        for ($at = 1; $at <= 2 * ThemeMedia::PER_PAGE + 3; $at++) {
            ThemeAsset::query()->create(['theme_id' => $theme->id, 'label' => "Picture {$at}", 'path' => "theme/{$at}.webp", 'disk' => 'public', 'mime_type' => 'image/webp', 'size_bytes' => 100]);
        }
        $pages = array_map(fn (int $page): array => app(ThemeMedia::class)->library(theme: $theme, page: $page), [1, 2, 3]);

        $this->assertSame([true, true, false], array_column($pages, 'more'));
        $this->assertSame(
            ThemeAsset::query()->where('theme_id', $theme->id)->latest('id')->pluck('id')->all(),
            array_column(array_merge(...array_column($pages, 'items')), 'id'),
        );
    }

    private function originals(): Migration
    {
        return require database_path('migrations/2027_03_24_100000_remember_the_picture_another_one_was_cropped_from.php');
    }

    private function upload(int $width, int $height): ThemeAsset
    {
        return app(ThemeAssetService::class)->upload($this->theme, UploadedFile::fake()->image('picture.jpg', $width, $height))['asset'];
    }

    /** @param  array<string, mixed>  $settings */
    private function slideOn(ThemeVersion $version, array $settings): ThemeBlock
    {
        $hero = ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => 'hero_banner', 'sort_order' => 2, 'settings' => []]);

        return ThemeBlock::query()->create(['theme_section_id' => $hero->id, 'type' => 'slide', 'sort_order' => 1, 'is_visible' => true, 'settings' => $settings]);
    }
}
