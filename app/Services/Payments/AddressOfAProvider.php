<?php

namespace App\Services\Payments;

use App\Services\Security\JudgedConnection;
use App\Services\Security\OutboundUrlGuard;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Whether the address of a provider that a person typed may be sent the keys of its account.
 *
 * It is a name on the open net, asked over https. A name that leads to this server or to the network around it is not asked, and the call goes to the very
 * addresses that were judged, never on to where an answer points.
 */
final class AddressOfAProvider
{
    private readonly OutboundUrlGuard $guard;

    /** @param (Closure(string): list<string>)|null $resolver how a name is resolved; null asks the server's own resolver */
    public function __construct(?Closure $resolver = null)
    {
        $this->guard = new OutboundUrlGuard(resolver: $resolver ?? self::resolve(...));
    }

    /** @return array<string, mixed>|null the options to send with, or null where nothing may be sent */
    public function connection(string $gateway, string $address): ?array
    {
        if ($this->isTheStandInOfATestWorld(address: $address)) {
            return [];
        }
        $verdict = self::isANameOverHttps(address: $address) ? $this->guard->check(url: $address) : ['allowed' => false, 'reason' => 'not_a_name_over_https'];
        if (!$verdict['allowed']) {
            Log::critical('gateway.address_is_not_sent_to', ['gateway' => $gateway, 'reason' => $verdict['reason']]);

            return null;
        }

        return JudgedConnection::options(url: $address, verdict: $verdict);
    }

    public static function isANameOverHttps(string $address): bool
    {
        $host = rtrim(self::hostOf(address: $address), '.');
        $last = substr((string) strrchr('.' . $host, '.'), 1);

        return stripos($address, 'https://') === 0 && str_contains($host, '.') && preg_match('/^[a-z0-9.-]+$/', $host) === 1 && preg_match('/^(\d+|0x[0-9a-f]*)$/', $last) !== 1;
    }

    /** Whether the address stands, by its whole name and at the usual port, among the hosts a provider has in the code. */
    public static function isOneOf(string $address, array $hosts): bool
    {
        $parts = parse_url($address) ?: [];

        return self::isANameOverHttps(address: $address)
            && !isset($parts['user']) && !isset($parts['pass'])
            && ($parts['port'] ?? 443) === 443
            && in_array(self::hostOf(address: $address), array_map(strtolower(...), $hosts), true);
    }

    private static function hostOf(string $address): string
    {
        return strtolower((string) parse_url($address, PHP_URL_HOST));
    }

    /** The stand-in answers on the machine of a server that its operator declared a test world, at the one address its environment names. */
    private function isTheStandInOfATestWorld(string $address): bool
    {
        $standIn = rtrim((string) config('test_world.payments.address'), '/');

        return (string) config('test_world.database') !== '' && $standIn !== '' && str_starts_with("$address/", "$standIn/");
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $addresses = array_filter(array_map(static fn (array $record): ?string => $record['ip'] ?? $record['ipv6'] ?? null, $records));

        return array_values($addresses) ?: (gethostbynamel($host) ?: []);
    }
}
