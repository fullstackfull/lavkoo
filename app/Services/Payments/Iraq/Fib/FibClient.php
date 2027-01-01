<?php

namespace App\Services\Payments\Iraq\Fib;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * The calls this shop makes to FIB and no others. The word it lets a shop in with lasts a minute, so one is asked for before each call and none is kept.
 * Null says that none was given, and that nothing was sent therefore. Nothing is sent twice by itself and nothing is logged.
 */
final class FibClient
{
    public function token(AccountInUse $account): ProviderReply
    {
        $address = FibAccount::addressOf(account: $account) . config('fib.sign_in_path');

        return ProviderReply::to(static fn (PendingRequest $fib): Response => $fib->asForm()->post($address, [
            'grant_type' => 'client_credentials',
            'client_id' => FibAccount::clientOf(account: $account),
            'client_secret' => $account->secret(FibAccount::SECRET),
        ]));
    }

    /** @param array<string, mixed> $payment */
    public function create(AccountInUse $account, array $payment): ?ProviderReply
    {
        return $this->ask(account: $account, method: 'POST', path: '', body: $payment);
    }

    public function status(AccountInUse $account, string $paymentId): ?ProviderReply
    {
        return $this->ask(account: $account, method: 'GET', path: '/' . rawurlencode($paymentId) . '/status');
    }

    public function cancel(AccountInUse $account, string $paymentId): ?ProviderReply
    {
        return $this->ask(account: $account, method: 'POST', path: '/' . rawurlencode($paymentId) . '/cancel');
    }

    public function refund(AccountInUse $account, string $paymentId): ?ProviderReply
    {
        return $this->ask(account: $account, method: 'POST', path: '/' . rawurlencode($paymentId) . '/refund');
    }

    /** @param array<string, mixed>|null $body */
    private function ask(AccountInUse $account, string $method, string $path, ?array $body = null): ?ProviderReply
    {
        $token = $this->token(account: $account)->text('access_token');
        if ($token === '') {
            return null;
        }
        $address = FibAccount::addressOf(account: $account) . config('fib.payments_path') . $path;

        return ProviderReply::to(static fn (PendingRequest $fib): Response => $fib->withToken($token)->send($method, $address, $body === null ? [] : ['json' => $body]));
    }
}
