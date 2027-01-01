<?php

namespace App\Services\Refund;

use RuntimeException;

/**
 * Thrown inside the transaction that records a return, so that nothing of it is recorded: the payments of the order cannot give it back the way the
 * person chose, and what would have been written down is money that never reaches the customer (D1-10). The message is for that person.
 */
final class ThePaymentsCannotGiveThisBack extends RuntimeException
{
    /** @param string $canSend what the gateway can send of it, or nothing where the wallet paid for the whole order */
    public static function throughTheGateway(string $canSend): self
    {
        return new self(translate('this_refund_is_more_than_the_gateway_can_send_back')
            . ($canSend === '' ? '' : ' (' . $canSend . ')') . '. '
            . translate('the_rest_was_paid_from_the_wallet_so_choose_the_wallet_or_cash') . '.');
    }

    public static function becauseTheGatewayWasAsked(): self
    {
        return new self(translate('this_is_more_than_what_is_left_to_give_back'));
    }

    public static function becauseTheGatewaySentSomeOfIt(string $sent): self
    {
        return new self(translate('the_gateway_has_sent_back_money_that_no_refund_was_recorded_for') . ' (' . $sent . '). '
            . translate('record_what_it_was_sent_for_first_as_digitally_paid_or_as_manually_for_the_return_of_an_edit') . '.');
    }
}
