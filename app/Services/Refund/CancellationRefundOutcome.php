<?php

namespace App\Services\Refund;

/**
 * What came of moving an order to a status and paying back what that move owes: {@see CancellationRefund::claimAndPay()}'s answer.
 *
 * The amounts are in the unit the wallet is kept in, and at most one of them is anything: a cancellation either paid the wallet or could
 * not. What could not be paid is said in the words the person who cancelled is answered with, because nobody else will give it back.
 */
final readonly class CancellationRefundOutcome
{
    /** The key a panel's script finds beside `message` when money is owed, so that it can keep the sentence on the screen until it is read. */
    public const OWED_FLAG = 'refund_is_owed';

    public function __construct(
        /** Whether this request is the one that moved the order. False when it already stood there, and then nothing else happened either. */
        public bool $claimed,
        /** What the cancellation credited to the customer's wallet. */
        public float $paid = 0.0,
        /** What it should have credited and could not: the wallet is switched off, or the customer has none any more. */
        public float $owed = 0.0,
        /** The order was closed after the caller read it, so nothing was moved and the caller refuses. */
        public bool $closedMeanwhile = false,
    ) {
    }

    /** The caller's own words, and after them that money is still owed, for a caller whose answer has a shape of its own. */
    public function told(string $message): string
    {
        return $this->owed > 0.0 ? self::followedByTheDebt($message) : $message;
    }

    /**
     * A panel's answer to a move that went through.
     *
     * The sentence is inside `message` and not beside it because `message` is what every version of the panels' script shows, a browser's
     * cached copy of the last one included. An answer that owes nothing is the one the panels have always given, key for key.
     *
     * @return array<string, int|string|true>
     */
    public function answer(string $message): array
    {
        $answer = ['status' => 1, 'message' => $this->told($message)];

        return $this->owed > 0.0 ? $answer + [self::OWED_FLAG => true] : $answer;
    }

    /**
     * The one answer to many moves, which names the orders somebody still has to pay back, since each order's own answer is not shown.
     *
     * @param array{message: string, ...} $answer
     * @param list<int|string> $owedOn the orders whose own answer carried the flag
     * @return array{message: string, ...}
     */
    public static function answerForMany(array $answer, array $owedOn): array
    {
        return $owedOn === [] ? $answer : [
            ...$answer,
            'message' => self::followedByTheDebt($answer['message']) . ': #' . implode(', #', $owedOn),
            self::OWED_FLAG => true,
        ];
    }

    private static function followedByTheDebt(string $message): string
    {
        return $message . '. ' . translate('the_money_was_not_paid_back_to_the_customer_and_must_be_given_back_by_hand');
    }
}
