<?php

namespace App\Services\Payments\PayPlans\Desk;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\Plans\DemandsItsWidget;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\WidgetDemand;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Panel\Data\MarketCard;

/** The gateways a plan can be shown of, in which markets they take payments now, and what their contracts demand. */
final readonly class WhoPaysLater
{
    public function __construct(private PaymentConnectors $gateways, private PlanSources $sources, private RoutesPayments $routes)
    {
    }

    /** @return array<string, GatewayDescription> by key */
    public function all(): array
    {
        return array_filter($this->gateways->all(), $this->isOne(...));
    }

    public function find(string $gateway): ?GatewayDescription
    {
        $described = $this->gateways->describe(key: $gateway);

        return $described !== null && $this->isOne(gateway: $described) ? $described : null;
    }

    /** @return list<string> those a customer of this market can pay with, whatever the amount */
    public function payingIn(MarketCard $market): array
    {
        return $market->companyId === null ? [] : array_column($this->routes->decide(new PaymentContext(
            market: $market->key,
            company: $market->companyId,
            currency: $market->currency,
            amount: null,
            channel: PaymentChannel::WEB,
        ))->offers, 'gateway');
    }

    public function demandOf(string $gateway, string $market): ?WidgetDemand
    {
        $source = $this->sources->of($gateway);

        return $source instanceof DemandsItsWidget ? $source->demandedIn(market: $market) : null;
    }

    /** Whether the provider says its plans itself. Without that there is only a table on paper. */
    public function speaksForItself(string $gateway): bool
    {
        return $this->sources->of($gateway) !== null;
    }

    private function isOne(GatewayDescription $gateway): bool
    {
        return in_array(PaymentMethodKind::PAY_LATER, $gateway->methods, true) || $this->sources->of($gateway->key) !== null;
    }
}
