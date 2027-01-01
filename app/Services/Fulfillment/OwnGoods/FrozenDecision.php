<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use Carbon\CarbonInterface;
use InvalidArgumentException;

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

    /** What the owner's rules answered, as it is written down with the parcel. Ask only for an answer that chose somebody. */
    public static function of(WhoShips $answer, string $way = 'direct', ?CarbonInterface $promisedOn = null): self
    {
        $chosen = $answer->chosen ?? throw new InvalidArgumentException('Nobody was chosen.');

        return new self(
            role: $chosen->role->value, service: (string) $chosen->service, way: $way,
            ruleReference: $chosen->ruleId === null ? 'by_hand' : 'rule:' . $chosen->ruleId . ($answer->version === null ? '' : ':v' . $answer->version),
            reason: $chosen->ruleTitle, price: $chosen->price?->amount, priceCurrency: $chosen->price?->currency, promisedOn: $promisedOn ?? ($chosen->price?->days === null ? null : now()->addDays($chosen->price->days)),
        );
    }

    /** With what the contract of the company says it costs, which stays an estimate until the company tells its own price. */
    public function pricedBy(KeptPrice $contract): self
    {
        return new self(...[
            'price' => $contract->amount, 'priceCurrency' => $contract->currency, 'priceIsEstimate' => true,
            'promisedOn' => $this->promisedOn ?? ($contract->days === null ? null : now()->addDays($contract->days)),
        ] + get_object_vars($this));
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
