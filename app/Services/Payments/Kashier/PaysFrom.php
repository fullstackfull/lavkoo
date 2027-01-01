<?php

namespace App\Services\Payments\Kashier;

use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;

/**
 * What the customer gave of their own to be asked for the money at: an InstaPay address, with the moment they agreed to be sent a request, and the number
 * of a wallet. It stands on the payment, is passed to Kashier once and is neither kept with the attempt nor written to a log.
 */
final readonly class PaysFrom
{
    /** The name under `payer_information` of the payment. */
    public const KEPT_AS = 'pays_from';

    private function __construct(public ?string $instapayAddress, public bool $agreed, public ?string $walletNumber, public ?string $phone)
    {
    }

    public static function of(Attempt $attempt): self
    {
        $payer = json_decode((string) PaymentRequest::query()->whereKey($attempt->paymentRequestId)->value('payer_information'), true);
        $payer = is_array($payer) ? $payer : [];
        $from = is_array($payer[self::KEPT_AS] ?? null) ? $payer[self::KEPT_AS] : [];

        return new self(
            instapayAddress: self::text($from['instapay_address'] ?? null),
            agreed: self::text($from['agreed_at'] ?? null) !== null,
            walletNumber: self::text($from['wallet_number'] ?? null),
            phone: self::text($payer['phone'] ?? null),
        );
    }

    /** A mobile number as Kashier writes one, 01 and nine digits, null where it is none. */
    public static function mobile(?string $number): ?string
    {
        $digits = preg_replace('/^(00)?20(?=1\d{9}$)/', '0', preg_replace('/\D+/', '', (string) $number));

        return preg_match('/^01\d{9}$/D', $digits) === 1 ? $digits : null;
    }

    public function hasAnInstapayAddress(): bool
    {
        return preg_match('/^[^\s@]{1,64}@[A-Za-z0-9.\-]{2,64}$/D', (string) $this->instapayAddress) === 1;
    }

    private static function text(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
