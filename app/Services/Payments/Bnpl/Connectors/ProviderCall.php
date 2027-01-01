<?php

namespace App\Services\Payments\Bnpl\Connectors;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/** One request to a provider of instalments. It follows no redirection, tries nothing twice and keeps nothing of what it sent. */
final class ProviderCall
{
    private const SECONDS = 20;

    private const SECONDS_TO_CONNECT = 8;

    /**
     * @param array<string, string> $headers
     * @param callable(PendingRequest): Response $call
     */
    public static function to(string $host, #[SensitiveParameter] array $headers, callable $call): ProviderReply
    {
        try {
            $response = $call(Http::baseUrl($host)
                ->withHeaders($headers)
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(self::SECONDS_TO_CONNECT)
                ->timeout(self::SECONDS));
        } catch (ConnectionException) {
            return new ProviderReply(status: null);
        }
        $body = $response->json();

        return new ProviderReply(status: $response->status(), body: is_array($body) ? $body : []);
    }
}
