<?php

namespace App\Services\Fulfillment\OwnGoods;

use Carbon\CarbonInterface;

/** What was decided for one parcel, as it is written down with it and never worked out again. */
final readonly class FrozenDecision
{
    /**
     * @param string $role the work the company does for this parcel: shipping only, storing and packing with shipping, supplying with shipping
     * @param string $way directly with the company, or through a platform that books it
     * @param string $carrierName who really drives, where a platform chose somebody
     */
    public function __construct(
        public string $role,
        public string $service = '',
        public string $way = 'direct',
        public string $carrierName = '',
        public ?string $ruleReference = null,
        public ?string $reason = null,
        public ?string $price = null,
        public ?string $priceCurrency = null,
        public bool $priceIsEstimate = true,
        public ?CarbonInterface $promisedOn = null,
    ) {
    }

    /** @return array<string, mixed> the columns of `carrier_parcels` */
    public function asColumns(): array
    {
        return [
            'role' => $this->role, 'way' => $this->way, 'service' => $this->service, 'carrier_name' => $this->carrierName, 'rule_reference' => $this->ruleReference,
            'reason' => $this->reason === null ? null : mb_substr($this->reason, 0, 191), 'price' => $this->price, 'price_currency' => $this->price === null ? null : $this->priceCurrency,
            'price_is_estimate' => $this->priceIsEstimate, 'promised_on' => $this->promisedOn?->toDateString(), 'decided_at' => now(),
        ];
    }
}
