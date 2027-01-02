<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooApproval;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\StatesAnAmount;
use App\Services\Odoo\Data\OdooScope;

/** An approval holds for one write as it was shown: the target, the version and every value. Whatever of them changes afterwards needs a new one. */
class Approvals
{
    public const ASKED = 'asked';

    public const GIVEN = 'given';

    public const REFUSED = 'refused';

    public const OVERTAKEN = 'overtaken';

    public function __construct(private readonly Trail $trail)
    {
    }

    /** Null when the write may go on, or why not. The first time it is asked for, a person finds it in the list. */
    public function stands(OdooScope $scope, OdooWrite $write, string $digest): ?string
    {
        $kind = $write->needsApproval();
        if ($kind === null) {
            return null;
        }
        $of = $write->of();
        $same = ['scope_id' => $scope->id, 'name' => $write->name(), 'local_type' => $of->type, 'local_id' => $of->id, 'local_line' => $of->line];
        $approval = OdooApproval::query()->createOrFirst($same + ['digest' => $digest], [
            'kind' => $kind, 'local_version' => $of->version,
            'amount' => $write instanceof StatesAnAmount ? $write->amount() : null,
            'currency' => $write instanceof StatesAnAmount ? $write->currency() : null,
            'state' => self::ASKED,
        ]);
        if ($approval->wasRecentlyCreated) {
            OdooApproval::query()->where($same)->whereKeyNot($approval->id)->whereIn('state', [self::ASKED, self::GIVEN])->update(['state' => self::OVERTAKEN]);
        }

        return match ($approval->state) {
            self::GIVEN => null,
            self::REFUSED => 'approval_refused',
            self::OVERTAKEN => 'approval_overtaken',
            default => 'needs_approval',
        };
    }

    /** One decision, once. False when somebody decided before, or when what was shown has changed since. */
    public function decide(int $approvalId, bool $isGiven, int $adminId, ?string $reason = null): bool
    {
        $state = $isGiven ? self::GIVEN : self::REFUSED;
        $decided = OdooApproval::query()->whereKey($approvalId)->where('state', self::ASKED)
            ->update(['state' => $state, 'decided_by' => $adminId, 'decided_at' => now(), 'reason' => $reason]) === 1;
        if ($decided) {
            $approval = OdooApproval::query()->findOrFail($approvalId);
            $this->trail->write('approval_' . $state, $approval->name . ' ' . $approval->local_type . ' ' . $approval->local_id, adminId: $adminId, scopeId: $approval->scope_id, reason: $reason);
        }

        return $decided;
    }
}
