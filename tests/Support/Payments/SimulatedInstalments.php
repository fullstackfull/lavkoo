<?php

namespace Tests\Support\Payments;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Simulators, and not the providers: deema, Madfu and Taly answering as their own pages write it (docs.deema.me, madfuapis.readme.io, docs.taly.io, read
 * 2027-01-01). Each knows one merchant of the test environment; anybody else is a stranger.
 */
final class SimulatedInstalments
{
    public const DEEMA = ['api_key' => 'deema-test-key', 'signature_header' => 'x-shop-signature'];

    public const MADFU = ['api_key' => 'mf-key', 'app_code' => 'mf-app', 'platform_type_id' => '5', 'authorization' => 'Basic mf', 'username' => 'shop', 'api_password' => 'mf-word'];

    public const TALY = ['client_id' => 'shop-api', 'client_secret' => 'ty-client', 'username' => 'shop', 'api_password' => 'ty-word', 'webhook_secret' => 'ty-signs'];

    /** @var array<string, array<string, mixed>> what each holds, by our reference */
    public array $orders = [];

    /** @var list<array{method: string, url: string, body: array<string, mixed>}> */
    public array $asked = [];

    public bool $losesTheNextAnswer = false;

    public function answers(Request $request): ?PromiseInterface
    {
        $host = (string) parse_url($request->url(), PHP_URL_HOST);
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $answer = match ($host) {
            'sandbox-api.deema.me' => $this->deema($request, Str::after($path, '/api/merchant/v1')),
            'api.staging.madfu.com.sa', 'checkout-staging.madfu.com.sa' => $this->madfu($request, $host, $path),
            'api.dev-taly.io' => $this->taly($request, $path),
            default => null,
        };
        if ($answer === null) {
            return null;
        }
        $this->asked[] = ['method' => $request->method(), 'url' => $request->url(), 'body' => $request->data()];
        if ($this->losesTheNextAnswer && $request->method() !== 'GET' && !Str::contains($path, ['token', 'sign-in'])) {
            $this->losesTheNextAnswer = false;

            return Http::response('', 504);
        }

        return Http::response($answer[1], $answer[0]);
    }

    public function becomes(string $ours, string $state): void
    {
        $this->orders[$ours]['state'] = $state;
    }

    /** @return list<array{method: string, url: string, body: array<string, mixed>}> */
    public function askedFor(string $words): array
    {
        return array_values(array_filter($this->asked, static fn (array $one): bool => str_contains($one['url'], $words)));
    }

    /** @return array{int, array<string, mixed>} */
    private function deema(Request $request, string $path): array
    {
        if (($request->header('Authorization')[0] ?? '') !== 'Basic ' . self::DEEMA['api_key']) {
            return [401, ['error' => 'Unauthenticated']];
        }
        $steps = explode('/', trim($path, '/'));
        if ($path === '/purchase') {
            if ($request['amount'] < 1) {
                return [400, ['message' => "The purchase amount is not within the merchant's credit limit range.", 'data' => ['error_code' => 115]]];
            }
            $reference = (string) Str::uuid();
            $this->orders[$request['merchant_order_id']] = ['reference' => $reference, 'amount' => $request['amount'], 'currency' => $request['currency_code'], 'state' => 'pending', 'refunded' => 0];

            return [200, ['message' => 'Purchase created successfully', 'data' => ['order_reference' => $reference, 'purchase_id' => 7, 'order_status' => 'pending', 'redirect_link' => "https://sandbox-pay.deema.me/?order_reference={$reference}"]]];
        }
        $ours = isset($this->orders[$steps[1]]) ? $steps[1] : array_search($steps[1], array_map(static fn (array $one): string => $one['reference'], $this->orders), true);
        if ($ours === false) {
            return [404, ['message' => 'Purchase not found', 'data' => null]];
        }
        $order = &$this->orders[$ours];
        if (($steps[2] ?? '') === 'cancel-order') {
            if ($order['state'] !== 'pending') {
                return [404, ['message' => 'Order not found', 'data' => null]];
            }
            $order['state'] = 'payment_cancelled';

            return [200, ['message' => 'Order cancelled successfully', 'data' => ['order_reference' => $order['reference'], 'purchase_id' => 7, 'status' => 'payment_cancelled']]];
        }
        if ($steps[0] === 'order') {
            if ($order['refunded'] + $request['amount'] > $order['amount']) {
                return [400, ['message' => 'Refund amount must be less than the total purchase amount', 'data' => null]];
            }
            $order['refunded'] += $request['amount'];
            $order['state'] = $order['refunded'] >= $order['amount'] ? 'fully_refunded' : 'partially_refunded';

            return [200, ['message' => 'Refund released', 'data' => ['order_reference' => $order['reference'], 'order_status' => $order['state'], 'refunded_amount' => $order['refunded']], 'success' => true]];
        }

        return [200, ['message' => 'Fetch order by reference', 'data' => [
            'order_reference' => $order['reference'], 'merchant_order_id' => $ours, 'status' => $order['state'], 'amount' => $order['amount'], 'currency_code' => $order['currency'],
        ]]];
    }

    /** @return array{int, mixed} */
    private function madfu(Request $request, string $host, string $path): array
    {
        $isOurs = [$request->header('APIKey')[0] ?? '', $request->header('AppCode')[0] ?? '', $request->header('PlatformTypeId')[0] ?? '', $request->header('Authorization')[0] ?? '']
            === [self::MADFU['api_key'], self::MADFU['app_code'], self::MADFU['platform_type_id'], self::MADFU['authorization']];
        $token = $request->header('Token')[0] ?? '';
        if (!$isOurs) {
            return [401, ''];
        }
        if ($path === '/merchants/token/init') {
            return [200, ['token' => 'a-visit']];
        }
        if ($path === '/Merchants/sign-in') {
            return $token === 'a-visit' && $request['password'] === self::MADFU['api_password'] ? [200, ['token' => 'a-merchant']] : [400, ['statusCode' => 400, 'message' => 'One or more Inputs are invalid.']];
        }
        if ($token !== 'a-merchant') {
            return [401, ''];
        }
        if ($path === '/Merchants/Checkout/CreateOrder' && str_starts_with($host, 'checkout')) {
            $ours = $request['Order']['MerchantReference'];
            $this->orders[$ours] = ['reference' => '8812', 'state' => '124', 'body' => $request->data()];

            return [200, ['token' => 'a-page', 'orderId' => 8812, 'MerchantReference' => $ours, 'invoiceCode' => 'INV1', 'checkoutLink' => 'https://checkout-staging.madfu.com.sa/a-page']];
        }
        if ($path === '/Merchants/Order/CancelOrder_OnlinePayment') {
            $order = &$this->orders[$request['merchantReference']];
            if (($order['state'] ?? null) !== '124') {
                return [200, ['statusCode' => 403, 'title' => 'Merchant - Error', 'message' => 'Order cannot be cancelled', 'status' => false]];
            }
            $order['state'] = '136';

            return [200, ['statusCode' => 200, 'title' => 'Cancel Success', 'message' => 'Cancel Order Success ', 'status' => true]];
        }
        if ($path === '/Merchants/Order/OrderGet_OnlinePayment') {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $asked);
            $order = $this->orders[$asked['merchantReference'] ?? ''] ?? collect($this->orders)->firstWhere('reference', $asked['orderId'] ?? '');

            return [200, $order === null ? ['order_Status' => 'OrderNotFound', 'statusCode' => '404'] : ['order_Status' => 'Paid', 'statusCode' => $order['state']]];
        }

        return [404, ['statusCode' => 404, 'message' => 'Resource not found.']];
    }

    /** @return array{int, array<string, mixed>} */
    private function taly(Request $request, string $path): array
    {
        $authorization = $request->header('Authorization')[0] ?? '';
        if ($path === '/uaa/oauth/token') {
            return $authorization === 'Basic ' . base64_encode(self::TALY['client_id'] . ':' . self::TALY['client_secret']) && $request['password'] === self::TALY['api_password']
                ? [200, ['access_token' => 'a-day', 'token_type' => 'bearer']]
                : [400, ['error' => 'invalid_grant', 'error_description' => 'Wrong Credentials']];
        }
        if ($authorization !== 'Bearer a-day') {
            return [401, ['error' => 'unauthorized']];
        }
        if ($path === '/accounts/payment/v2/initiate') {
            $ours = $request['merchantOrderId'];
            if (isset($this->orders[$ours])) {
                return [422, ['status' => 'UNPROCESSABLE_ENTITY', 'message' => 'Order with provided merchantOrderId already exist', 'errorCode' => 'T714']];
            }
            $token = (string) Str::uuid();
            $this->orders[$ours] = ['reference' => $token, 'state' => 'INITIATED', 'body' => $request->data()];

            return [200, ['talyOrderId' => 7913, 'orderToken' => $token, 'merchantId' => 153, 'totalAmount' => $request['totalAmount'], 'currency' => $request['currency'], 'orderStatus' => 'INITIATED', 'secureCheckoutUrl' => "https://www.dev-taly.io/checkout/securecheckout/{$token}"]];
        }
        if (str_starts_with($path, '/accounts/payment/cancel/')) {
            $ours = collect($this->orders)->search(static fn (array $one): bool => $one['reference'] === Str::afterLast($path, '/'));
            if ($ours === false || $this->orders[$ours]['state'] !== 'INITIATED') {
                return [422, ['status' => 'UNPROCESSABLE_ENTITY', 'message' => 'The order cannot be cancelled', 'errorCode' => 'T711']];
            }
            $this->orders[$ours]['state'] = 'CANCELLED';

            return [200, []];
        }
        if ($path === '/accounts/merchant/orders/refund') {
            return [200, ['orderId' => (int) $request['orderId'], 'refundAmount' => $request['refundAmount'], 'refundStatus' => 'SUCCESS']];
        }

        // What it answers to a question about an order is in no document, so the simulator says something nobody here can read.
        return [200, ['content' => []]];
    }
}
