<?php

namespace App\Services\Payments\PayPlans\Desk;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\Plans\DemandsItsWidget;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\WidgetDemand;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Panel\Data\MarketCard;
use App\Services\Payments\PayPlans\Data\PlanSettings;
use App\Services\Payments\PayPlans\Data\WhoLends;
use App\Services\Payments\PayPlans\PlansOfALender;

/** The companies and banks a plan can be shown of, in which markets they take payments now, and what their contracts demand. */
final readonly class WhoPaysLater
{
    private const CHANNELS = [PaymentChannel::WEB, PaymentChannel::ANDROID, PaymentChannel::IOS];

    public function __construct(private PaymentConnectors $gateways, private PlanSources $sources, private ListsWaysToPay $ways, private PlansOfALender $lenders)
    {
    }

    /** @return array<string, WhoLends> by key, those with a gateway of their own. One that only carries others lends nothing and is not here. */
    public function all(): array
    {
        $own = array_diff_key(array_filter($this->gateways->all(), $this->isOne(...)), array_flip($this->lenders->carriers()));

        return array_map(static fn (GatewayDescription $one): WhoLends => WhoLends::called(key: $one->key), $own);
    }

    /** @return array<string, WhoLends> with the companies and the banks other gateways carry here, and those somebody decided about before */
    public function in(MarketCard $market, PlanSettings $decided): array
    {
        $carried = array_filter(
            array_map(static fn (string $key): WhoLends => WhoLends::called(key: $key), [...$this->payingIn(market: $market), ...array_map(strval(...), array_keys($decided->gateways))]),
            static fn (WhoLends $who): bool => $who->way !== null,
        );

        return $this->all() + array_column($carried, null, 'key');
    }

    public function find(string $key): ?WhoLends
    {
        $who = WhoLends::called(key: $key);

        return $who->way !== null ? $who : $this->all()[$key] ?? null;
    }

    /** @return list<string> those a customer of this market can pay with on the website or in an app, whatever the amount */
    public function payingIn(MarketCard $market): array
    {
        if ($market->companyId === null) {
            return [];
        }

        return collect(self::CHANNELS)->flatMap(fn (PaymentChannel $channel): array => $this->ways->list(new PaymentContext(
            market: $market->key,
            company: $market->companyId,
            currency: $market->currency,
            amount: null,
            channel: $channel,
        ))->offers)->map(static fn (RoutingOffer $offer): string => $offer->name())->unique()->values()->all();
    }

    public function demandOf(string $gateway, string $market): ?WidgetDemand
    {
        $source = $this->sources->of($gateway);

        return $source instanceof DemandsItsWidget ? $source->demandedIn(market: $market) : null;
    }

    /** Whether the provider says its plans itself. Without that there is only a table on paper. */
    public function speaksForItself(WhoLends $who): bool
    {
        return $who->way !== null || $this->sources->of($who->key) !== null;
    }

    private function isOne(GatewayDescription $gateway): bool
    {
        return in_array(PaymentMethodKind::PAY_LATER, $gateway->methods, true) || $this->sources->of($gateway->key) !== null;
    }
}
