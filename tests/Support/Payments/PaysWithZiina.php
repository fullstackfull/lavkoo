<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Ziina\ZiinaConnector;
use Illuminate\Support\Str;

/** Accounts and attempts as the engine hands them over, until the engine's own stand beside them. Every name and key is made up. */
trait PaysWithZiina
{
    protected function ziinaAccount(string $token = 'made-up-token', int $id = 7, string $environment = 'test', ?string $merchant = null, ?string $secret = 'made-up-secret'): AccountInUse
    {
        return new AccountInUse(
            id: $id,
            gateway: ZiinaConnector::KEY,
            environment: $environment,
            region: null,
            externalMerchant: $merchant,
            credentials: array_filter([ZiinaConnector::TOKEN => $token, ZiinaConnector::WEBHOOK_SECRET => $secret]),
        );
    }

    protected function attemptOf(string $amount, string $currency, string $market = 'AE', int $account = 7, string $environment = 'test', ?string $merchant = null): Attempt
    {
        return new Attempt(
            id: (string) Str::uuid(),
            paymentRequestId: (string) Str::uuid(),
            orderGroupId: 1001,
            route: new FrozenRoute(
                market: $market,
                company: 1,
                gateway: ZiinaConnector::KEY,
                accountId: $account,
                assignmentId: 1,
                externalMerchant: $merchant,
                region: null,
                environment: $environment,
                credentialsVersion: 1,
                settlementProfileId: null,
                settingsVersion: 1,
                amount: $amount,
                currency: $currency,
                units: null,
                channel: 'web',
            ),
            state: PaymentState::CREATED,
        );
    }

    /** The attempt as it is kept after an answer. */
    protected function after(Attempt $attempt, ProviderAnswer $answer): Attempt
    {
        return new Attempt(
            id: $attempt->id,
            paymentRequestId: $attempt->paymentRequestId,
            orderGroupId: $attempt->orderGroupId,
            route: $attempt->route,
            state: $answer->state,
            providerReference: $answer->reference ?? $attempt->providerReference,
            kept: [...$attempt->kept, ...$answer->keep],
        );
    }
}
