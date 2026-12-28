<?php

namespace App\Services\Monitoring;

/** What a rule of the monitoring is called. The names are the keys of config/monitoring.php, a closed list. */
final class RulesInWords
{
    /** `thresholds.cpu_warning` is one half of a pair: what is measured, and which of its two limits this is. */
    private const LIMIT = '/^thresholds\.(cpu|db_latency|disk|error_rate|memory|p95|queue_lag|redis_latency)_(warning|critical)(?:_ms|_seconds)?$/';

    /** @return array{measured: string, limit: string}|null */
    public static function pairOf(string $path): ?array
    {
        return preg_match(self::LIMIT, $path, $part) === 1 ? ['measured' => $part[1], 'limit' => $part[2]] : null;
    }

    public static function of(string $path): string
    {
        $pair = self::pairOf(path: $path);

        return $pair === null
            ? translate('rule_' . str_replace('.', '_', $path))
            : translate('limit_' . $pair['measured']) . translate('list_comma') . translate($pair['limit'] === 'warning' ? 'warns_from' : 'in_danger_from');
    }
}
