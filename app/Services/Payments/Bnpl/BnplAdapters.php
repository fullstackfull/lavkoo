<?php

namespace App\Services\Payments\Bnpl;

use App\Models\BnplPaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\PaymentAccountBinding;
use Closure;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The adapter that speaks to a buy-now-pay-later provider, or null where none is registered (D2-09).
 *
 * Resolved out of the container by the gateway key, which is how an adapter is added without anything above it changing: a service provider
 * binds `bnpl.provider.<key>` to a class implementing {@see BnplProvider}. Nothing binds one on a shipped installation, and a key the
 * capability register does not list as buy-now-pay-later resolves nothing whatever is bound under it.
 *
 * **A payment is spoken about through the merchant account it was started against**, which is the stamp every gateway's payment carries
 * ({@see PaymentAccountBinding}) and never a fresh look at who sells in that market now. An account whose row has gone answers nothing: a
 * second company's credentials must not stand in for it.
 *
 * **An adapter that cannot be built or cannot speak through that account answers nothing either.** A key that was rotated away or cannot be read
 * is a fault of one account, and it is told to whoever asked as "cannot be asked now": the customer's page goes on saying that it is being decided,
 * the provider's delivery is asked for again, and the sweep goes on to the next payment.
 */
final class BnplAdapters
{
    private const BOUND_UNDER = 'bnpl.provider.';

    public function __construct(
        private readonly BnplMode $mode,
        private readonly PaymentAccountBinding $accounts,
    ) {
    }

    /** @return list<string> the gateways an adapter is registered for */
    public function registered(): array
    {
        return array_values(array_filter($this->mode->gateways(), fn (string $gateway): bool => $this->for($gateway) !== null));
    }

    /** The adapter registered for this provider, speaking through no account yet. Enough to know whether there is one. */
    public function for(string $gateway): ?BnplProvider
    {
        $gateway = strtolower($gateway);

        if (!in_array($gateway, $this->mode->gateways(), true) || !app()->bound(self::BOUND_UNDER . $gateway)) {
            return null;
        }

        $adapter = $this->unlessItFails($gateway, static fn (): mixed => app(self::BOUND_UNDER . $gateway));

        return $adapter instanceof BnplProvider ? $adapter : null;
    }

    /** The adapter for a payment that is about to start, speaking through the account it is started against. */
    public function through(string $gateway, PaymentGatewayAccount $account): ?BnplProvider
    {
        $adapter = $this->for($gateway);

        return $adapter === null ? null : $this->unlessItFails($gateway, static fn (): BnplProvider => $adapter->through($account));
    }

    /** The kind of failure and never its message, which can carry the credential that could not be read. */
    private function unlessItFails(string $gateway, Closure $make): mixed
    {
        try {
            return $make();
        } catch (Throwable $failure) {
            Log::error('bnpl.an_adapter_could_not_be_made', ['provider' => $gateway, 'failure' => $failure::class]);

            return null;
        }
    }

    /**
     * The adapter to ask about an attempt that exists. Null when no adapter is registered, and when the account the payment was started
     * against is gone. A payment that carries no stamp was not started by {@see BnplPaymentStart}, which starts none without an account.
     */
    public function of(BnplPaymentAttempt $attempt): ?BnplProvider
    {
        $payment = $attempt->paymentRequest();

        if ($this->accounts->of(payment: $payment)?->accountId === null) {
            return $this->for((string) $attempt->provider);
        }

        $account = $this->accounts->accountOf(payment: $payment);

        return $account === null ? null : $this->through((string) $attempt->provider, $account);
    }
}
