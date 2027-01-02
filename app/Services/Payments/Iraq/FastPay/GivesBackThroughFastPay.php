<?php

namespace App\Services\Payments\Iraq\FastPay;

use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\RefundAnswer;

/**
 * Gives money of an order back to the wallet it came from. FastPay takes no key that makes a repeated request one and says "already refunded" of an order as a
 * whole, so it is asked whether anything went back before one is sent, and again after it.
 */
final class GivesBackThroughFastPay
{
    private const A_MOBILE = '/^\+?\d{8,15}$/D';

    public function __construct(private readonly FastPayClient $fastPay, private readonly EarlierRefunds $earlier)
    {
    }

    public function give(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $refundId): RefundAnswer
    {
        $order = FastPayOrder::of(attemptId: $attempt->id);
        $refusal = match (true) {
            (string) $account->secret(FastPayAccount::REFUND_SECRET) === '' => 'refund_secret_missing',
            $amount->currency !== FastPayConnector::CURRENCY => 'another_currency',
            $amount->units < 1 || $amount->units > $attempt->route->units => 'amount',
            $this->earlier->anotherMayHaveBeenSent(refundId: $refundId, attemptId: $attempt->id) => 'one_refund_for_one_payment',
            default => $this->whyItCannotGoBack(account: $account, order: $order),
        };
        if ($refusal !== null) {
            return self::notSent($refusal);
        }

        // Whose wallet it goes back to is asked for and not kept.
        $payment = new FastPayReply($this->fastPay->payment(account: $account, order: $order));
        $mobile = $payment->text('customer_mobile_number');
        $refusal = match (true) {
            !$payment->isDone() => $payment->said('validate'),
            $payment->text('gw_transaction_id') !== $attempt->providerReference => 'another_payment',
            preg_match(self::A_MOBILE, $mobile) !== 1 => 'wallet_of_the_payer_is_not_told',
            default => null,
        };
        if ($refusal !== null) {
            return self::notSent($refusal);
        }

        $given = new FastPayReply($this->fastPay->giveBack(account: $account, order: $order, dinars: $amount->units, mobile: $mobile));
        if ($given->isDeclined()) {
            return new RefundAnswer(state: RefundState::REFUSED, said: $given->said('refund'));
        }
        if ($given->isDone() && $this->hasGoneBack(account: $account, order: $order) === true) {
            return new RefundAnswer(state: RefundState::GIVEN_BACK, reference: $given->text('summary.invoice_id') ?: $order, said: $given->said('refund'));
        }

        // Named by the order, so that it can be asked for also where its own number was lost with the answer.
        return new RefundAnswer(state: $given->isDone() ? RefundState::WAITING : RefundState::UNKNOWN, reference: $given->text('summary.invoice_id') ?: $order, said: $given->said('refund'));
    }

    /** Nothing had gone back when ours was sent and no other is sent beside it, so what went back since is ours. That nothing did yet is no refusal. */
    public function read(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $hasGone = $this->hasGoneBack(account: $account, order: FastPayOrder::of(attemptId: $attempt->id));

        return new RefundAnswer(
            state: $hasGone === true ? RefundState::GIVEN_BACK : RefundState::UNKNOWN,
            reference: $refundReference,
            said: match ($hasGone) {
                true => 'refund_validated',
                false => 'not_given_back_yet',
                null => 'refund_not_told',
            },
        );
    }

    private function whyItCannotGoBack(AccountInUse $account, string $order): ?string
    {
        return match ($this->hasGoneBack(account: $account, order: $order)) {
            true => 'given_back_already',
            false => null,
            null => 'nobody_says_whether_it_was_given_back',
        };
    }

    private function hasGoneBack(AccountInUse $account, string $order): ?bool
    {
        $reply = new FastPayReply($this->fastPay->refund(account: $account, order: $order));

        return $reply->isDone() && $reply->text('order_id') === $order ? $reply->flag('refund_status') : null;
    }

    private static function notSent(string $why): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $why);
    }
}
