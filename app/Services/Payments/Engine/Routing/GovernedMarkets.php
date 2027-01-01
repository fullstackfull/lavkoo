<?php

namespace App\Services\Payments\Engine\Routing;

use App\Models\PaymentGatewayMove;
use App\Services\Payments\Bnpl\BnplAdapters;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\PaymentGatewayCatalog;
use Illuminate\Container\Attributes\Singleton;

/**
 * Which gateways of a market the new way of choosing governs: those that were moved to it, and those that have a connector and never ran any other way.
 * Every other one runs as it always did.
 */
#[Singleton]
final class GovernedMarkets
{
    private const TABLE = 'payment_gateway_moves';

    public function __construct(private readonly EngineTables $tables, private readonly PaymentConnectors $connectors)
    {
    }

    public function governs(string $gateway, string $market): bool
    {
        return in_array($this->keyOf(gateway: $gateway), $this->in(market: $market), true);
    }

    /** @return list<string> */
    public function in(string $market): array
    {
        if (!$this->tables->has(self::TABLE)) {
            return [];
        }
        $moved = PaymentGatewayMove::query()->where(['market' => strtoupper($market), 'is_governed' => true])->orderBy('id')->pluck('gateway')->all();

        return array_values(array_unique([...$moved, ...$this->thatNeverRanAnyOtherWay()]));
    }

    public function keyOf(string $gateway): string
    {
        return $this->connectors->describe($gateway)?->key ?? PaymentGatewayCatalog::canonicalKey($gateway);
    }

    /** @return list<string> */
    private function thatNeverRanAnyOtherWay(): array
    {
        $new = array_filter(
            array_keys($this->connectors->all()),
            fn (string $gateway): bool => $this->connectors->connector($gateway) !== null && (in_array($gateway, PaymentGatewayCatalog::ONLY_THROUGH_THE_ENGINE, true) || !isset(PaymentGatewayCatalog::startRoutes()[$gateway])),
        );

        return $new === [] ? [] : array_values(array_diff($new, app(BnplAdapters::class)->registered()));
    }
}
