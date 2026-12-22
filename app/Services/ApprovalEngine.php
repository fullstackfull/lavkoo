<?php

namespace App\Services;

use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One reusable maker-checker engine for every workflow that needs approval (Phase 3 — spec item 82).
 *
 * The specification asks for this by name — "Do not implement separate approval logic for every
 * module" — and the codebase proves the need: settlement-approve, settlement-pay, payout-approve and
 * payout-pay were each written by hand. New workflows use this instead, and old ones can adopt it
 * gradually.
 *
 * The two rules that make dual-control real rather than cosmetic, both enforced here:
 *
 *   1. **The maker cannot be a checker.** The person who requested an action cannot approve it.
 *   2. **One approver counts once.** A single person cannot supply two of the two approvals a
 *      large refund needs — asked under the lock of the request and held by a unique key behind it,
 *      so a race cannot beat it.
 *
 * The engine records who approved what through AuditLogger, so an approval is on the unified trail
 * automatically. It does not itself perform the approved action — the caller decides what happens
 * when `open()` returns a request that has reached `approved`, using the stored payload. Keeping the
 * decision and the effect separate is what lets one engine serve refunds, payouts and price changes
 * alike.
 */
class ApprovalEngine
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Open an approval request. Returns null only if the table is absent.
     *
     * A request that stands for one change made once also names who may decide it (`permission`, `country`), the fingerprint it is found by
     * while it is open (`liveKey`, unique) and when it stops counting (`expiresAt`). A payout names none of them.
     */
    public function open(
        string $workflow,
        array|object|null $subject = null,
        ?float $amount = null,
        int $requiredApprovals = 1,
        int|string|null $requestedBy = null,
        ?string $requestedByType = null,
        ?array $payload = null,
        ?string $note = null,
        ?string $currency = null,
        ?string $permission = null,
        ?string $country = null,
        ?string $liveKey = null,
        ?CarbonInterface $expiresAt = null,
    ): ?ApprovalRequest {
        if (!Schema::hasTable('approval_requests')) {
            return null;
        }

        [$subjectType, $subjectId] = $this->resolveSubject($subject);

        $request = ApprovalRequest::create([
            'reference' => $this->nextReference(),
            'workflow' => $workflow,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'status' => ApprovalRequest::STATUS_PENDING,
            'amount' => $amount,
            'currency' => $currency,
            'required_approvals' => max(1, $requiredApprovals),
            'requested_by' => $requestedBy,
            'requested_by_type' => $requestedByType,
            'payload' => $payload,
            'request_note' => $note,
        ] + array_filter([
            // Named only by a request that has them, so a payout is written the same way before and after the columns exist.
            'permission' => $permission,
            'country' => $country,
            'live_key' => $liveKey,
            'expires_at' => $expiresAt,
        ]));

        $this->audit->record(
            action: $workflow . '.approval_requested',
            subject: $request,
            context: ['reference' => $request->reference, 'amount' => $amount, 'required_approvals' => $request->required_approvals],
            country: $country,
        );

        return $request;
    }

    /**
     * Record an approval. Returns the fresh request; check its status for whether it is now approved.
     *
     * Everything is read under the lock of the request, so of two approvals that arrive together the second one is answered by what the
     * first one left behind and never by what it was handed.
     *
     * @return array{ok: bool, reason?: string, request?: ApprovalRequest}
     */
    public function approve(ApprovalRequest $request, int|string $actorId, string $actorType, ?string $actorName = null, ?string $note = null): array
    {
        return DB::transaction(function () use ($request, $actorId, $actorType, $actorName, $note) {
            $locked = $this->locked(request: $request);
            $refusal = $this->whyNobodyMayDecide(request: $locked, actorId: $actorId, actorType: $actorType);

            if ($refusal !== null) {
                return ['ok' => false, 'reason' => $refusal];
            }

            // Rule 2: one approver counts once. Asked under the lock, so a double-submit waits for the first answer and finds it; the
            // unique key of the table says the same thing to whatever does not come through here.
            if ($locked->decisions()->where(['actor_type' => $actorType, 'actor_id' => $actorId])->exists()) {
                return ['ok' => false, 'reason' => 'already_decided_by_this_actor'];
            }

            ApprovalDecision::create([
                'approval_request_id' => $locked->id,
                'decision' => ApprovalDecision::APPROVE,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'actor_name' => $actorName,
                'note' => $note,
            ]);

            $count = $locked->approvals_count + 1;
            $reached = $count >= $locked->required_approvals;

            $locked->forceFill([
                'approvals_count' => $count,
                'status' => $reached ? ApprovalRequest::STATUS_APPROVED : ApprovalRequest::STATUS_PENDING,
                'decided_at' => $reached ? now() : null,
            ] + ($reached ? $this->theSameTimeAgain(request: $locked) : []))->save();

            $this->audit->record(
                action: $locked->workflow . '.' . ($reached ? 'approved' : 'approval_added'),
                subject: $locked,
                context: ['reference' => $locked->reference, 'approvals' => $count . '/' . $locked->required_approvals],
                country: $locked->country,
            );

            return ['ok' => true, 'request' => $locked->fresh()];
        }, attempts: 3);
    }

    /**
     * Reject a request outright. A single rejection ends it, regardless of how many approvals it
     * would otherwise need — a checker who sees a problem stops the action, they do not out-vote it.
     *
     * @return array{ok: bool, reason?: string, request?: ApprovalRequest}
     */
    public function reject(ApprovalRequest $request, int|string $actorId, string $actorType, ?string $actorName = null, ?string $note = null): array
    {
        return DB::transaction(function () use ($request, $actorId, $actorType, $actorName, $note) {
            $locked = $this->locked(request: $request);
            $refusal = $this->whyNobodyMayDecide(request: $locked, actorId: $actorId, actorType: $actorType);

            if ($refusal !== null) {
                return ['ok' => false, 'reason' => $refusal];
            }

            ApprovalDecision::updateOrCreate(
                ['approval_request_id' => $locked->id, 'actor_type' => $actorType, 'actor_id' => $actorId],
                ['decision' => ApprovalDecision::REJECT, 'actor_name' => $actorName, 'note' => $note]
            );

            $locked->forceFill([
                'status' => ApprovalRequest::STATUS_REJECTED,
                'decided_at' => now(),
                'decision_note' => $note,
            ] + ($locked->live_key === null ? [] : ['live_key' => null]))->save();

            $this->audit->record(
                action: $locked->workflow . '.rejected',
                subject: $locked,
                context: ['reference' => $locked->reference],
                country: $locked->country,
            );

            return ['ok' => true, 'request' => $locked->fresh()];
        }, attempts: 3);
    }

    private function locked(ApprovalRequest $request): ?ApprovalRequest
    {
        return ApprovalRequest::query()->whereKey($request->getKey())->lockForUpdate()->first();
    }

    /** Why this request takes no decision from this person as it stands now, or null when it does. */
    private function whyNobodyMayDecide(?ApprovalRequest $request, int|string $actorId, string $actorType): ?string
    {
        return match (true) {
            $request === null, !$request->isPending() => 'not_pending',
            $request->hasLapsed() => 'the_request_has_lapsed',
            // Rule 1: the maker cannot be a checker.
            (string) $request->requested_by === (string) $actorId && $request->requested_by_type === $actorType => 'the_person_who_requested_cannot_approve',
            default => null,
        };
    }

    /**
     * An approval counts for as long as the request was given to be answered, from the moment it is answered: one answered in its last hour
     * would otherwise lapse before the person who asked could use it.
     *
     * @return array<string, CarbonInterface>
     */
    private function theSameTimeAgain(ApprovalRequest $request): array
    {
        return $request->expires_at === null || $request->created_at === null
            ? []
            : ['expires_at' => now()->addSeconds((int) abs($request->created_at->diffInSeconds($request->expires_at)))];
    }

    /**
     * @return array{0: ?string, 1: int|string|null}
     */
    private function resolveSubject(array|object|null $subject): array
    {
        if ($subject === null) {
            return [null, null];
        }
        if (is_array($subject)) {
            return [$subject['type'] ?? null, $subject['id'] ?? null];
        }

        return [get_class($subject), $subject->getKey() ?? ($subject->id ?? null)];
    }

    private function nextReference(): string
    {
        do {
            $reference = 'APR-' . now()->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while (ApprovalRequest::where('reference', $reference)->exists());

        return $reference;
    }
}
