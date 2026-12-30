<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentConversionNotSettledException;
use App\Models\PaymentRequest;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Runs what a payment that has just been settled causes, and keeps hold of the one case in which it may not be caused yet (axis-d:811).
 *
 * A top-up is credited at what the payment is worth, and {@see WhatAPaymentIsWorth} refuses to say what that is while a rate it is
 * worked out by is missing. By then the money has been taken, so the refusal is not the customer's to read: the payment stays paid and its page says so.
 * What is left for the operator is a critical line and the payment itself, marked as held, which `payments:credit-held-top-ups` lists, and credits once
 * the rate is back.
 *
 * An order that could not be written is not the customer's to read either. It stands in the register of what is still to be done
 * ({@see PaymentFollowUps}), is written again from there, and the customer is told in words of their own.
 *
 * Every other failure of a hook goes on to whoever settled the payment, as it always has, and what was paid for and not carried out stands in the same
 * register. MyFatoorah keeps a register of its own for a hook that did not finish, and runs it again from there.
 */
#[Singleton]
final class HookOfASettledPayment
{
    /** The name a held payment is marked under in its own `additional_data`. */
    public const HELD = 'held_credit';

    /** The hook that writes the orders of a basket, and that may run any number of times: one payment has its orders once. */
    public const WRITES_THE_ORDERS = 'digital_payment_success';

    public function __construct(private readonly PaymentFollowUps $followUps)
    {
    }

    /** @param PaymentRequest|array<string, mixed> $payment */
    public static function writesTheOrdersOf(PaymentRequest|array $payment): bool
    {
        return ($payment['success_hook'] ?? null) === self::WRITES_THE_ORDERS;
    }

    public function run(PaymentRequest $payment): void
    {
        $hook = (string) $payment->success_hook;
        if (!function_exists($hook)) {
            return;
        }

        try {
            call_user_func($hook, $payment);
            $this->listWhereNothingCameOfIt(payment: $payment);
        } catch (PaymentConversionNotSettledException $refusal) {
            $this->hold(payment: $payment, refusal: $refusal);
        } catch (Throwable $failure) {
            if ($hook !== self::WRITES_THE_ORDERS || !$this->followUps->isReady()) {
                $this->listUnlessItIsCarriedOut(payment: $payment);

                throw $failure;
            }
            report($failure);
        }
    }

    /** For a payment that is no order and broke off. One that broke off after its money was credited, over a letter for example, has nothing left to do. */
    public function listUnlessItIsCarriedOut(PaymentRequest $payment): void
    {
        if (!self::writesTheOrdersOf(payment: $payment) && rescue(fn (): ?bool => $this->isCarriedOut(payment: $payment)) !== true) {
            $this->followUps->orderWasNotBuilt(payment: $payment, why: PaymentFollowUps::NOT_CARRIED_OUT);
        }
    }

    /** A wallet that refuses a credit, and a due whose order is gone, end without a word. */
    public function listWhereNothingCameOfIt(PaymentRequest $payment): void
    {
        if (rescue(fn (): ?bool => $this->isCarriedOut(payment: $payment->refresh())) === false) {
            $this->followUps->orderWasNotBuilt(payment: $payment, why: PaymentFollowUps::NOT_CARRIED_OUT);
        }
    }

    /** Whether a wallet was credited, or a due recorded, for this payment. Null where nothing says so: an order, or a kind of payment that leaves no such mark. */
    public function isCarriedOut(PaymentRequest $payment): ?bool
    {
        return match ($payment->success_hook) {
            'add_fund_to_wallet_success' => Schema::hasTable(WalletTopUpRegister::TABLE)
                ? DB::table(WalletTopUpRegister::TABLE)->where('payment_request_id', $payment->id)->exists()
                : null,
            'customer_order_edit_pay_due_amount_success' => app(DueOfAnEditedOrder::class)->wasRecorded(payment: $payment),
            default => null,
        };
    }

    /** Whether a person may have it carried out again: only where a second time cannot credit anything twice, and a rate that is missing is not what it waits for. */
    public function mayRunAgain(PaymentRequest $payment): bool
    {
        return $this->isCarriedOut(payment: $payment) === false && !isset((json_decode((string) $payment->additional_data, true) ?: [])[self::HELD]);
    }

    /**
     * Credits the payments that are held, each of them once.
     *
     * A payment is let go when the register of top-ups holds it, and not when its hook came back: a credit that was refused for another reason leaves
     * no entry there, and its payment is still owed. Without the register nothing could tell a second credit from a first, so nothing is credited.
     *
     * A payment in a currency other than the one a store has come to keep alone stays held ({@see WhatAPaymentIsWorth::mayBeAskedAgainFor()}).
     *
     * @return array{held: list<string>, credited: list<string>}|null the payments still held and the ones credited, or null without the register
     */
    public function creditTheHeld(bool $dryRun): ?array
    {
        if (!Schema::hasTable(WalletTopUpRegister::TABLE)) {
            return null;
        }

        $found = ['held' => [], 'credited' => []];
        foreach ($this->held() as $payment) {
            if (!$dryRun && WhatAPaymentIsWorth::mayBeAskedAgainFor(currency: $payment->currency_code)) {
                $this->run(payment: $payment);
            }
            $isCredited = DB::table(WalletTopUpRegister::TABLE)->where('payment_request_id', $payment->id)->exists();
            if ($isCredited && !$dryRun) {
                $this->mark(payment: $payment, held: null);
            }
            $found[$isCredited ? 'credited' : 'held'][] = (string) $payment->id;
        }

        return $found;
    }

    /** @return iterable<PaymentRequest> oldest first, because that is the customer who has waited longest */
    private function held(): iterable
    {
        return PaymentRequest::query()
            ->where('is_paid', 1)
            ->where('additional_data', 'like', '%"' . self::HELD . '"%')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    private function hold(PaymentRequest $payment, PaymentConversionNotSettledException $refusal): void
    {
        Log::critical('payments.taken_and_not_credited', [
            'payment' => (string) $payment->id,
            'gateway' => (string) $payment->payment_method,
            'reference' => (string) $payment->transaction_id,
            'path' => $refusal->path,
            'amount' => $refusal->amount,
            'currency' => $refusal->currencyCode,
            'without_a_rate' => $refusal->currencyWithoutARate,
        ]);
        $this->mark(payment: $payment, held: ['path' => $refusal->path, 'currency' => $refusal->currencyCode, 'at' => now()->toIso8601String()]);
    }

    /** @param array<string, string>|null $held */
    private function mark(PaymentRequest $payment, ?array $held): void
    {
        $additionalData = json_decode((string) $payment->refresh()->additional_data, true) ?: [];
        unset($additionalData[self::HELD]);

        PaymentRequest::query()->where('id', $payment->id)->update([
            'additional_data' => json_encode($held === null ? $additionalData : $additionalData + [self::HELD => $held]),
        ]);
        $payment->refresh();
    }
}
