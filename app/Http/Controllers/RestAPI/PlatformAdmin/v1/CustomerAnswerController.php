<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformCustomerAnswers;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformSupportIssues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a customer wrote to support, and an answer to them. */
class CustomerAnswerController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformCustomerAnswers $answers,
        private readonly PlatformSupportIssues $issues,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'What was written about one support issue',
        description: 'The words of the customer and of the desk, oldest first, and how many pictures each came with. Who the customer is, is not said.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);

        return $this->answer(request: $request, market: $this->marketOf(request: $request, issueId: $id), module: PlatformPanelHand::SUPPORT, read: fn (): array => $this->answers->read(principal: $principal, issueId: $id));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Answer a customer',
        description: 'The body is `text`, as long as `longest` allows, and `seen`, the `last_id` that was read. The customer reads it where they read the answers of the panel, and the issue is open again.',
        idempotent: false,
    )]
    public function store(Request $request, int $id): JsonResponse
    {
        $principal = $this->principal(request: $request);
        $market = $this->marketOf(request: $request, issueId: $id);
        $text = PlatformAdminBody::text(request: $request, field: 'text', limit: PlatformCustomerAnswers::LONGEST);
        $seen = PlatformAdminBody::count(request: $request, field: 'seen');

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::SUPPORT, act: function () use ($principal, $id, $text, $seen): PlatformAdminAct {
            $answered = $this->answers->answer(principal: $principal, issueId: $id, text: $text, seen: $seen);

            return new PlatformAdminAct(market: $answered['market'], answer: $answered, before: ['last_id' => $seen], after: ['last_id' => $answered['last_id']], detail: ['issue_id' => $id]);
        });
    }

    /** @throws PlatformAdminApiException when issues have no market yet, or this one is not of the operator's */
    private function marketOf(Request $request, int $issueId): string
    {
        return $this->issues->isReady()
            ? $this->issues->marketOfIssue(principal: $this->principal(request: $request), issueId: $issueId)
            : throw PlatformAdminApiException::supportIssuesNotMigrated();
    }
}
