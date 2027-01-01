<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Another payment for the same thing was taken, or nobody knows yet whether it was. The customer waits, and is not asked to pay a second time. */
final class PaymentIsStillDecidedException extends InvalidArgumentException
{
    use AnswersAPaymentThatDidNotStart;

    public const CODE = 'payment_is_still_decided';

    public function __construct(public readonly string $attemptId, public readonly bool $isTaken)
    {
        parent::__construct($isTaken
            ? translate('this_was_already_paid_for_do_not_pay_again')
            : translate('your_last_payment_is_still_being_checked_please_wait_and_do_not_pay_again'));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $this->answer(request: $request, code: self::CODE, status: 409);
    }
}
