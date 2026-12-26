<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformCampaignDrafts;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Campaigns prepared from the phone as drafts (F-036). */
class CampaignDraftController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformCampaignDrafts $campaigns,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The campaigns of one market that are drafts, newest first',
        description: 'For ONE market (`market`, required). `meta.pages` are the pages a new one can be for.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $this->refuseWhileThereAreNone();

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::THEMES, rows: 'campaigns', read: fn (PlatformPagination $page): array => $this->campaigns->ofMarket(
            market: $market,
            offset: $page->offset(),
            limit: $page->perPage,
        ), meta: ['pages' => $this->campaigns->pagesOf(market: $market)]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Prepare a campaign as a draft',
        description: 'For ONE market (`market`, required). The body is `name`, `page`, `starts_at` and `ends_at`. What it shows is composed in the panel, and it is scheduled there: a draft is served to nobody.',
        idempotent: false,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $this->refuseWhileThereAreNone();

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($request, $market): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->campaigns->rulesOfANewOne(market: $market));
            $campaign = $this->campaigns->draft(market: $market, new: $new);

            return new PlatformAdminAct(market: $market, answer: $campaign, before: ['state' => null], after: ['state' => $campaign['state']], detail: ['campaign_id' => $campaign['id']]);
        });
    }

    private function refuseWhileThereAreNone(): void
    {
        if (!$this->campaigns->isReady()) {
            throw PlatformAdminApiException::notPossible(reason: 'campaigns_are_not_installed');
        }
    }
}
