<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelection;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformPagination;
use App\Services\PlatformAdmin\PlatformSupportIssues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One market's support issues, and the assignment of one of them to a named employee (GCC-20 level 2, L2-1).
 *
 * ONE market only, like the other drill-downs: `all` is the same 422 the report and the export answer, because a list across markets would put the
 * issues of a market the operator may not see next to the ones they may.
 *
 * The assignment is the first act of this API that changes business data, so it carries what every such act carries: the daily-operations LEVEL, a
 * capability of its own that no grant holds by default, a fresh second factor, and an audit line naming the market, who the issue went from and who it
 * went to, written in the same transaction ({@see PlatformAdminActs}). It grants the assignee nothing -- see {@see PlatformSupportIssues}.
 */
class SupportIssueController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformSupportIssues $issues,
        private readonly PlatformAdminActs $acts,
        private readonly PlatformPanelHand $hand,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: "One market's support issues, newest first",
        description: 'For ONE market (`market`, required), at most 50 to a page. Each issue gives its id, its subject, its type, its priority, its status, when it was raised and who it is assigned to. WHAT THE CUSTOMER WROTE IS NOT IN IT, and neither is the customer: an operator deciding who takes an issue needs its kind and its age, not its contents, and what personal data a phone may show is the owner\'s decision and has not been taken. An issue that records no market is the default market\'s, as every unmarked row of this platform is.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        $this->refuseWhileTheTableCannotAnswer();

        $pagination = PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE);
        $page = $this->issues->ofMarket(market: $selection->requested, offset: $pagination->offset(), limit: $pagination->perPage);

        return PlatformAdminResponses::data(data: $page['issues'], meta: [
            'scope' => $selection->scope,
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'page' => $pagination->page,
            'per_page' => $pagination->perPage,
            'total' => $page['total'],
            'has_more' => $pagination->offset() + $pagination->perPage < $page['total'],
        ]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Assign one support issue to a named employee',
        description: 'The body is `assignee_id`, the employee who is to take the issue. The MARKET IS THE ISSUE\'S and is never sent: an operator who may not see that market is refused, and so is an employee whose own country scope does not include it -- so one market\'s work cannot be put on another market\'s employee by an operator who may see both. Assigning writes who, when and by whom, and NOTHING else: no permission, role or country scope of the assignee is touched, because granting a permission is a level-3 act and is not authorised. Answers who the issue went from and who it went to.',
        idempotent: true,
    )]
    public function assign(Request $request, int $id): JsonResponse
    {
        $this->refuseWhileTheTableCannotAnswer();

        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $assigneeId = PlatformAdminBody::id(request: $request, field: 'assignee_id');

        return $this->acts->carryOut(request: $request, act: function () use ($principal, $id, $assigneeId): PlatformAdminAct {
            $moved = $this->issues->assign(principal: $principal, issueId: $id, assigneeId: $assigneeId);

            return new PlatformAdminAct(
                market: $moved['market'],
                answer: $moved,
                before: ['assigned_to' => $moved['from']],
                after: ['assigned_to' => $moved['to']],
                detail: ['issue_id' => $moved['id'], 'from' => $moved['from'], 'to' => $moved['to']],
            );
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Close a support issue, or open it again',
        description: 'The body is `status`: `open` or `close`, the two states of the panel\'s own switch. The MARKET IS THE ISSUE\'S and is never sent. The customer is written nothing.',
        idempotent: true,
    )]
    public function setStatus(Request $request, int $id): JsonResponse
    {
        $this->refuseWhileTheTableCannotAnswer();

        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $status = PlatformAdminBody::oneOf(request: $request, field: 'status', allowed: PlatformSupportIssues::STATUSES);
        $market = $this->issues->marketOfIssue(principal: $principal, issueId: $id);

        return $this->hand->carry(request: $request, market: $market, module: PlatformPanelHand::SUPPORT, work: fn (): JsonResponse => $this->acts->carryOut(
            request: $request,
            act: function () use ($principal, $id, $status): PlatformAdminAct {
                $moved = $this->issues->setStatus(principal: $principal, issueId: $id, status: $status);

                return new PlatformAdminAct(
                    market: $moved['market'],
                    answer: $moved,
                    before: ['status' => $moved['from']],
                    after: ['status' => $moved['to']],
                    detail: ['issue_id' => $moved['id']],
                );
            },
        ));
    }

    /**
     * The code of this action can be deployed before the migration that gives an issue a market has run, exactly as the API itself can: until it has,
     * this part answers that the service is unavailable rather than narrowing by a column that is not there.
     *
     * @throws PlatformAdminApiException
     */
    private function refuseWhileTheTableCannotAnswer(): void
    {
        if (!$this->issues->isReady()) {
            throw PlatformAdminApiException::supportIssuesNotMigrated();
        }
    }
}
