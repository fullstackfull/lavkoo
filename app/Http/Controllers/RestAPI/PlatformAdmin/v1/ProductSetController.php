<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformProductSets;
use App\Services\PlatformAdmin\Management\PlatformRowStamp;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The sets of products a section of a theme can be filled from, from the phone (F-048). */
class ProductSetController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformProductSets $sets,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The sets of products',
        description: 'For ONE market (`market`, required), although a set belongs to every market at once and each fills it from its own products: `may_change` is true only for an operator who sees every market. `meta` holds the rules, the orders, the categories and the brands a set is made with.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::THEMES);

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::THEMES, rows: 'sets', read: fn (PlatformPagination $page): array => $this->sets->all(
            principal: $principal,
            offset: $page->offset(),
            limit: $page->perPage,
        ), meta: $this->sets->form());
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One set of products, with the first ones it has in a market',
        description: 'For ONE market (`market`, required). `products` is empty while the set is switched off.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::THEMES);

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::THEMES, read: fn (): array => $this->sets->read(principal: $principal, market: $market, setId: $id));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Prepare a set of products that is switched off',
        description: 'For ONE market (`market`, required). The body is `name`, `rules` (a list of `field`, `operator` and `value`) and `sort_by`, by the panel\'s own registry. Refused for an operator who does not see every market. The same one sent twice is one set.',
        idempotent: true,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::THEMES);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($request, $market, $principal): PlatformAdminAct {
            $set = $this->sets->draft(principal: $principal, new: PlatformFormCheck::of(request: $request, rules: $this->sets->rulesOfTheForm()));

            return new PlatformAdminAct(market: $market, answer: $set, before: ['state' => null], after: ['state' => $set['state']], detail: ['product_set_id' => $set['id']]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Change a set of products',
        description: 'For ONE market (`market`, required). The body is `stamp`, `name`, `rules` and `sort_by`. A set that changed since it was read is 409 `product_set_changed` with `current`. Its products change in every market at once.',
        idempotent: true,
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::THEMES);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: PlatformRowStamp::LIMIT);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($request, $market, $principal, $id, $stamp): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->sets->rulesOfTheForm());
            $done = $this->sets->change(principal: $principal, setId: $id, stamp: $stamp, new: $new);

            return PlatformAdminAct::ofChanges(market: $market, answer: $done['set'], before: $done['before'], after: $done['after'], typed: ['name'], detail: ['product_set_id' => $id]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Switch a set of products on or off',
        description: 'For ONE market (`market`, required). The body is `stamp` and `state`: `active` or `draft`. A section filled from a set that is off shows what the theme falls back to.',
        idempotent: true,
    )]
    public function switch(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::THEMES);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: PlatformRowStamp::LIMIT);
        $state = PlatformAdminBody::oneOf(request: $request, field: 'state', allowed: PlatformProductSets::STATES);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::THEMES, act: function () use ($market, $principal, $id, $stamp, $state): PlatformAdminAct {
            $done = $this->sets->switch(principal: $principal, setId: $id, stamp: $stamp, state: $state);

            return new PlatformAdminAct(market: $market, answer: $done['set'], before: $done['before'], after: $done['after'], detail: ['product_set_id' => $id]);
        });
    }
}
