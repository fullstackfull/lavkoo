<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Studio\PictureTones;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The ground of the words over a photograph takes the photograph's own colour. Whatever that colour is, the words on it can be read, and no page asks another computer for it. */
class ThePicturesToneCarriesItsWordsTest extends TestCase
{
    private const NIGHT = '/assets/lavkoo/beauty/fragrance-phone-1080x1350.webp';

    private const DAY = '/assets/lavkoo/beauty/skincare-phone-1080x1350.webp';

    /** @return  array<string, array{string}> */
    public static function pictures(): array
    {
        return ['a dark photograph' => [self::NIGHT], 'a pale photograph' => [self::DAY]];
    }

    #[DataProvider('pictures')]
    public function test_the_words_are_read_on_every_edge(string $picture): void
    {
        foreach (PictureTones::EDGES as $edge) {
            [$ground, $ink] = $this->colours($this->tones()->style(address: $picture, edge: $edge));
            $this->assertGreaterThanOrEqual(5.5, app(ExperienceContrast::class)->ratio($ink, $ground), "{$edge}: {$ink} on {$ground}");
        }
    }

    public function test_a_colour_nobody_chose_gives_way_on_a_pale_photograph_and_a_chosen_one_stays(): void
    {
        [, $unchosen] = $this->colours($this->tones()->styleUnder(ink: '#ffffff', address: self::DAY, edge: 'bottom'));
        $this->assertSame(ExperienceContrast::DARK_INK, $unchosen);
        [, $onTheNight] = $this->colours($this->tones()->styleUnder(ink: '#ffffff', address: self::NIGHT, edge: 'bottom'));
        $this->assertSame('#ffffff', strtolower($onTheNight));

        $this->assertStringContainsString('--lk-said:#fdf0d5;', $this->tones()->styleUnder(ink: '#fdf0d5', address: self::DAY, edge: 'bottom'), 'the letters are what the merchant chose');
    }

    public function test_a_picture_that_is_not_on_this_computer_has_no_tone(): void
    {
        foreach (['https://example.com/shop/banner.webp', '/assets/../.env', '/none.png', '', null] as $address) {
            $this->assertSame([], $this->tones()->of($address), (string) $address);
            $this->assertSame('', $this->tones()->style(address: $address, edge: 'top'));
        }
    }

    private function tones(): PictureTones
    {
        return app(PictureTones::class);
    }

    /** @return  array{string, string} the ground and the ink */
    private function colours(string $style): array
    {
        preg_match('/--lk-foot:(#[0-9a-f]{6})/i', $style, $ground);
        preg_match('/--lk-said:(#[0-9a-f]{6})/i', $style, $ink);

        return [$ground[1] ?? '', $ink[1] ?? ''];
    }
}
