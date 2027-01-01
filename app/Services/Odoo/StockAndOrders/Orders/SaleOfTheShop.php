<?php

namespace App\Services\Odoo\StockAndOrders\Orders;

use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;

/** A sale as it stands in the shop at this moment: of the store, or of a marketplace. */
final readonly class SaleOfTheShop
{
    public const OF_THE_SHOP = 'shop';

    public const OF_A_SELLER = 'seller';

    public const OF_A_TILL = 'till';

    public const OF_A_MARKETPLACE = 'marketplace';

    /** @param list<SaleLine> $lines */
    public function __construct(
        public LocalRef $ref,
        public string $kind,
        public string $number,
        public array $lines,
        public Money $total,
        public ?string $currency,
        public ?int $customerId,
        public bool $isPaid,
        public bool $isCancelled,
        public bool $hasLeft,
        public ?string $placedAt,
        public ?string $country,
        public ?int $legalEntityId,
        public string $channel,
        public ?int $orderId = null,
        public ?string $tracking = null,
        public ?string $movedAt = null,
        public ?int $addressId = null,
        public ?int $sellerId = null,
    ) {
    }

    /** What the sale is of. The same as long as its lines and its customer are. */
    public function sign(): string
    {
        return $this->signOf(static fn (SaleLine $line): array => [$line->key, ...$line->sign()]);
    }

    /** Whether the lines that carry this sign are ours as they stand. Those sent before a line had a name of its own are signed without it. */
    public function isSignedBy(string $sign): bool
    {
        return in_array($sign, [$this->sign(), $this->signOf(static fn (SaleLine $line): array => $line->sign())], true);
    }

    public function refOfLine(SaleLine $line): LocalRef
    {
        return new LocalRef(type: $this->ref->type, id: $this->ref->id, line: $line->key);
    }

    /** @param callable(SaleLine): list<mixed> $ofLine */
    private function signOf(callable $ofLine): string
    {
        return substr(hash('sha256', json_encode([$this->customerId, array_map($ofLine, $this->lines)], JSON_THROW_ON_ERROR)), 0, 10);
    }

    /** Another one at every move, also when the sale comes back to what it was before. */
    public function version(): string
    {
        return substr(hash('sha256', implode('|', [$this->movedAt, $this->sign(), $this->total, (int) $this->isPaid, (int) $this->isCancelled, (int) $this->hasLeft, $this->tracking])), 0, 16);
    }

    public function subject(): string
    {
        return $this->ref->type . ':' . $this->ref->id;
    }

    /** @return list<int> */
    public function productIds(): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (SaleLine $line): ?int => $line->productId, $this->lines))));
    }
}
