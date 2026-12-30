<?php

namespace App\Services\Security;

use Laravel\Passport\Passport;

/**
 * Whether this shop runs on a key that stands, or once stood, in a public repository: everybody has such a key, so it locks nothing.
 *
 * Fingerprints and not the files, because a server need not carry the files, and a page or a log may name a fingerprint and never a key.
 */
final class PublishedKeys
{
    public const OWN = 'own';
    public const PUBLISHED = 'published';
    public const MISSING = 'missing';
    public const BROKEN = 'broken';

    /** sha256 of each value `.env.example` ever held for APP_KEY. */
    private const APP_KEYS = [
        '3c31a00b8939d8414babfdd1189a5fd229c14cf0ef270ac1949ca56ae57a0fa6',
        '334359b90efed75da5f0ada1d5e6b256f4a6bd0aee7eb39c0f90182a021ffc8b',
    ];

    /** sha256 of the modulus of each pair that was ever tracked as storage/oauth-*.key. */
    private const SIGNING_KEYS = ['fe3936e73ca8de306d0e4965c6678ba5ee99bcb856d1bd869bb4a3f8cdffcb2b'];

    public static function isPublishedAppKey(#[\SensitiveParameter] string $key): bool
    {
        return in_array(hash('sha256', $key), self::APP_KEYS, true);
    }

    public static function appKey(): string
    {
        $key = (string) config('app.key');

        return match (true) {
            $key === '' => self::MISSING,
            self::isPublishedAppKey(key: $key) => self::PUBLISHED,
            default => self::OWN,
        };
    }

    /** The pair the apps' sign-in is signed with, as Passport itself would take it: from the configuration first, from the files second. */
    public static function signingKey(): string
    {
        $private = self::keyMaterial(of: 'private');
        $public = self::keyMaterial(of: 'public');

        if ($private === '' && $public === '') {
            return self::MISSING;
        }

        $sign = self::modulus(key: openssl_pkey_get_private($private));
        $check = self::modulus(key: openssl_pkey_get_public($public));

        return match (true) {
            $sign === null || $check === null || !hash_equals($sign, $check) => self::BROKEN,
            in_array(hash('sha256', $sign), self::SIGNING_KEYS, true) => self::PUBLISHED,
            default => self::OWN,
        };
    }

    /** Whether the pair comes from `.env`, where no release and no checkout can put another in its place. */
    public static function signingKeyStandsInTheConfiguration(): bool
    {
        return !empty(config('passport.private_key')) && !empty(config('passport.public_key'));
    }

    private static function keyMaterial(string $of): string
    {
        $configured = str_replace('\\n', "\n", (string) config("passport.{$of}_key"));
        $file = $configured === '' ? Passport::keyPath("oauth-{$of}.key") : null;

        return $file === null ? $configured : (is_readable($file) ? (string) file_get_contents($file) : '');
    }

    private static function modulus(mixed $key): ?string
    {
        $details = $key === false ? false : openssl_pkey_get_details($key);

        return $details === false ? null : ($details['rsa']['n'] ?? null);
    }
}
