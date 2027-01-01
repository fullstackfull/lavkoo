<?php

namespace App\Services\Odoo\Documents\Data;

use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;

/** One time money of an order was given back, in the money of the order. */
final readonly class GivenMoney
{
    public const ON_AN_EDIT = 'order_edit';

    /**
     * @param string|null $line the line of the order it is of; null where it is of all that was left
     * @param int|null $quantity null where the whole line came back
     * @param string|null $way null where nothing says which way it went
     */
    public function __construct(
        public LocalRef $ref,
        public Money $amount,
        public ?string $line,
        public ?int $quantity,
        public ?string $way,
        public bool $isCarriedOut,
        public string $givenAt,
    ) {
    }

    /** The return of an edit lowered the order itself, and its invoice with it: money that went back, and nothing to correct. */
    public function correctsTheInvoice(): bool
    {
        return $this->ref->type !== self::ON_AN_EDIT;
    }
}
