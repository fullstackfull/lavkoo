<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Models\Order;
use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\OwnGoods\BoxOfAParcel;
use App\Services\Fulfillment\Support\ProviderConfig;

/** A parcel, or goods on their way back, as the carrier is asked about them before anything is written. */
final readonly class DirectPlan
{
    public function __construct(
        public Order $order,
        public ProviderConfig $account,
        public string $placeCode,
        public BoxOfAParcel $box,
        public MoneyAssessment $money,
        public float $weightKg,
        public string $country,
        public bool $isReturn = false,
    ) {
    }

    /** @return array<string, mixed> */
    public function columns(): array
    {
        return [
            'place_code' => $this->placeCode, 'weight_kg' => $this->weightKg, 'length_cm' => $this->box->lengthCm, 'width_cm' => $this->box->widthCm, 'height_cm' => $this->box->heightCm,
            'boxes' => max(1, $this->box->boxes),
        ];
    }
}
