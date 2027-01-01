<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooApproval;
use App\Models\Odoo\OdooConflict;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooHeard;
use App\Models\Odoo\OdooScopeRow;
use App\Models\Odoo\OdooWriteRow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Everything that waits for a person, and what they may say to it. */
class WaitingRoom
{
    public const APPROVALS = 'approvals';

    public const CONFLICTS = 'conflicts';

    public const UNKNOWN = 'unknown';

    public const EVENTS = 'events';

    public const HEARD = 'heard';

    public const KINDS = [self::APPROVALS, self::UNKNOWN, self::CONFLICTS, self::EVENTS, self::HEARD];

    public function __construct(private readonly Approvals $approvals, private readonly Trail $trail)
    {
    }

    /** @return array<string, int> by kind */
    public function counts(?int $scopeId = null): array
    {
        return array_combine(self::KINDS, array_map(fn (string $kind): int => $this->waiting($kind, $scopeId)->count(), self::KINDS));
    }

    public function waiting(string $kind, ?int $scopeId = null): Builder
    {
        $rows = match ($kind) {
            self::APPROVALS => OdooApproval::query()->where('state', Approvals::ASKED),
            self::CONFLICTS => OdooConflict::query()->where('state', ChangesOfBoth::OPEN),
            self::UNKNOWN => OdooWriteRow::query()->where('state', OdooWriteRow::UNKNOWN),
            self::EVENTS => OdooEvent::query()->whereIn('state', [OdooEvent::NEEDS_PERSON, OdooEvent::FAILED]),
            self::HEARD => OdooHeard::query()->where('state', OdooHeard::NEEDS_PERSON),
        };

        return $rows->when($scopeId !== null, static fn (Builder $query): Builder => $query->where('scope_id', $scopeId))->orderBy('id');
    }

    public function answerApproval(int $approvalId, bool $isGiven, int $adminId, ?string $reason): bool
    {
        if (!$this->approvals->decide($approvalId, $isGiven, $adminId, $reason)) {
            return false;
        }
        $approval = OdooApproval::query()->findOrFail($approvalId);
        $events = OdooWriteRow::query()->where($approval->only(['scope_id', 'name', 'local_type', 'local_id', 'local_line']))->whereNotNull('event_id')->pluck('event_id');
        OdooEvent::query()->whereKey($events)->where('state', OdooEvent::HELD)->update(['due_at' => now()]);

        return true;
    }

    /** @param string $shown what `shown()` said of the two values the person saw: a decision is for these two and no others */
    public function answerConflict(int $conflictId, string $wins, string $shown, int $adminId): bool
    {
        if (!in_array($wins, [ChangesOfBoth::SHOP, ChangesOfBoth::ODOO], true)) {
            return false;
        }

        return DB::transaction(function () use ($conflictId, $wins, $shown, $adminId): bool {
            $conflict = OdooConflict::query()->whereKey($conflictId)->where('state', ChangesOfBoth::OPEN)->lockForUpdate()->first();
            if ($conflict === null || !hash_equals(self::shown($conflict), $shown)) {
                return false;
            }
            $conflict->update(['state' => $wins, 'decided_by' => $adminId, 'decided_at' => now()]);
            $this->readAgain(OdooHeard::query()->where($conflict->only(['scope_id', 'domain', 'model', 'remote_id'])));
            OdooEvent::query()->where($conflict->only(['scope_id', 'domain', 'local_type', 'local_id']))->where('state', OdooEvent::HELD)->update(['due_at' => now()]);
            $this->trail->write('conflict_decided', $conflict->local_type . ' ' . $conflict->local_id . ' ' . $conflict->field, before: $conflict->only(['here', 'there']), after: ['wins' => $wins], adminId: $adminId, scopeId: $conflict->scope_id);

            return true;
        });
    }

    /** It is worked once more. A write whose end is unknown is still only looked for. */
    public function tellAgain(int $eventId, int $adminId): bool
    {
        return $this->changeEvent($eventId, ['state' => OdooEvent::WAITING, 'attempts' => 0, 'due_at' => now()], 'event_again', $adminId);
    }

    /** Never while a write of it may have arrived: that would hide a document that stands in Odoo. */
    public function leaveOut(int $eventId, int $adminId, string $reason): bool
    {
        $mayBeThere = OdooWriteRow::query()->where('event_id', $eventId)->whereIn('state', OdooWriteRow::MAY_BE_THERE)->exists();

        return !$mayBeThere && $this->changeEvent($eventId, ['state' => OdooEvent::LEFT_OUT, 'reason' => 'person_left_it_out'], 'event_left_out', $adminId, $reason);
    }

    public function putInScope(int $eventId, int $scopeId, int $adminId): bool
    {
        $isUnsettled = OdooEvent::query()->whereKey($eventId)->whereNull('scope_id')->exists() && OdooScopeRow::query()->whereKey($scopeId)->where('is_open', true)->exists();

        return $isUnsettled && $this->changeEvent($eventId, ['scope_id' => $scopeId, 'state' => OdooEvent::WAITING, 'reason' => null, 'due_at' => now()], 'event_put_in_scope', $adminId);
    }

    public function hearAgain(int $heardId, int $adminId): bool
    {
        $heard = OdooHeard::query()->whereKey($heardId)->where('state', OdooHeard::NEEDS_PERSON)->first();
        if ($heard === null) {
            return false;
        }
        $this->readAgain(OdooHeard::query()->whereKey($heardId));
        $this->trail->write('heard_again', $heard->model . ' ' . $heard->remote_id, adminId: $adminId, scopeId: $heard->scope_id);

        return true;
    }

    /** Reads what was heard before once more, and soon. */
    public function readAgain(Builder $heard): void
    {
        foreach ((clone $heard)->get(['scope_id', 'domain', 'model']) as $row) {
            OdooCursor::query()->where($row->only(['scope_id', 'domain', 'model']))->update(['hinted_at' => now()]);
        }
        $heard->update(['state' => OdooHeard::WAITING, 'attempts' => 0, 'due_at' => now()]);
    }

    public static function shown(OdooConflict $conflict): string
    {
        return hash('sha256', $conflict->here . "\0" . $conflict->there);
    }

    /** @param array<string, mixed> $changes */
    private function changeEvent(int $eventId, array $changes, string $what, int $adminId, ?string $reason = null): bool
    {
        $isChanged = OdooEvent::query()->whereKey($eventId)->whereIn('state', [OdooEvent::NEEDS_PERSON, OdooEvent::FAILED])->update($changes) === 1;
        if ($isChanged) {
            $event = OdooEvent::query()->findOrFail($eventId);
            $this->trail->write($what, $event->name . ' ' . $event->local_type . ' ' . $event->local_id, adminId: $adminId, scopeId: $event->scope_id, reason: $reason);
        }

        return $isChanged;
    }
}
