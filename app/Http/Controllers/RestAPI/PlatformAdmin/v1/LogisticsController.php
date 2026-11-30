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
use App\Services\PlatformAdmin\PlatformMarketOperations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whether ONE market can get a parcel to a customer, and what it would ship with (L-13): the delivery and logistics drill-down under the market card.
 *
 * It is a STATE and not a list, so it takes neither a window nor a page: a market either has delivery of its own or it has not.
 *
 * The verdict is the selling gate's own (`StorefrontShippingReadiness`) rather than a count of rows, because the two readings a count gets wrong are
 * both markets that deliver perfectly well -- a platform that charges delivery per product quotes nothing out of the method table, and a platform
 * before the shipping migration reads the one set of methods it has always had.
 */
class LogisticsController extends Controller
{
    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformMarketOperations $operations,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'Whether one market can quote a delivery charge, and where its stock would ship from',
        description: 'For ONE market (`market`, required). `delivery` says whether a customer of this market could be quoted a delivery charge at all, with the selling gate\'s own reason, whether the method table is kept per market on this installation and whether this market has methods of its own -- local shipping rules belong to a storefront and are never inherited, so a market with none reads none deliberately. `fulfillment_sources` says how the market\'s live products divide between the sources they would ship from, by the same reading as the products list: in house, a carrier this installation knows, or `unknown` for a carrier it has forgotten while products still name it. An installation that records no source answers null rather than claiming the whole market ships in house. No window and no page: this is a state.',
        idempotent: true,
    )]
    public function __invoke(Request $request): JsonResponse
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        return PlatformAdminResponses::data(data: [
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            ...$this->operations->logisticsOf(market: $selection->requested),
        ]);
    }
}
