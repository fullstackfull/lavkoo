<?php

namespace App\Services\Payments\Local\Paymob;

use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use SensitiveParameter;

/**
 * The calls to Paymob, each to the host of the region it is given and to no other.
 *
 * Creating and giving back are asked with the secret key. The questions about a transaction are asked with a short-lived token made from the API key
 * ("Transaction inquiry", 28 June 2026, read 31 December 2026).
 */
final class PaymobClient
{
    /** @param array<string, mixed> $intention */
    public function createIntention(PaymobRegion $region, #[SensitiveParameter] string $secretKey, array $intention): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http
            ->withToken($secretKey, 'Token')
            ->post($region->host() . '/v1/intention/', $intention));
    }

    public function token(PaymobRegion $region, #[SensitiveParameter] string $apiKey): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->post($region->host() . '/api/auth/tokens', ['api_key' => $apiKey]));
    }

    public function transaction(PaymobRegion $region, #[SensitiveParameter] string $token, string $transaction): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http
            ->withToken($token)
            ->get($region->host() . '/api/acceptance/transactions/' . rawurlencode($transaction)));
    }

    /** The last transaction made under our own reference. */
    public function transactionOfOurs(PaymobRegion $region, #[SensitiveParameter] string $token, string $ourReference): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http
            ->withToken($token)
            ->post($region->host() . '/api/ecommerce/orders/transaction_inquiry', ['auth_token' => $token, 'merchant_order_id' => $ourReference]));
    }

    /** The last transaction of an order as Paymob numbers it. */
    public function transactionOfOrder(PaymobRegion $region, #[SensitiveParameter] string $token, string $order): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http
            ->withToken($token)
            ->post($region->host() . '/api/ecommerce/orders/transaction_inquiry', ['auth_token' => $token, 'order_id' => $order]));
    }

    /** Asked with the public key alone, as the published widget asks. */
    public function bankPlans(PaymobRegion $region, string $publicKey, int $integration, int $units, string $currency): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->post(
            $region->host() . '/api/ecommerce/installment-plans/product',
            ['public_key' => $publicKey, 'amount_cents' => $units, 'currency' => $currency, 'integration_id' => $integration],
        ));
    }

    /** @param array<string, string> $link sent as a form, which is how Paymob takes it */
    public function createLink(PaymobRegion $region, #[SensitiveParameter] string $token, array $link): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->withToken($token)->asMultipart()->post($region->host() . '/api/ecommerce/payment-links', $link));
    }

    public function cancelLink(PaymobRegion $region, #[SensitiveParameter] string $token, string $link): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http->withToken($token)->asMultipart()->post($region->host() . '/api/ecommerce/payment-links/cancel', ['payment_link_id' => $link]));
    }

    public function refund(PaymobRegion $region, #[SensitiveParameter] string $secretKey, string $transaction, int $units): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $http): Response => $http
            ->withToken($secretKey, 'Token')
            ->post($region->host() . '/api/acceptance/void_refund/refund', ['transaction_id' => $transaction, 'amount_cents' => $units]));
    }
}
