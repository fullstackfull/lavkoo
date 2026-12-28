<?php

namespace App\Services\Analytics\Reporting;

use App\Services\Analytics\Support\AnalyticsPolicy;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The visits and the events of people: what the policy leaves out, machines and our own staff, is left out in this one place for every figure that reads them raw. */
final class RealTraffic
{
    public function __construct(private readonly AnalyticsPolicy $policy)
    {
    }

    public function sessions(Carbon $from, Carbon $to): Builder
    {
        return $this->ofPeople(table: 'analytics_sessions', moment: 'started_at', from: $from, to: $to);
    }

    public function events(Carbon $from, Carbon $to): Builder
    {
        return $this->ofPeople(table: 'analytics_events', moment: 'occurred_at', from: $from, to: $to);
    }

    public function sessionsOf(Window $window): Builder
    {
        return $this->sessions(from: $window->from->copy()->startOfDay(), to: $window->to->copy()->endOfDay());
    }

    public function eventsOf(Window $window): Builder
    {
        return $this->events(from: $window->from->copy()->startOfDay(), to: $window->to->copy()->endOfDay());
    }

    public function connection(): Connection
    {
        return DB::connection(config('analytics.connection'));
    }

    private function ofPeople(string $table, string $moment, Carbon $from, Carbon $to): Builder
    {
        return $this->connection()->table($table)
            ->whereBetween($table . '.' . $moment, [$from, $to])
            ->when($this->policy->excludeBots(), static fn (Builder $rows): Builder => $rows->where($table . '.is_bot', false))
            ->when($this->policy->excludeInternal(), static fn (Builder $rows): Builder => $rows->where($table . '.is_internal', false));
    }
}
