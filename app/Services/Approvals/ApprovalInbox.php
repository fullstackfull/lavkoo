<?php

namespace App\Services\Approvals;

use App\Models\Admin;
use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use App\Services\Profiles\Commission\SecondPerson;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The approvals inbox: who it is open to, what each administrator finds in it, and how a waiting change reads there.
 *
 * It was the marketplace module's own screen while payouts were all it held. It still is while no setting asks for a second person. Once one
 * does, whoever holds the module of a guarded action may open it, and finds only what {@see ApprovalAccess} says they may decide and what
 * they asked for themselves.
 */
final class ApprovalInbox
{
    /** The view of requests nobody answered in time. It is not a status of the row: the row says when it stopped counting. */
    public const LAPSED = 'lapsed';

    private const PAGE = 30;

    public function __construct(
        private readonly ApprovalAccess $access,
        private readonly SecondApproverSettings $settings,
    ) {
    }

    public function isOpenTo(Admin $admin): bool
    {
        return $this->isTheirsAnyway(admin: $admin)
            || ($this->holdsChanges() && $this->access->holdsAny(admin: $admin, modules: ApprovalAccess::MODULES_OF_THE_INBOX));
    }

    /** Whether a change of the panel can be in it, and with it the requests nobody answered in time. A payout never lapses. */
    public function holdsChanges(): bool
    {
        return $this->settings->anyIsOn();
    }

    /** Whether the menu names it on its own, for somebody the marketplace section, which lists it, is not drawn for. */
    public function needsItsOwnEntry(Admin $admin): bool
    {
        return !$this->isTheirsAnyway(admin: $admin) && $this->isOpenTo(admin: $admin);
    }

    /** @return LengthAwarePaginator<int, ApprovalRequest>|Collection<int, ApprovalRequest> */
    public function requests(Admin $admin, ?string $workflow, ?string $status): LengthAwarePaginator|Collection
    {
        if (!Schema::hasTable('approval_requests')) {
            return collect();
        }

        $requests = $this->access->visibleTo(admin: $admin)->when($workflow, fn ($query, $named) => $query->where('workflow', $named));

        match ($status) {
            null, '', ApprovalRequest::STATUS_PENDING => $requests->waiting(),
            self::LAPSED => $requests->lapsed(),
            default => $requests->where('status', $status),
        };

        // What waits is answered in the order it was asked; what was answered is read from the last of it back.
        return in_array($status, [null, '', ApprovalRequest::STATUS_PENDING], true)
            ? $requests->oldest('id')->paginate(self::PAGE)
            : $requests->latest('id')->paginate(self::PAGE);
    }

    /** @return list<string> the kinds of request this administrator has anything of */
    public function workflows(Admin $admin): array
    {
        return Schema::hasTable('approval_requests')
            ? $this->access->visibleTo(admin: $admin)->select('workflow')->distinct()->pluck('workflow')->filter()->values()->all()
            : [];
    }

    /**
     * Who asked for each request of a page, by the request's id: an administrator's name. A shop's payout names its shop as it always did.
     *
     * @param iterable<ApprovalRequest> $requests
     * @return array<int, string>
     */
    public function namesOfTheAskers(iterable $requests): array
    {
        // Spread and not collect(): a page of results turned into an array is its page numbers and links, with the rows one level down.
        $asked = collect([...$requests])->filter(static fn (ApprovalRequest $request): bool => $request->requested_by_type === ApprovalAccess::ASKED_BY_AN_ADMIN);
        $names = $asked->isEmpty() ? collect() : Admin::query()->whereKey($asked->pluck('requested_by')->unique()->all())->pluck('name', 'id');

        return $asked->mapWithKeys(static fn (ApprovalRequest $request): array => [(int) $request->getKey() => (string) ($names[$request->requested_by] ?? '')])
            ->filter()->all();
    }

    /**
     * Who has signed each request of a page so far, by the request's id.
     *
     * @param iterable<ApprovalRequest> $requests
     * @return array<int, list<ApprovalDecision>>
     */
    public function signaturesOn(iterable $requests): array
    {
        $ids = collect([...$requests])->map(static fn (ApprovalRequest $request): int => (int) $request->getKey());

        return $ids->isEmpty() || !Schema::hasTable('approval_decisions')
            ? []
            : ApprovalDecision::query()->whereIn('approval_request_id', $ids->all())->oldest('id')->get()->groupBy('approval_request_id')->map->all()->all();
    }

    /** The thing a request is about, named as a person names it, with its number. */
    public function subjectOf(ApprovalRequest $request): ?string
    {
        if (!$request->subject_type) {
            return null;
        }

        $named = match (class_basename($request->subject_type)) {
            'VendorPayoutRequest' => translate('payout_request'),
            'RefundRequest' => translate('refund_request'),
            'Order', 'order' => translate('order'),
            'ProfileCommissionRule' => translate('agreement'),
            'ProfileStatement' => translate('statement_of_a_person'),
            default => class_basename($request->subject_type),
        };

        return $named . ' #' . $request->subject_id;
    }

    /** The amount of a request in the money it is in. A payout names none here and is printed as the platform prints money, as it always was. */
    public function amountOf(ApprovalRequest $request): string
    {
        return match (true) {
            $request->amount === null => '—',
            (GuardedAction::ofWorkflow($request->workflow) === null && $request->permission !== SecondPerson::MODULE) || $request->currency === null => setCurrencySymbol($request->amount),
            default => amountWithCode(amount: $request->amount, currencyCode: $request->currency),
        };
    }

    private function isTheirsAnyway(Admin $admin): bool
    {
        return $this->access->holdsAny(admin: $admin, modules: [ApprovalAccess::MODULE_OF_A_PAYOUT]);
    }
}
