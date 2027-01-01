<?php

namespace App\Services\Payments\Bnpl;

use App\Models\BnplAttemptOperation;
use App\Services\Refund\MoneyGivenAnotherWay;

/**
 * What asking a provider for a capture, a cancel or a refund came to (D2-09).
 *
 * A returned value and never an exception, for the reason {@see BnplSettlement}'s comment gives: an operator asking
 * to refund more than was captured has to be TOLD, and a refusal that arrives as a 500 is a refusal nobody recorded.
 *
 * `alreadyAsked` is the one a caller is most likely to get wrong and the one that matters most: it means the unique
 * key refused a second identical operation, so **no money moved on this call** and the operation named in `$row` is
 * somebody else's -- possibly still in flight. It is reported as its own outcome rather than as success, because a
 * caller that treats "already asked" as "done" would tell a customer their refund had settled while the first
 * request was still being answered.
 *
 * `unanswered` is the third thing that is neither: the provider was asked and nothing came back, or it said that it has
 * the request and has not finished with it. The money MAY have moved, so it is reported as neither done nor refused, the
 * operation keeps its row and holds its amount, and {@see BnplReconciliation} asks what became of it. A caller that reads
 * it as a refusal and asks again under another key would be asking for the money twice.
 *
 * And a provider can do ANOTHER amount than it was asked for. That moved, and it is not done: what was asked for has not happened,
 * and whether the difference is asked for as well is a person's to decide.
 */
final readonly class BnplOperationResult
{
    public const NOT_SWITCHED_ON = 'buy_now_pay_later_is_switched_off_on_this_platform';

    public const NO_IDEMPOTENCY_KEY = 'an_operation_without_an_idempotency_key_cannot_be_made_once';

    public const IDEMPOTENCY_KEY_TOO_LONG = 'the_idempotency_key_is_longer_than_the_record_of_it_can_hold';

    public const UNREADABLE_AMOUNT = 'the_amount_of_an_operation_has_to_be_a_plain_decimal_figure';

    public const NEGATIVE_AMOUNT = 'an_operation_cannot_move_a_negative_amount';

    public const NOTHING_TO_MOVE = 'an_operation_has_to_move_more_than_nothing';

    public const FINER_THAN_THE_CURRENCY = 'the_amount_has_more_decimals_than_its_currency_has';

    public const INSIDE_A_TRANSACTION = 'a_provider_cannot_be_asked_inside_an_open_database_transaction';

    public const NO_PROVIDER_REFERENCE = 'this_attempt_has_no_provider_reference_to_operate_on';

    public const NOT_CAPTURABLE = 'this_attempt_is_not_in_a_state_that_can_be_captured';

    public const MORE_THAN_AUTHORISED = 'the_capture_asks_for_more_than_is_left_of_the_authorised_amount';

    public const NOTHING_TO_GIVE_UP = 'there_is_nothing_left_of_this_promise_that_could_be_given_up';

    public const CAPTURE_UNANSWERED = 'a_capture_of_this_promise_was_asked_and_has_no_answer_yet';

    public const CANCEL_UNANSWERED = 'giving_up_this_promise_was_asked_and_has_no_answer_yet';

    public const NOTHING_CAPTURED_TO_REFUND = 'nothing_has_been_captured_on_this_attempt_to_refund';

    public const MORE_THAN_CAPTURED = 'the_refund_asks_for_more_than_is_left_of_the_captured_amount';

    public const ORDER_CANCELLED = 'no_money_is_taken_for_an_order_that_was_cancelled';

    public const AN_ORDER_STANDS = 'an_order_this_promise_pays_for_has_not_been_cancelled';

    public const NO_SHARE_OF_THE_PAYMENT = 'what_this_refund_is_worth_of_the_payment_cannot_be_told';

    private function __construct(
        public bool $moved,
        public bool $wasAlreadyAsked,
        public ?BnplAttemptOperation $operation = null,
        public ?string $refusal = null,
        public ?BnplProviderOutcome $outcome = null,
        public bool $isUnanswered = false,
    ) {
    }

    /** The provider acted and the attempt's totals moved. */
    public static function done(BnplAttemptOperation $operation): self
    {
        return new self(moved: true, wasAlreadyAsked: false, operation: $operation);
    }

    /** This platform refused before the provider was asked. Nothing moved and nothing was recorded. */
    public static function refused(string $refusal): self
    {
        return new self(moved: false, wasAlreadyAsked: false, refusal: $refusal);
    }

    /** The unique key refused a second identical operation. Nothing moved on THIS call; see the class comment. */
    public static function alreadyAsked(BnplAttemptOperation $operation): self
    {
        return new self(moved: false, wasAlreadyAsked: true, operation: $operation);
    }

    /** The provider was asked and has not said what became of it. The row stays, and holds its amount; see the class comment. */
    public static function unanswered(BnplAttemptOperation $operation): self
    {
        return new self(moved: false, wasAlreadyAsked: false, operation: $operation, isUnanswered: true);
    }

    /** The provider said no. The refusal is recorded against the operation row. */
    public static function providerRefused(BnplAttemptOperation $operation, BnplProviderOutcome $outcome): self
    {
        return new self(
            moved: false,
            wasAlreadyAsked: false,
            operation: $operation,
            refusal: $outcome->errorCode,
            outcome: $outcome,
        );
    }

    /** Did the provider do what was asked, on this call or on the earlier one this call repeats? What a caller acts on that must not go ahead without it. */
    public function isDone(): bool
    {
        return $this->operation?->hasSettled() === true && !$this->operation->movedAnotherAmount();
    }

    /** What it came to, in a sentence for the person who asked. */
    public function inWords(): string
    {
        return match (true) {
            $this->operation?->movedAnotherAmount() === true => translate('the_provider_moved_another_amount_than_was_asked'),
            $this->moved => translate('the_provider_confirmed_it'),
            $this->wasAlreadyAsked => translate('this_was_asked_before_and_nothing_was_sent_again'),
            $this->isUnanswered => translate('the_provider_has_not_answered_yet_and_will_be_asked_what_became_of_it'),
            $this->outcome !== null => translate('the_provider_refused_it'),
            default => $this->whyNobodyWasAsked(),
        };
    }

    private function whyNobodyWasAsked(): string
    {
        return match ($this->refusal) {
            self::UNREADABLE_AMOUNT, self::NEGATIVE_AMOUNT, self::NOTHING_TO_MOVE, self::FINER_THAN_THE_CURRENCY => translate('please_enter_a_valid_amount'),
            self::MORE_THAN_AUTHORISED, self::MORE_THAN_CAPTURED => translate('this_is_more_than_is_left'),
            MoneyGivenAnotherWay::IN_THE_WALLET, MoneyGivenAnotherWay::ON_RECORD => MoneyGivenAnotherWay::inWords(refusal: $this->refusal),
            self::CAPTURE_UNANSWERED, self::CANCEL_UNANSWERED => translate('an_earlier_request_to_the_provider_has_no_answer_yet'),
            self::NOTHING_CAPTURED_TO_REFUND => translate('nothing_was_taken_of_this_promise_yet_so_there_is_nothing_to_send_back'),
            BnplEligibility::NO_ADAPTER => translate('this_provider_cannot_be_asked_right_now'),
            default => translate('this_is_not_possible_for_this_payment_now'),
        };
    }
}
