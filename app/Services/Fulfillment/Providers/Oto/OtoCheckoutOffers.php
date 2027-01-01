<?php

namespace App\Services\Fulfillment\Providers\Oto;

/** What one basket may be sent with, as its customer is shown it. What the carrier asks of the shop stays with the shop. */
final readonly class OtoCheckoutOffers
{
    /**
     * @param list<OtoOffer> $offers
     * @param list<array{day: string, from: string, to: string}> $slots
     * @param array<int, list<array{name: string, address: string, hours: string, cash: bool}>> $points by the number of the offer
     */
    public function __construct(
        public int $accountId,
        public array $offers,
        public array $slots = [],
        public array $points = [],
        public ?int $chosenOption = null,
        public ?string $chosenSlot = null,
    ) {
    }

    public function offer(int $optionId): ?OtoOffer
    {
        return collect($this->offers)->firstWhere('optionId', $optionId);
    }

    /** @param array{day: string, from: string, to: string} $slot */
    public static function slotKey(array $slot): string
    {
        return "{$slot['day']} {$slot['from']}-{$slot['to']}";
    }

    /** @return array{day: string, from: string, to: string}|null */
    public function slot(?string $key): ?array
    {
        return collect($this->slots)->first(static fn (array $slot): bool => self::slotKey($slot) === $key);
    }

    /** @return array<string, mixed> the answer an app reads */
    public function toArray(): array
    {
        return [
            'ways' => array_map(fn (OtoOffer $offer): array => [
                'id' => $offer->optionId,
                'name' => $offer->name,
                'time' => $offer->time,
                'promised_on' => $offer->promisedOn,
                'order_before' => $offer->cutOff,
                'customer_collects' => $offer->isCollectedByTheCustomer(),
                'takes_cash' => $offer->takesCash(),
                'points' => $this->points[$offer->optionId] ?? [],
                'is_chosen' => $offer->optionId === $this->chosenOption,
            ], $this->offers),
            'times' => array_map(fn (array $slot): array => $slot + ['key' => self::slotKey($slot), 'is_chosen' => self::slotKey($slot) === $this->chosenSlot], $this->slots),
        ];
    }
}
