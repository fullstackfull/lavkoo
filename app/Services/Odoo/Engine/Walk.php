<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooCursor;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Reads what changed in one model since the last time, oldest change first, and can be cut off at any page.
 *
 * Odoo says when a record was written to the second and keeps it finer than that, so a second is not a place in the list. The place is a second and the records of it that
 * were read. A walk is over when a page comes back empty, and never because a page was short. The next one begins a little earlier than this one ended, for a change that
 * was under way while it was read carries a time that has passed.
 */
class Walk
{
    private const CLAIM_MINUTES = 15;

    private const OVERLAP_MINUTES = 10;

    /** From here on the records of one second are counted instead of named. */
    private const MOST_NAMED = 2000;

    private const HOURS_BETWEEN_SWEEPS = 24;

    public function __construct(private readonly Reader $reader)
    {
    }

    /**
     * @param list<mixed> $where
     * @param list<string> $fields
     * @param Closure(list<RemoteRecord>): void $take called with each page; the place is kept after it returns
     * @param string|null $notBefore where a model that was never read begins, by the clock of Odoo
     * @return bool whether the walk came to its end
     * @throws OdooStoppedHere
     */
    public function go(OdooScope $scope, OdooCursor $cursor, string $model, array $where, array $fields, int $limit, Carbon $until, Closure $take, ?string $notBefore = null): bool
    {
        $byDate = $this->reader->has($scope, $model, ['write_date']);
        $place = $cursor->walk ?? $this->beginning($cursor, $byDate, $notBefore);

        while (now()->lt($until)) {
            $page = $this->reader->page(
                $scope, $model, [...$where, ...self::after($place)], $fields, limit: $limit, offset: self::offsetOf($place),
                order: $place['by_date'] ? 'write_date asc, id asc' : 'id asc',
            );
            if ($page === []) {
                $cursor->update(['walk' => null, 'second' => self::latest($cursor->second, $place['last'] ?? null), 'finished_at' => now(), 'reason' => null]
                    + ($place['is_whole'] ? ['swept_at' => now()] : []));

                return true;
            }
            $take($page);
            $place = self::placeAfter($page, $place);
            $cursor->update(['walk' => $place]);
        }

        return false;
    }

    public function claim(OdooCursor $cursor): bool
    {
        $run = (string) Str::uuid();
        $isOurs = OdooCursor::query()->whereKey($cursor->id)
            ->where(static fn (Builder $query) => $query->whereNull('claimed_at')->orWhere('claimed_at', '<', now()->subMinutes(self::CLAIM_MINUTES)))
            ->update(['claimed_by' => $run, 'claimed_at' => now()]) === 1;
        if ($isOurs) {
            $cursor->refresh();
        }

        return $isOurs;
    }

    public function letGo(OdooCursor $cursor, ?string $reason = null): void
    {
        OdooCursor::query()->whereKey($cursor->id)->where('claimed_by', $cursor->claimed_by)
            ->update(['claimed_by' => null, 'claimed_at' => null] + ($reason === null ? [] : ['reason' => $reason]));
    }

    /** Whether it is time for the whole again, for what no date tells: a line that was taken away, a value Odoo works out when it is asked. */
    private static function wantsSweep(OdooCursor $cursor): bool
    {
        return $cursor->swept_at === null || $cursor->swept_at->lte(now()->subHours(self::HOURS_BETWEEN_SWEEPS));
    }

    /** @return array{by_date: bool, is_whole: bool, second: string|null, ids: list<int>, passed: int, last: string|null, began: string} */
    private function beginning(OdooCursor $cursor, bool $byDate, ?string $notBefore): array
    {
        $from = $cursor->second ?? $notBefore;
        $isWhole = !$byDate || $from === null || ($notBefore === null && self::wantsSweep($cursor));

        return [
            'by_date' => $byDate,
            'is_whole' => $isWhole,
            'second' => $isWhole ? null : Carbon::parse($from, 'UTC')->subMinutes(self::OVERLAP_MINUTES)->format('Y-m-d H:i:s'),
            'ids' => [],
            'passed' => 0,
            'last' => null,
            'began' => now()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    /** @return list<mixed> */
    private static function after(array $place): array
    {
        if (!$place['by_date']) {
            return $place['ids'] === [] ? [] : [['id', '>', $place['ids'][0]]];
        }
        if ($place['second'] === null) {
            return [];
        }
        if ($place['ids'] === []) {
            return [['write_date', '>=', $place['second']]];
        }

        return [
            '|', ['write_date', '>=', Carbon::parse($place['second'], 'UTC')->addSecond()->format('Y-m-d H:i:s')],
            '&', ['write_date', '>=', $place['second']], ['id', 'not in', $place['ids']],
        ];
    }

    private static function offsetOf(array $place): int
    {
        return $place['ids'] === [] ? $place['passed'] : 0;
    }

    /** @param non-empty-list<RemoteRecord> $page */
    private static function placeAfter(array $page, array $place): array
    {
        $last = $page[count($page) - 1];
        if (!$place['by_date']) {
            return ['ids' => [$last->ref->id]] + $place;
        }
        $second = $last->writtenAt ?? throw new OdooStoppedHere('odoo_answer_could_not_be_read', $last->ref->model);
        $goesOn = $place['second'] === $second;
        $isCounted = $goesOn && $place['ids'] === [] && $place['passed'] > 0;
        $ids = $goesOn ? $place['ids'] : [];
        $passed = $goesOn ? $place['passed'] : 0;
        foreach ($page as $record) {
            if ($record->writtenAt === $second) {
                $ids[] = $record->ref->id;
                $passed++;
            }
        }

        return ['second' => $second, 'ids' => $isCounted || count($ids) > self::MOST_NAMED ? [] : $ids, 'passed' => $passed, 'last' => $second] + $place;
    }

    private static function latest(?string $one, ?string $other): ?string
    {
        return $one === null || $other === null ? $one ?? $other : max($one, $other);
    }
}
