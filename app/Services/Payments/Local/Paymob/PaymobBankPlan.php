<?php

namespace App\Services\Payments\Local\Paymob;

/** One plan of one bank as Paymob gave it for one amount. `monthly` and `fees` are in the hundredths of the currency. `fees` null: nothing was said of them. */
final readonly class PaymobBankPlan
{
    public function __construct(
        public string $id,
        public string $bank,
        public int $months,
        public int $monthly,
        public ?string $interestRate,
        public ?int $fees,
    ) {
    }
}
