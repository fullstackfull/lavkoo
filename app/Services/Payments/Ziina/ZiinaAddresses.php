<?php

namespace App\Services\Payments\Ziina;

/** The address of Ziina's page, and the three a browser comes back to. They carry the id of the attempt and nothing of the customer. */
final class ZiinaAddresses
{
    public const ATTEMPT = 'payment_attempt';

    public const OUTCOME = 'ziina';

    /** Is this an address of Ziina's own? A look-alike host, plain http, a port or a name in front of the host is not. */
    public static function isTheirs(string $address): bool
    {
        $parts = parse_url($address);
        $domain = (string) config('ziina.page_domain');
        $host = strtolower($parts['host'] ?? '');

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && ($host === $domain || str_ends_with($host, '.' . $domain))
            && !isset($parts['user'])
            && ($parts['port'] ?? 443) === 443
            && preg_match('/[\s\\\\\x00-\x1f]/', $address) === 0;
    }

    /** @return array{success_url: string, cancel_url: string, failure_url: string} */
    public static function back(string $returnTo, string $attemptId): array
    {
        return [
            'success_url' => self::with(address: $returnTo, attemptId: $attemptId, outcome: 'success'),
            'cancel_url' => self::with(address: $returnTo, attemptId: $attemptId, outcome: 'cancel'),
            'failure_url' => self::with(address: $returnTo, attemptId: $attemptId, outcome: 'failure'),
        ];
    }

    public static function attemptOf(?string $address): ?string
    {
        parse_str((string) parse_url((string) $address, PHP_URL_QUERY), $query);
        $attempt = $query[self::ATTEMPT] ?? null;

        return is_string($attempt) && $attempt !== '' ? $attempt : null;
    }

    private static function with(string $address, string $attemptId, string $outcome): string
    {
        [$page, $fragment] = array_pad(explode('#', $address, 2), 2, null);
        $added = http_build_query([self::ATTEMPT => $attemptId, self::OUTCOME => $outcome]);

        return $page . (str_contains($page, '?') ? '&' : '?') . $added . ($fragment === null ? '' : '#' . $fragment);
    }
}
