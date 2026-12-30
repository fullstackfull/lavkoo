<?php

namespace App\Services\Security;

use RuntimeException;

/**
 * The request options that make a fetch go where {@see OutboundUrlGuard} looked: to the addresses it judged, without a second question to the name
 * server, without following a redirect, and without reading past a size.
 */
final class JudgedConnection
{
    /**
     * @param array{ips?: list<string>} $verdict what the guard answered for this very url
     * @return array<string, mixed>
     */
    public static function options(string $url, array $verdict, ?int $maxBytes = null): array
    {
        $options = ['allow_redirects' => false];
        $parts = parse_url($url) ?: [];
        $host = trim((string) ($parts['host'] ?? ''), '[]');

        if (($verdict['ips'] ?? []) !== [] && !filter_var($host, FILTER_VALIDATE_IP)) {
            $port = $parts['port'] ?? (strtolower((string) ($parts['scheme'] ?? '')) === 'https' ? 443 : 80);
            $addresses = implode(',', array_map(static fn (string $ip): string => str_contains($ip, ':') ? "[$ip]" : $ip, $verdict['ips']));
            $names = array_unique([$host, rtrim($host, '.')]);
            $options['curl'] = [CURLOPT_RESOLVE => array_values(array_map(static fn (string $name): string => "$name:$port:$addresses", $names))];
        }

        if ($maxBytes !== null) {
            $options['decode_content'] = false;
            $options['progress'] = static function ($announced, $received) use ($maxBytes): void {
                if ($announced > $maxBytes || $received > $maxBytes) {
                    throw new RuntimeException('The answer is larger than the limit.');
                }
            };
        }

        return $options;
    }
}
