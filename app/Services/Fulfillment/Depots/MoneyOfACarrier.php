<?php

namespace App\Services\Fulfillment\Depots;

use App\Models\CarrierCashMovement;
use App\Models\CarrierDesk;
use App\Models\CarrierMoneyLine;
use App\Models\ProviderFulfillment;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Writes down what a shipping company tells of its money, one row for each thing it names, and finds the parcel each belongs to. */
class MoneyOfACarrier
{
    private const MOST_PAGES = 200;

    public function __construct(private readonly CarrierDesks $desks, private readonly CostsOfACarrier $costs)
    {
    }

    /**
     * @return array{told: int, without_a_parcel: int, booked: int}
     *
     * @throws NotDone|DeskDidNotAnswer
     */
    public function read(string $provider, string $accountKey, CarbonInterface $from, CarbonInterface $until): array
    {
        $desk = $this->desks->mustBeOn($provider, $accountKey, 'reads_money');
        $account = $this->desks->account($provider, $accountKey);
        $money = $this->desks->money($provider);
        $touched = collect();
        $counts = ['told' => 0, 'without_a_parcel' => 0, 'booked' => 0];

        foreach ([CarrierMoneyLine::WALLET => $money->wallet(...), CarrierMoneyLine::SHIPMENT => $money->shipments(...)] as $toldBy => $ask) {
            foreach ($this->pages(static fn (int $page): array => $ask($account, $from, $until, $page)) as $told) {
                $line = $this->keepLine($provider, $accountKey, $toldBy, $this->inMoney($told, $desk));
                $counts['told']++;
                if ($line->provider_fulfillment_id !== null) {
                    $touched->put($line->provider_fulfillment_id, true);
                } elseif ($line->kind !== CarrierMoneyLine::TOP_UP) {
                    $counts['without_a_parcel']++;
                }
            }
        }
        foreach ($this->pages(static fn (int $page): array => $money->cash($account, $from, $until, $page)) as $told) {
            $this->keepMovement($provider, $accountKey, $this->inMoney($told, $desk));
            $counts['told']++;
        }
        if ($desk->books_costs) {
            $counts['booked'] = $touched->keys()->sum(fn (int $parcel): int => $this->costs->book($parcel));
        }

        return $counts;
    }

    /** What the price list makes of one parcel. It stands beside what was charged and is never booked. */
    public function readExpected(ProviderFulfillment $parcel): int
    {
        $accountKey = CarrierDesks::accountKeyOf($parcel);
        $desk = $this->desks->mustBeOn($parcel->provider, $accountKey, 'reads_money');
        $told = $this->desks->money($parcel->provider)->expected($this->desks->account($parcel->provider, $accountKey), $parcel->provider_reference ?? $parcel->reference);
        foreach ($told as $line) {
            $this->keepLine($parcel->provider, $accountKey, CarrierMoneyLine::EXPECTED, $this->inMoney($line, $desk));
        }

        return count($told);
    }

    /**
     * One line for each parcel: what it was charged by the wallet, what the list of shipments says, and what the price list expected. A difference is shown
     * and corrects nothing.
     *
     * @return Collection<int, array{parcel: ?ProviderFulfillment, reference: ?string, currency: ?string, charged: Money, refunded: Money, billed: ?Money, expected: ?Money, difference: ?Money, bill: ?string, carrier: ?string}>
     */
    public function byParcel(string $provider, string $accountKey, CarbonInterface $from, CarbonInterface $until): Collection
    {
        $lines = CarrierMoneyLine::query()->ofAccount($provider, $accountKey)->whereBetween('happened_at', [$from, $until])->where('kind', '<>', CarrierMoneyLine::TOP_UP)
            ->where('told_by', '<>', CarrierMoneyLine::STATEMENT)->orderBy('id')->get();
        $parcels = ProviderFulfillment::query()->whereIn('id', $lines->pluck('provider_fulfillment_id')->filter()->unique())->get()->keyBy('id');

        return $lines->groupBy(static fn (CarrierMoneyLine $line): string => implode('|', [$line->provider_fulfillment_id ?? 'r' . ($line->order_reference ?? $line->shipment_reference), $line->currency]))
            ->map(static function (Collection $same) use ($parcels): array {
                $sum = static fn (string $toldBy, string $kind): Money => Money::sum($same->where('told_by', $toldBy)->where('kind', $kind)->pluck('amount')->all());
                $billed = $same->where('told_by', CarrierMoneyLine::SHIPMENT);
                $expected = $same->where('told_by', CarrierMoneyLine::EXPECTED);
                // What the carrier itself took for the way, without the company's own fee: that is what its list of shipments and its price list speak of.
                $wallet = $same->where('told_by', CarrierMoneyLine::WALLET);
                $ofTheWay = $wallet->where('component', '<>', 'special_fee');
                $net = Money::sum($ofTheWay->where('kind', CarrierMoneyLine::CHARGE)->pluck('amount')->all())->minus(Money::sum($ofTheWay->where('kind', CarrierMoneyLine::REFUND)->pluck('amount')->all()));
                $billedSum = $billed->isEmpty() ? null : Money::sum($billed->pluck('amount')->all());

                return [
                    'parcel' => $parcels->get($same->first()->provider_fulfillment_id),
                    'reference' => $same->first()->order_reference ?? $same->first()->shipment_reference,
                    'currency' => $same->first()->currency,
                    'charged' => $sum(CarrierMoneyLine::WALLET, CarrierMoneyLine::CHARGE),
                    'refunded' => $sum(CarrierMoneyLine::WALLET, CarrierMoneyLine::REFUND),
                    'billed' => $billedSum,
                    'expected' => $expected->isEmpty() ? null : Money::sum($expected->pluck('amount')->all()),
                    'difference' => $billedSum === null || $wallet->isEmpty() ? null : $net->minus($billedSum),
                    // Lines whose meaning its own words do not settle: shown, and counted in no other figure of the row.
                    'unclear' => $same->whereIn('kind', [CarrierMoneyLine::UNCLEAR, CarrierMoneyLine::REVOKED])->count(),
                    'bill' => $billed->pluck('bill_number')->filter()->first(),
                    'carrier' => $same->pluck('carrier_name')->filter()->first(),
                ];
            })->values();
    }

    /**
     * @param callable(int): array{lines: list<array<string, mixed>>, is_last: bool} $ask
     * @return iterable<array<string, mixed>>
     */
    private function pages(callable $ask): iterable
    {
        for ($page = 1; ; $page++) {
            if ($page > self::MOST_PAGES) {
                throw new NotDone(translate('the_list_is_longer_than_can_be_read_at_once'));
            }
            $read = $ask($page);
            yield from $read['lines'];
            if ($read['is_last']) {
                return;
            }
        }
    }

    /**
     * The currency a line names, or the one a person said the account is in. Nothing is made up where neither is there.
     *
     * @param array<string, mixed> $told
     * @return array<string, mixed>
     */
    private function inMoney(array $told, CarrierDesk $desk): array
    {
        return array_replace($told, ['currency' => $told['currency'] ?? $desk->money_currency]);
    }

    /** @param array<string, mixed> $told */
    private function keepLine(string $provider, string $accountKey, string $toldBy, array $told): CarrierMoneyLine
    {
        $parcel = $this->parcelOf($provider, $accountKey, $told['order_reference'] ?? null, $told['shipment_reference'] ?? null);

        return CarrierMoneyLine::query()->updateOrCreate(
            ['provider' => $provider, 'account_key' => $accountKey, 'told_by' => $toldBy, 'external_key' => $told['external_key']],
            array_diff_key($told, ['external_key' => 0]) + ['provider_fulfillment_id' => $parcel?->id, 'order_id' => $parcel?->order_id],
        );
    }

    /**
     * What a person wrote beside a movement, the line of the bank and the proof, is not among what the company tells and stays.
     *
     * @param array<string, mixed> $told
     */
    private function keepMovement(string $provider, string $accountKey, array $told): void
    {
        CarrierCashMovement::query()->updateOrCreate(['provider' => $provider, 'account_key' => $accountKey, 'external_key' => $told['external_key']], array_diff_key($told, ['external_key' => 0]));
    }

    /** The one parcel of this very account these references name. Two that could be meant are none. */
    public function parcelOf(string $provider, string $accountKey, ?string $order, ?string $shipment): ?ProviderFulfillment
    {
        $names = array_values(array_filter([$order, $shipment], static fn (?string $name): bool => $name !== null && $name !== ''));
        if ($names === []) {
            return null;
        }
        $found = CarrierDesks::parcelsOf($provider, $accountKey)
            ->where(static fn ($any) => $any->whereIn('reference', $names)->orWhereIn('provider_reference', $names)->orWhereIn('tracking_number', $names))
            ->limit(2)->get();
        if ($found->isEmpty()) {
            $found = CarrierDesks::parcelsOf($provider, $accountKey)->whereIn('id', $this->desks->parcels($provider)?->parcelsComingBackAs($accountKey, $names) ?? [])->limit(2)->get();
        }

        return $found->count() === 1 ? $found->first() : null;
    }
}
