<?php

namespace App\Services\Monitoring;

/** What a reading is called. The names come from the collectors and panels of the monitoring, a closed list; `disk@vda` is a reading of one part. */
final class ReadingNames
{
    public static function of(string $name): string
    {
        [$reading, $part] = explode('@', $name . '@');

        return trim(translate('reading_' . $reading) . ' ' . $part);
    }

    /** An address of the shop as it was asked for; one that no page answers is written without the mark it is counted under. */
    public static function address(string $route): string
    {
        return str_starts_with($route, '__unmatched__') ? (substr($route, strlen('__unmatched__')) ?: '/') : ($route === '__other__' ? translate('all_other_addresses') : $route);
    }
}
