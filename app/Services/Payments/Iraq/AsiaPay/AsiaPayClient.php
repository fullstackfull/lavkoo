<?php

namespace App\Services\Payments\Iraq\AsiaPay;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use SensitiveParameter;

/** The calls to AsiaPay. Each needs a token first; one is asked for every time and kept nowhere. */
final class AsiaPayClient
{
    private const GATEWAY = '/payment/gateway/payment/v1';

    public function token(AccountInUse $account): ProviderReply
    {
        return $this->post(account: $account, path: '/token', body: ['appSecret' => (string) $account->secret(AsiaPayAccount::APP_SECRET)]);
    }

    /** @param array<string, string> $order */
    public function preOrder(AccountInUse $account, #[SensitiveParameter] string $token, array $order): ProviderReply
    {
        return $this->ask(account: $account, token: $token, path: '/merchant/preOrder', method: 'payment.preorder', content: $order);
    }

    public function queryOrder(AccountInUse $account, #[SensitiveParameter] string $token, string $order): ProviderReply
    {
        return $this->ask(account: $account, token: $token, path: '/merchant/queryOrder', method: 'payment.queryorder', content: ['merch_order_id' => $order]);
    }

    public function refund(AccountInUse $account, #[SensitiveParameter] string $token, string $order, string $number, string $reason): ProviderReply
    {
        return $this->ask(account: $account, token: $token, path: '/merchant/refund', method: 'payment.refund', content: [
            'merch_order_id' => $order,
            'refund_request_no' => $number,
            'refund_reason' => $reason,
        ]);
    }

    /** @param array<string, string> $content */
    private function ask(AccountInUse $account, #[SensitiveParameter] string $token, string $path, string $method, array $content): ProviderReply
    {
        $body = [
            'biz_content' => ['appid' => (string) $account->secret(AsiaPayAccount::APP), 'merch_code' => (string) $account->secret(AsiaPayAccount::MERCHANT), ...$content],
            'method' => $method,
            'nonce_str' => bin2hex(random_bytes(16)),
            'sign_type' => 'JWTSecret',
            'timestamp' => (string) now()->getTimestamp(),
            'version' => '1.0',
        ];

        return $this->post(account: $account, path: $path, token: $token, body: [
            ...$body,
            'sign' => AsiaPaySignature::of(body: $body, key: (string) $account->secret(AsiaPayAccount::SIGNING_KEY)),
        ]);
    }

    /** @param array<string, mixed> $body */
    private function post(AccountInUse $account, string $path, array $body, #[SensitiveParameter] ?string $token = null): ProviderReply
    {
        $headers = ['X-APP-Key' => (string) $account->secret(AsiaPayAccount::APP_KEY), ...($token === null ? [] : ['Authorization' => $token])];

        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->withHeaders($headers)->post(AsiaPayAccount::addressOf(account: $account) . self::GATEWAY . $path, $body));
    }
}
