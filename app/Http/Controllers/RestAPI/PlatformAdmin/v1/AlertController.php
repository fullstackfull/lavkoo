<?php

namespace App\Http\Controllers\RestAPI\PlatformAdmin\v1;

use App\Http\Controllers\Controller;
use App\Services\DeveloperPortal\ApiDoc;
use App\Services\PlatformAdmin\MarketSelector;
use App\Services\PlatformAdmin\PlatformAdminPresenter;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use App\Services\PlatformAdmin\PlatformAlertAcknowledgements;
use App\Services\PlatformAdmin\PlatformAlertHealthFigures;
use App\Services\PlatformAdmin\PlatformAlertService;
use App\Services\PlatformAdmin\PlatformPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformAlertService $alerts,
        private readonly PlatformAlertHealthFigures $healthFigures,
        private readonly PlatformAlertAcknowledgements $acknowledgements,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'The alerts of the markets, worst first',
        description: 'Derived when asked from the storefront legal gate, the stock of live products, orders that stayed pending and -- for an operator who holds `health` -- each of the operational health signals, with a stable id per alert and market, a severity (info, warning, critical), a plain message, a deep link the app can route and `acknowledged` -- who last recorded that they had seen this condition in this market, and when, or null. An acknowledgement SILENCES NOTHING: the alert keeps its severity and its place here. The health alerts are raised only for a holder of that capability, because the figures behind them are the payment and integration failures it exists to withhold. Filter with `market` and `severity`; paginated, at most 50 to a page.',
        idempotent: true,
    )]
    public function __invoke(Request $request): JsonResponse
    {
        $principal = PlatformAdminPrincipal::fromRequest(request: $request);
        $selection = $this->selector->select(request: $request, principal: $principal);
        $severity = $this->alerts->severityOf(given: $request->query('severity'));
        $pagination = PlatformPagination::fromRequest(request: $request, defaultPerPage: self::DEFAULT_PER_PAGE, maxPerPage: self::MAX_PER_PAGE);

        $alerts = $this->alerts->forMarkets(selected: $selection->markets, health: $this->healthFigures->forPrincipal(principal: $principal, selection: $selection));
        if ($severity !== null) {
            $alerts = array_values(array_filter($alerts, static fn (array $alert): bool => $alert['severity'] === $severity));
        }

        $page = $this->withTheirAcknowledgements(alerts: array_slice($alerts, $pagination->offset(), $pagination->perPage));

        return PlatformAdminResponses::data(data: $page, meta: [
            'scope' => $selection->scope,
            'market' => $selection->requested,
            'severity' => $severity,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'page' => $pagination->page,
            'per_page' => $pagination->perPage,
            'total' => count($alerts),
            'has_more' => $pagination->offset() + $pagination->perPage < count($alerts),
        ]);
    }

    /**
     * Each alert of the page with who last recorded that they had seen it, or null.
     *
     * Read for the PAGE and not for the whole list, so a thousand alerts cost one query of at most fifty conditions. `acknowledged` is always
     * present: null where nobody has said so and where the table is not migrated at all, because a client that has to ask whether a key exists
     * reads two questions as one. It is shown to every class of operator, monitor included -- seeing that a colleague has looked at something is
     * monitoring, and only the recording of it is an act.
     *
     * @param list<array<string, mixed>> $alerts
     *
     * @return list<array<string, mixed>>
     */
    private function withTheirAcknowledgements(array $alerts): array
    {
        $latest = $this->acknowledgements->latestFor(alerts: $alerts);

        return array_map(static fn (array $alert): array => [
            ...$alert,
            'acknowledged' => $latest[PlatformAlertAcknowledgements::keyOf(code: (string) $alert['code'], market: (string) $alert['market'])] ?? null,
        ], $alerts);
    }
}
