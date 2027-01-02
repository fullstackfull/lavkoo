<?php

namespace App\Services\Shipping;

use App\Services\AuditLogger;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Writing the rates {@see CrossBorderRouteRate} reads: who entered what a route costs, in which money, and when (H1-07).
 *
 * The reader was built first and had no way in but SQL. This is the way in, and it is a SERVICE rather than a controller's validate-and-save
 * for the same reason `CrossBorderPairs` is: the rules about who may change a route's price and what a price may say are the same rules
 * wherever the change comes from, and a second caller -- an importer, a console command, the platform admin API -- must not be able to
 * disagree with the screen.
 *
 * **Four rules, and each exists because of something the reader does.**
 *
 *  1. **Only staff of the SOURCE market may price a route**, the same side `CrossBorderPairs` makes answerable for opening it. The money is
 *     that market's, the warehouse is in it, and an employee restricted to Kuwait pricing what Saudi Arabia ships would be pricing somebody
 *     else's goods.
 *  2. **The currency is DERIVED, never typed, and it is the DESTINATION market's.** `DestinationShippingCost` asks the reader for the
 *     currency `StorefrontCurrency::currencyCodeInForce()` answers -- the money of the storefront SERVING the basket, which is the
 *     customer's own -- and a row typed in anything else is not an answer for it. A customer buying Saudi goods for delivery in Kuwait is
 *     shopping the Kuwaiti storefront and paying dinars, so a Saudi-to-Kuwait rate is a rate in dinars. So the SOURCE market decides the
 *     price and the DESTINATION market's money is what it is quoted in: the source ships the goods, the destination's customer pays. A
 *     typed currency would be a way to enter a rate that silently never applies, which is why it is not asked for.
 *  3. **No more decimals than that currency has.** The columns hold three, because the dinar and the rial have three; a market whose money
 *     has two is refused a third, because a figure nobody can charge is a figure somebody will later read as a charge.
 *
 *     **And a route INTO the default market cannot be priced at all**, which is the reader's own limit rather than this screen's choice:
 *     the default storefront trades in the platform's own money and `currencyCodeInForce()` answers null for it, so no row could ever
 *     match a basket sold there. It is refused here, in words, rather than stored for somebody to find later and read as a charge.
 *  4. **A band must be a band.** `max` above `min` where a `max` is given, every figure at or above zero, and the route a real
 *     cross-border route between two markets this platform serves -- the same three refusals the pair screen makes, for the same reason: a
 *     row that will be read one day and believed must not name a market nobody sells in.
 *
 * **Every write is audited and the audit may not fail.** A commercial rate that changed with nothing saying who changed it is the one state
 * this screen may not reach, so the lines go through `recordOrFail`, and the market they are filed under is the SOURCE -- the storefront
 * whose selling changed.
 *
 * **It writes nothing a basket is charged by while `gcc.shipping.cross_border_rates.enabled` is off**, which is how the platform ships:
 * the reader answers null for everything while that switch is closed, so a rate entered here is a rate prepared and not a rate applied.
 */
final class CrossBorderRouteRateBook
{
    /** The columns an operator gives, in the order the screen shows them. */
    public const FIGURES = ['min_weight', 'max_weight', 'min_order_value', 'max_order_value', 'base_cost', 'per_kg_cost', 'free_over'];

    /** The figures that may be left empty, each meaning "and above". */
    public const OPEN_ENDED = ['max_weight', 'max_order_value', 'free_over'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly StaffCountryScope $staff,
        private readonly StorefrontCurrency $currency,
        private readonly CrossBorderRouteRate $rates,
    ) {
    }

    public function available(): bool
    {
        return Schema::hasTable(CrossBorderRouteRate::TABLE);
    }

    /** Whether a rate entered here would be charged to a basket today, which is a different switch from the screen's own. */
    public function chargesAnything(): bool
    {
        return (bool) config('gcc.shipping.cross_border_rates.enabled', false);
    }

    /** Whether this employee may price what this market ships. An unrestricted employee may price any of them. */
    public function mayPrice(string $source): bool
    {
        return $this->staff->allows(strtoupper(trim($source)));
    }

    /**
     * The money a route INTO this market is priced in: that market's own, read exactly the way the checkout reads it.
     *
     * Null for a market that has no money of its own -- the default storefront among them -- which is the answer the reader gives too,
     * and the reason such a route is refused rather than priced.
     */
    public function currencyOf(string $destination): ?string
    {
        return $this->currency->within(
            country: strtoupper(trim($destination)),
            callback: fn (): ?string => $this->currency->currencyCodeInForce(),
        );
    }

    /** How many decimals that money is written with, which is the most an operator may type for a route into it. */
    public function decimalsOf(string $destination): int
    {
        $currency = $this->currencyOf($destination);

        return $currency === null ? 2 : $this->currency->decimalsOf($currency);
    }

    /**
     * Writes what this route costs in this band, and answers the row's id.
     *
     * A band already priced for the route is UPDATED rather than refused: `min_weight` and `min_order_value` are the band's identity, and
     * an operator re-entering them means "this band now costs that" -- which is also what the table's own unique key says.
     *
     * @param array<string, string|null> $figures the columns of {@see self::FIGURES}, as typed
     * @throws RouteRateNotRecorded when nothing was written, with the reason
     */
    public function record(string $source, string $destination, array $figures, bool $active, ?int $adminId = null): int
    {
        $from = $this->marketNamed($source);
        $to = DestinationsOutsideMarkets::mayBeNamed(strtoupper(trim($destination))) ? strtoupper(trim($destination)) : $this->marketNamed($destination);

        if ($from === $to) {
            throw new RouteRateNotRecorded('a market ships inside its own country by its own rules, so there is no route to price');
        }

        if (!$this->mayPrice($from)) {
            throw new RouteRateNotRecorded('only staff of the market the goods leave may price what it ships');
        }

        if (!$this->available()) {
            throw new RouteRateNotRecorded('the route rate table has not been migrated');
        }

        // Nobody trades in a country without a shop of ours, so its parcels are priced in the money of the market that sells them.
        $currency = $this->currencyOf(DestinationsOutsideMarkets::isAMarket($to) ? $to : $from);

        if ($currency === null) {
            throw new RouteRateNotRecorded(
                'the destination market has no money of its own, so a basket sold there could never be charged a rate entered for it',
            );
        }

        $amounts = $this->amounts($figures, decimals: $this->currency->decimalsOf($currency));

        $key = [
            'source' => $from,
            'destination' => $to,
            'min_weight' => $amounts['min_weight'],
            'min_order_value' => $amounts['min_order_value'],
        ];
        $was = DB::table(CrossBorderRouteRate::TABLE)->where($key)->first();

        $values = [
            'currency' => $currency,
            'max_weight' => $amounts['max_weight'],
            'max_order_value' => $amounts['max_order_value'],
            'base_cost' => $amounts['base_cost'],
            'per_kg_cost' => $amounts['per_kg_cost'],
            'free_over' => $amounts['free_over'],
            'is_active' => $active,
            'recorded_by' => $adminId,
            'updated_at' => now(),
        ];

        // `created_at` only when the row is MADE: `updateOrInsert` applies its second argument on an update too, which would move a rate's
        // birthday every time somebody corrected a figure. The same trap `CrossBorderPairs` names.
        if ($was === null) {
            $id = (int) DB::table(CrossBorderRouteRate::TABLE)->insertGetId($key + $values + ['created_at' => now()]);
        } else {
            $id = (int) $was->id;
            DB::table(CrossBorderRouteRate::TABLE)->where('id', $id)->update($values);
        }

        $this->rates->forget();

        $this->audit->recordOrFail(
            action: $was === null ? 'cross_border_route_rate_created' : 'cross_border_route_rate_changed',
            subject: ['type' => CrossBorderRouteRate::TABLE, 'id' => $id],
            before: $was === null ? null : $this->lineOf((array) $was),
            after: $this->lineOf($key + $values + ['id' => $id]),
            country: $from,
        );

        return $id;
    }

    /** Switches one rate on or off, and answers its new state. A rate switched off is a rate no basket is charged. */
    public function switch(int $id, bool $active, ?int $adminId = null): bool
    {
        $row = $this->rateThisEmployeeMayPrice($id);

        DB::table(CrossBorderRouteRate::TABLE)->where('id', $id)->update([
            'is_active' => $active,
            'recorded_by' => $adminId,
            'updated_at' => now(),
        ]);
        $this->rates->forget();

        $this->audit->recordOrFail(
            action: $active ? 'cross_border_route_rate_switched_on' : 'cross_border_route_rate_switched_off',
            subject: ['type' => CrossBorderRouteRate::TABLE, 'id' => $id],
            before: $this->lineOf((array) $row),
            after: array_merge($this->lineOf((array) $row), ['is_active' => $active]),
            country: (string) $row->source,
        );

        return $active;
    }

    /** Takes a rate out of the book, with what it said recorded in the line that removes it. */
    public function remove(int $id, ?int $adminId = null): void
    {
        $row = $this->rateThisEmployeeMayPrice($id);

        DB::table(CrossBorderRouteRate::TABLE)->where('id', $id)->delete();
        $this->rates->forget();

        $this->audit->recordOrFail(
            action: 'cross_border_route_rate_removed',
            subject: ['type' => CrossBorderRouteRate::TABLE, 'id' => $id],
            before: $this->lineOf((array) $row),
            context: ['removed_by' => $adminId],
            country: (string) $row->source,
        );
    }

    /**
     * Every rate entered for the markets this employee ships from, by route and then by band.
     *
     * @return list<object>
     */
    public function recorded(): array
    {
        if (!$this->available()) {
            return [];
        }

        $rows = DB::table(CrossBorderRouteRate::TABLE)
            ->orderBy('source')
            ->orderBy('destination')
            ->orderBy('min_weight')
            ->orderBy('min_order_value');
        $bound = $this->staff->boundCountries();

        if ($bound !== null) {
            $rows->whereIn('source', $bound === [] ? [''] : $bound);
        }

        return $rows->get()->all();
    }

    /** The row, if this employee may price the market it ships from; a refusal otherwise, in the shape an unknown row has. */
    private function rateThisEmployeeMayPrice(int $id): object
    {
        if (!$this->available()) {
            throw new RouteRateNotRecorded('the route rate table has not been migrated');
        }

        $row = DB::table(CrossBorderRouteRate::TABLE)->where('id', $id)->first();

        if ($row === null || !$this->mayPrice((string) $row->source)) {
            throw new RouteRateNotRecorded('there is no such rate in the markets you ship from');
        }

        return $row;
    }

    /**
     * The figures, judged and normalised to decimal strings.
     *
     * @param array<string, string|null> $figures
     * @return array<string, string|null>
     * @throws RouteRateNotRecorded
     */
    private function amounts(array $figures, int $decimals): array
    {
        $amounts = [];

        foreach (self::FIGURES as $name) {
            $typed = $figures[$name] ?? null;
            $typed = is_string($typed) ? trim($typed) : $typed;

            if ($typed === null || $typed === '') {
                if (!in_array($name, self::OPEN_ENDED, true)) {
                    throw new RouteRateNotRecorded('a rate needs ' . $name);
                }

                $amounts[$name] = null;

                continue;
            }

            $amounts[$name] = $this->amount((string) $typed, name: $name, decimals: $decimals);
        }

        foreach ([['min_weight', 'max_weight'], ['min_order_value', 'max_order_value']] as [$floor, $ceiling]) {
            if ($amounts[$ceiling] !== null && bccomp($amounts[$ceiling], $amounts[$floor], 3) <= 0) {
                throw new RouteRateNotRecorded('the top of a band must be above its bottom, and ' . $ceiling . ' is not');
            }
        }

        return $amounts;
    }

    /** One figure: a number, not negative, and written with no more decimals than this market's money has. */
    private function amount(string $typed, string $name, int $decimals): string
    {
        if (preg_match('/^\d+(\.\d+)?$/', $typed) !== 1) {
            throw new RouteRateNotRecorded($name . ' must be a number of at least zero');
        }

        $written = strlen(explode('.', $typed)[1] ?? '');

        if ($written > $decimals) {
            throw new RouteRateNotRecorded(
                $name . ' is written with ' . $written . ' decimals and this market\'s money has ' . $decimals,
            );
        }

        // Stored at the table's own three, so a two-decimal market's 5.25 and a three-decimal market's 5.250 are the same figure in the
        // column the reader does decimal arithmetic on.
        return bcadd($typed, '0', 3);
    }

    /** A country this platform has a storefront in, or a refusal naming what was asked for: a route is priced between countries, for every shop of its source. */
    private function marketNamed(string $country): string
    {
        $code = strtoupper(trim($country));

        if (!in_array($code, StorefrontResolver::fromConfig()->countriesServed(), true)) {
            throw new RouteRateNotRecorded('this platform has no storefront in ' . ($code === '' ? 'that country' : $code));
        }

        return $code;
    }

    /**
     * What an audit line says about a rate: the route, the band, the figures and the money, and never a column of the table's own
     * bookkeeping.
     *
     * Every figure is written at the column's own three decimals, whichever side of a change it is on. Without that, `before` is whatever
     * the driver handed back for a `decimal(24,3)` -- MariaDB answers `2.000` and SQLite answers `2` for the same stored figure -- while
     * `after` is the string this class wrote, and a trail somebody reads a year from now would say a rate went from `2` to `3.500` on one
     * engine and from `2.000` to `3.500` on another. A reader comparing two lines should not have to know which database wrote them.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function lineOf(array $row): array
    {
        $line = array_intersect_key($row, array_flip([
            'id', 'source', 'destination', 'currency', 'is_active', ...self::FIGURES,
        ]));

        foreach (self::FIGURES as $figure) {
            if (($line[$figure] ?? null) !== null) {
                $line[$figure] = bcadd((string) $line[$figure], '0', 3);
            }
        }

        return $line;
    }
}
