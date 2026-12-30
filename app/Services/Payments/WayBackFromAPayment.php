<?php

namespace App\Services\Payments;

/** Where a customer is taken after a payment, and what the address says of it: only to the shop itself, and only in words the shop itself wrote. */
final class WayBackFromAPayment
{
    private const SEAL = 'seal';

    /** The address a page asked to be returned to, while it is one of the shop. Any other is left out, and the customer lands on the shop's own page. */
    public static function ofTheShop(mixed $address): ?string
    {
        if (!is_string($address) || !in_array(strtolower((string) parse_url($address, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) parse_url($address, PHP_URL_HOST));
        $hostsOfTheShop = [strtolower(request()->getHost()), strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))];

        return $host !== '' && in_array($host, $hostsOfTheShop, true) && preg_match('/[\\\\\s]/', $address) !== 1 ? $address : null;
    }

    /** The text the address carries. An older app and an older page read the first two parts of it as they always did. */
    public static function token(?string $method, ?string $reference): string
    {
        return base64_encode('payment_method=' . $method . '&&transaction_reference=' . $reference . '&&' . self::SEAL . '=' . self::seal(reference: (string) $reference));
    }

    /** The reference of a payment, or null for a text the shop did not write. */
    public static function referenceIn(mixed $token): ?string
    {
        $said = [];
        foreach (explode('&&', is_string($token) ? (string) base64_decode(str_replace(' ', '+', $token)) : '') as $part) {
            [$name, $value] = array_pad(explode('=', $part, 2), 2, '');
            $said[$name] = $value;
        }
        [$reference, $seal] = [$said['transaction_reference'] ?? null, $said[self::SEAL] ?? null];

        return filled($reference) && $seal !== null && hash_equals(self::seal(reference: $reference), $seal) ? $reference : null;
    }

    private static function seal(string $reference): string
    {
        return hash_hmac('sha256', 'way-back-from-a-payment|' . $reference, (string) config('app.key'));
    }
}
