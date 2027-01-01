<?php

namespace Tests\Support\Payments;

use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Gateways\FindsAttempts;
use LogicException;

/** The attempts of the engine, until the engine's own stand beside this. It settles an attempt once, as the contract says. */
final class AttemptsOnPaper implements PaymentAttempts, FindsAttempts
{
    /** @var array<string, Attempt> */
    public array $attempts = [];

    /** @var list<ProviderAnswer> */
    public array $heard = [];

    /** @var array<string, int> */
    public array $settled = [];

    public function ofId(string $id): ?Attempt
    {
        return $this->attempts[$id] ?? null;
    }

    public function ofReference(int $accountId, string $reference): ?Attempt
    {
        foreach ($this->attempts as $attempt) {
            if ($attempt->route->accountId === $accountId && $attempt->providerReference === $reference) {
                return $attempt;
            }
        }

        return null;
    }

    public function hear(Attempt $attempt, ProviderAnswer $answer): Attempt
    {
        $this->heard[] = $answer;
        $stands = $this->attempts[$attempt->id];
        if ($stands->state->isMoneyTaken()) {
            return $stands;
        }
        if ($answer->state->isMoneyTaken()) {
            $this->settled[$attempt->id] = ($this->settled[$attempt->id] ?? 0) + 1;
        }

        return $this->attempts[$attempt->id] = new Attempt(
            id: $stands->id,
            paymentRequestId: $stands->paymentRequestId,
            orderGroupId: $stands->orderGroupId,
            route: $stands->route,
            state: $answer->state,
            providerReference: $stands->providerReference ?? $answer->reference,
        );
    }

    public function open(PaymentContext $context, string $gateway, string $paymentRequestId): Attempt
    {
        throw new LogicException('A notification opens no attempt.');
    }

    public function ofPayment(string $paymentRequestId): ?Attempt
    {
        throw new LogicException('not asked here');
    }

    public function ofOrder(int $orderId): array
    {
        throw new LogicException('not asked here');
    }
}
