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

    /** @return array<string, int> way => visits that bought something, however many orders each of them made; the way is a column of the visits, and a visit without one stands under the word the rolled-up days use */
    public function visitsThatBought(string $way, Window $window): array
    {
        return $this->sessionsOf($window)
            ->where('orders', '>', 0)
            ->selectRaw('COALESCE(NULLIF(' . $this->connection()->getQueryGrammar()->wrap($way) . ", ''), '(not set)') way, COUNT(*) visits")
            ->groupBy('way')
            ->pluck('visits', 'way')
            ->map(static fn (mixed $visits): int => (int) $visits)
            ->all();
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
