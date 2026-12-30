<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\Experience\ExperienceStyles;
use App\Services\Theme\Starters\StarterDefinitions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * In the frame that fills the screen the words are white and a shade lies between them and the picture, as strong as the theme says. "Celebration" stands on a pale picture and
 * said nothing, so its first words were written white on almost white.
 */
final class TheFirstWordsOfAReadyThemeAreReadOverItsPictureTest extends TestCase
{
    /** The small line above the heading is read at this; the heading itself would be content with less. */
    private const READ = 4.5;

    /** How strong the shade is behind words in the middle, for each part of the strength the theme asks for: `on-the-picture` in resources/assets/lavkoo/areas/home.scss. */
    private const IN_THE_MIDDLE = 1.2;

    /** @return array<string, array{string}> */
    public static function starters(): array
    {
        $starters = [...array_keys(ExperiencePresets::all()), ...StarterDefinitions::SHOPS];

        return array_combine($starters, array_map(static fn (string $starter): array => [$starter], $starters));
    }

    #[DataProvider('starters')]
    public function test_white_words_stand_on_a_shade_they_can_be_read_on(string $starter): void
    {
        $theme = StarterDefinitions::theme($starter);
        $shade = $this->shadeOf(look: $theme['look']);
        $unread = [];

        foreach ($theme['home'] as $section) {
            if (($section[0] ?? null) !== 'hero_banner' || ($section[1]['hero_style'] ?? null) !== 'immersive') {
                continue;
            }
            foreach ($section[2] as [, $slide]) {
                $strength = min(100, (int) round(($slide['overlay'] ?? 35) * self::IN_THE_MIDDLE));
                $worst = min(array_map(
                    static fn (string $point): float => (new ExperienceContrast())->ratio(ExperienceContrast::LIGHT_INK, ExperienceStyles::mix(over: $point, color: $shade, share: $strength)),
                    $this->pointsBehindTheWordsOf(picture: $slide['image']['picture']),
                ));
                if ($worst < self::READ) {
                    $unread[] = "{$slide['title']['en']}: " . round($worst, 2);
                }
            }
        }

        $this->assertSame([], $unread);
    }

    private function shadeOf(string $look): string
    {
        $css = ExperienceStyles::css((new ExperienceResolver())->resolve(own: ['preset' => $look]));
        $this->assertSame(1, preg_match('/--lk-evening-ink:(#[0-9A-Fa-f]{6})/', $css, $found));

        return $found[1];
    }

    /** @return array<int, string> */
    private function pointsBehindTheWordsOf(string $picture): array
    {
        $drawn = imagecreatefromwebp(public_path("assets/lavkoo/placeholders/{$picture}.webp"));
        [$width, $height, $points] = [imagesx($drawn), imagesy($drawn), []];
        foreach (range(33, 67, 2) as $across) {
            foreach (range(30, 65, 5) as $down) {
                $points[] = sprintf('#%06X', imagecolorat($drawn, intdiv($width * $across, 100), intdiv($height * $down, 100)) & 0xFFFFFF);
            }
        }

        return $points;
    }
}
