<?php

namespace App\Services\Payments\Iraq\FastPay;

use Illuminate\Support\Str;

/** The attempt as FastPay numbers an order: 8 to 32 letters and digits, which is our number without its lines. */
final class FastPayOrder
{
    /** Looked for by the check alone. No payment has such a number. */
    public const NOBODYS = 'connectioncheck';

    public static function of(string $attemptId): string
    {
        return str_replace('-', '', strtolower($attemptId));
    }

    /** Null where it is no number of ours: the store may be used by another system too. */
    public static function attemptIn(string $order): ?string
    {
        $attempt = preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/D', '$1-$2-$3-$4-$5', strtolower($order));

        return Str::isUuid($attempt) ? $attempt : null;
    }
}
