<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Local\Paymob\PaymobBankPlans;
use App\Services\Payments\Local\Paymob\PaymobClient;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Local\Paymob\PaymobLines;
use App\Services\Payments\Local\Paymob\PaymobLinks;
use App\Services\Payments\Local\Paymob\PaymobPurchase;
use App\Services\Payments\Local\Paymob\TellsWhatIsPaidFor;
use Illuminate\Support\Str;

/** Accounts and attempts of Paymob, Paymera and MTN Cash as the engine hands them over, until the engine's own stand beside them. Every name and key is made up. */
trait PaysLocally
{
    /** @param array<string, string> $credentials */
    protected function accountOf(string $gateway, array $credentials, int $id = 7, ?string $region = null, string $environment = 'test', ?string $merchant = null): AccountInUse
    {
        return new AccountInUse(id: $id, gateway: $gateway, environment: $environment, region: $region, externalMerchant: $merchant, credentials: $credentials);
    }

    protected function attemptThrough(AccountInUse $account, string $amount, string $currency, string $market, ?string $paymentRequestId = null, ?ChosenWay $way = null): Attempt
    {
        return new Attempt(
            id: (string) Str::uuid(),
            paymentRequestId: $paymentRequestId ?? (string) Str::uuid(),
            orderGroupId: '1001',
            route: new FrozenRoute(
                market: $market,
                company: 1,
                gateway: $account->gateway,
                accountId: $account->id,
                assignmentId: 1,
                externalMerchant: $account->externalMerchant,
                region: $account->region,
                environment: $account->environment,
                credentialsVersion: 1,
                settlementProfileId: null,
                settingsVersion: 1,
                amount: $amount,
                currency: $currency,
                units: null,
                channel: 'web',
                way: $way,
            ),
            state: PaymentState::CREATED,
        );
    }

    /** Paymob as it stands, with what is paid for told by the test: one line of the whole amount where it names nothing else. */
    protected function aPaymobConnector(PaymobPurchase|string|null $purchase = null): PaymobConnector
    {
        $paymob = new PaymobClient();

        return new PaymobConnector($paymob, new class($purchase) implements TellsWhatIsPaidFor {
            public function __construct(private readonly PaymobPurchase|string|null $purchase)
            {
            }

            public function of(Attempt $attempt, ExactAmount $amount): PaymobPurchase|string
            {
                return $this->purchase ?? new PaymobPurchase(lines: PaymobLines::ofOnePayment('Payment', $amount), firstName: 'Mona', lastName: 'Said', email: 'mona@example.test', phone: '+201001234567');
            }
        }, new PaymobBankPlans($paymob), new PaymobLinks($paymob));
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
