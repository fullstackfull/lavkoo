<?php

namespace App\Services\Security;

use Closure;

/**
 * Validates a user-supplied URL before the server fetches it (SSRF defence).
 *
 * Any endpoint that fetches a URL on behalf of a caller is an SSRF primitive: the request comes
 * from inside the network, so it reaches cloud metadata services, internal admin panels and
 * databases that are firewalled off from the internet. The classic target is
 * http://169.254.169.254/ — the cloud instance-metadata endpoint that hands out IAM credentials.
 *
 * The answer carries every address that was judged (`ips`): the caller dials those and never asks for the name a second time
 * ({@see JudgedConnection}). Pure and DB-free so every rule is unit-testable.
 */
class OutboundUrlGuard
{
    /** Only these schemes may ever be fetched. */
    private const ALLOWED_SCHEMES = ['http', 'https'];

    /** Destinations that are nobody's public host over IPv4 (the documentation ranges are routed nowhere and are left out), and the metadata address one cloud answers on a public number. */
    private const BLOCKED_V4 = [
        '0.0.0.0/8',        // "this" network
        '10.0.0.0/8',       // private
        '100.64.0.0/10',    // carrier NAT
        '127.0.0.0/8',      // loopback
        '168.63.129.16/32', // a cloud's own platform address
        '169.254.0.0/16',   // link-local, cloud metadata
        '172.16.0.0/12',    // private
        '192.0.0.0/24',     // protocol assignments
        '192.88.99.0/24',   // 6to4 relay
        '192.168.0.0/16',   // private
        '198.18.0.0/15',    // benchmarking
        '224.0.0.0/4',      // multicast
        '240.0.0.0/4',      // reserved and broadcast
    ];

    /** Only the global unicast space is dialled over IPv6, so loopback, unique-local, link-local, site-local and multicast need no line of their own. */
    private const GLOBAL_V6 = '2000::/3';

    /** What lies inside the global unicast space and is no public host. */
    private const BLOCKED_V6 = [
        '2001::/23',        // protocol assignments, Teredo among them
        '2001:db8::/32',    // documentation
        '2002::/16',        // 6to4: carries an IPv4 address inside
        '3fff::/20',        // documentation
    ];

    /** IPv6 forms of an IPv4 address (mapped, and the translation prefix of an IPv6-only network): judged on the address they carry. */
    private const CARRIES_V4 = ['::ffff:0:0/96', '64:ff9b::/96'];

    /** @param (Closure(string): list<string>)|null $resolver how a name is resolved; null asks the server's own resolver */
    public function __construct(private readonly ?Closure $resolver = null)
    {
    }

    /**
     * @return array{allowed:bool, reason:?string, host:?string, ip:?string, ips:list<string>}
     */
    public function check(?string $url): array
    {
        $url = trim((string) $url);
        if ($url === '') {
            return $this->deny('empty_url');
        }

        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return $this->deny('malformed_url');
        }

        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            // blocks file://, gopher://, dict://, ftp:// and similar SSRF escalation schemes
            return $this->deny('scheme_not_allowed');
        }

        // Credentials in the URL are a redirect/parser-confusion trick; refuse them outright.
        if (isset($parts['user']) || isset($parts['pass'])) {
            return $this->deny('credentials_in_url');
        }

        $host = trim((string) $parts['host'], '[]');
        if (!filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/^[a-z0-9._-]+$/i', $host)) {
            return $this->deny('malformed_url');
        }

        // A bare IP is checked directly; a hostname is resolved so DNS cannot point at private space.
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->resolver ? ($this->resolver)($host) : $this->resolve($host));
        if ($ips === []) {
            return $this->deny('host_did_not_resolve', $host);
        }

        // EVERY resolved address must be public — a hostname with one public and one private A
        // record must not slip through.
        foreach ($ips as $ip) {
            if (!$this->isPublicIp($ip)) {
                return $this->deny('destination_is_private_or_reserved', $host, $ip);
            }
        }

        return ['allowed' => true, 'reason' => null, 'host' => $host, 'ip' => $ips[0], 'ips' => array_values($ips)];
    }

    /** Judged on the binary address, so every spelling of one address gets one answer. */
    public function isPublicIp(string $ip): bool
    {
        $address = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        if ($address === false) {
            return false;
        }

        if (strlen($address) === 4) {
            return !$this->isWithin(address: $address, ranges: self::BLOCKED_V4);
        }

        if ($this->isWithin(address: $address, ranges: self::CARRIES_V4)) {
            return $this->isPublicIp((string) inet_ntop(substr($address, 12)));
        }

        return $this->isWithin(address: $address, ranges: [self::GLOBAL_V6]) && !$this->isWithin(address: $address, ranges: self::BLOCKED_V6);
    }

    /** @param list<string> $ranges CIDR ranges of the address's own family */
    private function isWithin(string $address, array $ranges): bool
    {
        foreach ($ranges as $range) {
            [$network, $bits] = explode('/', $range);
            $mask = str_pad(str_repeat("\xff", intdiv((int) $bits, 8)) . chr(0xff << (8 - (int) $bits % 8) & 0xff), strlen($address), "\0");

            if (($address & substr($mask, 0, strlen($address))) === inet_pton($network)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!is_array($records)) {
            return [];
        }

        $ips = [];
        foreach ($records as $record) {
            if (!empty($record['ip'])) {
                $ips[] = $record['ip'];
            } elseif (!empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }
        return $ips;
    }

    private function deny(string $reason, ?string $host = null, ?string $ip = null): array
    {
        return ['allowed' => false, 'reason' => $reason, 'host' => $host, 'ip' => $ip, 'ips' => []];
    }
}
