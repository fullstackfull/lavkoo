<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformThemes;
use App\Services\PlatformAdmin\Management\PlatformThemeStarts;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The theme of a market as a phone reads it (F-037): what customers see, its versions, its draft and a preview. */
class ThemeController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformThemes $themes,
        private readonly PlatformThemeStarts $starts,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The theme of every market this operator sees',
        description: 'For each market: the theme customers see now, its published version and the draft that waits. The markets are the operator\'s own, whichever they are, and of those the ones in which their role holds the themes.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $markets = $this->marketsHolding(request: $request, module: PlatformPanelHand::THEMES);

        return PlatformAdminResponses::data(data: array_map($this->themes->summaryOf(...), $markets), meta: ['generated_at' => PlatformAdminPresenter::timestamp(moment: now())]);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The versions of one market\'s theme, newest first',
        description: 'For ONE market (`market`, required). Nothing here publishes one or brings one back: that is done on the web.',
        idempotent: true,
    )]
    public function versions(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->themes->versionsOf(market: $market));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One page of the draft of a market\'s theme',
        description: 'For ONE market (`market`, required) and one `page`, the home page when none is named. Its sections in their order, and the `stamp` a change has to be sent with.',
        idempotent: true,
    )]
    public function draft(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $page = is_string($request->query('page')) ? $request->query('page') : null;

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->themes->draftPage(market: $market, page: $page));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The form of one section of a draft',
        description: 'For ONE market (`market`, required). The fields come from the registry of the web editor, each with its label in the language of the `lang` header, its value and what it takes; `only_on_the_web` counts the ones that are not offered here.',
        idempotent: true,
    )]
    public function section(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->themes->section(market: $market, sectionId: $id));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The colours, glass and motion of a draft',
        description: 'For ONE market (`market`, required). The settings a phone is offered, with their values and limits, and the pairs of colours that cannot be read on each other.',
        idempotent: true,
    )]
    public function look(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->themes->look(market: $market));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The pictures kept for a market\'s theme, newest first',
        description: 'For ONE market (`market`, required), a `page` at a time.',
        idempotent: true,
    )]
    public function pictures(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $page = max(1, $request->integer('page', 1));

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->themes->pictures(market: $market, page: $page));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'A link that previews a version of a market\'s theme',
        description: 'For ONE market (`market`, required): its draft, or the `version` named. The link the web editor gives, which ends by itself and changes nothing customers see.',
        idempotent: false,
    )]
    public function preview(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $versionId = $request->integer('version') ?: null;

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->themes->preview(market: $market, versionId: $versionId));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'What a market without a theme of its own can start from',
        description: 'For ONE market (`market`, required): the ready-made themes, each with its picture and its pages, and the themes customers of the operator\'s other markets see. `has_its_own` is true for a market that has a theme already, which starts a draft of that one instead.',
        idempotent: true,
    )]
    public function starts(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $others = $this->marketsHolding(request: $request, module: PlatformPanelHand::THEMES);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->starts->offeredTo(market: $market, otherMarkets: $others));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The ready-made sections that can be added to a page of a draft',
        description: 'For ONE market (`market`, required) and one `page` of its draft (home without one). Each with its name, what it is for and the picture it comes with.',
        idempotent: true,
    )]
    public function parts(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $page = is_string($request->query('page')) ? $request->query('page') : PlatformThemes::HOME;

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->themes->partsFor(market: $market, page: $page));
    }
}
