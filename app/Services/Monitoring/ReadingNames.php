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
}
