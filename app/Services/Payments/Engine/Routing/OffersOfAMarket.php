<?php

namespace App\Services\Payments\Engine\Routing;

use App\Enums\Payments\ExclusionReason;
use App\Models\PaymentGatewayOffer;
use App\Services\Payments\Engine\Data\PaymentContext;
use Illuminate\Support\Collection;

/** What the rows of one gateway say for one payment: whether it is off and where, its mode, name, place and whether it is the one marked first. */
final readonly class OffersOfAMarket
{
    /** @param Collection<int, PaymentGatewayOffer> $rows every row of the gateway for this market or for all of them, the widest first */
    private function __construct(private Collection $rows, private PaymentContext $context)
    {
    }

    /** @param iterable<PaymentGatewayOffer> $rows */
    public static function of(iterable $rows, PaymentContext $context): self
    {
        return new self(
            rows: collect($rows)
                ->filter(static fn (PaymentGatewayOffer $row): bool => $row->covers(currency: $context->currency, channel: $context->channel->value))
                ->sortBy(static fn (PaymentGatewayOffer $row): int => $row->weight())
                ->values(),
            context: $context,
        );
    }

    /** For a gateway that is governed, which is off in a market until a row says it is on. */
    public function whyOff(): ?ExclusionReason
    {
        return $this->whySwitchedOff() ?? ($this->rowOfTheMarket() === null ? ExclusionReason::MARKET_OFF : null);
    }

    /** For every other way to pay, which is as it always was until a row says otherwise. */
    public function whySwitchedOff(): ?ExclusionReason
    {
        $off = $this->rows->first(static fn (PaymentGatewayOffer $row): bool => !$row->is_on);
        return $off === null ? null : match (true) {
            $off->channel !== '' => ExclusionReason::CHANNEL_OFF,
            $off->currency !== '' => ExclusionReason::CURRENCY,
            $off->market !== '' => ExclusionReason::MARKET_OFF,
            default => ExclusionReason::GATEWAY_OFF,
        };
    }

    /** Test unless the row of the market says live, so that a gateway nobody finished setting up never reaches real money. */
    public function environment(): string
    {
        return $this->rowOfTheMarket()?->environment === 'live' ? 'live' : 'test';
    }

    /** @return array<string, string> */
    public function names(): array
    {
        return $this->last(static fn (PaymentGatewayOffer $row): bool => ($row->names ?? []) !== [])?->names ?? [];
    }

    public function position(): ?int
    {
        return $this->last(static fn (PaymentGatewayOffer $row): bool => $row->position !== null)?->position;
    }

    public function isDefault(): bool
    {
        return (bool) $this->rows->last()?->is_default;
    }

    private function rowOfTheMarket(): ?PaymentGatewayOffer
    {
        return $this->rows->first(fn (PaymentGatewayOffer $row): bool => $row->market === $this->context->market && $row->channel === '' && $row->currency === '');
    }

    private function last(callable $says): ?PaymentGatewayOffer
    {
        return $this->rows->last($says);
    }
}
