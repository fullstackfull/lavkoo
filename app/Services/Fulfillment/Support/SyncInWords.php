<?php

namespace App\Services\Fulfillment\Support;

use App\Services\Fulfillment\ProviderSyncService;

/** What a run of {@see ProviderSyncService} did, for the person who pressed the button. */
final class SyncInWords
{
    /** @param array<string, mixed> $result of one task */
    public static function of(array $result): string
    {
        return ($result['ok'] ?? false) ? self::whatItBrought($result) : self::whyItDidNotRun((string) ($result['error'] ?? ''));
    }

    /** @param array<string, mixed> $result */
    private static function whatItBrought(array $result): string
    {
        $counts = array_filter($result['stats'] ?? ['total' => $result['count'] ?? 0], 'is_numeric');

        return sideBySide(array_map(static fn (string $name, int|float|string $count): string => translate('sync_count_' . $name) . ': ' . $count, array_keys($counts), $counts));
    }

    private static function whyItDidNotRun(string $error): string
    {
        return str_starts_with($error, 'switched_off:') ? translate('this_sync_is_switched_off_in_the_settings_of_this_provider') : $error;
    }
}
