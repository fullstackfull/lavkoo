<?php

namespace Tests\Support\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Answers as the documentation of Qi Card says it does (docs/payments/iraq-qi-zain.md, 2027-01-01) and is not Qi Card: what passes here has been verified
 * with nobody. Every terminal, key and number is made up, the live host too.
 *
 * Made up, because nothing official was found: that a request number sent twice is refused with code 10, and the state of a refund that fails.
 */
final class SimulatedQiCard
{
    public const TEST_HOST = 'uat-sandbox-3ds-api.qi.iq';

    public const LIVE_HOST = 'made-up-live-host.qi.iq';

    /** @var array<string, array{user: string, password: string, host: string, key: string}> by terminal */
    private array $terminals = [];

    /** @var array<string, array<string, mixed>> by the number Qi Card gives a payment */
    public array $payments = [];

    /** @var list<array{method: string, host: string, path: string, terminal: string, body: array<string, mixed>}> */
    public array $asked = [];

    /** What the next refund becomes. */
    public string $refundsBecome = 'SUCCESS';

    /** An error of its table that the next call is refused with. */
    public ?int $refusesWith = null;

    public ?string $page = null;

    /** Whatever is asked, no answer arrives. */
    public bool $isSilent = false;

    /** Done once, while the next call of this name is with Qi Card. @var array<string, Closure> */
    public array $meanwhile = [];

    /** @var list<string> */
    private array $loses = [];

    public static function open(): self
    {
        $qi = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $qi->answer(sent: $sent));

        return $qi;
    }

    /** @return array<string, string> the fields of an account of this terminal */
    public function terminal(string $id, bool $live = false): array
    {
        openssl_pkey_export($key = openssl_pkey_new(['private_key_bits' => 2048]), $private);
        $host = $live ? self::LIVE_HOST : self::TEST_HOST;
        $this->terminals[$id] = ['user' => 'user-of-' . $id, 'api_password' => 'made-up-password-of-' . $id, 'host' => $host, 'key' => $private];

        return array_filter([
            'username' => 'user-of-' . $id, 'api_password' => 'made-up-password-of-' . $id, 'terminal_id' => $id,
            'public_key' => openssl_pkey_get_details($key)['key'], 'base_url' => $live ? 'https://' . $host . '/api/v1' : '',
        ]);
    }

    /** The next call of this name is carried out and its answer never arrives: create, status, find, cancel or refund. */
    public function loseTheAnswerTo(string $call): void
    {
        $this->loses[] = $call;
    }

    /** @return list<string> the calls in one word each */
    public function calls(): array
    {
        return array_map(static fn (array $one): string => self::nameOf(method: $one['method'], path: $one['path']), $this->asked);
    }

    public function numberOf(string $requestId): ?string
    {
        foreach ($this->payments as $id => $payment) {
            if ($payment['requestId'] === $requestId) {
                return $id;
            }
        }

        return null;
    }

    /** What happened on its page. @param array<string, mixed> $as */
    public function becomes(string $requestId, string $status, array $as = []): string
    {
        $id = $this->numberOf($requestId) ?? throw new \LogicException('No such payment.');
        $paid = $status === 'SUCCESS' ? ['confirmedAmount' => $this->payments[$id]['amount'], 'paymentType' => 'CARD', 'details' => ['rrn' => '4219', 'maskedPan' => '521372******8582']] : [];
        $this->payments[$id] = array_replace($this->payments[$id], ['status' => $status], $paid, $as);

        return $id;
    }

    /**
     * @param array<string, mixed> $as what is changed after it was signed
     * @return array{content: string, headers: array<string, string>}
     */
    public function notification(string $id, array $as = [], ?string $signedBy = null, string $places = '000'): array
    {
        $payment = $this->payments[$id];
        $text = implode('|', [$id, $payment['amount'] . ($places === '' ? '' : '.' . $places), $payment['currency'], $payment['creationDate'], $payment['status']]);
        openssl_sign($text, $signature, $this->terminals[$signedBy ?? $payment['terminal']]['key'], OPENSSL_ALGO_SHA256);

        return [
            'content' => json_encode(array_replace($this->told($id), $as)),
            'headers' => ['HTTP_X_SIGNATURE' => base64_encode($signature), 'HTTP_X_TERMINAL_ID' => $signedBy ?? $payment['terminal']],
        ];
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        $terminal = $sent->header('X-Terminal-Id')[0] ?? '';
        $body = json_decode($sent->body(), true) ?: [];
        $this->asked[] = ['method' => $sent->method(), 'host' => $address['host'], 'path' => $address['path'], 'terminal' => $terminal, 'body' => $body];
        $call = self::nameOf(method: $sent->method(), path: $address['path']);
        $meanwhile = $this->meanwhile[$call] ?? null;
        unset($this->meanwhile[$call]);
        $known = $this->terminals[$terminal] ?? null;
        $id = explode('/', $address['path'])[4] ?? '';
        $refusal = $this->refusesWith;
        $this->refusesWith = null;

        $answer = match (true) {
            $known === null || $known['host'] !== $address['host'] => self::error(9),
            ($sent->header('Authorization')[0] ?? '') !== 'Basic ' . base64_encode($known['user'] . ':' . $known['api_password']) => self::error(27),
            $refusal !== null => self::error($refusal),
            $call === 'create' => $this->create(terminal: $terminal, body: $body, host: $address['host']),
            $call === 'find' => $this->tell(terminal: $terminal, id: $this->numberOf(basename($address['path'])) ?? ''),
            $call === 'status' => $this->tell(terminal: $terminal, id: $id),
            $call === 'cancel' => $this->cancel(terminal: $terminal, id: $id),
            $call === 'refund' => $this->refund(terminal: $terminal, id: $id, body: $body),
            default => Http::response('', 404),
        };
        $meanwhile?->__invoke();
        if ($this->isSilent || in_array($call, $this->loses, true)) {
            $this->loses = array_values(array_diff($this->loses, [$call]));

            throw new ConnectionException('The answer was cut off.');
        }

        return $answer;
    }

    /** @param array<string, mixed> $body */
    private function create(string $terminal, array $body, string $host): mixed
    {
        if ($this->numberOf($body['requestId']) !== null) {
            return self::error(10);
        }
        $id = (string) Str::uuid();
        $this->payments[$id] = [
            'requestId' => $body['requestId'], 'paymentId' => $id, 'status' => 'CREATED', 'canceled' => false, 'amount' => $body['amount'], 'currency' => $body['currency'],
            'creationDate' => '2027-01-01T10:00:00', 'terminal' => $terminal, 'refunds' => [],
        ];

        return Http::response([...$this->told($id), 'formUrl' => $this->page ?? "https://{$host}/api/v1/payment/{$id}"]);
    }

    private function tell(string $terminal, string $id): mixed
    {
        return ($this->payments[$id]['terminal'] ?? null) === $terminal ? Http::response($this->told($id)) : self::error(12);
    }

    private function cancel(string $terminal, string $id): mixed
    {
        $payment = $this->payments[$id] ?? null;
        if ($payment === null || $payment['terminal'] !== $terminal) {
            return self::error(12);
        }
        if (!in_array($payment['status'], ['CREATED', 'FORM_SHOWED'], true)) {
            return self::error(15);
        }
        $this->payments[$id]['canceled'] = true;

        return Http::response($this->told($id));
    }

    /** @param array<string, mixed> $body */
    private function refund(string $terminal, string $id, array $body): mixed
    {
        $payment = $this->payments[$id] ?? null;
        $given = array_sum(array_column($payment['refunds'] ?? [], 'amount'));
        if ($payment === null || $payment['terminal'] !== $terminal) {
            return self::error(12);
        }
        if ($payment['status'] !== 'SUCCESS' || $given + $body['amount'] > $payment['amount']) {
            return self::error(22);
        }
        $refund = [
            'refundId' => (string) Str::uuid(), 'requestId' => $body['requestId'], 'paymentId' => $id, 'amount' => $body['amount'], 'currency' => 'IQD',
            'creationDate' => '2027-01-01T11:00:00', 'status' => $this->refundsBecome, 'successful' => $this->refundsBecome === 'SUCCESS', 'canceled' => false,
        ];
        if ($this->refundsBecome !== 'FAILED') {
            $this->payments[$id]['refunds'][] = $refund;
        }

        return Http::response($refund);
    }

    /** @return array<string, mixed> */
    private function told(string $id): array
    {
        return array_diff_key($this->payments[$id], ['terminal' => 1, 'refunds' => 1]);
    }

    private static function nameOf(string $method, string $path): string
    {
        return match (true) {
            str_contains($path, '/status/by/request/') => 'find',
            str_ends_with($path, '/status') => 'status',
            str_ends_with($path, '/cancel') => 'cancel',
            str_ends_with($path, '/refund') => 'refund',
            $method === 'POST' && str_ends_with($path, '/payment') => 'create',
            default => 'unknown',
        };
    }

    private static function error(int $code): mixed
    {
        return Http::response(['error' => ['code' => $code, 'message' => 'Made up']], $code >= 23 && $code <= 24 ? 500 : 400);
    }
}
