<?php

namespace App\Services\Payments\Bnpl;

use App\Models\PaymentAccountAssignment;
use App\Services\Payments\Engine\ChannelOfTheRequest;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Sellers\WhoSells;
use Brick\Math\BigDecimal;

/**
 * Whether a method that is paid later is offered here, in a market where a person handed it to the engine: the engine's own choice, so that the page, the
 * app's list and the start of the payment cannot say three things. In every other market nothing is asked of it and the older rule answers as it did.
 *
 * The engine reads the older lists while it decides, and this is in them. So it is found when it is asked and not when this is made, and a question that
 * comes from inside its own decision is answered by the older rule: one object of this class serves a request, which is how it knows.
 */
final class ChosenByTheEngine
{
    private bool $isDeciding = false;

    public function __construct(private readonly WhoSells $sellers)
    {
    }

    public function governs(string $gateway): bool
    {
        return !$this->isDeciding && app(RoutesPayments::class)->governs(gateway: $gateway, market: $this->sellers->marketServed());
    }

    public function offerOf(string $gateway, string $currency, ?string $amount): ?RoutingOffer
    {
        $market = $this->sellers->marketServed();

        $context = new PaymentContext(
            market: $market,
            company: $this->sellers->in(market: $market),
            currency: strtoupper($currency),
            amount: $amount === null ? null : (string) BigDecimal::of($amount)->strippedOfTrailingZeros(),
            channel: ChannelOfTheRequest::of(request: request()),
            gateway: $gateway,
        );

        $this->isDeciding = true;
        try {
            return app(RoutesPayments::class)->decide($context)->offers[0] ?? null;
        } finally {
            $this->isDeciding = false;
        }
    }

    /** @return array{minimum?: string, maximum?: string} the smallest and the largest order of the account it goes to, where the owner wrote them */
    public function limitsOf(string $gateway, string $currency): array
    {
        $assignment = PaymentAccountAssignment::query()->find($this->offerOf(gateway: $gateway, currency: $currency, amount: null)?->assignmentId);

        return array_filter(['minimum' => $assignment?->min_amount, 'maximum' => $assignment?->max_amount], static fn (?string $limit): bool => $limit !== null);
    }
}
