<?php

namespace Tests\Support\Payments;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A simulator, and not Tamara: a sandbox and a live server that know nothing of each other, answering as docs.tamara.co writes it (read 2027-01-01). It
 * refuses an order whose money is not that of its country.
 */
final class SimulatedTamara
{
    public const PAGE = 'https://checkout.tamara.co/checkout/';

    private const MONEY = ['SA' => 'SAR', 'AE' => 'AED', 'BH' => 'BHD', 'KW' => 'KWD', 'OM' => 'OMR'];

    /** @var array<string, string> token => the host that knows it */
    private array $merchants = [];

    /** @var array<string, array<string, mixed>> by id */
    public array $orders = [];

    /** @var list<array{host: string, key: string, method: string, path: string, body: array<string, mixed>}> */
    public array $asked = [];

    public function merchant(string $environment, string $key): void
    {
        $this->merchants[$key] = $environment === 'live' ? 'api.tamara.co' : 'api-sandbox.tamara.co';
    }

    public function answers(Request $request): ?PromiseInterface
    {
        if (preg_match('~^https://(api(?:-sandbox)?\.tamara\.co)/(.+)$~', $request->url(), $parts) !== 1) {
            return null;
        }
        [, $host, $path] = $parts;
        $key = Str::after((string) ($request->header('Authorization')[0] ?? ''), 'Bearer ');
        $body = $request->data();
        $this->asked[] = ['host' => $host, 'key' => $key, 'method' => $request->method(), 'path' => $path, 'body' => $body];

        if (($this->merchants[$key] ?? null) !== $host) {
            return Http::response(['message' => 'Invalid credentials'], 401);
        }
        if ($path === 'checkout') {
            return $this->opens(key: $key, body: $body);
        }

        $steps = explode('/', $path);
        $id = match (true) {
            str_starts_with($path, 'merchants/orders/reference-id/') => $this->idOf($steps[3], orNull: true),
            str_starts_with($path, 'merchants/orders/') => $steps[2],
            $path === 'payments/capture' => $body['order_id'],
            str_starts_with($path, 'payments/simplified-refund/') => $steps[2],
            default => $steps[1],
        };
        if (($this->orders[$id]['key'] ?? null) !== $key) {
            return Http::response(['message' => 'order not found'], 404);
        }

        return Http::response($this->does(id: $id, path: $path, body: $body));
    }

    public function agrees(string $ours): void
    {
        $this->orders[$this->idOf($ours)]['status'] = 'approved';
    }

    public function becomes(string $ours, string $status): void
    {
        $this->orders[$this->idOf($ours)]['status'] = $status;
    }

    public function idOf(string $ours, bool $orNull = false): ?string
    {
        foreach ($this->orders as $id => $order) {
            if ($order['order_reference_id'] === $ours) {
                return $id;
            }
        }

        return $orNull ? null : throw new \LogicException("The simulated Tamara was never asked for {$ours}.");
    }

    /** @return list<string> the servers that were asked with this key */
    public function hostsAskedWith(string $key): array
    {
        return array_values(array_unique(array_column(array_filter($this->asked, static fn (array $one): bool => $one['key'] === $key), 'host')));
    }

    /** @param array<string, mixed> $body */
    private function opens(string $key, array $body): PromiseInterface
    {
        if ((self::MONEY[$body['country_code']] ?? null) !== $body['total_amount']['currency']) {
            return Http::response(['message' => 'The currency is not supported in this country', 'errors' => [['error_code' => 'currency_unsupported']]], 400);
        }
        $id = (string) Str::uuid();
        $this->orders[$id] = [...$body, 'order_id' => $id, 'key' => $key, 'status' => 'new', 'captured' => 0.0, 'refunded' => 0.0, 'captures' => [], 'refunds' => []];

        return Http::response(['order_id' => $id, 'checkout_id' => 'visit-' . $id, 'checkout_url' => self::PAGE . $id, 'status' => 'new']);
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function does(string $id, string $path, array $body): array
    {
        $order = &$this->orders[$id];
        if (str_ends_with($path, '/authorise')) {
            $order['status'] = 'authorised';

            return ['order_id' => $id, 'status' => 'authorised', 'order_expiry_time' => now()->addDays(90)->toIso8601ZuluString()];
        }
        if ($path === 'payments/capture') {
            $order['captures'][] = ['capture_id' => $capture = (string) Str::uuid(), 'total_amount' => $body['total_amount']];
            $order['captured'] += $body['total_amount']['amount'];
            $order['status'] = $order['captured'] >= $order['total_amount']['amount'] ? 'fully_captured' : 'partially_captured';

            return ['capture_id' => $capture, 'order_id' => $id];
        }
        if (str_starts_with($path, 'payments/simplified-refund/')) {
            $order['refunds'][] = ['refund_id' => $refund = (string) Str::uuid(), 'total_amount' => $body['total_amount']];
            $order['refunded'] += $body['total_amount']['amount'];
            $order['status'] = $order['refunded'] >= $order['captured'] ? 'fully_refunded' : 'partially_refunded';

            return ['refund_id' => $refund, 'order_id' => $id];
        }
        $money = static fn (float $amount): array => ['amount' => $amount, 'currency' => $order['total_amount']['currency']];

        return [
            'order_id' => $id,
            'order_reference_id' => $order['order_reference_id'],
            'status' => $order['status'],
            'total_amount' => $order['total_amount'],
            'captured_amount' => $money($order['captured']),
            'canceled_amount' => $money(0),
            'transactions' => ['captures' => $order['captures'], 'refunds' => $order['refunds']],
        ];
    }
}
