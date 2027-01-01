<?php

namespace Tests\Support\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;

/**
 * Answers as wayl.io/docs and the interface of api.thewayl.com say it does (read on 2027-01-01) and is not Wayl: what passes here has been verified with nobody.
 *
 * Made up, because nothing official was found: how anything is refused, that a key belongs to one environment, that a link that ended says Cancelled, and
 * the names of the ways in `paymentMethod`.
 */
final class SimulatedWayl
{
    /** @var array<string, array{env: string, signs: string}> by key */
    private array $keys = [];

    /** @var array<string, array<string, mixed>> by our reference */
    public array $links = [];

    /** @var array<string, array<string, mixed>> by the number of Wayl */
    public array $refunds = [];

    /** @var list<array{call: string, host: string, body: array<string, mixed>, key: string}> */
    public array $asked = [];

    /** Where the page is said to be, in place of its own. */
    public ?string $pageAt = null;

    /** Done once, while the next link is being made. */
    public ?Closure $meanwhile = null;

    /** Whether a link can be ended. */
    public bool $ends = true;

    private ?string $loses = null;

    private int $next = 1000;

    public static function open(): self
    {
        $wayl = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $wayl->answer(sent: $sent));

        return $wayl;
    }

    public function merchant(string $key, string $signs, string $env = 'test'): void
    {
        $this->keys[$key] = compact('env', 'signs');
    }

    /** The next such call, as {@see calls()} names them, is carried out and its answer never arrives. */
    public function loseTheAnswerTo(string $call): void
    {
        $this->loses = $call;
    }

    /** @return list<string> */
    public function calls(): array
    {
        return array_column($this->asked, 'call');
    }

    public function timesAsked(string $call): int
    {
        return count(array_keys($this->calls(), $call, true));
    }

    /** @return array<string, mixed> */
    public function lastBodyOf(string $call): array
    {
        return array_values(array_filter($this->asked, static fn (array $one): bool => $one['call'] === $call))[$this->timesAsked($call) - 1]['body'];
    }

    public function pay(string $reference, string $with = 'Card'): string
    {
        $this->change($reference, ['status' => 'Complete', 'paymentMethod' => $with, 'completedAt' => '2027-01-01T10:05:00.000Z']);

        return $this->links[$reference]['id'];
    }

    /** @param array<string, mixed> $as */
    public function change(string $reference, array $as): void
    {
        $this->links[$reference] = [...$this->links[$reference], ...$as];
    }

    /**
     * @param array<string, mixed> $as what differs from a true one, before it is signed
     * @return array{0: string, 1: string} the body and the header
     */
    public function notification(string $reference, array $as = [], ?string $signedWith = null): array
    {
        $link = $this->links[$reference];
        $body = json_encode([
            'verb' => 'POST', 'event' => 'order.created', 'referenceId' => $reference, 'paymentMethod' => $link['paymentMethod'], 'paymentStatus' => $link['status'],
            'paymentProcessor' => 'made-up', 'total' => (int) $link['total'], 'commission' => 250, 'code' => $link['code'], 'customer' => ['name' => 'Sara', 'phone' => '+9647500000000'],
            'items' => [], 'id' => 'ORDER-' . $link['code'], ...$as,
        ]);

        return [$body, hash_hmac('sha256', $body, $signedWith ?? $link['webhookSecret'])];
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        parse_str($address['query'] ?? '', $query);
        $body = json_decode($sent->body(), true) ?: [];
        $key = $sent->header('X-WAYL-AUTHENTICATION')[0] ?? '';
        [$what, $name, $then] = [...explode('/', substr($address['path'], strlen('/api/v1/'))), null, null];
        $call = $sent->method() . ' ' . $what . ($name === null ? '' : '/*') . ($then === null ? '' : '/' . $then);
        $this->asked[] = ['call' => $call, 'host' => $address['host'], 'body' => $body, 'key' => $key];
        if ($call === 'POST links') {
            [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
            $meanwhile?->__invoke();
        }

        $answer = match (true) {
            $address['host'] !== 'api.thewayl.com', !isset($this->keys[$key]) => Http::response(['message' => 'Unauthorized'], 401),
            $call === 'GET verify-auth-key' => Http::response(['data' => ['made' => 'up'], 'message' => 'ok']),
            $call === 'POST links' => $this->makeLink(key: $key, asked: $body),
            $call === 'GET links/*' => $this->tell(link: $this->linkOf(key: $key, reference: $name)),
            $call === 'POST links/*/invalidate' => $this->end(link: $this->linkOf(key: $key, reference: $name)),
            $call === 'POST refunds' => $this->askBack(link: $this->linkOf(key: $key, reference: $body['referenceId'] ?? ''), asked: $body),
            $call === 'GET refunds' => Http::response(['data' => array_values(array_reverse(array_filter($this->refunds, static fn (array $one): bool => $one['referenceId'] === $query['referenceId']))), 'message' => 'ok']),
            // By its number a refund is told without that number.
            $call === 'GET refunds/*' && isset($this->refunds[$name]) => Http::response(['data' => array_diff_key($this->refunds[$name], ['id' => 1]), 'message' => 'ok']),
            default => Http::response(['message' => 'Not found'], 404),
        };
        if ($this->loses === $call) {
            $this->loses = null;

            throw new ConnectionException('cut');
        }

        return $answer;
    }

    /** @return array<string, mixed>|null */
    private function linkOf(string $key, string $reference): ?array
    {
        $link = $this->links[$reference] ?? null;

        return $link !== null && $link['key'] === $key ? $link : null;
    }

    /** @param array<string, mixed> $asked */
    private function makeLink(string $key, array $asked): mixed
    {
        $lines = array_sum(array_map(static fn (array $line): int => $line['type'] === 'increase' ? $line['amount'] : -$line['amount'], $asked['lineItem']));
        $isTaken = is_int($asked['total']) && $asked['total'] >= 1000 && $lines === $asked['total'] && $asked['currency'] === 'IQD'
            && $asked['env'] === $this->keys[$key]['env'] && !isset($this->links[$asked['referenceId']]) && strlen($asked['webhookSecret'] ?? 'not sent at all') >= 10;
        if (!$isTaken) {
            return Http::response(['message' => 'Bad request'], 400);
        }
        $code = (string) $this->next++;
        $this->links[$asked['referenceId']] = [
            'key' => $key, 'webhookSecret' => $asked['webhookSecret'] ?? '', 'referenceId' => $asked['referenceId'], 'id' => 'LINK-' . $code, 'code' => $code, 'total' => (string) $asked['total'],
            'currency' => 'IQD', 'type' => 'Link', 'paymentMethod' => null, 'status' => 'Created', 'completedAt' => null, 'url' => $this->pageAt ?? 'https://checkout.thewayl.com/pay/' . $code,
        ];

        return Http::response(['data' => $this->told($this->links[$asked['referenceId']]), 'message' => 'ok'], 201);
    }

    private function tell(?array $link): mixed
    {
        return $link === null ? Http::response(['message' => 'Not found'], 404) : Http::response(['data' => array_diff_key($this->told($link), ['code' => 1, 'type' => 1]), 'message' => 'ok']);
    }

    private function end(?array $link): mixed
    {
        if ($link === null || !$this->ends || !in_array($link['status'], ['Created', 'Pending'], true)) {
            return Http::response(['message' => 'Bad request'], 400);
        }
        $this->change($link['referenceId'], ['status' => 'Cancelled']);

        return Http::response(['data' => $this->told($this->links[$link['referenceId']]), 'message' => 'ok'], 201);
    }

    /** @param array<string, mixed> $asked */
    private function askBack(?array $link, array $asked): mixed
    {
        $length = mb_strlen($asked['reason'] ?? '');
        if ($link === null || $link['completedAt'] === null || $asked['amount'] < 1000 || $asked['amount'] > (int) $link['total'] || $length < 100 || $length > 1500) {
            return Http::response(['message' => 'Bad request'], 400);
        }
        $id = 'REFUND-' . $this->next++;
        $this->refunds[$id] = [
            'id' => $id, 'reason' => $asked['reason'], 'linkId' => $link['id'], 'referenceId' => $link['referenceId'], 'amount' => $asked['amount'], 'initiatedBy' => 'Merchant',
            'status' => 'Requested', 'refundMethod' => null, 'accountNumber' => null,
        ];

        return Http::response(['data' => $this->refunds[$id], 'message' => 'ok'], 201);
    }

    /** @param array<string, mixed> $link @return array<string, mixed> */
    private function told(array $link): array
    {
        return array_diff_key($link, ['key' => 1, 'webhookSecret' => 1]);
    }
}
