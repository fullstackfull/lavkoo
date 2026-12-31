<?php

namespace Tests\Feature\Theme;

use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\Starters\StarterDefinitions;
use Illuminate\Database\Migrations\Migration;
use Tests\Support\BuildsThemeWorld;
use Tests\TestCase;

/** A shop holds a copy of the ready-made theme it added. What was mended in the theme is mended in the copy, and what the shop chose itself stays. */
class AShopsOwnCopyOfAReadyThemeIsMendedTest extends TestCase
{
    use BuildsThemeWorld;

    private const WIDE = '/public/assets/lavkoo/placeholders/wide-forest.webp';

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

    public function test_the_opening_that_is_still_the_one_it_came_with_gets_the_height_and_the_upright_picture_of_a_phone(): void
    {
        [$version, $section, $slide] = $this->opening(settings: ['height' => 720, 'height_mobile' => 600], image: self::WIDE);

        $this->migration()->up();

        $this->assertSame(500, $section->fresh()->settings['height_mobile']);
        $this->assertStringEndsWith('/assets/lavkoo/beauty/fragrance-phone-1080x1350.webp', $slide->fresh()->settings['image_mobile']);
        $this->assertSame('Words of the shop', $slide->fresh()->settings['title']);
        $this->assertGreaterThan(3, $version->fresh()->revision, 'an app that holds the page must be told it changed');

        $this->migration()->down();

        $this->assertSame(600, $section->fresh()->settings['height_mobile']);
        $this->assertArrayNotHasKey('image_mobile', $slide->fresh()->settings);
    }

    public function test_what_the_shop_chose_itself_stays(): void
    {
        [$version, $section, $slide] = $this->opening(settings: ['height' => 720, 'height_mobile' => 640], image: '/storage/theme-assets/own-1920x700.webp');
        [, , $ownPhone] = $this->opening(settings: ['height' => 720, 'height_mobile' => 550], image: self::WIDE, more: ['image_mobile' => '/storage/own-phone.webp']);
        [, $elsewhere] = $this->opening(settings: ['height' => 720, 'height_mobile' => 600], image: self::WIDE, look: 'celebration');

        $this->migration()->up();

        $this->assertSame(640, $section->fresh()->settings['height_mobile']);
        $this->assertArrayNotHasKey('image_mobile', $slide->fresh()->settings);
        $this->assertSame('/storage/own-phone.webp', $ownPhone->fresh()->settings['image_mobile']);
        $this->assertSame(600, $elsewhere->fresh()->settings['height_mobile']);
        $this->assertSame(3, (int) $version->fresh()->revision);
    }

    public function test_the_ornament_of_the_quiet_theme_stands_in_the_middle(): void
    {
        $version = $this->version(look: 'pure_ivory');
        $shipped = $this->section(version: $version, type: 'divider', settings: ['style' => 'ornament', 'tone' => 'accent', 'length' => 30, 'alignment' => 'start']);
        $chosen = $this->section(version: $version, type: 'divider', settings: ['style' => 'ornament', 'tone' => 'accent', 'length' => 30, 'alignment' => 'end']);

        $this->migration()->up();

        $this->assertSame('center', $shipped->fresh()->settings['alignment']);
        $this->assertSame('end', $chosen->fresh()->settings['alignment']);
    }

    public function test_the_ready_made_themes_say_the_same_as_the_mended_copies(): void
    {
        [, $opening, $slides] = StarterDefinitions::theme('forest')['home'][0];
        $ornament = collect(StarterDefinitions::theme('pure_ivory')['home'])->firstWhere(0, 'divider');

        $this->assertSame(500, $opening['height_mobile']);
        $this->assertSame(['photo' => 'fragrance', 'cut' => 'phone'], $slides[0][1]['image_mobile']);
        $this->assertSame('center', $ornament[1]['alignment']);
    }

    private function migration(): Migration
    {
        return require base_path('database/migrations/2027_05_05_100000_mend_two_openings_of_the_ready_made_themes.php');
    }

    /** @return array{ThemeVersion, ThemeSection, ThemeBlock} */
    private function opening(array $settings, string $image, array $more = [], string $look = 'forest'): array
    {
        $version = $this->version(look: $look);
        $section = $this->section(version: $version, type: 'hero_banner', settings: ['hero_style' => 'immersive'] + $settings);
        $slide = ThemeBlock::query()->create(['theme_section_id' => $section->id, 'type' => 'slide', 'sort_order' => 1, 'settings' => ['image' => $image, 'title' => 'Words of the shop'] + $more]);

        return [$version, $section, $slide];
    }

    private function version(string $look): ThemeVersion
    {
        $theme = $this->giveTheme(name: "Theme {$look} " . Theme::query()->count());

        return ThemeVersion::query()->create([
            'theme_id' => $theme->id, 'label' => $look, 'status' => ThemeVersion::STATUS_PUBLISHED, 'published_at' => now(), 'revision' => 3, 'checksum' => 'before',
            'settings' => ['experience' => ['preset' => $look]],
        ]);
    }

    private function section(ThemeVersion $version, string $type, array $settings): ThemeSection
    {
        return ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => $type, 'sort_order' => 1, 'settings' => $settings]);
    }
}
