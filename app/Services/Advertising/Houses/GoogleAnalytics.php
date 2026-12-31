<?php

namespace App\Services\Advertising\Houses;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Google Analytics, by its measurement protocol: https://developers.google.com/analytics/devguides/collection/protocol/ga4
 *
 * It does not match an event of a server with one of a browser, so with a key here the browser leaves the sale out.
 */
final class GoogleAnalytics implements AdHouse
{
    private const ADDRESS = 'https://www.google-analytics.com/mp/collect';

    public function type(): string
    {
        return 'google_analytics';
    }

    public function tell(array $sale, array $marks, int $at, string $number, string $key): Response
    {
        return Http::timeout(10)->withQueryParameters(['measurement_id' => $number, 'api_secret' => $key])->post(self::ADDRESS, [
            // "GA1.1.123456789.1700000000" names the visitor by its last two parts.
            'client_id' => preg_match('/(\d+\.\d+)$/', (string) ($marks['_ga'] ?? ''), $found) === 1 ? $found[1] : $sale['id'],
            'timestamp_micros' => $at * 1_000_000,
            'events' => [['name' => 'purchase', 'params' => [
                'transaction_id' => $sale['order'], 'value' => $sale['value'], 'currency' => $sale['currency'],
                'items' => array_map(static fn (array $item): array => ['item_id' => $item['id'], 'quantity' => $item['quantity']], $sale['items']),
            ]]],
        ]);
    }

    /** It answers the same to everything, a wrong key included: only that it was reached can be told. */
    public function hasTakenIt(Response $answer): bool
    {
        return $answer->successful();
    }
}
