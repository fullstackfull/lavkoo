<?php

namespace App\Services\MyFatoorah;

use App\Services\Localization\AmountInWords;

/**
 * What stands in the log of MyFatoorah, in the language of whoever reads it now.
 *
 * The sentences are stored in the English they were written in, because nobody knows then who will read them. The ones this shop writes
 * itself are known here and told in the reader's words; a sentence of the provider itself stays as it came, in its own language.
 */
final class SaidByMyFatoorah
{
    public static function of(?string $stored): string
    {
        $said = trim((string) $stored);

        return self::exactly(said: $said) ?? self::withAFigure(said: $said) ?? $said;
    }

    private static function exactly(string $said): ?string
    {
        return match ($said) {
            'MyFatoorah is switched off for this deployment (MYFATOORAH_ENABLED), so no connection test was made.',
            'MyFatoorah calls are switched off for this deployment.' => translate('the_provider_is_switched_off_on_this_server_so_nothing_was_asked'),
            'No MyFatoorah API key is configured for this mode.',
            'No API key is saved for test mode.' => translate('no_key_is_saved_for_this_account_yet'),
            'No API key is saved for live mode.' => translate('no_key_for_real_payments_is_saved_yet'),
            'MyFatoorah rejected our API key; the payment state is unknown.' => translate('the_provider_refused_our_key_so_nobody_knows_how_the_payment_stands'),
            'The connection test failed.' => translate('the_connection_did_not_work'),
            'MyFatoorah returned no payment methods.' => translate('the_provider_named_no_way_to_pay'),
            'MyFatoorah could not be reached; the payment state is still unknown.',
            'Could not confirm with MyFatoorah yet; left for reconciliation.' => translate('the_provider_did_not_answer_we_ask_again_by_ourselves'),
            'MyFatoorah could not be reached.',
            'No response from MyFatoorah.' => translate('the_provider_did_not_answer_try_again_in_a_moment'),
            'Refused to call a host that is not on the MyFatoorah allow-list.' => translate('this_address_is_not_one_of_the_provider_so_nothing_was_sent'),
            'Already verified as paid.',
            'Payment confirmed by MyFatoorah.',
            'Payment confirmed and applied.',
            'This payment has already been applied.',
            'This payment has already been completed.',
            'This order has already been paid.',
            'This payment was already confirmed and applied.' => translate('the_payment_is_confirmed_and_counted'),
            'This event was already received.' => translate('this_message_had_arrived_before'),
            'This event type is recorded but not acted on.' => translate('a_message_of_this_kind_is_only_written_down'),
            'No local payment attempt matches this event.' => translate('no_payment_of_this_shop_belongs_to_this_message'),
            'No MyFatoorah payment id is known for this attempt yet.' => translate('the_customer_has_not_paid_so_there_is_nothing_to_ask_about_yet'),
            'MyFatoorah does not recognise this payment id.',
            'MyFatoorah does not recognise this payment id yet.' => translate('the_provider_does_not_know_this_payment'),
            'MyFatoorah did not report a readable amount for this payment.' => translate('the_provider_did_not_say_how_much_was_paid'),
            'MyFatoorah reported this payment without the order reference we sent, so it cannot be proved to belong to this order.',
            'MyFatoorah reports this payment against a different order reference.' => translate('the_provider_answered_about_another_payment'),
            'This order was already paid by another payment attempt. Needs review for a possible double charge.',
            'This order was already paid by another attempt.' => translate('this_order_was_already_paid_by_another_payment'),
            'MyFatoorah did not return a usable HTTPS payment URL.',
            'MyFatoorah did not return a usable payment page.' => translate('the_provider_gave_no_page_to_pay_on'),
            'The order total changed before this attempt was paid.' => translate('the_total_of_the_order_changed_before_it_was_paid'),
            'MyFatoorah has no invoice for this attempt, so nothing was charged.' => translate('the_provider_has_no_invoice_for_it_and_nothing_was_charged'),
            'An operator confirmed in the MyFatoorah portal that no invoice exists for this reference.' => translate('an_operator_found_no_invoice_at_the_provider'),
            'Only a payment confirmed as paid can be refunded.' => translate('only_a_payment_that_is_confirmed_can_be_given_back'),
            'This payment has no MyFatoorah payment id to refund against.' => translate('the_provider_gave_this_payment_no_number_so_it_cannot_be_given_back_from_here'),
            'A refund amount must be greater than zero.' => translate('write_how_much_goes_back'),
            'Could not confirm with MyFatoorah; left as requested so it is not sent twice.',
            'MyFatoorah could not be reached. The refund is recorded as requested and must be checked before retrying.' => translate('the_provider_did_not_answer_check_there_before_you_give_the_money_back_again'),
            'The payment attempt no longer exists.' => translate('this_payment_is_not_there_any_more'),
            'A refund for this decision is already being created.' => translate('this_refund_is_already_on_its_way'),
            'A payment amount must be greater than zero.' => translate('there_is_nothing_to_pay_for_this_order'),
            'A payment for this order is already being created. Please wait a moment and try again.',
            'Another payment attempt for this order is already being created.',
            'A previous payment for this order has not been confirmed yet. Please wait a moment before trying again.',
            'A previous payment for this order is still being processed. Please wait a moment before trying again.' => translate('your_payment_is_being_worked_on_wait_a_moment_and_try_again'),
            'Too many payment attempts have been made for this order. Please contact support.' => translate('this_order_was_tried_too_often_please_write_to_us'),
            'The order this payment belongs to no longer exists.' => translate('the_order_of_this_payment_is_not_there_any_more'),
            'MyFatoorah is still processing this payment.' => translate('the_provider_is_still_working_on_this_payment'),
            'MyFatoorah reports this payment did not complete.' => translate('the_provider_says_the_payment_was_not_completed'),
            'The payment request has disappeared.' => translate('this_payment_is_not_there_any_more'),
            'This payment is already being applied, or was started and needs review.' => translate('the_payment_is_being_put_on_the_order_look_again_in_a_moment'),
            'The order for this payment already exists.' => translate('the_payment_is_confirmed_and_counted'),
            'No success hook is registered for this payment.',
            'The payment was recorded but the order could not be completed.' => translate('the_payment_arrived_but_the_order_could_not_be_completed'),
            'The payment was applied, but this run had lost its lease: check for duplicated work.' => translate('the_payment_stands_on_the_order_check_that_it_was_not_counted_twice'),
            'Only a payment confirmed as paid can be applied.' => translate('only_a_payment_that_is_confirmed_can_be_put_on_an_order'),
            'MyFatoorah did not recognise an invoice lookup for this account, so whether an invoice exists cannot be established. Check the MyFatoorah portal for this reference.',
            'MyFatoorah has not reported a payment id for this invoice. If this persists, confirm the invoice-lookup endpoint for this account.' => translate('the_provider_cannot_say_whether_it_was_paid_look_there_by_this_reference'),
            'The payment for this refund no longer exists.' => translate('this_payment_is_not_there_any_more'),
            'Could not reach MyFatoorah to check this refund.' => translate('the_provider_did_not_answer_we_ask_again_by_ourselves'),
            'Refund is still awaiting execution by MyFatoorah.' => translate('the_provider_has_not_carried_out_this_refund_yet'),
            'This payment could not be started.' => translate('the_payment_could_not_be_started'),
            default => null,
        };
    }

    private static function withAFigure(string $said): ?string
    {
        return match (1) {
            preg_match('/^Connected\. (\d+) payment method\(s\) are enabled/', $said, $found) => translate('connected') . '. ' . translate('ways_to_pay_that_are_switched_on') . ': ' . $found[1],
            preg_match('/^Connected, but this account reports no ([A-Z]{3}) payment methods/', $said, $found) => translate('connected_but_the_provider_has_not_opened_this_currency_for_the_account') . ': ' . $found[1],
            preg_match('/^MyFatoorah is configured for [A-Z]{3} and this payment is in/', $said) => translate('this_payment_method_cannot_take_payments_in_your_currency'),
            preg_match('/^MyFatoorah reports this payment against invoice /', $said) => translate('the_provider_answered_about_another_payment'),
            preg_match('/^This invoice was abandoned before it was paid/', $said) => translate('it_was_paid_after_we_had_given_it_up'),
            preg_match('/^This invoice was for /', $said) => translate('the_order_costs_something_else_now'),
            preg_match('/^Paid in [A-Z]{3} but the order is in /', $said) => translate('it_was_paid_in_another_currency_than_the_order'),
            preg_match('/^Paid [\d.,]+ but the order total is /', $said) => translate('another_amount_was_paid_than_the_order_costs'),
            preg_match('/^Only ([\d.,]+) ([A-Z]{3}) is left to refund/', $said, $found) => translate('what_can_still_go_back') . ': ' . besideItsCode(written: app(AmountInWords::class)->asItsReadersWrite($found[1]), currencyCode: $found[2]),
            default => null,
        };
    }
}
