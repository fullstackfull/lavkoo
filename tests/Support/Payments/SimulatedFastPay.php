<?php

namespace Tests\Support\Payments;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;

/**
 * Answers as the requests FastPay publishes say it does (read on 2027-01-01) and is not FastPay: what passes here has been verified with nobody.
 *
 * Made up, because nothing official was found: the address of its service, that an order nobody paid yet answers 404 like one it never saw, that an order
 * number is taken once, and every word of `status` but Success.
 */
final class SimulatedFastPay
{
    public const ADDRESS = 'https://staging-api.fast-pay.iq';

    public const LIVE_ADDRESS = 'https://api.fast-pay.iq';

    /** @var array<string, array{password: string, refund: string}> by store */
    private array $stores = [];

    /** @var array<string, array<string, mixed>> what each store was asked to collect, by our order number */
    public array $orders = [];

    /** @var array<string, array<string, mixed>> what was paid, by our order number */
    public array $paid = [];

    /** @var array<string, int> dinars given back, by our order number */
    public array $givenBack = [];

    /** @var list<array{host: string, what: string, body: array<string, mixed>}> */
    public array $asked = [];

    /** The address of the page the next order is given. */
    public ?string $page = null;

    /** Whether a refund it took is also told as done by its validation. */
    public bool $tellsTheRefund = true;

    /** Done once, while the next request is with FastPay. */
    public ?Closure $meanwhile = null;

    private ?string $loses = null;

    private ?string $fails = null;

    private int $next = 1000;

    public static function open(): self
    {
        $fastPay = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $fastPay->answer(sent: $sent));

        return $fastPay;
    }

    public function store(string $id, string $password, string $refund): void
    {
        $this->stores[$id] = compact('password', 'refund');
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

    /** The customer pays on its page. @param array<string, mixed> $as */
    public function pay(string $order, array $as = []): string
    {
        $transaction = 'FP-' . $this->next++;
        $this->paid[$order] = array_replace([
            'gw_transaction_id' => $transaction,
            'merchant_order_id' => $order,
            'received_amount' => $this->orders[$order]['bill_amount'] . '.00',
            'currency' => $this->orders[$order]['currency'],
            'customer_name' => 'Mona Said',
            'customer_mobile_number' => '+9647501234567',
            'at' => '2027-01-02 10:00:00',
            'transaction_id' => $transaction,
            'order_id' => $order,
            'customer_account_no' => '+9647501234567',
            'status' => 'Success',
            'received_at' => '2027-01-02 10:00:00',
        ], $as);

        return $transaction;
    }

    /** What it posts after a payment. @param array<string, mixed> $as what somebody changed in it @return array<string, mixed> */
    public function notification(string $order, array $as = []): array
    {
        return array_replace($this->paid[$order] ?? ['merchant_order_id' => $order, 'status' => 'Success', 'received_amount' => '1.00', 'currency' => 'IQD'], $as);
    }

    private function answer(Sent $sent): mixed
    {
        $address = parse_url($sent->url());
        $body = json_decode($sent->body(), true) ?: [];
        $what = str_replace('/api/v1/public/pgw/payment/', '', $address['path']);
        [$meanwhile, $this->meanwhile] = [$this->meanwhile, null];
        $meanwhile?->__invoke();
        $this->asked[] = ['host' => $address['host'], 'what' => $what, 'body' => $body];
        if ($this->fails === $what) {
            $this->fails = null;

            return Http::response('<html>Bad gateway</html>', 502);
        }
        $store = $this->stores[$body['store_id'] ?? ''] ?? null;

        $answer = match (true) {
            $sent->method() !== 'POST' => Http::response(['message' => 'Not found'], 404),
            $store === null || $store['password'] !== ($body['store_password'] ?? null) => self::said(422, ['Sorry! The Store ID and Store Password combination is wrong.']),
            $what === 'initiation' => $this->begin(body: $body),
            $what === 'validate' => $this->validate(body: $body),
            $what === 'refund' => $this->giveBack(body: $body, secret: $store['refund']),
            $what === 'refund/validation' => $this->validateRefund(body: $body),
            default => Http::response(['message' => 'Not found'], 404),
        };
        if ($this->loses === $what) {
            $this->loses = null;

            throw new ConnectionException('cut');
        }

        return $answer;
    }

    /** @param array<string, mixed> $body */
    private function begin(array $body): mixed
    {
        $wrong = match (true) {
            preg_match('/^[a-zA-Z0-9]{8,32}$/D', $body['order_id'] ?? '') !== 1 => 'The order id must be alphanumeric, 8 to 32.',
            !is_int($body['bill_amount'] ?? null) => 'The bill amount must be an integer.',
            ($body['currency'] ?? '') !== 'IQD' => 'The currency must be IQD.',
            !is_string($body['cart'] ?? null) || array_sum(array_column(json_decode($body['cart'], true) ?: [], 'sub_total')) !== $body['bill_amount'] => 'The cart is wrong.',
            array_filter([$body['success_url'] ?? '', $body['cancel_url'] ?? '', $body['callback_url'] ?? '']) === [] => 'An address is missing.',
            isset($this->orders[$body['order_id']]) => 'The order id has been taken.',
            default => null,
        };
        if ($wrong !== null) {
            return self::said(422, [$wrong]);
        }
        $this->orders[$body['order_id']] = $body;

        return self::said(200, [], ['redirect_uri' => $this->page ?? 'https://staging-pgw.fast-pay.iq/pay?token=made-up-' . $body['order_id']]);
    }

    /** @param array<string, mixed> $body */
    private function validate(array $body): mixed
    {
        $order = $body['order_id'] ?? '';
        $isOfTheStore = ($this->orders[$order]['store_id'] ?? null) === $body['store_id'];

        return $isOfTheStore && isset($this->paid[$order])
            ? self::said(200, [], $this->paid[$order])
            : self::said(404, ['Sorry! No transaction has been found against your Order ID.']);
    }

    /** @param array<string, mixed> $body */
    private function giveBack(array $body, string $secret): mixed
    {
        $order = $body['order_id'] ?? '';
        $paid = $this->paid[$order] ?? null;
        $wrong = match (true) {
            ($body['refund_secret_key'] ?? null) !== $secret => 'Invalid secret key given.',
            $paid === null => 'The order is not found.',
            isset($this->givenBack[$order]) => 'The transaction is already refunded',
            !is_int($body['amount'] ?? null) || $body['amount'] > (float) $paid['received_amount'] => 'Refund amount can not be greater than transaction amount!',
            ($body['msisdn'] ?? '') !== $paid['customer_mobile_number'] => 'The recipient is not found.',
            default => null,
        };
        if ($wrong !== null) {
            return self::said(422, [$wrong]);
        }
        $this->givenBack[$order] = $body['amount'];

        return self::said(200, ['messages.successfully_refund'], ['summary' => [
            'recipient' => ['name' => 'Mona Said', 'mobile_number' => $body['msisdn'], 'avatar' => ''],
            'invoice_id' => 'INV-' . $this->next++,
        ]]);
    }

    /** @param array<string, mixed> $body */
    private function validateRefund(array $body): mixed
    {
        $order = $body['order_id'] ?? '';

        return isset($this->paid[$order])
            ? self::said(200, [], ['order_id' => $order, 'refund_status' => isset($this->givenBack[$order]) && $this->tellsTheRefund, 'status_checked_at' => '2027-01-02 11:00:00'])
            : self::said(404, ['Sorry! No transaction has been found against your Order ID.']);
    }

    /**
     * @param list<string> $messages
     * @param array<string, mixed>|null $data
     */
    private static function said(int $code, array $messages, ?array $data = null): mixed
    {
        return Http::response(['code' => $code, 'messages' => $messages, 'data' => $data]);
    }
}
