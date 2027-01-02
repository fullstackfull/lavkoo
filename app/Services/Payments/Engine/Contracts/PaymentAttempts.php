<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\ProviderAnswer;

/** The attempts of this shop and the only door a payment starts, is confirmed and is given back through. */
interface PaymentAttempts
{
    /** Decides again, freezes the route and stores the attempt, before anything is sent. A gateway that is no longer offered is refused with a reason. */
    public function open(PaymentContext $context, string $gateway, string $paymentRequestId): Attempt;

    public function ofPayment(string $paymentRequestId): ?Attempt;

    /** @return list<Attempt> every one of them, so that two that both took money are both seen */
    public function ofOrder(int $orderId): array;

    /** Compares the answer with the frozen route and settles once, however often and in whatever order it arrives. Answers the attempt as it then stands. */
    public function hear(Attempt $attempt, ProviderAnswer $answer): Attempt;
}
