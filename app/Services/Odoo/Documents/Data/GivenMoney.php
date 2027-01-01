<?php

namespace App\Services\Odoo\Documents\Data;

use App\Services\Odoo\Data\LocalRef;
use App\Services\OperationalCosts\Support\Money;

/** One time money of an order was given back, in the money of the order. */
final readonly class GivenMoney
{
    public const ON_AN_EDIT = 'order_edit';

    /** Sent back from the page of a gateway, with no refund of the shop behind it: a row of `myfatoorah_refunds`, or of `payment_attempt_refunds`. */
    public const BY_THE_GATEWAY = 'gateway_refund';

    /** The same of a promise to pay later: a row of `bnpl_attempt_operations`. */
    public const BY_THE_PROVIDER = 'promise_refund';

    /**
     * @param string|null $line the line of the order it is of; null where it is of all that was left
     * @param int|null $quantity null where the whole line came back
     * @param string|null $way null where nothing says which way it went
     * @param string|null $because why it waits for a person, where its own record says so
     */
    public function __construct(
        public LocalRef $ref,
        public Money $amount,
        public ?string $line,
        public ?int $quantity,
        public ?string $way,
        public bool $isCarriedOut,
        public string $givenAt,
        public ?string $because = null,
        /** The refund of a gateway that is the money of this one. */
        public ?LocalRef $sentAs = null,
    ) {
    }

    /** It is known to have gone through this gateway now. */
    public function through(self $sent): self
    {
        return new self(...['way' => $sent->way, 'isCarriedOut' => $sent->isCarriedOut, 'because' => $sent->because, 'sentAs' => $sent->ref] + get_object_vars($this));
    }

    public function waitsBecause(string $reason): self
    {
        return new self(...['because' => $this->because ?? $reason] + get_object_vars($this));
    }

    /**
     * The return of an edit lowered the order itself, and its invoice with it: money that went back, and nothing to correct. Money nobody decided a refund for
     * corrects nothing either, until somebody does.
     */
    public function correctsTheInvoice(): bool
    {
        return !in_array($this->ref->type, [self::ON_AN_EDIT, self::BY_THE_GATEWAY, self::BY_THE_PROVIDER], true);
    }
}
