<?php

namespace App\Services\Payments\Iraq\FastPay;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\CredentialField;

/** What one store at FastPay is written down as, and what is missing or contradicts itself in it. */
final class FastPayAccount
{
    public const STORE = 'store_id';

    public const PASSWORD = 'store_password';

    /** Stands apart from the password in FastPay's panel, and nothing but giving money back is asked with it. */
    public const REFUND_SECRET = 'refund_secret_key';

    public const ADDRESS = 'api_url';

    /** @return list<CredentialField> */
    public static function fields(): array
    {
        return [
            new CredentialField(name: self::STORE, words: 'fastpay_store_id', isSecret: false, help: 'fastpay_gives_it_with_the_store_password'),
            new CredentialField(name: self::PASSWORD, words: 'fastpay_store_password', help: 'fastpay_store_password_stays_on_the_server'),
            new CredentialField(name: self::ADDRESS, words: 'fastpay_address_of_the_service', isSecret: false, help: 'fastpay_names_one_address_for_trying_and_one_for_real'),
            new CredentialField(name: self::REFUND_SECRET, words: 'fastpay_refund_secret_key', isRequired: false, help: 'fastpay_refund_secret_key_stands_in_store_details_without_it_nothing_is_given_back'),
        ];
    }

    public static function storeOf(AccountInUse $account): string
    {
        return trim((string) $account->secret(self::STORE));
    }

    public static function addressOf(AccountInUse $account): string
    {
        return rtrim(trim((string) $account->secret(self::ADDRESS)), '/');
    }

    /** One word for what keeps this account from being asked anything, null where nothing does. */
    public static function gapIn(AccountInUse $account): ?string
    {
        $address = self::addressOf(account: $account);
        $isForTrying = str_starts_with(strtolower((string) parse_url($address, PHP_URL_HOST)), config('fastpay.trial_hosts_begin_with'));

        return match (true) {
            self::storeOf(account: $account) === '', (string) $account->secret(self::PASSWORD) === '' => 'keys_missing',
            $account->externalMerchant !== null && $account->externalMerchant !== self::storeOf(account: $account) => 'another_merchant',
            !self::isTheirs(address: $address) => 'address_is_not_theirs',
            $isForTrying !== $account->isTest() => 'address_of_another_environment',
            default => null,
        };
    }

    /** An address of FastPay's own. A look-alike host, plain http, a port or a name in front of the host is not, and is sent neither a key nor a customer. */
    public static function isTheirs(string $address): bool
    {
        $parts = parse_url($address);

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && str_ends_with(strtolower($parts['host'] ?? ''), '.' . config('fastpay.domain'))
            && !isset($parts['user'])
            && ($parts['port'] ?? 443) === 443
            && preg_match('/[\s\\\\\x00-\x1f]/', $address) === 0;
    }
}
