<?php

namespace App\Services\Payments\Iraq\QiCard;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * RSA with SHA-256 over five fields of a payment, by the public key Qi Card hands to the merchant.
 *
 * Its pages write the signed amount with three places and everything else with two, and never say which is right for dinars. So the one amount of the
 * notification is tried in each of those spellings: the sum stays the same, and nobody without Qi Card's private key can sign any of them.
 */
final class QiCardSignature
{
    private const SPELLINGS = [3, 2, 1, 0];

    private const MISSING = '-';

    /** @param array<string, mixed> $payment */
    public static function isOf(array $payment, string $signature, string $publicKey): bool
    {
        $signed = base64_decode($signature, true);
        $key = openssl_pkey_get_public(self::pem(key: $publicKey));

        if ($signed === false || $signed === '' || $key === false) {
            return false;
        }

        foreach (self::spellingsOf(amount: $payment['amount'] ?? null) as $amount) {
            if (openssl_verify(self::text(payment: $payment, amount: $amount), $signed, $key, OPENSSL_ALGO_SHA256) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $payment */
    public static function text(array $payment, string $amount): string
    {
        return implode('|', [self::field($payment, 'paymentId'), $amount, self::field($payment, 'currency'), self::field($payment, 'creationDate'), self::field($payment, 'status')]);
    }

    /** @return list<string> */
    private static function spellingsOf(mixed $amount): array
    {
        if ($amount === null) {
            return [self::MISSING];
        }

        try {
            $decimal = BigDecimal::of(is_scalar($amount) && !is_bool($amount) ? (string) $amount : '')->strippedOfTrailingZeros();
        } catch (MathException) {
            return [];
        }

        return array_map(
            static fn (int $places): string => (string) $decimal->toScale($places),
            array_values(array_filter(self::SPELLINGS, static fn (int $places): bool => $places >= $decimal->getScale())),
        );
    }

    /** @param array<string, mixed> $payment */
    private static function field(array $payment, string $name): string
    {
        $value = $payment[$name] ?? null;

        return is_string($value) && $value !== '' ? $value : self::MISSING;
    }

    /** The key may be written with its two lines of header or without them. */
    private static function pem(string $key): string
    {
        $key = trim($key);

        return str_contains($key, 'BEGIN')
            ? $key
            : "-----BEGIN PUBLIC KEY-----\n" . chunk_split((string) preg_replace('/\s+/', '', $key), 64, "\n") . '-----END PUBLIC KEY-----';
    }
}
