<?php

namespace Tests\Support\Payments;

use App\Services\Payments\Kashier\KashierSignature;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Answers as the documentation of Kashier says it does (read on 2027-01-01) and is not Kashier: what passes here has been verified with nobody.
 *
 * Made up, because nothing official was found: the field of the QR ({@see QR_AT}), that CANCEL ends an open InstaPay collection and how it answers, the
 * name of the method in an order that was not paid by card or Basata, and that the page refuses what its account does not have.
 */
final class SimulatedKashier
{
    public const QR_AT = 'response.paymentMethod.instapay.madeUpQr';

    /** @var array<string, array{secret: string, payment: string, mode: string}> by merchant */
    private array $merchants = [];

    /** @var array<string, array<string, mixed>> by the number Kashier gives an order */
    public array $orders = [];

    /** @var array<string, array<string, mixed>> by the number of the page */
    public array $sessions = [];

    /** @var list<array{method: string, host: string, path: string, query: array<string, string>, body: array<string, mixed>, headers: array<string, string>}> */
    public array $asked = [];

    /** Whether CANCEL is taken. */
    public bool $ends = true;

    /** Whether the answer to GENERATE_QR carries the QR. */
    public bool $tellsTheQr = true;

    /** A code of its table that the next request for money or refund is refused with. */
    public ?string $refusesWith = null;

    /** Done once, while the next request is with Kashier. */
    public ?Closure $meanwhile = null;

    private ?string $loses = null;

    private int $next = 1000;

    public static function open(): self
    {
        $kashier = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $kashier->answer(sent: $sent));

        return $kashier;
    }

    public function merchant(string $id, string $secret, string $payment, string $mode = 'test'): void
    {
        $this->merchants[$id] = compact('secret', 'payment', 'mode');
    }

    /** The next call of this method and path is carried out and its answer never arrives. */
    public function loseTheAnswerTo(string $operation): void
    {
        $this->loses = $operation;
    }

    /** @return list<string> what was asked for, in one word each */
    public function operations(): array
    {
        return array_map(static fn (array $one): string => $one['body']['apiOperation'] ?? $one['method'] . ' ' . preg_replace('#[0-9a-f\-]{36}#', '*', $one['path']), $this->asked);
    }

    /** The customer pays what was asked for. On a page this opens an order, as each try there does. @param array<string, mixed> $as */
    public function pay(string $ourReference, array $as = [], string $method = 'card'): string
    {
        $id = $this->openOrderOf($ourReference) ?? $this->orderFromThePage(reference: $ourReference, method: $method);
        $amount = $this->orders[$id]['order']['amount'];
        $this->change($id, array_replace(['status' => 'CAPTURED', 'totalCapturedAmount' => $amount], $as));
        $this->transaction(order: $id, operation: 'pay', status: 'SUCCESS', amount: $amount, code: '00');
        $this->sessionOf($ourReference, 'PAID');

        return $id;
    }

    /** One try that takes nothing. A page stays open after it, a request without a page is over. */
    public function decline(string $ourReference, string $code = '05'): string
    {
        $id = $this->openOrderOf($ourReference) ?? $this->orderFromThePage(reference: $ourReference, method: 'card');
        $this->change($id, ['status' => 'FAILED']);
        $this->transaction(order: $id, operation: 'pay', status: 'FAILURE', amount: $this->orders[$id]['order']['amount'], code: $code);

        return $id;
    }

    /** @param array<string, mixed> $as */
    public function change(string $order, array $as): void
    {
        $this->orders[$order] = array_replace($this->orders[$order], $as);
    }

    public function sessionOf(string $ourReference, ?string $becomes = null): ?string
    {
        foreach ($this->sessions as $id => $session) {
            if ($session['order'] === $ourReference) {
                $this->sessions[$id]['status'] = $becomes ?? $session['status'];

                return $id;
            }
        }

        return null;
    }

    /**
     * What Kashier tells of the last transaction of an order, and the signature beside it.
     *
     * @param array<string, mixed> $as what is changed after it was signed
     * @return array{0: string, 1: string} the body and the header
     */
    public function notification(string $order, array $as = [], ?string $signedWith = null, string $event = 'pay', ?int $transaction = null): array
    {
        $told = $this->orders[$order];
        $last = $transaction === null ? end($told['transactions']) : $told['transactions'][$transaction];
        $signed = ['amount', 'channel', 'currency', 'kashierOrderId', 'merchantOrderId', 'method', 'orderReference', 'status', 'transactionId', 'transactionResponseCode'];
        $data = [
            'merchantOrderId' => $told['merchantOrderId'], 'kashierOrderId' => $order, 'orderReference' => $told['orderReference'],
            'transactionId' => $last['transactionId'], 'status' => $last['status'], 'method' => $told['method'], 'amount' => $last['amount'],
            'currency' => $last['currency'], 'transactionResponseCode' => $last['transactionResponseCode'], 'channel' => 'online | e-commerce', 'signatureKeys' => $signed,
        ];
        $text = implode('&', array_map(static fn (string $name): string => $name . '=' . rawurlencode((string) $data[$name]), $signed));

        return [
            json_encode(['event' => $event, 'data' => array_replace($data, $as)]),
            hash_hmac('sha256', $text, $signedWith ?? $this->merchants[$told['merchantId']]['payment']),
        ];
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        parse_str($address['query'] ?? '', $query);
        $body = json_decode($sent->body(), true) ?: [];
        $headers = ['authorization' => $sent->header('Authorization')[0] ?? '', 'api-key' => $sent->header('api-key')[0] ?? '', 'hash' => $sent->header('Kashier-Hash')[0] ?? ''];
        [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
        $meanwhile?->__invoke();
        $this->asked[] = ['method' => $sent->method(), 'host' => $address['host'], 'path' => $address['path'], 'query' => $query, 'body' => $body, 'headers' => $headers];
        $mode = str_starts_with($address['host'], 'test-') ? 'test' : 'live';
        $isApi = str_ends_with($address['host'], 'api.kashier.io');
        $merchant = $this->merchantOf(secret: $headers['authorization'], mode: $mode);
        $route = $sent->method() . ' ' . ($isApi ? 'api' : 'fep') . preg_replace('#/(sessions|orders)/[^/]+#', '/$1/*', $address['path']);

        $answer = match (true) {
            $route === 'POST fep/v3/orders' => $this->askForMoney(body: $body, hash: $headers['hash'], written: $sent->body(), mode: $mode),
            $route === 'PUT fep/v3/orders/*' && ($body['apiOperation'] ?? '') === 'RECONCILE_WALLET' => $this->askTheWallet(order: basename($address['path'])),
            $merchant === null => Http::response(['message' => 'Unauthorized'], 401),
            $route === 'POST api/v3/payment/sessions' => $this->makeSession(merchant: $merchant, body: $body, paymentKey: $headers['api-key']),
            $route === 'GET api/v3/payment/sessions/*/payment' => $this->tellSession(merchant: $merchant, id: explode('/', $address['path'])[4]),
            $route === 'GET api/v3/payment/orders' => $this->find(merchant: $merchant, search: $query['search'] ?? ''),
            $route === 'PUT fep/v3/orders/*' => $this->operate(merchant: $merchant, order: basename($address['path']), body: $body),
            default => Http::response(['message' => 'Not found'], 404),
        };

        if ($this->loses !== null && $this->loses === ($body['apiOperation'] ?? $route)) {
            $this->loses = null;

            throw new ConnectionException('cut');
        }

        return $answer;
    }

    private function merchantOf(string $secret, string $mode): ?string
    {
        foreach ($this->merchants as $id => $merchant) {
            if ($merchant['secret'] === $secret && $merchant['mode'] === $mode) {
                return $id;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $body */
    private function askForMoney(array $body, string $hash, string $written, string $mode): mixed
    {
        $merchant = $this->merchants[$body['merchantId'] ?? ''] ?? null;
        // The digits of the amount as they were sent are what was signed.
        preg_match('/"amount":([0-9.]+)/', $written, $digits);
        $isSigned = $merchant !== null && $merchant['mode'] === $mode && $hash === KashierSignature::ofAnOrder(
            merchant: $body['merchantId'], reference: $body['order']['reference'] ?? '', amount: $digits[1] ?? '', currency: $body['order']['currency'] ?? '', paymentKey: $merchant['payment'],
        );
        $operation = $body['apiOperation'] . ' ' . strtolower($body['paymentMethod']['type'] ?? '');
        $instapay = $body['paymentMethod']['instapay'] ?? [];
        $code = $this->refusesWith;
        $this->refusesWith = null;

        return match (true) {
            !$isSigned => Http::response(['error' => ['cause' => 'Invalid hash'], 'messages' => ['en' => 'Forbidden request', 'ar' => ''], 'status' => 'FAILURE'], 400),
            $code !== null => $this->refused(code: $code),
            $this->openOrderOf($body['order']['reference'], any: true) !== null => $this->refused(code: '20909'),
            str_ends_with($operation, ' instapay') && ($instapay['validity'] ?? '') === '' => $this->refused(code: '20102'),
            $operation === 'GENERATE_QR instapay' => $this->made(body: $body, method: 'instapay', more: $this->tellsTheQr ? ['instapay' => ['madeUpQr' => 'made-up-qr-of-' . $body['order']['reference']]] : []),
            $operation === 'INITIATE_R2P instapay' => ($instapay['payerAddress'] ?? '') === 'nobody@instapay' ? $this->refused(code: '20101') : $this->made(body: $body, method: 'instapay'),
            $operation === 'INITIATE_R2P wallet' => isset($body['reconciliation']['webhookUrl'], $body['customer']['mobilePhone']) ? $this->made(body: $body, method: 'wallet') : Http::response(['message' => 'missing'], 400),
            $operation === 'GENERATE_CODE basata' => isset($body['reconciliation']['webhookUrl'], $body['reconciliation']['merchantRedirect'], $body['paymentMethod']['basata']['mobileNumber'])
                ? $this->made(body: $body, method: 'basata', more: ['basata' => ['referenceCode' => '77001234', 'expireAt' => '2027-01-02T13:05:45.007Z']])
                : Http::response(['message' => 'missing'], 400),
            default => Http::response(['message' => 'not simulated'], 400),
        };
    }

    private function refused(string $code): mixed
    {
        return Http::response(['response' => ['result' => 'FAILURE', 'status' => 'FAILURE', 'transactionResponseCode' => $code], 'status' => 'FAILURE'], 400);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $more
     */
    private function made(array $body, string $method, array $more = []): mixed
    {
        $id = $this->newOrder(merchant: $body['merchantId'], reference: $body['order']['reference'], amount: $body['order']['amount'], currency: $body['order']['currency'], method: $method);

        return Http::response([
            'response' => [
                'apiOperation' => $body['apiOperation'], 'operation' => strtolower($body['apiOperation']), 'result' => 'SUCCESS', 'status' => 'SUCCESS',
                'paymentMethod' => ['type' => $body['paymentMethod']['type']] + $more,
                'merchantId' => $body['merchantId'],
                'order' => ['amount' => $body['order']['amount'], 'currency' => $body['order']['currency'], 'systemOrderId' => $id, 'reference' => $body['order']['reference']],
                'transactionId' => 'TX-' . $this->next++,
                'transactionResponseCode' => '00',
            ],
            'status' => 'SUCCESS',
        ]);
    }

    private function newOrder(string $merchant, string $reference, int|float $amount, string $currency, string $method): string
    {
        $id = (string) Str::uuid();
        $this->orders[$id] = [
            'order' => ['amount' => $amount, 'currency' => $currency], 'status' => 'INITIATED', 'merchantId' => $merchant, 'orderId' => $id, 'merchantOrderId' => $reference,
            'orderReference' => 'TEST-ORD-' . $this->next++, 'totalRefundedAmount' => 0, 'totalCapturedAmount' => 0, 'totalAuthorizedAmount' => 0, 'method' => $method, 'transactions' => [],
        ];

        return $id;
    }

    private function orderFromThePage(string $reference, string $method): string
    {
        $session = $this->sessions[$this->sessionOf($reference)];

        return $this->newOrder(merchant: $session['merchant'], reference: $reference, amount: json_decode($session['amount']), currency: $session['currency'], method: $method);
    }

    private function openOrderOf(string $reference, bool $any = false): ?string
    {
        foreach ($this->orders as $id => $order) {
            if ($order['merchantOrderId'] === $reference && ($any || $order['status'] === 'INITIATED')) {
                return $id;
            }
        }

        return null;
    }

    private function transaction(string $order, string $operation, string $status, int|float $amount, string $code): string
    {
        $id = 'TX-' . $this->next++;
        $this->orders[$order]['transactions'][] = [
            'operation' => $operation, 'transactionId' => $id, 'status' => $status, 'amount' => $amount, 'currency' => $this->orders[$order]['order']['currency'],
            'transactionResponseCode' => $code, 'reconcilation' => 'NA',
        ];

        return $id;
    }

    /** @param array<string, mixed> $body */
    private function makeSession(string $merchant, array $body, string $paymentKey): mixed
    {
        $required = ['expireAt', 'maxFailureAttempts', 'amount', 'currency', 'order', 'merchantId', 'merchantRedirect', 'type', 'display', 'customer'];

        if ($paymentKey !== $this->merchants[$merchant]['payment'] || ($body['merchantId'] ?? null) !== $merchant) {
            return Http::response(['message' => 'Forbidden'], 403);
        }
        if (array_diff($required, array_keys($body)) !== [] || !is_string($body['amount'])) {
            return Http::response(['message' => 'a field is missing'], 400);
        }

        $id = (string) Str::uuid();
        $secret = 'kcs_' . $this->merchants[$merchant]['mode'] . '_made_up';
        $this->sessions[$id] = ['order' => $body['order'], 'merchant' => $merchant, 'amount' => $body['amount'], 'currency' => $body['currency'], 'status' => 'CREATED', 'asked' => $body];

        return Http::response([
            'status' => 'CREATED', 'merchantId' => $merchant, 'expireAt' => $body['expireAt'], 'paymentParams' => $body, 'sessionId' => $id, 'clientSecret' => $secret,
            'sessionUrl' => "https://payments.kashier.io/sessions/{$id}#{$secret}",
        ]);
    }

    private function tellSession(string $merchant, string $id): mixed
    {
        $session = $this->sessions[$id] ?? null;

        return $session === null || $session['merchant'] !== $merchant ? Http::response(['message' => 'Not found'], 404) : Http::response(['message' => 'success', 'data' => [
            'sessionId' => $id, 'status' => $session['status'], 'merchantId' => $merchant, 'merchantOrderId' => $session['order'], 'amount' => $session['amount'],
            'currency' => $session['currency'], 'method' => 'card', 'orderId' => 'NA',
        ]]);
    }

    /** A part of a reference is enough to be found, in any case, as the documentation says. */
    private function find(string $merchant, string $search): mixed
    {
        $found = array_values(array_filter($this->orders, static fn (array $one): bool => $one['merchantId'] === $merchant && stripos($one['merchantOrderId'], $search) !== false));

        return Http::response(['status' => 'SUCCESS', 'message' => 'Orders retrieved successfully', 'data' => array_reverse($found), 'pagination' => ['total' => count($found), 'page' => 1, 'limit' => 20, 'pages' => 1]]);
    }

    private function askTheWallet(string $order): mixed
    {
        return match ($this->orders[$order]['status'] ?? null) {
            'CAPTURED' => Http::response(['response' => ['apiOperation' => 'RECONCILE_WALLET', 'status' => 'SUCCESS'], 'status' => 'SUCCESS']),
            'INITIATED' => $this->refusesWith === null
                ? Http::response(['response' => ['apiOperation' => 'RECONCILE_WALLET', 'status' => 'PENDING'], 'status' => 'PENDING'])
                : Http::response(['response' => ['apiOperation' => 'RECONCILE_WALLET', 'status' => 'FAILURE'], 'status' => 'FAILURE'], 400),
            default => Http::response(['response' => ['apiOperation' => 'RECONCILE_WALLET', 'status' => 'FAILURE'], 'status' => 'FAILURE'], 400),
        };
    }

    /** @param array<string, mixed> $body */
    private function operate(string $merchant, string $order, array $body): mixed
    {
        $known = $this->orders[$order] ?? null;

        if ($known === null || $known['merchantId'] !== $merchant) {
            return Http::response(['message' => 'Not found'], 404);
        }

        return match ($body['apiOperation'] ?? null) {
            'CANCEL' => $this->endOpenOne(order: $order),
            'REFUND' => $this->giveBack(order: $order, amount: $body['transaction']['amount'] ?? $known['order']['amount']),
            default => Http::response(['message' => 'not simulated'], 400),
        };
    }

    private function endOpenOne(string $order): mixed
    {
        if (!$this->ends || $this->orders[$order]['status'] !== 'INITIATED') {
            return $this->refused(code: '20402');
        }
        $this->change($order, ['status' => 'CANCELLED']);

        return Http::response(['response' => ['apiOperation' => 'CANCEL', 'status' => 'CANCELLED'], 'status' => 'SUCCESS']);
    }

    private function giveBack(string $order, int|float $amount): mixed
    {
        $known = $this->orders[$order];
        $code = $this->refusesWith;
        $this->refusesWith = null;
        $given = round($known['totalRefundedAmount'] + $amount, 2);

        if ($code !== null || !in_array($known['status'], ['CAPTURED', 'PARTIALLY_REFUNDED'], true) || $given > $known['totalCapturedAmount']) {
            return $this->refused(code: $code ?? '20301');
        }

        $id = $this->transaction(order: $order, operation: 'refund', status: 'SUCCESS', amount: $amount, code: '00');
        $this->change($order, ['totalRefundedAmount' => $given]);

        return Http::response([
            'response' => ['status' => 'SUCCESS', 'transactionResponseCode' => '00', 'transactionId' => $id, 'amount' => $amount, 'currency' => $known['order']['currency'], 'operation' => 'refund'],
            'status' => 'SUCCESS',
        ]);
    }
}
