<?php

namespace App\Services\Fulfillment\Decision\Data;

use App\Services\OperationalCosts\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * What a company asks for a parcel, out of a contract or an offer that is kept here. Amounts are written as decimals in their own currency. It is never what
 * the customer pays, and never what the company billed in the end.
 */
final readonly class KeptPrice
{
    /**
     * @param string $amount without tax
     * @param array<string, string> $parts what it is made of, by translation key
     * @param string|null $tax beside the amount; null where nobody wrote it, and '0' where the contract says there is none
     * @param int|null $chargedGrams the weight it was charged by, where its contract was asked
     * @param int|null $contractId the contract it was read from; null for an offer of the company
     * @param self|null $preparing what somebody else asks for preparing the goods
     */
    public function __construct(
        public string $amount,
        public string $currency,
        public ?int $days = null,
        public array $parts = [],
        public ?CarbonInterface $until = null,
        public ?string $tax = null,
        public ?int $chargedGrams = null,
        public ?int $contractId = null,
        public ?int $contractVersion = null,
        public ?self $preparing = null,
    ) {
    }

    public function with(?self $preparing): self
    {
        return new self(...['preparing' => $preparing] + get_object_vars($this));
    }

    /** With the preparing by somebody else; null where that is in another currency, for two currencies are not added. */
    public function whole(): ?string
    {
        return match (true) {
            $this->preparing === null => $this->amount,
            $this->preparing->currency !== $this->currency => null,
            default => (string) Money::of($this->amount)->plus($this->preparing->amount),
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['until' => $this->until?->toIso8601String(), 'preparing' => $this->preparing?->toArray()] + get_object_vars($this);
    }

    /** @param array<string, mixed>|null $kept */
    public static function fromArray(?array $kept): ?self
    {
        return $kept === null ? null : new self(...[
            'until' => ($kept['until'] ?? null) === null ? null : Carbon::parse($kept['until']), 'preparing' => self::fromArray($kept['preparing'] ?? null),
        ] + array_filter($kept, static fn (string $name): bool => property_exists(self::class, $name), ARRAY_FILTER_USE_KEY));
    }
}
