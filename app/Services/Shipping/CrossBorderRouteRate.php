<?php

namespace App\Services\Shipping;

use App\Services\Storefront\StorefrontCountry;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a route from one market to another costs, by weight and by the value of the goods, in the selling market's own money (H1-07).
 *
 * A zone rates a DESTINATION and the platform's figures are two decimals. A route is not a destination: Riyadh to Kuwait City and Kuwait
 * City to Riyadh are two prices, from two warehouses, quoted in two currencies — and the dinar and the rial have three decimals, so a rate
 * rounded to two loses a fils on every parcel. This reads a row an operator entered for the route, in the band the parcel falls in.
 *
 * **It answers null for everything it does not know**, and every caller then charges exactly what it charges today: the switch off, the
 * table absent, no row for the route, a row in another currency than the one asked for, a weight or a value outside every band. That is
 * what makes it safe to ship before any rate exists — and the rates are commercial figures, so they are the owner's to enter and nothing
 * here invents one.
 *
 * A quote is returned as TEXT, not as a float: the figures are decimals of a three-decimal currency and `0.030` is not `0.03` when a fils
 * is the unit. The caller decides what to do with it; this computes and never writes.
 */
#[Singleton]
final class CrossBorderRouteRate
{
    public const TABLE = 'cross_border_shipping_rates';

    private ?bool $usable = null;

    public function isEnabled(): bool
    {
        return $this->usable ??= (bool) config('gcc.shipping.cross_border_rates.enabled', false)
            && Schema::hasTable(self::TABLE);
    }

    /**
     * The cost of shipping this parcel on this route, as a decimal string in `$currency`, or null when no row prices it.
     *
     * @param string $source the market the goods leave
     * @param string $destination the market they arrive in
     * @param string $currency the currency the SELLING storefront trades in; a row typed in another currency is not an answer for it
     * @return array{cost: string, free: bool, rate_id: int}|null
     */
    public function quote(
        string $source,
        string $destination,
        string $currency,
        string $weight = '0',
        string $orderValue = '0',
    ): ?array {
        if (!$this->isEnabled()) {
            return null;
        }

        $source = $this->code($source);
        $destination = $this->code($destination);
        $currency = strtoupper(trim($currency));

        if ($source === null || $destination === null || $source === $destination || strlen($currency) !== 3) {
            return null;
        }

        $row = DB::table(self::TABLE)
            ->where('source', $source)
            ->where('destination', $destination)
            ->where('currency', $currency)
            ->where('is_active', true)
            ->where('min_weight', '<=', $weight)
            ->where(function ($query) use ($weight): void {
                $query->whereNull('max_weight')->orWhere('max_weight', '>', $weight);
            })
            ->where('min_order_value', '<=', $orderValue)
            ->where(function ($query) use ($orderValue): void {
                $query->whereNull('max_order_value')->orWhere('max_order_value', '>', $orderValue);
            })
            // The narrowest band that fits wins: the heaviest `min_weight` and then the highest `min_order_value` that are still at or
            // below this parcel. Two rows that both fit are not a tie to break arbitrarily -- the more specific one is the one an operator
            // added second, for the heavier parcel or the larger basket.
            ->orderByDesc('min_weight')
            ->orderByDesc('min_order_value')
            ->limit(1)
            ->first(['id', 'base_cost', 'per_kg_cost', 'free_over']);

        if ($row === null) {
            return null;
        }

        if ($row->free_over !== null && bccomp((string) $orderValue, (string) $row->free_over, 6) >= 0) {
            return ['cost' => $this->toThreeDecimals('0'), 'free' => true, 'rate_id' => (int) $row->id];
        }

        // base + per_kg * weight, in decimal arithmetic: a float would turn 0.030 into 0.029999999999999998 and a fils is the unit here.
        $cost = bcadd(
            (string) $row->base_cost,
            bcmul((string) $row->per_kg_cost, $this->atLeastZero((string) $weight), 6),
            6,
        );

        return ['cost' => $this->toThreeDecimals($cost), 'free' => false, 'rate_id' => (int) $row->id];
    }

    /** Forgets what was read about the table and the switch, for a console run or a test that changes one mid-process. */
    public function forget(): void
    {
        $this->usable = null;
    }

    /** The country one end of the route names: a route runs between countries, so a storefront is read as the country it stands in. */
    private function code(string $country): ?string
    {
        $code = StorefrontCountry::of($country);

        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }

    private function atLeastZero(string $amount): string
    {
        return bccomp($amount, '0', 6) < 0 ? '0' : $amount;
    }

    /** Three decimals, because the markets that need them have them, and a Saudi figure keeps its own value: 12.5 reads 12.500. */
    private function toThreeDecimals(string $amount): string
    {
        return bcadd($amount, '0', 3);
    }
}
