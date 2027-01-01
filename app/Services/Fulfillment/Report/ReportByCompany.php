<?php

namespace App\Services\Fulfillment\Report;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierParcel;
use App\Models\CarrierParcelStep;
use App\Models\OperationalCostEntry;
use App\Models\OtoParcel;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Statements\CashOfParcels;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCountry;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What each account of each company cost, delivered, lost and still owes, for the parcels that were booked in some days, in one market and for one kind of
 * service. It only reads, and no rule of who ships for whom is changed by what it shows.
 */
class ReportByCompany
{
    private const AT_ONCE = 400;

    public function __construct(private readonly CashOfParcels $cash, private readonly OrderStorefrontSnapshot $markets, private readonly StorageOfAnAccount $storage)
    {
    }

    /** @return Collection<int, RowOfACompany> by company and account; a company that had no parcel has no row */
    public function of(string $market, KindOfService $kind, CarbonInterface $from, CarbonInterface $until, ?string $provider = null, ?string $accountKey = null): Collection
    {
        $rows = $storage = [];
        ProviderFulfillment::query()->whereBetween('submitted_at', [$from, $until])->whereIn('order_id', $this->ordersOf($market))
            ->when($provider !== null, static fn ($query) => $query->where('provider', $provider))
            ->chunkById(self::AT_ONCE, function (Collection $parcels) use (&$rows, &$storage, $market, $kind, $accountKey): void {
                $own = $this->has('carrier_parcels') ? CarrierParcel::query()->whereIn('provider_fulfillment_id', $parcels->pluck('id'))->get()->keyBy('provider_fulfillment_id') : collect();
                $parcels = $parcels->filter(static fn (ProviderFulfillment $parcel): bool => $accountKey === null || CarrierDesks::accountKeyOf($parcel) === $accountKey);
                $ofKind = $this->ofKind($parcels, $kind, $market);
                $this->count($rows, $ofKind, $own);
                $this->shareTheStorage($rows, $storage, $ofKind);
            });
        foreach ($rows as $row) {
            $this->addFeesWithoutAParcel($row, $storage, $from, $until);
        }
        ksort($rows);

        return collect(array_values($rows));
    }

    /** @param array<string, RowOfACompany> $rows */
    private function count(array &$rows, Collection $parcels, Collection $own): void
    {
        $ids = $parcels->pluck('id');
        $costs = $this->has('operational_cost_entries') ? OperationalCostEntry::query()->where('subject_type', 'shipment')->whereIn('subject_id', $ids)->where('is_effective', true)->whereNotNull('amount')->get()->groupBy('subject_id') : collect();
        $promises = $this->has('oto_parcels') ? OtoParcel::query()->whereIn('provider_fulfillment_id', $ids)->pluck('promised_on', 'provider_fulfillment_id') : collect();
        $cameBack = $this->has('carrier_parcel_steps') ? CarrierParcelStep::query()->whereIn('provider_fulfillment_id', $ids)->whereIn('kind', [StepOfAParcel::BringBack->value, StepOfAParcel::Exchange->value])
            ->where('state', StateOfAnAsk::Done->value)->pluck('provider_fulfillment_id')->flip() : collect();
        $cash = $this->cash->of($parcels);

        foreach ($parcels as $parcel) {
            $account = CarrierDesks::accountKeyOf($parcel);
            $row = $rows[$parcel->provider . '|' . $account] ??= new RowOfACompany($parcel->provider, $account);
            $row->parcels++;
            $row->sawOrder((int) $parcel->order_id);
            $decision = $own->get($parcel->id);
            $this->addCost($row, $parcel, $costs->get($parcel->id, collect()), $decision);

            $cameToNothing = $parcel->status === FulfillmentStatus::Returned && $parcel->delivered_at === null;
            $row->cancelled += (int) ($parcel->status === FulfillmentStatus::Cancelled);
            $row->refused += (int) $cameToNothing;
            $row->returned += (int) (($parcel->status === FulfillmentStatus::Returned && !$cameToNothing) || $cameBack->has($parcel->id));
            $parcel->delivered_at === null || $row->deliveredWithin((int) $parcel->submitted_at->diffInMinutes($parcel->delivered_at));

            $promised = $decision?->promised_on ?? $promises->get($parcel->id);
            if ($promised !== null && $parcel->status !== FulfillmentStatus::Cancelled && !$cameToNothing) {
                $row->promised++;
                $row->late += (int) ($parcel->delivered_at ?? now())->startOfDay()->gt($promised);
            }

            $facts = $cash->get($parcel->id);
            if ($facts !== null) {
                $facts->waiting()->isZero() || RowOfACompany::add($row->waiting, $facts->currency, $facts->waiting());
                $row->cashNobodyToldOf += (int) ($facts->taken === null && $facts->deliveredAt !== null);
                if ($facts->isOpen()) {
                    $row->openDifferences++;
                    RowOfACompany::add($row->differences, $facts->currency, $facts->difference()->abs());
                }
            }
        }
    }

    /** What is booked for the parcel; where nothing is, the price it was decided by, and that is an estimate. */
    private function addCost(RowOfACompany $row, ProviderFulfillment $parcel, Collection $entries, ?CarrierParcel $decision): void
    {
        if ($entries->isEmpty() && $decision?->price !== null && $parcel->status !== FulfillmentStatus::Cancelled) {
            $row->costs((int) $parcel->order_id, Money::of($decision->price), (string) $decision->price_currency, isEstimate: true);

            return;
        }
        $entries->isEmpty() && $row->withoutACost++;
        foreach ($entries as $entry) {
            $row->costs((int) $parcel->order_id, Money::of($entry->amount), (string) $entry->currency, isEstimate: !$entry->state->isSettled());
        }
    }

    /**
     * Each parcel bears its part of the storage of the month it went out in, where the owner decided that parcels do.
     *
     * @param array<string, RowOfACompany> $rows
     * @param array<string, StorageOfAMonth> $storage by account and month
     */
    private function shareTheStorage(array $rows, array &$storage, Collection $parcels): void
    {
        foreach ($parcels as $parcel) {
            $account = CarrierDesks::accountKeyOf($parcel);
            $month = $this->storageOf($storage, $parcel->provider, $account, $parcel->submitted_at);
            foreach ($month->ofParcels as $currency => $shares) {
                isset($shares[$parcel->id]) && $rows[$parcel->provider . '|' . $account]->bears((int) $parcel->order_id, $shares[$parcel->id], $currency, isEstimate: !$month->isOver);
            }
        }
    }

    /** @param array<string, StorageOfAMonth> $storage */
    private function storageOf(array &$storage, string $provider, string $account, CarbonInterface $day): StorageOfAMonth
    {
        return $storage[implode('|', [$provider, $account, $day->format('Y-m')])] ??= $this->storage->in($provider, $account, $day);
    }

    /** @param array<string, StorageOfAMonth> $storage */
    private function addFeesWithoutAParcel(RowOfACompany $row, array $storage, CarbonInterface $from, CarbonInterface $until): void
    {
        if (!$this->has('carrier_money_lines')) {
            return;
        }
        $fees = CarrierMoneyLine::query()->ofAccount($row->provider, $row->accountKey)->whereNull('provider_fulfillment_id')->where('kind', CarrierMoneyLine::CHARGE)
            ->where(static fn ($any) => $any->whereNull('component')->orWhereNotIn('component', StorageOfAnAccount::components()))
            ->whereIn('told_by', [CarrierMoneyLine::WALLET, CarrierMoneyLine::STATEMENT])->whereNotNull('currency')->whereBetween('happened_at', [$from, $until])->get();
        foreach ($fees as $fee) {
            RowOfACompany::add($row->withoutAParcel, $fee->currency, Money::of($fee->amount));
        }
        for ($month = CarbonImmutable::instance($from)->startOfMonth(); $month->lte($until); $month = $month->addMonth()) {
            if ($this->storageOf($storage, $row->provider, $row->accountKey, $month)->ofParcels !== []) {
                continue;
            }
            foreach ($this->storage->billed($row->provider, $row->accountKey, $month->max($from), $month->endOfMonth()->min($until)) as $currency => $sum) {
                RowOfACompany::add($row->withoutAParcel, $currency, $sum);
            }
        }
    }

    /** @param Collection<int, ProviderFulfillment> $parcels */
    private function ofKind(Collection $parcels, KindOfService $kind, string $market): Collection
    {
        $addresses = Schema::hasColumn('orders', 'shipping_address_data') ? DB::table('orders')->whereIn('id', $parcels->pluck('order_id')->unique())->pluck('shipping_address_data', 'id') : collect();
        $home = StorefrontCountry::of($market);

        return $parcels->filter(static fn (ProviderFulfillment $parcel): bool => $kind === match (true) {
            config('fulfillment.providers.' . $parcel->provider . '.supplies_goods', true) !== false => KindOfService::Supply,
            (ShippingEligibility::countryInCopy($addresses[$parcel->order_id] ?? null) ?? $home) === $home => KindOfService::Inside,
            default => KindOfService::Abroad,
        });
    }

    /** The orders of one market. An order without a record was sold by the shop the platform began with. */
    private function ordersOf(string $market): Builder
    {
        $orders = DB::table('orders')->select('id');
        if (!$this->markets->columnReady()) {
            return $orders;
        }

        return $orders->where(static fn ($any) => $any->where(OrderStorefrontSnapshot::COLUMN, $market)
            ->when($market === HomeCountry::code(), static fn ($also) => $also->orWhereNull(OrderStorefrontSnapshot::COLUMN)));
    }

    private function has(string $table): bool
    {
        return Schema::hasTable($table);
    }
}
