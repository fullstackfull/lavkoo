<?php

namespace Tests\Feature\Theme;

use App\Models\Theme;
use App\Models\ThemeAsset;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Media\MediaSpecifications;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ComponentPicture;
use App\Services\Theme\Studio\ThemeMedia;
use App\Services\Theme\ThemeAssetService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/** A film of a section is taken in, kept and guarded the way its pictures are, and what is no film is not. */
class TheFilmsOfAThemeAreManagedTest extends TestCase
{
    use BuildsThemeWorld;

    private const MP4 = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isommp42";
    private const WEBM = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04";

    private Theme $theme;

    private ThemeVersion $published;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildThemeWorld();
        $this->createTheThemeAssetsTable();
        (require database_path('migrations/2027_03_24_100000_remember_the_picture_another_one_was_cropped_from.php'))->up();
        $this->theme = $this->giveTheme(name: 'Signature', country: null, active: true);
        $this->published = $this->givePublishedVersion(theme: $this->theme, revision: 1, spacerHeight: 40);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('theme_assets');
        $this->dropThemeWorld();

        parent::tearDown();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function films(): array
    {
        return ['mp4, whatever it was called' => ['clip.php', self::MP4, 'mp4'], 'webm' => ['clip.webm', self::WEBM, 'webm']];
    }

    #[DataProvider('films')]
    public function test_a_film_is_stored_under_a_name_of_ours_with_the_extension_of_its_bytes(string $name, string $bytes, string $extension): void
    {
        $kept = app(ThemeAssetService::class)->uploadFilm(theme: $this->theme, file: UploadedFile::fake()->createWithContent($name, $bytes), label: 'Pouring a serum');

        $this->assertNull($kept['error']);
        $this->assertMatchesRegularExpression("~^theme-assets/{$this->theme->id}/theme-{$this->theme->id}-[A-Za-z0-9]{24}\\.{$extension}$~", $kept['asset']->path);
        $this->assertSame($bytes, Storage::disk('public')->get($kept['asset']->path));
        $this->assertSame(['video/' . $extension, strlen($bytes)], [$kept['asset']->mime_type, $kept['asset']->size_bytes]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function whatIsNoFilm(): array
    {
        return [
            'a script named like a film' => ['x.mp4', '<?php echo 1; //ftypisom'],
            'a page named like a film' => ['x.webm', '<html><script>alert(1)</script></html>'],
            'a drawing' => ['x.mp4', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'],
            'a film no browser plays' => ['x.mp4', "\x00\x00\x00\x14ftypqt  \x00\x00\x02\x00qt  "],
            'a matroska file that is no webm' => ['x.webm', "\x1A\x45\xDF\xA3\x93\x42\x82\x88matroska\x42\x87\x81\x04"],
            'nothing' => ['x.mp4', ''],
        ];
    }

    #[DataProvider('whatIsNoFilm')]
    public function test_what_is_no_film_is_refused_and_leaves_nothing_behind(string $name, string $bytes): void
    {
        $refused = app(ThemeAssetService::class)->uploadFilm(theme: $this->theme, file: UploadedFile::fake()->createWithContent($name, $bytes));

        $this->assertSame([null, 'only_mp4_and_webm_films_are_allowed'], [$refused['asset'], $refused['error']]);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_film_over_the_limit_of_its_specification_is_refused(): void
    {
        $file = UploadedFile::fake()->createWithContent('x.mp4', self::MP4)->size(pictureGuide('theme_film')->largest + 1);

        $this->assertSame('this_film_is_too_heavy_for_a_page', app(ThemeAssetService::class)->uploadFilm(theme: $this->theme, file: $file)['error']);
    }

    public function test_a_file_the_server_itself_cut_off_is_told_apart(): void
    {
        $cut = new UploadedFile(path: '', originalName: 'x.mp4', error: UPLOAD_ERR_INI_SIZE, test: true);

        $this->assertSame('the_server_takes_smaller_files_than_this_film', app(ThemeAssetService::class)->uploadFilm(theme: $this->theme, file: $cut)['error']);
        $this->assertSame(intdiv(min(ini_parse_quantity(ini_get('upload_max_filesize')), ini_parse_quantity(ini_get('post_max_size')) ?: PHP_INT_MAX), 1024), MediaSpecifications::serverTakes());
    }

    public function test_films_have_a_shelf_of_their_own(): void
    {
        $film = $this->film();
        $picture = app(ThemeAssetService::class)->upload($this->theme, UploadedFile::fake()->image('a.jpg', 100, 50))['asset'];
        $media = app(ThemeMedia::class);

        $this->assertSame([$picture->id], array_column($media->library(theme: $this->theme)['items'], 'id'));
        [$shown] = $media->library(theme: $this->theme, kind: ThemeAssetService::FILM)['items'];
        $this->assertSame([$film->id, true, false, 'MP4'], [$shown['id'], $shown['isFilm'], $shown['canCrop'], $shown['type']]);
    }

    public function test_a_film_that_is_shown_is_not_deleted(): void
    {
        $film = $this->film();
        $section = ThemeSection::query()->create(['theme_version_id' => $this->published->id, 'page' => 'home', 'type' => 'video_banner', 'sort_order' => 2, 'settings' => ['video' => $film->url]]);
        $media = app(ThemeMedia::class);

        $this->assertFalse($media->remove($film));
        $this->assertTrue(Storage::disk('public')->exists($film->path));

        $section->update(['settings' => []]);
        $this->assertTrue($media->remove($film));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_film_of_the_library_and_a_typed_address_are_both_kept_by_the_field(): void
    {
        $film = $this->film();
        $registry = app(SectionRegistry::class);
        $kept = static fn (?string $address): ?string => $registry->normalizeSettings('video_banner', ['video' => $address])['video'] ?? null;

        $this->assertSame($film->url, $kept($film->url));
        $this->assertSame('https://films.test/a.mp4', $kept('https://films.test/a.mp4'));
        $this->assertSame('/storage/a.webm', $kept('/storage/a.webm'));
        $this->assertNull($kept('http://films.test/a.mp4'));
        $this->assertNull($kept('https://films.test/watch?v=1'));
        $this->assertNull($kept('javascript:alert(1)//.mp4'));
        $this->assertSame('https://films.test/stream', $registry->normalizeBlockSettings('story', ['video' => 'https://films.test/stream'])['video']);
        $this->assertNull($registry->normalizeBlockSettings('story', ['video' => 'javascript:alert(1)'])['video'] ?? null);
    }

    public function test_the_fields_of_a_film_say_what_fits_with_a_length(): void
    {
        $guides = app(ComponentPicture::class);
        $banner = $guides->ofForm(type: 'video_banner', section: [])['video'];
        $story = $guides->ofForm(type: 'stories', section: [], blockType: 'story', block: [])['video'];

        $this->assertSame(['film', 'theme_film', 20], [$banner->kind, $banner->key, $banner->seconds]);
        $this->assertGreaterThan($story->width, $story->height);
        $this->assertSame(['mp4', 'webm'], $banner->formats);
    }

    private function film(): ThemeAsset
    {
        return app(ThemeAssetService::class)->uploadFilm(theme: $this->theme, file: UploadedFile::fake()->createWithContent('a.mp4', self::MP4))['asset'];
    }
}
