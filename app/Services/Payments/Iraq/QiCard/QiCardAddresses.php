<?php

namespace App\Services\Payments\Iraq\QiCard;

use App\Services\Payments\Engine\Data\AccountInUse;
use Illuminate\Support\Str;

/** Where Qi Card is asked. Test and live are two hosts, and an account of one is never sent to the other. */
final class QiCardAddresses
{
    /** Null for a live account that names no host of Qi Card: nothing is sent then. */
    public static function api(AccountInUse $account): ?string
    {
        $test = (string) config('qi_card.test_host');
        $host = $account->isTest() ? $test : self::liveHost(written: (string) $account->secret(QiCardConnector::HOST));

        return $host === null || (!$account->isTest() && $host === $test) ? null : 'https://' . $host . config('qi_card.path');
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
        $path = is_array($parts) ? rtrim($parts['path'] ?? '', '/') : null;

        return in_array($path, ['', config('qi_card.path')], true) && !isset($parts['query']) && self::isAPage(address: $address) ? strtolower($parts['host']) : null;
    }

    private static function isTheirs(string $host): bool
    {
        $domain = (string) config('qi_card.domain');

        return $host === $domain || str_ends_with($host, '.' . $domain);
    }
}
