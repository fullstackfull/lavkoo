<?php

namespace App\Services\Monitoring;

/** The head of the machine house in the language of the reader. The page writes it once and its script puts the same sentences in their place again. */
final class PulseInWords
{
    /**
     * @param  array<string, mixed>  $pulse
     * @return array<string, string>
     */
    public static function of(array $pulse): array
    {
        $status = $pulse['status'] ?? 'unknown';
        $coverage = $pulse['coverage'] ?? ['measured' => 0, 'total' => 0];
        $self = $pulse['self'] ?? [];

        return [
            'status' => match ($status) {
                'healthy' => translate('the_platform_runs_well'),
                'degraded' => translate('the_platform_is_slowed_down'),
                'critical' => translate('the_platform_needs_you_now'),
                'maintenance' => translate('the_shop_is_in_maintenance'),
                default => translate('how_the_platform_is_cannot_be_said_now'),
            },
            'score' => $pulse['score'] === null || $status === 'unknown' ? '?' : (string) $pulse['score'],
            'coverage' => strtr(translate(':measured_of_:total_signals_are_measured'), [':measured' => $coverage['measured'], ':total' => $coverage['total']]),
            'self-collection' => ($self['collection_enabled'] ?? false) ? translate('the_measuring_is_on') : translate('the_measuring_is_off'),
            'self-gauges' => self::last(name: translate('the_last_reading_of_the_machine'), reading: $self['gauges'] ?? null),
            'self-requests' => self::last(name: translate('the_last_request_that_was_counted'), reading: $self['requests'] ?? null),
        ];
    }

    private static function last(string $name, ?array $reading): string
    {
        return $name . ': ' . (InWords::ago(seconds: $reading['age_seconds'] ?? null) ?? translate('never'));
    }
}
