<?php

namespace App\Services\Fulfillment\Providers\Oto;

/** One way to send one parcel: whose contract, which carrier, what it costs the shop. What the customer paid for delivery is not in here and is not changed by it. */
final readonly class OtoOffer
{
    /** OTO's own contract with the carrier, paid out of the shop's credit at OTO. */
    public const OF_OTO = 'oto';
    /** The shop's own contract with the carrier, which OTO only passes on. */
    public const OWN = 'own';

    public function __construct(
        public int $optionId,
        public string $name,
        public string $carrier,
        public string $service,
        public string $delivery,
        public string $contract,
        public float $price,
        public string $currency,
        public float $cashFee = 0.0,
        public ?float $mostCash = null,
        public ?float $mostValue = null,
        public ?float $returnFee = null,
        public ?string $cutOff = null,
        public ?string $promisedOn = null,
        public ?string $time = null,
        public ?string $handover = null,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function read(array $row, string $contract): ?self
    {
        if (!is_numeric($row['deliveryOptionId'] ?? null) || !is_numeric($row['price'] ?? null) || trim((string) ($row['currency'] ?? '')) === '') {
            return null;
        }
        $number = static fn (string $key): ?float => is_numeric($row[$key] ?? null) ? (float) $row[$key] : null;
        $word = static fn (string $key): ?string => is_scalar($row[$key] ?? null) && trim((string) $row[$key]) !== '' ? mb_substr(trim((string) $row[$key]), 0, 160) : null;
        $promised = $word('estimatedDeliveryDate');

        return new self(
            optionId: (int) $row['deliveryOptionId'],
            name: $word('deliveryOptionName') ?? (string) $row['deliveryOptionId'],
            carrier: mb_strtolower($word('deliveryCompanyName') ?? ''),
            service: $word('serviceType') ?? '',
            delivery: $word('deliveryType') ?? '',
            contract: $contract,
            price: (float) $row['price'],
            currency: strtoupper((string) $word('currency')),
            cashFee: $number('codCharge') ?? 0.0,
            mostCash: $number('maxCODValue'),
            mostValue: $number('maxOrderValue'),
            returnFee: $number('returnFee'),
            cutOff: $word('pickupCutOffTime'),
            promisedOn: $promised !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $promised) === 1 ? substr($promised, 0, 10) : null,
            time: $word('avgDeliveryTime'),
            handover: $word('pickupDropoff'),
        );
    }

    public function costs(float $cash): float
    {
        return $this->price + ($cash > 0 ? $this->cashFee : 0.0);
    }

    /** At a counter of the carrier or in a locker, and not at the customer's door (`deliveryType`: pickupByCustomer, locker). */
    public function isCollectedByTheCustomer(): bool
    {
        return in_array(mb_strtolower($this->delivery), ['pickupbycustomer', 'locker'], true);
    }

    public function takesCash(): bool
    {
        return ($this->mostCash ?? 0.0) > 0;
    }

    /** @return array<string, mixed> what a parcel keeps of it */
    public function asColumns(): array
    {
        return [
            'delivery_option_id' => $this->optionId, 'option_name' => $this->name, 'carrier_code' => mb_substr($this->carrier, 0, 80), 'service_kind' => mb_substr($this->service, 0, 40),
            'delivery_kind' => mb_substr($this->delivery, 0, 40), 'contract' => $this->contract, 'carrier_price' => $this->price, 'cash_fee' => $this->cashFee, 'return_fee' => $this->returnFee,
            'price_currency' => $this->currency, 'promised_on' => $this->promisedOn, 'cut_off' => $this->cutOff === null ? null : mb_substr($this->cutOff, 0, 40),
        ];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /** @param array<string, mixed> $kept */
    public static function fromArray(array $kept): self
    {
        return new self(...$kept);
    }
}
