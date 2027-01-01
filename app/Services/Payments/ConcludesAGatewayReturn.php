<?php

namespace App\Services\Payments;

use App\Models\PaymentRequest;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * What a return from a gateway comes to, once the gateway's own answer about the transaction is in hand (D2-11).
 *
 * A return reaches the shop as a request, and a request is not the gateway. So a controller asks the gateway -- over a connection the server
 * made, or under a signature the server checked -- and hands the answer here, and this is the one place that decides what follows from it:
 *
 *   - PAID settles the payment only when the answer is about THIS payment: where it carries a payment id of ours it is this one, the amount
 *     and the currency are the payment's, and the transaction has settled no other payment ({@see SettlesAConfirmedPayment}). A second transaction
 *     for a payment that is paid already stands in the list of the administration ({@see PaymentFollowUps});
 *   - REFUSED runs the failure hook of a payment that is still waiting, and only of this payment. One that another transaction has settled is
 *     paid, and its page says so: a customer may have been declined once and have paid at the second attempt;
 *   - UNKNOWN settles nothing and fails nothing, because a dropped connection says nothing about whether the money moved. The page then says
 *     what is known of the payment itself, which another delivery of the same news may have settled while this one was asking. One that is
 *     still open is written down, because many a gateway tells this shop nothing more and a person has to be able to find it.
 *
 * The success hook runs exactly once, for the return that settled the payment ({@see HookOfASettledPayment}). The same customer opening the
 * same return again is told what is still true of it, and nothing runs a second time. Whoever comes back to a payment that is paid never reads that it failed.
 */
#[Singleton]
final class ConcludesAGatewayReturn
{
    /** The page of a payment that is settled, as `Processor::payment_response()` names it. */
    public const SUCCESS = 'success';

    /** The page of every other outcome, unknown ones included: the shop says "not confirmed" and never "paid" on a guess. */
    public const FAIL = 'fail';

    public function __construct(
        private readonly SettlesAConfirmedPayment $settlement,
        private readonly HookOfASettledPayment $successHook,
        private readonly PaymentFollowUps $followUps,
    ) {
    }

    /**
     * @param string $gateway the key this shop stores the gateway's settings and payments under
     * @param PaymentRequest $payment the payment the return names, re-read here when the outcome changes it
     *
     * @return self::SUCCESS|self::FAIL
     */
    public function pageFor(string $gateway, PaymentRequest $payment, GatewayTransactionState $state): string
    {
        if ($state->isUnknown()) {
            return $payment->refresh()->is_paid ? self::SUCCESS : $this->leaveOpen(gateway: $gateway, payment: $payment, state: $state);
        }

        if ($this->namesAnotherPayment(gateway: $gateway, payment: $payment, state: $state)) {
            return $this->pageOfWhatIsKnown(payment: $payment);
        }

        if ($state->isRefused()) {
            $this->runTheFailureHook(payment: $payment);

            return $this->pageOfWhatIsKnown(payment: $payment);
        }

        return $this->isSettledBy(gateway: $gateway, payment: $payment, state: $state) ? self::SUCCESS : $this->pageOfWhatIsKnown(payment: $payment);
    }

    private function pageOfWhatIsKnown(PaymentRequest $payment): string
    {
        return $payment->refresh()->is_paid ? self::SUCCESS : self::FAIL;
    }

    /**
     * What an answer comes to that the server asked for with no customer there: a payment the gateway took the money of is settled as a return settles it,
     * and anything else is left as it stands. A refusal fails nothing here, because the customer may be at the gateway with another card.
     */
    public function settleWhereItWasPaid(string $gateway, PaymentRequest $payment, GatewayTransactionState $state): bool
    {
        return $state->isPaid()
            && !$this->namesAnotherPayment(gateway: $gateway, payment: $payment, state: $state)
            && $this->isSettledBy(gateway: $gateway, payment: $payment, state: $state);
    }

    /** An open payment whose customer may have paid. The line is louder where the gateway says it took the money, and not what for or how much. */
    private function leaveOpen(string $gateway, PaymentRequest $payment, GatewayTransactionState $state): string
    {
        $line = [
            'gateway' => $gateway,
            'payment' => $payment->id,
            'reference' => (string) $state->reference,
            'said' => (string) $state->said,
            'says_taken' => $state->saysTaken,
        ];
        $state->saysTaken ? Log::critical('gateway.outcome_not_known', $line) : Log::warning('gateway.outcome_not_known', $line);

        return self::FAIL;
    }

    /**
     * Whether the gateway's answer carries the id of a payment that is not this one.
     *
     * An answer that carries no payment id of ours is not a mismatch: a payment started before its id was sent to the gateway comes back with
     * the reference it was started with, and it is held by its amount, its currency and by one transaction settling one payment.
     */
    private function namesAnotherPayment(string $gateway, PaymentRequest $payment, GatewayTransactionState $state): bool
    {
        $named = trim((string) $state->merchantReference);

        if (!Str::isUuid($named) || strcasecmp($named, (string) $payment->id) === 0) {
            return false;
        }

        Log::critical('gateway.confirmation_names_another_payment', ['gateway' => $gateway, 'payment' => $payment->id, 'named' => $named]);

        return true;
    }

    /** Whether this transaction settled this payment, now or on an earlier delivery of the same answer. */
    private function isSettledBy(string $gateway, PaymentRequest $payment, GatewayTransactionState $state): bool
    {
        $reference = (string) $state->reference;

        if ($this->settledAnotherPayment(gateway: $gateway, payment: $payment, reference: $reference)) {
            $this->showWhatNobodyWillAskAbout(gateway: $gateway, payment: $payment);

            return false;
        }

        $settled = $this->settlement->settle(
            gateway: $gateway,
            paymentId: (string) $payment->id,
            reference: $reference,
            minorUnits: $state->minorUnits,
            currency: (string) $state->currency,
        );
        $payment->refresh();

        if ($settled !== null) {
            $this->successHook->run(payment: $payment);

            return true;
        }
        $this->showWhatNobodyWillAskAbout(gateway: $gateway, payment: $payment);

        return $this->wasSettledBefore(gateway: $gateway, payment: $payment, state: $state);
    }

    /** Any other gateway is asked again by the follow-up (FollowsUpPayments), which lists the money. This one said it once. */
    private function showWhatNobodyWillAskAbout(string $gateway, PaymentRequest $payment): void
    {
        if (!$payment->refresh()->is_paid && !array_key_exists($gateway, GatewaysThatCanBeAsked::ALL)) {
            $this->followUps->orderWasNotBuilt(payment: $payment, why: PaymentFollowUps::TAKEN_AND_NOT_CONFIRMED);
        }
    }

    /**
     * Whether a payment settled before the register of confirmations was asked about this gateway already holds the transaction.
     *
     * The register is written from the first confirmation that passes through it. A transaction that settled a payment before that day is not in
     * it, and is on the payment it settled.
     */
    private function settledAnotherPayment(string $gateway, PaymentRequest $payment, string $reference): bool
    {
        $other = PaymentRequest::query()
            ->where(['payment_method' => $gateway, 'transaction_id' => $reference, 'is_paid' => 1])
            ->where('id', '!=', $payment->id)
            ->value('id');

        if ($other === null) {
            return false;
        }

        Log::critical('gateway.confirmation_presented_again', ['gateway' => $gateway, 'reference' => $reference, 'payment' => $payment->id, 'settled' => $other]);

        return true;
    }

    /** A payment settled by this same transaction is still settled; one settled by another transaction has been paid for twice. */
    private function wasSettledBefore(string $gateway, PaymentRequest $payment, GatewayTransactionState $state): bool
    {
        $reference = (string) $state->reference;
        if (!$payment->is_paid) {
            return false;
        }

        if (NumberOfASettledPayment::isOf(payment: $payment, reference: $reference)) {
            return true;
        }

        Log::critical('gateway.payment_taken_by_a_second_transaction', ['gateway' => $gateway, 'payment' => $payment->id, 'settled_by' => $payment->transaction_id, 'second' => $reference]);
        if ($reference !== '') {
            $this->followUps->wasPaidTwice(
                payment: $payment,
                reference: $reference,
                amount: is_numeric($state->minorUnits) ? $state->minorUnits / CurrencyMinorUnit::inOneUnitOf($state->currency) : null,
                currency: $state->currency,
            );
        }

        return false;
    }

    /** A refusal says nothing about a payment that another transaction has settled already. */
    private function runTheFailureHook(PaymentRequest $payment): void
    {
        $hook = (string) $payment->failure_hook;
        if (!$payment->refresh()->is_paid && function_exists($hook)) {
            call_user_func($hook, $payment);
        }
    }
}
