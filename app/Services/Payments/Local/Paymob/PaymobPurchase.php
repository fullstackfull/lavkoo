<?php

namespace App\Services\Payments\Local\Paymob;

use SensitiveParameter;

/** What Paymob is told of a payment: who pays, by the fields it requires and no more, and lines that come to the amount exactly. Personal data: never logged or kept. */
final readonly class PaymobPurchase
{
    /** @param list<array{name: string, amount: int, description: string, quantity: int}> $lines */
    public function __construct(
        public array $lines,
        #[SensitiveParameter] public string $firstName,
        #[SensitiveParameter] public string $lastName,
        #[SensitiveParameter] public string $email,
        #[SensitiveParameter] public string $phone,
    ) {
    }

    public function units(): int
    {
        return array_sum(array_column($this->lines, 'amount'));
    }
}
