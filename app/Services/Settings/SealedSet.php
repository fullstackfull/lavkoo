<?php

namespace App\Services\Settings;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

/**
 * A set of keys a table keeps as ONE ciphertext: the accounts of the carriers and of the senders of messages.
 *
 * A save that changes no key leaves the ciphertext letter for letter. A set that does not open with the APP_KEY of today is not lost by typing one new key
 * beside it: the new set carries the old ciphertext along, and the keys nobody typed anew are there again as soon as it opens.
 */
final class SealedSet
{
    private const NOT_OPENED = 'kept_until_it_opens';

    private const DEPTH = 16;

    /** @return array<string, mixed>|null null when it does not open */
    public static function open(?string $stored): ?array
    {
        $set = self::read(stored: $stored);
        if (!isset($set[self::NOT_OPENED])) {
            return $set;
        }

        return array_diff_key($set, [self::NOT_OPENED => true]) + (self::open(stored: $set[self::NOT_OPENED]) ?? []);
    }

    /**
     * What the column holds after a save.
     *
     * @param array<string, mixed> $keys every key the save knows, typed or kept
     */
    public static function saved(?string $stored, array $keys): ?string
    {
        $was = self::open(stored: $stored);
        if ($was === $keys || ($was === null && $keys === [])) {
            return $stored;
        }

        $older = $was === null ? $stored : (self::read(stored: $stored)[self::NOT_OPENED] ?? null);
        $older = $older !== null && self::open(stored: $older) === null ? [self::NOT_OPENED => $older] : [];

        return $keys + $older === [] ? null : Crypt::encryptString(json_encode($keys + $older, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed>|null */
    private static function read(?string $stored): ?array
    {
        if ($stored === null || $stored === '') {
            return [];
        }

        try {
            $set = json_decode(Crypt::decryptString($stored), true, self::DEPTH, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        return is_array($set) ? $set : [];
    }
}
