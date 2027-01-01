<?php

namespace Tests\Support\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Answers as the documentation of ZainCash says it does (docs/payments/iraq-qi-zain.md, 2027-01-01) and is not ZainCash: what passes here has been
 * verified with nobody. Every client, key and number is made up, the live host too.
 *
 * Made up, because nothing official was found: that an external number sent twice is refused with 409, and that the first page of refunds is 0.
 */
final class SimulatedZainCash
{
    public const TEST_HOST = 'pg-api-uat.zaincash.iq';

    public const LIVE_HOST = 'made-up-live-host.zaincash.iq';

    private const AT = '/api/v2/payment-gateway/transaction/';

    /** @var array<string, array{secret: string, key: string, host: string, rights: list<string>}> by client */
    private array $clients = [];

    /** @var array<string, array{client: string, right: string}> by token */
    private array $tokens = [];

    /** @var array<string, array<string, mixed>> by the number ZainCash gives a transaction */
    public array $transactions = [];

    /** @var list<array<string, mixed>> */
    public array $refunds = [];

    /** @var list<array{call: string, host: string, client: string, right: string, body: array<string, mixed>}> */
    public array $asked = [];

    public string $refundsBecome = 'COMPLETED';

    /** What the next call but a token is refused with. */
    public ?int $refusesWith = null;

    public ?string $page = null;

    /** Whatever is asked, no answer arrives. */
    public bool $isSilent = false;

    /** Done once, while the next call of this name is with ZainCash. @var array<string, Closure> */
    public array $meanwhile = [];

    /** @var list<string> */
    private array $loses = [];

    public static function open(): self
    {
        $zain = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $zain->answer(sent: $sent));

        return $zain;
    }

    /** @param list<string>|null $rights @return array<string, string> the fields of an account of this client */
    public function client(string $id, bool $live = false, ?array $rights = null): array
    {
        $host = $live ? self::LIVE_HOST : self::TEST_HOST;
        $this->clients[$id] = [
            'secret' => 'made-up-secret-of-' . $id, 'key' => 'made-up-key-of-' . $id, 'host' => $host,
            'rights' => $rights ?? ['payment:read', 'payment:write', 'reverse:read', 'reverse:write'],
        ];

        return array_filter(['client_id' => $id, 'client_secret' => 'made-up-secret-of-' . $id, 'api_key' => 'made-up-key-of-' . $id, 'base_url' => $live ? 'https://' . $host : '']);
    }

    /** The next call of this name is carried out and its answer never arrives: token, init, inquiry, reverse, partial-reverse or reversals. */
    public function loseTheAnswerTo(string $call): void
    {
        $this->loses[] = $call;
    }

    /** @return list<string> */
    public function calls(): array
    {
        return array_values(array_filter(array_column($this->asked, 'call'), static fn (string $call): bool => $call !== 'token'));
    }

    public function numberOf(string $ours): ?string
    {
        foreach ($this->transactions as $id => $transaction) {
            if ($transaction['externalReferenceId'] === $ours) {
                return $id;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $as */
    public function becomes(string $ours, string $status, array $as = []): string
    {
        $id = $this->numberOf($ours) ?? throw new \LogicException('No such transaction.');
        $this->transactions[$id] = array_replace($this->transactions[$id], ['status' => $status], $as);

        return $id;
    }

    /** @param array<string, mixed> $as @return array{content: string} */
    public function notification(string $id, array $as = [], ?string $signedWith = null, string $algorithm = 'HS256', ?string $eventId = null): array
    {
        $transaction = $this->transactions[$id];
        $claims = [
            'eventType' => 'STATUS_CHANGED', 'eventId' => $eventId ?? 'event-of-' . $id . '-' . $transaction['status'], 'timestamp' => '2027-01-01T10:00:00Z',
            'data' => array_replace([
                'transactionId' => $id, 'merchantReferenceId' => $transaction['externalReferenceId'], 'orderId' => $transaction['orderId'],
                'previousStatus' => 'PENDING', 'currentStatus' => $transaction['status'], 'errorMessage' => null,
                'amount' => ['currency' => $transaction['currency'], 'value' => $transaction['value'], 'feeValue' => 0],
            ], $as),
        ];

        return ['content' => json_encode(['webhook_token' => self::signed(claims: $claims, key: $signedWith ?? $this->clients[$transaction['client']]['key'], algorithm: $algorithm)])];
    }

    /** @param array<string, mixed> $claims */
    public static function signed(array $claims, string $key, string $algorithm = 'HS256'): string
    {
        $encoded = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $text = $encoded(json_encode(['alg' => $algorithm, 'typ' => 'JWT'])) . '.' . $encoded(json_encode($claims));

        return $text . '.' . match ($algorithm) {
            'HS256' => $encoded(hash_hmac('sha256', $text, $key, true)),
            'HS512' => $encoded(hash_hmac('sha512', $text, $key, true)),
            default => '',
        };
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        $call = $address['path'] === '/oauth2/token' ? 'token' : explode('/', substr($address['path'], strlen(self::AT)))[0];
        $body = $call === 'token' ? $sent->data() : (json_decode($sent->body(), true) ?: []);
        $token = $this->tokens[substr($sent->header('Authorization')[0] ?? '', 7)] ?? null;
        $client = $call === 'token' ? (string) ($body['client_id'] ?? '') : (string) ($token['client'] ?? '');
        $this->asked[] = ['call' => $call, 'host' => $address['host'], 'client' => $client, 'right' => (string) ($token['right'] ?? $body['scope'] ?? ''), 'body' => $body];
        $meanwhile = $this->meanwhile[$call] ?? null;
        unset($this->meanwhile[$call]);
        $known = $this->clients[$client] ?? null;
        $refusal = $call === 'token' ? null : $this->refusesWith;
        $this->refusesWith = $call === 'token' ? $this->refusesWith : null;
        $right = ['init' => 'payment:write', 'inquiry' => 'payment:read', 'reverse' => 'reverse:write', 'partial-reverse' => 'reverse:write', 'reversals' => 'reverse:read'][$call] ?? null;

        $answer = match (true) {
            $known === null || $known['host'] !== $address['host'] => Http::response(['error' => 'invalid_client'], 401),
            $call === 'token' => $this->token(client: $client, body: $body),
            $token['right'] !== $right => Http::response(['message' => 'Forbidden'], 401),
            $refusal !== null => Http::response(['code' => 'PGW-044', 'message' => 'Made up'], $refusal),
            $call === 'init' => $this->begin(client: $client, body: $body),
            $call === 'inquiry' => $this->tell(client: $client, id: basename($address['path'])),
            $call === 'reversals' => Http::response($body['page'] === 0 ? array_values(array_filter($this->refunds, static fn (array $one): bool => $one['client'] === $client)) : []),
            default => $this->giveBack(client: $client, body: $body, isWhole: $call === 'reverse'),
        };
        $meanwhile?->__invoke();
        if ($this->isSilent || in_array($call, $this->loses, true)) {
            $this->loses = array_values(array_diff($this->loses, [$call]));

            throw new ConnectionException('The answer was cut off.');
        }

        return $answer;
    }

    /** @param array<string, mixed> $body */
    private function token(string $client, array $body): mixed
    {
        $asked = explode(' ', $body['scope'] ?? '');
        if (($body['client_secret'] ?? '') !== $this->clients[$client]['secret'] || ($body['grant_type'] ?? '') !== 'client_credentials') {
            return Http::response(['error' => 'invalid_client'], 401);
        }
        $given = array_intersect($asked, $this->clients[$client]['rights']);
        $token = Str::random(40);
        $this->tokens[$token] = ['client' => $client, 'right' => implode(' ', $given)];

        return Http::response(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => 86399, 'scope' => implode(' ', $given)]);
    }

    /** @param array<string, mixed> $body */
    private function begin(string $client, array $body): mixed
    {
        if ($this->numberOf($body['externalReferenceId']) !== null) {
            return Http::response(['message' => 'Made up: known already'], 409);
        }
        $id = (string) Str::uuid();
        $this->transactions[$id] = [
            'client' => $client, 'status' => 'PENDING', 'externalReferenceId' => $body['externalReferenceId'], 'orderId' => $body['orderId'],
            'value' => (int) $body['amount']['value'], 'currency' => $body['amount']['currency'],
        ];

        return Http::response([...$this->told($id), 'redirectUrl' => $this->page ?? 'https://' . $this->clients[$client]['host'] . '/pay?id=' . $id, 'expiryTime' => '2027-01-01T10:15:00Z']);
    }

    private function tell(string $client, string $id): mixed
    {
        return ($this->transactions[$id]['client'] ?? null) === $client ? Http::response($this->told($id)) : Http::response(['message' => 'Not found'], 404);
    }

    /** @param array<string, mixed> $body */
    private function giveBack(string $client, array $body, bool $isWhole): mixed
    {
        $transaction = $this->transactions[$body['transactionId']] ?? null;
        $before = array_sum(array_column(array_filter($this->refunds, static fn (array $one): bool => $one['of'] === $body['transactionId']), 'amount'));
        $amount = $isWhole ? $transaction['value'] ?? 0 : $body['amount'];
        if (($transaction['client'] ?? null) !== $client || $transaction['status'] !== 'SUCCESS' || ($isWhole && $before > 0) || $before + $amount > $transaction['value']) {
            return Http::response(['code' => 'PGW-044', 'message' => 'Made up'], 400);
        }
        $refund = [
            'client' => $client, 'of' => $body['transactionId'], 'reversalReferenceId' => 'R-' . Str::random(8), 'status' => $this->refundsBecome,
            'refundType' => $isWhole ? 'FULL_REFUND' : 'PARTIAL_REFUND', 'amount' => $amount, 'errorMessage' => null,
        ];
        if ($this->refundsBecome !== 'FAILED') {
            $this->refunds[] = $refund;
        }

        return Http::response(array_diff_key($refund, ['client' => 1, 'of' => 1]));
    }

    /** @return array<string, mixed> */
    private function told(string $id): array
    {
        $transaction = $this->transactions[$id];

        return ['status' => $transaction['status'], 'transactionDetails' => [
            'transactionId' => $id, 'externalReferenceId' => $transaction['externalReferenceId'], 'orderId' => $transaction['orderId'],
            'amount' => ['value' => $transaction['value'], 'currency' => $transaction['currency'], 'feeValue' => 0],
        ]];
    }
}
