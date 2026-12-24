<?php

namespace App\Services\Refund;

use App\Services\Customer\WalletPosting;
use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\RefundPayout;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Wallet\MarketBalanceAuthority;
use Closure;

/**
 * How money that goes back out of an order's payments reaches its customer's wallet: exactly, wherever the wallet can hold it (D1-10, E-01).
 *
 * {@see RefundPayout} says what a return is worth of each payment, in the money of that payment. A wallet holds one unit, so three cases are told
 * apart, one payment at a time:
 *
 *  - **the payment was the wallet's own debit.** It goes back as it was taken, in the unit the balance is kept in, and nothing is converted;
 *  - **the order's market keeps an account of its own, in the currency of the payment.** The exact figure goes into that account
 *    ({@see MarketBalanceAuthority}): 10.005 dinars are credited as 10.005;
 *  - **the payment was in the platform's own currency and the market keeps no account.** The one balance is kept in that currency's unit, and the
 *    writer divides once, as it does with any amount of that currency.
 *
 * Every other payment is in a currency this wallet does not hold. No currency is turned into another here: that part keeps the figure its path has
 * always handed the wallet, and what is owed stays on record in the currency it was paid in, on the refund's own row and in `order_payment_returns`.
 *
 * What a gateway sends back is not credited as well.
 */
final readonly class HowAReturnReachesTheWallet
{
    public function __construct(
        private RefundPayout $payout,
        private MarketBalanceAuthority $marketAccounts,
        private StorefrontCurrency $currencies,
    ) {
    }

    /**
     * The one posting of a return, or null when the wallet is owed nothing for it.
     *
     * @param array{parts: list<array{payment: HeldPayment, stored: Money, amount: Money, throughTheGateway: bool}>}|null $payout what the return
     *        gives back of the payments, or null when that is not the payout's to say, and then the path posts what it posts today
     * @param object|array<string, mixed>|null $order
     * @param Closure(float): WalletPosting $asToday how the path that asks hands the wallet a stored figure
     */
    public function posting(?array $payout, object|array|null $order, string|int|float $stored, Closure $asToday): ?WalletPosting
    {
        if ($payout === null) {
            return $asToday((float) $stored);
        }

        $market = (string) data_get($order, OrderStorefrontSnapshot::COLUMN);
        $credit = Money::sum(array_map(
            fn (array $part): Money => $part['throughTheGateway'] || !$part['stored']->isPositive()
                ? Money::zero()
                : $this->creditOf(part: $part, market: $market, asToday: $asToday),
            $payout['parts'],
        ));

        return $credit->isPositive() ? $asToday((float) $stored)->withCredit($credit->toFloat()) : null;
    }

    /**
     * @param array{payment: HeldPayment, stored: Money, amount: Money} $part
     * @param Closure(float): WalletPosting $asToday
     */
    private function creditOf(array $part, string $market, Closure $asToday): Money
    {
        ['payment' => $payment, 'stored' => $stored, 'amount' => $amount] = $part;

        if ($payment->isTheWallets() || $this->isTheCurrencyOfTheMarketsAccount($payment, $market)) {
            return $amount;
        }

        $inThePlatformsCurrency = $this->marketAccounts->appliesTo($market)
            ? null
            : $this->payout->walletCredit(['currency' => (string) $payment->currency, 'amount' => $payment->inItsDecimals($amount)]);
        $posting = $inThePlatformsCurrency === null
            ? $asToday($stored->toFloat())
            : WalletPosting::of(transactionType: WalletPosting::ORDER_REFUND, amount: (float) $inThePlatformsCurrency);

        return Money::of(DecimalAmount::canonical($posting->credit) ?? 0);
    }

    private function isTheCurrencyOfTheMarketsAccount(HeldPayment $payment, string $market): bool
    {
        return $this->marketAccounts->appliesTo($market)
            && $this->currencies->isEnabled()
            && strcasecmp((string) $this->currencies->currencyOfSales($market)?->code, (string) $payment->currency) === 0;
    }
}
