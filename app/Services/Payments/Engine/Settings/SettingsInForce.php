<?php

namespace App\Services\Payments\Engine\Settings;

use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentSettingsVersion;
use App\Models\PaymentWayPlace;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Engine\Routing\WaysOfAnAssignment;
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

    /** @return Collection<int, PaymentAccountWay> of this market */
    public function ways(string $market): Collection
    {
        return $this->tables->has('payment_account_ways') ? PaymentAccountWay::query()->where('market', $market)->orderBy('id')->get() : collect();
    }

    /** @return Collection<int, PaymentWayPlace> of this market and of all of them */
    public function places(string $market): Collection
    {
        return $this->tables->has('payment_way_places') ? PaymentWayPlace::query()->whereIn('market', ['', $market])->orderBy('market')->get() : collect();
    }

    /** What the shop says today of the ways of the account a payment went through. */
    public function ofAttempt(PaymentAttempt $attempt): WaysOfAnAssignment
    {
        return new WaysOfAnAssignment(rows: $this->tables->has('payment_account_ways')
            ? PaymentAccountWay::query()->where(['account_id' => $attempt->account_id, 'market' => $attempt->market, 'company_id' => (int) $attempt->company_id, 'currency' => $attempt->currency])->get()
            : []);
    }
}
