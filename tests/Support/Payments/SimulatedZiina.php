<?php

namespace Tests\Support\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Answers as Ziina's documentation says it does (read on 2026-12-31), and is not Ziina: what passes here has been verified with nobody.
 *
 * Fields the documentation does not name are refused, so that nothing undocumented is relied on. The documentation gives no status numbers and no rates;
 * the ones here are made up.
 */
final class SimulatedZiina
{
    /** Written as no number of a row, a time or a random key could be, so that a test that finds them knows where they came from. */
    public const LAST_FOUR = 'last-4242';

    public const FIRST_SIX = 'bin-424242';

    public const ADDRESS = '3.29.184.186';

    private const API = 'https://api-v2.ziina.com/api';

    private const INTENT_FIELDS = ['amount', 'currency_code', 'message', 'success_url', 'cancel_url', 'failure_url', 'test', 'expiry', 'allow_tips'];

    private const REFUND_FIELDS = ['id', 'payment_intent_id', 'amount', 'currency_code', 'test'];

    private const CURRENCIES = ['AED', 'BHD', 'EUR', 'GBP', 'INR', 'KWD', 'OMR', 'QAR', 'SAR', 'USD'];

    private const THREE_DECIMALS = ['BHD', 'KWD', 'OMR'];

    /** Hundredths of a fils of a dirham for one smallest coin of each currency: figures of a test and no rates. */
    private const MADE_UP_RATES = ['AED' => 100, 'SAR' => 97, 'KWD' => 119];

    /** @var array<string, array{id: string, namesItself: bool, webhook: ?array{url: string, secret: ?string}}> by token */
    private array $accounts = [];

    /** @var array<string, array<string, mixed>> */
    private array $intents = [];

    /** @var array<string, array<string, mixed>> */
    private array $refunds = [];

    /** @var array<string, string> the account each payment and refund was made under, whatever its row is made to say */
    private array $owners = [];

    /** @var list<array{method: string, path: string, body: array<string, mixed>}> */
    public array $asked = [];

    public string $pageHost = 'pay.ziina.com';

    private bool $losesTheNextAnswer = false;

    private bool $isDown = false;

    private ?int $answersWith = null;

    public static function open(): self
    {
        $ziina = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $ziina->answer(sent: $sent));

        return $ziina;
    }

    /** @param bool $namesItself whether GET /account answers this token, which the documentation promises to tokens of OAuth 2.0 only */
    public function account(string $token, ?string $webhookUrl = null, ?string $secret = null, bool $namesItself = false): string
    {
        $id = (string) Str::uuid();
        $this->accounts[$token] = ['id' => $id, 'namesItself' => $namesItself, 'webhook' => $webhookUrl === null ? null : ['url' => $webhookUrl, 'secret' => $secret]];

        return $id;
    }

    public function webhookOf(string $token): ?string
    {
        return $this->accounts[$token]['webhook']['url'] ?? null;
    }

    /** The request is carried out and its answer never arrives. */
    public function losesTheNextAnswer(): void
    {
        $this->losesTheNextAnswer = true;
    }

    public function isDown(bool $isDown = true): void
    {
        $this->isDown = $isDown;
    }

    public function answersTheNextWith(int $status): void
    {
        $this->answersWith = $status;
    }

    public function becomes(string $intentId, string $status, array $also = []): void
    {
        $paid = $status === 'completed' ? ['fee_amount' => 300, 'card_details' => ['card_last_four' => self::LAST_FOUR, 'card_brand' => 'visa', 'card_bin' => self::FIRST_SIX]] : [];
        $failed = $status === 'failed' ? ['latest_error' => ['message' => 'Declined for a made-up reason', 'code' => '402']] : [];
        $this->intents[$intentId] = [...$this->intents[$intentId], 'status' => $status, ...$paid, ...$failed, ...$also];
    }

    public function refundBecomes(string $refundId, string $status): void
    {
        $this->refunds[$refundId]['status'] = $status;
    }

    /** @return array<string, mixed> */
    public function intent(string $id): array
    {
        return $this->intents[$id];
    }

    /** @return list<string> */
    public function intentIds(): array
    {
        return array_keys($this->intents);
    }

    /** @return array<string, array<string, mixed>> */
    public function refunds(): array
    {
        return $this->refunds;
    }

    /** @return list<array{method: string, path: string, body: array<string, mixed>}> */
    public function askedTo(string $method, string $path): array
    {
        return array_values(array_filter($this->asked, static fn (array $one): bool => $one['method'] === $method && str_starts_with($one['path'], $path)));
    }

    /** The delivery Ziina would make now about this payment, or about this refund. The addresses of the return are not in it, as in the documented example. */
    public function notification(string $id, string $secret, string $from = self::ADDRESS): Request
    {
        $isRefund = isset($this->refunds[$id]);
        $data = $isRefund ? $this->refunds[$id] : array_diff_key($this->intents[$id], array_flip(['success_url', 'cancel_url', 'redirect_url', 'embedded_url', 'message', 'allow_tips']));

        return self::delivery(body: (string) json_encode([
            'event' => $isRefund ? 'refund.status.updated' : 'payment_intent.status.updated',
            'data' => $data,
        ]), secret: $secret, from: $from);
    }

    public static function delivery(string $body, ?string $secret, string $from = self::ADDRESS, array $server = []): Request
    {
        $signature = $secret === null ? [] : ['HTTP_X_HMAC_SIGNATURE' => hash_hmac('sha256', $body, $secret)];

        return Request::create('/notified', 'POST', server: ['REMOTE_ADDR' => $from, 'CONTENT_TYPE' => 'application/json', ...$signature, ...$server], content: $body);
    }

    private function answer(Sent $sent): mixed
    {
        $path = Str::after(explode('?', $sent->url())[0], self::API);
        $body = $sent->method() === 'GET' ? [] : $sent->data();
        $this->asked[] = ['method' => $sent->method(), 'path' => $path, 'body' => $body];

        if ($this->isDown) {
            throw new ConnectionException('No answer.');
        }

        if ($this->answersWith !== null) {
            [$status, $this->answersWith] = [$this->answersWith, null];

            return self::error($status);
        }

        [$status, $answer] = $this->carryOut(method: $sent->method(), path: $path, body: $body, token: Str::after($sent->header('Authorization')[0] ?? '', 'Bearer '));

        if ($this->losesTheNextAnswer) {
            $this->losesTheNextAnswer = false;

            throw new ConnectionException('The answer was cut off.');
        }

        return Http::response($answer, $status);
    }

    /** @return array{int, array<string, mixed>} */
    private function carryOut(string $method, string $path, array $body, string $token): array
    {
        $account = $this->accounts[$token] ?? null;
        $id = Str::afterLast($path, '/');

        return match (true) {
            $account === null => self::refusal(401),
            $method === 'POST' && $path === '/payment_intent' => $this->create(account: $account['id'], body: $body),
            $method === 'GET' && str_starts_with($path, '/payment_intent/') => $this->shown(rows: $this->intents, id: $id, account: $account['id']),
            $method === 'POST' && $path === '/refund' => $this->giveBack(account: $account['id'], body: $body),
            $method === 'GET' && str_starts_with($path, '/refund/') => $this->shown(rows: $this->refunds, id: $id, account: $account['id']),
            $method === 'GET' && $path === '/account' && $account['namesItself'] => [200, ['account_id' => $account['id'], 'account_type' => 'business', 'status' => 'active']],
            $method === 'GET' && $path === '/account' => self::refusal(403),
            $method === 'POST' && $path === '/webhook' => $this->replaceWebhook(token: $token, body: $body),
            default => self::refusal(404),
        };
    }

    /** @return array{int, array<string, mixed>} */
    private function create(string $account, array $body): array
    {
        $currency = $body['currency_code'] ?? null;
        $amount = $body['amount'] ?? null;

        if (array_diff(array_keys($body), self::INTENT_FIELDS) !== [] || !in_array($currency, self::CURRENCIES, true) || !is_int($amount) || $amount < 1
            || ($currency === 'AED' && $amount < 200) || (in_array($currency, self::THREE_DECIMALS, true) && $amount % 10 !== 0)) {
            return self::refusal(400);
        }

        $id = (string) Str::uuid();
        $this->owners[$id] = $account;
        $this->intents[$id] = [
            'id' => $id,
            'account_id' => $account,
            'amount' => $amount,
            'tip_amount' => 0,
            'vat_amount' => 0,
            'currency_code' => $currency,
            'created_at' => '1798761600000',
            'status' => 'requires_payment_instrument',
            'operation_id' => (string) Str::uuid(),
            'settled' => ['amount' => intdiv($amount * (self::MADE_UP_RATES[$currency] ?? 100), 100), 'tip_amount' => 0, 'vat_amount' => 0, 'currency_code' => 'AED'],
            'message' => $body['message'] ?? null,
            'redirect_url' => 'https://' . $this->pageHost . '/payment_intent/' . $id,
            'embedded_url' => 'https://' . $this->pageHost . '/embedded/payment_intent/' . $id,
            'success_url' => $body['success_url'] ?? null,
            'cancel_url' => $body['cancel_url'] ?? null,
            'allow_tips' => $body['allow_tips'] ?? false,
        ];

        return [201, $this->intents[$id]];
    }

    /** @return array{int, array<string, mixed>} */
    private function giveBack(string $account, array $body): array
    {
        $payment = $this->intents[$body['payment_intent_id'] ?? ''] ?? null;
        $id = $body['id'] ?? '';
        $already = array_sum(array_column(array_filter($this->refunds, static fn (array $refund): bool => $refund['payment_intent_id'] === ($payment['id'] ?? null) && $refund['status'] !== 'failed'), 'amount'));

        if (array_diff(array_keys($body), self::REFUND_FIELDS) !== [] || !Str::isUuid($id) || isset($this->refunds[$id]) || $payment === null || $this->owners[$payment['id']] !== $account
            || $payment['status'] !== 'completed' || $already + ($body['amount'] ?? $payment['amount']) > $payment['amount']) {
            return self::refusal(400);
        }

        $this->refunds[$id] = [
            'id' => $id,
            'payment_intent_id' => $payment['id'],
            'amount' => $body['amount'] ?? $payment['amount'],
            'currency_code' => $body['currency_code'] ?? $payment['currency_code'],
            'status' => 'pending',
            'created_at' => '1798761600000',
        ];

        $this->owners[$id] = $account;

        return $this->shown(rows: $this->refunds, id: $id, account: $account);
    }

    /** @return array{int, array<string, mixed>} */
    private function shown(array $rows, string $id, string $account): array
    {
        return isset($rows[$id]) && $this->owners[$id] === $account ? [200, $rows[$id]] : self::refusal(404);
    }

    /** The one address of an account is written over, whoever put the old one there. */
    private function replaceWebhook(string $token, array $body): array
    {
        $this->accounts[$token]['webhook'] = ['url' => $body['url'], 'secret' => $body['secret'] ?? null];

        return [200, ['success' => true]];
    }

    /** @return array{int, array<string, mixed>} */
    private static function refusal(int $status): array
    {
        return [$status, ['message' => 'Turned down', 'code' => (string) $status]];
    }

    private static function error(int $status): mixed
    {
        [$status, $body] = self::refusal($status);

        return Http::response($body, $status);
    }
}
