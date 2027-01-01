<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\PaymentMethodKind;
use App\Services\Checkout\WaysToPay;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOffer;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\MethodsThisMarketCanCollectWith;
use App\Services\Storefront\StorefrontResolver;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

use function App\Utils\payment_gateways;

/** The gateways a market offers by the settings that stood before, asked with the very questions its checkout asks, and none asked a second way. */
#[Singleton]
final class OldWay
{
    public function __construct(
        private readonly MethodsThisMarketCanCollectWith $collectable,
        private readonly BnplOffer $payLater,
        private readonly BnplMode $payLaterMode,
        private readonly PaymentConnectors $connectors,
        private readonly WaysToPay $ways,
    ) {
    }

    /**
     * Every way to pay and not the gateways alone, as the checkout stands today: cash and the wallet, the gateways, and a transfer by hand. What depends on
     * the basket or the customer, a courier who takes cash or a balance, is asked at the door as it always was.
     *
     * @return list<string>
     */
    public function ways(PaymentContext $context): array
    {
        $own = $this->inTheMarket(market: $context->market, ask: $this->ownWays(...));
        $last = $own[PaymentMethodKind::MANUAL_TRANSFER->value] ?? null;
        unset($own[PaymentMethodKind::MANUAL_TRANSFER->value]);

        return [...array_values($own), ...$this->gateways(context: $context), ...($last === null ? [] : [$last])];
    }

    /** @return list<string> keys in the order they are shown, before the routing rules */
    public function gateways(PaymentContext $context): array
    {
        return $this->inTheMarket(market: $context->market, ask: function () use ($context): array {
            return $this->collectable->keep(methods: payment_gateways()->concat($this->payLaterRows(context: $context)))->pluck('key_name')->map(strval(...))->unique()->values()->all();
        });
    }

    /** @return Collection<int, object> */
    private function payLaterRows(PaymentContext $context): Collection
    {
        if (!$this->payLaterMode->isOn()) {
            return collect();
        }
        if ($context->amount === null) {
            return $this->payLater->forTheApp();
        }

        return collect($this->payLaterMode->gateways())
            ->reject(fn (string $gateway): bool => $this->payLater->refusesToTake(
                gateway: $gateway,
                chargedIn: $context->currency,
                amount: $context->amount,
                shoppingIn: $context->currency,
            ))
            ->map(static fn (string $gateway): object => (object) ['key_name' => $gateway]);
    }

    /** @return array<string, string> the key of each that is switched on, by what the customer pays with */
    private function ownWays(): array
    {
        $described = [];
        foreach ($this->connectors->all() as $key => $way) {
            $kind = TheShopsOwnWays::kindOf($way)?->value;
            if ($kind !== null) {
                $described[$kind] ??= $key;
            }
        }
        $open = array_filter(TheShopsOwnWays::KEYS, fn (string $setting, string $kind): bool => isset($described[$kind]) && $this->ways->isOpen(method: $setting), ARRAY_FILTER_USE_BOTH);

        return array_replace($open, array_intersect_key($described, $open));
    }

    public function inTheMarket(string $market, Closure $ask): mixed
    {
        $served = config('gcc.storefronts.enabled') ? StorefrontResolver::fromConfig()->contextOfRecordedCountry($market) : null;

        return $served === null ? $ask() : $served->serve(callback: $ask);
    }
}
