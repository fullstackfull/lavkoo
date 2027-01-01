<?php

namespace App\Services\Fulfillment\Decision\Parcels;

use App\Enums\Fulfillment\DeliveryShare;
use App\Services\Fulfillment\Decision\Data\LineAsked;
use App\Services\Fulfillment\Decision\Data\ManualChoice;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\PaymentAsked;
use App\Services\Fulfillment\Support\ProviderCurrency;

/** One parcel of a basket or an order: what is asked about it, and the lines and the place it was made of. */
final readonly class ParcelOfGoods
{
    /** Under this name the kept decision says how the delivery price of the order was shared among its parcels. */
    public const SHARED_BY = 'delivery_shared_by';

    /**
     * @param non-empty-list<GoodsLine> $lines
     * @param DeliveryShare|null $sharedBy only for one of several parcels
     */
    public function __construct(public string $key, public ParcelAsked $asked, public array $lines, public PlaceOfGoods $place, public ?DeliveryShare $sharedBy = null)
    {
    }

    /** @return list<int> */
    public function productIds(): array
    {
        return array_values(array_unique(array_map(static fn (GoodsLine $line): int => $line->productId(), $this->lines)));
    }

    public function with(?ManualChoice $choice, ?string $reference): self
    {
        return new self($this->key, new ParcelAsked(...['choice' => $choice, 'reference' => $reference] + get_object_vars($this->asked)), $this->lines, $this->place, $this->sharedBy);
    }

    public function named(string $key): self
    {
        return new self($key, $this->asked, $this->lines, $this->place, $this->sharedBy);
    }

    /** A part of it under a name of its own. What the customer paid for the delivery stays with it only where it is all of the parcel. @param non-empty-list<GoodsLine> $lines */
    public function onlyWith(array $lines, string $name, ProviderCurrency $money, string $cash, string $currency): self
    {
        $units = static fn (GoodsLine $line): int => $line->quantity;
        $isWhole = array_sum(array_map($units, $lines)) === array_sum(array_map($units, $this->lines));

        return new self($name, new ParcelAsked(...[
            'lines' => array_map(fn (GoodsLine $line): LineAsked => $line->asked($this->place, $money), $lines),
            'payment' => new PaymentAsked(how: $this->asked->payment->how, cash: $cash, cashCurrency: (float) $cash > 0 ? $currency : null), 'customerPays' => $isWhole ? $this->asked->customerPays : null,
        ] + get_object_vars($this->asked)), $lines, $this->place, $this->sharedBy);
    }

    /** What is kept with the decision, so that the parcel is the same one whenever it is asked again. @return array<string, mixed> */
    public function kept(): array
    {
        return ($this->sharedBy === null ? [] : [self::SHARED_BY => $this->sharedBy->value]) + ['place' => $this->place->toArray(), 'lines' => array_map(
            static fn (GoodsLine $line): array => ['line' => $line->id, 'product' => $line->productId(), 'units' => $line->quantity], $this->lines,
        )];
    }
}
