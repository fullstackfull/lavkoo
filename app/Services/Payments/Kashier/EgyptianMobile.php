<?php

namespace App\Services\Payments\Kashier;

use App\Models\PaymentRequest;
use App\Services\Payments\Engine\Data\Attempt;

/** A mobile number as Kashier writes one: 01 and nine digits. Null where it is none. */
final class EgyptianMobile
{
    public static function of(?string $number): ?string
    {
        $digits = preg_replace('/^(00)?20(?=1\d{9}$)/', '0', preg_replace('/\D+/', '', (string) $number));

        return preg_match('/^01\d{9}$/D', $digits) === 1 ? $digits : null;
    }

    /** Of whoever pays, as it stands on the payment. */
    public static function ofThePayer(Attempt $attempt): ?string
    {
        $payer = json_decode((string) PaymentRequest::query()->whereKey($attempt->paymentRequestId)->value('payer_information'), true);
        $phone = is_array($payer) ? $payer['phone'] ?? null : null;

        return is_scalar($phone) ? self::of(number: (string) $phone) : null;
    }
}
