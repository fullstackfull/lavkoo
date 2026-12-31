<?php

namespace App\Services\Advertising\Houses;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** TikTok's events interface: https://business-api.tiktok.com/portal/docs?id=1771100865818625 */
final class TikTok implements AdHouse
{
    private const ADDRESS = 'https://business-api.tiktok.com/open_api/v1.3/event/track/';

    public function type(): string
    {
        return 'tiktok_tag';
    }

    public function tell(array $sale, array $marks, int $at, string $number, string $key): Response
    {
        return Http::timeout(10)->withHeaders(['Access-Token' => $key])->post(self::ADDRESS, [
            'event_source' => 'web',
            'event_source_id' => $number,
            'data' => [[
                'event' => 'CompletePayment',
                'event_time' => $at,
                'event_id' => $sale['id'],
                'user' => array_filter(['ip' => $marks['ip'] ?? null, 'user_agent' => $marks['agent'] ?? null, 'ttp' => $marks['_ttp'] ?? null]),
                'properties' => [
                    'value' => $sale['value'], 'currency' => $sale['currency'], 'order_id' => $sale['order'], 'content_type' => 'product',
                    'contents' => array_map(static fn (array $item): array => ['content_id' => $item['id'], 'quantity' => $item['quantity']], $sale['items']),
                ],
                'page' => ['url' => url('/')],
            ]],
        ]);
    }

    public function hasTakenIt(Response $answer): bool
    {
        return $answer->successful() && $answer->json('code') === 0;
    }
}
