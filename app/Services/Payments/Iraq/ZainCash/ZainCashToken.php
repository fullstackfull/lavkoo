<?php

namespace App\Services\Payments\Iraq\ZainCash;

/**
 * The signed word of ZainCash: three parts, the last of them an HMAC with SHA-256 of the first two by the account's API key. No other way of signing is
 * taken, whatever the word itself says. When it ends is not looked at, because it is only a reason to ask and never money.
 */
final class ZainCashToken
{
    public static function isSignedBy(string $token, string $key): bool
    {
        $parts = explode('.', $token);
        $header = self::decoded(part: $parts[0]);

        return $key !== '' && count($parts) === 3 && ($header['alg'] ?? null) === 'HS256'
            && hash_equals(hash_hmac('sha256', $parts[0] . '.' . $parts[1], $key, binary: true), self::bytes(part: $parts[2]));
    }

    /** @return array<string, mixed> what it says, believed only after {@see isSignedBy()} */
    public static function claims(string $token): array
    {
        return self::decoded(part: explode('.', $token)[1] ?? '');
    }

    /** @return array<string, mixed> */
    private static function decoded(string $part): array
    {
        $said = json_decode(self::bytes(part: $part), true);

        return is_array($said) ? $said : [];
    }

    private static function bytes(string $part): string
    {
        return (string) base64_decode(strtr($part, '-_', '+/'), true);
    }
}
