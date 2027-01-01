<?php

namespace App\Services\Payments\Engine\Compare;

/** How one gateway would take one payment, as either way of choosing says it. `units` is null where the gateway has no whole unit for the amount. */
final readonly class WayToPay
{
    public function __construct(
        public string $gateway,
        public int $position,
        public ?int $accountId,
        public string $environment,
        public string $currency,
        public ?string $amount,
        public ?int $units,
        public ?string $merchant = null,
    ) {
    }

    /** @return list<string> what of it is not as the other says, by name */
    public function differsFrom(self $other): array
    {
        return array_keys(array_filter(
            array_diff_key(get_object_vars($this), ['merchant' => true]),
            static fn (mixed $value, string $name): bool => $value !== $other->{$name},
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
