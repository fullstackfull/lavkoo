<?php

namespace Tests\Feature\Payments\Bnpl;

use App\Enums\Bnpl\AttemptStatus;
use App\Services\Payments\Bnpl\BnplPaymentIntent;
use App\Services\Payments\Bnpl\BnplProvider;
use App\Services\Payments\Bnpl\BnplProviderOutcome;

/**
 * A buy-now-pay-later provider, as the platform half sees one.
 *
 * It exists because **no adapter exists**, deliberately (the owner's Q-09 and Q-33), and the whole point of
 * {@see BnplProvider} being an interface is that everything above it can be driven and proved before one does. This
 * double answers whatever a test tells it to, counts the calls it was given, and remembers the idempotency keys it
 * saw -- which is how "the provider was asked once" is asserted rather than assumed.
 *
 * It is not a model of Tabby or of Tamara and must never become one: the day an adapter is written, it is written
 * against the provider's own documentation, and this file does not change.
 */
final class ABnplProviderDouble implements BnplProvider
{
    /** @var list<array{operation: string, amount: ?string, key: string}> every call, in order */
    public array $calls = [];

    public function __construct(
        private readonly string $gateway = 'tabby',
        private ?BnplProviderOutcome $next = null,
    ) {
    }

    public function willAnswer(BnplProviderOutcome $outcome): self
    {
        $this->next = $outcome;

        return $this;
    }

    /** How many times one operation was actually asked of the provider. */
    public function timesAsked(string $operation): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call['operation'] === $operation));
    }

    public function gateway(): string
    {
        return $this->gateway;
    }

    public function start(BnplPaymentIntent $intent, string $externalIdentifier): BnplProviderOutcome
    {
        $this->calls[] = ['operation' => 'start', 'amount' => $intent->amount, 'key' => $externalIdentifier];

        return $this->answer();
    }

    public function read(string $providerReference): BnplProviderOutcome
    {
        $this->calls[] = ['operation' => 'read', 'amount' => null, 'key' => $providerReference];

        return $this->answer();
    }

    public function capture(string $providerReference, string $amount, string $currency, string $idempotencyKey): BnplProviderOutcome
    {
        $this->calls[] = ['operation' => 'capture', 'amount' => $amount, 'key' => $idempotencyKey];

        return $this->answer();
    }

    public function cancel(string $providerReference, string $idempotencyKey): BnplProviderOutcome
    {
        $this->calls[] = ['operation' => 'cancel', 'amount' => null, 'key' => $idempotencyKey];

        return $this->answer();
    }

    public function refund(string $providerReference, string $amount, string $currency, string $idempotencyKey, ?string $reason = null): BnplProviderOutcome
    {
        $this->calls[] = ['operation' => 'refund', 'amount' => $amount, 'key' => $idempotencyKey];

        return $this->answer();
    }

    private function answer(): BnplProviderOutcome
    {
        return $this->next ?? new BnplProviderOutcome(status: AttemptStatus::Authorised);
    }
}
