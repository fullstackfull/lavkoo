<?php

namespace App\Enums\Payments;

/** What a connector can do and says so. What is not declared is not offered, not guessed. */
enum PaymentCapability: string
{
    case START = 'start';
    case READ_STATE = 'read_state';
    case FIND_BY_OUR_REFERENCE = 'find_by_our_reference';
    case NOTIFICATION = 'notification';
    case CAPTURE = 'capture';
    case CANCEL = 'cancel';
    case REFUND = 'refund';
    case PARTIAL_REFUND = 'partial_refund';
    case READ_REFUND = 'read_refund';
    case DISPUTE = 'dispute';
    case STATEMENT = 'statement';
    case CHECK_WITHOUT_WRITING = 'check_without_writing';
    case SEVERAL_ACCOUNTS = 'several_accounts';
    case SETTLES_IN_ANOTHER_CURRENCY = 'settles_in_another_currency';
}
