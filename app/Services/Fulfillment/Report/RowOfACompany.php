<?php

namespace App\Services\Fulfillment\Report;

use App\Services\OperationalCosts\Support\Money;

/** One account of a company in the report. Every amount is kept by its currency and no two currencies are ever added. */
final class RowOfACompany
{
    public int $parcels = 0;

    public int $cancelled = 0;

    public int $delivered = 0;

    /** Came back without having been delivered. */
    public int $refused = 0;

    /** Was delivered, and came back after it, whole or in part. */
    public int $returned = 0;

    /** How many were promised for a day; only these can be late. */
    public int $promised = 0;

    public int $late = 0;

    public int $withoutACost = 0;

    /** Delivered with cash to collect, and the company has said nothing of it yet: what waits is then our own reckoning. */
    public int $cashNobodyToldOf = 0;

    public int $openDifferences = 0;

    /** @var array<string, Money> */
    public array $cost = [];

    /** @var array<string, Money> the part of the cost that is an estimate */
    public array $estimated = [];

    /** @var array<string, Money> */
    public array $waiting = [];

    /** @var array<string, Money> what companies took less or more than they should, and nobody has explained */
    public array $differences = [];

    /** @var array<string, Money> fees of the account that name no parcel, the rent of a shelf that nobody shares out for one: for every market and service of the account together */
    public array $withoutAParcel = [];

    /** @var array<string, Money> what these parcels bear of the storage of their months; it stands beside the cost and is no part of it */
    public array $storage = [];

    /** @var array<string, true> the currencies in which the storage is of a month that still runs */
    private array $storageOfARunningMonth = [];

    /** @var array<string, array<int, true>> */
    private array $ordersWithStorage = [];

    /** @var array<int, true> */
    private array $orders = [];

    /** @var array<string, array<int, true>> */
    private array $ordersWithACost = [];

    private int $minutes = 0;

    public function __construct(public readonly string $provider, public readonly string $accountKey)
    {
    }

    public function sawOrder(int $orderId): void
    {
        $this->orders[$orderId] = true;
    }

    public function costs(int $orderId, Money $amount, string $currency, bool $isEstimate): void
    {
        self::add($this->cost, $currency, $amount);
        $isEstimate && self::add($this->estimated, $currency, $amount);
        $this->ordersWithACost[$currency][$orderId] = true;
    }

    public function bears(int $orderId, Money $share, string $currency, bool $isEstimate): void
    {
        self::add($this->storage, $currency, $share);
        $this->ordersWithStorage[$currency][$orderId] = true;
        if ($isEstimate) {
            $this->storageOfARunningMonth[$currency] = true;
        }
    }

    /** @return array<string, array{amount: Money, orders: int, is_estimate: bool}> by currency: what an order bears of the storage, to stand beside {@see costOfAnOrder()} */
    public function storageOfAnOrder(): array
    {
        $each = [];
        foreach ($this->storage as $currency => $sum) {
            $orders = count($this->ordersWithStorage[$currency]);
            $each[$currency] = ['amount' => $sum->dividedBy($orders), 'orders' => $orders, 'is_estimate' => isset($this->storageOfARunningMonth[$currency])];
        }

        return $each;
    }

    public function deliveredWithin(int $minutes): void
    {
        $this->delivered++;
        $this->minutes += max(0, $minutes);
    }

    public function orders(): int
    {
        return count($this->orders);
    }

    /** @return array<string, array{amount: Money, orders: int, is_estimate: bool}> by currency, over the orders a cost is known of */
    public function costOfAnOrder(): array
    {
        $each = [];
        foreach ($this->cost as $currency => $sum) {
            $orders = count($this->ordersWithACost[$currency]);
            $each[$currency] = ['amount' => $sum->dividedBy($orders), 'orders' => $orders, 'is_estimate' => isset($this->estimated[$currency])];
        }

        return $each;
    }

    public function meanHours(): ?float
    {
        return $this->delivered === 0 ? null : round($this->minutes / 60 / $this->delivered, 1);
    }

    /** @param array<string, Money> $to */
    public static function add(array &$to, string $currency, Money $amount): void
    {
        $to[$currency] = ($to[$currency] ?? Money::zero())->plus($amount);
    }
}
