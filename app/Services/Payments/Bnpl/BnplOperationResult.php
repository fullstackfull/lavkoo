<?php

namespace App\Services\Payments\Bnpl;

use App\Models\BnplAttemptOperation;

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
 */
final readonly class BnplOperationResult
{
    public const NOT_SWITCHED_ON = 'buy_now_pay_later_is_switched_off_on_this_platform';

    public const NO_IDEMPOTENCY_KEY = 'an_operation_without_an_idempotency_key_cannot_be_made_once';

    public const NEGATIVE_AMOUNT = 'an_operation_cannot_move_a_negative_amount';

    public const NO_PROVIDER_REFERENCE = 'this_attempt_has_no_provider_reference_to_operate_on';

    public const NOT_CAPTURABLE = 'this_attempt_is_not_in_a_state_that_can_be_captured';

    public const MORE_THAN_AUTHORISED = 'the_capture_asks_for_more_than_is_left_of_the_authorised_amount';

    public const NOT_CANCELLABLE = 'an_authorisation_can_only_be_given_up_before_anything_is_captured';

    public const NOTHING_CAPTURED_TO_REFUND = 'nothing_has_been_captured_on_this_attempt_to_refund';

    public const MORE_THAN_CAPTURED = 'the_refund_asks_for_more_than_is_left_of_the_captured_amount';

    private function __construct(
        public bool $moved,
        public bool $wasAlreadyAsked,
        public ?BnplAttemptOperation $operation = null,
        public ?string $refusal = null,
        public ?BnplProviderOutcome $outcome = null,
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
}
