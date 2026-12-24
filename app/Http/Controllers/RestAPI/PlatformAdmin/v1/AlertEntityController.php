<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\PlatformAdminAudit;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformAlertEntities;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What one alert is about: the orders, products or shops behind its figure (GCC-20, "deep links from global alerts to the relevant store and entity").
 *
 * It takes NO market, as its acknowledgement does not: the alert's market is the alert's own, and the id in the path is looked for among the alerts
 * this operator is being shown. Whose entities it names is asked again for each kind, by the capability of that kind's own list.
 */
class AlertEntityController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(private readonly PlatformAlertEntities $entities)
    {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The orders, products or shops behind one alert',
        description: 'The path carries the alert\'s id exactly as `alerts` gave it. Each entity is a `kind` (`order`, `product`, `seller`, or `market` for what is none of the three), its `id`, its `market` and the `link` that opens it, and nothing else: no name and nothing of a customer. The id is looked for among the alerts of the markets you may see, as they are RIGHT NOW, so `404 alert_not_found` is the one answer for an id nobody has, for another market\'s alert, for a health alert asked for without `health` and for an alert that is over. A kind is named only to a holder of its own list\'s capability (`orders`, `products`, `sellers`); the kinds that are held back are in `meta.withheld`, and when every one of them is, the answer is the refusal of that list. Paginated, at most 50 to a page.',
        idempotent: true,
    )]
    public function __invoke(Request $request, string $id): JsonResponse
    {
        $found = $this->entities->behind(
            principal: PlatformAdminPrincipal::fromRequest(request: $request),
            alertId: $id,
            pagination: PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE),
        );
        $request->attributes->set(PlatformAdminAudit::MARKET_ATTRIBUTE, $found->storefrontCountry);

        return PlatformAdminResponses::data(
            data: $found->answer() + ['generated_at' => PlatformAdminPresenter::timestamp(moment: now())],
            meta: $found->meta(),
        );
    }
}
