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
use App\Services\PlatformAdmin\PlatformMarketConfiguration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What ONE market is configured to be (L-13): its settings and activation state, its campaigns, its published policies, its theme, how a customer of
 * it reaches support, and whether its marketplace and accounting integrations are wired.
 *
 * A state and not a list, so no window and no page. Every verdict in it is read from the code that decides it -- the lifecycle record, the legal
 * gate, the theme gate, the market-rows rule, the accounting connections -- so that a configuration screen and the thing it describes cannot drift
 * apart; and every block says whether its record is kept per market at all, because a market that has none and an installation that keeps none are
 * different facts and only one of them is a problem.
 */
class ConfigurationController extends Controller
{
    public function __construct(
        private readonly MarketSelector $selector,
        private readonly PlatformMarketConfiguration $configuration,
    ) {
    }

    #[ApiDoc(
        audience: ApiDoc::ADMIN,
        visibility: ApiDoc::INTERNAL,
        stability: ApiDoc::BETA,
        since: 'v1',
        group: 'platform_admin',
        summary: 'One market\'s settings, campaigns, policies, theme, support and integration state',
        description: 'For ONE market (`market`, required). `settings` gives its path, currency, whether it is active, its selling company and the activation state the lifecycle recorded (including a pause mode), without naming the operator who changed it. `campaigns` counts the coupons that name this market -- a coupon is typed in one currency and is never another market\'s. `policies` is the selling gate\'s own legal verdict, whether the market is grandfathered, how many texts it needs and when the next scheduled text takes effect. `theme` is the theme gate\'s verdict. `customer_service` says that support is not kept per market on this installation, which is a fact and not an omission. `integrations` says how many marketplace accounts declare this market and how many are switched on, and which books its figures are drafted into. Nothing a person wrote, no person, and no credential. No window and no page: this is a state.',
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
            ...$this->configuration->of(market: $selection->requested),
        ]);
    }
}
