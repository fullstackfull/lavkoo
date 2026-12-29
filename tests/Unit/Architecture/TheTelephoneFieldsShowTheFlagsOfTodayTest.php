<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The country of a telephone number is chosen by its flag, and the flags are cut out of one wide sheet. Three copies of the field are served (the panels',
 * the older panels' and the shop's), and they disagreed: two showed the flag Syria had before December 2024, and the third had today's flag only in the sheet
 * of an ordinary screen, so that a telephone, which asks for the sheet of twice the density, was given the small one and drew every flag blurred.
 */
final class TheTelephoneFieldsShowTheFlagsOfTodayTest extends TestCase
{
    private const FIELDS = ['backend/libs', 'back-end/plugins', 'front-end/plugin'];

    /** Where intlTelInput.css finds Syria: 4845 to the right in the sheet of an ordinary screen, 20 wide and 14 high. */
    private const SYRIA = ['left' => 4845, 'width' => 20, 'height' => 14];

    public static function sheets(): iterable
    {
        foreach (self::FIELDS as $field) {
            yield "$field, an ordinary screen" => [$field, 'flags.png', 1];
            yield "$field, a screen of twice the density" => [$field, 'flags@2x.png', 2];
        }
    }

    #[DataProvider('sheets')]
    public function test_a_sheet_is_as_sharp_as_the_screen_and_shows_todays_flag(string $field, string $sheet, int $density): void
    {
        $file = dirname(__DIR__, 3) . "/public/assets/$field/intl-tel-input/img/$sheet";
        $picture = imagecreatefromstring((string) file_get_contents($file));

        $this->assertSame([5762 * $density, 15 * $density], [imagesx($picture), imagesy($picture)]);

        $across = fn (float $part): int => (int) ((self::SYRIA['left'] + self::SYRIA['width'] * $part) * $density);
        $down = fn (float $part): int => (int) (self::SYRIA['height'] * $part * $density);
        $colour = fn (float $x, float $y): array => array_values(array_slice(imagecolorsforindex($picture, imagecolorat($picture, $across($x), $down($y))), 0, 3));

        $this->assertEqualsWithDelta([0, 122, 61], $colour(0.1, 0.1), 12, 'the upper stripe is green');
        $this->assertEqualsWithDelta([255, 255, 255], $colour(0.05, 0.5), 12, 'the stripe between them is white');
        $this->assertEqualsWithDelta([0, 0, 0], $colour(0.1, 0.9), 12, 'the lower stripe is black');
        foreach ([0.27, 0.52, 0.77] as $star) {
            [$red, $green, $blue] = $colour($star, 0.52);
            $this->assertTrue($red > $green + 60 && $red > $blue + 60, 'there are three red stars');
        }
    }
}
