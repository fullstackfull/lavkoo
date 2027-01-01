<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Services\Fulfillment\Data\MoneyAssessment;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Collection;

/** A parcel as it would be, before anything of it is written. */
final readonly class DirectPlan
{
    /** @param Collection<int, object> $lines @param array<int, int> $units by order line */
    public function __construct(
        public DirectParcelRequest $request,
        public ProviderConfig $account,
        public Collection $lines,
        public array $units,
        public MoneyAssessment $money,
        public float $weightKg,
        public string $country,
    ) {
    }

    public function isReturn(): bool
    {
        return $this->request->returns !== null;
    }
}
