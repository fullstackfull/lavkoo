<?php

namespace App\Services\PlatformAdmin;

use App\Models\PlatformAdminToken;
use App\Services\Storefront\StorefrontCurrency;
use Carbon\CarbonInterface;

/** The arrays the API answers with for an admin and a session. Timestamps are UTC, in ISO 8601 with a trailing Z. */
final class PlatformAdminPresenter
{
    /** @return array{admin_id: int, name: string, level: int, scope: string, markets: list<string>, token_expires_at: ?string} */
    public static function me(PlatformAdminPrincipal $principal): array
    {
        return [
            'admin_id' => $principal->adminId(),
            'name' => (string) $principal->admin->name,
            'level' => $principal->level(),
            'scope' => $principal->scope(),
            'markets' => $principal->markets,
            'token_expires_at' => self::timestamp(moment: $principal->token->expires_at),
        ];
    }

    /**
     * What `GET /me` answers: the admin as the sign-in shows them, what their grant includes and when it ends, how this session stands with the second
     * factor, and the contract level the server speaks beside the oldest one it answers. `enrolled` is whether the admin has a factor they may sign
     * in with, `verified` whether this session passed it, and `method` how.
     *
     * `contract` is here so that a shell which is still new enough can see where the floor stands and warn before it is refused, rather than
     * learning it from a 426 one morning. A shell already below the floor never reaches this route: the refusal carries both numbers itself.
     *
     * @param array{version: int, min_supported: ?int} $contract
     *
     * @return array<string, mixed>
     */
    public static function profile(PlatformAdminPrincipal $principal, bool $enrolled, array $contract): array
    {
        $method = $principal->token->mfaMethod();

        return self::me(principal: $principal) + [
            'capabilities' => $principal->capabilities(),
            'grant_expires_at' => self::timestamp(moment: $principal->grant->expires_at),
            'mfa' => ['enrolled' => $enrolled, 'verified' => $method !== null, 'method' => $method?->value],
            'contract' => $contract,
        ];
    }

    /** @return array{id: int, device_name: string, created_at: ?string, last_used_at: ?string, expires_at: ?string, current: bool, mfa_method: ?string} */
    public static function session(PlatformAdminToken $token, int $currentTokenId): array
    {
        return [
            'id' => (int) $token->getKey(),
            'device_name' => $token->device_name,
            'created_at' => self::timestamp(moment: $token->created_at),
            'last_used_at' => self::timestamp(moment: $token->last_used_at),
            'expires_at' => self::timestamp(moment: $token->expires_at),
            'current' => (int) $token->getKey() === $currentTokenId,
            'mfa_method' => $token->mfaMethod()?->value,
        ];
    }

    public static function timestamp(?CarbonInterface $moment): ?string
    {
        return $moment?->copy()->utc()->toIso8601ZuluString();
    }

    /**
     * A sum of money as text, exactly as the database added it up, with the trailing zeros of the column's twenty decimal places taken off and
     * the decimals of its own currency always kept, so 12.5 dinars is 12.500 and 12.5 riyals 12.50. Text and not a number: a JSON number of an
     * amount is read back as a float, and the fractions of six currencies are not a thing to lose a digit of. Nothing is rounded here -- a digit
     * that is not a zero stays, however far out it is, because a figure that is not what the engine summed is a figure nobody can check.
     */
    public static function amount(mixed $sum, string $currencyCode): ?string
    {
        if (!is_numeric($sum)) {
            return null;
        }

        $decimals = app(StorefrontCurrency::class)->decimalsWrittenIn($currencyCode);
        $text = is_string($sum) ? trim($sum) : (string) $sum;

        if (stripos($text, 'e') !== false) {
            $text = number_format((float) $text, $decimals, '.', '');
        }

        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        $written = str_pad(rtrim($fraction, '0'), $decimals, '0');

        return $written === '' ? $whole : $whole . '.' . $written;
    }
}
