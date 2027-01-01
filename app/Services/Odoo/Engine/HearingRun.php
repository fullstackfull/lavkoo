<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\InboundResult;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooHeard;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Takes in what changed in Odoo, for every scope and domain that hears it.
 *
 * A record is taken in a transaction of its own, so one that fails holds up no other, and one that did not change since it was last taken is left alone. That a record is not
 * among those that were read says nothing about it: nothing is ever removed here for that.
 */
class HearingRun
{
    public const HEARERS = 'odoo.hears';

    private const MOST_ATTEMPTS = 6;

    private const FIRST_WAIT = 60;

    private const LONGEST_WAIT = 3600;

    private const LONGEST_RUN = 600;

    /** Why the cursor of a model stands still that this release of Odoo has not. It is asked for again when its turn comes, for a module may be put in. */
    public const NOT_THERE = 'odoo_has_no_such_model';

    public function __construct(
        private readonly Container $container,
        private readonly Installation $installation,
        private readonly ScopeBook $scopes,
        private readonly Policies $policies,
        private readonly Reader $reader,
        private readonly Walk $walk,
        private readonly DatabaseIdentity $identity,
    ) {
    }

    /** @return array<string, int> how many records ended in which way */
    public function run(int $seconds = 50, bool $evenIfNotDue = false): array
    {
        $ended = [];
        // Well within the time a claim on a cursor holds.
        $until = now()->addSeconds(min($seconds, self::LONGEST_RUN));
        if (!$this->installation->isOn()) {
            return $ended;
        }
        foreach ($this->container->tagged(self::HEARERS) as $hearer) {
            /** @var HearsOdoo $hearer */
            foreach ($this->scopes->openFor($hearer->domain()) as $scope) {
                if (now()->lt($until) && $this->mayHear($scope, $hearer)) {
                    $this->hear($scope, $hearer, $until, $evenIfNotDue, $ended);
                }
            }
        }

        return $ended;
    }

    private function mayHear(OdooScope $scope, HearsOdoo $hearer): bool
    {
        $policy = $this->policies->policy($scope, $hearer->domain());

        return $policy?->previewed_at !== null && $policy->starts_on !== null && $policy->starts_on->toDateString() <= now()->toDateString()
            && $this->policies->direction($scope, $hearer->domain())->reads();
    }

    /** @param array<string, int> $ended */
    private function hear(OdooScope $scope, HearsOdoo $hearer, Carbon $until, bool $evenIfNotDue, array &$ended): void
    {
        $cursor = $this->cursorOf($scope, $hearer, $hearer->model());
        $policy = $this->policies->policy($scope, $hearer->domain());
        $isDue = $evenIfNotDue || $cursor->walk !== null || $cursor->finished_at === null || $cursor->hinted_at !== null || $cursor->finished_at->lte(now()->subMinutes($policy->every_minutes));
        if (!$isDue || !$this->walk->claim($cursor)) {
            return;
        }
        // Before anything is read, so that a hint that comes meanwhile stands for the next time.
        $cursor->update(['hinted_at' => null]);
        $reason = null;
        try {
            $this->identity->confirm($scope->accountId);
            if (!$this->reader->has($scope, $hearer->model())) {
                $cursor->update(['walk' => null, 'finished_at' => now()]);
                $this->walk->letGo($cursor, self::NOT_THERE);

                return;
            }
            $this->tryAgain($scope, $hearer, $ended);
            $began = $cursor->walk['began'] ?? now()->utc()->format('Y-m-d H:i:s');
            $isWhole = $this->walk->go(
                $scope, $cursor, $hearer->model(), $hearer->where($scope), $hearer->fields($scope), $policy->batch_size, $until,
                take: function (array $page) use ($scope, $hearer, &$ended): void {
                    $this->takeAll($scope, $hearer, $page, $ended);
                },
            );
            if ($isWhole) {
                foreach ($hearer->alsoChangesWith() as $child) {
                    $this->hearChild($scope, $hearer, $child, $policy->batch_size, $until, min($cursor->second ?? $began, $began), $ended);
                }
            }
        } catch (OdooStoppedHere $stopped) {
            $reason = $stopped->reason;
        } catch (Throwable $failure) {
            report($failure);
            $reason = 'part_failed';
        }
        $this->walk->letGo($cursor, $reason);
    }

    /**
     * A line that changed leaves the date of its document as it was. The lines are walked by their own date, and the documents they name are read again.
     *
     * @param array<string, int> $ended
     */
    private function hearChild(OdooScope $scope, HearsOdoo $hearer, string $child, int $limit, Carbon $until, string $notBefore, array &$ended): void
    {
        [$model, $field] = explode(':', $child, 2);
        if (!$this->reader->has($scope, $model)) {
            return;
        }
        $cursor = $this->cursorOf($scope, $hearer, $child);
        $this->walk->go(
            $scope, $cursor, $model, [], [$field], $limit, $until,
            take: function (array $lines) use ($scope, $hearer, $field, &$ended): void {
                $parents = array_values(array_unique(array_filter(array_map(
                    static fn (RemoteRecord $line): ?int => is_array($line->values[$field]) ? $line->values[$field][0] : (is_int($line->values[$field]) ? $line->values[$field] : null),
                    $lines,
                ))));
                $this->takeAll($scope, $hearer, $this->read($scope, $hearer, $parents), $ended);
            },
            notBefore: $notBefore,
        );
    }

    /**
     * What failed before is read again, for it may stand differently by now, and so is what a person let through.
     *
     * @param array<string, int> $ended
     */
    private function tryAgain(OdooScope $scope, HearsOdoo $hearer, array &$ended): void
    {
        $due = OdooHeard::query()->where('scope_id', $scope->id)->where('domain', $hearer->domain()->value)->where('model', $hearer->model())
            ->whereIn('state', [OdooHeard::FAILED, OdooHeard::WAITING])->where('due_at', '<=', now())->orderBy('id')->limit(200)->get();
        if ($due->isEmpty()) {
            return;
        }
        $records = $this->read($scope, $hearer, $due->pluck('remote_id')->all());
        $this->takeAll($scope, $hearer, $records, $ended, again: true);
        // Not among them: it does not belong to this shop any more, or Odoo has it no longer. A person sees it; what the shop holds stays.
        $came = array_map(static fn (RemoteRecord $record): int => $record->ref->id, $records);
        OdooHeard::query()->whereKey($due->whereNotIn('remote_id', $came)->modelKeys())->update(['state' => OdooHeard::NEEDS_PERSON, 'reason' => 'not_found_in_odoo']);
    }

    /**
     * @param list<int> $ids
     * @return list<RemoteRecord>
     */
    private function read(OdooScope $scope, HearsOdoo $hearer, array $ids): array
    {
        return $ids === [] ? [] : $this->reader->page($scope, $hearer->model(), [...$hearer->where($scope), ['id', 'in', $ids]], $hearer->fields($scope), limit: count($ids));
    }

    /**
     * @param list<RemoteRecord> $records
     * @param array<string, int> $ended
     */
    private function takeAll(OdooScope $scope, HearsOdoo $hearer, array $records, array &$ended, bool $again = false): void
    {
        foreach ($records as $record) {
            // A stop that was pressed while this page was read holds the rest of it.
            if (!$this->policies->direction($scope, $hearer->domain())->reads()) {
                throw new OdooStoppedHere('stopped_while_reading');
            }
            $result = $this->takeOne($scope, $hearer, $record, $again);
            $ended[$result] = ($ended[$result] ?? 0) + 1;
        }
    }

    private function takeOne(OdooScope $scope, HearsOdoo $hearer, RemoteRecord $record, bool $again): string
    {
        $digest = hash('sha256', json_encode(array_diff_key($record->values, ['write_date' => true]), JSON_THROW_ON_ERROR));
        $heard = OdooHeard::query()->createOrFirst(
            ['scope_id' => $scope->id, 'domain' => $hearer->domain()->value, 'model' => $record->ref->model, 'remote_id' => $record->ref->id],
            ['state' => OdooHeard::WAITING],
        );
        if (!$again && $heard->digest === $digest && $heard->state !== OdooHeard::WAITING) {
            return 'as_before';
        }
        try {
            return DB::transaction(static function () use ($scope, $hearer, $record, $heard, $digest): string {
                $result = $hearer->take($scope, $record);
                $needsPerson = in_array($result, [InboundResult::Conflict, InboundResult::NeedsTying, InboundResult::Refused], true);
                $heard->update([
                    'digest' => $digest, 'written_at' => $record->writtenAt, 'state' => $needsPerson ? OdooHeard::NEEDS_PERSON : OdooHeard::TAKEN,
                    'result' => $result->value, 'reason' => null, 'attempts' => 0, 'due_at' => null, 'taken_at' => $needsPerson ? $heard->taken_at : now(),
                ]);

                return $result->value;
            });
        } catch (OdooStoppedHere $stopped) {
            // The door closed on the way. The page is read again from where it began.
            throw $stopped;
        } catch (Throwable $failure) {
            report($failure);
            $attempts = $heard->fresh()->attempts + 1;
            OdooHeard::query()->whereKey($heard->id)->update([
                'digest' => $digest, 'written_at' => $record->writtenAt, 'attempts' => $attempts, 'reason' => $failure instanceof AlreadyTied ? 'already_tied' : 'part_failed',
                'state' => $attempts >= self::MOST_ATTEMPTS || $failure instanceof AlreadyTied ? OdooHeard::NEEDS_PERSON : OdooHeard::FAILED,
                'due_at' => now()->addSeconds(min(self::LONGEST_WAIT, self::FIRST_WAIT * 2 ** $attempts)),
            ]);

            return 'failed';
        }
    }

    private function cursorOf(OdooScope $scope, HearsOdoo $hearer, string $model): OdooCursor
    {
        return OdooCursor::query()->createOrFirst(['scope_id' => $scope->id, 'domain' => $hearer->domain()->value, 'model' => $model]);
    }
}
