<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\OdooStop;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/** What a person stopped. A stop holds from the next call on, also in a run that is under way, and lifting it goes on where the work stood. */
class Stops
{
    public const LEVELS = [Gate::EVERYTHING, Gate::ACCOUNT, Gate::COMPANY, Gate::SCOPE, Gate::COUNTRY, Gate::DOMAIN, Gate::DIRECTION];

    public function __construct(private readonly Trail $trail)
    {
    }

    /** @return Collection<int, OdooStop> */
    public function all(): Collection
    {
        return OdooStop::query()->orderBy('id')->get();
    }

    public function stop(string $level, string $of, int $adminId, string $reason): void
    {
        $of = $level === Gate::EVERYTHING ? '' : $of;
        if (!in_array($level, self::LEVELS, true) || ($of === '' && $level !== Gate::EVERYTHING)
            || ($level === Gate::DOMAIN && OdooDomain::tryFrom($of) === null) || ($level === Gate::DIRECTION && !in_array($of, [Gate::READING, Gate::WRITING], true))) {
            throw new InvalidArgumentException('That is nothing that can be stopped.');
        }
        $stop = OdooStop::query()->createOrFirst(['level' => $level, 'of' => $of], ['reason' => mb_substr($reason, 0, 190), 'stopped_by' => $adminId]);
        if ($stop->wasRecentlyCreated) {
            $this->trail->write('stopped', trim($level . ' ' . $of), adminId: $adminId, reason: $reason);
        }
    }

    public function lift(int $stopId, int $adminId, string $reason): void
    {
        $stop = OdooStop::query()->find($stopId);
        if ($stop !== null && $stop->delete()) {
            $this->trail->write('stop_lifted', trim($stop->level . ' ' . $stop->of), before: ['reason' => $stop->reason], adminId: $adminId, reason: $reason);
        }
    }
}
