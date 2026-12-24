<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Exceptions\PlatformAdminApiException;
use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\MarketSelection;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformConditionedLists;
use App\Services\PlatformAdmin\PlatformListNarrowing;
use App\Services\PlatformAdmin\PlatformMarketFigures;
use App\Services\PlatformAdmin\PlatformMarketOperations;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One market's shops and who may work in it (L-13): the vendor drill-down under the market card.
 *
 * The same shape as the other drill-downs -- one market, a `market` parameter the selector validates, a page of at most fifty, a capability of its own
 * -- and like the products list it takes no window: which shops sell in a market is a state and not an event.
 *
 * Under the condition of an alert (`condition`) the page is the shops that alert counted, by the market each shop is granted and not by where its
 * products are, because that is what the alert counted them by ({@see PlatformConditionedLists}).
 *
 * **It never equates a country with a seller.** A shop is in this market because its products are, so a shop that sells in three markets is in three
 * lists, and the platform's own products are a figure apart rather than a seventh shop.
 *
 * **Who may work here is counted, never named.** The staff figures say how many employees and how many of the shops' people hold this market, and
 * whether the scopes are enforced at all -- which is the fact a count alone cannot carry, because a market with nobody scoped to it and a market where
 * scopes are switched off look identical in a number and are opposite in meaning.
 */
/*
 * Named for the vendor and not for the seller account behind one, deliberately: `ReverseIsolationTest` scans every file of this area for the seller
 * world, the session guards and the credentials, because that guard is what keeps the platform principal from acquiring a seller credential by
 * accident. The shop rows themselves are read through `App\Services\Marketplace\MarketShopFigures`, which may name them.
 */
class VendorController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformMarketFigures $figures,
        private readonly PlatformConditionedLists $lists,
        private readonly PlatformMarketOperations $operations,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One market\'s shops, the catalogue each holds there, and how many people may work in it',
        description: 'For ONE market (`market`, required). A row per shop that sells in the market -- its seller id, its shop id and trading name, its approval status and how many live products of this market it holds -- the largest holding first, at most 50 to a page. A shop is in the market because its PRODUCTS are, read from the same population the stock figures and the products list use, so a market\'s shops and its product count cannot disagree; the platform\'s own products are `in_house_products`, apart, because the platform is not one of the market\'s shops. The seller\'s own name, e-mail and telephone number are neither shown nor read: the trading name is published to every shopper, a person\'s name is not. `allowed_staff` counts the employees and the shops\' people who hold this market and says whether either scope is enforced; no person is named. `condition` (`open_issue`, `awaiting_approval`, `webhook_failed`) answers exactly the shops behind the alert of that name, the one with most of it first, including a shop that holds no live product here, and asks for the `health` capability as well, which is what those alerts are shown behind; `id` answers one shop of the page, by its seller id, or an empty page.',
        idempotent: true,
    )]
    public function __invoke(Request $request): JsonResponse
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        $narrowing = PlatformListNarrowing::fromRequest(request: $request, list: 'sellers');
        $pagination = PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE);

        $page = $narrowing->condition === null
            ? $this->figures->sellersOfMarket(
                market: $selection->requested,
                offset: $pagination->offset(),
                limit: $pagination->perPage,
                id: $narrowing->id,
            )
            : $this->lists->sellers(
                market: $selection->requested,
                condition: $narrowing->condition,
                offset: $pagination->offset(),
                limit: $pagination->perPage,
                id: $narrowing->id,
            );

        return PlatformAdminResponses::data(data: [
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'sellers' => $page['sellers'],
            'in_house_products' => $page['in_house_products'],
            'allowed_staff' => $this->operations->allowedStaffOf(market: $selection->requested),
            'attribution' => $narrowing->condition === null ? PlatformMarketFigures::PRODUCT_ATTRIBUTION : PlatformMarketFigures::SHOP_ATTRIBUTION,
        ], meta: [
            'page' => $pagination->page,
            'per_page' => $pagination->perPage,
            'has_more' => $page['has_more'],
        ] + $narrowing->toArray());
    }
}
