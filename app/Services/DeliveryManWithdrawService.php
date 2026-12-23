<?php

namespace App\Services;

use App\Enums\Wallet\CourierWithdrawalFiling;
use App\Models\DeliverymanBalance;
use App\Models\DeliverymanWallet;
use App\Models\WithdrawRequest;
use App\Traits\PreciseNumber;
use Illuminate\Support\Facades\DB;

class DeliveryManWithdrawService
{
    use PreciseNumber;

    /** What the `approved` column of a withdrawal request means: 0 is still pending, and these two are the decisions. */
    private const APPROVED = 1;

    private const DENIED = 2;

    public function __construct(private readonly DeliveryManBalanceService $balances)
    {
    }

    /**
     * What a delivery man may ask to be paid out of this wallet: the balance, less the cash they are still holding and what earlier
     * requests have already reserved.
     *
     * One rule, because the guard that decides whether a request may be filed and the reservation that files it must agree:
     * `CommonTrait::delivery_man_withdrawable_balance()` is this computation over a wallet it reads for itself, and
     * {@see self::file()} is this computation over the wallet row it has locked.
     */
    public function withdrawableOf(?object $wallet): string
    {
        if ($wallet === null) {
            return '0';
        }

        $held = self::add($wallet->cash_in_hand ?? 0, $wallet->pending_withdraw ?? 0);
        $withdrawable = self::sub($wallet->current_balance ?? 0, $held);

        return self::compare($withdrawable, '0') > 0 ? $withdrawable : '0';
    }

    /**
     * Files one withdrawal request of a delivery man and reserves its amount, against the wallet as it stands inside the transaction.
     *
     * Filing a request is a reservation: `pending_withdraw` is what keeps the same balance from being asked for twice, and an admin
     * later pays against the row. The courier app read the wallet, worked out the withdrawable balance, INSERTED the request row and
     * only then added the amount to `pending_withdraw` -- outside any transaction and with nothing locked. So two filings sent at once
     * each passed the same check and both landed, reserving one balance twice; and a delivery man with no wallet row at all reached
     * `$wallet->pending_withdraw` on null, which is a 500 AFTER the request row had been written, leaving a request nothing had
     * reserved.
     *
     * The wallet row is the gate: it is read under its own lock inside the transaction that writes it, so a second filing waits and
     * then reads what the first reserved. Nothing is written unless the locked row covers the amount.
     *
     * ONE NARROWING, said plainly: the amount is converted by `WithdrawRequestService::getWithdrawAmountInWalletCurrency()`, the one
     * conversion the seller paths use, which refuses when the store has no usable USD row instead of falling back to a 1:1 rate. The
     * courier path used `Convert::usd()` directly and would file a request at an invented rate; refusing is the rule the seller paths
     * already apply to the same money.
     *
     * The amount is converted ONCE, here, and the caller is told which refusal to send: working it out in the controller as well meant
     * reading the wallet a second time outside the lock, and calling `Convert::usd()` there was a division by zero on a store whose USD
     * rate is unusable -- a 500 before this method could refuse.
     *
     * A request is for ONE currency: its amount is reserved against what the courier earned in that currency, and the row names it. One that
     * names none asks for the platform's own money, which is what every request asked for before a courier's money was kept in each currency.
     * An amount of another currency is that currency's own, and is not converted.
     *
     * @param string|null $currencyCode the currency asked for, or null for the platform's own money
     *
     * @return CourierWithdrawalFiling `Filed`, or the refusal to answer with; anything but `Filed` wrote nothing
     */
    public function file(
        int|string $deliveryManId,
        int|string|null $parentId,
        mixed $amount,
        mixed $note,
        ?string $currencyCode = null,
    ): CourierWithdrawalFiling {
        $currency = $this->balances->otherThanThePlatforms(currencyCode: $currencyCode);

        if ($currency !== null && !$this->balances->isKeptPerCurrency()) {
            return CourierWithdrawalFiling::BalanceDoesNotCover;
        }

        $amountInWalletCurrency = $currency === null
            ? app(WithdrawRequestService::class)->getWithdrawAmountInWalletCurrency(requestedAmount: $amount)
            : $this->balances->amountInCoins(amount: $amount, currencyCode: $currency);

        if ($amountInWalletCurrency === null || self::compare($amountInWalletCurrency, '0') <= 0) {
            return CourierWithdrawalFiling::NotAnAmount;
        }

        return DB::transaction(function () use (
            $deliveryManId,
            $parentId,
            $note,
            $amountInWalletCurrency,
            $currency,
            $currencyCode,
        ): CourierWithdrawalFiling {
            /** @var DeliverymanWallet|DeliverymanBalance|null $wallet */
            $wallet = $this->balances->rowOf(deliveryManId: $deliveryManId, currencyCode: $currency)->lockForUpdate()->first();
            $withdrawable = $this->withdrawableOf($wallet);

            if ($wallet === null || self::compare($withdrawable, $amountInWalletCurrency) < 0) {
                if (
                    blank($currencyCode) && self::compare($withdrawable, '0') <= 0
                    && $this->balances->holdsOtherMoney(deliveryManId: $deliveryManId, figure: 'withdrawable_balance')
                ) {
                    return CourierWithdrawalFiling::NameTheCurrency;
                }

                return CourierWithdrawalFiling::BalanceDoesNotCover;
            }

            WithdrawRequest::query()->insert([
                'delivery_man_id' => $deliveryManId,
                ((int) $parentId === 0) ? 'admin_id' : 'seller_id' => $parentId,
                'amount' => $amountInWalletCurrency,
                'transaction_note' => $note,
                'approved' => 0,
                'created_at' => now(),
                'updated_at' => now(),
                ...$this->balances->recordedAs(currencyCode: $currency),
            ]);

            $wallet->forceFill([
                'pending_withdraw' => self::add($wallet->pending_withdraw ?? 0, $amountInWalletCurrency),
            ])->save();

            return CourierWithdrawalFiling::Filed;
        });
    }

    /**
     * @param object $request
     * @return array
     */
    public function getDeliveryManWithdrawData(object $request) : array
    {
        return  [
            'approved' => $request['approved'],
            'transaction_note' => $request['note']
        ];
    }

    /**
     * @param object $request
     * @param object $wallet
     * @param object $withdraw
     * @return array[]
     */
    public function getUpdateData(object $request, ?object $wallet, object $withdraw): array
    {
        $withdrawData = [
            'approved' => $request['approved'],
            'transaction_note' => $request['note'],
        ];
        $walletData = [];
        $amount = $withdraw['amount'] ?? 0;
        $totalWithdraw = $wallet ? ($wallet->total_withdraw ?? 0) : 0;
        $pendingWithdraw = $wallet ? ($wallet->pending_withdraw ?? 0) : 0;
        $currentBalance = $wallet ? ($wallet->current_balance ?? 0) : 0;

        if ($request['approved'] == 1) {
            $walletData['total_withdraw'] = $totalWithdraw + $amount;
            $walletData['pending_withdraw'] = $pendingWithdraw - $amount;
            $walletData['current_balance'] = $currentBalance - $amount;
        } else {
            $walletData['pending_withdraw'] = $pendingWithdraw - $amount;
        }

        return [
            'wallet' => $walletData,
            'withdraw' => $withdrawData,
        ];
    }

    /**
     * Settles one withdrawal request of a delivery man, once, whichever screen decides it.
     *
     * A decision moves money: an approval takes the amount out of the balance and records it as withdrawn, a denial releases the
     * reservation the request made. Both screens used to compute the new totals from a wallet read outside any transaction and then write
     * them back, and neither looked at whether the request was still pending. So re-posting a decision applied the movement again --
     * `total_withdraw` grew, `pending_withdraw` went negative and the balance fell a second time for one payout -- and two decisions at
     * once each wrote totals worked out from the same stale read, losing one of them.
     *
     * The request's own row is the gate: the status is written WHERE it is still pending, and nothing else happens unless that update
     * claimed exactly one row, so a repeat decides nothing. The wallet is read under its row lock inside the same transaction that writes
     * it, so a second decision waits and then reads what the first committed.
     *
     * The money moves on the balance of the currency the request names, whatever the setting says by the day it is decided: what was reserved in
     * dinars is paid or released in dinars.
     *
     * @return bool false when the request was no longer pending, and nothing was written
     */
    public function settle(object $request, object $withdraw): bool
    {
        // 0 is what the column means by "still pending", so writing it back decides nothing and would leave the row claimable again.
        // The request's rules already bound this; the service is asked too, because it is what moves the money.
        if (!in_array((int) $request['approved'], [self::APPROVED, self::DENIED], true)) {
            return false;
        }

        $currency = $this->balances->otherThanThePlatforms(currencyCode: $withdraw['currency_code'] ?? null);

        return DB::transaction(function () use ($request, $withdraw, $currency): bool {
            /** @var DeliverymanWallet|DeliverymanBalance|null $wallet */
            $wallet = $this->balances->rowOf(deliveryManId: $withdraw['delivery_man_id'], currencyCode: $currency)->lockForUpdate()->first();

            if ($wallet === null && $currency !== null) {
                return false;
            }

            $claimed = WithdrawRequest::query()
                ->where(['id' => $withdraw['id'], 'approved' => 0])
                ->update($this->getDeliveryManWithdrawData(request: $request));

            if ($claimed !== 1) {
                return false;
            }

            $movement = $currency === null
                ? $this->getUpdateData(request: $request, wallet: $wallet, withdraw: $withdraw)['wallet']
                : $this->movementOf(balance: $wallet, amount: $withdraw['amount'], isApproved: (int) $request['approved'] === self::APPROVED);

            if ($wallet !== null && $movement !== []) {
                $wallet->forceFill($movement)->save();
            }

            return true;
        });
    }

    /**
     * What a decision moves on a balance kept in exact decimals, where {@see getUpdateData()} adds the figures of the wallet as floats.
     *
     * @return array<string, string>
     */
    private function movementOf(object $balance, mixed $amount, bool $isApproved): array
    {
        $released = ['pending_withdraw' => self::sub($balance->pending_withdraw, $amount)];

        return $isApproved
            ? [
                ...$released,
                'total_withdraw' => self::add($balance->total_withdraw, $amount),
                'current_balance' => self::sub($balance->current_balance, $amount),
            ]
            : $released;
    }
}
