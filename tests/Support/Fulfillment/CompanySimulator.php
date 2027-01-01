<?php

namespace Tests\Support\Fulfillment;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** What the two simulators share: who called, answers that are lost on the way, and answers written for one test. */
abstract class CompanySimulator
{
    /** @var list<array{operation: string, method: string, path: string, account: string|null, body: array<string, mixed>}> every request that arrived */
    public array $calls = [];

    /** @var array<string, int> */
    private array $lostAfter = [];

    /** @var array<string, int> */
    private array $lostBefore = [];

    /** @var array<string, list<array{0: mixed, 1: int}>> */
    private array $scripted = [];

    /** @return list<string> */
    abstract protected static function roots(): array;

    /** @param array<string, mixed> $body @return array{0: string, 1: string|null, 2: callable(): array{0: mixed, 1: int}} operation, account, work */
    abstract protected function route(string $method, string $root, string $path, array $body, string $authorization): array;

    final public static function start(): static
    {
        $simulator = new static();
        foreach (static::roots() as $root) {
            Http::fake([$root . '/*' => static fn (Request $request): PromiseInterface => $simulator->answer($request, $root)]);
        }

        return $simulator;
    }

    /** The work is done and its answer never arrives. */
    public function loseAnswerOf(string $operation, int $times = 1): void
    {
        $this->lostAfter[$operation] = $times;
    }

    /** The request is lost on the way there, and from here that looks exactly the same. */
    public function dropBefore(string $operation, int $times = 1): void
    {
        $this->lostBefore[$operation] = $times;
    }

    public function answerOnce(string $operation, mixed $body, int $status = 200): void
    {
        $this->scripted[$operation][] = [$body, $status];
    }

    public function callsTo(string $operation): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call['operation'] === $operation));
    }

    /** @return array{operation: string, method: string, path: string, account: string|null, body: array<string, mixed>}|null */
    public function lastTo(string $operation): ?array
    {
        $those = array_values(array_filter($this->calls, static fn (array $call): bool => $call['operation'] === $operation));

        return end($those) ?: null;
    }

    private function answer(Request $request, string $root): PromiseInterface
    {
        $address = parse_url(substr($request->url(), strlen($root)));
        parse_str($address['query'] ?? '', $query);
        $body = $request->method() === 'GET' ? $query : (json_decode($request->body(), true) ?: []);
        [$operation, $account, $work] = $this->route($request->method(), $root, rtrim($address['path'] ?? '', '/'), $body, $request->header('Authorization')[0] ?? '');
        $this->calls[] = ['operation' => $operation, 'method' => $request->method(), 'path' => rawurldecode($address['path'] ?? ''), 'account' => $account, 'body' => $body];

        if (($this->lostBefore[$operation] ?? 0) > 0) {
            $this->lostBefore[$operation]--;
            throw new ConnectionException('cURL error 28: Operation timed out');
        }
        [$answer, $status] = isset($this->scripted[$operation][0]) ? array_shift($this->scripted[$operation]) : $work();
        if (($this->lostAfter[$operation] ?? 0) > 0) {
            $this->lostAfter[$operation]--;
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return Http::response($answer, $status, is_string($answer) ? ['Content-Type' => 'application/pdf'] : []);
    }
}
