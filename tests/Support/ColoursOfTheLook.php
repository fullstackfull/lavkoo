<?php

namespace Tests\Support;

/**
 * The colours a look is drawn with by day and by night, and how well one is read on another (WCAG 2.2).
 *
 * It reads the tokens as they are written (`#hex`, `rgb()`, `var()`, `color-mix()`, a gradient), so a shop that is painted in other colours measures its own.
 */
final class ColoursOfTheLook
{
    public const TEXT = 4.5;

    public const MARK = 3.0;

    /** @param  array<string, array<string, string>>  $lights  what each light calls a colour: light => token => as it is written */
    private function __construct(private readonly array $lights)
    {
    }

    /** The two lights of the panels, out of `_tokens.scss`. */
    public static function ofThePanels(string $tokens): self
    {
        $written = (string) preg_replace('~(?<!:)//.*$~m', '', $tokens);
        preg_match_all('/@mixin ([\w-]+) \{(.*?)^\}/ms', $written, $mixins, PREG_SET_ORDER);
        $blocks = array_column($mixins, 2, 1);
        $lights = [];
        foreach (['day', 'night'] as $light) {
            $block = (string) preg_replace_callback('/@include ([\w-]+);/', static fn (array $asked): string => $blocks[$asked[1]], $blocks[$light]);
            $lights[$light] = self::declared($block);
        }

        return new self($lights);
    }

    /** The two lights of the website, out of what the look writes into its head. */
    public static function ofTheSite(string $css): self
    {
        $lights = [];
        foreach (['day' => 'html[data-lk-mode=light]', 'night' => 'html[data-lk-mode=dark]', 'brand' => 'body.lk [data-lk-scheme=brand]'] as $light => $selector) {
            preg_match('/' . preg_quote($selector, '/') . '\{([^}]*)\}/', $css, $rule);
            $lights[$light] = self::declared($rule[1] ?? '');
        }

        return new self($lights);
    }

    /**
     * How well a colour is read where it stands, at its worst.
     *
     * @param  string  $ink  a colour as a sheet writes it, such as `var(--p-muted)`
     * @param  string  $ground  what it is written on; several laid over each other are parted by ` over `, the lowest last
     * @param  float  $faded  the opacity the words are drawn at
     */
    public function read(string $ink, string $ground, string $light, float $faded = 1.0): float
    {
        $worst = INF;
        foreach ($this->grounds(explode(' over ', $ground), $light) as $below) {
            foreach ($this->colours($ink, $light) as $above) {
                $above[3] *= $faded;
                $worst = min($worst, self::ratio(self::laid($above, $below), $below));
            }
        }

        return $worst;
    }

    /** How far two colours lie from each other for the eye (OKLab); a tenth is told apart at a glance. */
    public function apart(string $one, string $other, string $light): float
    {
        [$first, $second] = [self::lab($this->colours($one, $light)[0]), self::lab($this->colours($other, $light)[0])];

        return sqrt(array_sum(array_map(static fn (float $x, float $y): float => ($x - $y) ** 2, $first, $second)));
    }

    /** @return array<string, string> */
    private static function declared(string $block): array
    {
        preg_match_all('/(--[a-z0-9-]+):\s*([^;]+)(?:;|$)/', $block, $found, PREG_SET_ORDER);

        return array_column($found, 2, 1);
    }

    /**
     * @param  list<string>  $layers
     * @return list<array{0: float, 1: float, 2: float, 3: float}>
     */
    private function grounds(array $layers, string $light): array
    {
        $grounds = $this->colours((string) array_pop($layers), $light);
        while ($layers !== []) {
            $above = $this->colours((string) array_pop($layers), $light);
            $grounds = array_merge(...array_map(static fn (array $over): array => array_map(static fn (array $below): array => self::laid($over, $below), $grounds), $above));
        }

        return $grounds;
    }

    /** @return non-empty-list<array{0: float, 1: float, 2: float, 3: float}>  one colour, or every fall of a gradient */
    private function colours(string $written, string $light): array
    {
        $written = trim($written);
        if (preg_match('/^var\((--[a-z0-9-]+)(?:,\s*(.+))?\)$/s', $written, $asked) === 1) {
            return $this->colours($this->lights[$light][$asked[1]] ?? $asked[2] ?? throw new \LogicException("nothing is called {$asked[1]} by {$light}"), $light);
        }
        if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $written, $hex) === 1) {
            $hex = strlen($hex[1]) === 3 ? preg_replace('/./', '$0$0', $hex[1]) : $hex[1];

            return [[...array_map(static fn (string $part): float => (float) hexdec($part), str_split($hex, 2)), 1.0]];
        }
        if ($written === 'transparent') {
            return [[0.0, 0.0, 0.0, 0.0]];
        }
        if (preg_match('/^rgba?\(([^)]+)\)$/', $written, $parts) === 1) {
            $parts = array_map('floatval', preg_split('~[\s,/]+~', trim($parts[1])));

            return [[$parts[0], $parts[1], $parts[2], $parts[3] ?? 1.0]];
        }
        if (preg_match('/^color-mix\(in srgb,\s*(.+)\s([\d.]+)%,\s*(.+)\)$/s', $written, $mix) === 1) {
            return [self::mixed($this->colours($mix[1], $light)[0], $this->colours($mix[3], $light)[0], (float) $mix[2] / 100)];
        }
        if (preg_match_all('/#[0-9a-f]{6}\b|#[0-9a-f]{3}\b|rgba?\([^)]+\)/i', $written, $falls) > 0 && str_contains($written, 'gradient(')) {
            return array_merge(...array_map(fn (string $fall): array => $this->colours($fall, $light), $falls[0]));
        }

        throw new \LogicException("not a colour: {$written}");
    }

    private static function mixed(array $one, array $other, float $share): array
    {
        $alpha = $one[3] * $share + $other[3] * (1 - $share);

        return [...array_map(static fn (int $i): float => $alpha > 0 ? ($one[$i] * $one[3] * $share + $other[$i] * $other[3] * (1 - $share)) / $alpha : 0.0, [0, 1, 2]), $alpha];
    }

    private static function laid(array $above, array $below): array
    {
        return [...array_map(static fn (int $i): float => $above[$i] * $above[3] + $below[$i] * (1 - $above[3]), [0, 1, 2]), 1.0];
    }

    private static function ratio(array $one, array $other): float
    {
        [$first, $second] = array_map(static function (array $colour): float {
            [$red, $green, $blue] = self::unbent($colour);

            return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue + 0.05;
        }, [$one, $other]);

        return max($first, $second) / min($first, $second);
    }

    private static function unbent(array $colour): array
    {
        return array_map(static fn (float $value): float => $value / 255 <= 0.04045 ? $value / 255 / 12.92 : (($value / 255 + 0.055) / 1.055) ** 2.4, array_slice($colour, 0, 3));
    }

    private static function lab(array $colour): array
    {
        [$r, $g, $b] = self::unbent($colour);
        [$x, $y, $z] = array_map(static fn (float $value): float => $value ** (1 / 3), [
            0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b, 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b, 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b,
        ]);

        return [0.2104542553 * $x + 0.7936177850 * $y - 0.0040720468 * $z, 1.9779984951 * $x - 2.4285922050 * $y + 0.4505937099 * $z, 0.0259040371 * $x + 0.7827717662 * $y - 0.8086757660 * $z];
    }
}
