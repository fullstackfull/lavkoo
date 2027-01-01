<?php

namespace Tests\Support\Payments;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * A simulator, and not Tabby: two platforms that know nothing of each other, each with its own merchants, answering as docs.tabby.ai writes it (read
 * 2027-01-01). A key of one platform is a stranger on the other.
 */
final class SimulatedTabby
{
    public const PAGE = 'https://checkout.tabby.%s/session/%s';

    /** @var array<string, string> key => the ending of the platform its merchant is on */
    private array $merchants = [];

    /** @var array<string, array<string, mixed>> by id */
    public array $payments = [];

    /** @var list<array{host: string, key: string, method: string, path: string, body: array<string, mixed>}> */
    public array $asked = [];

    /** The next answer to a request that does something is lost on the way: it was done, and nobody was told. */
    public bool $losesTheNextAnswer = false;

    public function merchant(string $region, string $key): void
    {
        $this->merchants[$key] = $region === 'SA' ? 'sa' : 'ai';
    }

    public function answers(Request $request): ?PromiseInterface
    {
        if (preg_match('~^https://api\.tabby\.(sa|ai)/api/v2/(.+)$~', Str::before($request->url(), '?'), $parts) !== 1) {
            return null;
        }
        [, $platform, $path] = $parts;
        $key = Str::after((string) ($request->header('Authorization')[0] ?? ''), 'Bearer ');
        $this->asked[] = ['host' => "api.tabby.{$platform}", 'key' => $key, 'method' => $request->method(), 'path' => $path, 'body' => $request->data()];

        if (($this->merchants[$key] ?? null) !== $platform) {
            return Http::response(['status' => 'error', 'errorType' => 'not_authorized', 'error' => 'not authorized'], 401);
        }

        $steps = explode('/', $path);
        $answer = match (true) {
            $path === 'checkout' => $this->opens(key: $key, platform: $platform, body: $request->data()),
            $path === 'payments' => ['payments' => array_values(array_filter($this->payments, static fn (array $one): bool => $one['key'] === $key && $one['status'] !== 'CREATED'))],
            ($this->payments[$steps[1]]['key'] ?? null) !== $key => null,
            default => $this->does(id: $steps[1], what: $steps[2] ?? 'read', body: $request->data()),
        };
        if ($answer === null) {
            return Http::response(['status' => 'error', 'errorType' => 'not_found', 'error' => 'not found'], 404);
        }
        if ($this->losesTheNextAnswer && $request->method() === 'POST') {
            $this->losesTheNextAnswer = false;

            return Http::response('', 504);
        }

        return Http::response($answer);
    }

    public function agrees(string $ours): void
    {
        $this->payments[$this->idOf($ours)]['status'] = 'AUTHORIZED';
    }

    public function becomes(string $ours, string $status): void
    {
        $this->payments[$this->idOf($ours)]['status'] = $status;
    }

    public function idOf(string $ours): string
    {
        foreach ($this->payments as $id => $payment) {
            if ($payment['order']['reference_id'] === $ours) {
                return $id;
            }
        }

        throw new \LogicException("The simulated Tabby was never asked for {$ours}.");
    }

    /** @return list<string> the servers that were asked with this key */
    public function hostsAskedWith(string $key): array
    {
        return array_values(array_unique(array_column(array_filter($this->asked, static fn (array $one): bool => $one['key'] === $key), 'host')));
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function opens(string $key, string $platform, array $body): array
    {
        $id = (string) Str::uuid();
        $this->payments[$id] = [...$body['payment'], 'id' => $id, 'key' => $key, 'merchant_code' => $body['merchant_code'], 'status' => 'CREATED', 'captures' => [], 'refunds' => []];

        return [
            'id' => 'visit-' . $id,
            'status' => 'created',
            'payment' => $this->payments[$id],
            'configuration' => ['available_products' => ['installments' => [['web_url' => sprintf(self::PAGE, $platform, $id)]]]],
        ];
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function does(string $id, string $what, array $body): array
    {
        $payment = &$this->payments[$id];
        if (in_array($what, ['captures', 'refunds'], true)) {
            $payment[$what][$body['reference_id']] ??= ['id' => (string) Str::uuid(), 'amount' => $body['amount'], 'reference_id' => $body['reference_id']];
            if ($what === 'captures' && array_sum(array_column($payment['captures'], 'amount')) >= (float) $payment['amount']) {
                $payment['status'] = 'CLOSED';
            }
        }
        if ($what === 'close') {
            $payment['status'] = 'CLOSED';
        }

        return [...$payment, 'captures' => array_values($payment['captures']), 'refunds' => array_values($payment['refunds'])];
    }
}
