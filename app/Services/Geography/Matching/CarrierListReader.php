<?php

namespace App\Services\Geography\Matching;

use App\Enums\Geography\ListReading;
use App\Models\CarrierPlaceArrival;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCity;
use App\Models\ProviderCitySyncRun;
use App\Services\Fulfillment\ProviderCityListStore;
use App\Services\Fulfillment\Support\PiiRedactor;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reads what one scope of a carrier lists, page by page, and says honestly how it ended.
 *
 * What arrives is kept aside until the whole of it has come. A page is asked for again a few times; a page that comes twice, a total that changes while it is
 * read, one number on two places, an end nobody confirms or a list much shorter than the last one leave the list in use as it stands. A run reads for a while
 * and the next one goes on from the page it reached.
 */
final class CarrierListReader
{
    private const PART = 200;

    private const LONGEST_REASON = 250;

    private const SECONDS_TO_WRITE = 600;

    public function __construct(
        private readonly CarrierLists $carriers,
        private readonly ProviderCityListStore $store,
    ) {
    }

    /** Null where the carrier lists nothing that could be linked, or where the list is being read by somebody else at this moment. */
    public function read(CarrierPlaceScope $scope): ?ProviderCitySyncRun
    {
        $adapter = $this->carriers->ofScope($scope);
        if ($adapter === null) {
            return null;
        }

        $seconds = (int) config('carrier_places.seconds_of_a_run');
        $run = $this->store->lock(provider: $scope->listKey(), list: $scope->listCountry(), seconds: $seconds + self::SECONDS_TO_WRITE)
            ->get(fn (): ?ProviderCitySyncRun => $this->readAlone(scope: $scope, adapter: $adapter, until: microtime(true) + $seconds));

        return $run === false ? null : $run;
    }

    /** Changes what a scope reads, and ends a reading of it that was not finished. False where somebody reads it at this moment. */
    public function whileNobodyReads(CarrierPlaceScope $scope, callable $change): bool
    {
        return (bool) $this->store->lock(provider: $scope->listKey(), list: $scope->listCountry(), seconds: self::SECONDS_TO_WRITE)->get(fn (): bool => DB::transaction(function () use ($scope, $change): bool {
            $this->runsOf($scope)->where('verdict', ListReading::Reading->value)->get()->each($this->givenUp(...));
            $change();

            return true;
        }));
    }

    private function readAlone(CarrierPlaceScope $scope, ListsPlacesOfACarrier $adapter, float $until): ?ProviderCitySyncRun
    {
        try {
            $levels = array_values($adapter->levels($scope->asked()));
        } catch (Throwable $failure) {
            return $this->ended(scope: $scope, run: $this->runToGoOnWith($scope), verdict: ListReading::Failed, reason: $this->said($failure));
        }

        if ($scope->levelsListed() !== $levels) {
            $scope->forceFill(['levels' => $levels])->save();
        }
        if ($levels === []) {
            return null;
        }

        $run = $this->runToGoOnWith($scope);
        $progress = ($run->progress ?? []) + ['levels' => array_fill_keys($levels, []), 'contradictions' => 0];

        foreach ($levels as $level) {
            $reached = $progress['levels'][$level] ?? [];
            while (!($reached['ended'] ?? false)) {
                if (microtime(true) >= $until) {
                    return $this->pausedAt(run: $run, progress: $progress);
                }

                try {
                    $page = $this->page(adapter: $adapter, scope: $scope, level: $level, after: $reached['next'] ?? null);
                } catch (Throwable $failure) {
                    $nothingCame = (int) $run->fetched === 0;

                    return $this->ended(scope: $scope, run: $run, verdict: $nothingCame ? ListReading::Failed : ListReading::Stopped, reason: $this->said($failure), progress: $progress);
                }

                $reached = $this->takenIn(run: $run, level: $level, page: $page, reached: $reached, progress: $progress);
                $progress['levels'][$level] = $reached;
                $run->forceFill(['progress' => $progress, 'heard_at' => now()])->save();
            }
        }

        [$verdict, $reason] = $this->judged(scope: $scope, run: $run, progress: $progress);

        return $this->ended(scope: $scope, run: $run, verdict: $verdict, reason: $reason, progress: $progress);
    }

    /** @return array{rows: list<array<string, mixed>>, next: string|null, total: int|null, proves_the_end: bool} */
    private function page(ListsPlacesOfACarrier $adapter, CarrierPlaceScope $scope, string $level, ?string $after): array
    {
        return retry(
            times: max(1, (int) config('carrier_places.tries_of_a_page')),
            callback: static fn (): array => $adapter->page($scope->asked(), $level, $after),
            sleepMilliseconds: static fn (int $attempt): int => (int) config('carrier_places.wait_between_tries_ms') * 2 ** ($attempt - 1),
        );
    }

    /**
     * @param array{rows: list<array<string, mixed>>, next: string|null, total: int|null, proves_the_end: bool} $page
     * @param array<string, mixed> $reached how far this level was read
     * @param array<string, mixed> $progress
     * @return array<string, mixed>
     */
    private function takenIn(ProviderCitySyncRun $run, string $level, array $page, array $reached, array &$progress): array
    {
        $pages = (int) ($reached['pages'] ?? 0) + 1;
        $places = [];
        $unreadable = 0;
        foreach ($page['rows'] as $row) {
            $place = is_array($row) ? ListedPlace::of($row, $level) : null;
            if ($place === null) {
                $unreadable++;

                continue;
            }
            $progress['contradictions'] += isset($places[$place->key()]) && $places[$place->key()]->says() !== $place->says() ? 1 : 0;
            $places[$place->key()] ??= $place;
        }

        [$new, $contradictions] = $this->keptAside(run: $run, places: $places, page: $pages);
        $progress['contradictions'] += $contradictions;
        $progress['unreadable'] = (int) ($progress['unreadable'] ?? 0) + $unreadable;

        $total = isset($page['total']) ? (int) $page['total'] : null;
        $before = $reached['total'] ?? null;
        $next = $page['next'] ?? null;
        $cameTwice = $page['rows'] !== [] && $new === 0 && $places !== [];
        $tooMany = $pages >= (int) config('carrier_places.pages_of_a_level');

        $run->forceFill(['pages' => $run->pages + 1, 'fetched' => $run->fetched + count($page['rows']), 'repeated' => $run->repeated + count($page['rows']) - $unreadable - $new]);

        return [
            'pages' => $pages,
            'next' => $next,
            'total' => $total ?? $before,
            'total_changed' => ($reached['total_changed'] ?? false) || ($total !== null && $before !== null && $total !== $before),
            'distinct' => (int) ($reached['distinct'] ?? 0) + $new,
            'came_twice' => $cameTwice,
            'too_many' => $tooMany && $next !== null,
            'proves_the_end' => $next === null && $page['proves_the_end'],
            'ended' => $next === null || $page['rows'] === [] || $cameTwice || $tooMany || $next === ($reached['next'] ?? null),
        ];
    }

    /**
     * @param array<string, ListedPlace> $places
     * @return array{0: int, 1: int} how many were not there yet, and how many say something else than they did under the same number
     */
    private function keptAside(ProviderCitySyncRun $run, array $places, int $page): array
    {
        $new = 0;
        $contradictions = 0;
        foreach (array_chunk($places, self::PART, true) as $part) {
            $known = CarrierPlaceArrival::query()->where('run_id', $run->id)->whereIn('place_key', array_map(strval(...), array_keys($part)))->get()->keyBy('place_key');
            foreach ($known as $key => $arrival) {
                $contradictions += ListedPlace::opened($arrival->place)->says() === $part[$key]->says() ? 0 : 1;
            }

            $rows = [];
            foreach ($part as $key => $place) {
                if (!$known->has($key)) {
                    $rows[] = ['run_id' => $run->id, 'level' => $place->level, 'place_key' => $key, 'page' => $page, 'place' => json_encode($place->kept(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)];
                }
            }
            $new += $rows === [] ? 0 : CarrierPlaceArrival::query()->insertOrIgnore($rows);
        }

        return [$new, $contradictions];
    }

    /**
     * @param array<string, mixed> $progress
     * @return array{0: ListReading, 1: string|null}
     */
    private function judged(CarrierPlaceScope $scope, ProviderCitySyncRun $run, array $progress): array
    {
        $distinct = 0;
        foreach ($progress['levels'] as $level => $reached) {
            $distinct += $reached['distinct'];
            $agrees = $reached['total'] !== null && $reached['total'] === $reached['distinct'];
            $doubt = match (true) {
                $reached['total_changed'] => 'list_total_changed',
                $reached['total'] !== null && !$agrees => 'list_total_not_reached',
                // A second page that is the first one again: pages are not honoured, and then the total may be no more than what was sent.
                $reached['came_twice'] && (!$agrees || $reached['pages'] <= 2) => 'list_page_came_twice',
                $agrees => null,
                $reached['too_many'] => 'list_longer_than_the_limit',
                !$reached['proves_the_end'] => 'list_end_not_confirmed',
                default => null,
            };
            if ($doubt !== null) {
                return [ListReading::Partial, $doubt . ' (' . $level . ': ' . $reached['distinct'] . '/' . ($reached['total'] ?? '?') . ')'];
            }
        }

        $last = $this->placesOf($scope)->whereNull('missing_since')->count();

        return match (true) {
            $progress['contradictions'] > 0 => [ListReading::Partial, 'list_one_number_on_two_places (' . $progress['contradictions'] . ')'],
            ($progress['unreadable'] ?? 0) > 0 => [ListReading::Partial, 'list_rows_without_a_name (' . $progress['unreadable'] . ')'],
            $distinct === 0 => [ListReading::ListsNothing, null],
            $distinct < $last * (float) config('carrier_places.least_part_of_the_last_list') => [ListReading::Partial, "list_much_shorter_than_before ({$distinct}/{$last})"],
            default => [ListReading::Whole, null],
        };
    }

    /** @param array<string, mixed>|null $progress */
    private function ended(CarrierPlaceScope $scope, ProviderCitySyncRun $run, ListReading $verdict, ?string $reason = null, ?array $progress = null): ProviderCitySyncRun
    {
        DB::transaction(function () use ($scope, $run, $verdict, $reason, $progress): void {
            if (in_array($verdict, [ListReading::Whole, ListReading::Partial, ListReading::Stopped], true)) {
                $this->store->writeInParts(
                    provider: $scope->listKey(),
                    list: $scope->listCountry(),
                    parts: $this->arrived(scope: $scope, run: $run),
                    isTheWholeList: $verdict === ListReading::Whole,
                    readAt: now(),
                    addsOnly: $verdict !== ListReading::Whole,
                );
            }

            $run->forceFill([
                'verdict' => $verdict->value,
                'reason' => $reason === null ? null : mb_substr($reason, 0, self::LONGEST_REASON),
                'distinct_ids' => CarrierPlaceArrival::query()->where('run_id', $run->id)->count(),
                'expected_total' => $this->totalOf($progress ?? []),
                'request' => ['strategy' => 'page_by_page', 'evidence' => $this->evidence(verdict: $verdict, progress: $progress ?? [])],
                'progress' => $progress,
                'heard_at' => now(),
                'finished_at' => now(),
            ])->save();
            CarrierPlaceArrival::query()->where('run_id', $run->id)->delete();

            $failures = $verdict->isAProblemOfTheSource() && $verdict !== ListReading::ListsNothing ? $scope->failures + 1 : 0;
            $waits = array_values((array) config('carrier_places.hours_after_a_failure'));
            $scope->forceFill([
                'failures' => $failures,
                // A file says the same however often it is read.
                'next_read_at' => match (true) {
                    $scope->list_file !== null => null,
                    $failures === 0 => now()->addDays((int) config('carrier_places.days_between_readings')),
                    default => now()->addHours((int) ($waits[$failures - 1] ?? end($waits))),
                },
            ])->save();
        });

        return $run;
    }

    /** @param array<string, mixed> $progress */
    private function pausedAt(ProviderCitySyncRun $run, array $progress): ProviderCitySyncRun
    {
        $run->forceFill(['progress' => $progress, 'heard_at' => now()])->save();

        return $run;
    }

    /** The reading that was not finished, or a new one. One nobody went on with for long is over: its places would be older than what it reads now. */
    private function runToGoOnWith(CarrierPlaceScope $scope): ProviderCitySyncRun
    {
        $open = $this->runsOf($scope)->where('verdict', ListReading::Reading->value)->orderByDesc('id')->first();
        if ($open !== null && $open->created_at?->gt(now()->subHours((int) config('carrier_places.hours_of_a_reading')))) {
            return $open;
        }
        if ($open !== null) {
            $this->givenUp($open);
        }

        return ProviderCitySyncRun::create(RowsOfAnAccount::stamp($scope->listCountry(), 'provider_city_sync_runs') + [
            'provider' => $scope->listKey(),
            'scope_id' => $scope->listScopeId(),
            'verdict' => ListReading::Reading->value,
            'pages' => 0, 'fetched' => 0, 'repeated' => 0,
            'started_at' => now(),
            'heard_at' => now(),
        ]);
    }

    private function givenUp(ProviderCitySyncRun $open): void
    {
        $open->forceFill(['verdict' => ListReading::Stopped->value, 'reason' => 'list_reading_given_up', 'finished_at' => now()])->save();
        CarrierPlaceArrival::query()->where('run_id', $open->id)->delete();
    }

    /** @return Builder<ProviderCitySyncRun> */
    public function runsOf(CarrierPlaceScope $scope): Builder
    {
        return RowsOfAnAccount::narrow(ProviderCitySyncRun::query(), $scope->listCountry())->where('provider', $scope->listKey());
    }

    /** @return Builder<ProviderCity> */
    private function placesOf(CarrierPlaceScope $scope): Builder
    {
        return ProviderCity::query()->where('provider', $scope->listKey())->where('country', $scope->listCountry());
    }

    /** @return iterable<list<array<string, mixed>>> */
    private function arrived(CarrierPlaceScope $scope, ProviderCitySyncRun $run): iterable
    {
        $above = [];
        foreach ($scope->levelsListed() as $level) {
            $parents = $above;
            $above = [$level, ...$above];

            $lastId = 0;
            do {
                $part = CarrierPlaceArrival::query()->where('run_id', $run->id)->where('level', $level)->where('id', '>', $lastId)->orderBy('id')->limit(self::PART)->get();
                if ($part->isNotEmpty()) {
                    $lastId = (int) $part->last()->id;
                    yield $this->rows(scope: $scope, run: $run, part: $part->mapWithKeys(static fn (CarrierPlaceArrival $arrival): array => [$arrival->place_key => ListedPlace::opened($arrival->place)])->all(), parentLevels: $parents);
                }
            } while ($part->count() === self::PART);
        }
    }

    /**
     * @param array<string, ListedPlace> $part
     * @param list<string> $parentLevels the nearest first
     * @return list<array<string, mixed>>
     */
    private function rows(CarrierPlaceScope $scope, ProviderCitySyncRun $run, array $part, array $parentLevels): array
    {
        $wanted = [];
        foreach ($part as $place) {
            foreach ($place->parent === null ? [] : $parentLevels as $level) {
                $wanted[ListedPlace::keyOf($level, $place->parent)] = true;
            }
        }
        $parents = $wanted === [] ? collect() : CarrierPlaceArrival::query()->where('run_id', $run->id)->whereIn('place_key', array_map(strval(...), array_keys($wanted)))->get()->keyBy('place_key');

        $rows = [];
        foreach ($part as $key => $place) {
            // What stands in the old list is sent as it is, so nothing of ours may stand there in place of a number.
            if ($scope->readsTheStandingList() && ($place->id === null || strlen($place->id) > ProviderCityListStore::MAX_ID_LENGTH)) {
                continue;
            }
            $parent = null;
            foreach ($place->parent === null ? [] : $parentLevels as $level) {
                $found = $parents->get(ListedPlace::keyOf($level, $place->parent));
                if ($found !== null) {
                    $parent = ListedPlace::opened($found->place);

                    break;
                }
            }
            // A carrier without numbers names the parent itself.
            $named = $parent === null && $place->parent !== null && !is_numeric($place->parent) ? $place->parent : null;

            $rows[] = [
                'scope_id' => $scope->listScopeId(),
                'level' => $place->level,
                'external_ref' => $place->id,
                'parent_ref' => $place->parent,
                'names' => $place->names === [] ? null : json_encode($place->names, JSON_UNESCAPED_UNICODE),
                'fields' => $place->fields === null ? null : json_encode($place->fields, JSON_UNESCAPED_UNICODE),
                'is_selectable' => $place->isSelectable,
                'coverage' => $place->coverage,
                'our_place_id' => $place->ourPlaceId,
                'release_name' => $place->release === null ? null : mb_substr($place->release, 0, 64),
                'key_ar' => PlaceNames::wide($place->nameAr),
                'key_en' => PlaceNames::wide($place->nameEn),
            ] + ProviderCityListStore::row(provider: $scope->listKey(), city: [
                'external_id' => $scope->readsTheStandingList() ? (string) $place->id : (string) $key,
                'name_ar' => $place->nameAr,
                'name_en' => $place->nameEn,
                'region_external_id' => $place->parent !== null && strlen($place->parent) <= ProviderCityListStore::MAX_ID_LENGTH ? $place->parent : null,
                'region_name_ar' => $place->parentAr ?? $parent?->nameAr ?? ($named !== null && PlaceNames::isArabic($named) ? mb_substr($named, 0, 191) : null),
                'region_name_en' => $place->parentEn ?? $parent?->nameEn ?? ($named !== null && !PlaceNames::isArabic($named) ? mb_substr($named, 0, 191) : null),
                'prefix' => $place->prefix === null ? null : mb_substr($place->prefix, 0, 32),
                'is_selected' => $place->isSelected,
            ], source: $place->kept(), readAt: now());
        }

        return $rows;
    }

    /** @param array<string, mixed> $progress */
    private function evidence(ListReading $verdict, array $progress): string
    {
        if ($verdict !== ListReading::Whole) {
            return 'none';
        }

        return collect($progress['levels'] ?? [])->every(static fn (array $reached): bool => $reached['total'] !== null) ? 'envelope_total' : 'proven_end';
    }

    /** @param array<string, mixed> $progress */
    private function totalOf(array $progress): ?int
    {
        $totals = array_filter(array_column($progress['levels'] ?? [], 'total'), is_int(...));

        return $totals === [] ? null : array_sum($totals);
    }

    private function said(Throwable $failure): string
    {
        return PiiRedactor::scrub($failure->getMessage() === '' ? $failure::class : $failure->getMessage(), self::LONGEST_REASON);
    }
}
