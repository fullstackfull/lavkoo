<?php

namespace App\Services\Odoo\Engine;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\WriteResult;
use App\Models\Admin;
use App\Models\Odoo\OdooEvent;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Contracts\WritesToOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Data\WaitsForAChoice;
use App\Services\Odoo\Data\WriteAnswer;
use App\Services\Staff\StaffModuleAccess;
use App\Services\Storefront\LegalEntityRegistry;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Throwable;

/** Works what waits in the outbox. An event is claimed before it is worked, and those that share an order are told one after the other. */
class TellingRun
{
    /** Names, among the facts of an event, the permission the employee must still have when it is told: for an act in Odoo, not for a fact of the shop. */
    public const NEEDS_RIGHT = 'needs_right';

    private const CLAIM_MINUTES = 15;

    private const HELD_MINUTES = 10;

    private const HOURS_BEFORE_A_CHOICE_IS_ASKED_FOR_AGAIN = 24;

    private const MOST_ATTEMPTS = 8;

    private const FIRST_WAIT = 30;

    private const LONGEST_WAIT = 3600;

    public function __construct(
        private readonly Container $container,
        private readonly Installation $installation,
        private readonly ScopeBook $scopes,
        private readonly Policies $policies,
        private readonly Gate $gate,
        private readonly WritesToOdoo $writer,
        private readonly WorkAtHand $work,
        private readonly StaffModuleAccess $access,
        private readonly LegalEntityRegistry $companies,
    ) {
    }

    /** @return array<string, int> how many events ended in which state */
    public function run(int $limit = 100, int $seconds = 50): array
    {
        $ended = [];
        $until = now()->addSeconds($seconds);
        $seen = [];
        while (count($seen) < $limit && now()->lt($until) && $this->installation->isOn()) {
            // One at a time, for what was told a moment ago may have opened the way for the next.
            $event = $this->due()->whereKeyNot($seen)->orderBy('id')->first();
            if ($event === null) {
                break;
            }
            $seen[] = $event->id;
            $run = (string) Str::uuid();
            if ($this->claim($event, $run)) {
                $state = $this->tell($event->refresh(), $run);
                $ended[$state] = ($ended[$state] ?? 0) + 1;
            }
        }

        return $ended;
    }

    /** @return Builder<OdooEvent> */
    private function due(): Builder
    {
        return OdooEvent::query()
            ->whereIn('state', [OdooEvent::WAITING, OdooEvent::HELD])
            ->where(static fn (Builder $query) => $query->whereNull('due_at')->orWhere('due_at', '<=', now()))
            ->where(static fn (Builder $query) => $query->whereNull('claimed_at')->orWhere('claimed_at', '<', now()->subMinutes(self::CLAIM_MINUTES)))
            ->where(static fn (Builder $query) => $query->where('ordered_by', '')->orWhereNotExists(self::whatComesFirst(...)));
    }

    /**
     * Earlier events of the same order that are not over. Where a domain waits for somebody to decide, it keeps its own later events back and not those of the other domains.
     */
    private static function whatComesFirst(QueryBuilder $earlier): void
    {
        $earlier->selectRaw('1')->from('odoo_events as earlier')
            ->whereColumn('earlier.ordered_by', 'odoo_events.ordered_by')->whereColumn('earlier.id', '<', 'odoo_events.id')
            ->whereNotIn('earlier.state', [OdooEvent::TOLD, OdooEvent::LEFT_OUT])
            ->where(static fn (QueryBuilder $query) => $query->whereColumn('earlier.domain', 'odoo_events.domain')->orWhereNotExists(
                static fn (QueryBuilder $choice) => $choice->selectRaw('1')->from('odoo_events as choice')
                    ->whereColumn('choice.ordered_by', 'earlier.ordered_by')->whereColumn('choice.domain', 'earlier.domain')->whereColumn('choice.id', '<=', 'earlier.id')
                    ->where('choice.state', OdooEvent::HELD)->whereNotNull('choice.waits_for'),
            ));
    }

    private function claim(OdooEvent $event, string $run): bool
    {
        return OdooEvent::query()->whereKey($event->id)->whereIn('state', [OdooEvent::WAITING, OdooEvent::HELD])
            ->where(static fn (Builder $query) => $query->whereNull('claimed_at')->orWhere('claimed_at', '<', now()->subMinutes(self::CLAIM_MINUTES)))
            ->update(['claimed_by' => $run, 'claimed_at' => now()]) === 1;
    }

    private function tell(OdooEvent $event, string $run): string
    {
        $this->work->eventId = $event->id;
        $this->work->storefrontCountry = (string) $event->storefront_country;
        $waitsFor = null;
        try {
            [$state, $reason, $waitsFor] = [...$this->outcome($event, $run), null];
        } catch (OdooStoppedHere $stopped) {
            [$state, $reason] = [in_array($stopped->reason, Writer::FOR_A_PERSON, true) ? OdooEvent::NEEDS_PERSON : OdooEvent::HELD, $stopped->reason];
        } catch (AlreadyTied) {
            [$state, $reason] = [OdooEvent::NEEDS_PERSON, 'already_tied'];
        } catch (Throwable $failure) {
            report($failure);
            [$state, $reason] = [OdooEvent::WAITING, 'part_failed'];
        } finally {
            $this->work->eventId = null;
            $this->work->storefrontCountry = '';
        }

        return $this->finish($event, $run, $state, $reason, $waitsFor);
    }

    /** @return array{0: string, 1: string|null, 2?: string} the state, its reason and the choice it waits for */
    private function outcome(OdooEvent $event, string $run): array
    {
        $scope = $event->scope_id === null ? null : $this->scopes->byId($event->scope_id);
        $domain = OdooDomain::from($event->domain);
        if ($scope === null) {
            return [OdooEvent::NEEDS_PERSON, 'scope_unknown'];
        }
        $held = $this->gate->holds($scope, Gate::WRITING, $domain, (string) $event->storefront_country) ?? ($this->policies->decided($scope, $domain)->writes() ? null : 'policy_does_not_write');
        if ($held !== null) {
            return [OdooEvent::HELD, $held];
        }
        if ($event->legal_entity_id !== null && $scope->legalEntityId !== null && (int) $event->legal_entity_id !== $scope->legalEntityId) {
            return [OdooEvent::NEEDS_PERSON, 'another_company'];
        }
        // It was opened before the shop had companies, and would take the papers of all of them into the books of one.
        if ($event->legal_entity_id !== null && $scope->legalEntityId === null && count($this->companies->inUse()) > 1) {
            return [OdooEvent::HELD, 'stream_names_no_company'];
        }
        if (!$this->employeeStillMay($event)) {
            return [OdooEvent::NEEDS_PERSON, 'employee_lost_the_right'];
        }
        $tellers = $this->tellersOf($domain, $event->name);
        if ($tellers === []) {
            return [OdooEvent::HELD, 'nobody_tells_it'];
        }
        $waits = null;
        foreach ($tellers as $teller) {
            try {
                foreach ($teller->steps($scope, self::asShopEvent($event)) as $step) {
                    $answer = $this->writer->perform($scope, $step);
                    if (!$answer->isDone()) {
                        return self::afterAnswer($answer);
                    }
                    OdooEvent::query()->whereKey($event->id)->where('claimed_by', $run)->update(['claimed_at' => now()]);
                }
            } catch (WaitsForAChoice $choice) {
                // What another part has to say of the same event does not wait for it.
                $waits ??= $choice;
            }
        }

        return $waits === null ? [OdooEvent::TOLD, null] : [OdooEvent::HELD, $waits->reason, $waits->choice];
    }

    /** @return array{0: string, 1: string|null} */
    private static function afterAnswer(WriteAnswer $answer): array
    {
        $state = match (true) {
            $answer->result === WriteResult::Unknown, in_array($answer->reason, Writer::FOR_A_PERSON, true) => OdooEvent::NEEDS_PERSON,
            $answer->result === WriteResult::HeldBack => OdooEvent::HELD,
            default => OdooEvent::WAITING,
        };

        return [$state, $answer->reason];
    }

    private function finish(OdooEvent $event, string $run, string $state, ?string $reason, ?string $waitsFor): string
    {
        $changes = ['state' => $state, 'reason' => $reason, 'claimed_by' => null, 'claimed_at' => null, 'waits_for' => $waitsFor];
        if ($state === OdooEvent::TOLD) {
            $changes['told_at'] = now();
        }
        if ($state === OdooEvent::HELD) {
            $changes['due_at'] = $waitsFor === null ? now()->addMinutes(self::HELD_MINUTES) : now()->addHours(self::HOURS_BEFORE_A_CHOICE_IS_ASKED_FOR_AGAIN);
        }
        if ($state === OdooEvent::WAITING) {
            $attempts = $event->attempts + 1;
            $changes['attempts'] = $attempts;
            $changes['due_at'] = now()->addSeconds(min(self::LONGEST_WAIT, self::FIRST_WAIT * 2 ** $attempts) + random_int(0, 15));
            $changes['state'] = $attempts >= self::MOST_ATTEMPTS ? OdooEvent::FAILED : OdooEvent::WAITING;
        }
        OdooEvent::query()->whereKey($event->id)->where('claimed_by', $run)->update($changes);

        return $changes['state'];
    }

    private function employeeStillMay(OdooEvent $event): bool
    {
        $right = $event->facts[self::NEEDS_RIGHT] ?? null;
        if ($right === null) {
            return true;
        }
        $admin = $event->asked_by === null ? null : Admin::query()->find($event->asked_by);

        return $admin !== null && (int) $admin->status === 1 && $this->access->somewhere(admin: $admin, permissions: [$right]);
    }

    /** @return list<TellsOdoo> */
    private function tellersOf(OdooDomain $domain, string $name): array
    {
        $tellers = [];
        foreach ($this->container->tagged(Outbox::TELLERS) as $teller) {
            if ($teller->domain() === $domain && in_array($name, $teller->hears(), true)) {
                $tellers[] = $teller;
            }
        }

        return $tellers;
    }

    private static function asShopEvent(OdooEvent $event): ShopEvent
    {
        return new ShopEvent(
            domain: OdooDomain::from($event->domain),
            name: $event->name,
            of: new LocalRef(type: $event->local_type, id: $event->local_id, line: $event->local_line, version: $event->local_version),
            orderedBy: $event->ordered_by,
            storefrontCountry: $event->storefront_country,
            legalEntityId: $event->legal_entity_id,
            channel: $event->channel,
            facts: $event->facts ?? [],
        );
    }
}
