<?php

namespace App\Enums\Payments;

/** How one account stands in one shop, in a word a person reads. The words are keys for translate(). */
enum AccountStanding: string
{
    case READY = 'ready_to_take_payments';
    case READY_TO_TEST = 'ready_for_testing';
    case WAITS_FOR_THE_COMPANY = 'waits_for_the_approval_of_the_company';
    case CURRENCY_NOT_IN_CONTRACT = 'the_currency_is_not_in_the_contract';
    case MARKET_NOT_ALLOWED = 'the_market_is_not_allowed_by_the_contract';
    case REGION_NOT_SET = 'the_region_at_the_provider_is_not_set';
    case TWO_ACCOUNTS_CLASH = 'two_accounts_clash';
    case CONNECTOR_NEEDS_AN_UPDATE = 'the_connector_needs_an_update';
    case KEYS_ARE_MISSING = 'keys_of_this_account_are_missing';
    case ADDRESS_IS_MISSING = 'the_address_of_the_contract_with_the_provider_is_missing';
    case TERMINAL_NOT_RECORDED = 'the_currency_and_the_unit_of_the_terminal_are_not_recorded_as_its_provider_needs_them';
    case CONTRACT_NOT_IN_FORCE = 'the_contract_is_not_in_force_today';
    case NOT_PROVED = 'the_provider_did_not_confirm_this_country';
    case NOTHING_IN_COMMON = 'the_contract_and_the_assignment_open_nothing_together';
    case NOT_ASSIGNED = 'this_account_serves_no_shop_yet';

    public static function of(?ExclusionReason $reason): self
    {
        return match ($reason) {
            null, ExclusionReason::AMOUNT_BELOW, ExclusionReason::AMOUNT_ABOVE, ExclusionReason::AMOUNT_NOT_EXACT, ExclusionReason::GOODS => self::READY,
            ExclusionReason::ANOTHER_COMPANY, ExclusionReason::NO_SELLING_COMPANY => self::WAITS_FOR_THE_COMPANY,
            ExclusionReason::CURRENCY, ExclusionReason::CURRENCY_NOT_IN_CONTRACT => self::CURRENCY_NOT_IN_CONTRACT,
            ExclusionReason::MARKET_NOT_IN_CONTRACT, ExclusionReason::ORDER_COUNTRY => self::MARKET_NOT_ALLOWED,
            ExclusionReason::REGION_UNKNOWN => self::REGION_NOT_SET,
            ExclusionReason::TWO_ACCOUNTS_ALIKE => self::TWO_ACCOUNTS_CLASH,
            ExclusionReason::CONNECTOR_TOO_OLD, ExclusionReason::NO_CONNECTOR => self::CONNECTOR_NEEDS_AN_UPDATE,
            ExclusionReason::MISSING_CREDENTIALS => self::KEYS_ARE_MISSING,
            ExclusionReason::ADDRESS_OF_THE_CONTRACT => self::ADDRESS_IS_MISSING,
            ExclusionReason::TERMINAL_NOT_RECORDED => self::TERMINAL_NOT_RECORDED,
            ExclusionReason::CONTRACT_NOT_IN_FORCE => self::CONTRACT_NOT_IN_FORCE,
            ExclusionReason::NOT_PROVED => self::NOT_PROVED,
            ExclusionReason::NO_ASSIGNMENT => self::NOT_ASSIGNED,
            default => self::NOTHING_IN_COMMON,
        };
    }
}
