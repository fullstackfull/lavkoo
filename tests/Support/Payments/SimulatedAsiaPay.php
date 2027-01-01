<?php

namespace Tests\Support\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;

/**
 * Answers as asiapay.iq/integration and its sample code say it does (read on 2027-01-01) and is not AsiaPay: what passes here has been verified with nobody.
 *
 * Made up, because nothing official was found: every status but PAY_SUCCESS and REFUND_SUCCESS, the codes of a refusal, that an order number or a refund
 * number is taken once, and that the signature of a notification is the same JWT as that of a request.
 */
final class SimulatedAsiaPay
{
    private const PATH = '/apiaccess/payment/gateway/payment/v1';

    /** @var array<string, array{app: string, key: string, secret: string, signs: string, host: string}> by merchant code */
    private array $merchants = [];

    /** @var array<string, array<string, mixed>> by the number we gave */
    public array $orders = [];

    /** @var array<string, string> refund number => order */
    public array $refunds = [];

    /** @var list<array{host: string, path: string, body: array<string, mixed>, headers: array<string, string>}> */
    public array $asked = [];

    /** Where the page is said to be, in place of its own. */
    public ?string $pageAt = null;

    /** Done once, while the next order is being made. */
    public ?Closure $meanwhile = null;

    private ?string $loses = null;

    private int $next = 1000;

    public static function open(): self
    {
        $asiaPay = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $asiaPay->answer(sent: $sent));

        return $asiaPay;
    }

    public function merchant(string $code, string $app, string $key, string $secret, string $signs, string $host = 'apitest.asiapay.iq:5443'): void
    {
        $this->merchants[$code] = compact('app', 'key', 'secret', 'signs', 'host');
    }

    /** The next call to `token`, `preOrder`, `queryOrder` or `refund` is carried out and its answer never arrives. */
    public function loseTheAnswerTo(string $call): void
    {
        $this->loses = $call;
    }

    public function timesAsked(string $call): int
    {
        return count($this->bodiesOf($call));
    }

    /** @return list<array<string, mixed>> */
    public function bodiesOf(string $call): array
    {
        return array_values(array_map(
            static fn (array $one): array => $one['body'],
            array_filter($this->asked, static fn (array $one): bool => basename($one['path']) === $call),
        ));
    }

    /** @param array<string, mixed> $as what differs from a plain payment */
    public function pay(string $order, array $as = []): string
    {
        $this->orders[$order] = [...$this->orders[$order], 'status' => 'PAY_SUCCESS', 'payment' => 'PO' . $this->next++, 'trans' => 'TR' . $this->next++, ...$as];

        return $this->orders[$order]['payment'];
    }

    /** @param array<string, mixed> $as what differs from a true one, before it is signed */
    public function notification(string $order, array $as = [], ?string $signedWith = null): string
    {
        $told = $this->orders[$order];
        $body = [
            'notify_url' => $told['notify_url'], 'appid' => $this->merchants[$told['merchant']]['app'], 'notify_time' => '1767261600000', 'merch_code' => $told['merchant'],
            'merch_order_id' => $order, 'payment_order_id' => $told['payment'] ?? 'PO0', 'total_amount' => $told['amount'] . '0', 'trans_currency' => $told['currency'],
            'trade_status' => 'Completed', 'trans_end_time' => '1767261600000', 'trans_id' => $told['trans'] ?? 'TR0', ...$as,
        ];

        return json_encode([...$body, 'sign' => $this->signed(content: $body, key: $signedWith ?? $this->merchants[$told['merchant']]['signs']), 'sign_type' => 'JWTSecret']);
    }

    /** @param array<string, mixed> $content */
    public function signed(array $content, string $key): string
    {
        $part = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        $text = $part('{"alg":"HS256"}') . '.' . $part(json_encode($content));

        return $text . '.' . $part(hash_hmac('sha256', $text, $key, true));
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        $body = json_decode($sent->body(), true) ?: [];
        $host = $address['host'] . (isset($address['port']) ? ':' . $address['port'] : '');
        $headers = ['app' => $sent->header('X-APP-Key')[0] ?? '', 'token' => $sent->header('Authorization')[0] ?? ''];
        $this->asked[] = ['host' => $host, 'path' => $address['path'], 'body' => $body, 'headers' => $headers];
        $call = basename($address['path']);
        if ($call === 'preOrder') {
            [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
            $meanwhile?->__invoke();
        }
        $merchant = $this->merchantAt(host: $host, key: $headers['app']);

        $answer = match (true) {
            $merchant === null || !str_starts_with($address['path'], self::PATH) => Http::response(['errorCode' => '404'], 404),
            $address['path'] === self::PATH . '/token' => $this->token(merchant: $merchant, body: $body),
            $headers['token'] !== 'Bearer token-of-' . $merchant => Http::response(['errorCode' => '401'], 401),
            !$this->isSigned(merchant: $merchant, body: $body) => $this->declined(why: 'signature'),
            default => match ($call . ' ' . $body['method']) {
                'preOrder payment.preorder' => $this->makeOrder(merchant: $merchant, asked: $body['biz_content'], host: $host),
                'queryOrder payment.queryorder' => $this->tell(merchant: $merchant, asked: $body['biz_content']),
                'refund payment.refund' => $this->giveBack(merchant: $merchant, asked: $body['biz_content']),
                default => Http::response(['errorCode' => '404'], 404),
            },
        };
        if ($this->loses === $call) {
            $this->loses = null;

            throw new ConnectionException('cut');
        }

        return $answer;
    }

    private function merchantAt(string $host, string $key): ?string
    {
        foreach ($this->merchants as $code => $merchant) {
            if ($merchant['host'] === $host && $merchant['key'] === $key) {
                return $code;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $body */
    private function token(string $merchant, array $body): mixed
    {
        return $body === ['appSecret' => $this->merchants[$merchant]['secret']]
            ? Http::response(['token' => 'Bearer token-of-' . $merchant, 'effectiveDate' => '20270101100000', 'expirationDate' => '20270101110000'])
            : Http::response(['errorCode' => '401'], 401);
    }

    /** @param array<string, mixed> $body */
    private function isSigned(string $merchant, array $body): bool
    {
        $sign = $body['sign'] ?? '';
        unset($body['sign']);
        [$head, $content, $proof] = [...explode('.', $sign), '', '', ''];
        $read = static fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'));

        return hash_equals(hash_hmac('sha256', $head . '.' . $content, $this->merchants[$merchant]['signs'], true), $read($proof))
            && json_decode($read($content), true) === $body
            && ($body['biz_content']['merch_code'] ?? null) === $merchant
            && ($body['biz_content']['appid'] ?? null) === $this->merchants[$merchant]['app'];
    }

    /** @param array<string, string> $asked */
    private function makeOrder(string $merchant, array $asked, string $host): mixed
    {
        $needed = ['business_type', 'merch_order_id', 'redirect_url', 'notify_url', 'timeout_express', 'title', 'total_amount', 'trade_type', 'trans_currency'];
        $order = $asked['merch_order_id'] ?? '';
        if (array_diff($needed, array_keys($asked)) !== [] || isset($this->orders[$order]) || preg_match('/^\d+\.\d{2}$/', $asked['total_amount']) !== 1) {
            return $this->declined(why: 'order');
        }
        $prepay = 'PRE' . $this->next++;
        $this->orders[$order] = ['merchant' => $merchant, 'amount' => $asked['total_amount'], 'currency' => $asked['trans_currency'], 'notify_url' => $asked['notify_url'], 'status' => 'WAIT_PAY', 'asked' => $asked];

        return $this->done([
            'merch_order_id' => $order, 'prepay_id' => $prepay,
            'redirect_url' => $this->pageAt ?? 'https://' . $host . '/payment/web/paygate?prepay_id=' . $prepay,
        ]);
    }

    /** @param array<string, string> $asked */
    private function tell(string $merchant, array $asked): mixed
    {
        $order = $this->orders[$asked['merch_order_id']] ?? null;

        return $order === null || $order['merchant'] !== $merchant ? $this->declined(why: 'no such order') : $this->done(array_filter([
            'merch_order_id' => $order['tells'] ?? $asked['merch_order_id'], 'order_status' => $order['status'], 'trans_currency' => $order['currency'],
            // Three decimals, where the request had two.
            'total_amount' => $order['amount'] . '0', 'trans_id' => $order['trans'] ?? null, 'trans_time' => '1767261600000', 'payment_order_id' => $order['payment'] ?? null,
        ]));
    }

    /** @param array<string, string> $asked */
    private function giveBack(string $merchant, array $asked): mixed
    {
        $number = $asked['merch_order_id'];
        $order = $this->orders[$number] ?? null;
        if ($order === null || $order['merchant'] !== $merchant || $order['status'] !== 'PAY_SUCCESS' || isset($this->refunds[$asked['refund_request_no']]) || ($asked['refund_reason'] ?? '') === '') {
            return $this->declined(why: 'refund');
        }
        $this->refunds[$asked['refund_request_no']] = $number;
        $this->orders[$number]['status'] = 'REFUNDED_MADE_UP';

        return $this->done([
            'merch_order_id' => $number, 'trans_order_id' => $order['trans'], 'refund_order_id' => 'RF' . $this->next++, 'refund_amount' => $order['amount'] . '0',
            'refund_currency' => $order['currency'], 'refund_status' => $order['refund_says'] ?? 'REFUND_SUCCESS', 'refund_time' => '1767261600000',
        ]);
    }

    /** @param array<string, mixed> $content */
    private function done(array $content): mixed
    {
        return Http::response(['result' => 'SUCCESS', 'code' => '0', 'msg' => 'success', 'nonce_str' => 'n', 'sign' => 's', 'sign_type' => 'JWTSecret', 'biz_content' => $content]);
    }

    private function declined(string $why): mixed
    {
        return Http::response(['result' => 'FAIL', 'code' => '60200001', 'msg' => $why]);
    }
}
