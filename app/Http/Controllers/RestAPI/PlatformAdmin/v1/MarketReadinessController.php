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
use App\Services\Storefront\StorefrontPreflight;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What still stands between a market and being sold in (F-036), read from the checks that open one ({@see StorefrontPreflight}). It opens nothing. */
class MarketReadinessController extends Controller
{
    public function __construct(private readonly MarketSelector $selector, private readonly StorefrontPreflight $preflight)
    {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'What one market still lacks before it can be sold in',
        description: 'For ONE market (`market`, required): every requirement in the order it is asked, and whether it is met. The same checks that open a market in the panel. Opening and closing one is not done from here.',
        idempotent: true,
    )]
    public function __invoke(Request $request): JsonResponse
    {
        $selection = $this->selector->select(request: $request, principal: PlatformAdminPrincipal::fromRequest(request: $request));

        if ($selection->requested === MarketSelection::ALL) {
            throw PlatformAdminApiException::oneMarketOnly();
        }

        $market = $selection->requested;
        $unmet = $this->preflight->unmet(country: $market, currencyCode: StorefrontResolver::fromConfig()->currencyOf(countryCode: $market));

        return PlatformAdminResponses::data(data: array_map(
            static fn (string $requirement): array => ['requirement' => $requirement, 'is_met' => !in_array($requirement, $unmet, true)],
            $this->preflight->prerequisites(),
        ), meta: ['market' => $market, 'generated_at' => PlatformAdminPresenter::timestamp(moment: now())]);
    }
}
