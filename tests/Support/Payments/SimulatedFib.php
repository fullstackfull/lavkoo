<?php

namespace Tests\Support\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Answers as the guide of FIB and its own packages for shops say it does (read on 2027-01-01) and is not FIB: what passes here has been verified with nobody.
 *
 * Made up, because nothing official was found: that the status of a payment tells of its refund, that a cancelled one is DECLINED with
 * PAYMENT_CANCELLATION at once, and how it refuses what it does not take.
 */
final class SimulatedFib
{
    public const QR = 'data:image/png;base64,bWFkZSB1cA==';

    /** @var array<string, string> secrets by client */
    private array $clients = [];

    /** @var array<string, string> clients by token */
    private array $tokens = [];

    /** @var array<string, array<string, mixed>> by the number the bank gives a payment */
    public array $payments = [];

    /** @var list<array{host: string, what: string, body: array<string, mixed>, client: string|null}> without the calls for a token */
    public array $asked = [];

    /** What is changed in the answer to the next payments that are made. @var array<string, mixed> */
    public array $answersWith = [];

    /** Whether an unpaid payment can be cancelled. */
    public bool $cancels = true;

    /** Whether the status of a payment says that it is given back. */
    public bool $tellsRefunds = true;

    /** Done once, while the next request is with the bank. */
    public ?Closure $meanwhile = null;

    private ?string $loses = null;

    private ?string $fails = null;

    public static function open(): self
    {
        $fib = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $fib->answer(sent: $sent));

        return $fib;
    }

    public function client(string $id, string $secret): void
    {
        $this->clients[$id] = $secret;
    }

    /** The next call of this name is carried out and its answer never arrives. */
    public function loseTheAnswerTo(string $what): void
    {
        $this->loses = $what;
    }

    /** The next call of this name meets a broken server and is not carried out. */
    public function breakAt(string $what): void
    {
        $this->fails = $what;
    }

    /** @return list<string> */
    public function operations(): array
    {
        return array_column($this->asked, 'what');
    }

    /** @param array<string, mixed> $as */
    public function pay(string $paymentId, array $as = []): void
    {
        $this->change($paymentId, array_replace([
            'status' => 'PAID', 'paidAt' => '2027-01-02T10:00:00Z', 'paidBy' => ['name' => 'Mona Said', 'iban' => 'IQ98NBIQ850123456789012'],
        ], $as));
    }

    /** @param array<string, mixed> $as */
    public function change(string $paymentId, array $as): void
    {
        $this->payments[$paymentId] = array_replace($this->payments[$paymentId], $as);
    }

    /** @return array<string, string> */
    public function notification(string $paymentId, ?string $status = null): array
    {
        return ['id' => $paymentId, 'status' => $status ?? $this->payments[$paymentId]['status']];
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        if (str_ends_with($address['path'], '/openid-connect/token')) {
            return $this->letIn(sent: $sent);
        }
        [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
        $meanwhile?->__invoke();
        $client = $this->tokens[Str::after($sent->header('Authorization')[0] ?? '', 'Bearer ')] ?? null;
        [$paymentId, $operation] = [...explode('/', trim(Str::after($address['path'], '/protected/v1/payments'), '/')), '', ''];
        $what = $operation ?: 'create';
        $body = json_decode($sent->body(), true) ?: [];
        $this->asked[] = ['host' => $address['host'], 'what' => $what, 'body' => $body, 'client' => $client];
        if ($this->fails === $what) {
            $this->fails = null;

            return Http::response('', 500);
        }
        $isTheirs = ($this->payments[$paymentId]['client'] ?? null) === $client;
        $answer = match (true) {
            $client === null => Http::response('', 401),
            $sent->method() . $what === 'POSTcreate' => $this->create(client: $client, body: $body),
            !$isTheirs => self::refused(status: 404, code: 'PAYMENT_NOT_FOUND'),
            $sent->method() . $what === 'GETstatus' => Http::response(array_diff_key($this->payments[$paymentId], ['client' => 1, 'asked' => 1])),
            $sent->method() . $what === 'POSTcancel' => $this->cancel(paymentId: $paymentId),
            $sent->method() . $what === 'POSTrefund' => $this->giveBack(paymentId: $paymentId),
            default => Http::response('', 404),
        };
        if ($this->loses === $what) {
            $this->loses = null;

            throw new ConnectionException('cut');
        }

        return $answer;
    }

    private function letIn(Sent $sent): mixed
    {
        if ($this->fails === 'token') {
            $this->fails = null;

            return Http::response('', 503);
        }
        $client = $sent['client_id'] ?? '';
        if (!$sent->isForm() || ($sent['grant_type'] ?? '') !== 'client_credentials' || ($this->clients[$client] ?? null) !== ($sent['client_secret'] ?? '')) {
            return Http::response(['error' => 'unauthorized_client'], 401);
        }
        $token = 'made-up-token-' . (count($this->tokens) + 1);
        $this->tokens[$token] = $client;

        return Http::response(['access_token' => $token, 'expires_in' => 60, 'token_type' => 'Bearer']);
    }

    /** @param array<string, mixed> $body */
    private function create(string $client, array $body): mixed
    {
        $money = $body['monetaryValue'] ?? [];
        if (($money['currency'] ?? '') !== 'IQD' || !is_string($money['amount'] ?? null) || strlen($body['description'] ?? '') > 50) {
            return self::refused(status: 406, code: 'NOT_ACCEPTED');
        }
        $paymentId = (string) Str::uuid();
        $validUntil = now()->addHour()->utc()->format('Y-m-d\TH:i:s.u\Z');
        $this->payments[$paymentId] = [
            'paymentId' => $paymentId, 'status' => 'UNPAID', 'validUntil' => $validUntil, 'paidAt' => null,
            'amount' => ['amount' => (int) $money['amount'], 'currency' => $money['currency']],
            'decliningReason' => null, 'declinedAt' => null, 'paidBy' => null, 'client' => $client, 'asked' => $body,
        ];

        return Http::response(array_replace([
            'paymentId' => $paymentId, 'readableCode' => 'S3LE-NZ2S-ZNGF', 'qrCode' => self::QR, 'validUntil' => $validUntil,
            'personalAppLink' => 'https://personal.stage.first-iraqi-bank.co/?link=' . $paymentId,
            'businessAppLink' => 'https://business.stage.first-iraqi-bank.co/?link=' . $paymentId,
            'corporateAppLink' => 'https://corporate.stage.first-iraqi-bank.co/?link=' . $paymentId,
        ], $this->answersWith), 202);
    }

    private function cancel(string $paymentId): mixed
    {
        if (!$this->cancels || $this->payments[$paymentId]['status'] !== 'UNPAID') {
            return self::refused(status: 406, code: 'PAYMENT_CANNOT_BE_CANCELLED');
        }
        $this->change($paymentId, ['status' => 'DECLINED', 'decliningReason' => 'PAYMENT_CANCELLATION', 'declinedAt' => '2027-01-02T10:00:00Z']);

        return Http::response('', 204);
    }

    private function giveBack(string $paymentId): mixed
    {
        $payment = $this->payments[$paymentId];
        if ($payment['status'] !== 'PAID' || !isset($payment['asked']['refundableFor'])) {
            return self::refused(status: 406, code: 'PAYMENT_IS_NOT_REFUNDABLE');
        }
        if ($this->tellsRefunds) {
            $this->change($paymentId, ['status' => 'REFUND_REQUESTED']);
        }

        return Http::response('', 202);
    }

    private static function refused(int $status, string $code): mixed
    {
        return Http::response(['traceId' => 'made-up', 'errors' => [['code' => $code]]], $status);
    }
}
