<?php

namespace App\Services\Odoo\Documents\Data;

use App\Services\OperationalCosts\Support\Money;

/** An order in the money it was sold in. The lines add up to exactly `total`. */
final readonly class PaidOrder
{
    /** @param list<PaidLine> $lines */
    public function __construct(
        public int $id,
        public ?int $customerId,
        public ?int $legalEntityId,
        public string $country,
        public string $currency,
        public int $decimals,
        public Money $total,
        public bool $hasTheTaxInItsPrices,
        public bool $isOfASeller,
        public ?int $sellerId,
        public bool $isATillSale,
        public bool $isFromAMarketplace,
        public bool $isASale,
        public string $placedAt,
        public string $rate,
        public string $paidWith,
        public bool $isPaid,
        public array $lines,
        public bool $isSentByTheSeller,
        /** The goods are the seller's, who sells them through the company. Said by the scope. */
        public bool $isSoldForTheSeller = false,
    ) {
    }

    /** Whether the money of this line is the company's only to pass on. What the company carries to the door itself it also earns. */
    public function isPassedOn(PaidLine $line): bool
    {
        return $this->isSoldForTheSeller && ($line->kind === PaidLine::GOODS || $this->isSentByTheSeller);
    }

    /** What Odoo is given for it: an invoice of a sale, or the paper of money taken for somebody else. */
    public function moveType(): string
    {
        return $this->isSoldForTheSeller ? 'out_receipt' : 'out_invoice';
    }

    public function soldForTheSeller(): self
    {
        return new self(...['isSoldForTheSeller' => true] + get_object_vars($this));
    }
}
