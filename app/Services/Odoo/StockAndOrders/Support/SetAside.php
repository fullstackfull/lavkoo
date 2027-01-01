<?php

namespace App\Services\Odoo\StockAndOrders\Support;

use App\Models\OdooSetAside;
use App\Services\Odoo\Data\OdooScope;

/** What was not taken or not told, with its reason, until a person decides or the reason is gone. One row for a subject, however often it comes back. */
class SetAside
{
    /** @param array<string, mixed> $facts figures and numbers of records; nothing of a person */
    public function put(OdooScope $scope, string $subject, string $reason, array $facts = []): void
    {
        $standing = OdooSetAside::query()->firstOrNew(['scope_id' => $scope->id, 'subject' => $subject]);
        // A person who saw these very facts and left it so is not asked again.
        if ($standing->exists && $standing->state === OdooSetAside::LEFT && $standing->reason === $reason && $standing->facts == $facts) {
            return;
        }
        $standing->fill(['reason' => $reason, 'facts' => $facts, 'state' => OdooSetAside::OPEN, 'decided_by' => null, 'decided_at' => null])->save();
    }

    /** The reason is gone: this one, or whichever it was. */
    public function clear(OdooScope $scope, string $subject, ?string $reason = null): void
    {
        OdooSetAside::query()->where(['scope_id' => $scope->id, 'subject' => $subject, 'state' => OdooSetAside::OPEN] + ($reason === null ? [] : ['reason' => $reason]))->delete();
    }
}
