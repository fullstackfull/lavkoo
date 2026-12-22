<?php

namespace App\Services\Payments;

/**
 * What a gateway itself says about one of its transactions, obtained by the server (D2-11).
 *
 * Three outcomes, not two. `paid` is a confirmation; `refused` is the gateway saying the money did not move; `unknown` is everything else — a timeout,
 * a malformed answer, a transaction the gateway has no record of. An unknown outcome settles nothing AND fails nothing: telling a paying customer their
 * payment failed because a connection dropped is the worse of the two mistakes, and it is the mistake this project already refuses to make for
 * MyFatoorah and Paymera.
 *
 * One unknown outcome says more than the others: `open`, an unknown that carries the transaction's reference. The gateway answered about the
 * transaction, and either it has not concluded it yet, or nothing it said ties it to a payment of ours. It settles and fails as little as any other
 * unknown. It is told apart because the money may have moved or may yet move, so the customer is told that the payment is being checked and not that
 * it failed.
 *
 * `reference` is the GATEWAY's own reference for the transaction, which is what the confirmation register is keyed on.
 * `merchantReference` is what the gateway says OUR reference for it was -- the payment the money was taken for -- and it is null for a gateway
 * or an endpoint that does not say. Whether an answer may settle a given payment is not decided here but by
 * App\Services\Payments\GatewayReturnVerification, which is the class that holds the payment.
 *
 * `said` and `saysTaken` decide nothing. They are for the person who looks into an unknown outcome: the gateway's own word for it, and whether
 * that word was that it took the money, in an answer that does not say which payment, how much or of what.
 */
final readonly class GatewayTransactionState
{
    public const PAID = 'paid';
    public const REFUSED = 'refused';
    public const UNKNOWN = 'unknown';

    private function __construct(
        public string $outcome,
        public ?string $reference = null,
        public mixed $minorUnits = null,
        public ?string $currency = null,
        public ?string $merchantReference = null,
        public ?string $said = null,
        public bool $saysTaken = false,
    ) {
    }

    public static function paid(string $reference, mixed $minorUnits, string $currency, ?string $merchantReference = null): self
    {
        return new self(outcome: self::PAID, reference: $reference, minorUnits: $minorUnits, currency: $currency, merchantReference: $merchantReference);
    }

    public static function refused(?string $reference = null, ?string $merchantReference = null): self
    {
        return new self(outcome: self::REFUSED, reference: $reference, merchantReference: $merchantReference);
    }

    public static function unknown(?string $reference = null, ?string $said = null, bool $saysTaken = false): self
    {
        return new self(outcome: self::UNKNOWN, reference: $reference, said: $said, saysTaken: $saysTaken);
    }

    /** @param string $reference the gateway's own reference of the transaction it answered about */
    public static function open(string $reference, ?string $merchantReference = null): self
    {
        return new self(outcome: self::UNKNOWN, reference: $reference, merchantReference: $merchantReference);
    }

    public function isPaid(): bool
    {
        return $this->outcome === self::PAID;
    }

    public function isRefused(): bool
    {
        return $this->outcome === self::REFUSED;
    }

    public function isUnknown(): bool
    {
        return $this->outcome === self::UNKNOWN;
    }

    /** An unknown outcome of a transaction the gateway did answer about, whose money may have been taken or may yet be. */
    public function isOpen(): bool
    {
        return $this->isUnknown() && $this->reference !== null;
    }
}
