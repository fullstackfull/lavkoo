<?php

namespace App\Services\Payments\Iraq\AsiaPay;

use SensitiveParameter;

/**
 * `sign` as AsiaPay's own sample code makes it: a JWT (HS256, under the private key of the merchant) whose content is the whole body without `sign`.
 *
 * How a notification is signed is not written out. It is read here as the same kind of JWT, and the body beside it may say nothing the signed content
 * contradicts. Where AsiaPay does it otherwise the notification is refused, and the payment is found by asking.
 */
final class AsiaPaySignature
{
    private const HEADER = ['typ' => 'JWT', 'alg' => 'HS256'];

    private const ORDER = 'merch_order_id';

    /** @param array<string, mixed> $body */
    public static function of(array $body, #[SensitiveParameter] string $key): string
    {
        $signed = self::encoded(self::HEADER) . '.' . self::encoded($body);

        return $signed . '.' . self::proofOf(signed: $signed, key: $key);
    }

    /** @param array<string, mixed> $notification */
    public static function holds(array $notification, #[SensitiveParameter] string $key): bool
    {
        $told = self::signedIn(signature: $notification['sign'] ?? null, key: $key);
        unset($notification['sign']);
        $order = $notification[self::ORDER] ?? null;
        if ($told === null || !is_string($order) || $order === '' || ($told[self::ORDER] ?? null) !== $order) {
            return false;
        }
        foreach (array_intersect_key($notification, $told) as $name => $value) {
            if ($value !== $told[$name]) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string, mixed>|null the signed content, null where the signature is not one of this key */
    private static function signedIn(mixed $signature, #[SensitiveParameter] string $key): ?array
    {
        $parts = is_string($signature) ? explode('.', $signature) : [];
        if ($key === '' || count($parts) !== 3 || (self::decoded($parts[0])['alg'] ?? null) !== self::HEADER['alg']) {
            return null;
        }

        return hash_equals(self::proofOf(signed: $parts[0] . '.' . $parts[1], key: $key), $parts[2]) ? self::decoded($parts[1]) : null;
    }

    private static function proofOf(string $signed, #[SensitiveParameter] string $key): string
    {
        return self::forAnAddress(hash_hmac('sha256', $signed, $key, true));
    }

    /** @param array<string, mixed> $content */
    private static function encoded(array $content): string
    {
        return self::forAnAddress(json_encode($content, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed>|null */
    private static function decoded(string $part): ?array
    {
        $content = json_decode((string) base64_decode(strtr($part, '-_', '+/'), true), true);

        return is_array($content) ? $content : null;
    }

    private static function forAnAddress(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
