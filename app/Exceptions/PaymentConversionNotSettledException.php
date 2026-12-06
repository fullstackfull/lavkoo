<?php

namespace App\Exceptions;

use App\Services\Payments\WhatAPaymentIsWorth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A payment that would move money through the conversion nobody has settled yet (E-V1, E-V2).
 *
 * {@see \App\Services\Payments\WhatAPaymentIsWorth} holds two readings of what a payment a gateway took is worth in the
 * unit this platform stores money in, and they disagree by the rate of the store's default currency: under
 * `multi_currency` on a Saudi store, today's reading stores 100 for a 100 riyal top-up where 26.67 is what 100 riyals is
 * worth, so every screen reads the account back as 375. Which reading is right is the owner's decision and not a coding
 * one, because it says what a stored unit is worth and what happens to balances already written at the old reading.
 *
 * Until that decision is taken, a figure the two readings disagree about must not reach a wallet, a ledger row or a
 * gateway. So the money paths ask for the figure through
 * {@see \App\Services\Payments\WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves()} and this refusal comes back instead of a
 * figure: the top-up is unavailable rather than wrong. It carries both readings so the log says exactly what was refused
 * and exactly what each reading would have made of it.
 *
 * It refuses only a figure a money path has yet to use. A payment already taken is untouched -- the payment row stands,
 * `is_paid` stands, and {@see \App\Services\Payments\WalletTopUpRegister} takes its entry back with the refused credit, so
 * the payment is still creditable once the reading is settled. Nothing is reversed and nothing is written.
 *
 * Reading the catalogue is not a money path and is not refused: the price-range filter keeps converting, because a filter
 * that misreads a bound shows the wrong products and moves nothing.
 */
class PaymentConversionNotSettledException extends RuntimeException
{
    public function __construct(
        public readonly string $path,
        public readonly float $amount,
        public readonly string $currencyCode,
        public readonly float $asToday,
        public readonly float $atTheRateOfTheCurrencyPaid,
    ) {
        parent::__construct(sprintf(
            'What %s %s is worth in the stored unit is not settled: [%s] would store %s, the correction %s. Money path [%s] refused.',
            number_format($amount, 2, '.', ''),
            $currencyCode === '' ? '?' : $currencyCode,
            WhatAPaymentIsWorth::AS_TODAY,
            $asToday,
            $atTheRateOfTheCurrencyPaid,
            $path,
        ));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = translate('wallet_top_up_is_not_available_in_this_currency_yet');

        if ($request->expectsJson() || in_array($request['payment_request_from'], ['app'])) {
            return response()->json(['code' => 'payment_conversion_not_settled', 'message' => $message], 422);
        }

        return back()->with('error', $message);
    }
}
