<?php

namespace App\Services\Payments\Iraq\Wayl;

use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\ProviderReply;

/**
 * Refunds of Wayl. One is asked for and later decided: `Requested` is not given back. Wayl takes no key that makes a second sending harmless, so our number
 * stands in the reason, and what Wayl already has for the payment is looked at before anything is asked for.
 *
 * The money goes back the way Wayl took it. Its fields for another account (`refundMethod`, `accountNumber`) are never sent.
 */
final class GivesBackThroughWayl
{
    private const STATES = [
        'Requested' => RefundState::WAITING,
        'Refunded' => RefundState::GIVEN_BACK,
        'Rejected' => RefundState::REFUSED,
        'Cancelled' => RefundState::REFUSED,
    ];

    /** Those that took, or may still take, something of the payment. */
    private const STANDING = ['Requested', 'Refunded'];

    private const LONGEST_REASON = 1500;

    public function __construct(private readonly WaylClient $wayl)
    {
    }

    public function give(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $number): RefundAnswer
    {
        $paid = (int) $attempt->route->units;
        if ($amount->currency !== WaylMoney::CURRENCY || $amount->units < WaylMoney::least() || $amount->units > $paid) {
            return self::notSent($amount->units < WaylMoney::least() ? 'less_than_wayl_gives_back' : 'amount');
        }
        $standing = $this->refundsOf(account: $account, attempt: $attempt);
        if ($standing === null) {
            return self::notSent('the_refunds_of_this_payment_could_not_be_read');
        }
        $ours = self::numbered(refunds: $standing, number: $number);
        if ($ours !== null) {
            return self::answerOf(refund: $ours, attempt: $attempt);
        }
        if (self::takenBy(refunds: $standing) + $amount->units > $paid) {
            return self::notSent('wayl_has_a_refund_of_this_money');
        }
        $reply = $this->wayl->askForARefund(account: $account, reference: $attempt->id, dinars: $amount->units, reason: self::reasonWith(number: $number));
        $refund = self::refundIn(reply: $reply);

        return match (true) {
            $refund !== null => self::answerOf(refund: $refund, attempt: $attempt),
            $reply->isTurnedDown() => new RefundAnswer(state: RefundState::REFUSED, said: $reply->said('refund')),
            default => $this->whatBecameOf(account: $account, attempt: $attempt, number: $number, said: $reply->said('refund')),
        };
    }

    public function read(AccountInUse $account, Attempt $attempt, string $id): RefundAnswer
    {
        $reply = $this->wayl->refund(account: $account, id: $id);
        $refund = self::refundIn(reply: $reply);

        return $refund === null
            ? new RefundAnswer(state: RefundState::UNKNOWN, reference: $id, said: $reply->said('refund'))
            : self::answerOf(refund: $refund, attempt: $attempt, id: $id);
    }

    /** The answer was lost: it is looked for once, and never sent again. */
    private function whatBecameOf(AccountInUse $account, Attempt $attempt, string $number, string $said): RefundAnswer
    {
        $found = self::numbered(refunds: $this->refundsOf(account: $account, attempt: $attempt) ?? [], number: $number);

        return $found === null ? new RefundAnswer(state: RefundState::UNKNOWN, said: $said) : self::answerOf(refund: $found, attempt: $attempt);
    }

    /** @return list<ProviderReply>|null null where the list could not be read whole */
    private function refundsOf(AccountInUse $account, Attempt $attempt): ?array
    {
        $reply = $this->wayl->refundsOf(account: $account, reference: $attempt->id);
        $listed = $reply->field('data');
        if (!$reply->isGood() || !is_array($listed) || count($listed) >= WaylClient::REFUNDS_IN_ONE_ANSWER) {
            return null;
        }
        $refunds = array_map(static fn (mixed $one): ProviderReply => ProviderReply::holding(fields: is_array($one) ? $one : []), array_values($listed));

        return array_values(array_filter($refunds, static fn (ProviderReply $one): bool => $one->text('referenceId') === $attempt->id));
    }

    /** @param list<ProviderReply> $refunds */
    private static function numbered(array $refunds, string $number): ?ProviderReply
    {
        foreach ($refunds as $refund) {
            if (str_contains($refund->text('reason'), $number)) {
                return $refund;
            }
        }

        return null;
    }

    /** One without an amount that can be read counts as the whole of it. @param list<ProviderReply> $refunds */
    private static function takenBy(array $refunds): int
    {
        $standing = array_filter($refunds, static fn (ProviderReply $one): bool => in_array($one->text('status'), self::STANDING, true));

        return array_sum(array_map(static fn (ProviderReply $one): int => $one->whole('amount') ?? intdiv(PHP_INT_MAX, 100), $standing));
    }

    private static function answerOf(ProviderReply $refund, Attempt $attempt, ?string $id = null): RefundAnswer
    {
        $reference = $refund->text('id') ?: $id;
        if ($refund->text('referenceId') !== $attempt->id) {
            return new RefundAnswer(state: RefundState::UNKNOWN, reference: $id, said: 'answer_about_another_payment');
        }
        $status = $refund->text('status');

        return new RefundAnswer(
            state: self::STATES[$status] ?? RefundState::UNKNOWN,
            reference: $reference,
            units: $refund->whole('amount'),
            currency: WaylMoney::CURRENCY,
            said: 'refund_' . (isset(self::STATES[$status]) ? strtolower($status) : 'of_a_state_nobody_documented'),
        );
    }

    private static function refundIn(ProviderReply $reply): ?ProviderReply
    {
        $refund = $reply->field('data');

        return $reply->isGood() && is_array($refund) && $refund !== [] ? ProviderReply::holding(fields: $refund) : null;
    }

    /** Wayl asks for at least a hundred characters. What a person wrote is not sent: it may name the customer. */
    private static function reasonWith(string $number): string
    {
        return mb_substr(translate('wayl_refund_reason'), 0, self::LONGEST_REASON - 100) . ' ' . $number;
    }

    private static function notSent(string $why): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $why);
    }
}
