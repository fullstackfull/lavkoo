<?php

namespace App\Services\Payments\Iraq\QiCard;

use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Local\ProviderReply;
use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use RuntimeException;

/** The calls of Qi Card's payment gateway, each through the terminal of the account it is handed. */
final class QiCardClient
{
    /** @param array<string, scalar> $payment */
    public function create(AccountInUse $account, array $payment): ProviderReply
    {
        return $this->call(account: $account, call: static fn (PendingRequest $http, string $api): Response => $http->post($api . '/payment', $payment));
    }

    public function payment(AccountInUse $account, string $paymentId): ProviderReply
    {
        return $this->call(account: $account, call: static fn (PendingRequest $http, string $api): Response => $http->get($api . '/payment/' . rawurlencode($paymentId) . '/status'));
    }

    public function paymentOfRequest(AccountInUse $account, string $requestId): ProviderReply
    {
        return $this->call(account: $account, call: static fn (PendingRequest $http, string $api): Response => $http->get($api . '/payment/status/by/request/' . rawurlencode($requestId)));
    }

    public function cancel(AccountInUse $account, string $paymentId, string $requestId): ProviderReply
    {
        return $this->call(account: $account, call: static fn (PendingRequest $http, string $api): Response => $http->post($api . '/payment/' . rawurlencode($paymentId) . '/cancel', ['requestId' => $requestId]));
    }

    public function refund(AccountInUse $account, string $paymentId, string $requestId, int $dinars): ProviderReply
    {
        return $this->call(account: $account, call: static fn (PendingRequest $http, string $api): Response => $http->post($api . '/payment/' . rawurlencode($paymentId) . '/refund', [
            'requestId' => $requestId,
            'amount' => $dinars,
        ]));
    }

    /** @param Closure(PendingRequest, string): Response $call */
    private function call(AccountInUse $account, Closure $call): ProviderReply
    {
        $api = QiCardAddresses::api(account: $account) ?? throw new RuntimeException('This account names no host of Qi Card.');

        return ProviderReply::to(static fn (PendingRequest $http): Response => $call(
            $http->withBasicAuth((string) $account->secret(QiCardConnector::USER), (string) $account->secret(QiCardConnector::PASSWORD))
                ->withHeaders(['X-Terminal-Id' => (string) $account->secret(QiCardConnector::TERMINAL)]),
            $api,
        ));
    }
}
