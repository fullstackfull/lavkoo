<?php

namespace Tests\Unit\Payments;

use App\Models\PaymentRequest;
use App\Services\Payments\PaymentAttemptReference;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A gateway that wants a new reference for every attempt is given one that still says which payment the attempt was for. */
class AnAttemptsReferenceNamesItsPaymentTest extends TestCase
{
    private const PAYMENT = '9b1f0c52-7a0e-4c55-9b0a-0d5a7c1e2f33';

    public function test_every_attempt_has_a_reference_of_its_own_and_each_names_the_payment(): void
    {
        $payment = (new PaymentRequest())->forceFill(['id' => self::PAYMENT]);

        $first = PaymentAttemptReference::for(payment: $payment);
        $second = PaymentAttemptReference::for(payment: $payment);

        $this->assertNotSame($first, $second);
        $this->assertSame([self::PAYMENT, self::PAYMENT], array_map(PaymentAttemptReference::paymentIdIn(...), [$first, $second]));
        // Paytm takes fifty characters and lists which ones; bKash takes more of both.
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9@_.-]{1,50}$/', $first);
    }

    /** @return array<string, array{string}> */
    public static function aReferenceOfAnotherMaking(): array
    {
        return ['a second' => ['1766412311'], 'a random word' => ['aBcDeF-512'], 'nothing' => [''], 'no id where one belongs' => [str_repeat('x', 45)]];
    }

    #[DataProvider('aReferenceOfAnotherMaking')]
    public function test_a_reference_of_another_making_names_no_payment(string $reference): void
    {
        $this->assertSame('', PaymentAttemptReference::paymentIdIn(reference: $reference));
    }
}
