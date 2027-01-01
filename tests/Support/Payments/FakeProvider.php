<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use RuntimeException;

/**
 * What an invented provider knows: the payments that were made there, by its own number, and every question it was asked. A test says what becomes of a
 * payment here and then lets the real code ask.
 */
final class FakeProvider
{
    /** @var array<string, array<string, mixed>> by the number the provider gave */
    public array $payments = [];

    /** @var array<string, array<string, mixed>> */
    public array $refunds = [];

    /** @var list<string> the name of every call, in order */
    public array $calls = [];

    /** The next answer to a start is lost on the way: the provider made the payment and nobody heard of it. */
    public bool $losesTheNextAnswer = false;

    /** The provider cannot be reached at all. */
    public bool $isDown = false;

    /** Numbers its payments from one inside every merchant, as some do. */
    public bool $numbersPerMerchant = false;

    /** What a refund is answered with at first. */
    public RefundState $refundsAre = RefundState::GIVEN_BACK;

    /** @param array<string, mixed> $facts */
    public function make(array $facts): string
    {
        $same = array_filter($this->payments, static fn (array $payment): bool => $payment['merchant'] === $facts['merchant']);
        $number = $this->numbersPerMerchant ? $facts['merchant'] . '|' . (count($same) + 1) : (string) (700000 + count($this->payments) + 1);
        $this->payments[$number] = [...$facts, 'number' => $this->numbersPerMerchant ? (string) (count($same) + 1) : $number, 'state' => PaymentState::WAITING];

        return $number;
    }

    /** The customer paid. @param array<string, mixed> $instead what the provider says otherwise than it was asked */
    public function collect(string $ourReference, array $instead = []): void
    {
        $this->become($ourReference, PaymentState::COLLECTED, $instead);
    }

    /** @param array<string, mixed> $instead */
    public function become(string $ourReference, PaymentState $state, array $instead = []): void
    {
        foreach ($this->payments as $number => $payment) {
            if ($payment['our_reference'] === $ourReference) {
                $this->payments[$number] = [...$payment, 'state' => $state, ...$instead];
            }
        }
    }

    public function timesCalled(string $call): int
    {
        return count(array_keys($this->calls, $call, true));
    }

    public function answer(string $call): void
    {
        $this->calls[] = $call;
        if ($this->isDown) {
            throw new RuntimeException('The provider did not answer.');
        }
    }
}
