<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\Management\PlatformFormCheck;
use App\Services\PlatformAdmin\Management\PlatformOffers;
use App\Services\PlatformAdmin\Management\PlatformPanelHand;
use App\Services\PlatformAdmin\Management\PlatformRowStamp;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminAct;
use App\Services\PlatformAdmin\PlatformAdminActs;
use App\Services\PlatformAdmin\PlatformAdminBody;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The offers of one market, from the phone (F-048): their words, their days, their products and whether they are on. */
class OfferController extends ManagementController
{
    public function __construct(
        MarketSelector $selector,
        PlatformPanelHand $hand,
        PlatformAdminActs $acts,
        private readonly PlatformOffers $offers,
    ) {
        parent::__construct(selector: $selector, hand: $hand, acts: $acts);
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The offers of one market, newest first',
        description: 'For ONE market (`market`, required): the flash deals and the featured deals. `may_change` is false for an offer that also runs in a market this operator does not see. `meta` holds what the form of a new one is drawn from.',
        idempotent: true,
    )]
    public function index(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);

        return $this->page(request: $request, market: $market, module: PlatformPanelHand::MARKETING, rows: 'offers', read: fn (PlatformPagination $page): array => $this->offers->ofMarket(
            principal: $principal,
            market: $market,
            offset: $page->offset(),
            limit: $page->perPage,
        ), meta: $this->offers->form());
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One offer with its products',
        description: 'For ONE market (`market`, required). With `search`, `found` holds the products customers can buy in this market that answer to it and are not in the offer yet, whoever sells them, as the panel offers them.',
        idempotent: true,
    )]
    public function show(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);
        $search = is_string($request->query('search')) ? trim(mb_substr($request->query('search'), 0, 100)) : '';

        return $this->answer(request: $request, market: $market, module: PlatformPanelHand::MARKETING, read: fn (): array => $this->offers->read(
            principal: $principal,
            market: $market,
            offerId: $id,
            search: $search === '' ? null : $search,
        ));
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Prepare an offer that is switched off',
        description: 'For ONE market (`market`, required), as a form. The body is `kind` (`flash_deal` or `feature_deal`), `words` (a title for each language, the English one required), `start_date`, `end_date` and a `picture`, which a flash deal needs. It is stored switched off and without products. The same one sent twice is one offer.',
        idempotent: true,
    )]
    public function store(Request $request): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($request, $market, $principal): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->offers->rulesOfANewOne());
            $offer = $this->offers->draft(principal: $principal, market: $market, new: $new, picture: $request->file('picture'));

            return new PlatformAdminAct(market: $market, answer: $offer, before: ['state' => null], after: ['state' => $offer['state']], detail: ['offer_id' => $offer['id']]);
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Change the words, the days or the picture of an offer',
        description: 'For ONE market (`market`, required), as a form when it holds a `picture`. The body is `stamp`, `start_date`, `end_date` and, when they change, `words`. An offer that changed since it was read is 409 `offer_changed` with `current`. Whether it is on does not change.',
        idempotent: true,
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: PlatformRowStamp::LIMIT);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($request, $market, $principal, $id, $stamp): PlatformAdminAct {
            $new = PlatformFormCheck::of(request: $request, rules: $this->offers->rulesOfAChange());
            $done = $this->offers->change(principal: $principal, market: $market, offerId: $id, stamp: $stamp, new: $new, picture: $request->file('picture'));

            return new PlatformAdminAct(
                market: $market,
                answer: $done['offer'],
                before: $done['before'],
                after: $done['after'],
                detail: ['offer_id' => $id, 'rewritten' => implode(',', $done['rewritten']), 'has_a_new_picture' => $request->hasFile('picture')],
            );
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Put products in an offer, or take them out',
        description: 'For ONE market (`market`, required). The body is `add`, `remove` or both: lists of product ids. A product that customers cannot buy in this market is refused. An offer changes no price.',
        idempotent: true,
    )]
    public function products(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);
        $added = self::ids(request: $request, field: 'add');
        $removed = self::ids(request: $request, field: 'remove');

        if ($added === [] && $removed === []) {
            throw PlatformAdminApiException::invalidField(field: 'add', expected: 'the ids of the products to put in, or to take out with `remove`');
        }

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($market, $principal, $id, $added, $removed): PlatformAdminAct {
            $done = $this->offers->arrange(principal: $principal, market: $market, offerId: $id, added: $added, removed: $removed);

            return new PlatformAdminAct(
                market: $market,
                answer: $done['offer'],
                before: ['products' => $done['before']],
                after: ['products' => $done['after']],
                detail: ['offer_id' => $id, 'added' => implode(',', $added), 'removed' => implode(',', $removed)],
            );
        });
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Switch an offer on or off',
        description: 'For ONE market (`market`, required). The body is `stamp` and `state`: `active` or `draft`. Switching one on switches off the other of its kind that is on in the same market, whose id is in `stood_down`; that is refused when the other also runs in a market this operator does not see. An offer without products, or whose last day has passed, is not switched on.',
        idempotent: true,
    )]
    public function switch(Request $request, int $id): JsonResponse
    {
        $market = $this->market(request: $request);
        $principal = $this->principalHolding(request: $request, module: PlatformPanelHand::MARKETING);
        $stamp = PlatformAdminBody::text(request: $request, field: 'stamp', limit: PlatformRowStamp::LIMIT);
        $state = PlatformAdminBody::oneOf(request: $request, field: 'state', allowed: PlatformOffers::STATES);

        return $this->act(request: $request, market: $market, module: PlatformPanelHand::MARKETING, act: function () use ($market, $principal, $id, $stamp, $state): PlatformAdminAct {
            $done = $this->offers->switch(principal: $principal, market: $market, offerId: $id, stamp: $stamp, state: $state);

            return new PlatformAdminAct(
                market: $market,
                answer: $done['offer'] + ['stood_down' => $done['stood_down']],
                before: ['state' => $done['from']],
                after: ['state' => $done['to']],
                detail: ['offer_id' => $id, 'stood_down' => implode(',', $done['stood_down'])],
            );
        });
    }

    /** @return list<int> */
    private static function ids(Request $request, string $field): array
    {
        $given = $request->input($field, []);
        $ids = is_array($given) ? array_filter($given, static fn (mixed $id): bool => (is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]*$/', (string) $id) === 1) : null;

        return $ids !== null && count($ids) === count($given) && count($ids) <= PlatformOffers::MOST_PRODUCTS_AT_ONCE
            ? array_values(array_unique(array_map(intval(...), $ids)))
            : throw PlatformAdminApiException::invalidField(field: $field, expected: 'a list of at most ' . PlatformOffers::MOST_PRODUCTS_AT_ONCE . ' product ids');
    }
}
