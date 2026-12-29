<?php

namespace App\Services\Monitoring;

use Illuminate\Support\Str;

/** A rule of the alarms as a sentence a person can check: what is watched, from where it rings, and how long it has to last. */
final class AlarmsInWords
{
    /** The names the shipped rules are stored under. A rule that somebody named keeps its name. */
    private const NAMES = [
        'Server error rate is high' => 'alarm_many_requests_fail',
        'Pages are slow for the slowest 5% of visitors' => 'alarm_the_pages_are_slow',
        'CPU is saturated' => 'alarm_the_processor_is_overrun',
        'Memory is nearly exhausted' => 'alarm_the_memory_is_almost_full',
        'The disk is filling up' => 'alarm_the_disk_is_filling_up',
        'The queue is not being drained' => 'alarm_the_queue_is_not_worked_off',
        'The database is responding slowly' => 'alarm_the_database_answers_slowly',
        'Scheduled tasks are not running' => 'alarm_the_planned_tasks_do_not_run',
        'A health check is failing' => 'alarm_a_check_fails',
    ];

    /** What the shipped rules say about themselves, as they were stored. A sentence somebody wrote stays as it was written. */
    private const ABOUT = [
        'The share of requests returning 5xx, measured per minute.' => 'alarm_about_the_failed_requests',
        'The 95th percentile response time, interpolated from the latency histogram.' => 'alarm_about_the_slow_pages',
        'Sustained CPU usage across all cores.' => 'alarm_about_the_processor',
        'Memory in use, excluding reclaimable cache.' => 'alarm_about_the_memory',
        'A full disk takes the database down with it, and it fills slowly enough to be caught.' => 'alarm_about_the_disk',
        'How long the oldest waiting job has been waiting — the honest measure of a stalled worker.' => 'alarm_about_the_queue',
        'Round trip for select 1: connection health with no query in the way.' => 'alarm_about_the_database',
        'Minutes since the scheduler last ran. Rollups, reminders and cleanup all stop when this climbs.' => 'alarm_about_the_planned_tasks',
        'Any component probe that has been reporting down for five minutes.' => 'alarm_about_the_checks',
    ];

    /** @var array<string, array{0: string, 1: string}> metric => the word for it, and the unit it is counted in */
    public const WATCHED = [
        'http.error_rate' => ['watched_share_of_failed_requests', '%'],
        'http.p95_ms' => ['watched_wait_of_the_slowest_visitors', 'ms'],
        'server.cpu.usage_pct' => ['watched_work_of_the_processor', '%'],
        'server.memory.used_pct' => ['watched_filling_of_the_memory', '%'],
        'server.disk.used_pct' => ['watched_filling_of_the_disk', '%'],
        'queue.oldest_wait_seconds' => ['watched_wait_of_the_first_in_the_queue', 'seconds'],
        'db.latency_ms' => ['watched_time_the_database_needs', 'ms'],
        'scheduler.last_run_age_minutes' => ['watched_time_since_the_last_planned_task', 'minutes'],
        'check.up' => ['watched_success_of_the_checks', ''],
    ];

    /** @var array<string, string> the key of a rule that came with the shop => what it measures; an incident keeps only the key */
    private const MEASURED_BY = [
        'cpu.usage' => 'server.cpu.usage_pct',
        'memory.used' => 'server.memory.used_pct',
        'disk.used' => 'server.disk.used_pct',
        'queue.oldest_wait' => 'queue.oldest_wait_seconds',
        'db.latency' => 'db.latency_ms',
        'scheduler.late' => 'scheduler.last_run_age_minutes',
        'check.availability' => 'check.up',
    ];

    public static function name(string $name): string
    {
        return isset(self::NAMES[$name]) ? translate(self::NAMES[$name]) : $name;
    }

    /** What stands under a rule or under an event of one. A sentence of this build is said in the language of the reader, what somebody wrote by hand stays as it was written. */
    public static function about(?string $description): ?string
    {
        if (preg_match('/^First signal: (.+)$/', (string) $description, $first)) {
            return strtr(translate('the_first_rule_to_ring_was_:rule'), [':rule' => $first[1]]);
        }
        if (preg_match('/^([a-z][\w.]+) (>=?|<=?|==) (-?[\d.]+)$/', (string) $description, $limit)) {
            return Str::ucfirst(self::watched(metric: $limit[1])) . ' ' . self::beyond(metric: $limit[1], operator: $limit[2], limit: $limit[3]);
        }

        return isset(self::ABOUT[$description]) ? translate(self::ABOUT[$description]) : $description;
    }

    /** What the bell of a rule stands for: the trouble while it rings, and what it listens to while it does not. @param  array<string, mixed>  $rule */
    public static function bell(array $rule): string
    {
        $isRinging = in_array($rule['state'], ['critical', 'warning', 'pending'], true);

        return $isRinging || !isset(self::WATCHED[$rule['metric']]) || !isset(self::NAMES[$rule['name']]) ? self::name(name: $rule['name']) : Str::ucfirst(self::watched(metric: $rule['metric']));
    }

    /** A title of the event log or of an incident: "The disk is filling up — critical", "3 signals: CPU is saturated". @return array{0: string, 1: ?string} the name, and what became of it */
    public static function title(string $title): array
    {
        $title = (string) preg_replace('/^(\d+ signals: )+/', '', $title);
        if (preg_match('/^(.*) — (critical|warning|recovered)$/u', $title, $parts)) {
            return [self::name(name: $parts[1]), $parts[2]];
        }

        return [self::name(name: $title), null];
    }

    public static function watched(string $metric): string
    {
        $metric = self::MEASURED_BY[$metric] ?? $metric;

        return isset(self::WATCHED[$metric]) ? translate(self::WATCHED[$metric][0]) : $metric;
    }

    /** A limit or a reading of this metric with its unit: 90%, 2 seconds, 15 minutes. */
    public static function amount(string $metric, int|float|string|null $value): ?string
    {
        return $value === null || !is_numeric($value) ? null : InWords::reads(metric: Metric::of(value: $value + 0, source: '', unit: self::unit(metric: $metric)));
    }

    /** From where it rings: "above 90%", "below 1". */
    public static function beyond(string $metric, string $operator, int|float|string|null $limit): ?string
    {
        $said = self::amount(metric: $metric, value: $limit);

        return $said === null ? null : strtr(lcfirst(translate(match ($operator) {
            '>=' => 'is_:limit_or_more',
            '<' => 'is_below_:limit',
            '<=' => 'is_:limit_or_less',
            '==' => 'is_exactly_:limit',
            default => 'is_above_:limit',
        })), [':limit' => $said]);
    }

    /** @param  array<string, mixed>  $rule  a rule as AlertsPanel presents it */
    public static function sentence(array $rule): string
    {
        $lasts = (int) $rule['for_seconds'] > 0 ? InWords::lasting(seconds: $rule['for_seconds']) : null;
        if ($rule['metric'] === 'check.up' && $rule['operator'] === '<') {
            return $lasts === null ? translate('rings_when_a_check_fails') : strtr(translate('rings_when_a_check_fails_for_:time'), [':time' => $lasts]);
        }

        return strtr(translate($lasts === null ? 'rings_when_:what_:beyond' : 'rings_when_:what_:beyond_for_:time'), [
            ':what' => lcfirst(self::watched(metric: $rule['metric'])) . ($rule['label'] === '' ? '' : ' ' . $rule['label']),
            ':beyond' => self::beyond(metric: $rule['metric'], operator: $rule['operator'], limit: $rule['critical_threshold'] ?? $rule['warning_threshold']) ?? '',
            ':time' => $lasts ?? '',
        ]);
    }

    private static function unit(string $metric): ?string
    {
        return self::WATCHED[self::MEASURED_BY[$metric] ?? $metric][1] ?? match (true) {
            str_ends_with($metric, '_pct'), str_ends_with($metric, '_rate') => '%',
            str_ends_with($metric, '_ms') => 'ms',
            str_ends_with($metric, '_seconds') => 'seconds',
            str_ends_with($metric, '_minutes') => 'minutes',
            str_ends_with($metric, '_bytes') => 'bytes',
            default => null,
        };
    }
}
