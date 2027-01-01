<?php

namespace App\Services\Payments\Engine\Compare;

use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\Data\RoutingExclusion;

/** The two answers to one payment nobody makes. */
final readonly class Comparison
{
    /**
     * @param array<string, WayToPay> $before by gateway
     * @param array<string, WayToPay> $after by gateway
     * @param list<RoutingExclusion> $excluded why the new choice does not offer the rest
     */
    public function __construct(public PaymentContext $context, public array $before, public array $after, public array $excluded)
    {
    }

    /** @return array<string, list<string>> gateway => what differs; `offered` where only one of the two offers it */
    public function differences(): array
    {
        $found = [];
        foreach ([...$this->before, ...$this->after] as $gateway => $way) {
            $found[$gateway] = isset($this->before[$gateway], $this->after[$gateway])
                ? $this->after[$gateway]->differsFrom(other: $this->before[$gateway])
                : ['offered'];
        }

        return array_filter($found);
    }

    public function isTheSame(): bool
    {
        return $this->differences() === [];
    }
}
