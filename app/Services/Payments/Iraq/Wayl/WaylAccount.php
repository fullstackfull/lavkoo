<?php

namespace App\Services\Payments\Iraq\Wayl;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\GatewayAccountSecrets;

/** What a shop needs to collect through Wayl: the key Wayl gives, and a secret the shop chooses itself. */
final class WaylAccount
{
    public const KEY = 'api_key';

    public const SIGNS_WITH = GatewayAccountSecrets::WEBHOOK_SECRET;

    private const SECRET_LENGTH = [10, 255];

    /** Why no payment can be taken with this account, in one word; null where one can. */
    public static function gapIn(AccountInUse $account): ?string
    {
        $length = mb_strlen((string) $account->secret(self::SIGNS_WITH));

        return match (true) {
            (string) $account->secret(self::KEY) === '' => 'keys_missing',
            $length < self::SECRET_LENGTH[0] || $length > self::SECRET_LENGTH[1] => 'notification_secret_missing',
            default => null,
        };
    }
}
