<?php

namespace App\Services\Identity;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * The password of an account that is opened once its payment has gone through. What waits for that, in a payment or in a session, is its hash.
 */
final class PasswordOfAPendingAccount
{
    private const KEPT_AS = 'password_hash';

    /**
     * What is kept beside the name and the number of the account to come. Where nothing was typed the account opens under a password nobody
     * knows, and its owner chooses one through "forgot password".
     *
     * @return array<string, string>
     */
    public static function kept(#[SensitiveParameter] mixed $typed): array
    {
        return [self::KEPT_AS => Hash::make(is_scalar($typed) && (string) $typed !== '' ? (string) $typed : Str::random(40))];
    }

    /** @param array<string, mixed> $newCustomer what was kept; a payment that was under way when hashes came in still holds the password itself */
    public static function hashIn(#[SensitiveParameter] array $newCustomer): string
    {
        return $newCustomer[self::KEPT_AS] ?? self::kept($newCustomer['password'] ?? null)[self::KEPT_AS];
    }

    /**
     * What a payment keeps without the password somebody typed: its hash where the account may still be opened, and nothing where it cannot.
     *
     * @param array<string, mixed> $newCustomer
     * @return array<string, mixed>
     */
    public static function withoutTheTyped(#[SensitiveParameter] array $newCustomer, bool $mayStillBeOpened): array
    {
        $kept = $mayStillBeOpened && !isset($newCustomer[self::KEPT_AS]) ? self::kept($newCustomer['password'] ?? null) : [];

        return array_diff_key($newCustomer, ['password' => true]) + $kept;
    }
}
