<?php

namespace App\Services\Payments\Fawry;

/**
 * One plan of a bank as Fawry lists it for a merchant. `id` is its number at Fawry and good at that account alone. `rate` is what Fawry wrote: "the rate
 * which the customer will pay", with no word on whether it is a percentage, of what and for how long, so no monthly payment is worked out from it.
 */
final readonly class FawryBankPlan
{
    public function __construct(
        public string $id,
        public string $bank,
        public string $bankInArabic,
        public string $bankInEnglish,
        public string $cards,
        public int $months,
        public ?string $rate,
    ) {
    }
}
