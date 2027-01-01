<?php

namespace App\Services\Payments\Engine\Settings;

use App\Models\PaymentGatewayOffer;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\EngineTables;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;

/** The published settings as they stand this moment. Asked every time, so a worker decides by them from the moment they are published. */
#[Singleton]
final class SettingsInForce
{
    public function __construct(private readonly EngineTables $tables)
    {
    }

    /** The number of the version in force, 0 before the first. */
    public function number(): int
    {
        return $this->tables->has('payment_settings_versions') ? (int) PaymentSettingsVersion::query()->max('number') : 0;
    }

    /** @return Collection<string, Collection<int, PaymentGatewayOffer>> the rows of this market and those of all of them, by gateway */
    public function offers(string $market): Collection
    {
        return $this->tables->has('payment_gateway_offers')
            ? PaymentGatewayOffer::query()->whereIn('market', ['', $market])->orderBy('id')->get()->groupBy('gateway')
            : collect();
    }
}
