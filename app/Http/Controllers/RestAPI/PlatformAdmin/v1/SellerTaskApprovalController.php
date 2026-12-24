<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\MarketSelection;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformPagination;
use App\Services\PlatformAdmin\PlatformSellerTaskApprovals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The platform's decisions about one market's shops' DELEGATED tasks, and the taking of one (GCC-20 level 2, L2-6).
 *
 * ONE market for both halves, named with `market` and validated by the selector, and the shop has to SELL in it. **A decision grants nothing**: the
 * three tasks of the scope are keys of the shop's own permission catalogue, and an approval only lets a permission the shop's owner already delegated
 * go on applying while `gcc.seller.task_approvals` is on. There is no shape of this route that gives a member of a shop's team a power their own role
 * does not list, which is why it is the last act of this class and not of the one above it.
 */
class SellerTaskApprovalController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformSellerTaskApprovals $approvals,
        private readonly PlatformAdminActs $acts,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "One market's decisions about its shops' delegated tasks",
        description: 'For ONE market (`market`, required; `all` is `422 one_market_only`), at most 50 to a page, newest first. The WHOLE log and not only what is in force, because a decision that was reversed is what a reader most wants to see. Each row gives the shop, the task, the decision, who took it, when, and why. The answer also carries, in its meta, the three tasks in scope with what each one is, the two decisions a row may hold, the tasks deliberately NOT in scope and why, and whether the enforcement switch is on at all.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $selection = $this->oneMarket(request: $request);
        $pagination = PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE);
        $page = $this->approvals->ofMarket(market: $selection->requested, offset: $pagination->offset(), limit: $pagination->perPage);

        return PlatformAdminResponses::data(data: $page['approvals'], meta: [
            'scope' => $selection->scope,
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'page' => $pagination->page,
            'per_page' => $pagination->perPage,
            'total' => $page['total'],
            'has_more' => $pagination->offset() + $pagination->perPage < $page['total'],
            'tasks_in_scope' => PlatformSellerTaskApprovals::TASKS,
            'decisions' => PlatformSellerTaskApprovals::DECISIONS,
            'not_in_scope' => PlatformSellerTaskApprovals::NOT_IN_SCOPE,
            // Whether a decision taken here is enforced at all today. It ships OFF, and off means a shop's own team is held to exactly what its
            // owner delegated and to nothing else -- so an operator reading this screen can tell a decision that bites from one that is recorded
            // for when the switch is turned on.
            'enforced' => $this->enforced(),
        ]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "Decide whether one shop's team may carry out one delegated task",
        description: 'For ONE market (`market`, required). The body is `seller_id`, `task` -- one of `payouts.request`, `promotions.manage`, `staff.manage` -- `decision`, which is `approved` or `withheld`, and an optional `note` saying why. Any other task is `422 invalid_field` with the three in the answer; any other decision is the same on `decision`; a shop that does not sell in this market is `404 shop_not_in_market`, one answer for an id that is not a shop, is no longer approved, or trades elsewhere. **It grants nothing**: an approval lets a permission the shop\'s owner already delegated go on applying, and withholding one only narrows, so no member of a shop\'s team gains anything their role does not list. The log is append-only -- a reversal is a second row -- the answer carries `from` and `to`, and the audit line carries the row id, the task and the decision rather than the note.',
        idempotent: false,
    )]
    public function decide(Request $request): JsonResponse
    {
        $market = $this->oneMarket(request: $request)->requested;
        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $sellerId = PlatformAdminBody::id(request: $request, field: 'seller_id');
        $task = PlatformAdminBody::text(request: $request, field: 'task', limit: 64);
        $decision = PlatformAdminBody::text(request: $request, field: 'decision', limit: 16);
        $note = $this->noteOf(request: $request);

        return $this->acts->carryOut(request: $request, act: function () use ($principal, $market, $sellerId, $task, $decision, $note): PlatformAdminAct {
            $decided = $this->approvals->decide(principal: $principal, market: $market, sellerId: $sellerId, task: $task, decision: $decision, note: $note);

            return new PlatformAdminAct(
                market: $market,
                answer: $decided,
                before: ['decision' => $decided['from']],
                after: ['decision' => $decided['to']],
                detail: ['approval_id' => $decided['id'], 'seller_id' => $decided['seller_id'], 'task' => $decided['task'], 'decision' => $decided['to']],
            );
        });
    }

    /** Whether a decision recorded here is read by the seller's own permission machinery today. */
    private function enforced(): bool
    {
        return filter_var(config('gcc.seller.task_approvals', false), FILTER_VALIDATE_BOOLEAN);
    }

    /** The operator's reason, which is optional: a decision stands on its own, and an absent note is not a blank one. */
    private function noteOf(Request $request): ?string
    {
        $given = $request->input('note');

        if ($given === null || $given === '') {
            return null;
        }

        return PlatformAdminBody::text(request: $request, field: 'note', limit: PlatformSellerTaskApprovals::NOTE_LIMIT);
    }

    /** @throws PlatformAdminApiException */
    private function oneMarket(Request $request): MarketSelection
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        if (!$this->approvals->isReady()) {
            throw PlatformAdminApiException::sellerTaskApprovalsNotMigrated();
        }

        return $selection;
    }
}
