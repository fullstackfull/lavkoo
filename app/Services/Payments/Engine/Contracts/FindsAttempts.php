<?php

namespace App\Services\Payments\Engine\Contracts;

use App\Services\Payments\Engine\Data\Attempt;

/** An attempt by the names others know it by. */
interface FindsAttempts
{
    public function ofId(string $id): ?Attempt;

    /**
     * By the reference the provider gave. Two that answer to it are no answer, because nobody can say whose the money is: name the merchant.
     */
    public function ofReference(string $gateway, string $environment, ?string $externalMerchant, string $reference): ?Attempt;
}
