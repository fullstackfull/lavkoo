<?php

namespace App\Services\Fulfillment\Report;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\WayToShareStorage;
use App\Enums\OperationalCosts\CostClass;
use App\Enums\OperationalCosts\CostComponent;
use App\Models\CarrierMoneyLine;
use App\Models\CarrierStockDay;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Settings\TablesOfTheShop;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Shares out the storage a company bills for no parcel, the way the owner decided for the account. It reads and books nothing: a bill belongs to the month of
 * the day it names, and what the wallet of a company tells of it is never added to what its statement tells.
 */
class StorageOfAnAccount
{
    public function __construct(private readonly CarrierDesks $desks, private readonly TablesOfTheShop $tables)
    {
    }

    public function in(string $provider, string $accountKey, CarbonInterface $month): StorageOfAMonth
    {
        $from = CarbonImmutable::instance($month)->startOfMonth();
        $until = $from->endOfMonth();
        $way = $this->desks->of($provider, $accountKey)->storage_shared_by;
        $billed = $this->billed($provider, $accountKey, $from, $until);
        $isOver = $until->isPast();

        if ($billed === [] || !in_array($way, [WayToShareStorage::ParcelsOfTheMonth, WayToShareStorage::DaysOfStock], true)) {
            return new StorageOfAMonth($way, $billed, isOver: $isOver);
        }
        if ($way === WayToShareStorage::ParcelsOfTheMonth) {
            return new StorageOfAMonth($way, $billed, ofParcels: self::shares($billed, $this->parcelsOf($provider, $accountKey, $from, $until)), isOver: $isOver);
        }
        $days = $this->daysOf($provider, $accountKey, $from, $until);

        return new StorageOfAMonth($way, $billed, ofGoods: self::shares($billed, (clone $days)->groupBy('sku')->havingRaw('SUM(units) > 0')->orderBy('sku')->selectRaw('sku, SUM(units) as unit_days')->pluck('unit_days', 'sku')->all()),
            daysCounted: $days->distinct()->count('day'), isOver: $isOver);
    }

    /** @return list<string> the services that are storage */
    public static function components(): array
    {
        return array_values(array_map(static fn (CostComponent $one): string => $one->value, array_filter(CostComponent::cases(), static fn (CostComponent $one): bool => $one->costClass() === CostClass::Storage)));
    }

    /** @return array<string, Money> by currency: what was charged for no parcel in these days of one month, without what was given back */
    public function billed(string $provider, string $accountKey, CarbonInterface $from, CarbonInterface $until): array
    {
        if (!$this->tables->has('carrier_money_lines')) {
            return [];
        }

        return CarrierMoneyLine::query()->ofAccount($provider, $accountKey)->whereNull('provider_fulfillment_id')->whereIn('component', self::components())->whereNotNull('currency')
            ->whereIn('kind', [CarrierMoneyLine::CHARGE, CarrierMoneyLine::REFUND])->whereIn('told_by', [CarrierMoneyLine::WALLET, CarrierMoneyLine::STATEMENT])->whereBetween('happened_at', [$from, $until])->get()
            ->groupBy('currency')
            ->map(static function (Collection $told): Money {
                $counts = $told->contains('told_by', CarrierMoneyLine::WALLET) ? $told->where('told_by', CarrierMoneyLine::WALLET) : $told;

                return Money::sum($counts->where('kind', CarrierMoneyLine::CHARGE)->pluck('amount'))->minus(Money::sum($counts->where('kind', CarrierMoneyLine::REFUND)->pluck('amount')));
            })
            ->filter(static fn (Money $sum): bool => $sum->isPositive())->all();
    }

    /** @return array<int, int> every parcel the account took that month, in whichever market it was sold, each with the same weight */
    private function parcelsOf(string $provider, string $accountKey, CarbonInterface $from, CarbonInterface $until): array
    {
        return CarrierDesks::parcelsOf($provider, $accountKey)->whereBetween('submitted_at', [$from, $until])->where('status', '<>', FulfillmentStatus::Cancelled->value)
            ->orderBy('id')->pluck('id')->mapWithKeys(static fn (int $id): array => [$id => 1])->all();
    }

    /** @return Builder<CarrierStockDay> */
    private function daysOf(string $provider, string $accountKey, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return CarrierStockDay::query()->ofAccount($provider, $accountKey)->whereBetween('day', [$from->toDateString(), $until->toDateString()]);
    }

    /**
     * @param array<string, Money> $billed
     * @param array<array-key, int|string> $weights
     * @return array<string, array<array-key, Money>>
     */
    private static function shares(array $billed, array $weights): array
    {
        return $weights === [] ? [] : array_map(static fn (Money $sum): array => $sum->allocate($weights), $billed);
    }
}
