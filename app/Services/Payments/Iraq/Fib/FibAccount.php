<?php

namespace App\Services\Payments\Iraq\Fib;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\CredentialField;

/** What one shop at FIB is written down as, and what is missing or contradicts itself in it. */
final class FibAccount
{
    public const CLIENT = 'client_id';

    public const SECRET = 'client_secret';

    public const ADDRESS = 'api_url';

    /** How long a payment may be given back, as the contract says. The bank is told it when the payment is made, so without it nothing can be given back. */
    public const REFUNDABLE_FOR = 'refundable_for';

    private const A_HOST_FOR_TRYING = '/(^|[.\-])(stage|dev)([.\-]|$)/';

    /** A length of time as ISO 8601 writes it: P7D, PT48H. */
    private const A_LENGTH_OF_TIME = '/^P(?=\d|T\d)(\d{1,3}D)?(T(?=\d)(\d{1,4}H)?(\d{1,5}M)?(\d{1,7}S)?)?$/D';

    /** @return list<CredentialField> */
    public static function fields(): array
    {
        return [
            new CredentialField(name: self::CLIENT, words: 'fib_client_id', isSecret: false, help: 'fib_gives_it_with_the_client_secret'),
            new CredentialField(name: self::SECRET, words: 'fib_client_secret', help: 'fib_client_secret_stays_on_the_server'),
            new CredentialField(name: self::ADDRESS, words: 'fib_address_of_the_service', isSecret: false, isRequired: false, help: 'fib_address_is_needed_for_real_payments_alone'),
            new CredentialField(name: self::REFUNDABLE_FOR, words: 'fib_refundable_for', isSecret: false, isRequired: false, help: 'fib_refundable_for_is_written_as_the_contract_says'),
        ];
    }

    public static function clientOf(AccountInUse $account): string
    {
        return trim((string) $account->secret(self::CLIENT));
    }

    public static function addressOf(AccountInUse $account): string
    {
        $written = rtrim(trim((string) $account->secret(self::ADDRESS)), '/');

        return $written === '' && $account->isTest() ? config('fib.trial_host') : $written;
    }

    public static function refundableFor(AccountInUse $account): string
    {
        return strtoupper(trim((string) $account->secret(self::REFUNDABLE_FOR)));
    }

    /** One word for what keeps this account from being asked anything, null where nothing does. */
    public static function gapIn(AccountInUse $account): ?string
    {
        $address = self::addressOf(account: $account);
        $isForTrying = preg_match(self::A_HOST_FOR_TRYING, strtolower((string) parse_url($address, PHP_URL_HOST))) === 1;
        $refundable = self::refundableFor(account: $account);

        return match (true) {
            self::clientOf(account: $account) === '', (string) $account->secret(self::SECRET) === '' => 'keys_missing',
            $account->externalMerchant !== null && $account->externalMerchant !== self::clientOf(account: $account) => 'another_merchant',
            $address === '' => 'address_missing',
            !self::standsUnder(address: $address, domains: config('fib.domains')) => 'address_is_not_theirs',
            $isForTrying !== $account->isTest() => 'address_of_another_environment',
            $refundable !== '' && preg_match(self::A_LENGTH_OF_TIME, $refundable) !== 1 => 'refundable_for_is_no_length_of_time',
            default => null,
        };
    }

    /**
     * An https address under one of these names. A look-alike host, a port or a name in front of the host is not.
     *
     * @param list<string> $domains
     */
    public static function standsUnder(string $address, array $domains): bool
    {
        $parts = parse_url($address);
        $host = '.' . strtolower($parts['host'] ?? '');

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && array_filter($domains, static fn (string $domain): bool => str_ends_with($host, '.' . $domain)) !== []
            && !isset($parts['user'])
            && ($parts['port'] ?? 443) === 443
            && preg_match('/[\s\\\\\x00-\x1f"<>]/', $address) === 0;
    }
}
