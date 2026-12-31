<?php

namespace App\Services\Monitoring\Ingest;

use App\Services\Monitoring\Support\Clock;
use App\Services\Monitoring\Support\MonitoringSettings;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Where in its code the customer app broke, kept in the shop's own store of errors and nowhere else.
 *
 * Off until the owner switches it on in Monitoring -> Settings; the app sends nothing before it was told so, nor for a customer who has not agreed
 * to being measured. The door is public, so the shape is the guard: a kind of error, and places in the code. The words of an error may quote what a
 * customer typed, and there is no field for them; a line that is not a place in the code is not kept.
 */
class AppFaultRecorder
{
    public const SWITCH = 'apps.fault_traces';

    /** What the answer of the app-health door carries while faults are wanted: the app reads it and sends them with its next start. */
    public const HEADER = 'X-App-Faults';

    public const CHANNEL = 'customer_app';

    private const MOST_FAULTS = 5;
    private const MOST_PLACES = 40;
    private const MOST_TIMES = 1000;

    /** New kinds of fault in a day. Past it the door is being played with, or one line says enough. */
    private const MOST_NEW_KINDS = 200;

    private const KIND = '/^[A-Za-z_$][\w$]{0,95}$/';
    private const PLACE = '/^(?<member>[\w$.<>\[\] ]{1,160}) \((?<file>(?:package|dart):[\w.\/-]{1,180}\.dart|dart:[\w.\/-]{1,60})(?::(?<line>\d{1,6}))?(?::\d{1,5})?\)$/';

    public function __construct(private readonly MonitoringSettings $settings)
    {
    }

    public function isWanted(): bool
    {
        return (bool) config('monitoring.enabled', true) && filter_var($this->settings->get(self::SWITCH), FILTER_VALIDATE_BOOLEAN);
    }

    /** @return int how many of the faults were kept */
    public function record(string $platform, ?string $version, mixed $faults): int
    {
        $platform = strtolower(trim($platform));
        if (!is_array($faults) || !in_array($platform, AppHealthRecorder::PLATFORMS, true) || !$this->isWanted()) {
            return 0;
        }

        $version = preg_match('/^[0-9A-Za-z.\-+]{1,32}$/', (string) $version) === 1 ? $version : null;
        $kept = 0;
        foreach (array_slice($faults, 0, self::MOST_FAULTS) as $fault) {
            $read = is_array($fault) ? $this->read(fault: $fault) : null;
            try {
                $kept += $read !== null && $this->keep(fault: $read, platform: $platform, version: $version) ? 1 : 0;
            } catch (\Throwable) {
                // Monitoring never fails the caller.
            }
        }

        return $kept;
    }

    /** @return array{kind: string, times: int, places: list<string>, file: string, line: int|null, member: string}|null */
    private function read(array $fault): ?array
    {
        $kind = $fault['error'] ?? null;
        if (!is_string($kind) || preg_match(self::KIND, $kind) !== 1 || !is_array($fault['trace'] ?? null)) {
            return null;
        }

        $places = [];
        $first = null;
        foreach (array_slice($fault['trace'], 0, self::MOST_PLACES) as $said) {
            if (!is_string($said) || preg_match(self::PLACE, $said, $place) !== 1) {
                continue;
            }
            $places[] = $said;
            $isOfTheApp = !str_starts_with($place['file'], 'dart:') && !str_starts_with($place['file'], 'package:flutter/');
            $first = $first === null || ($isOfTheApp && !$first['isOfTheApp']) ? $place + ['isOfTheApp' => $isOfTheApp] : $first;
        }

        return $first === null ? null : [
            'kind' => $kind,
            'times' => max(1, min(self::MOST_TIMES, is_numeric($fault['times'] ?? null) ? (int) $fault['times'] : 1)),
            'places' => $places,
            'file' => $first['file'],
            'line' => ($first['line'] ?? '') === '' ? null : (int) $first['line'],
            'member' => trim($first['member']),
        ];
    }

    /** The line of the code is no part of what makes two faults the same: the next release moves it. */
    private function keep(array $fault, string $platform, ?string $version): bool
    {
        $groups = fn () => $this->store()->table('monitoring_error_groups');
        $fingerprint = sha1(implode('|', [self::CHANNEL, $fault['kind'], $fault['file'], $fault['member']]));
        $now = Clock::stamp();

        if ($groups()->where('fingerprint', $fingerprint)->doesntExist()) {
            if ($groups()->where('channel', self::CHANNEL)->where('first_seen_at', '>=', Clock::daysAgo(1))->count() >= self::MOST_NEW_KINDS) {
                return false;
            }
            $groups()->insertOrIgnore([
                'fingerprint' => $fingerprint, 'exception_class' => $fault['kind'], 'message' => $fault['member'],
                'file' => mb_substr($fault['file'], 0, 191), 'line' => $fault['line'], 'channel' => self::CHANNEL, 'severity' => 'error', 'status' => 'open',
                'release' => $version, 'occurrences' => 0, 'first_seen_at' => $now, 'created_at' => $now,
            ]);
        }

        $groups()->where('fingerprint', $fingerprint)->increment('occurrences', $fault['times'], ['last_release' => $version, 'last_seen_at' => $now, 'updated_at' => $now]);
        $groups()->where('fingerprint', $fingerprint)->where('status', 'resolved')->update(['status' => 'open', 'resolved_at' => null, 'resolved_by' => null]);
        $this->store()->table('monitoring_errors')->insert([
            'group_id' => $groups()->where('fingerprint', $fingerprint)->value('id'), 'channel' => self::CHANNEL, 'platform' => $platform,
            'app_version' => $version, 'release' => $version, 'stack_trace' => implode("\n", $fault['places']), 'created_at' => $now,
        ]);

        return true;
    }

    private function store(): ConnectionInterface
    {
        return DB::connection(config('monitoring.connection'));
    }
}
