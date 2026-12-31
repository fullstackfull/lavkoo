<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooEvent;
use App\Models\Odoo\OdooWriteRow;
use App\Services\Odoo\Data\RemoteRef;

/** What a person says about a write whose end nobody knows. */
class UnknownWrites
{
    public function __construct(private readonly ScopeBook $scopes, private readonly Reader $reader, private readonly Trail $trail)
    {
    }

    /** They looked in Odoo and it is not there: it may be sent again. */
    public function isNotThere(int $writeId, int $adminId, string $reason): bool
    {
        return $this->decide($writeId, $adminId, ['state' => OdooWriteRow::NOT_DONE, 'reason' => 'person_says_not_there'], $reason);
    }

    /**
     * It is this record of Odoo. That it exists in the company of the scope is looked up; that it is the right one is their word.
     *
     * @throws OdooStoppedHere
     */
    public function isThisOne(int $writeId, int $remoteId, int $adminId, string $reason): bool
    {
        $row = OdooWriteRow::query()->findOrFail($writeId);
        $scope = $this->scopes->byId($row->scope_id) ?? throw new OdooStoppedHere('scope_unknown');
        if ($this->reader->one($scope, new RemoteRef($row->model, $remoteId), []) === null) {
            throw new OdooStoppedHere('target_not_in_company');
        }

        return $this->decide($writeId, $adminId, ['state' => OdooWriteRow::FOUND, 'remote_id' => $remoteId, 'reason' => 'person_says_this_one'], $reason);
    }

    /** @param array<string, mixed> $decision */
    private function decide(int $writeId, int $adminId, array $decision, string $reason): bool
    {
        $isDecided = OdooWriteRow::query()->whereKey($writeId)->where('state', OdooWriteRow::UNKNOWN)
            ->update($decision + ['decided_by' => $adminId, 'decided_at' => now()]) === 1;
        if ($isDecided) {
            $row = OdooWriteRow::query()->findOrFail($writeId);
            OdooEvent::query()->whereKey($row->event_id)->where('state', OdooEvent::NEEDS_PERSON)->update(['state' => OdooEvent::WAITING, 'due_at' => now()]);
            $this->trail->write('unknown_write_decided', $row->name . ' #' . $row->id, after: $decision, adminId: $adminId, scopeId: $row->scope_id, reason: $reason);
        }

        return $isDecided;
    }
}
