<?php

namespace App\Services\Theme\Experience;

/** What each level of movement allows. The customer app holds the same table and is tested against the published contract. */
final class ExperienceMotion
{
    /** `time` and `distance` multiply what the theme chose; `continuous` is anything that keeps moving on its own. */
    public const LEVELS = [
        'off' => ['time' => 0, 'distance' => 0, 'stagger' => false, 'shared_images' => false, 'continuous' => false],
        'subtle' => ['time' => 60, 'distance' => 35, 'stagger' => false, 'shared_images' => false, 'continuous' => false],
        'elegant' => ['time' => 100, 'distance' => 100, 'stagger' => true, 'shared_images' => true, 'continuous' => false],
        'enhanced' => ['time' => 120, 'distance' => 150, 'stagger' => true, 'shared_images' => true, 'continuous' => true],
    ];

    /**
     * The milliseconds and pixels a surface animates with, once the level and the speed have had their say.
     *
     * @param  array<string, mixed>  $motion
     * @return array{duration: int, distance: int, stagger: int, delay: int}
     */
    public static function measured(array $motion): array
    {
        $level = self::LEVELS[$motion['level']] ?? self::LEVELS['off'];
        $duration = (int) round($motion['duration'] * $level['time'] / 100 * 100 / max(1, $motion['speed']));

        return [
            'duration' => $duration,
            'distance' => (int) round($motion['distance'] * $level['distance'] / 100),
            'stagger' => $level['stagger'] ? $motion['stagger'] : 0,
            'delay' => $duration === 0 ? 0 : $motion['delay'],
        ];
    }
}
