<?php

namespace App\Services\Payments\Doors;

use App\Enums\Payments\PaymentState;
use App\Services\Storefront\StorefrontChoice;

/** A payment of this customer that nobody can say the end of yet. It keeps the market, the sum and the currency it was started with, wherever the customer goes. */
final readonly class OpenPayment
{
    /**
     * @param list<int> $lines the rows of the basket it is for; none where it pays something else
     * @param string|null $page where the customer reads again what they were given to pay with: a number, a code to scan, a request
     */
    public function __construct(
        public string $id,
        public PaymentState $state,
        public string $amount,
        public string $currency,
        public ?string $market,
        public ?int $orderId,
        public array $lines,
        public string $startedAt,
        public ?string $page = null,
    ) {
    }

    /** @param iterable<int|string> $lines */
    public function isForSomeOf(iterable $lines): bool
    {
        return collect($lines)->map(static fn (int|string $line): int => (int) $line)->intersect($this->lines)->isNotEmpty();
    }

    /**
     * Whether nobody may pay for the same thing meanwhile: the provider may have taken the money. A customer who only closed the provider's page is not held
     * back; the first payment is asked about again before a second one starts, and stays in sight until then.
     */
    public function holdsBack(): bool
    {
        return $this->state->isUndecided() && $this->state !== PaymentState::WAITING;
    }

    /** The sum in the money it was started in, whatever the customer shops in now. */
    public function sum(): string
    {
        return withinTheCurrencyOf(currencyCode: $this->currency, callback: fn (): string => setCurrencySymbol(amount: (float) $this->amount, currencyCode: $this->currency));
    }

    public function shop(): string
    {
        return $this->market !== null && StorefrontChoice::isTold($this->market) ? StorefrontChoice::nameOf($this->market) : '';
    }

    /** @return array{payment_id: string, state: string, amount: string, currency: string, market: ?string, order_id: ?int, started_at: string, page: ?string} */
    public function toTheApp(): array
    {
        return [
            'payment_id' => $this->id,
            'state' => WordsOfAPayment::forTheCustomer($this->state),
            'amount' => $this->amount,
            'currency' => $this->currency,
            'market' => $this->market,
            'order_id' => $this->orderId,
            'started_at' => $this->startedAt,
            'page' => $this->page,
        ];
    }
}
