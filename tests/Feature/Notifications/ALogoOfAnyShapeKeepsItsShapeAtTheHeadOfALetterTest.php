<?php

namespace Tests\Feature\Notifications;

use App\Services\Notification\LetterBrand;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The head of a letter gave every logo one height and a greatest width, so a wide logo lost some of its width and none of its height: the name of the shop stood there squeezed. */
final class ALogoOfAnyShapeKeepsItsShapeAtTheHeadOfALetterTest extends TestCase
{
    use SetsAnOperatingRule;

    protected function setUp(): void
    {
        parent::setUp();

        $this->operatingRule(key: 'language', value: []);
    }

    public static function logos(): array
    {
        return [
            'the shape the panel asks for' => [650, 200],
            'a long name on one line' => [1200, 120],
            'a square sign' => [400, 400],
            'a sign that is higher than it is wide' => [300, 480],
            'a small picture' => [90, 30],
        ];
    }

    #[DataProvider('logos')]
    public function test_a_logo_is_made_smaller_and_never_squeezed(int $width, int $height): void
    {
        $logo = $this->logoOfALetter();

        [$drawnWidth, $drawnHeight] = $this->sizeInAMailProgram(logo: $logo, width: $width, height: $height);

        $this->assertEqualsWithDelta($width / $height, $drawnWidth / $drawnHeight, 0.001, "A logo of $width by $height is drawn $drawnWidth wide and $drawnHeight high.");
        $this->assertLessThanOrEqual((float) $logo['height'], $drawnHeight, 'The height the letter names for programs that read no style is the greatest one for all others too.');
        $this->assertLessThanOrEqual(220.0, $drawnWidth, 'The logo is wider than the lamp it stands on.');
    }

    /** @return array{height: string, style: array<string, string>} */
    private function logoOfALetter(): array
    {
        $letter = Blade::render('<x-letter.frame :logo="$logo">Words</x-letter.frame>', ['logo' => LetterBrand::logo()]);
        $this->assertSame(1, preg_match('#<img id="view-mail-logo"[^>]* height="(\d+)"[^>]* style="([^"]*)"#', $letter, $logo));
        $style = [];
        foreach (array_filter(explode(';', $logo[2])) as $rule) {
            [$name, $value] = explode(':', $rule, 2);
            $style[trim($name)] = trim($value);
        }

        return ['height' => $logo[1], 'style' => $style];
    }

    /**
     * What a browser makes of a picture of this size (CSS 2.1, 10.4): a side the style names is that long whatever the other one is, two sides it leaves open shrink together.
     *
     * @return array{float, float}
     */
    private function sizeInAMailProgram(array $logo, int $width, int $height): array
    {
        $style = $logo['style'];
        $greatestWidth = $this->pixels(rule: $style['max-width'] ?? 'none') ?? INF;
        $greatestHeight = $this->pixels(rule: $style['max-height'] ?? 'none') ?? INF;
        $namedWidth = $this->pixels(rule: $style['width'] ?? 'auto');
        $namedHeight = $this->pixels(rule: $style['height'] ?? 'auto');
        if ($namedWidth === null && $namedHeight === null) {
            $shrinks = min(1, $greatestWidth / $width, $greatestHeight / $height);

            return [$width * $shrinks, $height * $shrinks];
        }
        $drawnHeight = min($namedHeight ?? $namedWidth * $height / $width, $greatestHeight);

        return [min($namedWidth ?? $drawnHeight * $width / $height, $greatestWidth), $drawnHeight];
    }

    private function pixels(string $rule): ?float
    {
        return preg_match('/^([\d.]+)px$/', $rule, $length) ? (float) $length[1] : null;
    }
}
