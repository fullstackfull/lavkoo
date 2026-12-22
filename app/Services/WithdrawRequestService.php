<?php

namespace App\Services;

use App\Services\Money\MoneyOfABalance;
use App\Services\Money\TheStoresExchangeRate;
use App\Utils\Convert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class WithdrawRequestService
{
    /**
     * The one conversion every withdraw path uses for the amount a seller asks for.
     *
     * The guard that decides whether the balance covers the request, the amount stored on the
     * request row and the wallet debit must all be this single value. They used to be computed
     * separately — the guard through Convert::usd (the default currency as the settings cache has
     * it) and the debit through BackEndHelper::currency_to_usd (the default currency read straight
     * from the row) — so while those two disagreed a request could pass the guard and then debit
     * more than the seller had, taking total_earning below zero and leaving the request row
     * recording a smaller amount than was actually taken.
     *
     * Returns null when the amount cannot be converted, which the callers refuse: converting at a
     * 1:1 USD rate because the store has no usable USD row, or at a rate of zero, would move real
     * money at a rate the store does not hold. An amount that is not a number is refused here too,
     * so a malformed request gets each path's own refusal instead of reaching the conversion.
     *
     * That question moved out to {@see \App\Services\Money\TheStoresExchangeRate} unchanged, statement for statement, once the seven
     * other writers of converted money needed to ask it too. It is asked here exactly as it was.
     *
     * A page that shows the wallet in its own money ($walletMoney) is typed on in that money: 5.250 beside a dinar sign is 5.250 dinars. The seller
     * apps show and send the store's own, and name none.
     */
    public function getWithdrawAmountInWalletCurrency(mixed $requestedAmount, ?MoneyOfABalance $walletMoney = null): float|int|null
    {
        if (!is_numeric($requestedAmount) || !TheStoresExchangeRate::isUsable()) {
            return null;
        }

        return $walletMoney === null ? Convert::toStoredUnits(amount: $requestedAmount) : $walletMoney->typed(amount: $requestedAmount);
    }

    /**
     * What a request writes down of the money its amount is in. Nothing before the column exists.
     *
     * An amount drawn from a wallet that adds several currencies has none to write down, and the day it was asked for is all that tells it from an older
     * request in one currency. The seller app rewrites a request in place, so the day is written here with it.
     *
     * @return array{currency_code?: string|null, created_at?: Carbon}
     */
    public function whatTheAmountIsIn(MoneyOfABalance $walletMoney): array
    {
        if (!Schema::hasColumn('withdraw_requests', 'currency_code')) {
            return [];
        }

        return ['currency_code' => $walletMoney->currencyCode(), ...($walletMoney->addsSeveralCurrencies() ? ['created_at' => now()] : [])];
    }

    /**
     * @return array[seller_id: int|string, amount: float|int, currency_code: string|null, transaction_note: null, withdrawal_method_id: mixed, withdrawal_method_fields: false|string, approved: int, created_at: \Illuminate\Support\Carbon, updated_at: \Illuminate\Support\Carbon]
     */
    public function getWithdrawRequestData(
        object $withdrawMethod,
        object $request,
        string $addedBy,
        int|string $vendorId,
        float|int $amountInWalletCurrency,
        MoneyOfABalance $walletMoney,
    ): array {
        return [
            'seller_id' => $addedBy === 'vendor' ? $vendorId : '',
            'amount' => $amountInWalletCurrency,
            ...$this->whatTheAmountIsIn(walletMoney: $walletMoney),
            'transaction_note' => null,
            'withdrawal_method_id' => $withdrawMethod['id'],
            'withdrawal_method_fields' => json_encode($this->getWithdrawMethodFields(request: $request, withdrawMethod: $withdrawMethod)),
            'approved' => 0,
            'request_method_type' => $request['request_method_type'] ?? 'system',
            'created_at' => now(),
            'updated_at' => now()
        ];
    }

    /**
     * @param object $request
     * @param object $withdrawMethod
     * @return array
     */
    public function getWithdrawMethodFields(object $request, object $withdrawMethod): array
    {
        $inputFields = array_column($withdrawMethod['method_fields'], 'input_name');
        $method['method_name'] = $withdrawMethod['method_name'];
        $methodInfoValues = $request['method_info'] ?? [];

        foreach ($inputFields as $field) {
            if (key_exists($field, $methodInfoValues)) {
                $method[$field] = $methodInfoValues[$field];
            }
        }
        return $method;
    }

}
