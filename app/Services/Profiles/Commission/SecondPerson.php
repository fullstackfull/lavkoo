<?php

namespace App\Services\Profiles\Commission;

use App\Models\Admin;
use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use App\Services\ApprovalEngine;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Approvals\SecondApprover;
use App\Services\Profiles\ProfileRefusedException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The second person of everything about what people earn: an agreement, a statement, a payment made outside the shop, an amount entered by hand. The approvals of the
 * platform keep the request and see to it that nobody agrees to what they asked for; what follows from the answer happens in the moment it is saved, whichever page gave it.
 */
class SecondPerson
{
    /** The door of the panel that these requests belong to. */
    public const MODULE = 'creator_commissions';

    private const PREFIX = 'creator_';

    public function __construct(private readonly ApprovalEngine $engine, private readonly ApprovalAccess $access)
    {
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @throws ProfileRefusedException
     */
    public function ask(string $workflow, ?Model $subject, int $by, ?string $note = null, ?float $amount = null, ?string $currency = null, ?array $payload = null): ApprovalRequest
    {
        SecondApprover::tablesAreReady() || throw new ProfileRefusedException(translate('a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations'));

        return $this->engine->open(
            workflow: $workflow, subject: $subject, amount: $amount, requestedBy: $by, requestedByType: ApprovalAccess::ASKED_BY_AN_ADMIN, payload: $payload, note: $note, currency: $currency,
            permission: self::MODULE, liveKey: $subject === null ? null : "$workflow:{$subject->getKey()}",
        );
    }

    /**
     * @return Collection<int, ApprovalRequest> what waits, by the number of what it is about
     */
    public function waiting(?string $workflow = null): Collection
    {
        $requests = ApprovalRequest::query()->when($workflow === null, static fn ($all) => $all->where('permission', self::MODULE), static fn ($some) => $some->where('workflow', $workflow))->waiting()->oldest('id')->get();

        return $workflow === null ? $requests : $requests->keyBy(static fn (ApprovalRequest $request): int => (int) ($request->subject_id ?? $request->id));
    }

    /** @throws ProfileRefusedException */
    public function answer(ApprovalRequest $request, bool $agrees, Admin $admin, ?string $note = null): void
    {
        $decide = $agrees ? $this->engine->approve(...) : $this->engine->reject(...);
        $refusal = str_starts_with($request->workflow, self::PREFIX) ? $this->access->refusal(request: $request, admin: $admin) : 'approval_request_not_found';
        $refusal ??= ($decide($request, actorId: $admin->getKey(), actorType: ApprovalAccess::ASKED_BY_AN_ADMIN, actorName: $admin->name, note: $note))['reason'] ?? null;
        $refusal === null || throw new ProfileRefusedException(translate($refusal));
    }

    public function isThere(Admin $admin): bool
    {
        return $this->access->somebodyElseMayDecide(admin: $admin, modules: [self::MODULE]);
    }

    /** Called when a request of the approvals was saved: what was asked for happens, in the same transaction as the answer. */
    public static function heard(ApprovalRequest $request): void
    {
        if (!$request->wasChanged('status') || !str_starts_with((string) $request->workflow, self::PREFIX) || $request->isPending()) {
            return;
        }
        $by = ApprovalDecision::query()->where('approval_request_id', $request->id)->latest('id')->value('actor_id');
        $said = ['agreed' => $request->isApproved(), 'by' => $by === null ? null : (int) $by];
        match ($request->workflow) {
            CommissionRules::WORKFLOW => app(CommissionRules::class)->decided((int) $request->subject_id, ...$said),
            CommissionStatements::WORKFLOW => app(CommissionStatements::class)->decided((int) $request->subject_id, ...$said),
            CommissionStatements::WORKFLOW_PAID => app(CommissionStatements::class)->paymentDecided((int) $request->subject_id, ...$said),
            CommissionStatements::WORKFLOW_ENTRY => app(CommissionStatements::class)->entryDecided($request, ...$said),
            default => null,
        };
    }
}
