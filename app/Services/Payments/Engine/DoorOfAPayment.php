<?php

namespace App\Services\Payments\Engine;

use App\Enums\Payments\ExclusionReason;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Services\Payments\Engine\Routing\GatewayStops;
use App\Services\Payments\Engine\Routing\GovernedMarkets;
use App\Services\Payments\Engine\Sellers\WhoSells;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * What every payment is asked before it starts: which market it is of, whether the new way governs its gateway there, and whether that gateway was stopped.
 * It builds nothing of the choice itself, so a shop where nothing is governed pays for two small questions and no more.
 */
#[Singleton]
final class DoorOfAPayment
{
    public function __construct(private readonly GovernedMarkets $governed, private readonly GatewayStops $stops, private readonly WhoSells $sellers)
    {
    }

    /** @param array<string, mixed> $additionalData what the payment starts with */
    public function governs(string $gateway, array $additionalData): bool
    {
        return $this->governed->governs(gateway: $gateway, market: $this->marketOf(additionalData: $additionalData));
    }

    /**
     * A stop holds for every gateway, whichever way it is chosen.
     *
     * @param array<string, mixed> $additionalData
     * @throws PaymentWayNotOfferedException
     */
    public function assertNotStopped(string $gateway, array $additionalData): void
    {
        $stopped = $this->stops->standingIn(market: $this->marketOf(additionalData: $additionalData));
        if (isset($stopped[$this->keyOf(gateway: $gateway)])) {
            throw new PaymentWayNotOfferedException(gateway: $gateway, reason: ExclusionReason::STOPPED_BY_SAFETY);
        }
    }

    public function keyOf(string $gateway): string
    {
        return $this->governed->keyOf(gateway: $gateway);
    }

    /** @param array<string, mixed> $additionalData */
    public function marketOf(array $additionalData): string
    {
        $order = $this->orderOf(additionalData: $additionalData);

        return $order === null ? $this->sellers->marketServed() : $this->sellers->marketOf(order: $order);
    }

    /** @param array<string, mixed> $additionalData */
    public function orderOf(array $additionalData): ?object
    {
        $orderId = $additionalData['order_id'] ?? null;

        return is_numeric($orderId) ? DB::table('orders')->where('id', (int) $orderId)->first() : null;
    }
}
