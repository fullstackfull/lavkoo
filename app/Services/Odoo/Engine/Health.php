<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooPolicy;
use App\Services\Odoo\Data\OdooScope;

/** How every domain of a scope does, from what is written down. It calls nobody. */
class Health
{
    public const OFF = 'off';

    public const STOPPED = 'stopped';

    public const WAITS = 'waits_for_preview';

    public const LATE = 'late';

    public const WELL = 'well';

    private const MINUTES_LATE = 60;

    public function __construct(private readonly Gate $gate)
    {
    }

    /** @return array<string, array{state: string, reason: string|null, direction: string, read_at: ?\Illuminate\Support\Carbon, told_at: ?string, waiting: int, for_a_person: int}> by domain */
    public function of(OdooScope $scope): array
    {
        $policies = OdooPolicy::query()->where('scope_id', $scope->id)->get()->keyBy('domain');
        $cursors = OdooCursor::query()->where('scope_id', $scope->id)->where('model', 'not like', '%:%')->get()->groupBy('domain');
        $events = OdooEvent::query()->where('scope_id', $scope->id)->selectRaw('domain, state, count(*) as total, min(case when waits_for is null then created_at end) as oldest, max(told_at) as last_told')->groupBy('domain', 'state')->toBase()->get()->groupBy('domain');

        $health = [];
        foreach (OdooDomain::cases() as $domain) {
            $policy = $policies->get($domain->value);
            $ofDomain = $events->get($domain->value, collect());
            $open = $ofDomain->whereIn('state', [OdooEvent::WAITING, OdooEvent::HELD]);
            $read = $cursors->get($domain->value, collect());
            [$state, $reason] = $this->stateOf($scope, $domain, $policy, $read->min('finished_at'), $read->pluck('reason')->filter()->reject(HearingRun::NOT_THERE)->first(), $open->min('oldest'));
            $health[$domain->value] = [
                'state' => $state, 'reason' => $reason, 'direction' => (string) ($policy?->direction ?? 'off'),
                'read_at' => $read->min('finished_at'), 'told_at' => $ofDomain->max('last_told'),
                'waiting' => (int) $open->sum('total'), 'for_a_person' => (int) $ofDomain->whereIn('state', [OdooEvent::NEEDS_PERSON, OdooEvent::FAILED])->sum('total'),
            ];
        }

        return $health;
    }

    /** @return array{0: string, 1: string|null} */
    private function stateOf(OdooScope $scope, OdooDomain $domain, ?OdooPolicy $policy, mixed $readAt, ?string $reason, ?string $oldest): array
    {
        $reads = in_array($policy?->direction, ['from_odoo', 'both'], true);
        $held = $this->gate->holds($scope, $reads ? Gate::READING : Gate::WRITING, $domain);
        $isLate = ($reads && $readAt !== null && $readAt->lt(now()->subMinutes($policy->every_minutes + self::MINUTES_LATE)))
            || ($oldest !== null && now()->subMinutes(self::MINUTES_LATE)->gt($oldest));

        return match (true) {
            $policy === null, $policy->direction === 'off' => [self::OFF, null],
            $held !== null => [self::STOPPED, $held],
            $reads && $policy->previewed_at === null => [self::WAITS, null],
            $isLate, $reason !== null => [self::LATE, $reason],
            default => [self::WELL, null],
        };
    }
}
