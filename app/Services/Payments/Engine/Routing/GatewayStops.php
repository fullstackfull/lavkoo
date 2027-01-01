<?php

namespace App\Services\Payments\Engine\Routing;

use App\Models\PaymentGatewayStop;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\PaymentGatewayCatalog;
use DomainException;
use Illuminate\Container\Attributes\Singleton;

/** Ends new attempts at a gateway at once, in one market or in the whole shop. It is outside the versions, so nobody publishes a stop away. */
#[Singleton]
final class GatewayStops
{
    private const TABLE = 'payment_gateway_stops';

    public function __construct(private readonly EngineTables $tables)
    {
    }

    /** @return array<string, string> gateway => the reason it was stopped for */
    public function standingIn(string $market): array
    {
        if (!$this->tables->has(self::TABLE)) {
            return [];
        }

        return PaymentGatewayStop::query()->standing(strtoupper($market))->orderBy('id')->pluck('reason', 'gateway')->all();
    }

    public function stop(string $gateway, string $reason, ?int $by, string $market = ''): PaymentGatewayStop
    {
        if (trim($reason) === '') {
            throw new DomainException('say_why_it_is_stopped');
        }

        return PaymentGatewayStop::query()->create([
            'gateway' => PaymentGatewayCatalog::canonicalKey($gateway), 'market' => strtoupper($market), 'reason' => trim($reason), 'stopped_by' => $by, 'stopped_at' => now(),
        ]);
    }

    /** @return int how many stops of this gateway and market were lifted */
    public function lift(string $gateway, ?int $by, string $market = ''): int
    {
        return PaymentGatewayStop::query()->where(['gateway' => PaymentGatewayCatalog::canonicalKey($gateway), 'market' => strtoupper($market)])
            ->whereNull('lifted_at')->update(['lifted_by' => $by, 'lifted_at' => now()]);
    }
}
