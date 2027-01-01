<?php

namespace App\Services\Payments\Kashier;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * The calls this shop makes to Kashier and no others. Nothing is sent twice by itself and nothing is logged. Each call carries the one key it is documented
 * with: the secret key as it is, without `Bearer`; the payment key only where a page is made; the hash where money is asked for without a page.
 */
final class KashierClient
{
    /** @param array<string, mixed> $session */
    public function makeSession(AccountInUse $account, array $session): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $kashier): Response => $kashier
            ->withHeaders(['Authorization' => $account->secret(KashierAccount::SECRET_KEY), 'api-key' => $account->secret(KashierAccount::PAYMENT_KEY)])
            ->post(self::api(account: $account) . '/v3/payment/sessions', $session));
    }

    public function session(AccountInUse $account, string $sessionId): ProviderReply
    {
        return self::withTheSecretKey(account: $account, call: static fn (PendingRequest $kashier): Response => $kashier->get(self::api(account: $account) . '/v3/payment/sessions/' . rawurlencode($sessionId) . '/payment'));
    }

    /** Every order whose reference contains this text, the newest first: whoever asks compares the whole reference. */
    public function orders(AccountInUse $account, string $search): ProviderReply
    {
        return self::withTheSecretKey(account: $account, call: static fn (PendingRequest $kashier): Response => $kashier->get(self::api(account: $account) . '/v3/payment/orders', ['search' => $search]));
    }

    /** @param array<string, mixed> $order */
    public function makeOrder(AccountInUse $account, string $hash, array $order): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $kashier): Response => $kashier->withHeaders(['Kashier-Hash' => $hash])->post(self::ordersHost(account: $account) . '/v3/orders', $order));
    }

    /** @param array<string, mixed> $operation */
    public function changeOrder(AccountInUse $account, string $orderId, array $operation): ProviderReply
    {
        return self::withTheSecretKey(account: $account, call: static fn (PendingRequest $kashier): Response => $kashier->put(self::ordersHost(account: $account) . '/v3/orders/' . rawurlencode($orderId), $operation));
    }

    /** Asks the wallet what became of a request. It is documented without a key, so none is sent. */
    public function askTheWallet(AccountInUse $account, string $orderId): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $kashier): Response => $kashier->put(self::ordersHost(account: $account) . '/v3/orders/' . rawurlencode($orderId), [
            'apiOperation' => 'RECONCILE_WALLET',
            'paymentMethod' => ['type' => 'wallet'],
            'merchantId' => KashierAccount::merchantOf(account: $account),
        ]));
    }

    private static function withTheSecretKey(AccountInUse $account, callable $call): ProviderReply
    {
        return ProviderReply::to(static fn (PendingRequest $kashier): Response => $call($kashier->withHeaders(['Authorization' => $account->secret(KashierAccount::SECRET_KEY)])));
    }

    private static function api(AccountInUse $account): string
    {
        return config('kashier.hosts.' . ($account->isTest() ? 'test' : 'live') . '.api');
    }

    private static function ordersHost(AccountInUse $account): string
    {
        return config('kashier.hosts.' . ($account->isTest() ? 'test' : 'live') . '.orders');
    }
}
