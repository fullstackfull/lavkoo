<?php

namespace App\Services\Payments\Iraq\AsiaPay;

use App\Services\Payments\Engine\Data\AccountInUse;

/** What AsiaPay gives a merchant, read from the account of the shop. */
final class AsiaPayAccount
{
    public const MERCHANT = 'merchant_code';

    public const APP = 'app_id';

    public const APP_KEY = 'app_key';

    public const APP_SECRET = 'app_secret';

    public const SIGNING_KEY = 'private_key';

    public const ADDRESS = 'base_url';

    /** Why no call can be made with this account, in one word; null where one can. */
    public static function gapIn(AccountInUse $account): ?string
    {
        $needed = [self::MERCHANT, self::APP, self::APP_KEY, self::APP_SECRET, self::SIGNING_KEY];

        return match (true) {
            array_filter($needed, static fn (string $name): bool => (string) $account->secret($name) === '') !== [] => 'keys_missing',
            $account->externalMerchant !== null && $account->externalMerchant !== $account->secret(self::MERCHANT) => 'another_merchant',
            self::addressOf(account: $account) === null => 'address_missing',
            default => null,
        };
    }

    /** An account for trying is called at the published address and at no other; a real one at the address of its contract, which is never the one for trying. */
    public static function addressOf(AccountInUse $account): ?string
    {
        $forTrying = (string) config('asiapay.test_address');
        if ($account->isTest()) {
            return $forTrying;
        }
        $written = rtrim((string) $account->secret(self::ADDRESS), '/');

        return self::isTheirs(address: $written) && self::hostOf(address: $written) !== self::hostOf(address: $forTrying) ? $written : null;
    }

    /** A page of AsiaPay at the very host and port this account is called at, so that nobody is sent from one environment to the other. */
    public static function isItsPage(AccountInUse $account, string $page): bool
    {
        $address = (string) self::addressOf(account: $account);

        return self::isTheirs(address: $page)
            && self::hostOf(address: $page) === self::hostOf(address: $address)
            && parse_url($page, PHP_URL_PORT) === parse_url($address, PHP_URL_PORT);
    }

    private static function isTheirs(string $address): bool
    {
        $parts = parse_url($address);

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && !isset($parts['user'])
            && str_ends_with('.' . strtolower($parts['host'] ?? ''), '.' . config('asiapay.domain'))
            && preg_match('/[\s\\\\\x00-\x1f]/', $address) === 0;
    }

    private static function hostOf(string $address): string
    {
        return strtolower((string) parse_url($address, PHP_URL_HOST));
    }
}
