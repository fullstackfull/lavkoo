<?php

namespace App\Services\Theme\Experience;

/** Whether the words of a look can be read (WCAG 2.2 AA): on its plain surfaces, and through its glass over whatever may pass behind. */
final class ExperienceContrast
{
    public const TEXT = 4.5;

    public const GRAPHICS = 3.0;

    /** Written on, by what is written, and the least they may differ by. */
    private const PAIRS = [
        ['text', 'background', self::TEXT], ['text', 'surface', self::TEXT], ['text', 'surface_alt', self::TEXT], ['muted_text', 'background', self::TEXT],
        ['muted_text', 'surface', self::TEXT], ['on_primary', 'primary', self::TEXT], ['on_accent', 'accent', self::TEXT], ['primary', 'background', self::GRAPHICS],
        ['error', 'surface', self::TEXT], ['success', 'surface', self::TEXT], ['warning', 'surface', self::TEXT],
    ];

    /** How bright the page behind the glass of each mode may be: the dark pane dims what is behind it before it is drawn over it. */
    public const DARK_PANE_BRIGHTNESS = 48;

    /**
     * @param  array<string, mixed>  $experience
     * @return array<int, array{mode: string, foreground: string, background: string, ratio: float, needed: float}>
     */
    public function failures(array $experience): array
    {
        $failures = [];

        foreach (['light', 'dark'] as $mode) {
            foreach (self::PAIRS as [$foreground, $background, $needed]) {
                $ratio = $this->ratio($experience[$mode][$foreground], $experience[$mode][$background]);
                if ($ratio < $needed) {
                    $failures[] = ['mode' => $mode, 'foreground' => $foreground, 'background' => $background, 'ratio' => round($ratio, 2), 'needed' => $needed];
                }
            }
        }

        return $failures;
    }

    /**
     * The modes in which the text of a glass pane can be lost over the worst photo behind it, each with the least opacity that would keep it.
     *
     * @param  array<string, mixed>  $experience
     * @return array<string, int>
     */
    public function glassIsTooClearIn(array $experience): array
    {
        if (!$experience['glass']['enabled']) {
            return [];
        }

        $needed = [];
        foreach (['light', 'dark'] as $mode) {
            $least = $this->leastOpacity(palette: $experience[$mode], mode: $mode);
            if ($experience['glass']['opacity'] < $least) {
                $needed[$mode] = $least;
            }
        }

        return $needed;
    }

    /** The lowest opacity, in percent, at which the text stays readable whatever is behind: a black photo behind light glass, a white one behind dark glass. */
    public function leastOpacity(array $palette, string $mode): int
    {
        $behind = $mode === 'dark' ? str_repeat(dechex((int) round(255 * self::DARK_PANE_BRIGHTNESS / 100)), 3) : '000000';

        for ($opacity = 20; $opacity < 100; $opacity++) {
            if ($this->ratio($palette['text'], $this->over($palette['surface'], '#' . $behind, $opacity / 100)) >= self::TEXT) {
                return $opacity;
            }
        }

        return 100;
    }

    public function ratio(string $one, string $other): float
    {
        $first = $this->luminance($one);
        $second = $this->luminance($other);

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    private function over(string $top, string $bottom, float $opacity): string
    {
        $mixed = array_map(static fn (int $above, int $below): int => (int) round($above * $opacity + $below * (1 - $opacity)), $this->channels($top), $this->channels($bottom));

        return vsprintf('#%02X%02X%02X', $mixed);
    }

    private function luminance(string $hex): float
    {
        [$red, $green, $blue] = array_map(static function (int $channel): float {
            $part = $channel / 255;

            return $part <= 0.04045 ? $part / 12.92 : (($part + 0.055) / 1.055) ** 2.4;
        }, $this->channels($hex));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /** @return array<int, int> */
    private function channels(string $hex): array
    {
        return array_map(hexdec(...), str_split(ltrim($hex, '#'), 2));
    }
}
