<?php

namespace App\Services\Monitoring;

use App\Services\Monitoring\Support\SeriesReader;

/** What the instruments read, as a person says it: a time in its own unit, an age as "before 5 minutes", a state as a word. */
final class InWords
{
    /** How long ago, or null when it never was. */
    public static function ago(int|float|null $seconds): ?string
    {
        return match (true) {
            $seconds === null => null,
            $seconds < 1 => translate('right_now'),
            default => strtr(translate('it_was_:time_ago'), [':time' => self::lasting(seconds: $seconds)]),
        };
    }

    /** A length of time in the largest unit that still says it: 40 seconds, 12 minutes, 9 hours, 3 days. */
    public static function lasting(int|float $seconds): string
    {
        return match (true) {
            $seconds > 0 && $seconds < 1 => self::took(milliseconds: $seconds * 1000),
            $seconds < 90 => self::counted(of: 'second', count: (int) round($seconds)),
            $seconds < 5400 => self::counted(of: 'minute', count: (int) round($seconds / 60)),
            $seconds < 172800 => self::counted(of: 'hour', count: (int) round($seconds / 3600)),
            default => self::counted(of: 'day', count: (int) round($seconds / 86400)),
        };
    }

    /** How many of something, in a sentence: Arabic says one and two with a word and writes no figure beside them. */
    public static function counted(string $of, int $count): string
    {
        return match ([$of, $count]) {
            ['second', 1] => translate('one_second'),
            ['second', 2] => translate('two_seconds'),
            ['minute', 1] => translate('one_minute'),
            ['minute', 2] => translate('two_minutes'),
            ['hour', 1] => translate('one_hour'),
            ['hour', 2] => translate('two_hours'),
            ['day', 1] => translate('a_single_day'),
            ['day', 2] => translate('two_days'),
            ['time', 1] => self::small(word: 'one_time'),
            ['time', 2] => translate('two_times'),
            ['piece', 1] => translate('one_piece'),
            ['piece', 2] => translate('two_pieces'),
            ['order', 1] => translate('one_order'),
            ['order', 2] => translate('two_orders'),
            default => countOf(of: $of, count: $count),
        };
    }

    /** @return array{0: string, 1: string} the figure of a duration and its unit: 218 milliseconds, 2.4 seconds */
    public static function duration(int|float $milliseconds): array
    {
        return match (true) {
            $milliseconds < 1000 => [self::figure(value: $milliseconds < 10 ? round($milliseconds, 2) : round($milliseconds)), self::small(word: 'unit_milliseconds')],
            $milliseconds < 90000 => [self::figure(value: round($milliseconds / 1000, 1)), self::small(word: 'unit_seconds')],
            default => [self::figure(value: round($milliseconds / 60000, 1)), self::small(word: 'unit_minutes')],
        };
    }

    public static function took(int|float|null $milliseconds): ?string
    {
        return match (true) {
            $milliseconds === null => null,
            $milliseconds > 0 && $milliseconds < .005 => strtr(translate('less_than_:time'), [':time' => '0.01' . "\u{00A0}" . self::small(word: 'unit_milliseconds')]),
            default => implode("\u{00A0}", self::duration(milliseconds: $milliseconds)),
        };
    }

    /** @return array{0: string, 1: string} */
    public static function weight(int|float $bytes): array
    {
        $power = $bytes >= 1 ? min(4, (int) floor(log($bytes, 1024))) : 0;

        return [self::figure(value: round($bytes / 1024 ** $power, $power > 1 ? 1 : 0)), ['B', 'KB', 'MB', 'GB', 'TB'][$power]];
    }

    public static function weighs(int|float|null $bytes): ?string
    {
        return $bytes === null ? null : self::kept(implode("\u{00A0}", self::weight(bytes: $bytes)));
    }

    public static function figure(int|float|null $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return is_int($value) || floor($value) == $value ? number_format($value) : rtrim(rtrim(number_format($value, 2), '0'), '.');
    }

    public static function share(int|float|null $percent): ?string
    {
        return $percent === null ? null : self::kept(self::figure(value: round($percent, abs($percent) < 10 ? 2 : 1)) . '%');
    }

    /** @return array{0: string, 1: ?string} a reading as it stands on the page, and its unit; what is counted is named by the label beside it */
    public static function reading(Metric $metric): array
    {
        if (is_bool($metric->value)) {
            return [$metric->value ? translate('yes') : translate('no'), null];
        }
        if (!is_numeric($metric->value)) {
            return [(string) $metric->value, null];
        }

        $value = $metric->value + 0;
        [$unit, $isAgo] = str_ends_with((string) $metric->unit, ' ago') ? [substr($metric->unit, 0, -4), true] : [(string) $metric->unit, false];
        $seconds = ['seconds' => 1, 's' => 1, 'minutes' => 60, 'min' => 60, 'hours' => 3600, 'h' => 3600, 'days' => 86400][$unit] ?? null;

        return match (true) {
            $seconds !== null => [$isAgo ? self::ago(seconds: $value * $seconds) : self::lasting(seconds: $value * $seconds), null],
            $unit === 'ms' => self::duration(milliseconds: $value),
            $unit === 'bytes' => self::weight(bytes: $value),
            $unit === 'MB' => self::weight(bytes: $value * 1048576),
            $unit === 'bytes/s', $unit === 'kB/s' => (static function () use ($value, $unit): array {
                [$figure, $weight] = self::weight(bytes: $unit === 'kB/s' ? $value * 1024 : $value);

                return [$figure . "\u{00A0}" . $weight, self::small(word: 'in_a_second')];
            })(),
            $unit === '%' => [self::share(percent: $value), null],
            $unit === 'req/min' => [self::figure(value: $value), self::small(word: 'in_a_minute')],
            $unit === 'x cores' => [self::figure(value: $value), self::small(word: 'for_each_core')],
            str_ends_with($unit, '/s') && $unit !== 'MB/s' => [self::figure(value: $value), self::small(word: 'in_a_second')],
            in_array($unit, ['MHz', 'GHz', 'GB', 'TB', 'MB/s', 'W', 'kWh', '°C', 'C'], true) => [self::figure(value: $value), $unit],
            default => [self::figure(value: $value), null],
        };
    }

    /** A reading and its unit in one breath, or why there is none. */
    public static function reads(?Metric $metric): string
    {
        return $metric?->isOk() ? self::kept(implode("\u{00A0}", array_filter(self::reading(metric: $metric), static fn (?string $part): bool => $part !== null))) : self::missing(state: $metric?->state);
    }

    /** A figure with a Latin unit keeps its order inside an Arabic sentence: 107 MB, 3.6%. */
    private static function kept(string $said): string
    {
        return (string) preg_replace('/[\d.,]+(?:\x{00A0}?%|\x{00A0}[KMGT]?B\b)/u', "\u{2066}$0\u{2069}", $said);
    }

    /** A unit stands after its figure, so it does not begin with a capital letter. */
    private static function small(string $word): string
    {
        return lcfirst(translate($word));
    }

    /** @param  string  $range  one of the ranges SeriesReader knows */
    public static function range(string $range): string
    {
        $minutes = app(SeriesReader::class)->window(range: $range)['minutes'];

        return match (true) {
            $range === 'live' => translate('live'),
            $minutes === 60 => translate('1_hour'),
            $minutes < 60 => countOf(of: 'minute', count: $minutes),
            $minutes <= 1440 => countOf(of: 'hour', count: $minutes / 60),
            default => countOf(of: 'day', count: $minutes / 1440),
        };
    }

    /** The chosen time as part of a sentence: "in the last 24 hours". @param  string  $range  one of the ranges SeriesReader knows */
    public static function lately(string $range): string
    {
        return self::inTheLast(minutes: app(SeriesReader::class)->window(range: $range)['minutes']);
    }

    public static function inTheLast(int $minutes): string
    {
        return match (true) {
            $minutes === 60 => translate('in_the_last_hour'),
            $minutes < 60 => strtr(translate('in_the_last_:time'), [':time' => countOf(of: 'minute', count: $minutes)]),
            $minutes <= 1440 => strtr(translate('in_the_last_:time'), [':time' => countOf(of: 'hour', count: $minutes / 60)]),
            default => strtr(translate('in_the_last_:time'), [':time' => countOf(of: 'day', count: $minutes / 1440)]),
        };
    }

    /** Why there is no figure here. */
    public static function missing(?string $state): string
    {
        return match ($state) {
            Metric::NOT_CONFIGURED => translate('its_measuring_is_not_set_up_yet'),
            Metric::NOT_SUPPORTED, 'unavailable' => translate('it_is_not_measured_here'),
            Metric::PERMISSION_DENIED => translate('the_shop_may_not_read_it'),
            Metric::COLLECTOR_OFFLINE, 'stale' => translate('the_measurements_stopped_arriving'),
            Metric::FAILED => translate('it_could_not_be_read'),
            default => translate('nothing_was_written_down_yet'),
        };
    }
}
