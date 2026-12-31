<?php

namespace App\Services\Advertising\Houses;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Meta's conversions interface: https://developers.facebook.com/docs/marketing-api/conversions-api */
final class Meta implements AdHouse
{
    private const ADDRESS = 'https://graph.facebook.com/v23.0/';

    public function type(): string
    {
        return 'meta_pixel';
    }

    public function tell(array $sale, array $marks, int $at, string $number, string $key): Response
    {
        return Http::timeout(10)->withToken($key)->post(self::ADDRESS . rawurlencode($number) . '/events', ['data' => [[
            'event_name' => 'Purchase',
            'event_time' => $at,
            'event_id' => $sale['id'],
            'action_source' => 'website',
            'event_source_url' => url('/'),
            'user_data' => array_filter([
                'client_ip_address' => $marks['ip'] ?? null, 'client_user_agent' => $marks['agent'] ?? null, 'fbp' => $marks['_fbp'] ?? null, 'fbc' => $marks['_fbc'] ?? null,
            ]),
            'custom_data' => [
                'value' => $sale['value'], 'currency' => $sale['currency'], 'order_id' => $sale['order'], 'content_type' => 'product',
                'contents' => array_map(static fn (array $item): array => ['id' => $item['id'], 'quantity' => $item['quantity']], $sale['items']),
            ],
        ]]]);
    }

    public function hasTakenIt(Response $answer): bool
    {
        return $answer->successful() && (int) $answer->json('events_received') > 0;
    }
}
