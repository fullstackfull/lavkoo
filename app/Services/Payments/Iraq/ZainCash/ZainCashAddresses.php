<?php

namespace App\Services\Payments\Iraq\ZainCash;

use App\Services\Payments\Engine\Data\AccountInUse;
use Illuminate\Support\Str;

/** Where ZainCash is asked. Test and live are two hosts, and an account of one is never sent to the other. */
final class ZainCashAddresses
{
    /** Null for a live account that names no host of ZainCash: nothing is sent then. */
    public static function api(AccountInUse $account): ?string
    {
        $test = (string) config('zaincash.test_host');
        $host = $account->isTest() ? $test : self::liveHost(written: (string) $account->secret(ZainCashConnector::HOST));

        return $host === null || (!$account->isTest() && $host === $test) ? null : 'https://' . $host;
    }

    public static function isAPage(string $address): bool
    {
        $parts = parse_url($address);

        return is_array($parts) && ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) && !isset($parts['port']) && self::isTheirs(host: strtolower($parts['host'] ?? ''));
    }

    private static function liveHost(string $written): ?string
    {
        $address = Str::contains($written, '://') ? trim($written) : 'https://' . trim($written);
        $parts = parse_url($address);

        return is_array($parts) && rtrim($parts['path'] ?? '', '/') === '' && !isset($parts['query']) && self::isAPage(address: $address) ? strtolower($parts['host']) : null;
    }

    private static function isTheirs(string $host): bool
    {
        $domain = (string) config('zaincash.domain');

        return $host === $domain || str_ends_with($host, '.' . $domain);
    }
}
