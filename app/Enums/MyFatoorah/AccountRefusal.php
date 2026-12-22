<?php

namespace App\Enums\MyFatoorah;

/**
 * Why a call about a payment cannot be made through the company account the payment is stamped with.
 *
 * Every one of them is a refusal and none of them is a reason to use another account: money one merchant took is started, read and given
 * back through that merchant or not at all. The value is what an attempt's `last_error_code` holds (32 characters) and what a refused
 * start or refund answers as its code.
 */
enum AccountRefusal: string
{
    case AccountGone = 'account_gone';
    case NoApiKey = 'account_has_no_key';
    case AnotherGateway = 'account_of_another_gateway';
    case HostNotListed = 'account_host_not_listed';

    /** The wording an operator is shown. Written out, so that a census of the words finds each of them. */
    public function inTheOperatorsLanguage(): string
    {
        return match ($this) {
            self::AccountGone => translate('the_gateway_account_that_took_this_payment_no_longer_exists'),
            self::NoApiKey => translate('the_gateway_account_that_took_this_payment_holds_no_api_key'),
            self::AnotherGateway => translate('this_payment_belongs_to_an_account_of_another_gateway'),
            self::HostNotListed => translate('no_myfatoorah_host_is_listed_for_the_country_of_this_gateway_account'),
        };
    }
}
