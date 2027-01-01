<?php

namespace Tests\Support\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Answers as Fawry's documentation says it does (read on 2027-01-01) and is not Fawry: what passes here has been verified with nobody. Made up, because no
 * page says it: the HTTP status beside a refusal (400), the code for a reference used twice (9999), and that the signature is looked at before the order.
 */
final class SimulatedFawry
{
    public const STAGING = 'https://atfawry.fawrystaging.com';

    public const FEE = 2.0;

    private const PICTURE = 'data:image/PNG;base64,iVBORw0KGgo=';

    /** @var array<string, string> secure key by merchant code */
    private array $merchants = [];

    /** @var array<string, array<string, mixed>> by our reference */
    public array $orders = [];

    /** @var list<array{host: string, path: string, body: array<string, mixed>}> */
    public array $asked = [];

    /** @var array<string, mixed> written over the next answer to a charge */
    public array $answersInstead = [];

    /** @var array<array-key, mixed> what it answers when asked for the plans of the banks */
    public array $plans = [];

    /** Nothing reaches it and nothing is carried out. */
    public bool $isOutOfReach = false;

    private bool $losesTheNextAnswer = false;

    private int $next = 783507916;

    public static function open(): self
    {
        $fawry = new self();
        Http::preventStrayRequests();
        Http::fake(static fn (Sent $sent) => $fawry->answer(sent: $sent));

        return $fawry;
    }

    public function merchant(string $code, string $key): void
    {
        $this->merchants[$code] = $key;
    }

    /** The request is carried out and its answer never arrives. */
    public function loseTheNextAnswer(): void
    {
        $this->losesTheNextAnswer = true;
    }

    public static function referenceOf(string $attemptId): string
    {
        return str_replace('-', '', $attemptId);
    }

    /** What an outlet, a wallet, the app or the page does to an order. @param array<string, mixed> $as */
    public function becomes(string $attemptId, string $status, array $as = []): void
    {
        $reference = self::referenceOf($attemptId);
        $this->orders[$reference] = array_replace($this->orders[$reference], ['orderStatus' => $status], $as);
    }

    /** @param array<string, mixed> $as */
    public function pays(string $attemptId, array $as = []): string
    {
        $this->becomes($attemptId, 'PAID', $as + ['paymentRefrenceNumber' => '369552233', 'paymentTime' => 1676356569911]);

        return (string) $this->orders[self::referenceOf($attemptId)]['number'];
    }

    public function countOf(string $path): int
    {
        return count(array_filter($this->asked, static fn (array $one): bool => str_ends_with($one['path'], $path)));
    }

    /**
     * The body of a notification as it stands now.
     *
     * @param array<string, mixed> $as what is changed after it was signed
     */
    public function notification(string $attemptId, array $as = [], ?string $signedWith = null): string
    {
        $order = $this->orders[self::referenceOf($attemptId)];

        return json_encode(array_replace($this->toldOf(order: $order, key: $signedWith ?? $this->merchants[$order['merchantCode']]), $as), JSON_PRESERVE_ZERO_FRACTION);
    }

    public function delivery(string $attemptId, array $as = [], ?string $signedWith = null): Request
    {
        return Request::create('/told', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $this->notification($attemptId, $as, $signedWith));
    }

    /** @param array<string, mixed> $order @return array<string, mixed> */
    private function toldOf(array $order, string $key): array
    {
        $fields = [
            'requestId' => bin2hex(random_bytes(16)),
            'fawryRefNumber' => '/' . $order['number'],
            'merchantRefNumber' => $order['merchantRefNum'],
            'customerMobile' => '01001234567',
            'customerMail' => 'mona@example.test',
            'paymentAmount' => $order['orderAmount'] + self::FEE,
            'orderAmount' => $order['orderAmount'],
            'fawryFees' => self::FEE,
            'shippingFees' => null,
            'orderStatus' => $order['orderStatus'],
            'paymentMethod' => strtoupper($order['paymentMethod']),
            'orderExpiryDate' => $order['ends'],
            'paymentRefrenceNumber' => null,
            ...array_intersect_key($order, array_flip(['paymentRefrenceNumber', 'paymentTime', 'fawryRefNumber', 'installmentInterestAmount', 'installmentMonths', 'currencyCode'])),
        ];

        return $fields + ['messageSignature' => hash('sha256', $fields['fawryRefNumber'] . $fields['merchantRefNumber'] . sprintf('%.2F', $fields['paymentAmount'])
            . sprintf('%.2F', $fields['orderAmount']) . $fields['orderStatus'] . $fields['paymentMethod'] . ($fields['paymentRefrenceNumber'] ?? '') . $key)];
    }

    private function answer(Sent $sent): mixed
    {
        if ($this->isOutOfReach) {
            throw new ConnectionException('out of reach');
        }
        $address = parse_url($sent->url());
        parse_str($address['query'] ?? '', $query);
        $body = $sent->method() === 'GET' ? $query : $sent->data();
        $this->asked[] = ['host' => $address['scheme'] . '://' . $address['host'], 'path' => $address['path'], 'body' => $body];

        $answer = match ($address['path']) {
            '/ECommerceWeb/Fawry/payments/charge' => $this->charge(body: $body, mayBe: ['PayAtFawry', 'MYFAWRY']),
            '/ECommerceWeb/api/payments/charge' => $this->charge(body: $body, mayBe: ['MWALLET']),
            '/fawrypay-api/api/payments/init' => $this->page(body: $body),
            '/ECommerceWeb/Fawry/payments/status/v2' => $this->status(body: $body),
            '/ECommerceWeb/Fawry/payments/refund' => $this->giveBack(body: $body),
            '/ECommerceWeb/api/orders/cancel-unpaid-order' => $this->cancel(body: $body),
            '/ECommerceWeb/api/payment/cancel' => $this->void(body: $body),
            '/ECommerceWeb/api/merchant/installment-plans' => Http::response($this->plans),
            default => Http::response(['code' => '404'], 404),
        };
        if ($this->losesTheNextAnswer) {
            $this->losesTheNextAnswer = false;

            throw new ConnectionException('cut');
        }

        return $answer;
    }


    private function refuses(int $code, string $why): mixed
    {
        return Http::response(['type' => 'ChargeResponse', 'statusCode' => $code, 'statusDescription' => $why], 400);
    }

    /** @param array<string, mixed> $body */
    private function doubts(array $body, string $merchant, string $signed, string $field = 'signature'): mixed
    {
        $key = $this->merchants[$merchant] ?? null;

        return match (true) {
            $key === null => $this->refuses(9901, 'merchant code is blank or invalid'),
            ($body[$field] ?? '') !== hash('sha256', $signed . $key) => $this->refuses(9946, 'Blank or invalid signature'),
            default => null,
        };
    }

    /** @param array<string, mixed> $body @param list<string> $mayBe */
    private function charge(array $body, array $mayBe): mixed
    {
        $amount = sprintf('%.2F', $body['amount']);
        $doubt = $this->doubts($body, $body['merchantCode'], $body['merchantCode'] . $body['merchantRefNum'] . ($body['customerProfileId'] ?? '') . $body['paymentMethod'] . $amount . ($body['debitMobileWalletNo'] ?? ''));
        $missing = array_diff(['customerMobile', 'customerEmail', 'description', 'language', 'chargeItems'], array_keys(array_filter($body)));
        if ($doubt !== null) {
            return $doubt;
        }
        if ($missing !== [] || !in_array($body['paymentMethod'], $mayBe, true) || preg_match('/^01\d{9}$/', $body['customerMobile']) !== 1) {
            return $this->refuses(21004, 'not as the page says: ' . implode(', ', $missing));
        }
        if (isset($this->orders[$body['merchantRefNum']])) {
            return $this->refuses(9999, 'made up: this reference was used');
        }
        $order = $this->keep(body: $body, amount: (float) $amount);

        if (isset($body['debitMobileWalletNo'])) {
            return Http::response(['type' => 'ChargeResponse', 'referenceNumber' => $order['number'], 'merchantRefNumber' => $body['merchantRefNum'], 'statusCode' => 200, 'statusDescription' => 'Operation done successfully']);
        }

        return Http::response(array_replace([
            'type' => 'ChargeResponse',
            'referenceNumber' => ($body['paymentMethod'] === 'PayAtFawry' ? '/' : '') . $order['number'],
            'merchantRefNumber' => $body['merchantRefNum'],
            'orderAmount' => $order['orderAmount'],
            'paymentAmount' => $order['orderAmount'],
            // As the page writes it, for a number nobody has paid.
            'orderStatus' => $body['paymentMethod'] === 'PayAtFawry' ? 'PAID' : 'UNPAID',
            'statusCode' => 200,
            'statusDescription' => 'Operation done successfully',
        ], match ($body['paymentMethod']) {
            'MWALLET' => ['walletQr' => self::PICTURE],
            'MYFAWRY' => ['paymentDeepLink' => 'https://www.myfawry.com/other/fawryPayData?refNumber=' . $order['number'], 'paymentQr' => self::PICTURE, 'expirationTime' => $order['ends']],
            default => [],
        }, $this->answersInstead));
    }

    /** @param array<string, mixed> $body */
    private function page(array $body): mixed
    {
        $items = $body['chargeItems'];
        usort($items, static fn (array $one, array $other): int => strcmp($one['itemId'], $other['itemId']));
        $signed = $body['merchantCode'] . $body['merchantRefNum'] . ($body['customerProfileId'] ?? '') . $body['returnUrl']
            . implode('', array_map(static fn (array $item): string => $item['itemId'] . $item['quantity'] . sprintf('%.2F', $item['price']), $items));
        $doubt = $this->doubts($body, $body['merchantCode'], $signed);
        if ($doubt !== null) {
            return $doubt;
        }
        $this->keep(body: $body, amount: array_sum(array_map(static fn (array $item): float => $item['price'] * $item['quantity'], $items)));

        return Http::response(self::STAGING . '/atfawry/plugin?payment-id=kCk0R85FuTY=&locale=en');
    }

    /** @param array<string, mixed> $body @return array<string, mixed> */
    private function keep(array $body, float $amount): array
    {
        return $this->orders[$body['merchantRefNum']] = [
            ...array_intersect_key($body, array_flip(['merchantCode', 'merchantRefNum', 'paymentMethod'])),
            'number' => (string) $this->next++,
            'orderAmount' => $amount,
            'orderStatus' => 'NEW',
            'ends' => (int) ($body['paymentExpiry'] ?? now()->addDay()->getTimestampMs()),
            'given' => 0.0,
        ];
    }

    /** @param array<string, mixed> $body */
    private function status(array $body): mixed
    {
        $doubt = $this->doubts($body, $body['merchantCode'], $body['merchantCode'] . $body['merchantRefNumber']);
        $order = $this->orders[$body['merchantRefNumber']] ?? null;

        return $doubt ?? ($order === null || $order['merchantCode'] !== $body['merchantCode']
            ? $this->refuses(9938, 'Order not found')
            : Http::response($this->toldOf(order: $order, key: $this->merchants[$order['merchantCode']])));
    }

    /** @param array<string, mixed> $body */
    private function giveBack(array $body): mixed
    {
        $doubt = $this->doubts($body, $body['merchantCode'], $body['merchantCode'] . $body['referenceNumber'] . $body['refundAmount'] . ($body['reason'] ?? ''));
        $reference = $this->byNumber(number: $body['referenceNumber'], merchant: $body['merchantCode']);
        $order = $this->orders[$reference] ?? null;
        $given = ($order['given'] ?? 0) + (float) $body['refundAmount'];

        return match (true) {
            $doubt !== null => $doubt,
            $order === null => $this->refuses(9938, 'Order not found'),
            !in_array($order['orderStatus'], ['PAID', 'PARTIAL_REFUNDED'], true) => $this->refuses(9954, 'Order is not paid'),
            $given > $order['orderAmount'] => $this->refuses(9935, 'Refunded amount greater than paid amount'),
            default => $this->given(reference: $reference, given: $given),
        };
    }

    private function given(string $reference, float $given): mixed
    {
        $this->orders[$reference] = array_replace($this->orders[$reference], ['given' => $given, 'orderStatus' => $given < $this->orders[$reference]['orderAmount'] ? 'PARTIAL_REFUNDED' : 'REFUNDED']);

        return Http::response(['type' => 'ChargeResponse', 'statusCode' => 200, 'statusDescription' => 'Operation done successfully']);
    }

    /** @param array<string, mixed> $body */
    private function cancel(array $body): mixed
    {
        $doubt = $this->doubts($body, $body['merchantAccount'], $body['orderRefNo'] . $body['merchantAccount'] . $body['lang']);
        $reference = $this->byNumber(number: $body['orderRefNo'], merchant: $body['merchantAccount']);
        $status = $this->orders[$reference]['orderStatus'] ?? null;
        $no = static fn (string $code, string $why, int $http = 400): mixed => Http::response(['code' => $code, 'description' => $why, 'reason' => 'BAD_REQUEST'], $http);

        if ($doubt !== null || $status !== 'NEW') {
            return $doubt ?? match ($status) {
                null => $no('9938', 'Order not found', 404),
                'CANCELED' => $no('9984', 'Order is already canceled'),
                default => $no('400', 'Order already paid'),
            };
        }
        $this->orders[$reference]['orderStatus'] = 'CANCELED';

        return Http::response('');
    }

    /** @param array<string, mixed> $body */
    private function void(array $body): mixed
    {
        $doubt = $this->doubts($body, $body['merchantCode'], $body['merchantRefNum'] . $body['merchantCode'], 'requestSignature');
        if ($doubt !== null || ($this->orders[$body['merchantRefNum']]['orderStatus'] ?? null) !== 'AUTHORIZED') {
            return $doubt ?? $this->refuses(9938, 'Order not found');
        }
        $this->orders[$body['merchantRefNum']]['orderStatus'] = 'CANCELLED';

        return Http::response(['type' => 'PaymentCaptureChargeResponse', 'merchantRefNum' => $body['merchantRefNum'], 'orderStatus' => 'CANCELLED', 'statusCode' => 200]);
    }

    private function byNumber(string $number, string $merchant): string
    {
        foreach ($this->orders as $reference => $order) {
            if ($order['number'] === $number && $order['merchantCode'] === $merchant) {
                return (string) $reference;
            }
        }

        return '';
    }
}
