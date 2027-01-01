<?php

namespace App\Services\Fulfillment\Report;

use App\Enums\Fulfillment\WayToShareStorage;
use App\Services\OperationalCosts\Support\Money;

/** The storage of one account in one month that names no parcel, and who bears it. The shares of a currency add up to exactly its bill. */
final readonly class StorageOfAMonth
{
    /**
     * @param array<string, Money> $billed by currency
     * @param array<string, array<int, Money>> $ofParcels by currency and the number of the shipment
     * @param array<string, array<string, Money>> $ofGoods by currency and sku
     * @param int $daysCounted on how many days of the month the goods were counted
     */
    public function __construct(
        public ?WayToShareStorage $way,
        public array $billed,
        public array $ofParcels = [],
        public array $ofGoods = [],
        public int $daysCounted = 0,
        public bool $isOver = true,
    ) {
    }

    /** Was there something to share, a decision how, and somebody to bear it? */
    public function isShared(): bool
    {
        return $this->ofParcels !== [] || $this->ofGoods !== [];
    }

    /** Why it is shown as one sum, as the key of a sentence; null where it is shared or there is nothing to share. */
    public function whyNotShared(): ?string
    {
        return match (true) {
            $this->billed === [] || $this->isShared() => null,
            $this->way === null => 'nobody_decided_yet_how_storage_is_shared',
            $this->way === WayToShareStorage::NotShared => 'storage_shared_by_not_shared',
            $this->way === WayToShareStorage::ParcelsOfTheMonth => 'no_parcel_went_out_that_month',
            default => 'nobody_counted_the_goods_that_month',
        };
    }
}
