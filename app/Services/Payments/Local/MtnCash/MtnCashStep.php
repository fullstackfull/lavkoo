<?php

namespace App\Services\Payments\Local\MtnCash;

use App\Services\Payments\Engine\Data\ProviderAnswer;

/** What one step on the page of MTN Cash came to: words for the customer, and, where the invoice was read, what the engine has to hear. */
final readonly class MtnCashStep
{
    /** @param array<string, string> $keep */
    public function __construct(public string $words, public ?ProviderAnswer $answer = null, public bool $isDone = false, public array $keep = [])
    {
    }

    /** The words in the language of the customer, each written out so that it can be found and translated. */
    public function sentence(): string
    {
        return match ($this->words) {
            'mtn_cash_is_not_available_choose_another_way' => translate('mtn_cash_is_not_available_choose_another_way'),
            'mtn_did_not_answer_wait_a_little_and_try_again' => translate('mtn_did_not_answer_wait_a_little_and_try_again'),
            'the_code_could_not_be_sent' => translate('the_code_could_not_be_sent'),
            'the_code_has_6_figures' => translate('the_code_has_6_figures'),
            'the_code_is_not_right_try_again' => translate('the_code_is_not_right_try_again'),
            'the_code_is_on_its_way_to_your_phone' => translate('the_code_is_on_its_way_to_your_phone'),
            'the_code_is_too_old_ask_for_a_new_one' => translate('the_code_is_too_old_ask_for_a_new_one'),
            'the_code_was_wrong_too_often_start_again' => translate('the_code_was_wrong_too_often_start_again'),
            'the_payment_did_not_go_through_no_money_was_taken' => translate('the_payment_did_not_go_through_no_money_was_taken'),
            'the_payment_is_done' => translate('the_payment_is_done'),
            'the_time_for_this_payment_is_over_start_again' => translate('the_time_for_this_payment_is_over_start_again'),
            'this_number_has_no_mtn_cash_wallet' => translate('this_number_has_no_mtn_cash_wallet'),
            'this_wallet_is_stopped_for_now_ask_mtn' => translate('this_wallet_is_stopped_for_now_ask_mtn'),
            'write_an_mtn_number_that_begins_with_09' => translate('write_an_mtn_number_that_begins_with_09'),
            default => translate('we_are_checking_your_payment_do_not_pay_again'),
        };
    }
}
