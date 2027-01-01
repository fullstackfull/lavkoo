<?php

namespace Tests\Support\Fulfillment;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Any company with an interface, standing in for the real one: each part gives it the addresses and answers its company's documents describe, and nothing
 * leaves the machine.
 *
 * It keeps accounts by address and key. A request with the key of one account never sees what lies in another, a test address never answers for a live one,
 * and every request is written down with the account it came in for, so a test can say "nobody was asked" and "it was booked once".
 *
 * An answer may be lost after the work was done ({@see loseAnswerOf}) or the request before it arrived ({@see dropBefore}): from outside both look the same.
 */
final class CarrierSimulator
{
    /** @var array<string, array<string, mixed>> by "address|key" */
    private array $accounts = [];

    /** @var array<string, array{method: string, pattern: string, answer: Closure, open: bool}> */
    private array $endpoints = [];

    /** @var list<array{endpoint: string|null, method: string, url: string, account: string|null, body: array<string, mixed>}> every request that arrived or was lost on its way back */
    public array $calls = [];

    /** @var array<string, int> */
    private array $lostAfter = [];

    /** @var array<string, int> */
    private array $lostBefore = [];

    /** @var array<string, list<array{0: array<string, mixed>, 1: int}>> */
    private array $scripted = [];

    /** @param Closure(Request): ?string $keyOf reads from a request the key its account is known by */
    private function __construct(private readonly Closure $keyOf)
    {
    }

    /**
     * @param list<string> $addresses each without a slash at its end, as the documents give them
     * @param Closure(Request): ?string $keyOf
     */
    public static function start(array $addresses, Closure $keyOf): self
    {
        $simulator = new self($keyOf);
        $answers = [];
        foreach ($addresses as $address) {
            $answers[$address . '/*'] = static fn (Request $request): PromiseInterface => $simulator->answer($request, $address);
        }
        Http::fake($answers);

        return $simulator;
    }

    /** @param array<string, mixed> $facts what lies in the account */
    public function account(string $address, string $key, array $facts = []): void
    {
        $this->accounts[$address . '|' . $key] = $facts;
    }

    /** @return array<string, mixed> */
    public function facts(string $address, string $key): array
    {
        return $this->accounts[$address . '|' . $key];
    }

    /**
     * What one endpoint answers.
     *
     * @param string $name how the tests call it
     * @param string $path as the documents write it, with `{}` for a part that changes: `/deliveries/{}`
     * @param Closure $answer gets the account by reference, the request and the parts that change; gives the body, or the body and its status
     * @param bool $open answers without an account, as a login does; the closure then gets every account of the address by reference
     */
    public function on(string $name, string $method, string $path, Closure $answer, bool $open = false): self
    {
        $pattern = '#^' . implode('([^/]+)', array_map(static fn (string $part): string => preg_quote($part, '#'), explode('{}', $path))) . '/?$#';
        $this->endpoints[$name] = ['method' => strtoupper($method), 'pattern' => $pattern, 'answer' => $answer, 'open' => $open];

        return $this;
    }

    /** The work is done and its answer never arrives, this many times. */
    public function loseAnswerOf(string $endpoint, int $times = 1): void
    {
        $this->lostAfter[$endpoint] = $times;
    }

    /** The request is lost on the way there, and from here that looks exactly the same. */
    public function dropBefore(string $endpoint, int $times = 1): void
    {
        $this->lostBefore[$endpoint] = $times;
    }

    /** @param array<string, mixed> $body */
    public function answerOnce(string $endpoint, array $body, int $status = 200): void
    {
        $this->scripted[$endpoint][] = [$body, $status];
    }

    public function callsTo(string $endpoint, ?string $key = null): int
    {
        return count(array_filter($this->calls, static fn (array $call): bool => $call['endpoint'] === $endpoint && ($key === null || $call['account'] === $key)));
    }

    /** @return array<string, mixed>|null the body of the last request of this kind */
    public function lastTo(string $endpoint): ?array
    {
        $calls = array_filter($this->calls, static fn (array $call): bool => $call['endpoint'] === $endpoint);

        return $calls === [] ? null : end($calls)['body'];
    }

    private function answer(Request $request, string $address): PromiseInterface
    {
        $path = (string) parse_url(substr($request->url(), strlen($address)), PHP_URL_PATH);
        [$name, $parts] = $this->endpointOf($request->method(), $path);
        $key = ($this->keyOf)($request);
        if ($name !== null && $this->counted($this->lostBefore, $name)) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }
        $this->calls[] = ['endpoint' => $name, 'method' => $request->method(), 'url' => $request->url(), 'account' => $key, 'body' => $request->data()];

        if ($name === null) {
            return Http::response(['message' => 'The simulator has no such endpoint: ' . $request->method() . ' ' . $path], 404);
        }
        $endpoint = $this->endpoints[$name];
        if (($this->scripted[$name] ?? []) !== []) {
            [$body, $status] = array_shift($this->scripted[$name]);
        } elseif ($endpoint['open']) {
            $ofTheAddress = array_filter($this->accounts, static fn (string $known): bool => str_starts_with($known, $address . '|'), ARRAY_FILTER_USE_KEY);
            [$body, $status] = $this->bodyAndStatus($endpoint['answer']($ofTheAddress, $request, ...$parts));
            $this->accounts = array_replace($this->accounts, $ofTheAddress);
        } elseif ($key === null || !isset($this->accounts[$address . '|' . $key])) {
            [$body, $status] = [['message' => 'Unauthorized'], 401];
        } else {
            [$body, $status] = $this->bodyAndStatus($endpoint['answer']($this->accounts[$address . '|' . $key], $request, ...$parts));
        }
        if ($this->counted($this->lostAfter, $name)) {
            throw new ConnectionException('cURL error 28: Operation timed out');
        }

        return Http::response($body, $status);
    }

    /** @return array{0: string|null, 1: list<string>} */
    private function endpointOf(string $method, string $path): array
    {
        foreach ($this->endpoints as $name => $endpoint) {
            if ($endpoint['method'] === $method && preg_match($endpoint['pattern'], $path, $found) === 1) {
                return [$name, array_slice($found, 1)];
            }
        }

        return [null, []];
    }

    /** @param array<string, int> $left */
    private function counted(array &$left, string $endpoint): bool
    {
        if (($left[$endpoint] ?? 0) < 1) {
            return false;
        }
        $left[$endpoint]--;

        return true;
    }

    /** @return array{0: mixed, 1: int} */
    private function bodyAndStatus(array $answer): array
    {
        return array_is_list($answer) && count($answer) === 2 && is_int($answer[1]) ? $answer : [$answer, 200];
    }
}
