<?php

namespace App\Enums\Payments;

/** Why a person has to look at an attempt. The money is recorded whatever it says. */
enum AttemptRaised: string
{
    case COLLECTED_TWICE = 'collected_twice';
    case AFTER_THE_ORDER_WAS_CANCELLED = 'after_the_order_was_cancelled';
    case AFTER_THE_HOLD_ENDED = 'after_the_hold_ended';
    case ANOTHER_AMOUNT = 'another_amount';
    case ANOTHER_CURRENCY = 'another_currency';
    case ANOTHER_MERCHANT = 'another_merchant';
    case ANOTHER_ENVIRONMENT = 'another_environment';
    case ANOTHER_REFERENCE = 'another_reference';
    case REFERENCE_SETTLED_ANOTHER = 'reference_settled_another';
    case AMOUNT_NOT_TOLD = 'amount_not_told';
    case IN_REVIEW_AT_THE_GATEWAY = 'in_review_at_the_gateway';
    case AFTER_A_PERSON_ENDED_IT = 'after_a_person_ended_it';
    case NOT_CARRIED_OUT = 'not_carried_out';
    /** No money yet: the customer still holds something that can be paid with. */
    case OPEN_AFTER_THE_ORDER_WAS_CANCELLED = 'open_after_the_order_was_cancelled';
}
