<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Studio\PictureTones;
use App\Services\Theme\Studio\TileRooms;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The ground of the words over a photograph takes the photograph's own colour. Whatever that colour is, the words on it can be read, and no page asks another computer for it. */
class ThePicturesToneCarriesItsWordsTest extends TestCase
{
    private const NIGHT = '/assets/lavkoo/beauty/fragrance-phone-1080x1350.webp';

    private const DAY = '/assets/lavkoo/beauty/skincare-phone-1080x1350.webp';

    private const GIFTS = '/assets/lavkoo/beauty/gifts-desktop-1920x720.webp';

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

    public function test_a_frame_keeps_the_things_of_a_photograph_and_the_words_leave_them_free(): void
    {
        $things = $this->tones()->things(self::GIFTS);
        $this->assertNotNull($things);
        $this->assertLessThan(50, $things['right'], 'the gifts stand in the left half');
        $this->assertStringContainsString('--lk-at-x:', $this->tones()->focus(self::GIFTS));
        $this->assertStringContainsString('--lk-at-y-sm:', $this->tones()->focus(self::GIFTS, '-sm'));

        $free = $this->tones()->freeSideOf(address: self::GIFTS, section: []);
        $this->assertSame('right', $free['side'] ?? null);
        $this->assertSame('right', $free['edge'] ?? null);
        $this->assertGreaterThanOrEqual(40, $free['share'] ?? 0);

        $this->assertNull($this->tones()->things('/none.png'));
        $this->assertSame('', $this->tones()->focus('/none.png'));
        $this->assertNull($this->tones()->freeSideOf(address: '/none.png', section: []));
        $this->assertFalse($this->tones()->wouldLieUnder(place: 'start', address: '/none.png', section: []));
    }

    /**
     * @param  array<int, string>  $spans
     * @param  array<int, int>  $widths
     */
    #[DataProvider('arrangements')]
    public function test_no_choice_of_sizes_leaves_an_empty_place_in_a_row(array $spans, int $columns, array $widths): void
    {
        $this->assertSame($widths, TileRooms::widths(spans: $spans, columns: $columns));
    }

    /** @return  array<string, array{array<int, string>, int, array<int, int>}> */
    public static function arrangements(): array
    {
        return [
            'full as it is' => [['large', 'small', 'small', 'wide'], TileRooms::WIDE, [2, 1, 1, 2]],
            'one place short' => [['tall', 'wide', 'square', 'small', 'strip'], TileRooms::WIDE, [1, 2, 1, 3, 4]],
            'a lone tile on a phone' => [['square', 'square', 'square'], TileRooms::PHONE, [1, 1, 2]],
            'nothing' => [[], TileRooms::WIDE, []],
        ];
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
