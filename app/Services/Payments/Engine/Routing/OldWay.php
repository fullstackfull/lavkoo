<?php

namespace App\Services\Payments\Engine\Routing;

use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOffer;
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
    public function __construct(private readonly MethodsThisMarketCanCollectWith $collectable, private readonly BnplOffer $payLater, private readonly BnplMode $payLaterMode)
    {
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

    public function inTheMarket(string $market, Closure $ask): mixed
    {
        $served = config('gcc.storefronts.enabled') ? StorefrontResolver::fromConfig()->contextOfRecordedCountry($market) : null;

        return $served === null ? $ask() : $served->serve(callback: $ask);
    }
}
