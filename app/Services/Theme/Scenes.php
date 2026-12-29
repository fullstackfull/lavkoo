<?php

namespace App\Services\Theme;

use InvalidArgumentException;

/**
 * The shop's own pictures of things that happen in it: a parcel being packed, an empty bag, the two rings of the name.
 *
 * They are drawn by scripts/art and lie in public/assets/lavkoo/scenes. One that moves is a strip of frames from left to right; `rounds` says how often it plays when it
 * is seen, after which it stands still on its last frame.
 */
final class Scenes
{
    private const STILL = ['frames' => 1, 'seconds' => 0, 'rounds' => 1, 'width' => 480, 'height' => 480];

    private const STILLS = [
        'bag_empty', 'bag_full', 'bell', 'bottle_empty', 'bottle_full', 'bottle_low', 'candle_out', 'card', 'chat', 'door', 'gift', 'heart', 'hourglass', 'lipstick_chart',
        'lock', 'megaphone', 'parcel', 'parcel_open', 'pin', 'receipt', 'rings', 'rings_apart', 'search_none', 'shelf', 'star', 'ticket', 'van',
    ];

    private const STRIPS = [
        'rings_link' => ['width' => 351, 'height' => 212, 'frames' => 17, 'seconds' => 1.0, 'rounds' => 1],
        'parcel_pack' => ['width' => 256, 'height' => 240, 'frames' => 20, 'seconds' => 1.3, 'rounds' => 1],
        'door_open' => ['width' => 227, 'height' => 240, 'frames' => 18, 'seconds' => 0.9, 'rounds' => 1],
        'sand_turn' => ['width' => 239, 'height' => 240, 'frames' => 18, 'seconds' => 1.8, 'rounds' => 3],
        'van_drive' => ['width' => 333, 'height' => 200, 'frames' => 12, 'seconds' => 0.6, 'rounds' => 6],
        'bottle_level' => ['width' => 112, 'height' => 280, 'frames' => 13, 'seconds' => 0, 'rounds' => 1],
    ];

    /** @return array{file: string, width: int, height: int, frames: int, seconds: int|float, rounds: int} */
    public static function of(string $name): array
    {
        return match (true) {
            isset(self::STRIPS[$name]) => ['file' => "{$name}-strip.webp", ...self::STRIPS[$name]],
            in_array($name, self::STILLS, true) => ['file' => "{$name}.webp", ...self::STILL],
            default => throw new InvalidArgumentException("There is no scene called {$name}."),
        };
    }

    /** @return list<string> */
    public static function names(): array
    {
        return [...array_keys(self::STRIPS), ...self::STILLS];
    }
}
