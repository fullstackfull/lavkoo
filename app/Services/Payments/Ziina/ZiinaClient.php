<?php

namespace App\Services\Payments\Ziina;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * The calls this shop makes to Ziina and no others. Nothing is sent twice by itself, nothing is logged, and a redirect is not followed, so that the token
 * goes to one host.
 *
 * There is no call here that registers or removes a notification address: Ziina keeps one for an account and a new one replaces it.
 */
final class ZiinaClient
{
    /** @param array<string, mixed> $intent */
    public function createIntent(#[SensitiveParameter] string $token, array $intent): ZiinaReply
    {
        return $this->ask(token: $token, call: static fn (PendingRequest $ziina): Response => $ziina->post('/payment_intent', $intent));
    }

    public function intent(#[SensitiveParameter] string $token, string $id): ZiinaReply
    {
        return $this->ask(token: $token, call: static fn (PendingRequest $ziina): Response => $ziina->get('/payment_intent/' . rawurlencode($id)));
    }

    /** @param array<string, mixed> $refund */
    public function createRefund(#[SensitiveParameter] string $token, array $refund): ZiinaReply
    {
        return $this->ask(token: $token, call: static fn (PendingRequest $ziina): Response => $ziina->post('/refund', $refund));
    }

    public function refund(#[SensitiveParameter] string $token, string $id): ZiinaReply
    {
        return $this->ask(token: $token, call: static fn (PendingRequest $ziina): Response => $ziina->get('/refund/' . rawurlencode($id)));
    }

    public function account(#[SensitiveParameter] string $token): ZiinaReply
    {
        return $this->ask(token: $token, call: static fn (PendingRequest $ziina): Response => $ziina->get('/account'));
    }

    /** @param callable(PendingRequest): Response $call */
    private function ask(#[SensitiveParameter] string $token, callable $call): ZiinaReply
    {
        try {
            $response = $call(Http::baseUrl((string) config('ziina.api'))
                ->withToken($token)
                ->acceptJson()
                ->asJson()
                ->withoutRedirecting()
                ->connectTimeout((int) config('ziina.connect_timeout'))
                ->timeout((int) config('ziina.timeout')));
        } catch (ConnectionException) {
            return ZiinaReply::lost();
        }

        $body = $response->json();

        return new ZiinaReply(status: $response->status(), body: is_array($body) ? $body : []);
    }
}
