<?php

namespace App\Services\Payments\Bnpl\Plans;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * A plan as its provider gave it. Every figure is the provider's, as text, in `currency`.
 *
 * `first` is what is paid today and is not among `later`. `fees` is null where the provider says nothing of them, which is not the same as none. A plan
 * whose payments do not add up to its total is not a plan and is refused here, so that no page can show one.
 */
final readonly class ProviderPlan
{
    /** @param list<PlanPayment> $later */
    public function __construct(
        public string $gateway,
        public string $product,
        public string $currency,
        public PlanPayment $first,
        public array $later,
        public string $total,
        public ?string $fees = null,
        public ?DateTimeImmutable $validUntil = null,
        public ?string $termsUrl = null,
    ) {
        $sum = BigDecimal::of($first->amount);
        foreach ($later as $payment) {
            $sum = $sum->plus($payment->amount);
        }
        if (!$sum->isEqualTo($total)) {
            throw new InvalidArgumentException("The payments of a plan of {$gateway} do not add up to its total.");
        }
    }

    public function numberOfPayments(): int
    {
        return 1 + count($this->later);
    }
}
